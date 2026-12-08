<?php
/* ================================================================== permissions */

const OWNER_ID = '75aa57f09aa0c8caeab4f8c24e99d10f8e7faeebf76c078efc7c6caea54ba06a';
const OWNER_NAME = 's3php';

/** Evaluates a (simplified) bucket policy for anonymous access. */
function policy_allows(array $bmeta, string $action, string $resource): bool
{
    $policy = $bmeta['policy'] ?? null;
    if (!$policy) return false;
    $p = json_decode($policy, true);
    if (!is_array($p)) return false;
    $stmts = $p['Statement'] ?? [];
    if (isset($stmts['Effect'])) $stmts = [$stmts];
    $allowed = false;
    foreach ($stmts as $s) {
        if (!is_array($s) || !empty($s['Condition'])) continue;
        $principal = $s['Principal'] ?? null;
        $anyone = $principal === '*'
            || (is_array($principal) && isset($principal['AWS']) && ($principal['AWS'] === '*' || $principal['AWS'] === ['*']));
        if (!$anyone) continue;
        $actions = (array)($s['Action'] ?? []);
        $resources = (array)($s['Resource'] ?? []);
        $am = false;
        foreach ($actions as $a) if (wildcard_match(strtolower($a), strtolower($action))) $am = true;
        $rm = false;
        foreach ($resources as $r) if (wildcard_match($r, $resource)) $rm = true;
        if (!$am || !$rm) continue;
        if (($s['Effect'] ?? '') === 'Deny') return false;
        if (($s['Effect'] ?? '') === 'Allow') $allowed = true;
    }
    return $allowed;
}

/**
 * $action: list_buckets | create_bucket | bucket_admin | read | list | write
 */
function authorize(string $action, string $bucket = '', string $key = '', ?array $objMeta = null): void
{
    $k = Auth::$key;
    if ($k) {
        if ($action === 'list_buckets') return;
        if ($bucket !== '' && !key_can_bucket($k, $bucket)) throw s3err('AccessDenied');
        if (in_array($action, ['read', 'list'], true)) return;
        if (($k['perm'] ?? 'rw') !== 'rw') throw s3err('AccessDenied');
        return;
    }
    // Anonymous
    if ($bucket === '' || !bucket_exists($bucket)) throw s3err('AccessDenied');
    $bm = bucket_meta($bucket);
    $public = ($bm['acl'] ?? 'private') === 'public-read';
    $arnObj = "arn:aws:s3:::$bucket/$key";
    switch ($action) {
        case 'read':
            if ($public) return;
            if ($objMeta && ($objMeta['acl'] ?? '') === 'public-read') return;
            if (policy_allows($bm, 's3:GetObject', $arnObj)) return;
            break;
        case 'list':
            if ($public) return;
            if (policy_allows($bm, 's3:ListBucket', "arn:aws:s3:::$bucket")) return;
            break;
        case 'write':
            if (policy_allows($bm, 's3:PutObject', $arnObj)) return;
            break;
    }
    throw s3err('AccessDenied');
}

/* ================================================================== CORS */

function cors_match(array $bmeta, string $origin, string $method, array $reqHeaders): ?array
{
    foreach ($bmeta['cors'] ?? [] as $rule) {
        $om = false;
        foreach ($rule['origins'] ?? [] as $o) if (wildcard_match($o, $origin)) $om = true;
        if (!$om) continue;
        if (!in_array(strtoupper($method), array_map('strtoupper', $rule['methods'] ?? []), true)) continue;
        $hm = true;
        foreach ($reqHeaders as $h) {
            $h = strtolower(trim($h));
            if ($h === '') continue;
            $ok = false;
            foreach ($rule['headers'] ?? [] as $ah) if (wildcard_match(strtolower($ah), $h)) $ok = true;
            if (!$ok) $hm = false;
        }
        if (!$hm) continue;
        return $rule;
    }
    return null;
}

function cors_send(array $rule, string $origin, bool $preflight, array $reqHeaders = []): void
{
    $any = in_array('*', $rule['origins'] ?? [], true);
    header('Access-Control-Allow-Origin: ' . ($any ? '*' : $origin));
    if (!$any) header('Vary: Origin, Access-Control-Request-Headers, Access-Control-Request-Method');
    if ($preflight) {
        header('Access-Control-Allow-Methods: ' . implode(', ', $rule['methods'] ?? []));
        if ($reqHeaders) header('Access-Control-Allow-Headers: ' . implode(', ', $reqHeaders));
        if (isset($rule['max_age'])) header('Access-Control-Max-Age: ' . (int)$rule['max_age']);
    }
    $expose = array_unique(array_merge($rule['expose'] ?? [], ['ETag', 'x-amz-request-id', 'x-amz-version-id']));
    header('Access-Control-Expose-Headers: ' . implode(', ', $expose));
}

function cors_parse_xml(string $body): array
{
    $xml = parse_xml($body);
    $rules = [];
    foreach (xchildren($xml, 'CORSRule') as $r) {
        $rule = ['origins' => [], 'methods' => [], 'headers' => [], 'expose' => []];
        foreach (xchildren($r, 'AllowedOrigin') as $v) $rule['origins'][] = trim((string)$v);
        foreach (xchildren($r, 'AllowedMethod') as $v) $rule['methods'][] = strtoupper(trim((string)$v));
        foreach (xchildren($r, 'AllowedHeader') as $v) $rule['headers'][] = trim((string)$v);
        foreach (xchildren($r, 'ExposeHeader') as $v) $rule['expose'][] = trim((string)$v);
        if (($m = xtext($r, 'MaxAgeSeconds')) !== null) $rule['max_age'] = (int)$m;
        if (($id = xtext($r, 'ID')) !== null) $rule['id'] = $id;
        if (!$rule['origins'] || !$rule['methods']) throw s3err('MalformedXML');
        foreach ($rule['methods'] as $m) {
            if (!in_array($m, ['GET', 'PUT', 'POST', 'DELETE', 'HEAD'], true)) throw s3err('InvalidRequest', ['Message' => "Found unsupported HTTP method in CORS config. Unsupported method is $m"]);
        }
        $rules[] = $rule;
    }
    if (!$rules) throw s3err('MalformedXML');
    return $rules;
}

function cors_to_xml(array $rules): string
{
    $x = '<CORSConfiguration xmlns="' . S3_NS . '">';
    foreach ($rules as $r) {
        $x .= '<CORSRule>';
        if (isset($r['id'])) $x .= '<ID>' . x($r['id']) . '</ID>';
        foreach ($r['headers'] ?? [] as $v) $x .= '<AllowedHeader>' . x($v) . '</AllowedHeader>';
        foreach ($r['methods'] ?? [] as $v) $x .= '<AllowedMethod>' . x($v) . '</AllowedMethod>';
        foreach ($r['origins'] ?? [] as $v) $x .= '<AllowedOrigin>' . x($v) . '</AllowedOrigin>';
        foreach ($r['expose'] ?? [] as $v) $x .= '<ExposeHeader>' . x($v) . '</ExposeHeader>';
        if (isset($r['max_age'])) $x .= '<MaxAgeSeconds>' . (int)$r['max_age'] . '</MaxAgeSeconds>';
        $x .= '</CORSRule>';
    }
    return $x . '</CORSConfiguration>';
}

/* ================================================================== XML helpers */

function owner_xml(string $tag = 'Owner'): string
{
    return "<$tag><ID>" . OWNER_ID . '</ID><DisplayName>' . OWNER_NAME . "</DisplayName></$tag>";
}

function acl_xml(bool $public): string
{
    $x = '<AccessControlPolicy xmlns="' . S3_NS . '">' . owner_xml() . '<AccessControlList>'
        . '<Grant><Grantee xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:type="CanonicalUser"><ID>' . OWNER_ID . '</ID><DisplayName>' . OWNER_NAME . '</DisplayName></Grantee><Permission>FULL_CONTROL</Permission></Grant>';
    if ($public) {
        $x .= '<Grant><Grantee xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:type="Group"><URI>http://acs.amazonaws.com/groups/global/AllUsers</URI></Grantee><Permission>READ</Permission></Grant>';
    }
    return $x . '</AccessControlList></AccessControlPolicy>';
}

