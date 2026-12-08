<?php

function admin_page(): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    $cfg = json_encode(['base' => admin_url(), 'version' => S3PHP_VERSION, 'lang' => ui_lang(), 'locale' => S3PHP_LOCALES[ui_lang()], 'T' => i18n_strings()], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
    $html = i18n_html(admin_html());
    $html = str_replace('__LANG_SELECT_DARK__', i18n_select('w-full bg-slate-800 text-slate-300 text-xs rounded px-2 py-1 border border-slate-700'), $html);
    $html = str_replace('__LANG_SELECT__', i18n_select('text-sm text-slate-500 bg-transparent border rounded px-2 py-1'), $html);
    echo str_replace(['__HTML_LANG__', '__CFG__'], [S3PHP_LOCALES[ui_lang()], $cfg], $html);
}

function admin_html(): string
{
    return <<<'HTML'
<!DOCTYPE html>
<html lang="__HTML_LANG__">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>S3PHP · Admin</title>
<script src="https://cdn.tailwindcss.com"></script>
<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js"></script>
<style>
  [x-cloak]{display:none!important}
  .checker{background-image:linear-gradient(45deg,#e5e7eb 25%,transparent 25%),linear-gradient(-45deg,#e5e7eb 25%,transparent 25%),linear-gradient(45deg,transparent 75%,#e5e7eb 75%),linear-gradient(-45deg,transparent 75%,#e5e7eb 75%);background-size:16px 16px;background-position:0 0,0 8px,8px -8px,-8px 0}
</style>
</head>
<body class="bg-slate-100 text-slate-800 antialiased">
<div x-data="app()" x-init="init()" x-cloak class="min-h-screen"
     @dragover.prevent="dragging = view==='bucket'" @dragleave.self="dragging=false" @drop.prevent="onDrop($event)" @keydown.window="onKey($event)">

  <!-- ============ LOGIN ============ -->
  <template x-if="ready && !user">
    <div class="min-h-screen flex items-center justify-center p-4">
      <form @submit.prevent="login()" class="bg-white rounded-xl shadow p-8 w-full max-w-sm space-y-4">
        <div class="text-center">
          <div class="text-2xl font-bold">S3<span class="text-indigo-600">PHP</span></div>
          <div class="text-sm text-slate-500">{{app.subtitle}}</div>
        </div>
        <input x-model="loginForm.user" placeholder="{{login.user}}" autocomplete="username" class="w-full border rounded-lg px-3 py-2" required>
        <input x-model="loginForm.pass" type="password" placeholder="{{login.pass}}" autocomplete="current-password" class="w-full border rounded-lg px-3 py-2" required>
        <p x-show="loginError" x-text="loginError" class="text-sm text-red-600"></p>
        <button class="w-full bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg py-2 font-medium">{{login.submit}}</button>
        <div class="text-center">__LANG_SELECT__</div>
      </form>
    </div>
  </template>

  <!-- ============ APP ============ -->
  <template x-if="ready && user">
    <div class="flex h-screen overflow-hidden">
      <!-- sidebar -->
      <aside class="w-64 shrink-0 bg-slate-900 text-slate-200 flex flex-col">
        <div class="px-5 py-4 border-b border-slate-800">
          <div class="text-xl font-bold">S3<span class="text-indigo-400">PHP</span></div>
          <div class="text-xs text-slate-400 truncate" x-text="ov.endpoint"></div>
        </div>
        <div class="px-3 py-3 flex items-center justify-between">
          <span class="text-xs uppercase tracking-wider text-slate-400">{{nav.buckets}}</span>
          <button @click="openModal('newBucket')" class="text-xs bg-indigo-600 hover:bg-indigo-500 rounded px-2 py-1">{{nav.new}}</button>
        </div>
        <nav class="flex-1 overflow-y-auto px-2 space-y-0.5">
          <template x-for="b in ov.buckets" :key="b.name">
            <button @click="openBucket(b.name)" class="w-full text-left px-3 py-2 rounded flex items-center gap-2 text-sm"
              :class="view==='bucket' && bucket===b.name ? 'bg-slate-700 text-white' : 'hover:bg-slate-800'">
              <span>🪣</span><span class="truncate flex-1" x-text="b.name"></span>
              <span x-show="b.public" title="{{common.public_read}}" class="text-[10px] bg-amber-500/20 text-amber-300 rounded px-1">{{common.public_badge}}</span>
            </button>
          </template>
          <p x-show="!ov.buckets.length" class="text-xs text-slate-500 px-3 py-2">{{nav.no_buckets}}</p>
        </nav>
        <div class="border-t border-slate-800 p-2 space-y-0.5 text-sm">
          <button @click="view='keys'; loadKeys()" class="w-full text-left px-3 py-2 rounded" :class="view==='keys'?'bg-slate-700':'hover:bg-slate-800'">🔑 {{keys.title}}</button>
          <button @click="view='settings'; loadSettings()" class="w-full text-left px-3 py-2 rounded" :class="view==='settings'?'bg-slate-700':'hover:bg-slate-800'">⚙️ {{nav.settings}}</button>
          <button @click="logout()" class="w-full text-left px-3 py-2 rounded hover:bg-slate-800 text-slate-400">↩ {{nav.logout}} (<span x-text="user"></span>)</button>
          <div class="px-3 pt-1">__LANG_SELECT_DARK__</div>
        </div>
        <div class="px-4 py-2 text-[11px] text-slate-500 border-t border-slate-800">
          <span x-show="ov.disk_free" x-text="ov.disk_total ? tr('disk.free_of', {free: fmtSize(ov.disk_free), total: fmtSize(ov.disk_total)}) : tr('disk.free', {free: fmtSize(ov.disk_free)})"></span>
        </div>
      </aside>

      <!-- main -->
      <main class="flex-1 overflow-y-auto">

        <!-- HOME -->
        <section x-show="view==='home'" class="p-8 max-w-4xl">
          <h1 class="text-2xl font-semibold mb-1">{{home.welcome}}</h1>
          <p class="text-slate-500 mb-6">{{home.pick}}</p>
          <div class="grid sm:grid-cols-3 gap-4 mb-8">
            <div class="bg-white rounded-xl p-4 shadow-sm"><div class="text-xs text-slate-500">{{nav.buckets}}</div><div class="text-2xl font-semibold" x-text="ov.buckets.length"></div></div>
            <div class="bg-white rounded-xl p-4 shadow-sm"><div class="text-xs text-slate-500">{{keys.title}}</div><div class="text-2xl font-semibold" x-text="ov.keys"></div></div>
            <div class="bg-white rounded-xl p-4 shadow-sm"><div class="text-xs text-slate-500">{{home.free}}</div><div class="text-2xl font-semibold" x-text="ov.disk_free ? fmtSize(ov.disk_free) : '—'"></div></div>
          </div>
          <div class="bg-white rounded-xl p-5 shadow-sm">
            <div class="font-medium mb-2">{{home.endpoint}}</div>
            <code class="block bg-slate-100 rounded px-3 py-2 text-sm break-all" x-text="ov.endpoint"></code>
            <p class="text-sm text-slate-500 mt-2">{{home.region}}: <b x-text="ov.region"></b> · {{home.path_style}} · <a href="#" @click.prevent="view='settings'; loadSettings()" class="text-indigo-600">{{home.examples}}</a></p>
          </div>
        </section>

        <!-- BUCKET BROWSER -->
        <section x-show="view==='bucket'" class="p-6">
          <div class="flex flex-wrap items-center gap-2 mb-4">
            <h1 class="text-xl font-semibold mr-2" x-text="bucket"></h1>
            <button @click="openBucketSettings()" class="text-sm px-3 py-1.5 rounded-lg bg-white shadow-sm hover:bg-slate-50">⚙️ {{bucket.configure}}</button>
            <div class="flex-1"></div>
            <input x-model="search" @input.debounce.400ms="reload()" placeholder="{{bucket.filter}}" class="text-sm border rounded-lg px-3 py-1.5 w-56">
            <div class="flex rounded-lg overflow-hidden shadow-sm text-sm">
              <button @click="setLayout('grid')" class="px-3 py-1.5" :class="layout==='grid'?'bg-indigo-600 text-white':'bg-white'">▦ {{bucket.grid}}</button>
              <button @click="setLayout('list')" class="px-3 py-1.5" :class="layout==='list'?'bg-indigo-600 text-white':'bg-white'">☰ {{bucket.list}}</button>
            </div>
            <button @click="reload()" class="text-sm px-3 py-1.5 rounded-lg bg-white shadow-sm hover:bg-slate-50" title="{{bucket.refresh}}">⟳</button>
            <button @click="openModal('mkdir')" class="text-sm px-3 py-1.5 rounded-lg bg-white shadow-sm hover:bg-slate-50">📁 {{bucket.new_folder}}</button>
            <label class="text-sm px-3 py-1.5 rounded-lg bg-indigo-600 text-white hover:bg-indigo-700 cursor-pointer">⬆ {{bucket.upload}}
              <input type="file" multiple class="hidden" @change="uploadFiles([...$event.target.files]); $event.target.value=''">
            </label>
          </div>

          <!-- breadcrumb -->
          <div class="flex flex-wrap items-center gap-1 text-sm mb-3">
            <button @click="goPrefix('')" class="text-indigo-600 hover:underline" x-text="bucket"></button>
            <template x-for="c in crumbs()" :key="c.prefix">
              <span class="flex items-center gap-1"><span class="text-slate-400">/</span>
                <button @click="goPrefix(c.prefix)" class="text-indigo-600 hover:underline" x-text="c.name"></button></span>
            </template>
          </div>

          <!-- bulk bar -->
          <div x-show="selected.length" class="mb-3 flex items-center gap-3 bg-indigo-50 border border-indigo-200 rounded-lg px-4 py-2 text-sm">
            <span class="font-medium" x-text="tr('bucket.selected', {n: selected.length})"></span>
            <button @click="downloadSelected()" class="text-indigo-700 hover:underline">{{common.download}}</button>
            <button @click="deleteKeys(selected)" class="text-red-600 hover:underline">{{common.delete}}</button>
            <button @click="selected=[]" class="text-slate-500 hover:underline">{{bucket.clear_sel}}</button>
          </div>

          <div x-show="loading && !files.length && !folders.length" class="text-slate-500 py-10 text-center">{{common.loading}}</div>
          <div x-show="!loading && !files.length && !folders.length" class="text-slate-500 py-16 text-center border-2 border-dashed rounded-xl">
            {{bucket.empty_html}}
          </div>

          <!-- GRID -->
          <div x-show="layout==='grid'" class="grid gap-3" style="grid-template-columns:repeat(auto-fill,minmax(160px,1fr))">
            <template x-for="f in folders" :key="'d'+f.prefix">
              <div @click="goPrefix(f.prefix)" class="group relative bg-white rounded-xl shadow-sm hover:shadow cursor-pointer p-3 flex flex-col items-center">
                <div class="h-28 w-full flex items-center justify-center text-6xl">📁</div>
                <div class="text-sm truncate w-full text-center mt-1" x-text="f.name"></div>
                <div class="absolute top-2 right-2 hidden group-hover:flex gap-1">
                  <button @click.stop="openRename(f.prefix)" class="bg-white/90 rounded px-1.5 text-xs shadow" title="{{common.rename}}">✎</button>
                  <button @click.stop="deleteKeys([f.prefix])" class="bg-white/90 rounded px-1.5 text-xs shadow text-red-600" title="{{common.delete}}">🗑</button>
                </div>
              </div>
            </template>
            <template x-for="f in files" :key="'f'+f.key">
              <div class="group relative bg-white rounded-xl shadow-sm hover:shadow cursor-pointer overflow-hidden" @click="preview(f)"
                   :class="selected.includes(f.key) ? 'ring-2 ring-indigo-500' : ''">
                <div class="h-32 flex items-center justify-center bg-slate-50 overflow-hidden" :class="isImage(f) && !f._noThumb ? 'checker' : ''">
                  <template x-if="isImage(f) && !f._noThumb">
                    <img :src="thumbUrl(f)" loading="lazy" class="max-h-full max-w-full object-contain" @error="f._noThumb = true">
                  </template>
                  <template x-if="!isImage(f) || f._noThumb">
                    <span class="text-5xl" x-text="icon(f)"></span>
                  </template>
                </div>
                <div class="p-2">
                  <div class="text-sm truncate" x-text="f.name" :title="f.name"></div>
                  <div class="text-xs text-slate-500" x-text="fmtSize(f.size)"></div>
                </div>
                <input type="checkbox" class="absolute top-2 left-2 w-4 h-4 opacity-0 group-hover:opacity-100" :class="selected.includes(f.key)?'opacity-100':''"
                       :checked="selected.includes(f.key)" @click.stop="toggleSel(f.key)">
                <div class="absolute top-2 right-2 hidden group-hover:flex gap-1">
                  <a :href="downloadUrl(f)" @click.stop class="bg-white/90 rounded px-1.5 text-xs shadow" title="{{common.download}}">⬇</a>
                  <button @click.stop="deleteKeys([f.key])" class="bg-white/90 rounded px-1.5 text-xs shadow text-red-600" title="{{common.delete}}">🗑</button>
                </div>
                <span x-show="f.public" class="absolute bottom-12 right-2 text-[10px] bg-amber-100 text-amber-700 rounded px-1">{{common.public_badge}}</span>
              </div>
            </template>
          </div>

          <!-- LIST -->
          <div x-show="layout==='list' && (files.length || folders.length)" class="bg-white rounded-xl shadow-sm overflow-hidden">
            <table class="w-full text-sm">
              <thead class="bg-slate-50 text-slate-500 text-xs uppercase">
                <tr><th class="w-8 p-2"><input type="checkbox" @change="selected = $event.target.checked ? files.map(f=>f.key) : []"></th>
                  <th class="w-14"></th><th class="text-left p-2">{{col.name}}</th><th class="text-right p-2 w-28">{{col.size}}</th><th class="text-left p-2 w-44">{{col.modified}}</th><th class="w-32"></th></tr>
              </thead>
              <tbody>
                <template x-for="f in folders" :key="'ld'+f.prefix">
                  <tr class="border-t hover:bg-slate-50 cursor-pointer" @click="goPrefix(f.prefix)">
                    <td></td><td class="p-1 text-center text-2xl">📁</td><td class="p-2 font-medium" x-text="f.name + '/'"></td><td></td><td></td>
                    <td class="p-2 text-right whitespace-nowrap">
                      <button @click.stop="openRename(f.prefix)" class="px-1.5 hover:bg-slate-200 rounded" title="{{common.rename}}">✎</button>
                      <button @click.stop="deleteKeys([f.prefix])" class="px-1.5 hover:bg-red-100 rounded text-red-600" title="{{common.delete}}">🗑</button>
                    </td>
                  </tr>
                </template>
                <template x-for="f in files" :key="'lf'+f.key">
                  <tr class="border-t hover:bg-slate-50 cursor-pointer" @click="preview(f)">
                    <td class="p-2 text-center"><input type="checkbox" :checked="selected.includes(f.key)" @click.stop="toggleSel(f.key)"></td>
                    <td class="p-1">
                      <div class="w-10 h-10 rounded bg-slate-100 flex items-center justify-center overflow-hidden mx-auto">
                        <template x-if="isImage(f) && !f._noThumb"><img :src="thumbUrl(f, 96)" loading="lazy" class="object-cover w-full h-full" @error="f._noThumb = true"></template>
                        <template x-if="!isImage(f) || f._noThumb"><span class="text-xl" x-text="icon(f)"></span></template>
                      </div>
                    </td>
                    <td class="p-2"><span x-text="f.name"></span> <span x-show="f.public" class="text-[10px] bg-amber-100 text-amber-700 rounded px-1">{{common.public_badge}}</span></td>
                    <td class="p-2 text-right text-slate-600" x-text="fmtSize(f.size)"></td>
                    <td class="p-2 text-slate-600" x-text="fmtDate(f.lm)"></td>
                    <td class="p-2 text-right whitespace-nowrap">
                      <a :href="downloadUrl(f)" @click.stop class="px-1.5 hover:bg-slate-200 rounded" title="{{common.download}}">⬇</a>
                      <button @click.stop="copyLink(f)" class="px-1.5 hover:bg-slate-200 rounded" title="{{common.copy_link}}">🔗</button>
                      <button @click.stop="openRename(f.key)" class="px-1.5 hover:bg-slate-200 rounded" title="{{common.rename_move}}">✎</button>
                      <button @click.stop="deleteKeys([f.key])" class="px-1.5 hover:bg-red-100 rounded text-red-600" title="{{common.delete}}">🗑</button>
                    </td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
          <div x-show="next" class="text-center mt-4">
            <button @click="loadMore()" class="px-4 py-2 bg-white rounded-lg shadow-sm hover:bg-slate-50 text-sm">{{bucket.load_more}}</button>
          </div>
        </section>

        <!-- KEYS -->
        <section x-show="view==='keys'" class="p-6 max-w-6xl">
          <div class="flex items-center mb-4">
            <h1 class="text-xl font-semibold flex-1">{{keys.title}}</h1>
            <button @click="keyForm={name:'',perm:'rw',buckets:'*'}; openModal('newKey')" class="text-sm px-3 py-1.5 rounded-lg bg-indigo-600 text-white hover:bg-indigo-700">{{keys.new}}</button>
          </div>
          <p class="text-sm text-slate-500 mb-4">{{keys.help_html}}</p>
          <div class="bg-white rounded-xl shadow-sm overflow-x-auto">
            <table class="w-full text-sm">
              <thead class="bg-slate-50 text-slate-500 text-xs uppercase"><tr>
                <th class="text-left p-3">{{col.name}}</th><th class="text-left p-3">Access Key</th><th class="text-left p-3">Secret</th><th class="text-left p-3">{{col.perm}}</th><th class="text-left p-3">{{col.buckets}}</th><th class="text-left p-3">{{col.active}}</th><th></th></tr></thead>
              <tbody>
                <template x-for="k in keys" :key="k.ak">
                  <tr class="border-t align-middle">
                    <td class="p-3" x-text="k.name"></td>
                    <td class="p-3 font-mono text-xs"><span x-text="k.ak"></span> <button @click="copy(k.ak)" class="text-slate-400 hover:text-slate-700" title="{{common.copy}}">⧉</button></td>
                    <td class="p-3 font-mono text-xs">
                      <span x-text="k._show ? k.sk : '••••••••••••'"></span>
                      <button @click="k._show=!k._show" class="text-slate-400 hover:text-slate-700 ml-1" x-text="k._show ? tr('keys.hide') : tr('keys.show')"></button>
                      <button @click="copy(k.sk)" class="text-slate-400 hover:text-slate-700" title="{{common.copy}}">⧉</button>
                    </td>
                    <td class="p-3">
                      <select class="border rounded px-1 py-0.5" :value="k.perm" @change="updateKey(k, {perm: $event.target.value})">
                        <option value="rw">{{perm.rw}}</option><option value="ro">{{perm.ro}}</option></select>
                    </td>
                    <td class="p-3"><input class="border rounded px-2 py-0.5 w-40" :value="(k.buckets||['*']).join(', ')" @change="updateKey(k, {buckets: $event.target.value})"></td>
                    <td class="p-3"><input type="checkbox" :checked="k.active" @change="updateKey(k, {active: $event.target.checked})"></td>
                    <td class="p-3 text-right"><button @click="deleteKey(k)" class="text-red-600 hover:underline">{{common.delete}}</button></td>
                  </tr>
                </template>
                <tr x-show="!keys.length"><td colspan="7" class="p-6 text-center text-slate-500">{{keys.none}}</td></tr>
              </tbody>
            </table>
          </div>
        </section>

        <!-- SETTINGS -->
        <section x-show="view==='settings'" class="p-6 max-w-4xl space-y-6">
          <h1 class="text-xl font-semibold">{{nav.settings}}</h1>

          <div class="bg-white rounded-xl shadow-sm p-5">
            <div class="font-medium mb-3">{{settings.connect}}</div>
            <div class="flex gap-2 mb-3 text-sm">
              <template x-for="t in ['aws','rclone','python','js','php']"><button @click="snippetTab=t" class="px-3 py-1 rounded" :class="snippetTab===t?'bg-indigo-600 text-white':'bg-slate-100'" x-text="t"></button></template>
            </div>
            <pre class="bg-slate-900 text-slate-100 text-xs rounded-lg p-4 overflow-x-auto" x-text="snippet()"></pre>
            <button @click="copy(snippet())" class="mt-2 text-sm text-indigo-600 hover:underline">{{common.copy}}</button>
          </div>

          <div class="bg-white rounded-xl shadow-sm p-5">
            <div class="font-medium mb-3">{{settings.admin_account}}</div>
            <form @submit.prevent="changePassword()" class="grid sm:grid-cols-2 gap-3 text-sm">
              <input x-model="pwForm.user" placeholder="{{login.user}}" class="border rounded-lg px-3 py-2">
              <input x-model="pwForm.old" type="password" placeholder="{{settings.cur_pass}}" class="border rounded-lg px-3 py-2" required>
              <input x-model="pwForm.new" type="password" placeholder="{{settings.new_pass}}" class="border rounded-lg px-3 py-2" required minlength="8">
              <button class="bg-indigo-600 text-white rounded-lg px-3 py-2 hover:bg-indigo-700">{{common.save}}</button>
            </form>
          </div>

          <div class="bg-white rounded-xl shadow-sm p-5">
            <div class="flex items-center mb-3"><div class="font-medium flex-1">{{settings.maint}}</div>
              <button @click="runGc()" class="text-sm px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200">{{settings.run_gc}}</button></div>
            <p class="text-sm text-slate-500 mb-3">{{settings.gc_help}}</p>
            <div class="text-sm font-medium mb-1">{{settings.pending}}</div>
            <table class="w-full text-sm">
              <template x-for="u in uploads" :key="u.id"><tr class="border-t">
                <td class="py-1.5" x-text="u.bucket + '/' + u.key"></td><td x-text="tr('settings.parts', {n: u.parts, size: fmtSize(u.bytes)})"></td><td x-text="fmtDate(u.initiated)"></td>
                <td class="text-right"><button @click="abortUpload(u)" class="text-red-600 hover:underline">{{common.cancel}}</button></td></tr></template>
              <tr x-show="!uploads.length"><td class="py-2 text-slate-500">{{common.none}}</td></tr>
            </table>
          </div>

          <div class="bg-white rounded-xl shadow-sm p-5 text-sm" x-show="sys.php">
            <div class="font-medium mb-3">{{sys.title}}</div>
            <dl class="grid grid-cols-2 gap-x-6 gap-y-1">
              <dt class="text-slate-500">{{sys.version}}</dt><dd x-text="sys.version"></dd>
              <dt class="text-slate-500">PHP</dt><dd x-text="sys.php + ' (' + sys.sapi + ')'"></dd>
              <dt class="text-slate-500">{{sys.server}}</dt><dd x-text="sys.server"></dd>
              <dt class="text-slate-500">{{sys.data_dir}}</dt><dd class="break-all" x-text="sys.data_dir"></dd>
              <dt class="text-slate-500">memory_limit</dt><dd x-text="sys.memory_limit"></dd>
              <dt class="text-slate-500">max_execution_time</dt><dd x-text="sys.max_execution_time"></dd>
              <dt class="text-slate-500">{{sys.upload_max}}</dt><dd x-text="sys.upload_max_filesize"></dd>
              <dt class="text-slate-500">{{sys.thumbs}}</dt><dd x-text="sys.gd ? (sys.webp ? tr('sys.yes_webp') : tr('sys.yes_jpeg')) : tr('sys.unavailable')"></dd>
              <dt class="text-slate-500">{{sys.disk}}</dt><dd x-text="sys.disk_free ? tr('sys.disk_free', {free: fmtSize(sys.disk_free), total: fmtSize(sys.disk_total)}) : '—'"></dd>
            </dl>
            <div x-show="sys.errors && sys.errors.length" class="mt-4">
              <div class="font-medium mb-1">{{sys.errors}}</div>
              <pre class="bg-slate-100 rounded p-2 text-xs overflow-x-auto" x-text="(sys.errors||[]).join('\n')"></pre>
            </div>
          </div>
        </section>
      </main>
    </div>
  </template>

  <!-- ============ DROP OVERLAY ============ -->
  <div x-show="dragging" class="fixed inset-0 bg-indigo-600/20 border-4 border-dashed border-indigo-500 z-40 flex items-center justify-center pointer-events-none">
    <div class="bg-white rounded-xl px-6 py-4 shadow text-lg">{{drop.to}} <b x-text="bucket + '/' + prefix"></b></div>
  </div>

  <!-- ============ PREVIEW ============ -->
  <div x-show="modal==='preview'" class="fixed inset-0 z-50 bg-black/80 flex" @click.self="closeModal()">
    <template x-if="cur">
      <div class="flex w-full h-full">
        <div class="flex-1 flex items-center justify-center p-6 relative" @click.self="closeModal()">
          <button x-show="neighbors().prev" @click="preview(neighbors().prev)" class="absolute left-4 top-1/2 -translate-y-1/2 text-white text-4xl bg-black/40 rounded-full w-12 h-12">‹</button>
          <button x-show="neighbors().next" @click="preview(neighbors().next)" class="absolute right-4 top-1/2 -translate-y-1/2 text-white text-4xl bg-black/40 rounded-full w-12 h-12">›</button>
          <template x-if="kind(cur)==='image'"><img :src="rawUrl(cur)" class="max-w-full max-h-full object-contain checker"></template>
          <template x-if="kind(cur)==='video'"><video :src="rawUrl(cur)" controls autoplay class="max-w-full max-h-full"></video></template>
          <template x-if="kind(cur)==='audio'"><audio :src="rawUrl(cur)" controls autoplay></audio></template>
          <template x-if="kind(cur)==='pdf'"><iframe :src="rawUrl(cur)" class="w-full h-full bg-white rounded"></iframe></template>
          <template x-if="kind(cur)==='text'"><pre class="bg-white rounded p-4 text-xs max-w-full max-h-full overflow-auto w-full whitespace-pre-wrap" x-text="curText"></pre></template>
          <template x-if="kind(cur)==='other'"><div class="text-white text-center"><div class="text-8xl mb-4" x-text="icon(cur)"></div><div>{{preview.none}}</div></div></template>
        </div>
        <aside class="w-80 bg-white h-full overflow-y-auto p-5 text-sm space-y-4">
          <div class="flex items-start gap-2"><div class="font-semibold break-all flex-1" x-text="cur.name"></div><button @click="closeModal()" class="text-xl leading-none text-slate-400 hover:text-slate-700">×</button></div>
          <div class="grid grid-cols-2 gap-2">
            <a :href="downloadUrl(cur)" class="text-center bg-indigo-600 text-white rounded-lg py-2 hover:bg-indigo-700">⬇ {{common.download}}</a>
            <a :href="rawUrl(cur)" target="_blank" class="text-center bg-slate-100 rounded-lg py-2 hover:bg-slate-200">↗ {{preview.open_full}}</a>
            <button @click="copyLink(cur)" class="bg-slate-100 rounded-lg py-2 hover:bg-slate-200">🔗 {{common.copy_link}}</button>
            <button @click="openRename(cur.key)" class="bg-slate-100 rounded-lg py-2 hover:bg-slate-200">✎ {{common.rename}}</button>
            <button @click="deleteKeys([cur.key])" class="col-span-2 bg-red-50 text-red-700 rounded-lg py-2 hover:bg-red-100">🗑 {{common.delete}}</button>
          </div>
          <dl class="space-y-1">
            <div class="flex"><dt class="w-24 text-slate-500">{{col.size}}</dt><dd x-text="fmtSize(cur.size) + ' (' + cur.size.toLocaleString(CFG.locale) + ' bytes)'"></dd></div>
            <div class="flex"><dt class="w-24 text-slate-500">{{col.modified}}</dt><dd x-text="fmtDate(cur.lm)"></dd></div>
            <div class="flex"><dt class="w-24 text-slate-500 shrink-0">ETag</dt><dd class="font-mono text-xs break-all" x-text="cur.etag"></dd></div>
            <div class="flex"><dt class="w-24 text-slate-500 shrink-0">{{col.key}}</dt><dd class="font-mono text-xs break-all" x-text="cur.key"></dd></div>
          </dl>
          <div class="border-t pt-4 space-y-3" x-show="curMeta">
            <div class="font-medium">{{meta.title}}</div>
            <label class="block"><span class="text-slate-500 text-xs">Content-Type</span><input x-model="metaForm.ct" class="w-full border rounded px-2 py-1 mt-0.5"></label>
            <label class="block"><span class="text-slate-500 text-xs">Cache-Control</span><input x-model="metaForm.headers['cache-control']" class="w-full border rounded px-2 py-1 mt-0.5" placeholder="{{meta.cache_ph}}"></label>
            <label class="block"><span class="text-slate-500 text-xs">Content-Disposition</span><input x-model="metaForm.headers['content-disposition']" class="w-full border rounded px-2 py-1 mt-0.5"></label>
            <label class="flex items-center gap-2"><input type="checkbox" x-model="metaForm.public"> {{meta.public}}</label>
            <div>
              <div class="text-slate-500 text-xs mb-1">x-amz-meta-*</div>
              <template x-for="(row, i) in metaForm.meta" :key="i">
                <div class="flex gap-1 mb-1"><input x-model="row.k" placeholder="{{common.name_ph}}" class="w-1/2 border rounded px-2 py-1"><input x-model="row.v" placeholder="{{common.value_ph}}" class="w-1/2 border rounded px-2 py-1">
                  <button @click="metaForm.meta.splice(i,1)" class="text-slate-400">×</button></div>
              </template>
              <button @click="metaForm.meta.push({k:'',v:''})" class="text-xs text-indigo-600">{{meta.add}}</button>
            </div>
            <div x-show="curMeta && curMeta.tags && Object.keys(curMeta.tags).length" class="text-xs"><span class="text-slate-500">Tags:</span> <span x-text="curMeta ? JSON.stringify(curMeta.tags||{}) : ''"></span></div>
            <button @click="saveMeta()" class="w-full bg-slate-800 text-white rounded-lg py-2 hover:bg-slate-900">{{meta.save}}</button>
          </div>
          <div class="border-t pt-4 space-y-2">
            <div class="font-medium">{{presign.title}}</div>
            <div class="flex gap-2"><select x-model="presignExp" class="border rounded px-2 py-1 flex-1">
              <option value="900">{{presign.15m}}</option><option value="3600">{{presign.1h}}</option><option value="86400">{{presign.1d}}</option><option value="604800">{{presign.7d}}</option></select>
              <button @click="makePresign()" class="bg-slate-100 rounded px-3 hover:bg-slate-200">{{presign.make}}</button></div>
            <textarea x-show="presigned" x-model="presigned" readonly class="w-full border rounded p-2 text-xs h-24" @focus="$event.target.select()"></textarea>
          </div>
        </aside>
      </div>
    </template>
  </div>

  <!-- ============ SMALL MODALS ============ -->
  <div x-show="modal && modal!=='preview'" class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4" @click.self="closeModal()">
    <div class="bg-white rounded-xl shadow-xl w-full p-6" :class="modal==='bucketSettings' ? 'max-w-3xl' : 'max-w-md'">

      <template x-if="modal==='newBucket'">
        <form @submit.prevent="createBucket()" class="space-y-3">
          <div class="text-lg font-semibold">{{newbucket.title}}</div>
          <input x-model="bucketForm.name" placeholder="{{newbucket.ph}}" class="w-full border rounded-lg px-3 py-2" required pattern="[a-z0-9][a-z0-9.\-]{1,61}[a-z0-9]" autofocus>
          <p class="text-xs text-slate-500">{{newbucket.rules}}</p>
          <label class="flex items-center gap-2 text-sm"><input type="checkbox" x-model="bucketForm.public"> {{newbucket.public}}</label>
          <div class="flex justify-end gap-2"><button type="button" @click="closeModal()" class="px-4 py-2 rounded-lg bg-slate-100">{{common.cancel}}</button><button class="px-4 py-2 rounded-lg bg-indigo-600 text-white">{{common.create}}</button></div>
        </form>
      </template>

      <template x-if="modal==='mkdir'">
        <form @submit.prevent="mkdir()" class="space-y-3">
          <div class="text-lg font-semibold">{{bucket.new_folder}}</div>
          <input x-model="mkdirName" placeholder="{{common.name_ph}}" class="w-full border rounded-lg px-3 py-2" required autofocus>
          <div class="flex justify-end gap-2"><button type="button" @click="closeModal()" class="px-4 py-2 rounded-lg bg-slate-100">{{common.cancel}}</button><button class="px-4 py-2 rounded-lg bg-indigo-600 text-white">{{common.create}}</button></div>
        </form>
      </template>

      <template x-if="modal==='rename'">
        <form @submit.prevent="doRename()" class="space-y-3">
          <div class="text-lg font-semibold">{{rename.title}}</div>
          <p class="text-xs text-slate-500">{{rename.help}}</p>
          <input x-model="renameTo" class="w-full border rounded-lg px-3 py-2 font-mono text-sm" required autofocus>
          <div class="flex justify-end gap-2"><button type="button" @click="closeModal()" class="px-4 py-2 rounded-lg bg-slate-100">{{common.cancel}}</button><button class="px-4 py-2 rounded-lg bg-indigo-600 text-white">{{common.save}}</button></div>
        </form>
      </template>

      <template x-if="modal==='newKey'">
        <div>
          <template x-if="!createdKey">
            <form @submit.prevent="createKey()" class="space-y-3">
              <div class="text-lg font-semibold">{{newkey.title}}</div>
              <input x-model="keyForm.name" placeholder="{{newkey.name_ph}}" class="w-full border rounded-lg px-3 py-2" required>
              <select x-model="keyForm.perm" class="w-full border rounded-lg px-3 py-2"><option value="rw">{{perm.rw}}</option><option value="ro">{{perm.ro}}</option></select>
              <input x-model="keyForm.buckets" placeholder="{{newkey.buckets_ph}}" class="w-full border rounded-lg px-3 py-2">
              <div class="flex justify-end gap-2"><button type="button" @click="closeModal()" class="px-4 py-2 rounded-lg bg-slate-100">{{common.cancel}}</button><button class="px-4 py-2 rounded-lg bg-indigo-600 text-white">{{common.create}}</button></div>
            </form>
          </template>
          <template x-if="createdKey">
            <div class="space-y-3 text-sm">
              <div class="text-lg font-semibold">{{newkey.created}}</div>
              <div><div class="text-slate-500 text-xs">Access Key</div><div class="font-mono bg-slate-100 rounded px-2 py-1 flex justify-between"><span x-text="createdKey.ak"></span><button @click="copy(createdKey.ak)">⧉</button></div></div>
              <div><div class="text-slate-500 text-xs">Secret Key</div><div class="font-mono bg-slate-100 rounded px-2 py-1 flex justify-between break-all"><span x-text="createdKey.sk"></span><button @click="copy(createdKey.sk)">⧉</button></div></div>
              <div><div class="text-slate-500 text-xs">Endpoint</div><div class="font-mono bg-slate-100 rounded px-2 py-1" x-text="ov.endpoint"></div></div>
              <div class="flex justify-end"><button @click="createdKey=null; closeModal()" class="px-4 py-2 rounded-lg bg-indigo-600 text-white">{{common.close}}</button></div>
            </div>
          </template>
        </div>
      </template>

      <template x-if="modal==='bucketSettings' && bs">
        <div class="space-y-4">
          <div class="flex items-center"><div class="text-lg font-semibold flex-1">{{bucket.configure}}: <span x-text="bs.name"></span></div><button @click="closeModal()" class="text-2xl leading-none text-slate-400">×</button></div>
          <div class="flex gap-1 border-b text-sm">
            <template x-for="t in [['geral', tr('bs.general')], ['cors', 'CORS'], ['policy', tr('bs.policy')]]">
              <button @click="bsTab=t[0]" class="px-3 py-2 -mb-px border-b-2" :class="bsTab===t[0]?'border-indigo-600 text-indigo-700':'border-transparent text-slate-500'" x-text="t[1]"></button>
            </template>
          </div>
          <div x-show="bsTab==='geral'" class="space-y-4 text-sm">
            <label class="flex items-start gap-2"><input type="checkbox" x-model="bs.public" class="mt-1"><span><b>{{common.public_read}}</b><br><span class="text-slate-500">{{bs.public_help}} <code x-text="ov.endpoint + '/' + bs.name + '/' + tr('bs.file')"></code></span></span></label>
            <label class="block"><b>{{bs.expire}}</b>
              <div class="flex items-center gap-2 mt-1"><input type="number" min="0" x-model.number="bs.expire_days" class="border rounded px-2 py-1 w-24"><span class="text-slate-500">{{bs.days}}</span></div></label>
            <div class="bg-slate-50 rounded-lg p-3 flex items-center gap-3">
              <button @click="bucketStats()" class="px-3 py-1.5 rounded bg-white shadow-sm">{{bs.calc}}</button>
              <span x-show="bs.stats" x-text="bs.stats ? (tr('bs.stats', {count: bs.stats.count.toLocaleString(CFG.locale), size: fmtSize(bs.stats.bytes)}) + (bs.stats.complete ? '' : ' ' + tr('bs.partial'))) : ''"></span>
            </div>
            <div class="border border-red-200 rounded-lg p-3">
              <div class="font-medium text-red-700 mb-1">{{bs.delete}}</div>
              <label class="flex items-center gap-2 mb-2"><input type="checkbox" x-model="bs.force"> {{bs.force}}</label>
              <button @click="deleteBucket()" class="px-3 py-1.5 rounded bg-red-600 text-white">{{bs.delete}}</button>
            </div>
          </div>
          <div x-show="bsTab==='cors'" class="space-y-3 text-sm">
            <p class="text-slate-500">{{bs.cors_help}}</p>
            <template x-for="(r, i) in bs.cors" :key="i">
              <div class="border rounded-lg p-3 grid grid-cols-2 gap-2">
                <label class="col-span-2">{{cors.origins}} <input x-model="r._origins" class="w-full border rounded px-2 py-1" placeholder="https://example.com, *"></label>
                <label>{{cors.methods}} <input x-model="r._methods" class="w-full border rounded px-2 py-1" placeholder="GET, PUT"></label>
                <label>{{cors.allowed}} <input x-model="r._headers" class="w-full border rounded px-2 py-1" placeholder="*"></label>
                <label>{{cors.expose}} <input x-model="r._expose" class="w-full border rounded px-2 py-1" placeholder="ETag"></label>
                <label>Max-Age (s) <input x-model="r.max_age" class="w-full border rounded px-2 py-1" placeholder="3600"></label>
                <button @click="bs.cors.splice(i,1)" class="col-span-2 text-right text-red-600 text-xs">{{cors.remove}}</button>
              </div>
            </template>
            <div class="flex gap-3">
              <button @click="bs.cors.push({_origins:'*',_methods:'GET, PUT, POST, DELETE, HEAD',_headers:'*',_expose:'ETag',max_age:3600})" class="text-indigo-600">{{cors.allow_all}}</button>
              <button @click="bs.cors.push({_origins:'',_methods:'GET',_headers:'',_expose:'',max_age:''})" class="text-indigo-600">{{cors.empty}}</button>
            </div>
          </div>
          <div x-show="bsTab==='policy'" class="space-y-2 text-sm">
            <p class="text-slate-500">{{policy.help_html}}</p>
            <textarea x-model="bs.policy" class="w-full h-56 border rounded p-2 font-mono text-xs" placeholder='{"Version":"2012-10-17","Statement":[...]}'></textarea>
            <button @click="bs.policy = examplePolicy(bs.name)" class="text-indigo-600">{{policy.example}}</button>
          </div>
          <div class="flex justify-end gap-2 pt-2 border-t"><button @click="closeModal()" class="px-4 py-2 rounded-lg bg-slate-100">{{common.cancel}}</button><button @click="saveBucketSettings()" class="px-4 py-2 rounded-lg bg-indigo-600 text-white">{{common.save}}</button></div>
        </div>
      </template>
    </div>
  </div>

  <!-- ============ UPLOAD QUEUE ============ -->
  <div x-show="queue.length" class="fixed bottom-4 right-4 z-40 w-96 bg-white rounded-xl shadow-xl overflow-hidden text-sm">
    <div class="flex items-center px-4 py-2 bg-slate-800 text-white">
      <span class="flex-1" x-text="tr('queue.title', {done: queue.filter(q => q.status === 'ok').length, total: queue.length})"></span>
      <button @click="queue = queue.filter(q => q.status==='uploading' || q.status==='waiting')" class="text-xs text-slate-300 hover:text-white">{{queue.clear}}</button>
    </div>
    <div class="max-h-64 overflow-y-auto divide-y">
      <template x-for="q in queue" :key="q.id">
        <div class="px-4 py-2">
          <div class="flex gap-2"><span class="truncate flex-1" x-text="q.name"></span>
            <span class="text-xs" :class="q.status==='error'?'text-red-600':'text-slate-500'" x-text="q.status==='ok'?'✓':(q.status==='error'?q.error:Math.round(q.progress*100)+'%')"></span></div>
          <div class="h-1 bg-slate-100 rounded mt-1"><div class="h-1 rounded" :class="q.status==='error'?'bg-red-500':'bg-indigo-500'" :style="'width:'+(q.progress*100)+'%'"></div></div>
        </div>
      </template>
    </div>
  </div>

  <!-- ============ TOASTS ============ -->
  <div class="fixed top-4 right-4 z-[60] space-y-2">
    <template x-for="t in toasts" :key="t.id">
      <div class="px-4 py-2 rounded-lg shadow text-sm text-white" :class="t.error?'bg-red-600':'bg-slate-800'" x-text="t.msg"></div>
    </template>
  </div>
</div>

<script>
const CFG = __CFG__;
function tr(k, p) { let s = CFG.T[k] ?? k; if (p) for (const n in p) s = s.split('{' + n + '}').join(p[n]); return s; }
const API = CFG.base + '/api/';

function app() {
  return {
    ready: false, user: null, view: 'home',
    loginForm: {user: '', pass: ''}, loginError: '',
    ov: {buckets: [], endpoint: '', region: '', keys: 0, chunk: 8388608},
    bucket: '', prefix: '', search: '', folders: [], files: [], next: null, loading: false,
    layout: localStorage.getItem('s3php.layout') || 'grid', selected: [],
    modal: null, cur: null, curMeta: null, curText: '', metaForm: {ct: '', public: false, meta: [], headers: {}}, presigned: '', presignExp: '3600',
    bucketForm: {name: '', public: false}, mkdirName: '', renameFrom: '', renameTo: '',
    keys: [], keyForm: {name: '', perm: 'rw', buckets: '*'}, createdKey: null,
    bs: null, bsTab: 'geral',
    pwForm: {user: '', old: '', new: ''}, uploads: [], sys: {}, snippetTab: 'aws',
    queue: [], toasts: [], dragging: false, qid: 0,

    async init() {
      const s = await this.api('session').catch(() => ({}));
      this.user = s.user || null;
      this.ready = true;
      if (this.user) await this.afterLogin();
      window.addEventListener('popstate', () => this.fromHash());
    },
    async afterLogin() {
      await this.loadOverview();
      this.pwForm.user = this.user;
      this.fromHash();
    },
    fromHash() {
      const h = decodeURIComponent(location.hash.slice(1));
      if (h.startsWith('b/')) {
        const rest = h.slice(2); const i = rest.indexOf('/');
        const b = i < 0 ? rest : rest.slice(0, i); const p = i < 0 ? '' : rest.slice(i + 1);
        if (this.ov.buckets.some(x => x.name === b)) { this.bucket = b; this.prefix = p; this.view = 'bucket'; this.reload(); return; }
      }
      if (h === 'keys') { this.view = 'keys'; this.loadKeys(); return; }
      if (h === 'settings') { this.view = 'settings'; this.loadSettings(); return; }
    },
    setHash() {
      const h = this.view === 'bucket' ? 'b/' + this.bucket + '/' + this.prefix : this.view;
      if (decodeURIComponent(location.hash.slice(1)) !== h) history.pushState(null, '', '#' + encodeURIComponent(h).replace(/%2F/g, '/'));
    },

    async api(action, body, opts = {}) {
      const r = await fetch(API + action, {method: 'POST', headers: {'Content-Type': 'application/json', 'X-S3PHP': '1'}, body: JSON.stringify(body || {}), credentials: 'same-origin', ...opts});
      let data = {};
      try { data = await r.json(); } catch (e) {}
      if (r.status === 401 && data.code === 'login') { this.user = null; throw new Error(data.error); }
      if (!r.ok) throw new Error(data.error || tr('err.http', {status: r.status}));
      return data;
    },
    toast(msg, error = false) {
      const id = ++this.qid; this.toasts.push({id, msg, error});
      setTimeout(() => this.toasts = this.toasts.filter(t => t.id !== id), error ? 6000 : 3000);
    },
    async run(fn, okMsg) {
      try { const r = await fn(); if (okMsg) this.toast(okMsg); return r; } catch (e) { this.toast(e.message, true); throw e; }
    },

    async login() {
      this.loginError = '';
      try { const r = await this.api('login', this.loginForm); this.user = r.user; this.loginForm.pass = ''; await this.afterLogin(); }
      catch (e) { this.loginError = e.message; }
    },
    async logout() { await this.api('logout').catch(() => {}); this.user = null; location.hash = ''; },
    async loadOverview() { this.ov = await this.api('overview'); },

    // ---------- browser
    openBucket(name) { this.bucket = name; this.prefix = ''; this.search = ''; this.view = 'bucket'; this.reload(); },
    goPrefix(p) { this.prefix = p; this.search = ''; this.reload(); },
    crumbs() {
      const parts = this.prefix.split('/').filter((x, i, a) => i < a.length - 1);
      let acc = ''; return parts.map(n => { acc += n + '/'; return {name: n, prefix: acc}; });
    },
    async reload() {
      this.setHash();
      this.loading = true; this.selected = [];
      try {
        const r = await this.api('list', {bucket: this.bucket, prefix: this.prefix, search: this.search});
        this.folders = r.folders; this.files = r.files; this.next = r.next;
      } catch (e) { this.toast(e.message, true); this.folders = []; this.files = []; }
      this.loading = false;
    },
    async loadMore() {
      const r = await this.run(() => this.api('list', {bucket: this.bucket, prefix: this.prefix, search: this.search, token: this.next}));
      this.folders.push(...r.folders); this.files.push(...r.files); this.next = r.next;
    },
    setLayout(l) { this.layout = l; localStorage.setItem('s3php.layout', l); },
    toggleSel(k) { this.selected = this.selected.includes(k) ? this.selected.filter(x => x !== k) : [...this.selected, k]; },
    q(f) { return 'bucket=' + encodeURIComponent(this.bucket) + '&key=' + encodeURIComponent(f.key); },
    rawUrl(f) { return API + 'raw?' + this.q(f) + '&v=' + f.etag; },
    downloadUrl(f) { return API + 'download?' + this.q(f); },
    thumbUrl(f, s = 320) { return API + 'thumb?' + this.q(f) + '&s=' + s + '&v=' + f.etag; },
    ext(f) { const m = /\.([^.\/]+)$/.exec(f.name || f.key); return m ? m[1].toLowerCase() : ''; },
    kind(f) {
      const ct = (f.ct || '').toLowerCase(), e = this.ext(f);
      if (ct.startsWith('image/') || ['jpg','jpeg','png','gif','webp','svg','avif','bmp','ico'].includes(e)) return 'image';
      if (ct.startsWith('video/') || ['mp4','webm','mov','m4v'].includes(e)) return 'video';
      if (ct.startsWith('audio/') || ['mp3','wav','ogg','m4a','flac','aac'].includes(e)) return 'audio';
      if (ct === 'application/pdf' || e === 'pdf') return 'pdf';
      if (ct.startsWith('text/') || /json|xml|javascript|yaml|csv/.test(ct) || ['txt','md','json','xml','csv','log','js','ts','css','html','yml','yaml','ini','conf','sh','py','php','sql','env'].includes(e)) return 'text';
      return 'other';
    },
    isImage(f) { return this.kind(f) === 'image' && this.ext(f) !== 'svg'; },
    icon(f) {
      const k = this.kind(f), e = this.ext(f);
      if (k === 'image') return '🖼️'; if (k === 'video') return '🎬'; if (k === 'audio') return '🎵'; if (k === 'pdf') return '📕'; if (k === 'text') return '📄';
      if (['zip','gz','tar','rar','7z','bz2','xz'].includes(e)) return '🗜️';
      return '📦';
    },
    fmtSize(n) { if (n == null) return '—'; const u = ['B','KB','MB','GB','TB']; let i = 0; n = Number(n); while (n >= 1024 && i < u.length - 1) { n /= 1024; i++; } return (i ? n.toFixed(1) : n) + ' ' + u[i]; },
    fmtDate(ts) { return ts ? new Date(ts * 1000).toLocaleString(CFG.locale) : '—'; },

    async preview(f) {
      this.cur = f; this.curMeta = null; this.curText = ''; this.presigned = ''; this.modal = 'preview';
      if (this.kind(f) === 'text') this.api('text', {bucket: this.bucket, key: f.key}).then(r => { if (this.cur === f) this.curText = r.text + (r.truncated ? '\n\n' + tr('preview.truncated') : ''); }).catch(e => this.curText = e.message);
      try {
        const m = await this.api('head', {bucket: this.bucket, key: f.key});
        if (this.cur !== f) return;
        this.curMeta = m;
        this.metaForm = {ct: m.ct || '', public: m.acl === 'public-read', meta: Object.entries(m.meta || {}).map(([k, v]) => ({k, v})), headers: Object.assign({'cache-control': '', 'content-disposition': ''}, m.h || {})};
      } catch (e) { this.toast(e.message, true); }
    },
    neighbors() {
      const i = this.files.findIndex(x => this.cur && x.key === this.cur.key);
      return {prev: i > 0 ? this.files[i - 1] : null, next: i >= 0 && i < this.files.length - 1 ? this.files[i + 1] : null};
    },
    onKey(e) {
      if (e.key === 'Escape' && this.modal) this.closeModal();
      if (this.modal === 'preview' && !['INPUT','TEXTAREA','SELECT'].includes(document.activeElement.tagName)) {
        const n = this.neighbors();
        if (e.key === 'ArrowLeft' && n.prev) this.preview(n.prev);
        if (e.key === 'ArrowRight' && n.next) this.preview(n.next);
      }
    },
    async saveMeta() {
      const meta = {}; this.metaForm.meta.forEach(r => { if (r.k.trim()) meta[r.k.trim()] = r.v; });
      await this.run(() => this.api('meta_save', {bucket: this.bucket, key: this.cur.key, ct: this.metaForm.ct, public: this.metaForm.public, meta, headers: this.metaForm.headers}), tr('toast.meta_saved'));
      this.cur.ct = this.metaForm.ct; this.cur.public = this.metaForm.public;
    },
    async makePresign() {
      const r = await this.run(() => this.api('presign', {bucket: this.bucket, key: this.cur.key, expires: +this.presignExp}));
      this.presigned = r.url;
    },
    async copyLink(f) {
      const pub = (this.ov.buckets.find(b => b.name === this.bucket) || {}).public || f.public;
      const r = await this.run(() => this.api('presign', {bucket: this.bucket, key: f.key, expires: 604800}));
      await this.copy(pub ? r.public_url : r.url, pub ? tr('toast.public_link') : tr('toast.temp_link'));
    },
    async copy(text, msg = tr('toast.copied')) {
      try { await navigator.clipboard.writeText(text); this.toast(msg); }
      catch (e) { window.prompt(tr('prompt.copy'), text); }
    },
    downloadSelected() {
      this.selected.forEach((k, i) => setTimeout(() => { const a = document.createElement('a'); a.href = this.downloadUrl({key: k}); a.download = ''; document.body.appendChild(a); a.click(); a.remove(); }, i * 400));
    },
    async deleteKeys(keys) {
      const folders = keys.filter(k => k.endsWith('/')).length;
      const msg = keys.length === 1 ? tr(folders ? 'confirm.delete_folder' : 'confirm.delete_one', {name: keys[0]}) : tr('confirm.delete_many', {n: keys.length});
      if (!confirm(msg)) return;
      const r = await this.run(() => this.api('delete', {bucket: this.bucket, keys}));
      this.toast(tr('toast.deleted', {n: r.deleted}));
      if (this.modal === 'preview') this.closeModal();
      this.reload();
    },
    async mkdir() {
      await this.run(() => this.api('mkdir', {bucket: this.bucket, prefix: this.prefix, name: this.mkdirName}));
      this.mkdirName = ''; this.closeModal(); this.reload();
    },
    openRename(key) { this.renameFrom = key; this.renameTo = key; this.modal = 'rename'; },
    async doRename() {
      await this.run(() => this.api('rename', {bucket: this.bucket, from: this.renameFrom, to: this.renameTo}), tr('toast.moved'));
      this.closeModal(); this.reload();
    },
    openModal(m) { this.modal = m; },
    closeModal() { this.modal = null; this.cur = null; },

    // ---------- uploads
    onDrop(e) {
      this.dragging = false;
      if (this.view !== 'bucket') return;
      const items = e.dataTransfer.items;
      if (items && items.length && items[0].webkitGetAsEntry) {
        const entries = [...items].map(i => i.webkitGetAsEntry()).filter(Boolean);
        this.collectEntries(entries).then(list => this.uploadFiles(list.map(x => x.file), list.map(x => x.path)));
      } else this.uploadFiles([...e.dataTransfer.files]);
    },
    async collectEntries(entries, base = '') {
      const out = [];
      for (const en of entries) {
        if (en.isFile) out.push({file: await new Promise((res, rej) => en.file(res, rej)), path: base + en.name});
        else if (en.isDirectory) {
          const reader = en.createReader(); let batch;
          const all = [];
          do { batch = await new Promise(res => reader.readEntries(res)); all.push(...batch); } while (batch.length);
          out.push(...await this.collectEntries(all, base + en.name + '/'));
        }
      }
      return out;
    },
    uploadFiles(files, paths) {
      const bucket = this.bucket, prefix = this.prefix;
      files.forEach((file, i) => this.queue.push({id: ++this.qid, file, bucket, key: prefix + (paths ? paths[i] : file.name), name: paths ? paths[i] : file.name, progress: 0, status: 'waiting'}));
      this.pump();
    },
    async pump() {
      if (this.pumping) return; this.pumping = true;
      let item;
      while ((item = this.queue.find(q => q.status === 'waiting'))) {
        item.status = 'uploading';
        try { await this.uploadOne(item); item.status = 'ok'; item.progress = 1; }
        catch (e) { item.status = 'error'; item.error = e.message; }
        if (this.view === 'bucket' && this.bucket === item.bucket) this.reload();
      }
      this.pumping = false;
      // Hide the panel a few seconds after everything finished without errors.
      if (this.queue.every(q => q.status === 'ok')) setTimeout(() => { if (this.queue.every(q => q.status === 'ok')) this.queue = []; }, 4000);
    },
    async uploadOne(item) {
      const f = item.file;
      const {id} = await this.api('up_init', {bucket: item.bucket, key: item.key, ct: f.type});
      let chunk = this.ov.chunk || 8388608, off = 0, n = 0;
      try {
        while (off < f.size || (f.size === 0 && n === 0)) {
          const blob = f.slice(off, off + chunk);
          try { await this.putPart(id, n + 1, blob, sent => item.progress = (off + sent) / Math.max(1, f.size)); }
          catch (e) {
            if (e.status === 413 && chunk > 262144) { chunk = Math.floor(chunk / 2); continue; }
            throw e;
          }
          n++; off += blob.size;
          if (f.size === 0) break;
        }
        await this.api('up_complete', {id, parts: n});
      } catch (e) { this.api('up_abort', {id}).catch(() => {}); throw e; }
    },
    putPart(id, n, blob, onProgress) {
      return new Promise((resolve, reject) => {
        const x = new XMLHttpRequest();
        x.open('PUT', API + 'up_part?id=' + id + '&n=' + n);
        x.setRequestHeader('X-S3PHP', '1');
        x.setRequestHeader('Content-Type', 'application/octet-stream');
        x.upload.onprogress = e => onProgress(e.loaded);
        x.onload = () => {
          if (x.status >= 200 && x.status < 300) return resolve();
          let msg = 'HTTP ' + x.status; try { msg = JSON.parse(x.responseText).error || msg; } catch (e) {}
          const err = new Error(x.status === 413 ? tr('up.too_big') : msg); err.status = x.status; reject(err);
        };
        x.onerror = () => { const err = new Error(tr('up.network')); err.status = 0; reject(err); };
        x.send(blob);
      });
    },

    // ---------- buckets
    async createBucket() {
      await this.run(() => this.api('bucket_create', this.bucketForm), tr('toast.bucket_created'));
      const name = this.bucketForm.name; this.bucketForm = {name: '', public: false}; this.closeModal();
      await this.loadOverview(); this.openBucket(name);
    },
    async openBucketSettings() {
      const r = await this.run(() => this.api('bucket_get', {name: this.bucket}));
      r.cors = (r.cors || []).map(c => ({_origins: (c.origins||[]).join(', '), _methods: (c.methods||[]).join(', '), _headers: (c.headers||[]).join(', '), _expose: (c.expose||[]).join(', '), max_age: c.max_age ?? ''}));
      const exp = (r.lifecycle || []).find(l => l.enabled && l.days && !l.prefix);
      r.expire_days = exp ? exp.days : 0; r.force = false; r.stats = null;
      this.bs = r; this.bsTab = 'geral'; this.modal = 'bucketSettings';
    },
    async saveBucketSettings() {
      const split = s => String(s || '').split(',').map(x => x.trim()).filter(Boolean);
      const body = {name: this.bs.name, public: this.bs.public, policy: this.bs.policy, expire_days: this.bs.expire_days,
        cors: this.bs.cors.map(c => ({origins: split(c._origins), methods: split(c._methods), headers: split(c._headers), expose: split(c._expose), max_age: c.max_age}))};
      await this.run(() => this.api('bucket_save', body), tr('toast.settings_saved'));
      this.closeModal(); this.loadOverview();
    },
    async bucketStats() { this.bs.stats = await this.run(() => this.api('bucket_stats', {name: this.bs.name})); },
    async deleteBucket() {
      if (!confirm(tr(this.bs.force ? 'confirm.delete_bucket_all' : 'confirm.delete_bucket', {name: this.bs.name}))) return;
      await this.run(() => this.api('bucket_delete', {name: this.bs.name, force: this.bs.force}), tr('toast.bucket_deleted'));
      this.closeModal(); this.view = 'home'; this.setHash(); this.loadOverview();
    },
    examplePolicy(b) {
      return JSON.stringify({Version: '2012-10-17', Statement: [{Sid: 'PublicReadFolder', Effect: 'Allow', Principal: '*', Action: ['s3:GetObject'], Resource: ['arn:aws:s3:::' + b + '/public/*']}]}, null, 2);
    },

    // ---------- keys
    async loadKeys() { this.setHash(); this.keys = (await this.run(() => this.api('keys'))).keys.map(k => ({...k, _show: false})); },
    async createKey() {
      const r = await this.run(() => this.api('key_create', this.keyForm));
      this.createdKey = r.key; this.loadKeys(); this.loadOverview();
    },
    async updateKey(k, patch) { await this.run(() => this.api('key_update', {ak: k.ak, ...patch}), tr('toast.key_updated')); this.loadKeys(); },
    async deleteKey(k) {
      if (!confirm(tr('confirm.delete_key', {name: k.name, ak: k.ak}))) return;
      await this.run(() => this.api('key_delete', {ak: k.ak}), tr('toast.key_deleted')); this.loadKeys(); this.loadOverview();
    },

    // ---------- settings
    async loadSettings() {
      this.setHash();
      this.api('system').then(r => this.sys = r).catch(() => {});
      this.api('uploads').then(r => this.uploads = r.uploads).catch(() => {});
      if (!this.keys.length) this.api('keys').then(r => this.keys = r.keys).catch(() => {});
    },
    snippet() {
      const k = this.keys.find(k => k.active) || {ak: 'YOUR_ACCESS_KEY', sk: 'YOUR_SECRET_KEY'};
      const ep = this.ov.endpoint, rg = this.ov.region, b = (this.ov.buckets[0] || {}).name || 'my-bucket';
      switch (this.snippetTab) {
        case 'aws': return `aws configure set aws_access_key_id ${k.ak} --profile s3php\naws configure set aws_secret_access_key ${k.sk} --profile s3php\naws configure set region ${rg} --profile s3php\naws configure set s3.addressing_style path --profile s3php\n\naws --profile s3php --endpoint-url ${ep} s3 ls\naws --profile s3php --endpoint-url ${ep} s3 cp photo.jpg s3://${b}/\naws --profile s3php --endpoint-url ${ep} s3 sync ./folder s3://${b}/folder`;
        case 'rclone': return `# ~/.config/rclone/rclone.conf\n[s3php]\ntype = s3\nprovider = Other\naccess_key_id = ${k.ak}\nsecret_access_key = ${k.sk}\nregion = ${rg}\nendpoint = ${ep}\nforce_path_style = true\n\n# ${tr('snip.usage')}\nrclone ls s3php:${b}\nrclone copy ./folder s3php:${b}/folder`;
        case 'python': return `import boto3\nfrom botocore.config import Config\n\ns3 = boto3.client(\n    "s3",\n    endpoint_url="${ep}",\n    aws_access_key_id="${k.ak}",\n    aws_secret_access_key="${k.sk}",\n    region_name="${rg}",\n    config=Config(s3={"addressing_style": "path"}),\n)\ns3.upload_file("photo.jpg", "${b}", "photo.jpg")\nprint(s3.list_objects_v2(Bucket="${b}").get("Contents", []))`;
        case 'js': return `import { S3Client, PutObjectCommand } from "@aws-sdk/client-s3";\n\nconst s3 = new S3Client({\n  endpoint: "${ep}",\n  region: "${rg}",\n  forcePathStyle: true,\n  requestChecksumCalculation: "WHEN_REQUIRED", // ${tr('snip.fpm')}\n  credentials: { accessKeyId: "${k.ak}", secretAccessKey: "${k.sk}" },\n});\nawait s3.send(new PutObjectCommand({ Bucket: "${b}", Key: "hello.txt", Body: "Hello!" }));`;
        case 'php': return `$s3 = new Aws\\S3\\S3Client([\n    'version' => 'latest',\n    'region' => '${rg}',\n    'endpoint' => '${ep}',\n    'use_path_style_endpoint' => true,\n    'credentials' => ['key' => '${k.ak}', 'secret' => '${k.sk}'],\n]);\n$s3->putObject(['Bucket' => '${b}', 'Key' => 'hello.txt', 'Body' => 'Hello!']);`;
      }
    },
    async changePassword() {
      await this.run(() => this.api('password', this.pwForm), tr('toast.pw_changed'));
      this.user = this.pwForm.user || this.user; this.pwForm.old = ''; this.pwForm.new = '';
    },
    async runGc() {
      const r = await this.run(() => this.api('gc'));
      this.toast(r.busy ? tr('toast.gc_busy') : tr('toast.gc_done', {tmp: r.tmp, mp: r.multipart, exp: r.expired, th: r.thumbs}));
      this.loadSettings();
    },
    async abortUpload(u) {
      await this.run(() => this.api('up_abort', {id: u.id}), tr('toast.upload_cancelled')); this.loadSettings();
    },
  };
}
</script>
</body>
</html>
HTML;
}
