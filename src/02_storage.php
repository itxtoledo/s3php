<?php
/*
 * Disk layout (inside data_dir):
 *   buckets/<bucket>/bucket.json     bucket settings (acl, cors, policy, lifecycle, tags)
 *   buckets/<bucket>/o/<key tree>    one file per object: "<segment>.~o"
 *   multipart/<uploadId>/            info.json + 00001.part + 00001.json ...
 *   tmp/                             files being written (renamed into place when complete)
 *   thumbs/                          cached thumbnails for the admin panel
 *   keys.json, admin.json            API keys and admin login
 *
 * Object file = "S3PH" + uint32 header length + JSON metadata padded with spaces + raw data.
 * Keeping metadata inside the object file uses one inode per object (shared hosts limit inodes).
 */

const OBJ_MAGIC = 'S3PH';
const OBJ_SUFFIX = '.~o';
const LONGNAME_SUFFIX = '.~n';
const MAX_SEGMENT_ENCODED = 200;

/* ---------------------------------------------------------------- key <-> path */

function seg_encode(string $seg): string
{
    if ($seg === '') return '~e';
    if ($seg === '.') return '%2E';
    if ($seg === '..') return '%2E%2E';
    $enc = preg_replace_callback(
        '/[^A-Za-z0-9\-_. ()!,=@+&$\'\x80-\xff]/',
        fn($m) => sprintf('%%%02X', ord($m[0])),
        $seg
    );
    if (strlen($enc) > MAX_SEGMENT_ENCODED) return '~h' . sha1($seg);
    return $enc;
}

/** Decodes an encoded segment. Long (hashed) names need $dir to read the sidecar. */
function seg_decode(string $enc, string $dir): ?string
{
    if ($enc === '~e') return '';
    if (str_starts_with($enc, '~h')) {
        $n = @file_get_contents($dir . '/' . $enc . LONGNAME_SUFFIX);
        return $n === false ? null : $n;
    }
    return rawurldecode($enc);
}

function validate_key(string $key): void
{
    if ($key === '') throw s3err('InvalidArgument', ['Message' => 'Object key must not be empty']);
    if (strlen($key) > 1024) throw s3err('KeyTooLongError');
    if (!utf8_valid($key)) throw s3err('InvalidArgument', ['Message' => 'Object key must be valid UTF-8']);
    if (strpos($key, "\0") !== false) throw s3err('InvalidArgument', ['Message' => 'Object key contains a null byte']);
}

function valid_bucket_name(string $b): bool
{
    if (!preg_match('/^[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]$/', $b)) return false;
    if (strpos($b, '..') !== false || strpos($b, '.-') !== false || strpos($b, '-.') !== false) return false;
    if (preg_match('/^\d+\.\d+\.\d+\.\d+$/', $b)) return false;
    return true;
}

function bucket_dir(string $b): string
{
    return data_dir('buckets/' . $b);
}

function obj_root(string $b): string
{
    return bucket_dir($b) . '/o';
}

/** Absolute path of the object file for a key. */
function obj_path(string $b, string $key): string
{
    $segs = explode('/', $key);
    $last = array_pop($segs);
    $p = obj_root($b);
    foreach ($segs as $s) $p .= '/' . seg_encode($s);
    return $p . '/' . seg_encode($last) . OBJ_SUFFIX;
}

/** Creates the directories for a key, including sidecars for long names. */
function obj_ensure_dirs(string $b, string $key): void
{
    $segs = explode('/', $key);
    array_pop($segs);
    $p = obj_root($b);
    if (!is_dir($p)) @mkdir($p, 0755, true);
    foreach ($segs as $s) {
        $enc = seg_encode($s);
        $next = $p . '/' . $enc;
        if (!is_dir($next)) {
            @mkdir($next, 0755);
            if (str_starts_with($enc, '~h')) @file_put_contents($p . '/' . $enc . LONGNAME_SUFFIX, $s);
        }
        $p = $next;
    }
}

/** Removes now-empty directories from the object's directory up to the bucket root. */
function obj_prune_dirs(string $b, string $objFile): void
{
    $root = obj_root($b);
    $dir = dirname($objFile);
    while (strlen($dir) > strlen($root) && str_starts_with($dir, $root . '/')) {
        if (!@rmdir($dir)) break;
        $name = basename($dir);
        if (str_starts_with($name, '~h')) @unlink(dirname($dir) . '/' . $name . LONGNAME_SUFFIX);
        $dir = dirname($dir);
    }
}