/** Reads the canned ACL from x-amz-acl or an ACL XML body. Returns 'public-read' | 'private'. */
function acl_from_request(bool $readBody): string
{
    $h = strtolower(Req::header('x-amz-acl', '') ?? '');
    if ($h !== '') return in_array($h, ['public-read', 'public-read-write'], true) ? 'public-read' : 'private';
    if (Req::header('x-amz-grant-read') && str_contains(Req::header('x-amz-grant-read'), 'AllUsers')) return 'public-read';
    if ($readBody) {
        $body = Req::smallBody();
        if (trim($body) !== '') {
            return str_contains($body, 'global/AllUsers') && preg_match('#AllUsers</URI>\s*</Grantee>\s*<Permission>(READ|FULL_CONTROL)#', $body) ? 'public-read' : 'private';
        }
    }
    return 'private';
}

function tags_parse_xml(string $body): array
{
    $xml = parse_xml($body);
    $set = xchild($xml, 'TagSet');
    $tags = [];
    if ($set) {
        foreach (xchildren($set, 'Tag') as $t) {
            $k = xtext($t, 'Key');
            if ($k === null) throw s3err('MalformedXML');
            $tags[$k] = (string)xtext($t, 'Value', '');
        }
    }
    if (count($tags) > 50) throw s3err('InvalidArgument', ['Message' => 'Too many tags']);
    return $tags;
}

function tags_from_header(?string $h): array
{
    $tags = [];
    if ($h === null || $h === '') return $tags;
    foreach (Req::parseQuery($h) as $k => $v) $tags[$k] = $v;
    return $tags;
}

function tags_to_xml(array $tags): string
{
    $x = '<Tagging xmlns="' . S3_NS . '"><TagSet>';
    foreach ($tags as $k => $v) $x .= '<Tag><Key>' . x($k) . '</Key><Value>' . x($v) . '</Value></Tag>';
    return $x . '</TagSet></Tagging>';
}

function enc_key(string $k, bool $url): string
{
    return x($url ? str_replace('%2F', '/', rawurlencode($k)) : $k);
}

function etag_q(string $etag): string
{
    return '"' . $etag . '"';
}

/* ================================================================== object metadata from headers */

function meta_from_headers(): array
{
    $meta = [];
    $ct = Req::header('content-type');
    $meta['ct'] = ($ct !== null && $ct !== '') ? $ct : 'binary/octet-stream';
    $user = [];
    foreach (Req::$headers as $k => $v) {
        if (str_starts_with($k, 'x-amz-meta-')) $user[substr($k, 11)] = $v;
    }
    if ($user) {
        if (strlen(json_encode($user)) > 2048 + 512) throw s3err('InvalidArgument', ['Message' => 'Your metadata headers exceed the maximum allowed metadata size.']);
        $meta['meta'] = $user;
    }
    $hdr = [];
    foreach (['cache-control', 'content-disposition', 'content-language', 'expires', 'x-amz-website-redirect-location'] as $h) {
        $v = Req::header($h);
        if ($v !== null && $v !== '') $hdr[$h] = $v;
    }
    $ce = Req::header('content-encoding');
    if ($ce !== null && $ce !== '') {
        $ce = implode(',', array_filter(array_map('trim', explode(',', $ce)), fn($e) => strtolower($e) !== 'aws-chunked' && $e !== ''));
        if ($ce !== '') $hdr['content-encoding'] = $ce;
    }
    if ($hdr) $meta['h'] = $hdr;
    $tags = tags_from_header(Req::header('x-amz-tagging'));
    if ($tags) $meta['tags'] = $tags;
    $acl = acl_from_request(false);
    if ($acl === 'public-read') $meta['acl'] = 'public-read';
    $sc = Req::header('x-amz-storage-class');
    if ($sc !== null && $sc !== '' && $sc !== 'STANDARD') $meta['sc'] = $sc;
    return $meta;
}

/** Response headers that describe an object. */
function object_headers(array $m, bool $withChecksum = false): array
{
    $h = [
        'Content-Type' => $m['ct'] ?? 'binary/octet-stream',
        'ETag' => etag_q($m['etag']),
        'Last-Modified' => http_date($m['lm']),
        'Accept-Ranges' => 'bytes',
    ];
    foreach ($m['h'] ?? [] as $k => $v) $h[$k] = $v;
    foreach ($m['meta'] ?? [] as $k => $v) $h['x-amz-meta-' . $k] = $v;
    if (!empty($m['tags'])) $h['x-amz-tagging-count'] = (string)count($m['tags']);
    if (!empty($m['parts'])) $h['x-amz-mp-parts-count'] = (string)$m['parts'];
    $h['x-amz-storage-class'] = $m['sc'] ?? 'STANDARD';
    if ($withChecksum) {
        foreach ($m['checksum'] ?? [] as $alg => $v) $h['x-amz-checksum-' . $alg] = $v;
    }
    return $h;
}

/** Evaluates If-Match / If-None-Match / If-(Un)Modified-Since. Returns null or the HTTP status to answer. */
function check_conditions(array $m, string $prefix = ''): ?int
{
    $etag = $m['etag'];
    $lm = (int)$m['lm'];
    $im = Req::header($prefix . 'if-match');
    $inm = Req::header($prefix . 'if-none-match');
    $ims = Req::header($prefix . 'if-modified-since');
    $ius = Req::header($prefix . 'if-unmodified-since');
    $matches = function (string $list) use ($etag): bool {
        foreach (explode(',', $list) as $e) {
            $e = trim($e);
            if ($e === '*' || trim($e, '"') === $etag || trim(preg_replace('/^W\//', '', $e), '"') === $etag) return true;
        }
        return false;
    };
    if ($im !== null && $im !== '') {
        if (!$matches($im)) return 412;
    } elseif ($ius !== null && ($t = strtotime($ius)) && $lm > $t) {
        return 412;
    }
    if ($inm !== null && $inm !== '') {
        if ($matches($inm)) return $prefix === '' && in_array(Req::$method, ['GET', 'HEAD'], true) ? 304 : 412;
    } elseif ($ims !== null && ($t = strtotime($ims)) && $lm <= $t) {
        if ($prefix === '' && in_array(Req::$method, ['GET', 'HEAD'], true)) return 304;
        return 412;
    }
    return null;
}

/* ================================================================== dispatcher */

function s3_parse_target(): array
{
    $path = Req::$path;
    $bucket = '';
    $vhost = cfg('vhost_domain');
    $host = strtolower(preg_replace('/:\d+$/', '', Req::host()));
    if ($vhost && str_ends_with($host, '.' . strtolower($vhost))) {
        $bucket = substr($host, 0, -strlen($vhost) - 1);
        $key = rawurldecode(substr($path, 1));
        return [$bucket, $key];
    }
    $rest = substr($path, 1);
    $slash = strpos($rest, '/');
    if ($slash === false) return [rawurldecode($rest), ''];
    return [rawurldecode(substr($rest, 0, $slash)), rawurldecode(substr($rest, $slash + 1))];
}

