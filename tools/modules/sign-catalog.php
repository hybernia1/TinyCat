<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require_once __DIR__ . '/../support/workspace.php';
$root = dirname(__DIR__, 2);
$options = getopt('', ['catalog:', 'key:', 'output:']);
$catalog = (string) ($options['catalog'] ?? $root . '/modules/catalog.json');
$output = (string) ($options['output'] ?? dirname($catalog) . '/catalog.sig');
$key = (string) ($options['key'] ?? \TinyCat\Tools\Workspace::directory('keys') . '/update-signing.key');
$bytes = file_get_contents($catalog);
if (!is_string($bytes) || strlen($bytes) > 1048576) { throw new RuntimeException('Catalog is missing or exceeds its size limit.'); }
$metadata = json_decode($bytes, true, 64, JSON_THROW_ON_ERROR);
if (!is_array($metadata) || ($metadata['format'] ?? null) !== 1 || !is_array($metadata['modules'] ?? null)) { throw new RuntimeException('Invalid catalog shape.'); }
$encoded = trim((string) (getenv('TINYCAT_UPDATE_SIGNING_KEY') ?: file_get_contents($key)));
$secret = base64_decode($encoded, true);
if (!is_string($secret) || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) { throw new RuntimeException('A valid Ed25519 signing key is required.'); }
try { $signature = base64_encode(sodium_crypto_sign_detached("tinycat.module-catalog.v1\n" . $bytes, $secret)) . "\n"; }
finally { sodium_memzero($secret); unset($encoded); }
if (file_put_contents($output, $signature, LOCK_EX) !== strlen($signature)) { throw new RuntimeException('Cannot write catalog signature.'); }
echo "Signed module catalog.\n";
