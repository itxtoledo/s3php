<?php
// Joins src/*.php into dist/index.php (single-file install) and copies the .htaccess.
$out = "<?php\n/*\n * S3PHP - S3-compatible object storage in one PHP file. Built " . gmdate('Y-m-d H:i') . " UTC.\n"
     . " * Upload index.php and .htaccess to any PHP 8.1+ host and open it in a browser.\n */\n";
foreach (glob(__DIR__ . '/src/*.php') as $f) {
    $code = file_get_contents($f);
    $code = preg_replace('/^<\?php\s*/', '', $code);
    $out .= "\n/* ===== " . basename($f) . " ===== */\n" . $code;
}
$out .= "\ns3php_main();\n";
@mkdir(__DIR__ . '/dist', 0755, true);
file_put_contents(__DIR__ . '/dist/index.php', $out);
copy(__DIR__ . '/htaccess.txt', __DIR__ . '/dist/.htaccess');
echo "dist/index.php: " . number_format(strlen($out)) . " bytes\n";