function s3_handle(): void
{
    [$bucket, $key] = s3_parse_target();
    $resource = '/' . $bucket . ($key !== '' ? '/' . $key : '');
    try {
        if ($bucket !== '' && !valid_bucket_name($bucket)) {
            if (Req::$method === 'GET' && $bucket === 'favicon.ico') {
                send_empty(404);
                return;
            }
            throw s3err('InvalidBucketName', ['BucketName' => $bucket]);
        }

        // CORS
        $origin = Req::header('origin');
        if ($bucket !== '' && $origin !== null && bucket_exists($bucket)) {
            $bm = bucket_meta($bucket);
            if (Req::$method === 'OPTIONS') {
                $reqMethod = Req::header('access-control-request-method', '');
                $reqHeaders = array_filter(array_map('trim', explode(',', Req::header('access-control-request-headers', ''))));
                $rule = cors_match($bm, $origin, $reqMethod, $reqHeaders);
                if (!$rule) throw s3err('AccessDenied', ['Message' => 'CORSResponse: This CORS request is not allowed. This is usually because the evalution of Origin, request method / Access-Control-Request-Method or Access-Control-Request-Headers are not whitelisted by the resource\'s CORS spec.']);
                cors_send($rule, $origin, true, $reqHeaders);
                send_empty(200);
                return;
            }
            $rule = cors_match($bm, $origin, Req::$method === 'HEAD' ? 'HEAD' : Req::$method, []);
            if ($rule) cors_send($rule, $origin, false);
        }
        if (Req::$method === 'OPTIONS') throw s3err('AccessDenied', ['Message' => 'CORSResponse: CORS is not enabled for this bucket.']);

        if (auth_is_blocked()) throw s3err('SlowDown', ['Message' => 'Too many failed authentication attempts. Try again later.']);

        // Browser form upload has its own signature scheme.
        if (Req::$method === 'POST' && $bucket !== '' && $key === '' && stripos(Req::header('content-type', ''), 'multipart/form-data') !== false) {
            s3_post_object($bucket);
            return;
        }

        auth_verify();

        if ($bucket === '') {
            if (Req::$method !== 'GET') throw s3err('MethodNotAllowed');
            s3_list_buckets();
            return;
        }
        if ($key === '') {
            s3_bucket_op($bucket);
        } else {
            validate_key($key);
            s3_object_op($bucket, $key);
        }
    } catch (S3Error $e) {
        send_error($e, $resource);
    }
}

/* ================================================================== service */

function s3_list_buckets(): void
{
    authorize('list_buckets');
    $x = '<ListAllMyBucketsResult xmlns="' . S3_NS . '">' . owner_xml() . '<Buckets>';
    foreach (bucket_list() as $b) {
        if (Auth::$key && !key_can_bucket(Auth::$key, $b['name'])) continue;
        $x .= '<Bucket><Name>' . x($b['name']) . '</Name><CreationDate>' . iso8601($b['created']) . '</CreationDate><BucketRegion>' . x(cfg('region', 'us-east-1')) . '</BucketRegion></Bucket>';
    }
    $x .= '</Buckets></ListAllMyBucketsResult>';
    send_xml($x);
}

/* ================================================================== bucket */

function s3_bucket_op(string $b): void
{
    $m = Req::$method;
    $q = fn($n) => Req::has($n);

    if ($m === 'PUT' && !$q('cors') && !$q('policy') && !$q('acl') && !$q('lifecycle') && !$q('tagging')
        && !$q('versioning') && !$q('encryption') && !$q('ownershipControls') && !$q('publicAccessBlock')
        && !$q('website') && !$q('object-lock') && !$q('notification') && !$q('logging') && !$q('accelerate') && !$q('requestPayment')) {
        authorize('create_bucket', $b);
        $meta = [];
        if (acl_from_request(false) === 'public-read') $meta['acl'] = 'public-read';
        bucket_create($b, $meta);
        // No Location header: PHP's CGI/FastCGI layer turns any 200 with Location into a 302.
        send_empty(200);
        return;
    }

    $bm = bucket_require($b);

    switch ($m) {
        case 'HEAD':
            authorize('list', $b);
            send_empty(200, ['x-amz-bucket-region' => cfg('region', 'us-east-1')]);
            return;

        case 'GET':
            if ($q('location')) {
                authorize('list', $b);
                $r = cfg('region', 'us-east-1');
                send_xml('<LocationConstraint xmlns="' . S3_NS . '">' . ($r === 'us-east-1' ? '' : x($r)) . '</LocationConstraint>');
                return;
            }
            if ($q('uploads')) {
                authorize('list', $b);
                s3_list_multipart_uploads($b);
                return;
            }
            if ($q('versions')) {
                authorize('list', $b);
                s3_list_object_versions($b);
                return;
            }
            $sub = ['versioning', 'cors', 'policy', 'acl', 'lifecycle', 'tagging', 'encryption', 'object-lock', 'ownershipControls',
                'publicAccessBlock', 'website', 'notification', 'logging', 'requestPayment', 'accelerate', 'policyStatus', 'replication', 'analytics', 'metrics', 'inventory', 'intelligent-tiering'];
            foreach ($sub as $s) {
                if ($q($s)) {
                    authorize('bucket_admin', $b);
                    s3_bucket_get_sub($b, $bm, $s);
                    return;
                }
            }
            authorize('list', $b);
            if (Req::q('list-type') === '2') s3_list_v2($b);
            else s3_list_v1($b);
            return;

        case 'PUT':
            authorize('bucket_admin', $b);
            s3_bucket_put_sub($b, $bm);
            return;

        case 'DELETE':
            authorize('bucket_admin', $b);
            foreach (['cors', 'policy', 'lifecycle', 'tagging', 'website', 'encryption', 'ownershipControls', 'publicAccessBlock'] as $s) {
                if ($q($s)) {
                    $map = ['cors' => 'cors', 'policy' => 'policy', 'lifecycle' => 'lifecycle', 'tagging' => 'tags'];
                    if (isset($map[$s])) {
                        unset($bm[$map[$s]]);
                        if ($s === 'lifecycle') unset($bm['lifecycle_xml']);
                        bucket_save_meta($b, $bm);
                    }
                    send_empty(204);
                    return;
                }
            }
            bucket_delete($b);
            send_empty(204);
            return;

        case 'POST':
            if ($q('delete')) {
                authorize('write', $b);
                s3_delete_objects($b);
                return;
            }
            throw s3err('MethodNotAllowed');
    }
    throw s3err('MethodNotAllowed');
}

function s3_bucket_get_sub(string $b, array $bm, string $s): void
{
    switch ($s) {
        case 'versioning':
            send_xml('<VersioningConfiguration xmlns="' . S3_NS . '"/>');
            return;
        case 'cors':
            if (empty($bm['cors'])) throw s3err('NoSuchCORSConfiguration', ['BucketName' => $b]);
            send_xml(cors_to_xml($bm['cors']));
            return;
        case 'policy':
            if (empty($bm['policy'])) throw s3err('NoSuchBucketPolicy', ['BucketName' => $b]);
            http_response_code(200);
            send_common_headers();
            header('Content-Type: application/json');
            content_length(strlen($bm['policy']));
            echo $bm['policy'];
            return;
        case 'policyStatus':
            $pub = policy_allows($bm, 's3:GetObject', "arn:aws:s3:::$b/x");
            send_xml('<PolicyStatus xmlns="' . S3_NS . '"><IsPublic>' . ($pub ? 'true' : 'false') . '</IsPublic></PolicyStatus>');
            return;
        case 'acl':
            send_xml(acl_xml(($bm['acl'] ?? '') === 'public-read'));
            return;
        case 'lifecycle':
            if (empty($bm['lifecycle_xml'])) throw s3err('NoSuchLifecycleConfiguration', ['BucketName' => $b]);
            send_xml(preg_replace('/^<\?xml[^>]*\?>\s*/', '', $bm['lifecycle_xml']));
            return;
        case 'tagging':
            if (empty($bm['tags'])) throw s3err('NoSuchTagSet', ['BucketName' => $b]);
            send_xml(tags_to_xml($bm['tags']));
            return;
        case 'encryption':
            throw s3err('ServerSideEncryptionConfigurationNotFoundError', ['BucketName' => $b]);
        case 'object-lock':
            throw s3err('ObjectLockConfigurationNotFoundError', ['BucketName' => $b]);
        case 'ownershipControls':
            send_xml('<OwnershipControls xmlns="' . S3_NS . '"><Rule><ObjectOwnership>BucketOwnerEnforced</ObjectOwnership></Rule></OwnershipControls>');
            return;
        case 'publicAccessBlock':
            throw s3err('NoSuchPublicAccessBlockConfiguration', ['BucketName' => $b]);
        case 'website':
            throw s3err('NoSuchWebsiteConfiguration', ['BucketName' => $b]);
        case 'notification':
            send_xml('<NotificationConfiguration xmlns="' . S3_NS . '"/>');
            return;
        case 'logging':
            send_xml('<BucketLoggingStatus xmlns="' . S3_NS . '"/>');
            return;
        case 'requestPayment':
            send_xml('<RequestPaymentConfiguration xmlns="' . S3_NS . '"><Payer>BucketOwner</Payer></RequestPaymentConfiguration>');
            return;
        case 'accelerate':
            send_xml('<AccelerateConfiguration xmlns="' . S3_NS . '"/>');
            return;
        default:
            throw s3err('NotImplemented');
    }
}

