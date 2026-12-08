<?php

function s3php_main(): void
{
    @ini_set('display_errors', '0');
    @ini_set('html_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_WARNING);
    @ini_set('default_charset', ''); // PHP would append ";charset=" to text/* Content-Types
    @ini_set('zlib.output_compression', '0');

    Req::init();
    global $S3PHP_CONFIG;
    $cfgFile = app_dir() . '/config.php';
    if (!is_file($cfgFile)) {
        $S3PHP_CONFIG = [];
        setup_handle();
        return;
    }
    $S3PHP_CONFIG = require $cfgFile;
    if (!is_array($S3PHP_CONFIG) || empty($S3PHP_CONFIG['data_dir'])) {
        http_response_code(500);
        echo 'Invalid config.php';
        return;
    }
    if (!empty($S3PHP_CONFIG['debug'])) error_reporting(E_ALL);

    try {
        $p = Req::$path;
        if ($p === '/_admin' || str_starts_with($p, '/_admin/')) {
            admin_handle();
        } elseif (str_starts_with($p, '/_setup')) {
            http_response_code(404);
            header('Content-Type: text/plain');
            echo "Setup already done. Delete config.php to run it again.";
        } elseif ($p === '/' && Req::$method === 'GET' && !Req::header('authorization') && !Req::has('X-Amz-Algorithm')
            && str_contains(Req::header('accept', ''), 'text/html')) {
            // A person opened the endpoint in a browser: send them to the panel.
            header('Location: ' . admin_url('/'), true, 302);
        } else {
            s3_handle();
        }
    } catch (S3Error $e) {
        send_error($e);
    } catch (Throwable $e) {
        log_error($e);
        send_error(s3err('InternalError', cfg('debug') ? ['Message' => $e->getMessage()] : []));
    }
    try {
        gc_maybe();
    } catch (Throwable $e) {
        log_error($e);
    }
}
