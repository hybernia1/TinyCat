<?php
declare(strict_types=1);

require_once __DIR__ . '/../../support/cache-isolation.php';
[$script, $directory, $id, $mode, $cost] = $argv;
if (preg_match('/^[a-z]+$/D', $id) !== 1 || !is_dir($directory)) { throw new RuntimeException('Invalid scheduler fixture.'); }
$change = static function (bool $start) use ($directory, $id, $cost): void {
    $file = fopen($directory . '/state.json', 'c+');
    if ($file === false || !flock($file, LOCK_EX)) { throw new RuntimeException('Cannot lock scheduler fixture state.'); }
    try {
        $source = stream_get_contents($file);
        $state = $source === '' ? ['active' => 0, 'peak' => 0, 'events' => [], 'caches' => []] : json_decode($source, true, 32, JSON_THROW_ON_ERROR);
        $state['active'] += ($start ? 1 : -1) * (int) $cost;
        $state['peak'] = max($state['peak'], $state['active']);
        $state['events'][] = [$id, $start ? 'start' : 'finish'];
        $state['caches'][$id] = getenv('TINYCAT_CACHE_DIRECTORY');
        rewind($file); ftruncate($file, 0); fwrite($file, json_encode($state, JSON_THROW_ON_ERROR)); fflush($file);
    } finally { flock($file, LOCK_UN); fclose($file); }
};
$change(true);
file_put_contents($directory . '/' . $id . '.started', 'yes');
$exit = 0;
try {
    if ($mode === 'pair' || $mode === 'fail') {
        $peer = $id === 'a' ? 'b' : 'a'; $deadline = microtime(true) + 8;
        while (!is_file($directory . '/' . $peer . '.started') && microtime(true) < $deadline) { usleep(10000); }
        if (!is_file($directory . '/' . $peer . '.started')) { throw new RuntimeException('A peer must start before this fixture can finish.'); }
    }
    if ($mode === 'slow') {
        $deadline = microtime(true) + 8;
        while (!is_file($directory . '/a.started') && microtime(true) < $deadline) { usleep(10000); }
        usleep(300000);
    } else { usleep(100000); }
    if ($mode === 'fail') { $exit = 7; }
    echo ($mode === 'skip' ? 'SKIP intentional worker capability' : ($exit === 0 ? 'PASS worker ' : 'FAIL injected worker ')) . $id . "\n";
} catch (Throwable $error) { fwrite(STDERR, $error->getMessage() . "\n"); $exit = 9; }
finally { $change(false); file_put_contents($directory . '/' . $id . '.finished', 'yes'); }
exit($exit);