function s3_bucket_put_sub(string $b, array $bm): void
{
    $q = fn($n) => Req::has($n);
    if ($q('cors')) {
        $bm['cors'] = cors_parse_xml(Req::smallBody());
    } elseif ($q('policy')) {
        $body = Req::smallBody();
        $p = json_decode($body, true);
        if (!is_array($p) || !isset($p['Statement'])) throw s3err('MalformedPolicy', ['Message' => 'Policies must be valid JSON and contain a Statement']);
        $bm['policy'] = $body;
    } elseif ($q('acl')) {
        $bm['acl'] = acl_from_request(true);
    } elseif ($q('lifecycle')) {
        $body = Req::smallBody();
        $bm['lifecycle'] = lifecycle_parse($body);
        $bm['lifecycle_xml'] = $body;
    } elseif ($q('tagging')) {
        $bm['tags'] = tags_parse_xml(Req::smallBody());
    } elseif ($q('versioning')) {
        $body = Req::smallBody();
        if (preg_match('#<Status>\s*Enabled\s*</Status>#', $body)) throw s3err('NotImplemented', ['Message' => 'Versioning is not supported by this server']);
        send_empty(200);
        return;
    } elseif ($q('encryption') || $q('ownershipControls') || $q('publicAccessBlock') || $q('notification') || $q('logging') || $q('requestPayment') || $q('accelerate')) {
        Req::smallBody();
        send_empty(200);
        return;
    } else {
        throw s3err('NotImplemented');
    }
    bucket_save_meta($b, $bm);
    send_empty(200);
}

function lifecycle_parse(string $body): array
{
    $xml = parse_xml($body);
    $rules = [];
    foreach (xchildren($xml, 'Rule') as $r) {
        $rule = ['id' => xtext($r, 'ID', ''), 'enabled' => trim((string)xtext($r, 'Status', '')) === 'Enabled', 'prefix' => ''];
        $prefix = xtext($r, 'Prefix');
        $filter = xchild($r, 'Filter');
        if ($filter) {
            $prefix = xtext($filter, 'Prefix', $prefix);
            if (($and = xchild($filter, 'And'))) $prefix = xtext($and, 'Prefix', $prefix);
        }
        $rule['prefix'] = (string)$prefix;
        if (($exp = xchild($r, 'Expiration'))) {
            if (($d = xtext($exp, 'Days')) !== null) $rule['days'] = (int)$d;
            if (($d = xtext($exp, 'Date')) !== null) $rule['date'] = strtotime($d);
        }
        if (($ab = xchild($r, 'AbortIncompleteMultipartUpload'))) $rule['abort_days'] = (int)xtext($ab, 'DaysAfterInitiation', '7');
        $rules[] = $rule;
    }
    if (!$rules) throw s3err('MalformedXML');
    return $rules;
}

/* ---------------------------------------------------------------- listing */

function list_max_keys(string $param = 'max-keys'): int
{
    $v = Req::q($param);
    if ($v === null || $v === '') return 1000;
    if (!is_digits($v)) throw s3err('InvalidArgument', ['Message' => "$param must be a non-negative integer"]);
    return min(1000, (int)$v);
}

function contents_xml(array $o, bool $url, bool $owner): string
{
    $x = '<Contents><Key>' . enc_key($o['key'], $url) . '</Key><LastModified>' . iso8601($o['lm']) . '</LastModified><ETag>' . x(etag_q($o['etag'])) . '</ETag>';
    foreach ($o['checksum'] ?? [] as $alg => $_) {
        $x .= '<ChecksumAlgorithm>' . strtoupper($alg) . '</ChecksumAlgorithm>';
        break;
    }
    $x .= '<Size>' . (int)$o['size'] . '</Size>' . ($owner ? owner_xml() : '') . '<StorageClass>' . x($o['sc'] ?? 'STANDARD') . '</StorageClass></Contents>';
    return $x;
}

function s3_list_v2(string $b): void
{
    $prefix = Req::q('prefix', '');
    $delim = Req::q('delimiter', '');
    $max = list_max_keys();
    $url = Req::q('encoding-type') === 'url';
    $token = Req::q('continuation-token');
    $startAfter = Req::q('start-after');
    $from = $startAfter !== null && $startAfter !== '' ? $startAfter : null;
    if ($token !== null && $token !== '') {
        $dec = base64_decode(strtr($token, '-_', '+/'), true);
        if ($dec === false) throw s3err('InvalidArgument', ['Message' => 'The continuation token provided is incorrect']);
        $from = $dec;
    }
    $r = list_objects($b, $prefix, $delim, $from, $max);
    $owner = Req::q('fetch-owner') === 'true';
    $x = '<ListBucketResult xmlns="' . S3_NS . '"><Name>' . x($b) . '</Name><Prefix>' . enc_key($prefix, $url) . '</Prefix>';
    if ($startAfter !== null) $x .= '<StartAfter>' . enc_key($startAfter, $url) . '</StartAfter>';
    if ($token !== null) $x .= '<ContinuationToken>' . x($token) . '</ContinuationToken>';
    $x .= '<KeyCount>' . (count($r['objects']) + count($r['prefixes'])) . '</KeyCount><MaxKeys>' . $max . '</MaxKeys>';
    if ($delim !== '') $x .= '<Delimiter>' . enc_key($delim, $url) . '</Delimiter>';
    $x .= '<IsTruncated>' . ($r['truncated'] ? 'true' : 'false') . '</IsTruncated>';
    if ($r['truncated']) $x .= '<NextContinuationToken>' . x(rtrim(strtr(base64_encode($r['next']), '+/', '-_'), '=')) . '</NextContinuationToken>';
    if ($url) $x .= '<EncodingType>url</EncodingType>';
    foreach ($r['objects'] as $o) $x .= contents_xml($o, $url, $owner);
    foreach ($r['prefixes'] as $p) $x .= '<CommonPrefixes><Prefix>' . enc_key($p, $url) . '</Prefix></CommonPrefixes>';
    send_xml($x . '</ListBucketResult>');
}

function s3_list_v1(string $b): void
{
    $prefix = Req::q('prefix', '');
    $delim = Req::q('delimiter', '');
    $max = list_max_keys();
    $url = Req::q('encoding-type') === 'url';
    $marker = Req::q('marker', '');
    $r = list_objects($b, $prefix, $delim, $marker !== '' ? $marker : null, $max);
    $x = '<ListBucketResult xmlns="' . S3_NS . '"><Name>' . x($b) . '</Name><Prefix>' . enc_key($prefix, $url) . '</Prefix><Marker>' . enc_key($marker, $url) . '</Marker>';
    $x .= '<MaxKeys>' . $max . '</MaxKeys>';
    if ($delim !== '') $x .= '<Delimiter>' . enc_key($delim, $url) . '</Delimiter>';
    $x .= '<IsTruncated>' . ($r['truncated'] ? 'true' : 'false') . '</IsTruncated>';
    if ($r['truncated']) $x .= '<NextMarker>' . enc_key($r['next'], $url) . '</NextMarker>';
    if ($url) $x .= '<EncodingType>url</EncodingType>';
    foreach ($r['objects'] as $o) $x .= contents_xml($o, $url, true);
    foreach ($r['prefixes'] as $p) $x .= '<CommonPrefixes><Prefix>' . enc_key($p, $url) . '</Prefix></CommonPrefixes>';
    send_xml($x . '</ListBucketResult>');
}