/* ---------------------------------------------------------------- object files */

function obj_read_meta(string $file): ?array
{
    $fp = @fopen($file, 'rb');
    if (!$fp) return null;
    $head = fread($fp, 8);
    if (strlen($head) !== 8 || substr($head, 0, 4) !== OBJ_MAGIC) {
        fclose($fp);
        return null;
    }
    $total = unpack('N', substr($head, 4))[1];
    $json = $total > 8 ? fread($fp, $total - 8) : '';
    fclose($fp);
    $meta = json_decode(rtrim($json), true);
    if (!is_array($meta)) return null;
    $meta['_off'] = $total;
    $meta['_file'] = $file;
    return $meta;
}

/** Returns object metadata or null. */
function obj_head(string $b, string $key): ?array
{
    $f = obj_path($b, $key);
    if (!is_file($f)) return null;
    return obj_read_meta($f);
}

function obj_header_bytes(array $meta, int $reserve): string
{
    unset($meta['_off'], $meta['_file']);
    $json = json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (strlen($json) + 8 > $reserve) return '';
    return OBJ_MAGIC . pack('N', $reserve) . str_pad($json, $reserve - 8, ' ');
}

/**
 * Stores an object. $fill(resource $fp): array writes the data at the current
 * position and returns ['size'=>, 'etag'=>, 'checksum'=>[algo=>b64]].
 * The object becomes visible atomically when complete.
 */
function obj_store(string $b, string $key, array $meta, callable $fill): array
{
    $tmpDir = data_dir('tmp');
    if (!is_dir($tmpDir)) @mkdir($tmpDir, 0755, true);
    $base = json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $reserve = (int)(ceil((strlen($base) + 2048) / 4096) * 4096);
    $tmp = $tmpDir . '/obj-' . random_hex(8);
    $fp = fopen($tmp, 'w+b');
    if (!$fp) throw s3err('InternalError', ['Message' => 'Cannot create temporary file (disk full or not writable?)']);
    try {
        fwrite($fp, str_repeat(' ', $reserve));
        $info = $fill($fp);
        $meta['key'] = $key;
        $meta['size'] = $info['size'];
        $meta['etag'] = $info['etag'];
        if (!empty($info['checksum'])) $meta['checksum'] = $info['checksum'];
        $meta['lm'] = microtime(true);
        $header = obj_header_bytes($meta, $reserve);
        if ($header === '') throw s3err('InternalError', ['Message' => 'Metadata too large']);
        fseek($fp, 0);
        if (fwrite($fp, $header) !== strlen($header)) throw s3err('InternalError', ['Message' => 'Disk write failed']);
        fflush($fp);
        fclose($fp);
        $fp = null;
        $final = obj_path($b, $key);
        $ok = false;
        for ($i = 0; $i < 3 && !$ok; $i++) {
            obj_ensure_dirs($b, $key);
            $ok = @rename($tmp, $final);
        }
        if (!$ok) {
            if (is_dir($final)) throw s3err('InvalidRequest', ['Message' => 'Path conflict while writing object']);
            throw s3err('InternalError', ['Message' => 'Cannot move object into place']);
        }
        $meta['_off'] = $reserve;
        $meta['_file'] = $final;
        return $meta;
    } catch (Throwable $e) {
        if ($fp) fclose($fp);
        @unlink($tmp);
        throw $e;
    }
}

/** Rewrites the metadata of an existing object in place (falls back to a full copy). */
function obj_update_meta(string $b, string $key, array $meta): array
{
    $file = $meta['_file'];
    $reserve = $meta['_off'];
    $header = obj_header_bytes($meta, $reserve);
    if ($header !== '') {
        $fp = fopen($file, 'r+b');
        if ($fp && flock($fp, LOCK_EX)) {
            fwrite($fp, $header);
            fflush($fp);
            flock($fp, LOCK_UN);
            fclose($fp);
            return $meta;
        }
    }
    // Header too small: rewrite the whole object.
    $src = obj_read_meta($file);
    $copyMeta = $meta;
    unset($copyMeta['_off'], $copyMeta['_file'], $copyMeta['size'], $copyMeta['etag'], $copyMeta['checksum'], $copyMeta['lm'], $copyMeta['key']);
    $lm = $meta['lm'];
    $new = obj_store($b, $key, $copyMeta, function ($dst) use ($src, $meta) {
        $in = fopen($src['_file'], 'rb');
        fseek($in, $src['_off']);
        stream_copy_to_stream($in, $dst);
        fclose($in);
        return ['size' => $meta['size'], 'etag' => $meta['etag'], 'checksum' => $meta['checksum'] ?? null];
    });
    $new['lm'] = $lm;
    return obj_update_meta($b, $key, $new);
}

