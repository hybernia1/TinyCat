<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$path = $argv[1] ?? '';
if ($argc !== 2 || !stream_is_local($path) || !is_file($path) || !is_readable($path)) {
    fwrite(STDERR, "Usage: php tools/maintenance/debug-summary.php <local-debug.log>\n");
    exit(1);
}

// Keep the evidence append-only. Group exact diagnostics except for volatile feed run IDs.
$groups = [];
$invalid = 0;
foreach (new SplFileObject($path, 'rb') as $line) {
    if ($line === false || trim($line) === '') { continue; }
    $entry = json_decode($line, true);
    if (!is_string($entry['message'] ?? null) || !is_string($entry['level'] ?? null)
        || !is_string($entry['file'] ?? null) || !is_int($entry['line'] ?? null)
        || !is_string($entry['time'] ?? null) || !preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/D', $entry['time'])) {
        $invalid++;
        continue;
    }
    $message = $entry['message'];
    $category = 'other';
    if (preg_match('/^Feed source=(\d+) run=\d+ stage=(fetch|unsupported|unusable|publish): /', $message, $match)) {
        $category = 'feed:' . $match[1] . ':' . $match[2];
        $message = substr($message, strlen($match[0]));
    } elseif (preg_match('/^SQLSTATE\[(\w+)\] \[(\d+)\]/', $message, $match)) {
        $category = 'sql:' . $match[1] . ':' . $match[2];
    }
    $key = hash('sha256', serialize([$entry['level'], $entry['file'], $entry['line'], $entry['exception'] ?? null, $category, $message]));
    $time = $entry['time'];
    $groups[$key] ??= [
        'id' => substr($key, 0, 12), 'category' => $category, 'level' => $entry['level'],
        'origin' => basename(str_replace('\\', '/', $entry['file'])) . ':' . $entry['line'],
        'count' => 0, 'first' => $time, 'last' => $time,
    ];
    $groups[$key]['count']++;
    $groups[$key]['first'] = min($time, $groups[$key]['first']);
    $groups[$key]['last'] = max($time, $groups[$key]['last']);
}
usort($groups, static fn (array $a, array $b): int => $b['count'] <=> $a['count']);
echo json_encode(['records' => array_sum(array_column($groups, 'count')), 'invalid' => $invalid, 'groups' => $groups], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