function s3_list_object_versions(string $b): void
{
    $prefix = Req::q('prefix', '');
    $delim = Req::q('delimiter', '');
    $max = list_max_keys();
    $url = Req::q('encoding-type') === 'url';
    $marker = Req::q('key-marker', '');
    $r = list_objects($b, $prefix, $delim, $marker !== '' ? $marker : null, $max);
    $x = '<ListVersionsResult xmlns="' . S3_NS . '"><Name>' . x($b) . '</Name><Prefix>' . enc_key($prefix, $url) . '</Prefix><KeyMarker>' . enc_key($marker, $url) . '</KeyMarker><VersionIdMarker></VersionIdMarker>';
    $x .= '<MaxKeys>' . $max . '</MaxKeys>';
    if ($delim !== '') $x .= '<Delimiter>' . enc_key($delim, $url) . '</Delimiter>';
    $x .= '<IsTruncated>' . ($r['truncated'] ? 'true' : 'false') . '</IsTruncated>';
    if ($r['truncated']) $x .= '<NextKeyMarker>' . enc_key($r['next'], $url) . '</NextKeyMarker><NextVersionIdMarker>null</NextVersionIdMarker>';
    if ($url) $x .= '<EncodingType>url</EncodingType>';
    foreach ($r['objects'] as $o) {
        $x .= '<Version><Key>' . enc_key($o['key'], $url) . '</Key><VersionId>null</VersionId><IsLatest>true</IsLatest><LastModified>' . iso8601($o['lm']) . '</LastModified><ETag>' . x(etag_q($o['etag'])) . '</ETag><Size>' . (int)$o['size'] . '</Size>' . owner_xml() . '<StorageClass>STANDARD</StorageClass></Version>';
    }
    foreach ($r['prefixes'] as $p) $x .= '<CommonPrefixes><Prefix>' . enc_key($p, $url) . '</Prefix></CommonPrefixes>';
    send_xml($x . '</ListVersionsResult>');
}

function s3_list_multipart_uploads(string $b): void
{
    $prefix = Req::q('prefix', '');
    $keyMarker = Req::q('key-marker', '');
    $idMarker = Req::q('upload-id-marker', '');
    $max = list_max_keys('max-uploads');
    $url = Req::q('encoding-type') === 'url';
    $all = [];
    foreach (mp_list_ids() as $id) {
        $i = mp_info($id);
        if (!$i || $i['bucket'] !== $b || !str_starts_with($i['key'], $prefix)) continue;
        $all[] = ['id' => $id, 'key' => $i['key'], 'initiated' => $i['initiated']];
    }
    usort($all, fn($a, $c) => strcmp($a['key'], $c['key']) ?: ($a['initiated'] <=> $c['initiated']));
    if ($keyMarker !== '') {
        $all = array_values(array_filter($all, function ($u) use ($keyMarker, $idMarker) {
            $c = strcmp($u['key'], $keyMarker);
            if ($c > 0) return true;
            if ($c === 0 && $idMarker !== '') return strcmp($u['id'], $idMarker) > 0;
            return false;
        }));
    }
    $trunc = count($all) > $max;
    $page = array_slice($all, 0, $max);
    $x = '<ListMultipartUploadsResult xmlns="' . S3_NS . '"><Bucket>' . x($b) . '</Bucket><KeyMarker>' . enc_key($keyMarker, $url) . '</KeyMarker><UploadIdMarker>' . x($idMarker) . '</UploadIdMarker>';
    if ($trunc && $page) {
        $last = end($page);
        $x .= '<NextKeyMarker>' . enc_key($last['key'], $url) . '</NextKeyMarker><NextUploadIdMarker>' . $last['id'] . '</NextUploadIdMarker>';
    }
    $x .= '<Prefix>' . enc_key($prefix, $url) . '</Prefix><MaxUploads>' . $max . '</MaxUploads><IsTruncated>' . ($trunc ? 'true' : 'false') . '</IsTruncated>';
    if ($url) $x .= '<EncodingType>url</EncodingType>';
    foreach ($page as $u) {
        $x .= '<Upload><Key>' . enc_key($u['key'], $url) . '</Key><UploadId>' . $u['id'] . '</UploadId>' . owner_xml('Initiator') . owner_xml() . '<StorageClass>STANDARD</StorageClass><Initiated>' . iso8601($u['initiated']) . '</Initiated></Upload>';
    }
    send_xml($x . '</ListMultipartUploadsResult>');
}

function s3_delete_objects(string $b): void
{
    $xml = parse_xml(Req::smallBody());
    $quiet = strtolower(trim((string)xtext($xml, 'Quiet', 'false'))) === 'true';
    $objs = xchildren($xml, 'Object');
    if (count($objs) > 1000) throw s3err('MalformedXML', ['Message' => 'You can delete at most 1000 objects per request']);
    $x = '<DeleteResult xmlns="' . S3_NS . '">';
    foreach ($objs as $o) {
        $k = (string)xtext($o, 'Key', '');
        try {
            validate_key($k);
            obj_delete($b, $k);
            if (!$quiet) $x .= '<Deleted><Key>' . x($k) . '</Key></Deleted>';
        } catch (S3Error $e) {
            $x .= '<Error><Key>' . x($k) . '</Key><Code>' . x($e->s3code) . '</Code><Message>' . x($e->getMessage()) . '</Message></Error>';
        }
    }
    send_xml($x . '</DeleteResult>');
}

/* ================================================================== objects */

function s3_object_op(string $b, string $key): void
{
    $m = Req::$method;
    $q = fn($n) => Req::has($n);

    switch ($m) {
        case 'GET':
        case 'HEAD':
            bucket_require($b);
            if ($q('uploadId') && $m === 'GET') {
                authorize('list', $b);
                s3_list_parts($b, $key);
                return;
            }
            $meta = obj_head($b, $key);
            if ($q('tagging')) {
                authorize('read', $b, $key, $meta);
                if (!$meta) throw s3err('NoSuchKey', ['Key' => $key]);
                send_xml(tags_to_xml($meta['tags'] ?? []));
                return;
            }
            if ($q('acl')) {
                authorize('read', $b, $key, $meta);
                if (!$meta) throw s3err('NoSuchKey', ['Key' => $key]);
                send_xml(acl_xml(($meta['acl'] ?? '') === 'public-read'));
                return;
            }
            if ($q('attributes') || $q('retention') || $q('legal-hold') || $q('torrent')) throw s3err('NotImplemented');
            authorize('read', $b, $key, $meta);
            if (!$meta) throw s3err('NoSuchKey', ['Key' => $key]);
            s3_get_object($meta);
            return;

        case 'PUT':
            bucket_require($b);
            if ($q('partNumber') && $q('uploadId')) {
                authorize('write', $b, $key);
                if (Req::header('x-amz-copy-source')) s3_upload_part_copy($b, $key);
                else s3_upload_part($b, $key);
                return;
            }
            if ($q('tagging') || $q('acl')) {
                authorize('write', $b, $key);
                $meta = obj_head($b, $key);
                if (!$meta) throw s3err('NoSuchKey', ['Key' => $key]);
                if ($q('tagging')) {
                    $meta['tags'] = tags_parse_xml(Req::smallBody());
                    if (!$meta['tags']) unset($meta['tags']);
                } else {
                    $acl = acl_from_request(true);
                    if ($acl === 'public-read') $meta['acl'] = 'public-read';
                    else unset($meta['acl']);
                }
                obj_update_meta($b, $key, $meta);
                send_empty(200);
                return;
            }
            if ($q('retention') || $q('legal-hold')) throw s3err('NotImplemented');
            authorize('write', $b, $key);
            if (Req::header('x-amz-copy-source')) s3_copy_object($b, $key);
            else s3_put_object($b, $key);
            return;

        case 'DELETE':
            bucket_require($b);
            authorize('write', $b, $key);
            if ($q('uploadId')) {
                mp_require($b, $key, Req::q('uploadId'));
                mp_abort(Req::q('uploadId'));
                send_empty(204);
                return;
            }
            if ($q('tagging')) {
                $meta = obj_head($b, $key);
                if (!$meta) throw s3err('NoSuchKey', ['Key' => $key]);
                unset($meta['tags']);
                obj_update_meta($b, $key, $meta);
                send_empty(204);
                return;
            }
            $ifMatch = Req::header('if-match');
            if ($ifMatch !== null && $ifMatch !== '') {
                $meta = obj_head($b, $key);
                if (!$meta) throw s3err('NoSuchKey', ['Key' => $key]);
                if (trim($ifMatch, '" ') !== $meta['etag'] && trim($ifMatch) !== '*') throw s3err('PreconditionFailed', ['Condition' => 'If-Match']);
            }
            obj_delete($b, $key);
            send_empty(204);
            return;

        case 'POST':
            bucket_require($b);
            authorize('write', $b, $key);
            if ($q('uploads')) {
                s3_create_multipart($b, $key);
                return;
            }
            if ($q('uploadId')) {
                s3_complete_multipart($b, $key);
                return;
            }
            throw s3err('NotImplemented');
    }
    throw s3err('MethodNotAllowed');
}

