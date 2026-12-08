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
    $c[] = ['PHP 8.1 ou mais novo', version_compare(PHP_VERSION, '8.1.0', '>='), 'Versão atual: ' . PHP_VERSION, true];
    foreach (['hash', 'json', 'simplexml', 'pcre'] as $ext) $c[] = ["Extensão $ext", extension_loaded($ext), '', true];
    $c[] = ['Extensão mbstring', extension_loaded('mbstring'), 'Opcional', false];
    $c[] = ['Extensão GD (miniaturas no painel)', extension_loaded('gd'), 'Opcional: sem ela o painel mostra ícones no lugar das miniaturas', false];
    $c[] = ['Pasta do script gravável (para criar config.php)', is_writable($app), $app, false];
    $c[] = ['set_time_limit liberado', !in_array('set_time_limit', $disabled, true), 'Uploads e downloads grandes podem ser interrompidos em ' . ini_get('max_execution_time') . 's', false];
    $c[] = ['memory_limit', true, (string)ini_get('memory_limit') . ' (o servidor usa memória constante; 64M bastam)', false];
    $free = @disk_free_space($app);
    $c[] = ['Espaço livre em disco', $free === false || $free > 100 * 1048576, $free === false ? 'desconhecido' : human_bytes($free), false];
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
    if (is_file($cfgFile)) throw new RuntimeException('Já instalado.');
    foreach (setup_checks() as [$name, $ok, , $required]) if ($required && !$ok) throw new RuntimeException("Requisito não atendido: $name");

    $dataDir = rtrim(trim((string)($in['data_dir'] ?? '')), '/');
    $user = trim((string)($in['user'] ?? ''));
    $pass = (string)($in['pass'] ?? '');
    $region = trim((string)($in['region'] ?? 'us-east-1')) ?: 'us-east-1';
    if ($dataDir === '') throw new RuntimeException('Informe a pasta de dados.');
    if ($dataDir[0] !== '/' && !preg_match('#^[A-Za-z]:[\\\\/]#', $dataDir)) $dataDir = app_dir() . '/' . $dataDir;
    if ($user === '' || !preg_match('/^[A-Za-z0-9_.@-]{3,64}$/', $user)) throw new RuntimeException('Usuário inválido (3 a 64 caracteres: letras, números, _ . @ -).');
    if (strlen($pass) < 8) throw new RuntimeException('A senha precisa ter pelo menos 8 caracteres.');
    if (!preg_match('/^[a-z0-9-]{2,32}$/', $region)) throw new RuntimeException('Região inválida (ex.: us-east-1).');

    if (!is_dir($dataDir) && !@mkdir($dataDir, 0755, true)) throw new RuntimeException("Não foi possível criar a pasta $dataDir. Crie-a pelo gerenciador de arquivos e dê permissão de escrita.");
    if (!is_writable($dataDir)) throw new RuntimeException("A pasta $dataDir não tem permissão de escrita.");
    $dataDir = realpath($dataDir) ?: $dataDir;
    if (!dir_is_empty($dataDir) && !is_file($dataDir . '/keys.json') && !is_dir($dataDir . '/buckets')) {
        throw new RuntimeException("A pasta $dataDir já tem arquivos. Use uma pasta vazia (ou a pasta de dados de uma instalação anterior).");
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
    ], JSON_UNESCAPED_SLASHES);
    $dataDir = h(setup_default_data_dir());
    $server = h($_SERVER['SERVER_SOFTWARE'] ?? 'desconhecido');
    $version = S3PHP_VERSION;
    echo <<<HTML
