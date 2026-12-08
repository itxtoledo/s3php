<?php
/*
 * S3PHP - an S3-compatible object storage server in a single PHP file.
 * Stores everything on the local disk. No database.
 */

const S3PHP_VERSION = '1.0.0';
const S3_NS = 'http://s3.amazonaws.com/doc/2006-03-01/';
const EMPTY_SHA256 = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';

/* ---------------------------------------------------------------- errors */

class S3Error extends Exception
{
    public int $status;
    public string $s3code;
    public array $extra;

    public function __construct(string $code, string $message = '', int $status = 400, array $extra = [])
    {
        parent::__construct($message !== '' ? $message : $code);
        $this->s3code = $code;
        $this->status = $status;
        $this->extra = $extra;
    }
}

function s3err(string $code, array $extra = []): S3Error
{
    static $map = [
        'AccessDenied' => [403, 'Access Denied'],
        'BadDigest' => [400, 'The Content-MD5 or checksum you specified did not match what we received.'],
        'BucketAlreadyExists' => [409, 'The requested bucket name is not available.'],
        'BucketAlreadyOwnedByYou' => [409, 'Your previous request to create the named bucket succeeded and you already own it.'],
        'BucketNotEmpty' => [409, 'The bucket you tried to delete is not empty.'],
        'EntityTooLarge' => [400, 'Your proposed upload exceeds the maximum allowed size.'],
        'EntityTooSmall' => [400, 'Your proposed upload is smaller than the minimum allowed object size.'],
        'IncompleteBody' => [400, 'You did not provide the number of bytes specified by the Content-Length HTTP header.'],
        'InternalError' => [500, 'We encountered an internal error. Please try again.'],
        'InvalidAccessKeyId' => [403, 'The AWS Access Key Id you provided does not exist in our records.'],
        'InvalidArgument' => [400, 'Invalid Argument'],
        'InvalidBucketName' => [400, 'The specified bucket is not valid.'],
        'InvalidDigest' => [400, 'The Content-MD5 you specified is not valid.'],
        'InvalidPart' => [400, 'One or more of the specified parts could not be found.'],
        'InvalidPartOrder' => [400, 'The list of parts was not in ascending order.'],
        'InvalidRange' => [416, 'The requested range is not satisfiable'],
        'InvalidRequest' => [400, 'Invalid Request'],
        'InvalidObjectState' => [403, 'The operation is not valid for the current state of the object.'],
        'KeyTooLongError' => [400, 'Your key is too long.'],
        'MalformedXML' => [400, 'The XML you provided was not well-formed or did not validate against our published schema.'],
        'MalformedPOSTRequest' => [400, 'The body of your POST request is not well-formed multipart/form-data.'],
        'MethodNotAllowed' => [405, 'The specified method is not allowed against this resource.'],
        'MissingContentLength' => [411, 'You must provide the Content-Length HTTP header.'],
        'NoSuchBucket' => [404, 'The specified bucket does not exist'],
        'NoSuchBucketPolicy' => [404, 'The bucket policy does not exist'],
        'NoSuchCORSConfiguration' => [404, 'The CORS configuration does not exist'],
        'NoSuchKey' => [404, 'The specified key does not exist.'],
        'NoSuchLifecycleConfiguration' => [404, 'The lifecycle configuration does not exist'],
        'NoSuchTagSet' => [404, 'The TagSet does not exist'],
        'NoSuchUpload' => [404, 'The specified multipart upload does not exist.'],
        'NoSuchWebsiteConfiguration' => [404, 'The specified bucket does not have a website configuration'],
        'NotImplemented' => [501, 'A header or query you provided implies functionality that is not implemented.'],
        'PreconditionFailed' => [412, 'At least one of the preconditions you specified did not hold'],
        'RequestTimeTooSkewed' => [403, 'The difference between the request time and the server\'s time is too large.'],
        'SignatureDoesNotMatch' => [403, 'The request signature we calculated does not match the signature you provided. Check your key and signing method.'],
        'ServerSideEncryptionConfigurationNotFoundError' => [404, 'The server side encryption configuration was not found'],
        'ObjectLockConfigurationNotFoundError' => [404, 'Object Lock configuration does not exist for this bucket'],
        'OwnershipControlsNotFoundError' => [404, 'The bucket ownership controls were not found'],
        'NoSuchPublicAccessBlockConfiguration' => [404, 'The public access block configuration was not found'],
        'XAmzContentSHA256Mismatch' => [400, 'The provided \'x-amz-content-sha256\' header does not match what was computed.'],
        'AuthorizationHeaderMalformed' => [400, 'The authorization header is malformed.'],
        'AuthorizationQueryParametersError' => [400, 'Error parsing the X-Amz-Credential parameter.'],
        'ExpiredToken' => [400, 'The provided token has expired.'],
        'TooManyBuckets' => [400, 'You have attempted to create more buckets than allowed.'],
        'SlowDown' => [503, 'Please reduce your request rate.'],
        'InvalidStorageClass' => [400, 'The storage class you specified is not valid.'],
    ];
    [$status, $msg] = $map[$code] ?? [400, $code];
    if (isset($extra['Message'])) {
        $msg = $extra['Message'];
        unset($extra['Message']);
    }
    return new S3Error($code, $msg, $status, $extra);
}

