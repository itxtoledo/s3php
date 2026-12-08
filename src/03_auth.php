<?php
/* ------------------------------------------------------------------ API keys
 * keys.json: {"keys": [{"ak","sk","name","created","active","perm":"rw|ro","buckets":["*"]|[...]}]}
 */

function keys_all(): array
{
    return json_read(data_dir('keys.json'), ['keys' => []])['keys'] ?? [];
}

function keys_save(array $keys): void
{
    json_write(data_dir('keys.json'), ['keys' => array_values($keys)]);
    @chmod(data_dir('keys.json'), 0600);
}

function key_find(string $ak): ?array
{
    foreach (keys_all() as $k) if (hash_equals($k['ak'], $ak)) return $k;
    return null;
}

function key_generate(string $name, string $perm = 'rw', array $buckets = ['*']): array
{
    $k = [
        'ak' => 'S3P' . random_alnum(17, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789'),
        'sk' => random_alnum(40),
        'name' => $name,
        'created' => time(),
        'active' => true,
        'perm' => $perm === 'ro' ? 'ro' : 'rw',
        'buckets' => $buckets ?: ['*'],
    ];
    with_lock('keys', function () use ($k) {
        $all = keys_all();
        $all[] = $k;
        keys_save($all);
    });
    return $k;
}

function key_can_bucket(array $key, string $bucket): bool
{
    $list = $key['buckets'] ?? ['*'];
    foreach ($list as $p) if ($p === '*' || wildcard_match($p, $bucket)) return true;
    return false;
}

function key_is_global(array $key): bool
{
    return in_array('*', $key['buckets'] ?? ['*'], true);
}

/* ------------------------------------------------------------------ SigV4 */

final class Auth
{
    /** Authenticated key record, or null for anonymous requests. */
    public static ?array $key = null;
    public static string $mode = 'anon'; // anon | header | presign
    public static string $payload = 'UNSIGNED-PAYLOAD';
    public static string $signingKey = '';
    public static string $scope = '';
    public static string $amzDate = '';
    public static string $seedSignature = '';
    public static string $region = 'us-east-1';
}

function sig_uri_encode(string $s, bool $keepSlash): string
{
    $e = rawurlencode($s);
    return $keepSlash ? str_replace('%2F', '/', $e) : $e;
}

function sig_signing_key(string $secret, string $date, string $region, string $service = 's3'): string
{
    $k = hash_hmac('sha256', $date, 'AWS4' . $secret, true);
    $k = hash_hmac('sha256', $region, $k, true);
    $k = hash_hmac('sha256', $service, $k, true);
    return hash_hmac('sha256', 'aws4_request', $k, true);
}

/** Canonical query string variants (a literal "+" may mean "+" or a space depending on the client). */
function sig_canonical_queries(string $rawQuery, bool $presign): array
{
    $variants = [];
    foreach ([false, true] as $plusIsSpace) {
        $pairs = [];
        if ($rawQuery !== '') {
            foreach (explode('&', $rawQuery) as $part) {
                if ($part === '') continue;
                $eq = strpos($part, '=');
                $k = $eq === false ? $part : substr($part, 0, $eq);
                $v = $eq === false ? '' : substr($part, $eq + 1);
                if ($plusIsSpace) {
                    $k = str_replace('+', '%20', $k);
                    $v = str_replace('+', '%20', $v);
                }
                $k = rawurldecode($k);
                $v = rawurldecode($v);
                if ($presign && $k === 'X-Amz-Signature') continue;
                $pairs[] = [sig_uri_encode($k, false), sig_uri_encode($v, false)];
            }
        }
        usort($pairs, fn($a, $b) => strcmp($a[0], $b[0]) ?: strcmp($a[1], $b[1]));
        $variants[] = implode('&', array_map(fn($p) => $p[0] . '=' . $p[1], $pairs));
        if (strpos($rawQuery, '+') === false) break;
    }
    return array_unique($variants);
}

function sig_canonical_headers(array $signed): string
{
    $out = '';
    foreach ($signed as $h) {
        $v = $h === 'host' ? Req::host() : (Req::header($h) ?? '');
        $out .= $h . ':' . preg_replace('/\s+/', ' ', trim($v)) . "\n";
    }
    return $out;
}

function amz_date_to_ts(string $d): int
{
    $dt = DateTime::createFromFormat('Ymd\THis\Z', $d, new DateTimeZone('UTC'));
    return $dt ? $dt->getTimestamp() : 0;
}

/**
 * Verifies the request signature. Sets Auth::* and returns the key or null (anonymous).
 * Throws S3Error when credentials are present but invalid.
 */
function auth_verify(): ?array
{
    $authz = Req::header('authorization', '');
    $q = Req::$query;

    if (str_starts_with($authz, 'AWS4-HMAC-SHA256')) {
        Auth::$mode = 'header';
        $params = [];
        foreach (explode(',', substr($authz, strlen('AWS4-HMAC-SHA256'))) as $p) {
            $p = trim($p);
            $eq = strpos($p, '=');
            if ($eq !== false) $params[substr($p, 0, $eq)] = substr($p, $eq + 1);
        }
        if (!isset($params['Credential'], $params['SignedHeaders'], $params['Signature'])) throw s3err('AuthorizationHeaderMalformed');
        $credential = $params['Credential'];
        $signedHeaders = $params['SignedHeaders'];
        $signature = $params['Signature'];
        $amzDate = Req::header('x-amz-date') ?? '';
        if ($amzDate === '' && ($d = Req::header('date'))) {
            $ts = strtotime($d);
            if ($ts) $amzDate = gmdate('Ymd\THis\Z', $ts);
        }
        $payload = Req::header('x-amz-content-sha256') ?? 'UNSIGNED-PAYLOAD';
        $presign = false;
    } elseif (($q['X-Amz-Algorithm'] ?? '') === 'AWS4-HMAC-SHA256') {
        Auth::$mode = 'presign';
        foreach (['X-Amz-Credential', 'X-Amz-SignedHeaders', 'X-Amz-Signature', 'X-Amz-Date'] as $r) {
            if (!isset($q[$r])) throw s3err('AuthorizationQueryParametersError', ['Message' => "Query-string authentication requires $r"]);
        }
        $credential = $q['X-Amz-Credential'];
        $signedHeaders = $q['X-Amz-SignedHeaders'];
        $signature = $q['X-Amz-Signature'];
        $amzDate = $q['X-Amz-Date'];
        $payload = $q['X-Amz-Content-Sha256'] ?? 'UNSIGNED-PAYLOAD';
        $presign = true;
        $expires = (int)($q['X-Amz-Expires'] ?? 604800);
        if ($expires < 1 || $expires > 604800) throw s3err('AuthorizationQueryParametersError', ['Message' => 'X-Amz-Expires must be between 1 and 604800']);
        $ts = amz_date_to_ts($amzDate);
        if (!$ts) throw s3err('AuthorizationQueryParametersError', ['Message' => 'Invalid X-Amz-Date']);
        if (time() > $ts + $expires) throw s3err('AccessDenied', ['Message' => 'Request has expired']);
        if ($ts > time() + 900) throw s3err('AccessDenied', ['Message' => 'Request is not valid yet']);
    } elseif (str_starts_with($authz, 'AWS ') || isset($q['AWSAccessKeyId'])) {
        return auth_verify_v2($authz, $q);
    } else {
        Auth::$mode = 'anon';
        Auth::$key = null;
        return null;
    }

    $parts = explode('/', $credential);
    if (count($parts) < 5) throw s3err('AuthorizationHeaderMalformed', ['Message' => 'Malformed credential']);
    $ak = $parts[0];
    $service = $parts[count($parts) - 2];
    $region = $parts[count($parts) - 3];
    $date = $parts[count($parts) - 4];
    if (count($parts) > 5) $ak = implode('/', array_slice($parts, 0, count($parts) - 4));
    $key = key_find($ak);
    if (!$key || empty($key['active'])) throw s3err('InvalidAccessKeyId', ['AWSAccessKeyId' => $ak]);

    if (!$presign) {
        $ts = amz_date_to_ts($amzDate);
        if (!$ts) throw s3err('AccessDenied', ['Message' => 'AWS authentication requires a valid Date or x-amz-date header']);
        if (abs(time() - $ts) > 900) throw s3err('RequestTimeTooSkewed', ['RequestTime' => $amzDate, 'ServerTime' => gmdate('Y-m-d\TH:i:s\Z')]);
    }

    $signed = explode(';', strtolower($signedHeaders));
    $canonHeaders = sig_canonical_headers($signed);
    $scope = "$date/$region/$service/aws4_request";
    $signingKey = sig_signing_key($key['sk'], $date, $region, $service);

    $decoded = rawurldecode(Req::$rawPath);
    $uris = array_unique([
        implode('/', array_map(fn($s) => rawurlencode($s), explode('/', $decoded))),
        Req::$rawPath,
    ]);
    $ok = false;
    $firstCanonical = '';
    foreach ($uris as $uri) {
        foreach (sig_canonical_queries(Req::$rawQuery, $presign) as $cq) {
            $canonical = Req::$method . "\n" . $uri . "\n" . $cq . "\n" . $canonHeaders . "\n" . strtolower($signedHeaders) . "\n" . $payload;
            if ($firstCanonical === '') $firstCanonical = $canonical;
            $sts = "AWS4-HMAC-SHA256\n$amzDate\n$scope\n" . hash('sha256', $canonical);
            $calc = hash_hmac('sha256', $sts, $signingKey);
            if (hash_equals($calc, strtolower($signature))) {
                $ok = true;
                break 2;
            }
        }
    }
    if (!$ok) {
        auth_note_failure();
        throw s3err('SignatureDoesNotMatch', [
            'AWSAccessKeyId' => $ak,
            'CanonicalRequest' => cfg('debug') ? $firstCanonical : '',
        ]);
    }

    Auth::$key = $key;
    Auth::$payload = $payload;
    Auth::$signingKey = $signingKey;
    Auth::$scope = $scope;
    Auth::$amzDate = $amzDate;
    Auth::$seedSignature = strtolower($signature);
    Auth::$region = $region;
    return $key;
}

/* ------------------------------------------------------------------ SigV2 (legacy, still the default of boto3 presigned URLs) */

function sig_v2_string(string $dateOrExpires): string
{
    static $sub = ['acl', 'cors', 'delete', 'lifecycle', 'location', 'logging', 'notification', 'partNumber', 'policy',
        'requestPayment', 'tagging', 'torrent', 'uploadId', 'uploads', 'versionId', 'versioning', 'versions', 'website', 'restore',
        'response-content-type', 'response-content-language', 'response-expires', 'response-cache-control',
        'response-content-disposition', 'response-content-encoding', 'object-lock', 'retention', 'legal-hold', 'encryption'];
    $amz = [];
    foreach (Req::$headers as $k => $v) {
        if (str_starts_with($k, 'x-amz-')) $amz[$k] = trim(preg_replace('/\s+/', ' ', $v));
    }
    ksort($amz);
    $amzStr = '';
    foreach ($amz as $k => $v) $amzStr .= "$k:$v\n";
    $params = [];
    foreach (Req::$query as $k => $v) if (in_array($k, $sub, true)) $params[$k] = $v;
    ksort($params);
    $res = Req::$rawPath;
    if ($params) {
        $res .= '?' . implode('&', array_map(fn($k, $v) => $v === '' ? $k : "$k=$v", array_keys($params), $params));
    }
    return Req::$method . "\n" . trim(Req::header('content-md5', '')) . "\n" . trim(Req::header('content-type', '')) . "\n"
        . $dateOrExpires . "\n" . $amzStr . $res;
}

function auth_verify_v2(string $authz, array $q): array
{
    if (str_starts_with($authz, 'AWS ')) {
        $cred = substr($authz, 4);
        $colon = strrpos($cred, ':');
        if ($colon === false) throw s3err('AuthorizationHeaderMalformed');
        $ak = substr($cred, 0, $colon);
        $sig = substr($cred, $colon + 1);
        $date = Req::header('x-amz-date') !== null ? '' : (string)Req::header('date', '');
        $ts = strtotime(Req::header('x-amz-date') ?? Req::header('date', '')) ?: 0;
        if (abs(time() - $ts) > 900) throw s3err('RequestTimeTooSkewed');
        $sts = sig_v2_string($date);
        Auth::$mode = 'header';
    } else {
        $ak = (string)$q['AWSAccessKeyId'];
        $sig = (string)($q['Signature'] ?? '');
        $expires = (string)($q['Expires'] ?? '');
        if (!is_digits($expires)) throw s3err('AccessDenied', ['Message' => 'Query-string authentication requires the Signature, Expires and AWSAccessKeyId parameters']);
        if (time() > (int)$expires) throw s3err('AccessDenied', ['Message' => 'Request has expired']);
        $sts = sig_v2_string($expires);
        Auth::$mode = 'presign';
    }
    $key = key_find($ak);
    if (!$key || empty($key['active'])) throw s3err('InvalidAccessKeyId', ['AWSAccessKeyId' => $ak]);
    $calc = base64_encode(hash_hmac('sha1', $sts, $key['sk'], true));
    if (!hash_equals($calc, $sig)) {
        auth_note_failure();
        throw s3err('SignatureDoesNotMatch', ['AWSAccessKeyId' => $ak, 'StringToSign' => cfg('debug') ? $sts : '']);
    }
    Auth::$key = $key;
    Auth::$payload = 'UNSIGNED-PAYLOAD';
    return $key;
}

/* ------------------------------------------------------------------ brute-force guard */

function auth_fail_file(): string
{
    return data_dir('tmp/fail-' . md5(Req::clientIp()) . '.json');
}

function auth_note_failure(): void
{
    $f = auth_fail_file();
    $d = json_read($f, ['n' => 0, 't' => time()]);
    if (time() - $d['t'] > 600) $d = ['n' => 0, 't' => time()];
    $d['n']++;
    @mkdir(dirname($f), 0755, true);
    @file_put_contents($f, json_encode($d));
}

function auth_is_blocked(): bool
{
    $d = json_read(auth_fail_file());
    return $d && $d['n'] >= 50 && time() - $d['t'] < 600;
}

/** Builds a presigned URL (used by the admin panel). */
function presign_url(array $key, string $method, string $bucket, string $objKey, int $expires, array $extraQuery = []): string
{
    $region = cfg('region', 'us-east-1');
    $now = time();
    $amzDate = gmdate('Ymd\THis\Z', $now);
    $date = gmdate('Ymd', $now);
    $scope = "$date/$region/s3/aws4_request";
    $base = Req::baseUrl();
    $parsed = parse_url($base);
    $host = $parsed['host'] . (isset($parsed['port']) ? ':' . $parsed['port'] : '');
    $path = ($parsed['path'] ?? '') . '/' . $bucket . '/' . $objKey;
    $uri = implode('/', array_map('rawurlencode', explode('/', $path)));
    $q = array_merge($extraQuery, [
        'X-Amz-Algorithm' => 'AWS4-HMAC-SHA256',
        'X-Amz-Credential' => $key['ak'] . '/' . $scope,
        'X-Amz-Date' => $amzDate,
        'X-Amz-Expires' => (string)$expires,
        'X-Amz-SignedHeaders' => 'host',
    ]);
    $pairs = [];
    foreach ($q as $k => $v) $pairs[] = [rawurlencode($k), rawurlencode($v)];
    usort($pairs, fn($a, $b) => strcmp($a[0], $b[0]));
    $cq = implode('&', array_map(fn($p) => $p[0] . '=' . $p[1], $pairs));
    $canonical = "$method\n$uri\n$cq\nhost:$host\n\nhost\nUNSIGNED-PAYLOAD";
    $sts = "AWS4-HMAC-SHA256\n$amzDate\n$scope\n" . hash('sha256', $canonical);
    $sig = hash_hmac('sha256', $sts, sig_signing_key($key['sk'], $date, $region));
    return $parsed['scheme'] . '://' . $host . $uri . '?' . $cq . '&X-Amz-Signature=' . $sig;
}

/* ------------------------------------------------------------------ request body */

/** Map of S3 checksum names to PHP hash algorithms. */
function checksum_algos(): array
{
    $m = ['crc32' => 'crc32b', 'crc32c' => 'crc32c', 'sha1' => 'sha1', 'sha256' => 'sha256'];
    return array_filter($m, fn($a) => in_array($a, hash_algos(), true));
}

/**
 * Reads the request body (plain or aws-chunked), writes it to $dst and verifies
 * hashes, chunk signatures and checksums. Returns ['size','etag','checksum'].
 */
function body_pipe($dst, ?int $maxSize = null): array
{
    $payload = Auth::$payload;
    $chunked = str_starts_with($payload, 'STREAMING-');
    $signedChunks = str_starts_with($payload, 'STREAMING-AWS4-HMAC-SHA256-PAYLOAD');
    $verifySha = Auth::$mode === 'header' && preg_match('/^[a-f0-9]{64}$/', $payload);
    if (!$chunked && stripos(Req::header('content-encoding', ''), 'aws-chunked') !== false && Auth::$mode === 'anon') $chunked = true;

    $md5 = hash_init('md5');
    $sha = $verifySha ? hash_init('sha256') : null;

    // Which checksums to compute: explicit header, announced trailer, or requested algorithm.
    $algos = checksum_algos();
    $want = [];
    $expected = [];
    foreach ($algos as $name => $php) {
        $hv = Req::header('x-amz-checksum-' . $name);
        if ($hv !== null && $hv !== '') {
            $want[$name] = hash_init($php);
            $expected[$name] = $hv;
        }
    }
    foreach (array_map('trim', explode(',', strtolower(Req::header('x-amz-trailer', '')))) as $t) {
        if (str_starts_with($t, 'x-amz-checksum-')) {
            $name = substr($t, 15);
            if (isset($algos[$name]) && !isset($want[$name])) $want[$name] = hash_init($algos[$name]);
        }
    }
    $sdkAlgo = strtolower(Req::header('x-amz-sdk-checksum-algorithm', '') ?? '');
    if ($sdkAlgo !== '' && isset($algos[$sdkAlgo]) && !isset($want[$sdkAlgo])) $want[$sdkAlgo] = hash_init($algos[$sdkAlgo]);

    $in = fopen('php://input', 'rb');
    $size = 0;
    // PHP-FPM/FastCGI behind Apache never receives bodies sent with "Transfer-Encoding: chunked"
    // (php://input is empty). Fail loudly instead of storing an empty or broken object.
    $lostBody = function () use (&$size) {
        if ($size === 0 && stripos(Req::header('transfer-encoding', '') ?? '', 'chunked') !== false
            && ((int)Req::header('x-amz-decoded-content-length', '0') > 0 || in_array(PHP_SAPI, ['fpm-fcgi', 'cgi-fcgi'], true))) {
            throw s3err('MissingContentLength', ['Message' => 'This server (PHP ' . PHP_SAPI . ') cannot receive request bodies sent with Transfer-Encoding: chunked. '
                . 'Send a Content-Length: use a Buffer/file body instead of a stream, or set the client option requestChecksumCalculation to WHEN_REQUIRED.']);
        }
    };
    $write = function (string $data) use ($dst, $md5, $sha, &$want, &$size, $maxSize) {
        $len = strlen($data);
        if ($len === 0) return;
        $size += $len;
        if ($maxSize !== null && $size > $maxSize) throw s3err('EntityTooLarge');
        hash_update($md5, $data);
        if ($sha) hash_update($sha, $data);
        foreach ($want as $ctx) hash_update($ctx, $data);
        if (fwrite($dst, $data) !== $len) throw s3err('InternalError', ['Message' => 'Disk write failed (disk full?)']);
    };

    $trailers = [];
    if (!$chunked) {
        while (!feof($in)) {
            $buf = fread($in, 1048576);
            if ($buf === false || $buf === '') break;
            $write($buf);
        }
        $cl = Req::header('content-length');
        if ($cl !== null && $cl !== '' && (int)$cl !== $size) { $lostBody(); throw s3err('IncompleteBody'); }
    } else {
        $buffer = '';
        $fill = function () use ($in, &$buffer): bool {
            if (feof($in)) return false;
            $d = fread($in, 65536);
            if ($d === false || $d === '') return false;
            $buffer .= $d;
            return true;
        };
        $readLine = function () use (&$buffer, $fill): ?string {
            while (($p = strpos($buffer, "\r\n")) === false) {
                if (strlen($buffer) > 8192 || !$fill()) return null;
            }
            $line = substr($buffer, 0, $p);
            $buffer = substr($buffer, $p + 2);
            return $line;
        };
        $prevSig = Auth::$seedSignature;
        while (true) {
            $line = $readLine();
            if ($line === null) { $lostBody(); throw s3err('IncompleteBody'); }
            $semi = strpos($line, ';');
            $hex = trim($semi === false ? $line : substr($line, 0, $semi));
            if (!is_hex($hex)) throw s3err('InvalidRequest', ['Message' => 'Malformed aws-chunked body']);
            $chunkSize = hexdec($hex);
            $chunkSig = null;
            if ($semi !== false && preg_match('/chunk-signature=([a-f0-9]{64})/', $line, $m)) $chunkSig = $m[1];
            $chunkHash = $signedChunks ? hash_init('sha256') : null;
            $left = $chunkSize;
            while ($left > 0) {
                if ($buffer === '' && !$fill()) { $lostBody(); throw s3err('IncompleteBody'); }
                $take = substr($buffer, 0, $left);
                $buffer = substr($buffer, strlen($take));
                $left -= strlen($take);
                if ($chunkHash) hash_update($chunkHash, $take);
                $write($take);
            }
            if ($signedChunks && $chunkSig !== null) {
                $sts = "AWS4-HMAC-SHA256-PAYLOAD\n" . Auth::$amzDate . "\n" . Auth::$scope . "\n" . $prevSig . "\n" . EMPTY_SHA256 . "\n" . hash_final($chunkHash);
                $calc = hash_hmac('sha256', $sts, Auth::$signingKey);
                if (!hash_equals($calc, $chunkSig)) throw s3err('SignatureDoesNotMatch', ['Message' => 'Chunk signature does not match']);
                $prevSig = $calc;
            } elseif ($signedChunks && Auth::$mode === 'header') {
                throw s3err('SignatureDoesNotMatch', ['Message' => 'Missing chunk signature']);
            }
            if ($chunkSize === 0) break;
            $crlf = $readLine();
            if ($crlf !== '') throw s3err('InvalidRequest', ['Message' => 'Malformed aws-chunked body']);
        }
        // Trailing headers until an empty line (or end of input).
        while (($line = $readLine()) !== null && $line !== '') {
            $c = strpos($line, ':');
            if ($c !== false) $trailers[strtolower(trim(substr($line, 0, $c)))] = trim(substr($line, $c + 1));
        }
        $decoded = Req::header('x-amz-decoded-content-length');
        if ($decoded !== null && $decoded !== '' && (int)$decoded !== $size) { $lostBody(); throw s3err('IncompleteBody'); }
    }
    fclose($in);

    if ($size === 0) $lostBody();

    if ($sha && !hash_equals($payload, hash_final($sha))) throw s3err('XAmzContentSHA256Mismatch');

    $md5raw = hash_final($md5, true);
    $cmd5 = Req::header('content-md5');
    if ($cmd5 !== null && $cmd5 !== '' && !hash_equals(base64_encode($md5raw), trim($cmd5))) throw s3err('BadDigest');

    $checksums = [];
    foreach ($want as $name => $ctx) {
        $b64 = base64_encode(hash_final($ctx, true));
        $exp = $expected[$name] ?? ($trailers['x-amz-checksum-' . $name] ?? null);
        if ($exp !== null && !hash_equals($b64, $exp)) {
            throw s3err('BadDigest', ['Message' => "The $name you specified did not match the calculated checksum."]);
        }
        $checksums[$name] = $b64;
    }
    return ['size' => $size, 'etag' => bin2hex($md5raw), 'checksum' => $checksums];
}
