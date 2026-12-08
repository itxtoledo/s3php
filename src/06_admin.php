<?php
/* ================================================================== admin session */

function admin_account(): array
{
    return json_read(data_dir('admin.json'), []);
}

function b64url(string $s): string
{
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

function admin_token(string $user, int $exp): string
{
    $acc = admin_account();
    $p = b64url(json_encode(['u' => $user, 'e' => $exp, 'v' => substr(sha1($acc['hash'] ?? ''), 0, 10)]));
    return $p . '.' . hash_hmac('sha256', $p, cfg('app_secret'));
}

function admin_current_user(): ?string
{
    $c = $_COOKIE['s3php_admin'] ?? '';
    if (!str_contains($c, '.')) return null;
    [$p, $sig] = explode('.', $c, 2);
    if (!hash_equals(hash_hmac('sha256', $p, cfg('app_secret')), $sig)) return null;
    $d = json_decode(base64_decode(strtr($p, '-_', '+/')), true);
    if (!is_array($d) || ($d['e'] ?? 0) < time()) return null;
    $acc = admin_account();
    if (($d['u'] ?? '') !== ($acc['user'] ?? null)) return null;
    if (($d['v'] ?? '') !== substr(sha1($acc['hash'] ?? ''), 0, 10)) return null;
    return $d['u'];
}

function admin_set_cookie(string $value, int $exp): void
{
    setcookie('s3php_admin', $value, [
        'expires' => $exp,
        'path' => (Req::$base === '' ? '' : Req::$base) . '/_admin',
        'secure' => Req::scheme() === 'https',
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
}

function admin_url(string $sub = ''): string
{
    return Req::$base . '/_admin' . $sub;
}

/* ================================================================== routing */

function admin_handle(): void
{
    $sub = substr(Req::$path, strlen('/_admin'));
    if ($sub === '' || $sub === '/') {
        admin_page();
        return;
    }
    if (!str_starts_with($sub, '/api/')) {
        http_response_code(404);
        echo 'Not found';
        return;
    }
    $action = substr($sub, 5);
    try {
        admin_api($action);
    } catch (S3Error $e) {
        admin_json(['error' => $e->getMessage(), 'code' => $e->s3code], $e->status >= 400 && $e->status < 600 ? $e->status : 400);
    } catch (Throwable $e) {
        log_error($e);
        admin_json(['error' => $e->getMessage()], 500);
    }
}

function admin_json($data, int $status = 200): void
{
    if (headers_sent()) return;
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

function admin_input(): array
{
    $d = json_decode(Req::smallBody(), true);
    return is_array($d) ? $d : [];
}

function admin_api(string $action): void
{
    $readOnlyGet = ['raw', 'download', 'thumb'];
    // State-changing requests must carry a custom header (blocks cross-site form posts).
    if (!in_array($action, $readOnlyGet, true) && Req::header('x-s3php') !== '1') {
        admin_json(['error' => 'Missing X-S3PHP header'], 400);
        return;
    }

    if ($action === 'login') {
        if (auth_is_blocked()) throw s3err('SlowDown', ['Message' => 'Muitas tentativas. Aguarde 10 minutos.']);
        $in = admin_input();
        $acc = admin_account();
        if (($in['user'] ?? '') !== ($acc['user'] ?? null) || !password_verify((string)($in['pass'] ?? ''), $acc['hash'] ?? '')) {
            auth_note_failure();
            admin_json(['error' => 'Usuário ou senha inválidos'], 401);
            return;
        }
        $exp = time() + 86400 * 7;
        admin_set_cookie(admin_token($acc['user'], $exp), $exp);
        admin_json(['ok' => true, 'user' => $acc['user']]);
        return;
    }
    if ($action === 'session') {
        admin_json(['user' => admin_current_user(), 'version' => S3PHP_VERSION]);
        return;
    }

    $user = admin_current_user();
    if (!$user) {
        admin_json(['error' => 'Sessão expirada. Entre novamente.', 'code' => 'login'], 401);
        return;
    }
    $fn = 'admin_api_' . preg_replace('/[^a-z_]/', '', $action);
    if (!function_exists($fn)) {
        admin_json(['error' => 'Ação desconhecida'], 404);
        return;
    }
    $fn();
}

/* ================================================================== API actions */

function admin_api_logout(): void
{
    admin_set_cookie('', time() - 3600);
    admin_json(['ok' => true]);
}

function admin_api_overview(): void
{
    $buckets = [];
    foreach (bucket_list() as $b) {
        $m = bucket_meta($b['name']);
        $buckets[] = [
            'name' => $b['name'],
            'created' => (int)$b['created'],
            'public' => ($m['acl'] ?? '') === 'public-read',
            'cors' => !empty($m['cors']),
            'policy' => !empty($m['policy']),
            'lifecycle' => !empty($m['lifecycle']),
        ];
    }
    $pending = 0;
    foreach (mp_list_ids() as $id) if (mp_info($id)) $pending++;
    admin_json([
        'buckets' => $buckets,
        'endpoint' => Req::baseUrl(),
        'region' => cfg('region', 'us-east-1'),
        'disk_free' => @disk_free_space(data_dir()) ?: null,
        'disk_total' => @disk_total_space(data_dir()) ?: null,
        'keys' => count(keys_all()),
        'multipart_pending' => $pending,
        'php' => PHP_VERSION,
        'gd' => extension_loaded('gd'),
        'version' => S3PHP_VERSION,
        'chunk' => (int)cfg('admin_chunk_size', 8 * 1048576),
        'user' => admin_current_user(),
    ]);
}

function admin_api_bucket_create(): void
{
    $in = admin_input();
    $name = strtolower(trim((string)($in['name'] ?? '')));
    if (!valid_bucket_name($name)) throw s3err('InvalidBucketName', ['Message' => 'Nome inválido: use 3 a 63 caracteres: letras minúsculas, números, "-" e "."']);
    bucket_create($name, !empty($in['public']) ? ['acl' => 'public-read'] : []);
    admin_json(['ok' => true]);
}

function admin_api_bucket_delete(): void
{
    $in = admin_input();
    bucket_delete((string)($in['name'] ?? ''), !empty($in['force']));
    admin_json(['ok' => true]);
}

function admin_api_bucket_get(): void
{
    $b = (string)(admin_input()['name'] ?? '');
    $m = bucket_require($b);
    admin_json([
        'name' => $b,
        'public' => ($m['acl'] ?? '') === 'public-read',
        'cors' => $m['cors'] ?? [],
        'policy' => $m['policy'] ?? '',
        'lifecycle' => $m['lifecycle'] ?? [],
        'created' => (int)($m['created'] ?? 0),
    ]);
}

function admin_api_bucket_save(): void
{
    $in = admin_input();
    $b = (string)($in['name'] ?? '');
    $m = bucket_require($b);
    if (isset($in['public'])) {
        if ($in['public']) $m['acl'] = 'public-read';
        else unset($m['acl']);
    }
    if (array_key_exists('cors', $in)) {
        $rules = [];
        foreach ((array)$in['cors'] as $r) {
            $rule = [
                'origins' => array_values(array_filter(array_map('trim', (array)($r['origins'] ?? [])))),
                'methods' => array_values(array_filter(array_map(fn($v) => strtoupper(trim($v)), (array)($r['methods'] ?? [])))),
                'headers' => array_values(array_filter(array_map('trim', (array)($r['headers'] ?? [])))),
                'expose' => array_values(array_filter(array_map('trim', (array)($r['expose'] ?? [])))),
            ];
            if (isset($r['max_age']) && $r['max_age'] !== '') $rule['max_age'] = (int)$r['max_age'];
            if (!$rule['origins'] || !$rule['methods']) throw s3err('InvalidArgument', ['Message' => 'Cada regra CORS precisa de ao menos uma origem e um método']);
            $rules[] = $rule;
        }
        if ($rules) $m['cors'] = $rules;
        else unset($m['cors']);
    }
    if (array_key_exists('policy', $in)) {
        $p = trim((string)$in['policy']);
        if ($p === '') unset($m['policy']);
        else {
            $d = json_decode($p, true);
            if (!is_array($d) || !isset($d['Statement'])) throw s3err('InvalidArgument', ['Message' => 'A política precisa ser um JSON válido com "Statement"']);
            $m['policy'] = $p;
        }
    }
    if (array_key_exists('expire_days', $in)) {
        $days = (int)$in['expire_days'];
        unset($m['lifecycle'], $m['lifecycle_xml']);
        if ($days > 0) {
            $m['lifecycle'] = [['id' => 'admin-expire', 'enabled' => true, 'prefix' => '', 'days' => $days]];
            $m['lifecycle_xml'] = '<LifecycleConfiguration xmlns="' . S3_NS . '"><Rule><ID>admin-expire</ID><Filter><Prefix></Prefix></Filter><Status>Enabled</Status><Expiration><Days>' . $days . '</Days></Expiration></Rule></LifecycleConfiguration>';
        }
    }
    bucket_save_meta($b, $m);
    admin_json(['ok' => true]);
}

function admin_api_bucket_stats(): void
{
    $b = (string)(admin_input()['name'] ?? '');
    bucket_require($b);
    @set_time_limit(60);
    $deadline = microtime(true) + 25;
    $count = 0;
    $bytes = 0;
    $complete = true;
    foreach (tree_walk(obj_root($b), '', '', null, false) as $item) {
        $m = obj_read_meta($item['f']);
        if ($m) {
            $count++;
            $bytes += (int)$m['size'];
        }
        if (microtime(true) > $deadline) {
            $complete = false;
            break;
        }
    }
    admin_json(['count' => $count, 'bytes' => $bytes, 'complete' => $complete]);
}

function admin_file_entry(array $o, string $prefix): array
{
    return [
        'key' => $o['key'],
        'name' => substr($o['key'], strlen($prefix)),
        'size' => (int)$o['size'],
        'lm' => (int)$o['lm'],
        'ct' => $o['ct'] ?? '',
        'etag' => $o['etag'],
        'public' => ($o['acl'] ?? '') === 'public-read',
    ];
}

function admin_api_list(): void
{
    $in = admin_input();
    $b = (string)($in['bucket'] ?? '');
    $prefix = (string)($in['prefix'] ?? '');
    $search = (string)($in['search'] ?? '');
    bucket_require($b);
    $token = isset($in['token']) && $in['token'] !== '' ? (string)$in['token'] : null;
    $r = list_objects($b, $prefix . $search, '/', $token, 200);
    $folders = [];
    foreach ($r['prefixes'] as $p) $folders[] = ['prefix' => $p, 'name' => rtrim(substr($p, strlen($prefix)), '/')];
    $files = [];
    foreach ($r['objects'] as $o) {
        if ($o['key'] === $prefix) continue; // folder marker
        $files[] = admin_file_entry($o, $prefix);
    }
    admin_json(['folders' => $folders, 'files' => $files, 'next' => $r['truncated'] ? $r['next'] : null]);
}

function admin_api_head(): void
{
    $in = admin_input();
    $m = obj_head((string)$in['bucket'], (string)$in['key']);
    if (!$m) throw s3err('NoSuchKey');
    unset($m['_file'], $m['_off']);
    admin_json($m);
}

function admin_api_meta_save(): void
{
    $in = admin_input();
    $b = (string)$in['bucket'];
    $k = (string)$in['key'];
    $m = obj_head($b, $k);
    if (!$m) throw s3err('NoSuchKey');
    if (isset($in['ct']) && trim($in['ct']) !== '') $m['ct'] = trim($in['ct']);
    if (isset($in['public'])) {
        if ($in['public']) $m['acl'] = 'public-read';
        else unset($m['acl']);
    }
    if (isset($in['meta']) && is_array($in['meta'])) {
        $um = [];
        foreach ($in['meta'] as $mk => $mv) {
            $mk = strtolower(trim((string)$mk));
            if ($mk !== '' && preg_match('/^[a-z0-9_-]+$/', $mk)) $um[$mk] = (string)$mv;
        }
        if ($um) $m['meta'] = $um;
        else unset($m['meta']);
    }
    if (isset($in['headers']) && is_array($in['headers'])) {
        $hd = [];
        foreach (['cache-control', 'content-disposition', 'content-encoding', 'content-language'] as $h) {
            if (isset($in['headers'][$h]) && trim($in['headers'][$h]) !== '') $hd[$h] = trim($in['headers'][$h]);
        }
        if ($hd) $m['h'] = $hd;
        else unset($m['h']);
    }
    obj_update_meta($b, $k, $m);
    admin_json(['ok' => true]);
}

/** Collects every key under a prefix. */
function admin_keys_under(string $b, string $prefix): array
{
    $slash = strrpos($prefix, '/');
    $dirPart = $slash === false ? '' : substr($prefix, 0, $slash + 1);
    $rest = $slash === false ? $prefix : substr($prefix, $slash + 1);
    $dir = obj_root($b);
    if ($dirPart !== '') foreach (explode('/', substr($dirPart, 0, -1)) as $s) $dir .= '/' . seg_encode($s);
    $keys = [];
    if (!is_dir($dir)) return $keys;
    foreach (tree_walk($dir, $dirPart, $rest, null, false) as $item) $keys[] = $item['k'];
    return $keys;
}

function admin_api_delete(): void
{
    $in = admin_input();
    $b = (string)$in['bucket'];
    bucket_require($b);
    @set_time_limit(0);
    $n = 0;
    foreach ((array)($in['keys'] ?? []) as $k) {
        $k = (string)$k;
        if ($k === '') continue;
        if (str_ends_with($k, '/')) {
            foreach (admin_keys_under($b, $k) as $sub) if (obj_delete($b, $sub)) $n++;
        } elseif (obj_delete($b, $k)) {
            $n++;
        }
    }
    admin_json(['ok' => true, 'deleted' => $n]);
}

function admin_api_mkdir(): void
{
    $in = admin_input();
    $b = (string)$in['bucket'];
    bucket_require($b);
    $name = trim((string)$in['name'], '/');
    if ($name === '') throw s3err('InvalidArgument', ['Message' => 'Nome vazio']);
    $key = (string)($in['prefix'] ?? '') . $name . '/';
    validate_key($key);
    obj_store($b, $key, ['ct' => 'application/x-directory'], fn($fp) => ['size' => 0, 'etag' => md5(''), 'checksum' => []]);
    admin_json(['ok' => true]);
}

function obj_rename(string $b, string $from, string $to, bool $overwrite): void
{
    validate_key($to);
    $m = obj_head($b, $from);
    if (!$m) throw s3err('NoSuchKey', ['Message' => "Não encontrado: $from"]);
    if (!$overwrite && obj_head($b, $to)) throw s3err('InvalidRequest', ['Message' => "Já existe: $to"]);
    $dest = obj_path($b, $to);
    $ok = false;
    for ($i = 0; $i < 3 && !$ok; $i++) {
        obj_ensure_dirs($b, $to);
        $ok = @rename($m['_file'], $dest);
    }
    if (!$ok) throw s3err('InternalError', ['Message' => 'Não foi possível mover']);
    obj_prune_dirs($b, $m['_file']);
    $m['_file'] = $dest;
    $m['key'] = $to;
    obj_update_meta($b, $to, $m);
}

function admin_api_rename(): void
{
    $in = admin_input();
    $b = (string)$in['bucket'];
    bucket_require($b);
    $from = (string)$in['from'];
    $to = (string)$in['to'];
    if ($from === $to || $to === '') {
        admin_json(['ok' => true]);
        return;
    }
    @set_time_limit(0);
    if (str_ends_with($from, '/')) {
        if (!str_ends_with($to, '/')) $to .= '/';
        if (str_starts_with($to, $from)) throw s3err('InvalidArgument', ['Message' => 'Não é possível mover uma pasta para dentro dela mesma']);
        foreach (admin_keys_under($b, $from) as $k) obj_rename($b, $k, $to . substr($k, strlen($from)), false);
    } else {
        obj_rename($b, $from, $to, !empty($in['overwrite']));
    }
    admin_json(['ok' => true]);
}

/* ---------------------------------------------------------------- uploads (chunked, reuses multipart storage) */

function admin_api_up_init(): void
{
    $in = admin_input();
    $b = (string)$in['bucket'];
    bucket_require($b);
    $key = (string)$in['key'];
    validate_key($key);
    $ct = trim((string)($in['ct'] ?? ''));
    if ($ct === '' || $ct === 'application/octet-stream') $ct = guess_mime($key);
    $id = mp_create($b, $key, ['ct' => $ct]);
    admin_json(['id' => $id]);
}

function admin_api_up_part(): void
{
    $id = (string)Req::q('id', '');
    $n = (int)Req::q('n', '0');
    if (!mp_info($id) || $n < 1 || $n > 10000) throw s3err('NoSuchUpload');
    @set_time_limit(0);
    Auth::$mode = 'anon';
    Auth::$payload = 'UNSIGNED-PAYLOAD';
    $p = mp_store_part($id, $n, fn($fp) => body_pipe($fp));
    admin_json(['etag' => $p['etag'], 'size' => $p['size']]);
}

function admin_api_up_complete(): void
{
    $in = admin_input();
    $id = (string)$in['id'];
    $info = mp_info($id);
    if (!$info) throw s3err('NoSuchUpload');
    $count = (int)$in['parts'];
    $parts = mp_parts($id);
    $total = 0;
    $md5s = '';
    for ($i = 1; $i <= $count; $i++) {
        if (!isset($parts[$i])) throw s3err('InvalidPart', ['Message' => "Parte $i não encontrada"]);
        $total += $parts[$i]['size'];
        $md5s .= hex2bin($parts[$i]['etag']);
    }
    $etag = $count === 1 ? $parts[1]['etag'] : md5($md5s) . '-' . $count;
    @set_time_limit(0);
    ignore_user_abort(true);
    $meta = $info['meta'];
    if ($count > 1) $meta['parts'] = $count;
    obj_store($info['bucket'], $info['key'], $meta, function ($dst) use ($count, $id, $total, $etag) {
        for ($i = 1; $i <= $count; $i++) {
            $in = fopen(mp_part_file($id, $i), 'rb');
            stream_copy_to_stream($in, $dst);
            fclose($in);
        }
        return ['size' => $total, 'etag' => $etag, 'checksum' => []];
    });
    mp_abort($id);
    admin_json(['ok' => true]);
}

function admin_api_up_abort(): void
{
    $id = (string)(admin_input()['id'] ?? '');
    if (mp_info($id)) mp_abort($id);
    admin_json(['ok' => true]);
}

/* ---------------------------------------------------------------- file serving */

function admin_object_from_query(): array
{
    $b = (string)Req::q('bucket', '');
    $k = (string)Req::q('key', '');
    if (!bucket_exists($b)) throw s3err('NoSuchBucket');
    validate_key($k);
    $m = obj_head($b, $k);
    if (!$m) throw s3err('NoSuchKey');
    return $m;
}

function admin_api_raw(): void
{
    if (!admin_current_user()) {
        http_response_code(401);
        return;
    }
    $m = admin_object_from_query();
    // Uploaded files are untrusted: sandbox them so they cannot script the admin origin.
    $headers = [
        'Content-Security-Policy' => 'sandbox; default-src \'none\'; img-src \'self\' data:; media-src \'self\'; style-src \'unsafe-inline\'',
        'X-Content-Type-Options' => 'nosniff',
        'Cache-Control' => 'private, max-age=300',
        'Content-Disposition' => 'inline',
    ];
    // Browsers refuse to render PDFs in a sandbox; their viewer is isolated anyway.
    if (stripos($m['ct'] ?? '', 'application/pdf') === 0) unset($headers['Content-Security-Policy']);
    s3_get_object($m, $headers);
}

function admin_api_download(): void
{
    if (!admin_current_user()) {
        http_response_code(401);
        return;
    }
    $m = admin_object_from_query();
    $name = basename($m['key']);
    $ascii = preg_replace('/[^A-Za-z0-9._-]/', '_', $name);
    s3_get_object($m, [
        'Content-Disposition' => "attachment; filename=\"$ascii\"; filename*=UTF-8''" . rawurlencode($name),
        'Content-Type' => 'application/octet-stream',
        'X-Content-Type-Options' => 'nosniff',
    ]);
}

function admin_api_thumb(): void
{
    if (!admin_current_user()) {
        http_response_code(401);
        return;
    }
    $m = admin_object_from_query();
    $size = (int)(Req::q('s', '320'));
    $size = max(64, min(800, $size));
    $ct = strtolower($m['ct'] ?? '');
    $cacheDir = data_dir('thumbs');
    $useWebp = function_exists('imagewebp');
    $cache = $cacheDir . '/' . sha1($m['_file'] . '|' . $m['etag'] . '|' . $size) . ($useWebp ? '.webp' : '.jpg');
    $send = function (string $file, string $type) {
        header('Content-Type: ' . $type);
        header('Cache-Control: private, max-age=86400');
        content_length(filesize($file));
        readfile($file);
    };
    if (is_file($cache)) {
        @touch($cache);
        $send($cache, $useWebp ? 'image/webp' : 'image/jpeg');
        return;
    }
    $fail = function () {
        http_response_code(404);
        header('Cache-Control: private, max-age=600');
    };
    if (!extension_loaded('gd') || !preg_match('#^image/(jpeg|pjpeg|png|gif|webp|bmp|avif)#', $ct) || $m['size'] > 40 * 1048576) {
        $fail();
        return;
    }
    $fp = obj_open($m);
    $data = stream_get_contents($fp, (int)$m['size']);
    fclose($fp);
    $info = @getimagesizefromstring($data);
    if (!$info) {
        $fail();
        return;
    }
    $limit = ini_bytes(ini_get('memory_limit'));
    $need = $info[0] * $info[1] * 5 + strlen($data) + 8 * 1048576;
    if ($limit > 0 && memory_get_usage() + $need > $limit) {
        @ini_set('memory_limit', (string)(memory_get_usage() + $need + 16 * 1048576));
        if (ini_bytes(ini_get('memory_limit')) < memory_get_usage() + $need) {
            $fail();
            return;
        }
    }
    $img = @imagecreatefromstring($data);
    unset($data);
    if (!$img) {
        $fail();
        return;
    }
    $w = imagesx($img);
    $hgt = imagesy($img);
    $scale = min(1, $size / max($w, $hgt));
    $nw = max(1, (int)round($w * $scale));
    $nh = max(1, (int)round($hgt * $scale));
    $t = imagecreatetruecolor($nw, $nh);
    if ($useWebp) {
        imagealphablending($t, false);
        imagesavealpha($t, true);
        imagefill($t, 0, 0, imagecolorallocatealpha($t, 0, 0, 0, 127));
    } else {
        imagefill($t, 0, 0, imagecolorallocate($t, 255, 255, 255));
    }
    imagecopyresampled($t, $img, 0, 0, 0, 0, $nw, $nh, $w, $hgt);
    imagedestroy($img);
    if (!is_dir($cacheDir)) @mkdir($cacheDir, 0755, true);
    $tmp = $cache . '.tmp' . random_hex(3);
    $ok = $useWebp ? imagewebp($t, $tmp, 78) : imagejpeg($t, $tmp, 80);
    imagedestroy($t);
    if (!$ok || !@rename($tmp, $cache)) {
        @unlink($tmp);
        $fail();
        return;
    }
    $send($cache, $useWebp ? 'image/webp' : 'image/jpeg');
}

function admin_api_text(): void
{
    $in = admin_input();
    $m = obj_head((string)$in['bucket'], (string)$in['key']);
    if (!$m) throw s3err('NoSuchKey');
    $fp = obj_open($m);
    $data = fread($fp, min(262144, max(1, (int)$m['size']))) ?: '';
    fclose($fp);
    if (!utf8_valid($data)) {
        // Probably cut in the middle of a character, or not UTF-8 at all.
        $trim = substr($data, 0, -3);
        $data = utf8_valid($trim) ? $trim : (function_exists('mb_convert_encoding') ? mb_convert_encoding($data, 'UTF-8', 'ISO-8859-1') : preg_replace('/[\x80-\xff]/', '?', $data));
    }
    admin_json(['text' => $data, 'truncated' => $m['size'] > 262144]);
}

function admin_api_presign(): void
{
    $in = admin_input();
    $b = (string)$in['bucket'];
    $k = (string)$in['key'];
    $exp = max(60, min(604800, (int)($in['expires'] ?? 3600)));
    $method = strtoupper((string)($in['method'] ?? 'GET')) === 'PUT' ? 'PUT' : 'GET';
    $key = null;
    foreach (keys_all() as $c) {
        if (empty($c['active']) || !key_can_bucket($c, $b)) continue;
        if ($method === 'PUT' && ($c['perm'] ?? 'rw') !== 'rw') continue;
        if (!empty($in['ak']) && $c['ak'] !== $in['ak']) continue;
        $key = $c;
        break;
    }
    if (!$key) throw s3err('InvalidArgument', ['Message' => 'Nenhuma chave de API ativa com acesso a este bucket. Crie uma em "Chaves de API".']);
    admin_json([
        'url' => presign_url($key, $method, $b, $k, $exp),
        'public_url' => Req::baseUrl() . '/' . $b . '/' . str_replace('%2F', '/', rawurlencode($k)),
        'ak' => $key['ak'],
    ]);
}

/* ---------------------------------------------------------------- keys */

function admin_api_keys(): void
{
    admin_json(['keys' => keys_all()]);
}

function admin_clean_buckets($v): array
{
    $list = array_values(array_filter(array_map('trim', is_array($v) ? $v : explode(',', (string)$v))));
    return $list ?: ['*'];
}

function admin_api_key_create(): void
{
    $in = admin_input();
    $name = trim((string)($in['name'] ?? '')) ?: 'chave';
    $k = key_generate($name, ($in['perm'] ?? 'rw') === 'ro' ? 'ro' : 'rw', admin_clean_buckets($in['buckets'] ?? ['*']));
    admin_json(['key' => $k]);
}

function admin_api_key_update(): void
{
    $in = admin_input();
    with_lock('keys', function () use ($in) {
        $all = keys_all();
        $found = false;
        foreach ($all as &$k) {
            if ($k['ak'] !== ($in['ak'] ?? '')) continue;
            $found = true;
            if (isset($in['name'])) $k['name'] = trim((string)$in['name']) ?: $k['name'];
            if (isset($in['active'])) $k['active'] = (bool)$in['active'];
            if (isset($in['perm'])) $k['perm'] = $in['perm'] === 'ro' ? 'ro' : 'rw';
            if (isset($in['buckets'])) $k['buckets'] = admin_clean_buckets($in['buckets']);
        }
        unset($k);
        if (!$found) throw s3err('InvalidArgument', ['Message' => 'Chave não encontrada']);
        keys_save($all);
    });
    admin_json(['ok' => true]);
}

function admin_api_key_delete(): void
{
    $ak = (string)(admin_input()['ak'] ?? '');
    with_lock('keys', function () use ($ak) {
        keys_save(array_values(array_filter(keys_all(), fn($k) => $k['ak'] !== $ak)));
    });
    admin_json(['ok' => true]);
}

/* ---------------------------------------------------------------- settings / maintenance */

function admin_api_password(): void
{
    $in = admin_input();
    $acc = admin_account();
    if (!password_verify((string)($in['old'] ?? ''), $acc['hash'] ?? '')) throw s3err('AccessDenied', ['Message' => 'Senha atual incorreta']);
    $new = (string)($in['new'] ?? '');
    if (strlen($new) < 8) throw s3err('InvalidArgument', ['Message' => 'A nova senha precisa ter pelo menos 8 caracteres']);
    $user = trim((string)($in['user'] ?? '')) ?: $acc['user'];
    json_write(data_dir('admin.json'), ['user' => $user, 'hash' => password_hash($new, PASSWORD_DEFAULT)]);
    @chmod(data_dir('admin.json'), 0600);
    $exp = time() + 86400 * 7;
    admin_set_cookie(admin_token($user, $exp), $exp);
    admin_json(['ok' => true]);
}

function admin_api_gc(): void
{
    @set_time_limit(120);
    admin_json(gc_run(90));
}

function admin_api_uploads(): void
{
    $out = [];
    foreach (mp_list_ids() as $id) {
        $i = mp_info($id);
        if (!$i) continue;
        $parts = mp_parts($id);
        $out[] = ['id' => $id, 'bucket' => $i['bucket'], 'key' => $i['key'], 'initiated' => (int)$i['initiated'],
            'parts' => count($parts), 'bytes' => array_sum(array_column($parts, 'size'))];
    }
    usort($out, fn($a, $b) => $b['initiated'] <=> $a['initiated']);
    admin_json(['uploads' => $out]);
}

function admin_api_system(): void
{
    admin_json([
        'php' => PHP_VERSION,
        'sapi' => PHP_SAPI,
        'server' => $_SERVER['SERVER_SOFTWARE'] ?? '',
        'data_dir' => data_dir(),
        'memory_limit' => ini_get('memory_limit'),
        'max_execution_time' => ini_get('max_execution_time'),
        'upload_max_filesize' => ini_get('upload_max_filesize'),
        'post_max_size' => ini_get('post_max_size'),
        'gd' => extension_loaded('gd'),
        'webp' => function_exists('imagewebp'),
        'crc32c' => in_array('crc32c', hash_algos(), true),
        'disk_free' => @disk_free_space(data_dir()) ?: null,
        'disk_total' => @disk_total_space(data_dir()) ?: null,
        'version' => S3PHP_VERSION,
        'errors' => is_file(data_dir('tmp/.error.log')) ? array_slice(file(data_dir('tmp/.error.log'), FILE_IGNORE_NEW_LINES), -20) : [],
    ]);
}
