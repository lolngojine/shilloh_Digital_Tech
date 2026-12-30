<?php
// Sends plain text emails through the SMTP server in config.php.
declare(strict_types=1);

// Returns false when the email could not be handed over. The reason goes to the server log.
function send_mail(string $to, string $name, string $subject, string $text): bool
{
    global $config;
    static $conn = null, $down = false; // one connection is shared by all emails sent from a page
    $c = $config['smtp'] ?? [];
    if (empty($c['host']) || empty($c['from']) || $down) return false;
    $encode = fn(string $v): string => '=?UTF-8?B?' . base64_encode($v) . '?=';
    try {
        $conn ??= smtp_connect($c);
    } catch (RuntimeException $ex) {
        $down = true; // do not wait for a dead server again for every person in a list
        error_log('Email is not working: ' . $ex->getMessage());
        return false;
    }
    try {
        smtp_say($conn, "MAIL FROM:<{$c['from']}>", 250);
        smtp_say($conn, "RCPT TO:<$to>", 250);
        smtp_say($conn, 'DATA', 354);
        $headers = [
            'Date: ' . date('r'),
            'From: ' . $encode($c['from_name'] ?? 'Shilloh Digital Tech') . " <{$c['from']}>",
            'To: ' . $encode(mb_substr($name, 0, 12)) . " <$to>",
            'Subject: ' . mb_encode_mimeheader($subject, 'UTF-8', 'B'),
            'Message-ID: <' . bin2hex(random_bytes(16)) . strrchr($c['from'], '@') . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=utf-8',
            'Content-Transfer-Encoding: base64',
        ];
        smtp_say($conn, implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($text)) . '.', 250);
        return true;
    } catch (RuntimeException $ex) {
        error_log('An email was not sent: ' . $ex->getMessage());
        fclose($conn); // the next email starts with a fresh connection
        $conn = null;
        return false;
    }
}

/** @return resource */
function smtp_connect(array $c)
{
    $secure = $c['secure'] ?? 'tls'; // tls = port 587, ssl = port 465, '' = no encryption, for testing only
    $conn = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . $c['host'] . ':' . ($c['port'] ?? 587), $no, $err, 10);
    if (!$conn) throw new RuntimeException("cannot connect to {$c['host']}: $err");
    stream_set_timeout($conn, 15);
    $hello = 'EHLO ' . (preg_replace('/[^a-z0-9.-]/i', '', (string)gethostname()) ?: 'localhost');
    smtp_say($conn, null, 220);
    smtp_say($conn, $hello, 250);
    if ($secure === 'tls') {
        smtp_say($conn, 'STARTTLS', 220);
        if (!@stream_socket_enable_crypto($conn, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('could not start encryption');
        smtp_say($conn, $hello, 250);
    }
    if (!empty($c['user'])) {
        smtp_say($conn, 'AUTH LOGIN', 334);
        smtp_say($conn, base64_encode($c['user']), 334);
        smtp_say($conn, base64_encode($c['pass'] ?? ''), 235);
    }
    return $conn;
}
// Sends one command (null only listens) and checks that the answer has the expected code.
function smtp_say($conn, ?string $line, int $expect): void
{
    if ($line !== null && @fwrite($conn, $line . "\r\n") === false) throw new RuntimeException('the connection was lost');
    do {
        $answer = fgets($conn, 1024);
        if ($answer === false) throw new RuntimeException('the server did not answer');
    } while (($answer[3] ?? ' ') === '-'); // a dash means more lines follow
    if ((int)$answer !== $expect) throw new RuntimeException('the server said: ' . trim($answer));
}
