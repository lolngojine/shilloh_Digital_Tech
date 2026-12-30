<?php
// Copy this file to config.php and fill in your own values.
// config.php is ignored by git: never commit real passwords.
return [
    'db_host' => '127.0.0.1',
    'db_name' => 'shilloh_digital',
    'db_user' => 'root',
    'db_pass' => '',

    // The mailbox that sends one-time sign-in codes. While host is empty no email is sent,
    // and codes are shown to the admin to pass on.
    // Gmail: smtp.gmail.com, port 587, tls, and an app password (not your normal password).
    'smtp' => [
        'host' => '',
        'port' => 587,
        'secure' => 'tls', // tls for port 587, ssl for port 465
        'user' => '',
        'pass' => '',
        'from' => '', // usually the same address as user
        'from_name' => 'Shilloh Digital Tech',
    ],

    // Text messages with sign-in codes, sent through Africa's Talking (africastalking.com).
    // While api_key is empty no SMS is sent: phone numbers are not confirmed and the
    // "SMS code" way of signing in is hidden. With debug on, codes are shown on screen instead, for testing.
    // To test for free, use username 'sandbox' with the sandbox API key and the simulator.
    'sms' => [
        'username' => '',  // your Africa's Talking app username
        'api_key' => '',
        'sender_id' => '', // an approved sender name, such as SHILLOH. Empty uses the shared short code.
        'ca_file' => '',   // only if HTTPS fails on XAMPP: C:/xampp/apache/bin/curl-ca-bundle.crt
    ],

    // The online classroom runs on Jitsi Meet. meet.jit.si is free and needs no set-up:
    // the room opens in a new tab, and whoever leads it signs in on Jitsi once to start it.
    // To show the room inside the site instead, set domain to your own Jitsi server and embed to true
    // (meet.jit.si cuts off calls shown inside other sites after 5 minutes).
    'classroom' => [
        'domain' => 'meet.jit.si',
        'embed' => false,
    ],

    // Needed once, by install.php, to create the first owner account.
    // Use a long random value. Leave empty to switch install.php off.
    'setup_key' => '',

    // true shows full error details. Keep false on the live site.
    'debug' => false,
];
