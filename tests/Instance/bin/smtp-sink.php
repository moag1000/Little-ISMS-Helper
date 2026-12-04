<?php

declare(strict_types=1);

// Catching SMTP server of the test instance: php tests/Instance/bin/smtp-sink.php [port] [folder]
// Takes every mail the instance sends (MAILER_DSN=smtp://127.0.0.1:2525), writes one .eml per mail into
// var/instance/mail/ and delivers nothing — the runtime probe reads the folder. No TLS, no auth, one connection at a time.
$port = (int) ($argv[1] ?? 2525);
$dir = $argv[2] ?? dirname(__DIR__, 3) . '/var/instance/mail';
@mkdir($dir, 0775, true);
$server = stream_socket_server("tcp://127.0.0.1:$port", $errno, $error) ?: throw new RuntimeException("sink: $error");

while (true) {
    $client = @stream_socket_accept($server, 3600);
    if ($client === false) {
        continue;
    }
    fwrite($client, "220 sink ESMTP\r\n");
    $data = false;
    $buffer = '';
    $from = $to = '';
    while (($line = fgets($client)) !== false) {
        if ($data) {
            if ($line === ".\r\n") {
                $data = false;
                $name = sprintf('%s/%s-%s.eml', $dir, date('His'), bin2hex(random_bytes(3)));
                file_put_contents($name, "X-Envelope-From: $from\nX-Envelope-To: $to\n" . $buffer);
                $buffer = '';
                fwrite($client, "250 queued\r\n");
            } else {
                $buffer .= str_starts_with($line, '..') ? substr($line, 1) : $line;
            }
            continue;
        }
        $command = strtoupper(substr($line, 0, 4));
        if ($command === 'EHLO' || $command === 'HELO') {
            fwrite($client, "250 sink\r\n");
        } elseif ($command === 'MAIL') {
            $from = trim(substr($line, 10));
            $to = ''; // a new transaction on the same connection starts with no recipients (the mailer keeps it open)
            fwrite($client, "250 ok\r\n");
        } elseif ($command === 'RCPT') {
            $to .= ($to === '' ? '' : ', ') . trim(substr($line, 8));
            fwrite($client, "250 ok\r\n");
        } elseif ($command === 'DATA') {
            $data = true;
            fwrite($client, "354 go\r\n");
        } elseif ($command === 'QUIT') {
            fwrite($client, "221 bye\r\n");
            break;
        } else {
            fwrite($client, "250 ok\r\n"); // RSET, NOOP, …
        }
    }
    fclose($client);
}