function s3_get_object(array $meta, array $override = []): void
{
    $size = (int)$meta['size'];
    $cond = check_conditions($meta);
    if ($cond === 304) {
        http_response_code(304);
        send_common_headers();
        header('ETag: ' . etag_q($meta['etag']));
        header('Last-Modified: ' . http_date($meta['lm']));
        return;
    }
    if ($cond === 412) throw s3err('PreconditionFailed', ['Condition' => 'If-Match']);

    $pn = Req::q('partNumber');
    if ($pn !== null && $pn !== '' && (int)$pn !== 1 && empty($meta['parts'])) throw s3err('InvalidPartNumber', ['Message' => 'The requested partnumber is not satisfiable']);
    if ($pn !== null && $pn !== '' && !empty($meta['parts']) && (int)$pn !== 1) throw s3err('NotImplemented', ['Message' => 'GET by partNumber > 1 is not supported']);

    $start = 0;
    $end = $size - 1;
    $status = 200;
    $range = Req::header('range');
    if ($range !== null && preg_match('/^bytes=(\d*)-(\d*)$/', trim($range), $mm) && ($mm[1] !== '' || $mm[2] !== '')) {
        if ($mm[1] === '') {
            $n = (int)$mm[2];
            if ($n === 0) throw s3err('InvalidRange', ['ActualObjectSize' => $size, 'RangeRequested' => $range]);
            $start = max(0, $size - $n);
        } else {
            $start = (int)$mm[1];
            if ($mm[2] !== '') $end = min((int)$mm[2], $size - 1);
        }
        if ($start >= $size || $start > $end) throw s3err('InvalidRange', ['ActualObjectSize' => $size, 'RangeRequested' => $range]);
        $status = 206;
    }
    $len = $size === 0 ? 0 : $end - $start + 1;
    $headers = object_headers($meta, $status === 200 && strtoupper(Req::header('x-amz-checksum-mode', '')) === 'ENABLED');
    foreach (['content-type', 'content-language', 'expires', 'cache-control', 'content-disposition', 'content-encoding'] as $r) {
        $v = Req::q('response-' . $r);
        if ($v !== null && $v !== '') {
            foreach ($headers as $hk => $_) if (strtolower($hk) === $r) unset($headers[$hk]);
            $headers[$r] = $v;
        }
    }
    foreach ($override as $ok => $ov) {
        foreach ($headers as $hk => $_) if (strtolower($hk) === strtolower($ok)) unset($headers[$hk]);
        $headers[$ok] = $ov;
    }
    disable_output_buffering();
    http_response_code($status);
    send_common_headers();
    foreach ($headers as $k => $v) header("$k: " . str_replace(["\r", "\n"], '', (string)$v));
    content_length($len);
    if ($status === 206) header("Content-Range: bytes $start-$end/$size");
    if (Req::$method === 'HEAD' || $len === 0) return;
    @set_time_limit(0);
    obj_output($meta, $start, $len);
}

function s3_put_object(string $b, string $key): void
{
    $existing = null;
    $inm = Req::header('if-none-match');
    $im = Req::header('if-match');
    if (($inm !== null && $inm !== '') || ($im !== null && $im !== '')) {
        $existing = obj_head($b, $key);
        if ($inm !== null && trim($inm) === '*' && $existing) throw s3err('PreconditionFailed', ['Condition' => 'If-None-Match']);
        if ($im !== null && $im !== '') {
            if (!$existing) throw s3err('NoSuchKey', ['Key' => $key]);
            if (trim($im, '" ') !== $existing['etag'] && trim($im) !== '*') throw s3err('PreconditionFailed', ['Condition' => 'If-Match']);
        }
    }
    if (Req::header('content-length') === null && Req::header('transfer-encoding') === null && Req::header('x-amz-decoded-content-length') === null) {
        throw s3err('MissingContentLength');
    }
    @set_time_limit(0);
    $meta = meta_from_headers();
    $max = (int)cfg('max_object_size', 0);
    $stored = obj_store($b, $key, $meta, fn($fp) => body_pipe($fp, $max > 0 ? $max : null));
    $h = ['ETag' => etag_q($stored['etag'])];
    foreach ($stored['checksum'] ?? [] as $alg => $v) $h['x-amz-checksum-' . $alg] = $v;
    send_empty(200, $h);
}

/** Parses x-amz-copy-source into [bucket, key]. */
function parse_copy_source(): array
{
    $src = Req::header('x-amz-copy-source', '');
    $qpos = strpos($src, '?');
    if ($qpos !== false) {
        $vq = Req::parseQuery(substr($src, $qpos + 1));
        if (isset($vq['versionId']) && $vq['versionId'] !== 'null') throw s3err('NotImplemented', ['Message' => 'Versioning is not supported']);
        $src = substr($src, 0, $qpos);
    }
    $src = rawurldecode(ltrim($src, '/'));
    $slash = strpos($src, '/');
    if ($slash === false) throw s3err('InvalidArgument', ['Message' => 'Copy Source must mention the source bucket and key: sourcebucket/sourcekey']);
    $sb = substr($src, 0, $slash);
    $sk = substr($src, $slash + 1);
    if (!bucket_exists($sb)) throw s3err('NoSuchBucket', ['BucketName' => $sb]);
    validate_key($sk);
    return [$sb, $sk];
}

function s3_copy_object(string $b, string $key): void
{
    [$sb, $sk] = parse_copy_source();
    $src = obj_head($sb, $sk);
    authorize('read', $sb, $sk, $src);
    if (!$src) throw s3err('NoSuchKey', ['Key' => $sk]);
    $c = check_conditions($src, 'x-amz-copy-source-');
    if ($c !== null) throw s3err('PreconditionFailed');

    $replace = strtoupper(Req::header('x-amz-metadata-directive', 'COPY')) === 'REPLACE';
    $replaceTags = strtoupper(Req::header('x-amz-tagging-directive', 'COPY')) === 'REPLACE';
    if ($replace) {
        $meta = meta_from_headers();
        unset($meta['tags']);
    } else {
        $meta = array_intersect_key($src, array_flip(['ct', 'meta', 'h', 'sc', 'parts']));
        $acl = acl_from_request(false);
        if ($acl === 'public-read') $meta['acl'] = 'public-read';
    }
    $tags = $replaceTags ? tags_from_header(Req::header('x-amz-tagging')) : ($src['tags'] ?? []);
    if ($tags) $meta['tags'] = $tags;
    else unset($meta['tags']);

    if ($sb === $b && $sk === $key) {
        $sc = Req::header('x-amz-storage-class');
        if (!$replace && !$replaceTags && ($sc === null || $sc === '')) {
            throw s3err('InvalidRequest', ['Message' => "This copy request is illegal because it is trying to copy an object to itself without changing the object's metadata, storage class, website redirect location or encryption attributes."]);
        }
        $new = $src;
        foreach (['ct', 'meta', 'h', 'tags', 'acl', 'sc'] as $f) unset($new[$f]);
        $new = array_merge($new, $meta);
        $new['lm'] = microtime(true);
        $stored = obj_update_meta($b, $key, $new);
    } else {
        @set_time_limit(0);
        $stored = obj_store($b, $key, $meta, function ($dst) use ($src) {
            $in = obj_open($src);
            $n = stream_copy_to_stream($in, $dst, (int)$src['size']);
            fclose($in);
            if ($n !== (int)$src['size']) throw s3err('InternalError', ['Message' => 'Copy failed']);
            return ['size' => $src['size'], 'etag' => $src['etag'], 'checksum' => $src['checksum'] ?? []];
        });
    }
    send_xml('<CopyObjectResult xmlns="' . S3_NS . '"><LastModified>' . iso8601($stored['lm']) . '</LastModified><ETag>' . x(etag_q($stored['etag'])) . '</ETag></CopyObjectResult>');
}