<!DOCTYPE html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>S3PHP · Instalação</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="bg-slate-100 text-slate-800">
<div class="max-w-2xl mx-auto py-10 px-4 space-y-6">
  <div><div class="text-3xl font-bold">S3<span class="text-indigo-600">PHP</span> <span class="text-sm text-slate-400 font-normal">v$version</span></div>
  <p class="text-slate-500">Transforme esta hospedagem numa API compatível com S3. Este assistente aparece só uma vez.</p></div>

  <div class="bg-white rounded-xl shadow-sm p-5">
    <div class="font-semibold mb-2">1. Verificação do servidor <span class="text-xs text-slate-400 font-normal">($server)</span></div>
    <table class="w-full text-sm">$rows
      <tbody id="probes"></tbody>
    </table>
    <p id="probeHelp" class="hidden mt-3 text-sm bg-amber-50 border border-amber-200 rounded p-3"></p>
  </div>

  <form id="f" class="bg-white rounded-xl shadow-sm p-5 space-y-4">
    <div class="font-semibold">2. Configuração</div>
    <label class="block text-sm"><span class="font-medium">Pasta de dados</span>
      <input name="data_dir" value="$dataDir" class="mt-1 w-full border rounded-lg px-3 py-2 font-mono text-sm" required>
      <span class="text-xs text-slate-500">Onde os arquivos ficam. De preferência <b>fora</b> da pasta pública (public_html). Se ficar dentro, ela é protegida por .htaccess.</span></label>
    <div class="grid sm:grid-cols-2 gap-4">
      <label class="block text-sm"><span class="font-medium">Usuário do painel</span><input name="user" value="admin" class="mt-1 w-full border rounded-lg px-3 py-2" required></label>
      <label class="block text-sm"><span class="font-medium">Senha do painel</span><input name="pass" type="password" minlength="8" class="mt-1 w-full border rounded-lg px-3 py-2" required placeholder="mínimo 8 caracteres"></label>
    </div>
    <label class="block text-sm"><span class="font-medium">Região</span><input name="region" value="us-east-1" class="mt-1 w-40 border rounded-lg px-3 py-2">
      <span class="text-xs text-slate-500 block">Só um rótulo: os clientes precisam usar a mesma. "us-east-1" é o padrão de quase todos.</span></label>
    <p id="err" class="hidden text-sm text-red-600"></p>
    <button id="go" class="bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg px-5 py-2 font-medium disabled:opacity-50">Instalar</button>
  </form>

  <div id="done" class="hidden bg-white rounded-xl shadow-sm p-5 space-y-3 text-sm"></div>
</div>
<script>
const V = $vars;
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
  row(rewrite, 'URLs amigáveis (mod_rewrite / .htaccess)', rewrite ? 'ok' : 'não funcionou: o endpoint vai usar /index.php no caminho');
  if (!rewrite) {
    endpointBase = root + '/index.php';
    r = await probe(endpointBase, 'PUT');
    help.push('Sem rewrite, use o endpoint <code>' + location.origin + endpointBase + '</code>. Alguns clientes não aceitam caminho no endpoint; ative o mod_rewrite (o .htaccess já vem pronto) ou configure o nginx conforme o README.');
  }
  row(r.status === 200 && r.method === 'PUT' && r.len === 5, 'Método PUT com corpo', r.status === 200 ? 'ok' : 'bloqueado (HTTP ' + r.status + ')');
  if (r.status !== 200) help.push('O servidor bloqueia PUT. Peça ao suporte da hospedagem para liberar os métodos PUT e DELETE (costuma ser regra do mod_security).');
  const authOk = r.status === 200 && (r.auth || '').includes('probe');
  row(authOk, 'Cabeçalho Authorization chega ao PHP', authOk ? 'ok' : 'removido pelo servidor');
  if (r.status === 200 && !authOk) help.push('O cabeçalho Authorization não chega ao PHP. O .htaccess incluído já tenta resolver isso; se continuar, peça ao suporte para habilitar <code>CGIPassAuth On</code>.');
  if (r.sapi === 'fpm-fcgi' || r.sapi === 'cgi-fcgi') {
    row(null, 'PHP via FastCGI (' + r.sapi + ')', 'uploads precisam de Content-Length');
    help.push('O PHP roda via FastCGI, que não recebe corpos com "Transfer-Encoding: chunked". AWS CLI, boto3 e rclone funcionam normalmente. No AWS SDK para JavaScript, use <code>requestChecksumCalculation: "WHEN_REQUIRED"</code> (o exemplo do painel já traz isso).');
  }
  try {
    const hd = await fetch(endpointBase + '/_setup/probe', {method: 'HEAD'});
    const cl = hd.headers.get('content-length');
    row(!!cl && cl !== '0', 'Content-Length nas respostas HEAD', cl && cl !== '0' ? 'ok' : 'removido pelo servidor');
    if (!cl || cl === '0') help.push('O servidor remove o Content-Length das respostas (comum em Apache + PHP-FPM sem mod_headers). Clientes S3 não vão saber o tamanho dos arquivos em HEAD. Peça ao suporte para ativar o <b>mod_headers</b> (o .htaccess incluído corrige o resto).');
  } catch (e) {}
  const d = await probe(endpointBase, 'DELETE');
  row(d.status === 200 && d.method === 'DELETE', 'Método DELETE', d.status === 200 ? 'ok' : 'bloqueado (HTTP ' + d.status + ')');
  const clock = Math.abs(Date.now() - Date.parse((await fetch(location.href, {method: 'HEAD'})).headers.get('date') || new Date().toUTCString()));
  row(clock < 600000 ? true : false, 'Relógio do servidor', clock < 600000 ? 'ok' : 'diferença de ' + Math.round(clock / 60000) + ' min: assinaturas S3 exigem menos de 15 min');
  if (help.length) { const el = document.getElementById('probeHelp'); el.innerHTML = help.join('<br><br>'); el.classList.remove('hidden'); }
  if (V.blocked) { document.getElementById('go').disabled = true; }
})();

