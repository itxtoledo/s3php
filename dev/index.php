<?php
// Development entry: php -S 127.0.0.1:8080 dev/index.php
define('S3PHP_APP_DIR', __DIR__);
foreach (glob(__DIR__ . '/../src/*.php') as $f) require $f;
s3php_main();
