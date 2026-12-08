<?php
/*
 * "Poor man's cron": housekeeping that runs after a response, on a small
 * fraction of requests and at most once per hour. Can also be started from the admin panel.
 */

function gc_maybe(): void
{
    $p = (float)cfg('gc_probability', 0.01);
    if ($p <= 0 || mt_rand() / mt_getrandmax() > $p) return;
    $marker = data_dir('tmp/.gc-last');
    if (is_file($marker) && time() - filemtime($marker) < 3600) return;
    @touch($marker);
    if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
    elseif (function_exists('litespeed_finish_request')) @litespeed_finish_request();
    ignore_user_abort(true);
    @set_time_limit(120);
    try {
        gc_run(60);
    } catch (Throwable $e) {
        log_error($e);
    }
}

/** Returns statistics about what was cleaned. */
function gc_run(float $budget = 60): array
{
    $deadline = microtime(true) + $budget;
    $stats = ['tmp' => 0, 'multipart' => 0, 'expired' => 0, 'thumbs' => 0, 'complete' => true];
    $lock = fopen(data_dir('tmp/.gc-lock'), 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) return $stats + ['busy' => true];
    try {
        // Temporary files and abandoned bucket trash.
        foreach (@scandir(data_dir('tmp')) ?: [] as $e) {
            if ($e === '.' || $e === '..' || $e[0] === '.') continue;
            $f = data_dir('tmp/' . $e);
            $age = time() - @filemtime($f);
            if ((str_starts_with($e, 'fail-') && $age > 3600) || $age > 86400) {
                rrmdir($f);
                $stats['tmp']++;
            }
        }
        // Incomplete multipart uploads.
        $buckets = [];
        foreach (bucket_list() as $b) $buckets[$b['name']] = bucket_meta($b['name']);
        $defaultDays = (float)cfg('multipart_expire_days', 7);
        foreach (mp_list_ids() as $id) {
            $info = mp_info($id);
            if (!$info) {
                if (time() - @filemtime(mp_dir($id)) > 86400) rrmdir(mp_dir($id));
                continue;
            }
            $days = $defaultDays;
            foreach ($buckets[$info['bucket']]['lifecycle'] ?? [] as $r) {
                if (!empty($r['enabled']) && isset($r['abort_days']) && str_starts_with($info['key'], $r['prefix'] ?? '')) $days = min($days, (float)$r['abort_days']);
            }
            if (!isset($buckets[$info['bucket']]) || (time() - $info['initiated']) > $days * 86400) {
                mp_abort($id);
                $stats['multipart']++;
            }
        }
        // Thumbnails cache.
        foreach (@scandir(data_dir('thumbs')) ?: [] as $e) {
            $f = data_dir('thumbs/' . $e);
            if (is_file($f) && time() - filemtime($f) > 30 * 86400) {
                @unlink($f);
                $stats['thumbs']++;
            }
        }
        // Lifecycle expiration.
        foreach ($buckets as $name => $bm) {
            foreach ($bm['lifecycle'] ?? [] as $r) {
                if (empty($r['enabled']) || (!isset($r['days']) && !isset($r['date']))) continue;
                $cut = isset($r['days']) ? time() - $r['days'] * 86400 : null;
                if (isset($r['date']) && $r['date'] > time()) continue;
                $prefix = $r['prefix'] ?? '';
                $slash = strrpos($prefix, '/');
                $dirPart = $slash === false ? '' : substr($prefix, 0, $slash + 1);
                $dir = obj_root($name);
                if ($dirPart !== '') foreach (explode('/', substr($dirPart, 0, -1)) as $s) $dir .= '/' . seg_encode($s);
                if (!is_dir($dir)) continue;
                $rest = $slash === false ? $prefix : substr($prefix, $slash + 1);
                $doomed = [];
                foreach (tree_walk($dir, $dirPart, $rest, null, false) as $item) {
                    if (microtime(true) > $deadline) {
                        $stats['complete'] = false;
                        break;
                    }
                    $m = obj_read_meta($item['f']);
                    if ($m && ($cut === null || $m['lm'] < $cut)) $doomed[] = $item['k'];
                }
                foreach ($doomed as $k) {
                    obj_delete($name, $k);
                    $stats['expired']++;
                }
            }
        }
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    return $stats;
}

function log_error(Throwable $e): void
{
    if (!cfg('data_dir')) return;
    $f = data_dir('tmp/.error.log');
    if (is_file($f) && filesize($f) > 1048576) @rename($f, $f . '.1');
    @file_put_contents($f, gmdate('c') . ' ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . "\n", FILE_APPEND);
}