document.getElementById('f').addEventListener('submit', async (e) => {
  e.preventDefault();
  const err = document.getElementById('err'); err.classList.add('hidden');
  const btn = document.getElementById('go'); btn.disabled = true; btn.textContent = 'Instalando…';
  const body = Object.fromEntries(new FormData(e.target));
  try {
    const r = await fetch(V.base + '/_setup/install', {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(body)});
    const j = await r.json();
    if (!r.ok) throw new Error(j.error || 'Erro');
    showDone(j);
  } catch (ex) { err.textContent = ex.message; err.classList.remove('hidden'); btn.disabled = false; btn.textContent = 'Instalar'; }
});
function esc(s) { return String(s).replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'})[c]); }
function showDone(j) {
  document.getElementById('f').classList.add('hidden');
  const ep = location.origin + endpointBase;
  let h = '<div class="text-lg font-semibold">Instalado ✅</div>';
  if (!j.written) h += '<div class="bg-amber-50 border border-amber-200 rounded p-3">Não consegui gravar o <b>config.php</b>. Crie o arquivo <code>config.php</code> ao lado do index.php com este conteúdo:<textarea readonly class="w-full h-48 font-mono text-xs border rounded mt-2 p-2">' + esc(j.config) + '</textarea></div>';
  if (j.key) h += '<p>Guarde as credenciais da API (você também pode vê-las e criar outras no painel):</p>'
    + '<div class="font-mono bg-slate-100 rounded p-3 space-y-1"><div>Endpoint: ' + esc(ep) + '</div><div>Região: ' + esc(j.region) + '</div><div>Access Key: ' + esc(j.key.ak) + '</div><div>Secret Key: ' + esc(j.key.sk) + '</div></div>'
    + '<pre class="bg-slate-900 text-slate-100 text-xs rounded p-3 overflow-x-auto">aws configure set aws_access_key_id ' + esc(j.key.ak) + ' --profile s3php\\naws configure set aws_secret_access_key ' + esc(j.key.sk) + ' --profile s3php\\naws configure set region ' + esc(j.region) + ' --profile s3php\\naws --profile s3php --endpoint-url ' + esc(ep) + ' s3 mb s3://teste</pre>';
  else if (j.reused) h += '<p>A pasta de dados já tinha chaves de uma instalação anterior: elas foram mantidas.</p>';
  h += '<a href="' + esc(root + (endpointBase !== root ? '/index.php' : '') + '/_admin') + '" class="inline-block bg-indigo-600 text-white rounded-lg px-5 py-2">Abrir o painel</a>';
  const el = document.getElementById('done'); el.innerHTML = h; el.classList.remove('hidden');
  document.getElementById('probes').closest('.bg-white').classList.add('hidden');
  el.scrollIntoView({behavior: 'smooth'});
}
</script>
</body></html>
HTML;
}
