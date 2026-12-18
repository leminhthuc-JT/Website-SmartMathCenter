<?php
// Lint toàn bộ file PHP của dự án: php database/scripts/lint.php (chạy trong container app)
$roots = [__DIR__ . '/../../app', __DIR__ . '/../../routes', __DIR__ . '/../../bootstrap', __DIR__ . '/../../config'];
$bad = 0;
$checked = 0;
foreach ($roots as $root) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $checked++;
        exec('php -l ' . escapeshellarg($file->getPathname()) . ' 2>&1', $out, $code);
        if ($code !== 0) {
            $bad++;
            echo implode(PHP_EOL, $out), PHP_EOL;
        }
        $out = [];
    }
}
echo $bad === 0 ? "ALL_PHP_OK ($checked files)" . PHP_EOL : "PHP_ERRORS ($bad files)" . PHP_EOL;