function obj_delete(string $b, string $key): bool
{
    $f = obj_path($b, $key);
    if (!is_file($f)) return false;
    if (!@unlink($f)) throw s3err('InternalError', ['Message' => 'Cannot delete object']);
    obj_prune_dirs($b, $f);
    return true;
}

/** Streams $length bytes of the object starting at $offset to the client. */
function obj_output(array $meta, int $offset, int $length): void
{
    $fp = fopen($meta['_file'], 'rb');
    if (!$fp) return;
    fseek($fp, $meta['_off'] + $offset);
    $left = $length;
    while ($left > 0 && !feof($fp)) {
        $chunk = fread($fp, min(1048576, $left));
        if ($chunk === false || $chunk === '') break;
        echo $chunk;
        $left -= strlen($chunk);
        @flush();
        if (connection_aborted()) break;
    }
    fclose($fp);
}

/** Opens the object data stream positioned at $offset. */
function obj_open(array $meta, int $offset = 0)
{
    $fp = fopen($meta['_file'], 'rb');
    if ($fp) fseek($fp, $meta['_off'] + $offset);
    return $fp;
}

/* ---------------------------------------------------------------- buckets */

function bucket_exists(string $b): bool
{
    return valid_bucket_name($b) && is_file(bucket_dir($b) . '/bucket.json');
}

function bucket_meta(string $b): array
{
    return json_read(bucket_dir($b) . '/bucket.json', []);
}

function bucket_save_meta(string $b, array $m): void
{
    json_write(bucket_dir($b) . '/bucket.json', $m);
}

function bucket_require(string $b): array
{
    if (!bucket_exists($b)) throw s3err('NoSuchBucket', ['BucketName' => $b]);
    return bucket_meta($b);
}

/** @return array<int, array{name:string, created:float}> */
function bucket_list(): array
{
    $out = [];
    $dir = data_dir('buckets');
    foreach (@scandir($dir) ?: [] as $e) {
        if ($e[0] === '.') continue;
        if (!is_file("$dir/$e/bucket.json")) continue;
        $m = json_read("$dir/$e/bucket.json", []);
        $out[] = ['name' => $e, 'created' => $m['created'] ?? filemtime("$dir/$e/bucket.json")];
    }
    usort($out, fn($a, $b) => strcmp($a['name'], $b['name']));
    return $out;
}

function bucket_create(string $b, array $meta = []): void
{
    if (!valid_bucket_name($b)) throw s3err('InvalidBucketName', ['BucketName' => $b]);
    with_lock('buckets', function () use ($b, $meta) {
        if (bucket_exists($b)) throw s3err('BucketAlreadyOwnedByYou', ['BucketName' => $b]);
        $max = (int)cfg('max_buckets', 1000);
        if (count(bucket_list()) >= $max) throw s3err('TooManyBuckets');
        @mkdir(obj_root($b), 0755, true);
        $meta['created'] = microtime(true);
        bucket_save_meta($b, $meta);
    });
}

function dir_is_empty(string $dir): bool
{
    $h = @opendir($dir);
    if (!$h) return true;
    while (($e = readdir($h)) !== false) {
        if ($e !== '.' && $e !== '..') {
            closedir($h);
            return false;
        }
    }
    closedir($h);
    return true;
}

function bucket_is_empty(string $b): bool
{
    return dir_is_empty(obj_root($b));
}

