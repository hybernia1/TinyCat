<?php
declare(strict_types=1);
require_once __DIR__ . '/../support/cache-isolation.php';
$source = dirname(__DIR__, 2);
$root = TinyCat\Tools\Workspace::directory('tests/exports-' . bin2hex(random_bytes(6)));
$copy = static function (string $from, string $to) use (&$copy): void {
    if (is_file($from)) { copy($from, $to); return; }
    if (!is_dir($to)) { mkdir($to, 0700, true); }
    foreach (scandir($from) ?: [] as $entry) { if ($entry !== '.' && $entry !== '..') { $copy($from . '/' . $entry, $to . '/' . $entry); } }
};
$copy($source . '/App/Core', $root . '/App/Core');
mkdir($root . '/App/Modules/ExportFixture/src', 0700, true);
copy($source . '/tests/fixtures/exports/Module.php', $root . '/App/Modules/ExportFixture/src/Module.php');
$manifest = ['format' => 1, 'coreApi' => 1, 'id' => 'fixture.exports', 'httpNamespace' => 'fixture-exports', 'namespace' => 'TinyCat\\Fixture\\Exports\\', 'requires' => [], 'providers' => ['routes' => 'TinyCat\\Fixture\\Exports\\Module', 'contributions' => 'TinyCat\\Fixture\\Exports\\Module'], 'resources' => new stdClass(), 'distribution' => ['product' => 'fixture.exports', 'legacy' => false, 'required' => [], 'artifact' => 'fixture']];
file_put_contents($root . '/App/Modules/ExportFixture/module.json', json_encode($manifest, JSON_THROW_ON_ERROR));
define('TINYCAT', true); require $root . '/App/Core/Runtime/autoload.php';
use TinyCat\Core\Exports\{Service, Context, Plan, Format, Table, Document, Policy, Lifetime, Temporary, Result};
use TinyCat\Core\Files\FileStorage;
use TinyCat\Core\Modules\{Loader, Resources, Registrations, Registries, Contributions, ExportDefinition, Distribution, Deployment};
$checks = 0;
$assert = static function (bool $ok, string $message) use (&$checks): void { $checks++; if (!$ok) { throw new RuntimeException($message); } };
$selection = ['fixture.exports' => 'App/Modules/ExportFixture/module.json'];
$loader = Loader::fromSelection($root, $selection); Resources::configure($loader->catalog);
$registry = $loader->registries(); Registrations::configure($registry);
$assert(($GLOBALS['export_preparations'] ?? 0) === 0 && !class_exists(TinyCat\Core\Exports\ThirdParty\tFPDF::class, false), 'Registration never prepares data or loads codecs');
$assert($registry->owner('export', 'fixture.table') === 'fixture.exports', 'Export ownership is registered');
try { new Registries(['one' => new Contributions(exports: $registry->entries->exports), 'two' => new Contributions(exports: $registry->entries->exports)]); $assert(false, 'Duplicate export accepted'); }
catch (InvalidArgumentException) {}
try { Service::generate('fixture.table', new Context()); $assert(false, 'Unauthorized export accepted'); }
catch (TinyCat\Http\HttpException $error) { $assert($error->status === 403 && ($GLOBALS['export_preparations'] ?? 0) === 0, 'Authorization runs before data queries'); }
$result = Service::generate('fixture.table', new Context(['role' => 'admin']));
$csv = file_get_contents($result->path);
$assert(str_starts_with($csv, "\xEF\xBB\xBF") && str_contains($csv, 'Žluťoučký kůň') && str_contains($csv, "'=1+1"), 'CSV preserves UTF-8 and escapes spreadsheet formulas');
$downloadPath = $result->path; unset($result);
$assert(!is_file($downloadPath), 'Download-only handle releases output when discarded by the request');
Registrations::configure(new Registries());
try { Service::generate('fixture.table', new Context(['role' => 'admin'])); $assert(false, 'Inactive export accepted'); }
catch (InvalidArgumentException) {}
Registrations::configure($registry);
$rows = [['00123', 123, 12.5, true, null, '=SUM(A1)', '<tag>&text']];
$table = new Table(['Identifier', 'Integer', 'Decimal', 'Flag', 'Empty', 'Text', 'Escaped'], $rows);
$xlsx = Service::render(new Plan(Format::Xlsx, 'tabulka.xlsx', $table, new Policy(Lifetime::Temporary)));
$zip = new ZipArchive(); $assert($zip->open($xlsx->path) === true, 'XLSX is a readable ZIP');
$sheet = $zip->getFromName('xl/worksheets/sheet1.xml'); $dom = new DOMDocument();
$assert(is_string($sheet) && $dom->loadXML($sheet), 'XLSX worksheet is valid XML');
$xpath = new DOMXPath($dom); $xpath->registerNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
$assert($xpath->evaluate('string(//s:c[@r="A2"]/@t)') === 'inlineStr' && $xpath->evaluate('string(//s:c[@r="A2"]/s:is/s:t)') === '00123', 'XLSX preserves identifier strings');
$assert($xpath->evaluate('string(//s:c[@r="B2"]/s:v)') === '123' && $xpath->evaluate('string(//s:c[@r="D2"]/@t)') === 'b', 'XLSX preserves numeric and boolean types');
$assert($xpath->query('//s:f')->length === 0 && str_contains($sheet, '=SUM(A1)') && str_contains($sheet, '&lt;tag&gt;&amp;text'), 'XLSX strings never become formulas or markup');
$zip->close(); copy($xlsx->path, $root . '/sample.xlsx'); $xlsx->discard();
define('_TTF_MAC_HEADER', true); // Unrelated PDF consumers may already define the upstream global.
define('FPDF_FONTPATH', $root . '/not-an-export-font-directory/');
define('_SYSTEM_TTFONTS', $root . '/not-an-export-system-font-directory/');
$pdfRows = []; for ($i = 1; $i <= 120; $i++) { $pdfRows[] = ['Položka ' . $i . ' - příliš Žluťoučký kůň', $i, '1 234,50 Kč']; }
$pdfRows[0][0] = str_repeat('Long item description with multiple words and wrapped lines. ', 4);
$pdf = Service::render(new Plan(Format::Pdf, 'dokument.pdf', new Document('Přehled objednávek', ['Ukázka obecného dokumentu. Údaje a výpočty připravuje vlastník.', new Table(['Popis', 'Počet', 'Částka'], $pdfRows), 'Celkem: 148 140,00 Kč']), new Policy(Lifetime::Temporary)));
$bytes = file_get_contents($pdf->path);
$assert(str_starts_with($bytes, '%PDF-') && preg_match_all('~/Type /Page\b~', $bytes) >= 3, 'Unicode PDF creates multiple pages');
copy($pdf->path, $root . '/sample.pdf'); $pdf->discard();
$vendor = $root . '/App/Core/Exports/ThirdParty/tfpdf';
$provenance = json_decode(file_get_contents($vendor . '/upstream.json'), true, 512, JSON_THROW_ON_ERROR);
foreach ($provenance['installed_files'] as $name => $hash) { $assert(hash_file('sha256', $vendor . '/' . $name) === $hash, 'Bundled codec provenance: ' . $name); }
$assert((glob($vendor . '/font/unifont/*.mtx.php') ?: []) === [] && (glob($vendor . '/font/unifont/*.cw*') ?: []) === [], 'PDF generation never creates source caches');
$files = new FileStorage('storage/fixture-exports', '', 'fixture.exports', 'bin');
$stored = Service::render(new Plan(Format::Csv, 'stored.csv', new Table(['Value'], [['retained']]), new Policy(Lifetime::Stored, storage: $files)));
$assert($stored->storedPath !== null && $stored->expiresAt === null && $stored->lifetime === Lifetime::Stored, 'Stored output has an owner-relative identity without expiry');
$storedMetadata = $stored->metadata();
$reopened = Result::openStored($files, $storedMetadata['identity'], $storedMetadata['filename'], Format::Csv);
$assert(file_get_contents($reopened->path) === file_get_contents($stored->path) && !str_contains(json_encode($storedMetadata), $root), 'Owner metadata reopens a stored export without exposing physical paths');
try { Result::openStored($files, '../escape', 'stored.csv', Format::Csv); $assert(false, 'Stored path traversal accepted'); }
catch (RuntimeException) {}
foreach (['../unsafe.csv', "bad\r\nheader.csv"] as $filename) {
    try { new Plan(Format::Csv, $filename, new Table(['Value'], [])); $assert(false, 'Unsafe attachment filename accepted'); }
    catch (InvalidArgumentException) {}
}
$assert(_TTF_MAC_HEADER === true && constant('TinyCat\\Core\\Exports\\ThirdParty\\_TTF_MAC_HEADER') === false, 'The bundled font constant is private and preserves other PDF consumers');
$assert(!class_exists('tFPDF', false) && !class_exists('TTFontFile', false), 'Bundled codec does not pollute application global classes');
// Installed inactive owner still protects references, independent of export availability.
$plan = Distribution::describe($root, 'fixture.exports', $selection, []); file_put_contents($root . '/App/distribution.json', json_encode($plan, JSON_THROW_ON_ERROR));
Deployment::write($root, $plan, [], ['fixture.exports'], TinyCat\Support\Version::CURRENT);
$inactive = Loader::fromSelection($root, []); Resources::configure($inactive->catalog); Registrations::configure($inactive->registries());
$GLOBALS['export_references'] = [$stored->storedPath]; $stored->discard();
$assert(is_file($stored->path), 'Installed inactive owner protects a stored export');
$GLOBALS['export_references'] = []; $stored->discard(); $assert(!is_file($stored->path), 'After-commit release permits stored export removal');
$temporary = Service::render(new Plan(Format::Csv, 'tmp.csv', new Table(['Name'], [['temporary']]), new Policy(Lifetime::Temporary, ttl: 60)));
$assert(is_file($temporary->path) && $temporary->expiresAt > time(), 'Temporary output survives result disposal until explicit expiry');
$meta = $temporary->metadata();
$reopenedTemporary = Result::openTemporary($meta['identity'], $meta['filename'], Format::Csv);
$assert($reopenedTemporary->path === $temporary->path && $reopenedTemporary->expiresAt === $temporary->expiresAt, 'Owner can reopen a nonexpired temporary export');
$tempPath = $temporary->path; unset($temporary); $assert(is_file($tempPath), 'Temporary lifetime survives the request handle');
$expired = Temporary::directory() . '/' . (time() - 2) . '-' . str_repeat('a', 32) . '.bin'; file_put_contents($expired, 'expired');
$unknown = Temporary::directory() . '/keep.txt'; file_put_contents($unknown, 'unknown'); touch($unknown, time() - 999999);
$abandoned = Temporary::directory() . '/.tinycat-write-Abandoned.sheet'; file_put_contents($abandoned, 'partial'); touch($abandoned, time() - 172801);
Temporary::cleanup(1000);
$assert(!is_file($expired) && !is_file($abandoned) && is_file($tempPath) && is_file($unknown), 'Cleanup removes recognized expired outputs and abandoned preparations only');
$expiredHandle = new Result($tempPath, 'tmp.csv', Format::Csv, Lifetime::Temporary, 1, time() - 1);
try { $expiredHandle->download(); $assert(false, 'Expired output was downloadable'); }
catch (TinyCat\Http\HttpException $error) { $assert($error->status === 410, 'Expired output is refused before streaming'); }
foreach ([new Policy(maxRows: 1), new Policy(maxBytes: 8)] as $policy) {
    $before = glob(Temporary::directory() . '/*') ?: [];
    try { Service::render(new Plan(Format::Csv, 'limited.csv', new Table(['Column'], [['first'], ['second']]), $policy)); $assert(false, 'Export limit was ignored'); }
    catch (LengthException) { $assert((glob(Temporary::directory() . '/*') ?: []) === $before, 'Failed export never publishes a partial result'); }
}
$failingBundle = new Contributions(exports: [new ExportDefinition('fixture.failed-auth', static function (Context $context): bool { throw new RuntimeException('authorization storage failed'); }, static function (Context $context): Plan { throw new LogicException('Preparation must never run'); })]);
Registrations::configure(new Registries(['fixture.exports' => $failingBundle]));
try { Service::generate('fixture.failed-auth', new Context()); $assert(false, 'Authorization failure was ignored'); }
catch (RuntimeException $error) { $assert($error->getMessage() === 'authorization storage failed', 'Operational authorization failure propagates before preparation'); }
Registrations::configure($inactive->registries());
$throwing = static function (): Generator { yield ['first']; throw new RuntimeException('owner row failure'); };
try { Service::render(new Plan(Format::Xlsx, 'failure.xlsx', new Table(['Column'], $throwing()))); $assert(false, 'Owner failure was swallowed'); }
catch (RuntimeException $error) { $assert($error->getMessage() === 'owner row failure', 'Owner generator failure retains original cause'); }
$assert((glob(Temporary::directory() . '/.tinycat-write-*') ?: []) === [], 'Failure removes staging and XML scratch files');
// Real HTTP worker proves binary headers/body/HEAD and completion cleanup; no live installation writes.
$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error); if ($socket === false) { throw new RuntimeException($error); }
$address = stream_socket_get_name($socket, false); fclose($socket);
putenv('TINYCAT_EXPORT_FIXTURE_ROOT=' . $root);
$process = proc_open([PHP_BINARY, '-S', $address, $source . '/tests/fixtures/exports/http-worker.php'], [['pipe', 'r'], ['file', $root . '/http.log', 'a'], ['file', $root . '/http.log', 'a']], $pipes, $root);
if (!is_resource($process)) { throw new RuntimeException('Could not start export HTTP worker.'); } fclose($pipes[0]);
try {
    for ($attempt = 0; $attempt < 100; $attempt++) { $probe = @stream_socket_client('tcp://' . $address, $errno, $error, 0.1); if ($probe !== false) { fclose($probe); break; } usleep(20000); }
    foreach (['GET', 'HEAD'] as $method) {
        $headers = []; $curl = curl_init('http://' . $address . '/download');
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => ['Authorization: Bearer fixture-admin'], CURLOPT_NOBODY => $method === 'HEAD', CURLOPT_HEADERFUNCTION => static function ($curl, string $header) use (&$headers): int { if (str_contains($header, ':')) { [$key, $value] = explode(':', $header, 2); $headers[strtolower($key)] = trim($value); } return strlen($header); }]);
        $body = curl_exec($curl); $status = curl_getinfo($curl, CURLINFO_HTTP_CODE); curl_close($curl);
        $assert($status === 200 && str_starts_with($headers['content-type'] ?? '', 'text/csv') && ($headers['x-content-type-options'] ?? '') === 'nosniff', 'HTTP export has binary content type and nosniff');
        $assert(str_contains($headers['content-disposition'] ?? '', "filename*=UTF-8''p%C5%99ehled.csv") && str_contains($headers['cache-control'] ?? '', 'no-store'), 'HTTP export uses safe UTF-8 attachment name and private cache policy');
        $assert($method === 'HEAD' ? $body === '' : $body === $csv, 'GET bytes and HEAD semantics match');
        $assert(!is_file(trim(file_get_contents($root . '/last-output.txt'))), 'HTTP completion deletes download-only output');
    }
    $curl = curl_init('http://' . $address . '/download'); curl_setopt($curl, CURLOPT_RETURNTRANSFER, true); $body = curl_exec($curl); $status = curl_getinfo($curl, CURLINFO_HTTP_CODE); curl_close($curl);
    $assert($status === 403 && str_contains($body, 'export_forbidden'), 'HTTP fixture refuses unauthorized export');
} finally { proc_terminate($process); proc_close($process); putenv('TINYCAT_EXPORT_FIXTURE_ROOT'); }
echo "PASS exports, codecs, lifecycle, references and HTTP ($checks checks); workspace: $root\n";