/* ---------------------------------------------------------------- multipart */

function part_number(): int
{
    $n = Req::q('partNumber', '');
    if (!is_digits($n) || (int)$n < 1 || (int)$n > 10000) throw s3err('InvalidArgument', ['Message' => 'Part number must be an integer between 1 and 10000, inclusive']);
    return (int)$n;
}

function s3_create_multipart(string $b, string $key): void
{
    $meta = meta_from_headers();
    $id = mp_create($b, $key, $meta);
    $h = [];
    $alg = Req::header('x-amz-checksum-algorithm');
    if ($alg) $h['x-amz-checksum-algorithm'] = $alg;
    send_xml('<InitiateMultipartUploadResult xmlns="' . S3_NS . '"><Bucket>' . x($b) . '</Bucket><Key>' . x($key) . '</Key><UploadId>' . $id . '</UploadId></InitiateMultipartUploadResult>', 200, $h);
}

function s3_upload_part(string $b, string $key): void
{
    $id = Req::q('uploadId');
    mp_require($b, $key, $id);
    $n = part_number();
    @set_time_limit(0);
    $max = (int)cfg('max_part_size', 5368709120);
    $p = mp_store_part($id, $n, fn($fp) => body_pipe($fp, $max));
    $h = ['ETag' => etag_q($p['etag'])];
    foreach ($p['checksum'] ?? [] as $alg => $v) $h['x-amz-checksum-' . $alg] = $v;
    send_empty(200, $h);
}

function s3_upload_part_copy(string $b, string $key): void
{
    $id = Req::q('uploadId');
    mp_require($b, $key, $id);
    $n = part_number();
    [$sb, $sk] = parse_copy_source();
    $src = obj_head($sb, $sk);
    authorize('read', $sb, $sk, $src);
    if (!$src) throw s3err('NoSuchKey', ['Key' => $sk]);
    if (check_conditions($src, 'x-amz-copy-source-') !== null) throw s3err('PreconditionFailed');
    $size = (int)$src['size'];
    $start = 0;
    $len = $size;
    $range = Req::header('x-amz-copy-source-range');
    if ($range) {
        if (!preg_match('/^bytes=(\d+)-(\d+)$/', trim($range), $mm) || (int)$mm[1] > (int)$mm[2] || (int)$mm[2] >= $size) {
            throw s3err('InvalidArgument', ['Message' => 'The x-amz-copy-source-range value must be of the form bytes=first-last where first and last are the zero-based offsets of the first and last bytes to copy']);
        }
        $start = (int)$mm[1];
        $len = (int)$mm[2] - $start + 1;
    }
    @set_time_limit(0);
    $p = mp_store_part($id, $n, function ($dst) use ($src, $start, $len) {
        $in = obj_open($src, $start);
        $md5 = hash_init('md5');
        $left = $len;
        while ($left > 0) {
            $d = fread($in, min(1048576, $left));
            if ($d === false || $d === '') break;
            hash_update($md5, $d);
            fwrite($dst, $d);
            $left -= strlen($d);
        }
        fclose($in);
        if ($left !== 0) throw s3err('InternalError', ['Message' => 'Copy failed']);
        return ['size' => $len, 'etag' => hash_final($md5), 'checksum' => []];
    });
    send_xml('<CopyPartResult xmlns="' . S3_NS . '"><LastModified>' . iso8601($p['lm']) . '</LastModified><ETag>' . x(etag_q($p['etag'])) . '</ETag></CopyPartResult>');
}

function s3_list_parts(string $b, string $key): void
{
    $id = Req::q('uploadId');
    mp_require($b, $key, $id);
    $marker = (int)Req::q('part-number-marker', '0');
    $max = list_max_keys('max-parts');
    $parts = array_filter(mp_parts($id), fn($n) => $n > $marker, ARRAY_FILTER_USE_KEY);
    $trunc = count($parts) > $max;
    $page = array_slice($parts, 0, $max, true);
    $x = '<ListPartsResult xmlns="' . S3_NS . '"><Bucket>' . x($b) . '</Bucket><Key>' . x($key) . '</Key><UploadId>' . $id . '</UploadId>'
        . owner_xml('Initiator') . owner_xml() . '<StorageClass>STANDARD</StorageClass><PartNumberMarker>' . $marker . '</PartNumberMarker>';
    if ($page) $x .= '<NextPartNumberMarker>' . array_key_last($page) . '</NextPartNumberMarker>';
    $x .= '<MaxParts>' . $max . '</MaxParts><IsTruncated>' . ($trunc ? 'true' : 'false') . '</IsTruncated>';
    foreach ($page as $n => $p) {
        $x .= '<Part><PartNumber>' . $n . '</PartNumber><LastModified>' . iso8601($p['lm']) . '</LastModified><ETag>' . x(etag_q($p['etag'])) . '</ETag><Size>' . (int)$p['size'] . '</Size>';
        foreach ($p['checksum'] ?? [] as $alg => $v) $x .= '<Checksum' . strtoupper($alg) . '>' . x($v) . '</Checksum' . strtoupper($alg) . '>';
        $x .= '</Part>';
    }
    send_xml($x . '</ListPartsResult>');
}

function s3_complete_multipart(string $b, string $key): void
{
    $id = Req::q('uploadId');
    $info = mp_require($b, $key, $id);
    $xml = parse_xml(Req::smallBody());
    $req = [];
    foreach (xchildren($xml, 'Part') as $p) {
        $req[] = [(int)xtext($p, 'PartNumber', '0'), trim((string)xtext($p, 'ETag', ''), '" ')];
    }
    if (!$req) throw s3err('MalformedXML', ['Message' => 'You must specify at least one part']);
    $have = mp_parts($id);
    $prev = 0;
    $total = 0;
    $md5s = '';
    foreach ($req as [$n, $etag]) {
        if ($n <= $prev) throw s3err('InvalidPartOrder');
        $prev = $n;
        if (!isset($have[$n]) || ($etag !== '' && $etag !== $have[$n]['etag'])) throw s3err('InvalidPart', ['PartNumber' => $n, 'UploadId' => $id]);
        $total += $have[$n]['size'];
        $md5s .= hex2bin($have[$n]['etag']);
    }
    $minPart = (int)cfg('min_part_size', 0);
    if ($minPart > 0) {
        foreach (array_slice($req, 0, -1) as [$n]) {
            if ($have[$n]['size'] < $minPart) throw s3err('EntityTooSmall', ['ProposedSize' => $have[$n]['size'], 'MinSizeAllowed' => $minPart, 'PartNumber' => $n]);
        }
    }
    $etag = md5($md5s) . '-' . count($req);
    $inm = Req::header('if-none-match');
    if ($inm !== null && trim($inm) === '*' && obj_head($b, $key)) throw s3err('PreconditionFailed', ['Condition' => 'If-None-Match']);

    @set_time_limit(0);
    ignore_user_abort(true);
    // Large merges can take a while: like S3, answer 200 early and send whitespace to keep the connection alive.
    $streaming = $total > 64 * 1048576;
    if ($streaming) {
        disable_output_buffering();
        http_response_code(200);
        send_common_headers();
        header('Content-Type: application/xml');
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        @flush();
    }
    $lastPing = time();
    try {
        $meta = $info['meta'] ?? [];
        $meta['parts'] = count($req);
        $stored = obj_store($b, $key, $meta, function ($dst) use ($req, $id, $total, $etag, $streaming, &$lastPing) {
            foreach ($req as [$n]) {
                $in = fopen(mp_part_file($id, $n), 'rb');
                while (!feof($in)) {
                    $d = fread($in, 4194304);
                    if ($d === false || $d === '') break;
                    if (fwrite($dst, $d) !== strlen($d)) throw s3err('InternalError', ['Message' => 'Disk write failed (disk full?)']);
                    if ($streaming && time() - $lastPing >= 5) {
                        echo ' ';
                        @flush();
                        $lastPing = time();
                    }
                }
                fclose($in);
            }
            return ['size' => $total, 'etag' => $etag, 'checksum' => []];
        });
    } catch (S3Error $e) {
        if (!$streaming) throw $e;
        echo '<Error><Code>' . x($e->s3code) . '</Code><Message>' . x($e->getMessage()) . '</Message><RequestId>' . request_id() . '</RequestId></Error>';
        return;
    }
    mp_abort($id);
    $loc = Req::baseUrl() . '/' . $b . '/' . str_replace('%2F', '/', rawurlencode($key));
    $body = '<CompleteMultipartUploadResult xmlns="' . S3_NS . '"><Location>' . x($loc) . '</Location><Bucket>' . x($b) . '</Bucket><Key>' . x($key) . '</Key><ETag>' . x(etag_q($stored['etag'])) . '</ETag></CompleteMultipartUploadResult>';
    if ($streaming) echo $body;
    else send_xml($body, 200, ['ETag' => etag_q($stored['etag'])]);
}