function bucket_delete(string $b, bool $force = false): void
{
    with_lock('buckets', function () use ($b, $force) {
        if (!bucket_exists($b)) throw s3err('NoSuchBucket', ['BucketName' => $b]);
        if (!$force && !bucket_is_empty($b)) throw s3err('BucketNotEmpty', ['BucketName' => $b]);
        // Move aside first so the delete looks atomic, then remove.
        $trash = data_dir('tmp/trash-' . $b . '-' . random_hex(4));
        @mkdir(data_dir('tmp'), 0755, true);
        if (!@rename(bucket_dir($b), $trash)) throw s3err('InternalError', ['Message' => 'Cannot delete bucket']);
        rrmdir($trash);
        foreach (mp_list_ids() as $id) {
            $info = mp_info($id);
            if ($info && $info['bucket'] === $b) rrmdir(mp_dir($id));
        }
    });
}

/* ---------------------------------------------------------------- listing */

/**
 * Walks the key tree in S3 (UTF-8 byte) order.
 * Yields ['k' => key, 't' => 'o' (object, with 'f' file) | 'p' (common prefix)].
 *
 * $collapse: emit sub-directories as common prefixes (delimiter "/") instead of descending.
 */
function tree_walk(string $dir, string $keyPrefix, string $segFilter, ?string $startAfter, bool $collapse): Generator
{
    $names = @scandir($dir, SCANDIR_SORT_NONE);
    if (!$names) return;
    $entries = [];
    foreach ($names as $n) {
        if ($n === '.' || $n === '..') continue;
        $full = $dir . '/' . $n;
        if (str_ends_with($n, OBJ_SUFFIX)) {
            $enc = substr($n, 0, -strlen(OBJ_SUFFIX));
            if (str_starts_with($enc, '~h')) {
                $m = obj_read_meta($full);
                if (!$m) continue;
                $seg = substr($m['key'], strlen($keyPrefix));
            } else {
                $seg = seg_decode($enc, $dir);
            }
            if ($seg === null) continue;
            if ($segFilter !== '' && !str_starts_with($seg, $segFilter)) continue;
            $entries[] = [$seg, 'o', $full];
        } elseif (str_ends_with($n, LONGNAME_SUFFIX) || $n[0] === '.') {
            continue;
        } elseif (is_dir($full)) {
            $seg = seg_decode($n, $dir);
            if ($seg === null) continue;
            if ($segFilter !== '' && !str_starts_with($seg, $segFilter)) continue;
            $entries[] = [$seg . '/', 'd', $full];
        }
    }
    usort($entries, fn($a, $b) => strcmp($a[0], $b[0]));
    foreach ($entries as [$sortKey, $type, $full]) {
        if ($type === 'o') {
            $key = $keyPrefix . $sortKey;
            if ($startAfter !== null && strcmp($key, $startAfter) <= 0) continue;
            yield ['k' => $key, 't' => 'o', 'f' => $full];
        } else {
            $dp = $keyPrefix . $sortKey;
            if ($collapse) {
                if ($startAfter !== null && strcmp($dp, $startAfter) <= 0) continue;
                if (dir_is_empty($full)) continue;
                yield ['k' => $dp, 't' => 'p'];
            } else {
                if ($startAfter !== null && strcmp($dp, $startAfter) < 0 && !str_starts_with($startAfter, $dp)) continue;
                yield from tree_walk($full, $dp, '', $startAfter, false);
            }
        }
    }
}

/**
 * Lists a bucket like S3 does.
 * Returns ['objects' => [meta...], 'prefixes' => [string...], 'truncated' => bool, 'next' => last item].
 */
