<?php
declare(strict_types=1);

// Listen only on an ephemeral loopback port. Never relay or persist a message.
$server = stream_socket_server('tcp://127.0.0.1:0');
if ($server === false) { throw new RuntimeException('Cannot start loopback SMTP peer.'); }
echo substr(strrchr((string) stream_socket_get_name($server, false), ':'), 1) . "\n";
fflush(STDOUT);
$scenario = $argv[1];
if ($scenario === 'invalid-mode') {
    if (@stream_socket_accept($server, 1) !== false) { throw new RuntimeException('Unknown encryption mode opened a socket.'); }
    exit;
}
$socket = stream_socket_accept($server, 10);
if ($socket === false) { throw new RuntimeException('Missing SMTP connection.'); }
stream_set_timeout($socket, 5);
$expect = static function (string $command) use ($socket): void {
    if (fgets($socket) !== $command . "\r\n") { throw new RuntimeException('Unexpected client dialogue.'); }
};
fwrite($socket, "220 test peer\r\n");
$expect('EHLO localhost');
fwrite($socket, "250-fixture\r\n250 AUTH LOGIN\r\n");
if ($scenario === 'tls-refused') {
    $expect('STARTTLS'); fwrite($socket, "454 unavailable\r\n");
    if (fgets($socket) !== false) { throw new RuntimeException('Client continued after TLS rejection.'); }
    exit;
}
$expect('AUTH LOGIN'); fwrite($socket, "334 username\r\n");
$expect(base64_encode('fixture-user')); fwrite($socket, "334 password\r\n");
$expect(base64_encode('fixture-password')); fwrite($socket, "235 authenticated\r\n");
$expect('MAIL FROM:<sender@example.test>'); fwrite($socket, "250 ok\r\n");
$expect('RCPT TO:<recipient@example.test>'); fwrite($socket, "251 forwarded\r\n");
$expect('DATA'); fwrite($socket, "354 send\r\n");
while (($line = fgets($socket)) !== "\r\n") {
    if ($line === false) { throw new RuntimeException('Incomplete headers.'); }
}
for ($i = 0; $i < 1000; $i++) { $expect('..fixture body line'); }
$expect('.');
if ($scenario === 'incomplete') { fwrite($socket, "250-pending\r\n"); exit; }
if ($scenario === 'rejected') { fwrite($socket, "550 private-server-text\r\n"); exit; }
fwrite($socket, "250 accepted\r\n");
$expect('QUIT');
