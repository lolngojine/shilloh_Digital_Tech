<?php
// One-time codes sent by SMS: to confirm a phone number when registering, and to sign in without a password.
// Messages go through Africa's Talking (africastalking.com). Settings are under 'sms' in config.php.
declare(strict_types=1);

const SMS_CODE_MINUTES = 10;
const SMS_CODE_TRIES = 5;   // wrong guesses before a code stops working
const SMS_WAIT = 60;        // seconds before another code can go to the same number
const SMS_PER_HOUR = 5;     // codes per number per hour
const SMS_IP_PER_HOUR = 30; // codes per visitor address per hour (a campus shares one)

function sms_live(): bool
{
    global $config;
    return !empty($config['sms']['api_key']) && !empty($config['sms']['username']);
}
// SMS sign-in and phone checks are switched on once SMS is set up, or while testing with debug on.
function sms_ready(): bool
{
    global $config;
    return sms_live() || !empty($config['debug']);
}

/** @return array{ok: bool, message: string, wait: int} */
function sms_fail(string $message, int $wait = 0): array { return ['ok' => false, 'message' => $message, 'wait' => $wait]; }

// Makes a new code for $phone (from normal_phone()) and texts it. With $send false nothing is
// texted, but the request still counts towards the limits, so nobody can tell which numbers have accounts.
function request_sms_code(string $phone, string $purpose, bool $send = true): array
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    q('DELETE FROM sms_codes WHERE created_at < NOW() - INTERVAL 1 DAY');
    $ago = val('SELECT TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) FROM sms_codes WHERE phone = ?', [$phone]);
    if ($ago !== null && (int)$ago < SMS_WAIT) {
        $left = SMS_WAIT - (int)$ago;
        return sms_fail("A code was sent a moment ago. You can ask for another in $left seconds.", $left);
    }
    if (val('SELECT COUNT(*) FROM sms_codes WHERE phone = ? AND created_at > NOW() - INTERVAL 1 HOUR', [$phone]) >= SMS_PER_HOUR
        || val('SELECT COUNT(*) FROM sms_codes WHERE ip = ? AND created_at > NOW() - INTERVAL 1 HOUR', [$ip]) >= SMS_IP_PER_HOUR) {
        return sms_fail('Too many codes have been asked for. Please try again in an hour.');
    }
    $code = sprintf('%06d', random_int(0, 999999));
    q('INSERT INTO sms_codes (phone, purpose, code_hash, ip, expires_at) VALUES (?, ?, ?, ?, NOW() + INTERVAL ? MINUTE)',
        [$phone, $purpose, password_hash($code, PASSWORD_DEFAULT), $ip, SMS_CODE_MINUTES]);
    $id = (int)db()->lastInsertId();
    $to = show_phone($phone);
    $done = $purpose === 'login' ? "If $to has an account, a 6-digit code is on its way to it." : "A 6-digit code has been sent to $to.";
    $ok = ['ok' => true, 'message' => $done, 'wait' => SMS_WAIT];
    if (!$send) return $ok;

    if (!sms_live()) { // testing on a computer with debug on: show the code instead of texting it
        $ok['message'] = "SMS is not set up yet, so here is the code for $to: $code";
        return $ok;
    }
    $text = "$code is your Shilloh Digital Tech " . ($purpose === 'register' ? 'registration' : 'sign-in')
        . ' code. It expires in ' . SMS_CODE_MINUTES . ' minutes. Never share it with anyone.';
    if (send_sms($phone, $text)) return $ok;
    q('DELETE FROM sms_codes WHERE id = ?', [$id]); // it never arrived, so do not make them wait
    return sms_fail("The SMS to $to could not be sent. Check the number and try again.");
}

// Returns the id of the matching code, or null. Use spend_sms_code() once it has done its job.
function check_sms_code(string $phone, string $purpose, string $typed): ?int
{
    $typed = preg_replace('/\s/', '', $typed);
    if (!preg_match('/^\d{6}$/D', $typed)) return null;
    $c = row('SELECT id, code_hash FROM sms_codes WHERE phone = ? AND purpose = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1',
        [$phone, $purpose]);
    if (!$c) return null;
    // Counting the try before checking stops many guesses being sent at the same moment.
    if (!q('UPDATE sms_codes SET tries = tries + 1 WHERE id = ? AND tries < ?', [$c['id'], SMS_CODE_TRIES])->rowCount()) return null;
    return password_verify($typed, $c['code_hash']) ? (int)$c['id'] : null;
}
// False when the code was used a moment ago by another request.
function spend_sms_code(int $id): bool
{
    return q('UPDATE sms_codes SET used_at = NOW() WHERE id = ? AND used_at IS NULL', [$id])->rowCount() === 1;
}

// The "Get code" button. For the page's script it answers in JSON and stops; without
// the script the page reloads and shows the message under the code box.
function code_reply(array $r): array
{
    if (post('ajax') === '1') {
        header('Content-Type: application/json');
        echo json_encode($r);
        exit;
    }
    return $r;
}
// The code box with its "Get code" button. $sent is what the button last answered.
function code_field(?array $sent, string $label = 'SMS verification code'): void
{
    $err = field_errors()['code'] ?? null;
    echo '<div class="code-field"><label for="f-code">' . e($label) . '</label><div class="code-row">'
        . '<input id="f-code" name="code" type="text" inputmode="numeric" maxlength="7" pattern="\s*\d{3}\s?\d{3}\s*" autocomplete="one-time-code" required'
        . ($err ? ' aria-invalid="true" aria-describedby="e-code"' : '') . '>'
        . '<button class="btn-plain" name="action" value="send" formnovalidate data-send-code data-wait="' . (int)($sent['wait'] ?? 0) . '">Get code</button></div>';
    field_error('code');
    echo '<p class="code-status' . ($sent ? ($sent['ok'] ? ' ok' : ' error') : '') . '" data-code-status role="status">' . e($sent['message'] ?? '') . '</p></div>';
}

// Sends one text message. Returns false when it was not accepted; the reason goes to the server log.
function send_sms(string $phone, string $text): bool
{
    global $config;
    $s = $config['sms'];
    $host = $s['username'] === 'sandbox' ? 'api.sandbox.africastalking.com' : 'api.africastalking.com';
    $form = ['username' => $s['username'], 'to' => '+' . $phone, 'message' => $text];
    if (!empty($s['sender_id'])) $form['from'] = $s['sender_id'];
    $ch = curl_init("https://$host/version1/messaging");
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($form),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/x-www-form-urlencoded', 'apiKey: ' . $s['api_key']],
    ]);
    if (!empty($s['ca_file'])) curl_setopt($ch, CURLOPT_CAINFO, $s['ca_file']);
    $body = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    $to = json_decode((string)$body, true)['SMSMessageData']['Recipients'][0] ?? null;
    // 100 processed, 101 sent, 102 queued
    if ($body !== false && $status < 300 && in_array((int)($to['statusCode'] ?? 0), [100, 101, 102], true)) return true;
    error_log('An SMS was not sent: ' . ($err ?: "HTTP $status " . mb_substr((string)$body, 0, 300)));
    return false;
}