/* ---------------------------------------------------------------- browser POST upload */

function s3_post_object(string $b): void
{
    bucket_require($b);
    $f = [];
    foreach ($_POST as $k => $v) $f[strtolower($k)] = is_array($v) ? '' : (string)$v;
    if (empty($_FILES['file']) || ($_FILES['file']['error'] ?? 1) !== UPLOAD_ERR_OK) {
        $err = $_FILES['file']['error'] ?? null;
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) throw s3err('EntityTooLarge', ['Message' => 'File exceeds the PHP upload_max_filesize limit of this server']);
        throw s3err('InvalidArgument', ['Message' => 'POST requires exactly one file upload per request.']);
    }
    $file = $_FILES['file'];
    if (!isset($f['key'])) throw s3err('InvalidArgument', ['Message' => 'Bucket POST must contain a field named \'key\'.']);
    $key = str_replace('${filename}', basename($file['name']), $f['key']);
    validate_key($key);
    $size = (int)$file['size'];

    if (isset($f['policy']) && isset($f['awsaccesskeyid'])) {
        // Legacy SigV2 policy (boto3 generate_presigned_post default).
        $k = key_find($f['awsaccesskeyid']);
        if (!$k || empty($k['active'])) throw s3err('InvalidAccessKeyId', ['AWSAccessKeyId' => $f['awsaccesskeyid']]);
        if (!hash_equals(base64_encode(hash_hmac('sha1', $f['policy'], $k['sk'], true)), (string)($f['signature'] ?? ''))) {
            auth_note_failure();
            throw s3err('SignatureDoesNotMatch');
        }
    }
    if (isset($f['policy'])) {
        $isV2 = isset($f['awsaccesskeyid']);
        $cred = $f['x-amz-credential'] ?? '';
        $sig = $f['x-amz-signature'] ?? '';
        if (!$isV2) {
            if (($f['x-amz-algorithm'] ?? '') !== 'AWS4-HMAC-SHA256') throw s3err('InvalidRequest', ['Message' => 'Only AWS4-HMAC-SHA256 POST policies are supported']);
            $parts = explode('/', $cred);
            if (count($parts) !== 5) throw s3err('InvalidArgument', ['Message' => 'Invalid x-amz-credential']);
            [$ak, $date, $region, $service] = $parts;
            $k = key_find($ak);
            if (!$k || empty($k['active'])) throw s3err('InvalidAccessKeyId', ['AWSAccessKeyId' => $ak]);
            $calc = hash_hmac('sha256', $f['policy'], sig_signing_key($k['sk'], $date, $region, $service));
            if (!hash_equals($calc, strtolower($sig))) {
                auth_note_failure();
                throw s3err('SignatureDoesNotMatch');
            }
        }
        $policy = json_decode(base64_decode($f['policy']), true);
        if (!is_array($policy)) throw s3err('InvalidPolicyDocument', ['Message' => 'Invalid Policy: Invalid JSON.']);
        if (!isset($policy['expiration']) || strtotime($policy['expiration']) < time()) throw s3err('AccessDenied', ['Message' => 'Invalid according to Policy: Policy expired.']);
        $fields = $f + ['bucket' => $b, 'key' => $f['key']];
        foreach ($policy['conditions'] ?? [] as $c) {
            if (is_array($c) && !array_is_list($c)) {
                foreach ($c as $ck => $cv) {
                    if ((string)($fields[strtolower($ck)] ?? '') !== (string)$cv) throw s3err('AccessDenied', ['Message' => "Invalid according to Policy: Policy Condition failed: [\"eq\", \"\$$ck\", \"$cv\"]"]);
                }
            } elseif (is_array($c) && count($c) === 3) {
                $op = strtolower((string)$c[0]);
                if ($op === 'content-length-range') {
                    if ($size < (int)$c[1] || $size > (int)$c[2]) throw s3err('EntityTooLarge', ['Message' => 'Your proposed upload exceeds the maximum allowed size']);
                    continue;
                }
                $field = strtolower(ltrim((string)$c[1], '$'));
                $val = (string)($fields[$field] ?? '');
                if ($op === 'eq' && $val !== (string)$c[2]) throw s3err('AccessDenied', ['Message' => "Invalid according to Policy: Policy Condition failed: [\"eq\", \"\$$field\", \"{$c[2]}\"]"]);
                if ($op === 'starts-with' && !str_starts_with($val, (string)$c[2])) throw s3err('AccessDenied', ['Message' => "Invalid according to Policy: Policy Condition failed: [\"starts-with\", \"\$$field\", \"{$c[2]}\"]"]);
            }
        }
        Auth::$key = $k;
        Auth::$mode = 'header';
    } else {
        Auth::$key = null;
        Auth::$mode = 'anon';
    }
    authorize('write', $b, $key);

    $meta = ['ct' => $f['content-type'] ?? ($file['type'] ?: 'binary/octet-stream')];
    $user = [];
    foreach ($f as $k2 => $v) if (str_starts_with($k2, 'x-amz-meta-')) $user[substr($k2, 11)] = $v;
    if ($user) $meta['meta'] = $user;
    $hdr = [];
    foreach (['cache-control', 'content-disposition', 'content-encoding', 'expires'] as $h) if (isset($f[$h]) && $f[$h] !== '') $hdr[$h] = $f[$h];
    if ($hdr) $meta['h'] = $hdr;
    if (in_array($f['acl'] ?? '', ['public-read', 'public-read-write'], true)) $meta['acl'] = 'public-read';
    if (!empty($f['tagging'])) $meta['tags'] = tags_parse_xml($f['tagging']);

    $stored = obj_store($b, $key, $meta, function ($dst) use ($file) {
        $in = fopen($file['tmp_name'], 'rb');
        $md5 = hash_init('md5');
        $size = 0;
        while (!feof($in)) {
            $d = fread($in, 1048576);
            if ($d === false || $d === '') break;
            hash_update($md5, $d);
            fwrite($dst, $d);
            $size += strlen($d);
        }
        fclose($in);
        return ['size' => $size, 'etag' => hash_final($md5), 'checksum' => []];
    });

    $etag = etag_q($stored['etag']);
    $loc = Req::baseUrl() . '/' . $b . '/' . str_replace('%2F', '/', rawurlencode($key));
    if (!empty($f['success_action_redirect'])) {
        $r = $f['success_action_redirect'];
        $r .= (str_contains($r, '?') ? '&' : '?') . 'bucket=' . rawurlencode($b) . '&key=' . rawurlencode($key) . '&etag=' . rawurlencode($etag);
        send_empty(303, ['Location' => $r, 'ETag' => $etag]);
        return;
    }
    $st = (int)($f['success_action_status'] ?? 204);
    if ($st === 201) {
        send_xml('<PostResponse><Location>' . x($loc) . '</Location><Bucket>' . x($b) . '</Bucket><Key>' . x($key) . '</Key><ETag>' . x($etag) . '</ETag></PostResponse>', 201, ['ETag' => $etag, 'Location' => $loc]);
        return;
    }
    send_empty($st === 200 ? 200 : 204, ['ETag' => $etag]);
}