/* ---------------------------------------------------------------- helpers */

function app_dir(): string
{
    return defined('S3PHP_APP_DIR') ? S3PHP_APP_DIR : __DIR__;
}

function cfg(?string $key = null, $default = null)
{
    global $S3PHP_CONFIG;
    if ($key === null) return $S3PHP_CONFIG;
    return $S3PHP_CONFIG[$key] ?? $default;
}

function data_dir(string $sub = ''): string
{
    $d = rtrim(cfg('data_dir'), '/');
    return $sub === '' ? $d : $d . '/' . $sub;
}

function iso8601($ts): string
{
    $ts = (float)$ts;
    $ms = (int)round(($ts - floor($ts)) * 1000);
    if ($ms >= 1000) $ms = 999;
    return gmdate('Y-m-d\TH:i:s', (int)floor($ts)) . sprintf('.%03dZ', $ms);
}

function http_date($ts): string
{
    return gmdate('D, d M Y H:i:s', (int)$ts) . ' GMT';
}

function x($s): string
{
    return htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function utf8_valid(string $s): bool
{
    return $s === '' || preg_match('//u', $s) === 1;
}

function is_hex(string $s): bool
{
    return $s !== '' && preg_match('/^[0-9a-fA-F]+$/', $s) === 1;
}

function is_digits(string $s): bool
{
    return $s !== '' && preg_match('/^[0-9]+$/', $s) === 1;
}

function random_hex(int $bytes): string
{
    return bin2hex(random_bytes($bytes));
}

function random_alnum(int $len, string $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789'): string
{
    $out = '';
    $max = strlen($chars) - 1;
    for ($i = 0; $i < $len; $i++) $out .= $chars[random_int(0, $max)];
    return $out;
}

function request_id(): string
{
    static $id = null;
    if ($id === null) $id = strtoupper(random_hex(8));
    return $id;
}

/** Atomically writes a file (tmp + rename). */
function file_put_atomic(string $path, string $data): void
{
    $dir = dirname($path);
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $tmp = $dir . '/.tmp-' . random_hex(6);
    if (@file_put_contents($tmp, $data, LOCK_EX) === false) {
        throw new RuntimeException("cannot write $path");
    }
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        throw new RuntimeException("cannot rename to $path");
    }
}

function json_read(string $path, $default = null)
{
    if (!is_file($path)) return $default;
    $raw = @file_get_contents($path);
    if ($raw === false) return $default;
    $v = json_decode($raw, true);
    return $v === null ? $default : $v;
}

function json_write(string $path, $value): void
{
    file_put_atomic($path, json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

/** Runs $fn while holding an exclusive lock named $name. */
function with_lock(string $name, callable $fn)
{
    $dir = data_dir('locks');
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $fp = fopen($dir . '/' . preg_replace('/[^a-zA-Z0-9_.-]/', '_', $name) . '.lock', 'c');
    if (!$fp) return $fn();
    flock($fp, LOCK_EX);
    try {
        return $fn();
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}

function rrmdir(string $dir): void
{
    if (!is_dir($dir) || is_link($dir)) {
        @unlink($dir);
        return;
    }
    foreach (scandir($dir) ?: [] as $e) {
        if ($e === '.' || $e === '..') continue;
        rrmdir($dir . '/' . $e);
    }
    @rmdir($dir);
}

function ini_bytes($v): int
{
    $v = trim((string)$v);
    if ($v === '' || $v === '-1') return -1;
    $n = (int)$v;
    switch (strtolower(substr($v, -1))) {
        case 'g': $n *= 1024;
        case 'm': $n *= 1024;
        case 'k': $n *= 1024;
    }
    return $n;
}

function human_bytes($n): string
{
    $n = (float)$n;
    $u = ['B', 'KB', 'MB', 'GB', 'TB'];
    $i = 0;
    while ($n >= 1024 && $i < count($u) - 1) {
        $n /= 1024;
        $i++;
    }
    return ($i === 0 ? (string)(int)$n : number_format($n, 1)) . ' ' . $u[$i];
}

/** Matches a string against a glob with only '*' and '?' wildcards. */
function wildcard_match(string $pattern, string $subject): bool
{
    $re = '/^' . str_replace(['\*', '\?'], ['.*', '.'], preg_quote($pattern, '/')) . '$/s';
    return (bool)preg_match($re, $subject);
}

/** Extension -> mime type, used when a client does not send Content-Type (admin uploads). */
function guess_mime(string $name): string
{
    static $m = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp',
        'svg' => 'image/svg+xml', 'avif' => 'image/avif', 'bmp' => 'image/bmp', 'ico' => 'image/x-icon',
        'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mov' => 'video/quicktime', 'mkv' => 'video/x-matroska',
        'mp3' => 'audio/mpeg', 'wav' => 'audio/wav', 'ogg' => 'audio/ogg', 'm4a' => 'audio/mp4', 'flac' => 'audio/flac',
        'pdf' => 'application/pdf', 'zip' => 'application/zip', 'gz' => 'application/gzip', 'tar' => 'application/x-tar',
        'json' => 'application/json', 'xml' => 'application/xml', 'js' => 'text/javascript', 'mjs' => 'text/javascript',
        'css' => 'text/css', 'html' => 'text/html', 'htm' => 'text/html', 'txt' => 'text/plain', 'md' => 'text/markdown',
        'csv' => 'text/csv', 'log' => 'text/plain', 'wasm' => 'application/wasm', 'woff2' => 'font/woff2', 'woff' => 'font/woff',
        'ttf' => 'font/ttf', 'otf' => 'font/otf',
    ];
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    return $m[$ext] ?? 'application/octet-stream';
}

/* ---------------------------------------------------------------- request */

final class Req
{
    public static string $method = 'GET';
    /** Raw path (still percent-encoded), without the install base path. */
    public static string $path = '/';
    /** Raw path as the client sent it (used for signing). */
    public static string $rawPath = '/';
    /** Raw query string. */
    public static string $rawQuery = '';
    /** Decoded query parameters (keys keep dots and spaces, unlike $_GET). */
    public static array $query = [];
    /** Lowercased header name => value. */
    public static array $headers = [];
    /** Base path where the app is installed, e.g. "" or "/s3". */
    public static string $base = '';
    /** True when served without rewrite as /index.php/... */
    public static bool $viaIndex = false;

    public static function init(): void
    {
        self::$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $qpos = strpos($uri, '?');
        $rawPath = $qpos === false ? $uri : substr($uri, 0, $qpos);
        // Some clients send an absolute URI.
        if (preg_match('#^https?://[^/]+(/.*)?$#i', $rawPath, $m)) $rawPath = $m[1] ?? '/';
        self::$rawPath = $rawPath === '' ? '/' : $rawPath;
        self::$rawQuery = $qpos === false ? '' : substr($uri, $qpos + 1);
        self::$query = self::parseQuery(self::$rawQuery);

        // Work out the install base path from the script name.
        $script = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
        $scriptDir = rtrim(str_replace('\\', '/', dirname($script)), '/');
        $path = self::$rawPath;
        $decodedPath = rawurldecode($path);
        if ($script !== '' && (str_starts_with($decodedPath, $script . '/') || $decodedPath === $script)) {
            // /dir/index.php/bucket/key  (no rewrite available)
            self::$base = $script;
            self::$viaIndex = true;
            $path = substr($path, strlen(self::encodedPrefixLen($path, $script)));
        } elseif ($scriptDir !== '' && (str_starts_with($decodedPath, $scriptDir . '/') || $decodedPath === $scriptDir)) {
            self::$base = $scriptDir;
            $path = substr($path, strlen(self::encodedPrefixLen($path, $scriptDir)));
        }
        if ($path === '' || $path === false) $path = '/';
        if ($path[0] !== '/') $path = '/' . $path;
        self::$path = $path;

        self::$headers = self::readHeaders();
    }

    /** Returns the raw (encoded) prefix of $raw that decodes to $decodedPrefix. */
    private static function encodedPrefixLen(string $raw, string $decodedPrefix): string
    {
        // Walk the raw path char by char until the decoded form matches the prefix length.
        $out = '';
        $dec = '';
        $i = 0;
        $n = strlen($raw);
        while ($i < $n && strlen($dec) < strlen($decodedPrefix)) {
            if ($raw[$i] === '%' && $i + 2 < $n + 1 && is_hex(substr($raw, $i + 1, 2))) {
                $out .= substr($raw, $i, 3);
                $dec .= chr(hexdec(substr($raw, $i + 1, 2)));
                $i += 3;
            } else {
                $out .= $raw[$i];
                $dec .= $raw[$i];
                $i++;
            }
        }
        return $out;
    }

    public static function parseQuery(string $qs): array
    {
        $out = [];
        if ($qs === '') return $out;
        foreach (explode('&', $qs) as $pair) {
            if ($pair === '') continue;
            $eq = strpos($pair, '=');
            if ($eq === false) {
                $k = rawurldecode(str_replace('+', '%20', $pair));
                $v = '';
            } else {
                $k = rawurldecode(str_replace('+', '%20', substr($pair, 0, $eq)));
                $v = rawurldecode(str_replace('+', '%20', substr($pair, $eq + 1)));
            }
            $out[$k] = $v;
        }
        return $out;
    }

    private static function readHeaders(): array
    {
        $h = [];
        foreach ($_SERVER as $k => $v) {
            if (str_starts_with($k, 'HTTP_')) {
                $h[strtolower(str_replace('_', '-', substr($k, 5)))] = (string)$v;
            }
        }
        if (function_exists('getallheaders')) {
            foreach (getallheaders() ?: [] as $k => $v) $h[strtolower($k)] = (string)$v;
        }
        if (isset($_SERVER['CONTENT_TYPE'])) $h['content-type'] = $_SERVER['CONTENT_TYPE'];
        if (isset($_SERVER['CONTENT_LENGTH']) && $_SERVER['CONTENT_LENGTH'] !== '') $h['content-length'] = $_SERVER['CONTENT_LENGTH'];
        if (!isset($h['authorization'])) {
            foreach (['REDIRECT_HTTP_AUTHORIZATION', 'REDIRECT_REDIRECT_HTTP_AUTHORIZATION', 'HTTP_AUTHORIZATION'] as $k) {
                if (!empty($_SERVER[$k])) {
                    $h['authorization'] = $_SERVER[$k];
                    break;
                }
            }
        }
        return $h;
    }

    public static function header(string $name, ?string $default = null): ?string
    {
        return self::$headers[strtolower($name)] ?? $default;
    }

    public static function has(string $q): bool
    {
        return array_key_exists($q, self::$query);
    }

    public static function q(string $k, ?string $default = null): ?string
    {
        return self::$query[$k] ?? $default;
    }

    public static function scheme(): string
    {
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return 'https';
        if (strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') return 'https';
        if (($_SERVER['SERVER_PORT'] ?? '') == 443) return 'https';
        return 'http';
    }

    public static function host(): string
    {
        return $_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost');
    }

    /** Public base URL of the S3 endpoint (no trailing slash). */
    public static function baseUrl(): string
    {
        $configured = cfg('public_url');
        if ($configured) return rtrim($configured, '/');
        return self::scheme() . '://' . self::host() . self::$base;
    }

    /** Reads a small request body fully (XML/JSON payloads). */
    public static function smallBody(int $max = 10485760): string
    {
        static $body = null;
        if ($body !== null) return $body;
        $in = fopen('php://input', 'rb');
        $body = '';
        while (!feof($in)) {
            $chunk = fread($in, 65536);
            if ($chunk === false || $chunk === '') break;
            $body .= $chunk;
            if (strlen($body) > $max) throw s3err('EntityTooLarge');
        }
        fclose($in);
        return $body;
    }

    public static function clientIp(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }
}

/* ---------------------------------------------------------------- response */

/**
 * Sets Content-Length. Apache + PHP-FPM (mod_proxy_fcgi) drops the header coming from PHP;
 * the bundled .htaccess copies X-S3php-Length back into Content-Length.
 */
function content_length(int $n): void
{
    header('Content-Length: ' . $n);
    header('X-S3php-Length: ' . $n);
}

function send_common_headers(): void
{
    header('x-amz-request-id: ' . request_id());
    header('x-amz-id-2: ' . base64_encode(request_id()));
    header('Server: S3PHP');
}

function send_xml(string $xml, int $status = 200, array $headers = []): void
{
    send_common_headers();
    foreach ($headers as $k => $v) header("$k: $v");
    // Status last: PHP turns the response into a 302 when a Location header follows the status.
    http_response_code($status);
    $body = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $xml;
    header('Content-Type: application/xml');
    content_length(strlen($body));
    if (Req::$method !== 'HEAD') echo $body;
}

function send_empty(int $status = 200, array $headers = []): void
{
    send_common_headers();
    foreach ($headers as $k => $v) header("$k: $v");
    content_length(0);
    http_response_code($status);
}

function send_error(S3Error $e, string $resource = ''): void
{
    if (!headers_sent()) {
        http_response_code($e->status);
        send_common_headers();
        header('Content-Type: application/xml');
    }
    if (Req::$method === 'HEAD') {
        header('x-amz-error-code: ' . $e->s3code);
        return;
    }
    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n<Error><Code>" . x($e->s3code) . '</Code><Message>' . x($e->getMessage()) . '</Message>';
    foreach ($e->extra as $k => $v) $xml .= "<$k>" . x($v) . "</$k>";
    $xml .= '<Resource>' . x($resource !== '' ? $resource : rawurldecode(Req::$path)) . '</Resource><RequestId>' . request_id() . '</RequestId></Error>';
    echo $xml;
}

function disable_output_buffering(): void
{
    @ini_set('zlib.output_compression', '0');
    @ini_set('output_buffering', '0');
    @ini_set('implicit_flush', '1');
    if (function_exists('apache_setenv')) @apache_setenv('no-gzip', '1');
    while (ob_get_level() > 0) @ob_end_clean();
}

/* ---------------------------------------------------------------- xml in */

function parse_xml(string $body): SimpleXMLElement
{
    if (trim($body) === '') throw s3err('MalformedXML');
    $prev = libxml_use_internal_errors(true);
    // LIBXML_NONET blocks network access; entity substitution is off by default in PHP >= 8.
    $xml = simplexml_load_string($body, 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    if ($xml === false) throw s3err('MalformedXML');
    return $xml;
}

/** Child lookup that ignores namespaces. */
function xchild(SimpleXMLElement $el, string $name): ?SimpleXMLElement
{
    foreach ($el->children() as $c) if ($c->getName() === $name) return $c;
    foreach ($el->getNamespaces(true) as $ns) {
        foreach ($el->children($ns) as $c) if ($c->getName() === $name) return $c;
    }
    return null;
}

/** All children with a name, ignoring namespaces. */
function xchildren(SimpleXMLElement $el, string $name): array
{
    $out = [];
    foreach ($el->children() as $c) if ($c->getName() === $name) $out[] = $c;
    if (!$out) {
        foreach ($el->getNamespaces(true) as $ns) {
            foreach ($el->children($ns) as $c) if ($c->getName() === $name) $out[] = $c;
        }
    }
    return $out;
}

function xtext(?SimpleXMLElement $el, string $name, ?string $default = null): ?string
{
    if ($el === null) return $default;
    $c = xchild($el, $name);
    return $c === null ? $default : (string)$c;
}
