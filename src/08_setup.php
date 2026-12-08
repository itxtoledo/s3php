<?php
/*
 * First-run wizard. Active only while config.php does not exist next to index.php.
 */

function setup_handle(): void
{
    $path = Req::$path;
    if (str_starts_with($path, '/_setup/probe')) {
        $body = Req::smallBody(1024);
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        $json = json_encode([
            'method' => Req::$method,
            'auth' => Req::header('authorization'),
            'len' => strlen($body),
            'path' => $path,
            'query' => Req::$query,
            'sapi' => PHP_SAPI,
        ]);
        content_length(strlen($json));
        if (Req::$method !== 'HEAD') echo $json;
        return;
    }
    if ($path === '/_setup/install' && Req::$method === 'POST') {
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        try {
            echo json_encode(setup_install(json_decode(Req::smallBody(), true) ?: []), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            http_response_code(400);
            echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        return;
    }
    if (Req::$method !== 'GET' && Req::$method !== 'HEAD') {
        http_response_code(503);
        header('Content-Type: application/xml');
        echo '<?xml version="1.0" encoding="UTF-8"?><Error><Code>ServiceUnavailable</Code><Message>S3PHP is not configured yet. Open this URL in a browser to run the setup.</Message></Error>';
        return;
    }
    setup_page();
}

function setup_checks(): array
{
    $app = app_dir();
    $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    $c = [];
    $c[] = [t('chk.php'), version_compare(PHP_VERSION, '8.1.0', '>='), t('chk.php_cur', ['v' => PHP_VERSION]), true];
    foreach (['hash', 'json', 'simplexml', 'pcre'] as $ext) $c[] = [t('chk.ext', ['ext' => $ext]), extension_loaded($ext), '', true];
    $c[] = [t('chk.ext', ['ext' => 'mbstring']), extension_loaded('mbstring'), t('chk.optional'), false];
    $c[] = [t('chk.gd'), extension_loaded('gd'), t('chk.gd_note'), false];
    $c[] = [t('chk.writable'), is_writable($app), $app, false];
    $c[] = [t('chk.time_limit'), !in_array('set_time_limit', $disabled, true), t('chk.time_limit_note', ['s' => ini_get('max_execution_time')]), false];
    $c[] = ['memory_limit', true, t('chk.memory_note', ['v' => (string)ini_get('memory_limit')]), false];
    $free = @disk_free_space($app);
    $c[] = [t('chk.disk'), $free === false || $free > 100 * 1048576, $free === false ? t('setup.unknown') : human_bytes($free), false];
    return $c;
}

function setup_default_data_dir(): string
{
    $app = app_dir();
    $parent = dirname($app);
    $docroot = rtrim(str_replace('\\', '/', (string)($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
    // Prefer a folder outside the web root.
    if ($docroot !== '' && is_writable($parent) && !str_starts_with($parent . '/', $docroot . '/')) return $parent . '/s3php-data';
    if ($docroot !== '' && is_writable(dirname($docroot)) && str_starts_with($app . '/', $docroot . '/')) return dirname($docroot) . '/s3php-data';
    return $app . '/data-' . random_alnum(10, 'abcdefghijklmnopqrstuvwxyz0123456789');
}

function setup_install(array $in): array
{
    $cfgFile = app_dir() . '/config.php';
    if (is_file($cfgFile)) throw new RuntimeException(t('err.installed'));
    foreach (setup_checks() as [$name, $ok, , $required]) if ($required && !$ok) throw new RuntimeException(t('err.requirement', ['name' => $name]));

    $dataDir = rtrim(trim((string)($in['data_dir'] ?? '')), '/');
    $user = trim((string)($in['user'] ?? ''));
    $pass = (string)($in['pass'] ?? '');
    $region = trim((string)($in['region'] ?? 'us-east-1')) ?: 'us-east-1';
    if ($dataDir === '') throw new RuntimeException(t('err.data_dir_empty'));
    if ($dataDir[0] !== '/' && !preg_match('#^[A-Za-z]:[\\\\/]#', $dataDir)) $dataDir = app_dir() . '/' . $dataDir;
    if ($user === '' || !preg_match('/^[A-Za-z0-9_.@-]{3,64}$/', $user)) throw new RuntimeException(t('err.bad_user'));
    if (strlen($pass) < 8) throw new RuntimeException(t('err.pass_min'));
    if (!preg_match('/^[a-z0-9-]{2,32}$/', $region)) throw new RuntimeException(t('err.bad_region'));

    if (!is_dir($dataDir) && !@mkdir($dataDir, 0755, true)) throw new RuntimeException(t('err.mkdir', ['dir' => $dataDir]));
    if (!is_writable($dataDir)) throw new RuntimeException(t('err.not_writable', ['dir' => $dataDir]));
    $dataDir = realpath($dataDir) ?: $dataDir;
    if (!dir_is_empty($dataDir) && !is_file($dataDir . '/keys.json') && !is_dir($dataDir . '/buckets')) {
        throw new RuntimeException(t('err.not_empty', ['dir' => $dataDir]));
    }
    foreach (['buckets', 'multipart', 'tmp', 'locks', 'thumbs'] as $d) @mkdir("$dataDir/$d", 0755, true);
    // Block direct web access to the data folder (Apache/LiteSpeed and IIS).
    @file_put_contents("$dataDir/.htaccess", "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\nOptions -Indexes\n");
    @file_put_contents("$dataDir/web.config", '<?xml version="1.0"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>');
    @file_put_contents("$dataDir/index.html", '');

    global $S3PHP_CONFIG;
    $S3PHP_CONFIG = [
        'data_dir' => $dataDir,
        'region' => $region,
        'app_secret' => random_hex(32),
        'public_url' => '',
        'vhost_domain' => '',
        'max_buckets' => 1000,
        'max_object_size' => 0,
        'min_part_size' => 0,
        'admin_chunk_size' => 8 * 1048576,
        'multipart_expire_days' => 7,
        'gc_probability' => 0.01,
        'debug' => false,
    ];
    $reuse = is_file("$dataDir/keys.json") && keys_all();
    json_write("$dataDir/admin.json", ['user' => $user, 'hash' => password_hash($pass, PASSWORD_DEFAULT)]);
    @chmod("$dataDir/admin.json", 0600);
    $key = $reuse ? null : key_generate('principal');

    $php = "<?php\n// S3PHP configuration, generated by the setup on " . gmdate('Y-m-d H:i:s') . " UTC.\n"
        . "// Delete this file to run the setup again (data and API keys are kept in data_dir).\n"
        . 'return ' . var_export($S3PHP_CONFIG, true) . ";\n";
    $written = @file_put_contents(app_dir() . '/config.php.tmp', $php) !== false && @rename(app_dir() . '/config.php.tmp', app_dir() . '/config.php');
    if ($written) @chmod(app_dir() . '/config.php', 0640);
    return [
        'ok' => true,
        'written' => $written,
        'config' => $written ? null : $php,
        'key' => $key,
        'reused' => $reuse,
        'data_dir' => $dataDir,
        'endpoint' => Req::baseUrl(),
        'admin' => Req::$base . '/_admin',
        'region' => $region,
    ];
}

function setup_page(): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    $checks = setup_checks();
    $rows = '';
    $blocked = false;
    foreach ($checks as [$name, $ok, $note, $required]) {
        if ($required && !$ok) $blocked = true;
        $icon = $ok ? '<span class="text-green-600">✔</span>' : ($required ? '<span class="text-red-600">✖</span>' : '<span class="text-amber-500">!</span>');
        $rows .= '<tr class="border-t"><td class="py-1.5 pr-2 w-6">' . $icon . '</td><td class="py-1.5">' . h($name) . '</td><td class="py-1.5 text-slate-500 text-xs">' . h($note) . '</td></tr>';
    }
    $vars = json_encode([
        'base' => Req::$base,
        'viaIndex' => Req::$viaIndex,
        'script' => $_SERVER['SCRIPT_NAME'] ?? '/index.php',
        'blocked' => $blocked,
        'T' => i18n_strings(),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
    $dataDir = h(setup_default_data_dir());
    $server = h($_SERVER['SERVER_SOFTWARE'] ?? t('setup.unknown'));
    $htmlLang = S3PHP_LOCALES[ui_lang()];
    $langSelect = i18n_select('text-sm text-slate-500 bg-white border rounded px-2 py-1');
    $version = S3PHP_VERSION;
    $html = <<<HTML
<!DOCTYPE html>
<html lang="$htmlLang"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>S3PHP · {{setup.title}}</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="bg-slate-100 text-slate-800">
<div class="max-w-2xl mx-auto py-10 px-4 space-y-6">
  <div class="flex items-start gap-4"><div class="flex-1"><div class="text-3xl font-bold">S3<span class="text-indigo-600">PHP</span> <span class="text-sm text-slate-400 font-normal">v$version</span></div>
  <p class="text-slate-500">{{setup.intro}}</p></div>$langSelect</div>

  <div class="bg-white rounded-xl shadow-sm p-5">
    <div class="font-semibold mb-2">{{setup.step1}} <span class="text-xs text-slate-400 font-normal">($server)</span></div>
    <table class="w-full text-sm">$rows
      <tbody id="probes"></tbody>
    </table>
    <p id="probeHelp" class="hidden mt-3 text-sm bg-amber-50 border border-amber-200 rounded p-3"></p>
  </div>

  <form id="f" class="bg-white rounded-xl shadow-sm p-5 space-y-4">
    <div class="font-semibold">{{setup.step2}}</div>
    <label class="block text-sm"><span class="font-medium">{{sys.data_dir}}</span>
      <input name="data_dir" value="$dataDir" class="mt-1 w-full border rounded-lg px-3 py-2 font-mono text-sm" required>
      <span class="text-xs text-slate-500">{{setup.data_dir_help_html}}</span></label>
    <div class="grid sm:grid-cols-2 gap-4">
      <label class="block text-sm"><span class="font-medium">{{setup.user}}</span><input name="user" value="admin" class="mt-1 w-full border rounded-lg px-3 py-2" required></label>
      <label class="block text-sm"><span class="font-medium">{{setup.pass}}</span><input name="pass" type="password" minlength="8" class="mt-1 w-full border rounded-lg px-3 py-2" required placeholder="{{setup.pass_ph}}"></label>
    </div>
    <label class="block text-sm"><span class="font-medium block">{{home.region}}</span><input name="region" value="us-east-1" class="mt-1 w-40 border rounded-lg px-3 py-2">
      <span class="text-xs text-slate-500 block">{{setup.region_help}}</span></label>
    <p id="err" class="hidden text-sm text-red-600"></p>
    <button id="go" class="bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg px-5 py-2 font-medium disabled:opacity-50">{{setup.install}}</button>
  </form>

  <div id="done" class="hidden bg-white rounded-xl shadow-sm p-5 space-y-3 text-sm"></div>
</div>
<script>
const V = $vars;
function tr(k, p) { let s = V.T[k] ?? k; if (p) for (const n in p) s = s.split('{' + n + '}').join(p[n]); return s; }
const root = V.viaIndex ? V.base.replace(/\/index\.php$/, '') : V.base;
const probesEl = document.getElementById('probes');
function row(ok, name, note) {
  const icon = ok === true ? '<span class="text-green-600">✔</span>' : ok === false ? '<span class="text-red-600">✖</span>' : '<span class="text-amber-500">!</span>';
  probesEl.insertAdjacentHTML('beforeend', '<tr class="border-t"><td class="py-1.5 pr-2 w-6">' + icon + '</td><td class="py-1.5">' + name + '</td><td class="py-1.5 text-slate-500 text-xs">' + (note || '') + '</td></tr>');
}
async function probe(base, method) {
  try {
    const r = await fetch(base + '/_setup/probe/teste%20x?a=1', {method, headers: {'Authorization': 'AWS4-HMAC-SHA256 Credential=probe'}, body: method === 'PUT' ? 'hello' : undefined});
    if (!r.ok) return {status: r.status};
    return Object.assign({status: r.status}, await r.json());
  } catch (e) { return {status: 0}; }
}
let endpointBase = root;
(async () => {
  const help = [];
  let r = await probe(root, 'PUT');
  let rewrite = r.status === 200;
  row(rewrite, tr('probe.rewrite'), rewrite ? tr('probe.ok') : tr('probe.rewrite_fail'));
  if (!rewrite) {
    endpointBase = root + '/index.php';
    r = await probe(endpointBase, 'PUT');
    help.push(tr('probe.rewrite_help_html', {ep: esc(location.origin + endpointBase)}));
  }
  row(r.status === 200 && r.method === 'PUT' && r.len === 5, tr('probe.put'), r.status === 200 ? tr('probe.ok') : tr('probe.blocked', {s: r.status}));
  if (r.status !== 200) help.push(esc(tr('probe.put_help')));
  const authOk = r.status === 200 && (r.auth || '').includes('probe');
  row(authOk, tr('probe.auth'), authOk ? tr('probe.ok') : tr('probe.stripped'));
  if (r.status === 200 && !authOk) help.push(tr('probe.auth_help_html'));
  if (r.sapi === 'fpm-fcgi' || r.sapi === 'cgi-fcgi') {
    row(null, tr('probe.fcgi', {sapi: esc(r.sapi)}), tr('probe.fcgi_note'));
    help.push(tr('probe.fcgi_help_html'));
  }
  try {
    const hd = await fetch(endpointBase + '/_setup/probe', {method: 'HEAD'});
    const cl = hd.headers.get('content-length');
    row(!!cl && cl !== '0', tr('probe.head'), cl && cl !== '0' ? tr('probe.ok') : tr('probe.stripped'));
    if (!cl || cl === '0') help.push(tr('probe.head_help_html'));
  } catch (e) {}
  const d = await probe(endpointBase, 'DELETE');
  row(d.status === 200 && d.method === 'DELETE', tr('probe.delete'), d.status === 200 ? tr('probe.ok') : tr('probe.blocked', {s: d.status}));
  const clock = Math.abs(Date.now() - Date.parse((await fetch(location.href, {method: 'HEAD'})).headers.get('date') || new Date().toUTCString()));
  row(clock < 600000, tr('probe.clock'), clock < 600000 ? tr('probe.ok') : tr('probe.clock_off', {m: Math.round(clock / 60000)}));
  if (help.length) { const el = document.getElementById('probeHelp'); el.innerHTML = help.join('<br><br>'); el.classList.remove('hidden'); }
  if (V.blocked) { document.getElementById('go').disabled = true; }
})();

document.getElementById('f').addEventListener('submit', async (e) => {
  e.preventDefault();
  const err = document.getElementById('err'); err.classList.add('hidden');
  const btn = document.getElementById('go'); btn.disabled = true; btn.textContent = tr('setup.installing');
  const body = Object.fromEntries(new FormData(e.target));
  try {
    const r = await fetch(V.base + '/_setup/install', {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(body)});
    const j = await r.json();
    if (!r.ok) throw new Error(j.error || tr('err.generic'));
    showDone(j);
  } catch (ex) { err.textContent = ex.message; err.classList.remove('hidden'); btn.disabled = false; btn.textContent = tr('setup.install'); }
});
function esc(s) { return String(s).replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'})[c]); }
function showDone(j) {
  document.getElementById('f').classList.add('hidden');
  const ep = location.origin + endpointBase;
  let h = '<div class="text-lg font-semibold">' + esc(tr('done.title')) + '</div>';
  if (!j.written) h += '<div class="bg-amber-50 border border-amber-200 rounded p-3">' + tr('done.no_config_html') + '<textarea readonly class="w-full h-48 font-mono text-xs border rounded mt-2 p-2">' + esc(j.config) + '</textarea></div>';
  if (j.key) h += '<p>' + esc(tr('done.keep')) + '</p>'
    + '<div class="font-mono bg-slate-100 rounded p-3 space-y-1"><div>Endpoint: ' + esc(ep) + '</div><div>' + esc(tr('home.region')) + ': ' + esc(j.region) + '</div><div>Access Key: ' + esc(j.key.ak) + '</div><div>Secret Key: ' + esc(j.key.sk) + '</div></div>'
    + '<pre class="bg-slate-900 text-slate-100 text-xs rounded p-3 overflow-x-auto">aws configure set aws_access_key_id ' + esc(j.key.ak) + ' --profile s3php\\naws configure set aws_secret_access_key ' + esc(j.key.sk) + ' --profile s3php\\naws configure set region ' + esc(j.region) + ' --profile s3php\\naws --profile s3php --endpoint-url ' + esc(ep) + ' s3 mb s3://test</pre>';
  else if (j.reused) h += '<p>' + esc(tr('done.reused')) + '</p>';
  h += '<a href="' + esc(root + (endpointBase !== root ? '/index.php' : '') + '/_admin') + '" class="inline-block bg-indigo-600 text-white rounded-lg px-5 py-2">' + esc(tr('done.open')) + '</a>';
  const el = document.getElementById('done'); el.innerHTML = h; el.classList.remove('hidden');
  document.getElementById('probes').closest('.bg-white').classList.add('hidden');
  el.scrollIntoView({behavior: 'smooth'});
}
</script>
</body></html>
HTML;
    echo i18n_html($html);
}