function list_objects(string $b, string $prefix, string $delimiter, ?string $startAfter, int $maxKeys): array
{
    $res = ['objects' => [], 'prefixes' => [], 'truncated' => false, 'next' => null];
    if ($maxKeys <= 0) return $res;
    // Navigate to the deepest directory fully covered by the prefix.
    $slash = strrpos($prefix, '/');
    $dirPart = $slash === false ? '' : substr($prefix, 0, $slash + 1);
    $rest = $slash === false ? $prefix : substr($prefix, $slash + 1);
    $dir = obj_root($b);
    if ($dirPart !== '') {
        foreach (explode('/', substr($dirPart, 0, -1)) as $seg) {
            $dir .= '/' . seg_encode($seg);
            if (!is_dir($dir)) return $res;
        }
    }
    if (!is_dir($dir)) return $res;

    $collapse = $delimiter === '/';
    $lastPrefix = null;
    // A continuation that points at a common prefix skips everything under it.
    if ($delimiter !== '' && $startAfter !== null && str_ends_with($startAfter, $delimiter)
        && str_starts_with($startAfter, $prefix)) {
        $lastPrefix = $startAfter;
    }
    $count = 0;
    foreach (tree_walk($dir, $dirPart, $rest, $startAfter, $collapse) as $item) {
        $k = $item['k'];
        if ($item['t'] === 'p') {
            $entry = ['p', $k];
        } elseif ($delimiter !== '' && !$collapse && ($pos = strpos($k, $delimiter, strlen($prefix))) !== false) {
            $cp = substr($k, 0, $pos + strlen($delimiter));
            if ($cp === $lastPrefix) continue;
            $lastPrefix = $cp;
            $entry = ['p', $cp];
        } else {
            $entry = ['o', $item];
        }
        if ($count >= $maxKeys) {
            $res['truncated'] = true;
            break;
        }
        $count++;
        if ($entry[0] === 'p') {
            $res['prefixes'][] = $entry[1];
            $res['next'] = $entry[1];
        } else {
            $meta = obj_read_meta($entry[1]['f']);
            if (!$meta) {
                $count--;
                continue;
            }
            $res['objects'][] = $meta;
            $res['next'] = $entry[1]['k'];
        }
    }
    return $res;
}

/* ---------------------------------------------------------------- multipart */

function mp_dir(string $id): string
{
    return data_dir('multipart/' . $id);
}

function mp_valid_id(string $id): bool
{
    return (bool)preg_match('/^[a-f0-9]{32}$/', $id);
}

function mp_info(string $id): ?array
{
    if (!mp_valid_id($id)) return null;
    return json_read(mp_dir($id) . '/info.json');
}

function mp_require(string $b, string $key, string $id): array
{
    $info = mp_info($id);
    if (!$info || $info['bucket'] !== $b || $info['key'] !== $key) throw s3err('NoSuchUpload', ['UploadId' => $id]);
    return $info;
}

function mp_create(string $b, string $key, array $meta): string
{
    $id = random_hex(16);
    @mkdir(mp_dir($id), 0755, true);
    json_write(mp_dir($id) . '/info.json', ['bucket' => $b, 'key' => $key, 'initiated' => microtime(true), 'meta' => $meta]);
    return $id;
}

function mp_part_file(string $id, int $n): string
{
    return mp_dir($id) . sprintf('/%05d.part', $n);
}

/** @return array<int, array{etag:string,size:int,lm:float,checksum?:array}> keyed by part number */
function mp_parts(string $id): array
{
    $parts = [];
    foreach (@scandir(mp_dir($id)) ?: [] as $e) {
        if (preg_match('/^(\d{5})\.json$/', $e, $m)) {
            $p = json_read(mp_dir($id) . '/' . $e);
            if ($p && is_file(mp_part_file($id, (int)$m[1]))) $parts[(int)$m[1]] = $p;
        }
    }
    ksort($parts);
    return $parts;
}

/** Stores a part. $fill(resource $fp) returns ['size','etag','checksum']. */
function mp_store_part(string $id, int $n, callable $fill): array
{
    $tmp = data_dir('tmp/part-' . random_hex(8));
    @mkdir(data_dir('tmp'), 0755, true);
    $fp = fopen($tmp, 'w+b');
    if (!$fp) throw s3err('InternalError', ['Message' => 'Cannot create temporary file']);
    try {
        $info = $fill($fp);
        fclose($fp);
        $fp = null;
        if (!is_dir(mp_dir($id))) throw s3err('NoSuchUpload', ['UploadId' => $id]);
        if (!@rename($tmp, mp_part_file($id, $n))) throw s3err('InternalError', ['Message' => 'Cannot store part']);
        $p = ['etag' => $info['etag'], 'size' => $info['size'], 'lm' => microtime(true)];
        if (!empty($info['checksum'])) $p['checksum'] = $info['checksum'];
        json_write(mp_dir($id) . sprintf('/%05d.json', $n), $p);
        return $p;
    } catch (Throwable $e) {
        if ($fp) fclose($fp);
        @unlink($tmp);
        throw $e;
    }
}

function mp_list_ids(): array
{
    $out = [];
    foreach (@scandir(data_dir('multipart')) ?: [] as $e) if (mp_valid_id($e)) $out[] = $e;
    return $out;
}

function mp_abort(string $id): void
{
    rrmdir(mp_dir($id));
}
