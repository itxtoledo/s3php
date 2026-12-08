<?php
/*
 * S3PHP - S3-compatible object storage in one PHP file. Built 2026-12-08 13:54 UTC.
 * Upload index.php and .htaccess to any PHP 8.1+ host and open it in a browser.
 */

/* ===== 00_i18n.php ===== */
/*
 * Translations for the admin panel and the setup wizard (the S3 API itself always answers in English).
 *
 * Language: the s3php_lang cookie, else the browser's Accept-Language, else English.
 * Static HTML uses {{key}} placeholders, replaced on the server by i18n_html(); keys ending
 * in _html are trusted markup, everything else is escaped. JavaScript uses tr(key, params)
 * with the dictionary of the current language. Parameters are written as {name}.
 *
 * Dictionary format, one entry per line:  key | English | Português | Español | Русский | 中文
 */

const S3PHP_LANGS = ['en' => 'English', 'pt' => 'Português', 'es' => 'Español', 'ru' => 'Русский', 'zh' => '中文'];
const S3PHP_LOCALES = ['en' => 'en-US', 'pt' => 'pt-BR', 'es' => 'es-ES', 'ru' => 'ru-RU', 'zh' => 'zh-CN'];

function ui_lang(): string
{
    static $lang = null;
    if ($lang !== null) return $lang;
    $c = (string)($_COOKIE['s3php_lang'] ?? '');
    if (isset(S3PHP_LANGS[$c])) return $lang = $c;
    foreach (explode(',', (string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')) as $part) {
        $code = strtolower(substr(trim($part), 0, 2));
        if (isset(S3PHP_LANGS[$code])) return $lang = $code;
    }
    return $lang = 'en';
}

/** key => [en, pt, es, ru, zh] */
function i18n_dict(): array
{
    static $dict = null;
    if ($dict !== null) return $dict;
    $dict = [];
    foreach (explode("\n", i18n_source()) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        $cols = explode(' | ', $line);
        $dict[array_shift($cols)] = $cols;
    }
    return $dict;
}

/** Strings of the current language, for the browser. */
function i18n_strings(): array
{
    $i = array_search(ui_lang(), array_keys(S3PHP_LANGS), true);
    $out = [];
    foreach (i18n_dict() as $k => $cols) $out[$k] = $cols[$i] ?? $cols[0];
    return $out;
}

function t(string $key, array $params = []): string
{
    $cols = i18n_dict()[$key] ?? null;
    if ($cols === null) return $key;
    $i = array_search(ui_lang(), array_keys(S3PHP_LANGS), true);
    $s = $cols[$i] ?? $cols[0];
    if ($params) {
        $map = [];
        foreach ($params as $k => $v) $map['{' . $k . '}'] = (string)$v;
        $s = strtr($s, $map);
    }
    return $s;
}

/** Replaces {{key}} in a page. */
function i18n_html(string $html): string
{
    return preg_replace_callback('/\{\{([a-z0-9_.]+)\}\}/', fn($m) => str_ends_with($m[1], '_html') ? t($m[1]) : h(t($m[1])), $html);
}

/** Language picker: stores the choice in a cookie and reloads the page. */
function i18n_select(string $class): string
{
    $o = '';
    foreach (S3PHP_LANGS as $code => $name) $o .= '<option value="' . $code . '"' . ($code === ui_lang() ? ' selected' : '') . '>' . h($name) . '</option>';
    return '<select aria-label="' . h(t('lang.label')) . '" title="' . h(t('lang.label')) . '" class="' . h($class) . '"'
        . ' onchange="document.cookie=\'s3php_lang=\'+this.value+\';path=/;max-age=31536000;samesite=lax\';location.reload()">' . $o . '</select>';
}

function i18n_source(): string
{
    return <<<'TXT'
lang.label | Language | Idioma | Idioma | Язык | 语言

# ---------- admin panel
app.subtitle | Admin panel | Painel de administração | Panel de administración | Панель администратора | 管理面板
login.user | Username | Usuário | Usuario | Имя пользователя | 用户名
login.pass | Password | Senha | Contraseña | Пароль | 密码
login.submit | Sign in | Entrar | Iniciar sesión | Войти | 登录
nav.buckets | Buckets | Buckets | Buckets | Бакеты | 存储桶
nav.new | + New | + Novo | + Nuevo | + Создать | + 新建
nav.no_buckets | No buckets yet. | Nenhum bucket ainda. | Aún no hay buckets. | Бакетов пока нет. | 还没有存储桶。
nav.logout | Sign out | Sair | Cerrar sesión | Выйти | 退出登录
nav.settings | Settings | Configurações | Configuración | Настройки | 设置
common.public_read | Public read | Leitura pública | Lectura pública | Публичное чтение | 公开读取
common.public_badge | public | público | público | публичный | 公开
common.download | Download | Baixar | Descargar | Скачать | 下载
common.delete | Delete | Excluir | Eliminar | Удалить | 删除
common.rename | Rename | Renomear | Renombrar | Переименовать | 重命名
common.rename_move | Rename/move | Renomear/mover | Renombrar/mover | Переименовать/переместить | 重命名/移动
common.copy | Copy | Copiar | Copiar | Копировать | 复制
common.copy_link | Copy link | Copiar link | Copiar enlace | Копировать ссылку | 复制链接
common.loading | Loading… | Carregando… | Cargando… | Загрузка… | 加载中…
common.save | Save | Salvar | Guardar | Сохранить | 保存
common.cancel | Cancel | Cancelar | Cancelar | Отмена | 取消
common.create | Create | Criar | Crear | Создать | 创建
common.close | Close | Fechar | Cerrar | Закрыть | 关闭
common.none | None. | Nenhum. | Ninguno. | Нет. | 无。
common.name_ph | name | nome | nombre | имя | 名称
common.value_ph | value | valor | valor | значение | 值
disk.free | Free: {free} | Livre: {free} | Libre: {free} | Свободно: {free} | 可用：{free}
disk.free_of | Free: {free} of {total} | Livre: {free} de {total} | Libre: {free} de {total} | Свободно: {free} из {total} | 可用：{free}，共 {total}
home.welcome | Welcome | Bem-vindo | Bienvenido | Добро пожаловать | 欢迎
home.pick | Pick a bucket on the left or create a new one. | Escolha um bucket à esquerda ou crie um novo. | Elige un bucket a la izquierda o crea uno nuevo. | Выберите бакет слева или создайте новый. | 从左侧选择一个存储桶，或新建一个。
home.free | Free space | Espaço livre | Espacio libre | Свободное место | 可用空间
home.endpoint | S3 endpoint | Endpoint S3 | Endpoint S3 | Адрес S3 (endpoint) | S3 端点
home.region | Region | Região | Región | Регион | 区域
home.path_style | path-style addressing | endereçamento por caminho (path-style) | direccionamiento por ruta (path-style) | адресация по пути (path-style) | 路径式寻址（path-style）
home.examples | Connection examples | Exemplos de conexão | Ejemplos de conexión | Примеры подключения | 连接示例
bucket.configure | Configure | Configurar | Configurar | Настроить | 配置
bucket.filter | Filter by prefix… | Filtrar por prefixo… | Filtrar por prefijo… | Фильтр по префиксу… | 按前缀筛选…
bucket.grid | Grid | Grade | Cuadrícula | Сетка | 网格
bucket.list | List | Lista | Lista | Список | 列表
bucket.refresh | Refresh | Atualizar | Actualizar | Обновить | 刷新
bucket.new_folder | New folder | Nova pasta | Nueva carpeta | Новая папка | 新建文件夹
bucket.upload | Upload | Enviar | Subir | Загрузить | 上传
bucket.selected | {n} selected | {n} selecionado(s) | {n} seleccionado(s) | Выбрано: {n} | 已选择 {n} 项
bucket.clear_sel | Clear selection | Limpar seleção | Borrar selección | Снять выделение | 取消选择
bucket.empty_html | Empty folder. Drag files here or click <b>Upload</b>. | Pasta vazia. Arraste arquivos para cá ou clique em <b>Enviar</b>. | Carpeta vacía. Arrastra archivos aquí o haz clic en <b>Subir</b>. | Папка пуста. Перетащите сюда файлы или нажмите <b>Загрузить</b>. | 文件夹为空。将文件拖到这里，或点击<b>上传</b>。
bucket.load_more | Load more | Carregar mais | Cargar más | Загрузить ещё | 加载更多
col.name | Name | Nome | Nombre | Имя | 名称
col.size | Size | Tamanho | Tamaño | Размер | 大小
col.modified | Modified | Modificado | Modificado | Изменён | 修改时间
col.perm | Permission | Permissão | Permiso | Права | 权限
col.buckets | Buckets | Buckets | Buckets | Бакеты | 存储桶
col.active | Active | Ativa | Activa | Активен | 启用
col.key | Key | Chave | Clave | Ключ | 对象键
keys.title | API keys | Chaves de API | Claves de API | API-ключи | API 密钥
keys.new | + New key | + Nova chave | + Nueva clave | + Новый ключ | + 新建密钥
keys.help_html | Use the <b>Access Key</b> and <b>Secret</b> in any S3 client (AWS CLI, rclone, SDKs). To limit a key to some buckets, list their names separated by commas (<code>*</code> works as a wildcard, e.g. <code>photos-*</code>). | Use o <b>Access Key</b> e o <b>Secret</b> em qualquer cliente S3 (AWS CLI, rclone, SDKs). Restrinja por bucket com nomes separados por vírgula (aceita <code>*</code> como curinga, ex.: <code>fotos-*</code>). | Usa la <b>Access Key</b> y el <b>Secret</b> en cualquier cliente S3 (AWS CLI, rclone, SDKs). Para limitar una clave a ciertos buckets, escribe sus nombres separados por comas (<code>*</code> funciona como comodín, p. ej. <code>fotos-*</code>). | Используйте <b>Access Key</b> и <b>Secret</b> в любом S3-клиенте (AWS CLI, rclone, SDK). Чтобы ограничить ключ отдельными бакетами, перечислите их через запятую (<code>*</code> — подстановочный знак, например <code>photos-*</code>). | 在任何 S3 客户端（AWS CLI、rclone、SDK）中使用 <b>Access Key</b> 和 <b>Secret</b>。如需将密钥限制在部分存储桶，请用逗号分隔填写桶名（支持通配符 <code>*</code>，例如 <code>photos-*</code>）。
keys.show | show | mostrar | mostrar | показать | 显示
keys.hide | hide | ocultar | ocultar | скрыть | 隐藏
keys.none | No keys. Create one to use the API. | Nenhuma chave. Crie uma para usar a API. | No hay claves. Crea una para usar la API. | Ключей нет. Создайте ключ, чтобы пользоваться API. | 没有密钥。创建一个即可使用 API。
perm.rw | Read & write | Leitura e escrita | Lectura y escritura | Чтение и запись | 读写
perm.ro | Read only | Somente leitura | Solo lectura | Только чтение | 只读
settings.connect | How to connect | Como conectar | Cómo conectarse | Как подключиться | 如何连接
settings.admin_account | Admin account | Conta do administrador | Cuenta de administrador | Учётная запись администратора | 管理员账户
settings.cur_pass | Current password | Senha atual | Contraseña actual | Текущий пароль | 当前密码
settings.new_pass | New password (min. 8) | Nova senha (mín. 8) | Nueva contraseña (mín. 8) | Новый пароль (мин. 8) | 新密码（至少 8 位）
settings.maint | Maintenance | Manutenção | Mantenimiento | Обслуживание | 维护
settings.run_gc | Run cleanup now | Executar limpeza agora | Ejecutar limpieza ahora | Запустить очистку | 立即清理
settings.gc_help | Cleanup also runs on its own from time to time: it deletes temporary files, abandoned multipart uploads (older than 7 days), old thumbnails and objects expired by lifecycle rules. | A limpeza roda sozinha de vez em quando: apaga temporários, envios multipart abandonados (mais de 7 dias), miniaturas antigas e objetos expirados pelas regras de ciclo de vida. | La limpieza también se ejecuta sola de vez en cuando: borra archivos temporales, subidas multipart abandonadas (más de 7 días), miniaturas antiguas y objetos caducados por las reglas de ciclo de vida. | Очистка также периодически запускается сама: удаляет временные файлы, брошенные multipart-загрузки (старше 7 дней), старые миниатюры и объекты, срок которых истёк по правилам жизненного цикла. | 清理也会不定期自动运行：删除临时文件、废弃的分段上传（超过 7 天）、旧缩略图，以及按生命周期规则过期的对象。
settings.pending | Pending multipart uploads | Envios multipart pendentes | Subidas multipart pendientes | Незавершённые multipart-загрузки | 未完成的分段上传
settings.parts | {n} parts · {size} | {n} partes · {size} | {n} partes · {size} | частей: {n} · {size} | {n} 个分段 · {size}
sys.title | System | Sistema | Sistema | Система | 系统
sys.version | Version | Versão | Versión | Версия | 版本
sys.server | Server | Servidor | Servidor | Сервер | 服务器
sys.data_dir | Data folder | Pasta de dados | Carpeta de datos | Папка данных | 数据文件夹
sys.upload_max | upload_max_filesize (form POST only) | upload_max_filesize (só POST de formulário) | upload_max_filesize (solo POST de formulario) | upload_max_filesize (только для POST-форм) | upload_max_filesize（仅限表单 POST）
sys.thumbs | Thumbnails (GD) | Miniaturas (GD) | Miniaturas (GD) | Миниатюры (GD) | 缩略图（GD）
sys.yes_webp | yes (WebP) | sim (WebP) | sí (WebP) | да (WebP) | 是（WebP）
sys.yes_jpeg | yes (JPEG) | sim (JPEG) | sí (JPEG) | да (JPEG) | 是（JPEG）
sys.unavailable | not available | não disponível | no disponible | недоступно | 不可用
sys.disk | Disk | Disco | Disco | Диск | 磁盘
sys.disk_free | {free} free of {total} | {free} livres de {total} | {free} libres de {total} | свободно {free} из {total} | 可用 {free}，共 {total}
sys.errors | Recent errors | Últimos erros | Errores recientes | Последние ошибки | 最近的错误
drop.to | Drop to upload to | Solte para enviar em | Suelta para subir a | Отпустите, чтобы загрузить в | 松开以上传到
preview.none | No preview for this file type. | Sem pré-visualização para este tipo. | No hay vista previa para este tipo de archivo. | Предпросмотр для этого типа файлов недоступен. | 此文件类型无法预览。
preview.open_full | Open full size | Abrir inteiro | Abrir completo | Открыть целиком | 打开原文件
preview.truncated | … (showing the first 256 KB) | … (mostrando os primeiros 256 KB) | … (mostrando los primeros 256 KB) | … (показаны первые 256 КБ) | …（仅显示前 256 KB）
meta.title | Metadata | Metadados | Metadatos | Метаданные | 元数据
meta.cache_ph | e.g. public, max-age=86400 | ex.: public, max-age=86400 | p. ej. public, max-age=86400 | например, public, max-age=86400 | 例如 public, max-age=86400
meta.public | Public read (public-read ACL) | Leitura pública (ACL public-read) | Lectura pública (ACL public-read) | Публичное чтение (ACL public-read) | 公开读取（public-read ACL）
meta.add | + add | + adicionar | + añadir | + добавить | + 添加
meta.save | Save metadata | Salvar metadados | Guardar metadatos | Сохранить метаданные | 保存元数据
presign.title | Temporary link (presigned) | Link temporário (pré-assinado) | Enlace temporal (prefirmado) | Временная ссылка (presigned) | 临时链接（预签名）
presign.15m | 15 minutes | 15 minutos | 15 minutos | 15 минут | 15 分钟
presign.1h | 1 hour | 1 hora | 1 hora | 1 час | 1 小时
presign.1d | 1 day | 1 dia | 1 día | 1 день | 1 天
presign.7d | 7 days | 7 dias | 7 días | 7 дней | 7 天
presign.make | Generate | Gerar | Generar | Создать | 生成
newbucket.title | New bucket | Novo bucket | Nuevo bucket | Новый бакет | 新建存储桶
newbucket.ph | bucket-name | nome-do-bucket | nombre-del-bucket | bucket-name | bucket-name
newbucket.rules | 3 to 63 characters: lowercase letters, numbers, hyphens and dots. | 3 a 63 caracteres: letras minúsculas, números, hífen e ponto. | De 3 a 63 caracteres: letras minúsculas, números, guiones y puntos. | От 3 до 63 символов: строчные латинские буквы, цифры, дефис и точка. | 3 到 63 个字符：小写字母、数字、连字符和点。
newbucket.public | Public read (anyone can download and list without a key) | Leitura pública (qualquer um pode baixar e listar sem chave) | Lectura pública (cualquiera puede descargar y listar sin clave) | Публичное чтение (кто угодно может скачивать файлы и смотреть список без ключа) | 公开读取（任何人无需密钥即可下载和列出）
rename.title | Rename / move | Renomear / mover | Renombrar / mover | Переименовать / переместить | 重命名 / 移动
rename.help | Full path inside the bucket. Use "/" to move to another folder. | Caminho completo dentro do bucket. Use "/" para mover para outra pasta. | Ruta completa dentro del bucket. Usa "/" para mover a otra carpeta. | Полный путь внутри бакета. Используйте «/», чтобы переместить в другую папку. | 存储桶内的完整路径。使用 “/” 可移动到其他文件夹。
newkey.title | New API key | Nova chave de API | Nueva clave de API | Новый API-ключ | 新建 API 密钥
newkey.name_ph | Name (e.g. server-backup) | Nome (ex.: backup-servidor) | Nombre (p. ej. backup-servidor) | Название (например, server-backup) | 名称（例如 server-backup）
newkey.buckets_ph | Allowed buckets (* = all) | Buckets permitidos (* = todos) | Buckets permitidos (* = todos) | Разрешённые бакеты (* = все) | 允许的存储桶（* = 全部）
newkey.created | Key created ✅ | Chave criada ✅ | Clave creada ✅ | Ключ создан ✅ | 密钥已创建 ✅
bs.general | General | Geral | General | Общие | 常规
bs.policy | Policy | Política | Política | Политика | 策略
bs.public_help | Anyone can download and list the files without a key, at | Qualquer pessoa pode baixar e listar os arquivos sem chave, pela URL | Cualquiera puede descargar y listar los archivos sin clave, en la URL | Любой может скачивать и просматривать файлы без ключа по адресу | 任何人都可以无需密钥下载和列出文件，地址为
bs.file | file | arquivo | archivo | file | file
bs.expire | Automatically delete objects after | Apagar objetos automaticamente após | Eliminar objetos automáticamente después de | Автоматически удалять объекты через | 自动删除对象，保留时长
bs.days | days (0 = never) | dias (0 = nunca) | días (0 = nunca) | дн. (0 = никогда) | 天（0 = 永不）
bs.calc | Calculate usage | Calcular uso | Calcular uso | Посчитать объём | 计算用量
bs.stats | {count} objects · {size} | {count} objetos · {size} | {count} objetos · {size} | объектов: {count} · {size} | {count} 个对象 · {size}
bs.partial | (partial) | (parcial) | (parcial) | (частично) | （部分）
bs.delete | Delete bucket | Excluir bucket | Eliminar bucket | Удалить бакет | 删除存储桶
bs.force | Also delete all the files inside it | Apagar também todos os arquivos dentro dele | Eliminar también todos los archivos que contiene | Удалить также все файлы внутри | 同时删除其中的所有文件
bs.cors_help | Needed to access the bucket straight from a browser (fetch, uploads with presigned URLs, etc.). | Necessário para acessar o bucket direto do navegador (fetch, upload com URL pré-assinada etc.). | Necesario para acceder al bucket directamente desde el navegador (fetch, subidas con URL prefirmada, etc.). | Нужно для доступа к бакету прямо из браузера (fetch, загрузка по presigned-ссылке и т. п.). | 从浏览器直接访问存储桶时需要（fetch、使用预签名 URL 上传等）。
cors.origins | Origins | Origens | Orígenes | Источники (origins) | 来源
cors.methods | Methods | Métodos | Métodos | Методы | 方法
cors.allowed | Allowed headers | Cabeçalhos permitidos | Cabeceras permitidas | Разрешённые заголовки | 允许的标头
cors.expose | Exposed headers | Cabeçalhos expostos | Cabeceras expuestas | Открытые заголовки | 公开的标头
cors.remove | remove rule | remover regra | eliminar regla | удалить правило | 删除规则
cors.allow_all | + Rule that allows everything | + Regra que permite tudo | + Regla que permite todo | + Правило «разрешить всё» | + 允许全部的规则
cors.empty | + Empty rule | + Regra vazia | + Regla vacía | + Пустое правило | + 空规则
policy.help_html | Bucket policy in AWS format (only anonymous access is evaluated, with <code>Principal: "*"</code>). E.g. allow reading only <code>public/*</code>. | Política de bucket no formato da AWS (só é avaliado o acesso anônimo, com <code>Principal: "*"</code>). Ex.: liberar leitura só de <code>public/*</code>. | Política de bucket en formato de AWS (solo se evalúa el acceso anónimo, con <code>Principal: "*"</code>). P. ej.: permitir leer solo <code>public/*</code>. | Политика бакета в формате AWS (учитывается только анонимный доступ, <code>Principal: "*"</code>). Например, разрешить чтение только из <code>public/*</code>. | AWS 格式的存储桶策略（仅评估匿名访问，即 <code>Principal: "*"</code>）。例如：只允许读取 <code>public/*</code>。
policy.example | Insert example | Inserir exemplo | Insertar ejemplo | Вставить пример | 插入示例
queue.title | Uploads ({done}/{total}) | Envios ({done}/{total}) | Subidas ({done}/{total}) | Загрузки ({done}/{total}) | 上传（{done}/{total}）
queue.clear | clear finished | limpar concluídos | borrar terminados | убрать завершённые | 清除已完成
err.http | HTTP error {status} | Erro HTTP {status} | Error HTTP {status} | Ошибка HTTP {status} | HTTP 错误 {status}
err.generic | Error | Erro | Error | Ошибка | 错误
toast.meta_saved | Metadata saved | Metadados salvos | Metadatos guardados | Метаданные сохранены | 元数据已保存
toast.public_link | Public link copied | Link público copiado | Enlace público copiado | Публичная ссылка скопирована | 公开链接已复制
toast.temp_link | Temporary link (7 days) copied | Link temporário (7 dias) copiado | Enlace temporal (7 días) copiado | Временная ссылка (7 дней) скопирована | 临时链接（7 天）已复制
toast.copied | Copied | Copiado | Copiado | Скопировано | 已复制
prompt.copy | Copy: | Copie: | Copia: | Скопируйте: | 请复制：
confirm.delete_one | Delete "{name}"? | Excluir "{name}"? | ¿Eliminar "{name}"? | Удалить «{name}»? | 删除“{name}”？
confirm.delete_folder | Delete "{name}" and everything inside the folder? | Excluir "{name}" e todo o conteúdo da pasta? | ¿Eliminar "{name}" y todo el contenido de la carpeta? | Удалить «{name}» и всё содержимое папки? | 删除“{name}”及该文件夹中的所有内容？
confirm.delete_many | Delete {n} items? | Excluir {n} itens? | ¿Eliminar {n} elementos? | Удалить выбранные элементы ({n})? | 删除 {n} 项？
toast.deleted | {n} object(s) deleted | {n} objeto(s) excluído(s) | {n} objeto(s) eliminado(s) | Удалено объектов: {n} | 已删除 {n} 个对象
toast.moved | Moved | Movido | Movido | Перемещено | 已移动
up.too_big | Part too large for the server | Parte grande demais para o servidor | Parte demasiado grande para el servidor | Часть слишком велика для сервера | 分段对服务器来说太大
up.network | Network error | Falha de rede | Error de red | Ошибка сети | 网络错误
toast.bucket_created | Bucket created | Bucket criado | Bucket creado | Бакет создан | 存储桶已创建
toast.settings_saved | Settings saved | Configurações salvas | Configuración guardada | Настройки сохранены | 设置已保存
confirm.delete_bucket | Delete bucket "{name}"? This can't be undone. | Excluir o bucket "{name}"? Não dá para desfazer. | ¿Eliminar el bucket "{name}"? No se puede deshacer. | Удалить бакет «{name}»? Это нельзя отменить. | 删除存储桶“{name}”？此操作无法撤销。
confirm.delete_bucket_all | Delete bucket "{name}" AND ALL ITS FILES? This can't be undone. | Excluir o bucket "{name}" E TODOS OS ARQUIVOS? Não dá para desfazer. | ¿Eliminar el bucket "{name}" Y TODOS SUS ARCHIVOS? No se puede deshacer. | Удалить бакет «{name}» И ВСЕ ЕГО ФАЙЛЫ? Это нельзя отменить. | 删除存储桶“{name}”及其中所有文件？此操作无法撤销。
toast.bucket_deleted | Bucket deleted | Bucket excluído | Bucket eliminado | Бакет удалён | 存储桶已删除
toast.key_updated | Key updated | Chave atualizada | Clave actualizada | Ключ обновлён | 密钥已更新
confirm.delete_key | Delete key "{name}" ({ak})? Clients using it will stop working. | Excluir a chave "{name}" ({ak})? Clientes usando ela vão parar de funcionar. | ¿Eliminar la clave "{name}" ({ak})? Los clientes que la usan dejarán de funcionar. | Удалить ключ «{name}» ({ak})? Клиенты, которые его используют, перестанут работать. | 删除密钥“{name}”（{ak}）？使用它的客户端将无法工作。
toast.key_deleted | Key deleted | Chave excluída | Clave eliminada | Ключ удалён | 密钥已删除
toast.pw_changed | Password changed | Senha alterada | Contraseña cambiada | Пароль изменён | 密码已修改
toast.gc_busy | A cleanup is already running | Já existe uma limpeza em andamento | Ya hay una limpieza en curso | Очистка уже выполняется | 已有清理任务在运行
toast.gc_done | Cleanup: {tmp} temporary files, {mp} multipart uploads, {exp} expired objects, {th} thumbnails | Limpeza: {tmp} temporários, {mp} multipart, {exp} expirados, {th} miniaturas | Limpieza: {tmp} temporales, {mp} multipart, {exp} caducados, {th} miniaturas | Очистка: временных файлов {tmp}, multipart-загрузок {mp}, истёкших объектов {exp}, миниатюр {th} | 清理完成：临时文件 {tmp} 个，分段上传 {mp} 个，过期对象 {exp} 个，缩略图 {th} 个
toast.upload_cancelled | Upload cancelled | Envio cancelado | Subida cancelada | Загрузка отменена | 上传已取消
snip.fpm | needed on PHP-FPM hosts | necessário em hospedagens com PHP-FPM | necesario en hostings con PHP-FPM | нужно на хостингах с PHP-FPM | PHP-FPM 主机上需要
snip.usage | usage | uso | uso | использование | 用法

# ---------- admin API errors
err.too_many | Too many attempts. Wait 10 minutes. | Muitas tentativas. Aguarde 10 minutos. | Demasiados intentos. Espera 10 minutos. | Слишком много попыток. Подождите 10 минут. | 尝试次数过多，请等待 10 分钟。
err.bad_login | Wrong username or password | Usuário ou senha inválidos | Usuario o contraseña incorrectos | Неверное имя пользователя или пароль | 用户名或密码错误
err.session | Your session expired. Sign in again. | Sessão expirada. Entre novamente. | La sesión ha caducado. Inicia sesión de nuevo. | Сессия истекла. Войдите снова. | 会话已过期，请重新登录。
err.unknown_action | Unknown action | Ação desconhecida | Acción desconocida | Неизвестное действие | 未知操作
err.bucket_name | Invalid name. | Nome inválido. | Nombre no válido. | Недопустимое имя. | 名称无效。
err.cors_rule | Each CORS rule needs at least one origin and one method | Cada regra CORS precisa de ao menos uma origem e um método | Cada regla CORS necesita al menos un origen y un método | В каждом правиле CORS должен быть хотя бы один источник и один метод | 每条 CORS 规则至少需要一个来源和一个方法
err.policy_json | The policy must be valid JSON with a "Statement" | A política precisa ser um JSON válido com "Statement" | La política debe ser un JSON válido con "Statement" | Политика должна быть корректным JSON с полем "Statement" | 策略必须是包含 "Statement" 的有效 JSON
err.not_found | Not found: {key} | Não encontrado: {key} | No encontrado: {key} | Не найдено: {key} | 未找到：{key}
err.exists | Already exists: {key} | Já existe: {key} | Ya existe: {key} | Уже существует: {key} | 已存在：{key}
err.move_failed | Could not move | Não foi possível mover | No se pudo mover | Не удалось переместить | 无法移动
err.move_into_self | A folder can't be moved into itself | Não é possível mover uma pasta para dentro dela mesma | No se puede mover una carpeta dentro de sí misma | Нельзя переместить папку внутрь самой себя | 不能将文件夹移动到其自身内部
err.part_missing | Part {n} not found | Parte {n} não encontrada | Parte {n} no encontrada | Часть {n} не найдена | 未找到分段 {n}
err.key_not_found | Key not found | Chave não encontrada | Clave no encontrada | Ключ не найден | 未找到密钥
err.wrong_pass | The current password is wrong | Senha atual incorreta | La contraseña actual es incorrecta | Неверный текущий пароль | 当前密码不正确
err.pass_min | The password needs at least 8 characters. | A senha precisa ter pelo menos 8 caracteres. | La contraseña debe tener al menos 8 caracteres. | Пароль должен содержать не менее 8 символов. | 密码至少需要 8 个字符。

# ---------- setup wizard
setup.title | Setup | Instalação | Instalación | Установка | 安装
setup.intro | Turn this web host into an S3-compatible API. This wizard only shows up once. | Transforme esta hospedagem numa API compatível com S3. Este assistente aparece só uma vez. | Convierte este hosting en una API compatible con S3. Este asistente aparece solo una vez. | Превратите этот хостинг в S3-совместимый API. Этот мастер показывается только один раз. | 将这台主机变成兼容 S3 的 API。此向导只会出现一次。
setup.step1 | 1. Server check | 1. Verificação do servidor | 1. Comprobación del servidor | 1. Проверка сервера | 1. 服务器检查
setup.step2 | 2. Configuration | 2. Configuração | 2. Configuración | 2. Настройка | 2. 配置
setup.data_dir_help_html | Where the files are kept. Preferably <b>outside</b> the public folder (public_html). If it is inside, it gets protected by .htaccess. | Onde os arquivos ficam. De preferência <b>fora</b> da pasta pública (public_html). Se ficar dentro, ela é protegida por .htaccess. | Dónde se guardan los archivos. Preferiblemente <b>fuera</b> de la carpeta pública (public_html). Si queda dentro, se protege con .htaccess. | Где хранятся файлы. Лучше <b>вне</b> публичной папки (public_html). Если папка внутри, она защищается через .htaccess. | 文件的存放位置。最好放在公共目录（public_html）<b>之外</b>。如果放在里面，会由 .htaccess 保护。
setup.user | Panel username | Usuário do painel | Usuario del panel | Имя пользователя панели | 面板用户名
setup.pass | Panel password | Senha do painel | Contraseña del panel | Пароль панели | 面板密码
setup.pass_ph | at least 8 characters | mínimo 8 caracteres | mínimo 8 caracteres | не менее 8 символов | 至少 8 个字符
setup.region_help | Just a label: clients must use the same one. "us-east-1" is the default in almost all of them. | Só um rótulo: os clientes precisam usar a mesma. "us-east-1" é o padrão de quase todos. | Solo es una etiqueta: los clientes deben usar la misma. "us-east-1" es la predeterminada en casi todos. | Это просто метка: клиенты должны указывать тот же регион. «us-east-1» используется по умолчанию почти везде. | 只是一个标签：客户端必须使用相同的区域。几乎所有客户端默认都是 “us-east-1”。
setup.install | Install | Instalar | Instalar | Установить | 安装
setup.installing | Installing… | Instalando… | Instalando… | Установка… | 正在安装…
setup.unknown | unknown | desconhecido | desconocido | неизвестно | 未知
chk.php | PHP 8.1 or newer | PHP 8.1 ou mais novo | PHP 8.1 o posterior | PHP 8.1 или новее | PHP 8.1 或更高版本
chk.php_cur | Current version: {v} | Versão atual: {v} | Versión actual: {v} | Текущая версия: {v} | 当前版本：{v}
chk.ext | {ext} extension | Extensão {ext} | Extensión {ext} | Расширение {ext} | {ext} 扩展
chk.optional | Optional | Opcional | Opcional | Необязательно | 可选
chk.gd | GD extension (panel thumbnails) | Extensão GD (miniaturas no painel) | Extensión GD (miniaturas en el panel) | Расширение GD (миниатюры в панели) | GD 扩展（面板缩略图）
chk.gd_note | Optional: without it the panel shows icons instead of thumbnails | Opcional: sem ela o painel mostra ícones no lugar das miniaturas | Opcional: sin ella el panel muestra iconos en lugar de miniaturas | Необязательно: без него панель показывает значки вместо миниатюр | 可选：没有它，面板会显示图标而不是缩略图
chk.writable | Script folder is writable (to create config.php) | Pasta do script gravável (para criar config.php) | Carpeta del script con permiso de escritura (para crear config.php) | Папка скрипта доступна для записи (для config.php) | 脚本目录可写（用于创建 config.php）
chk.time_limit | set_time_limit allowed | set_time_limit liberado | set_time_limit permitido | set_time_limit разрешён | 允许 set_time_limit
chk.time_limit_note | Large uploads and downloads may be cut off after {s}s | Uploads e downloads grandes podem ser interrompidos em {s}s | Las subidas y descargas grandes pueden cortarse a los {s} s | Большие загрузки и скачивания могут прерваться через {s} с | 大文件上传和下载可能在 {s} 秒后中断
chk.memory_note | {v} (the server uses constant memory; 64M is enough) | {v} (o servidor usa memória constante; 64M bastam) | {v} (el servidor usa memoria constante; 64M bastan) | {v} (сервер расходует постоянный объём памяти; 64M достаточно) | {v}（服务器内存占用恒定；64M 足够）
chk.disk | Free disk space | Espaço livre em disco | Espacio libre en disco | Свободное место на диске | 可用磁盘空间
err.installed | Already installed. | Já instalado. | Ya está instalado. | Уже установлено. | 已安装。
err.requirement | Requirement not met: {name} | Requisito não atendido: {name} | Requisito no cumplido: {name} | Требование не выполнено: {name} | 未满足要求：{name}
err.data_dir_empty | Enter the data folder. | Informe a pasta de dados. | Indica la carpeta de datos. | Укажите папку данных. | 请填写数据文件夹。
err.bad_user | Invalid username (3 to 64 characters: letters, numbers, _ . @ -). | Usuário inválido (3 a 64 caracteres: letras, números, _ . @ -). | Usuario no válido (de 3 a 64 caracteres: letras, números, _ . @ -). | Недопустимое имя пользователя (3–64 символа: буквы, цифры, _ . @ -). | 用户名无效（3 到 64 个字符：字母、数字、_ . @ -）。
err.bad_region | Invalid region (e.g. us-east-1). | Região inválida (ex.: us-east-1). | Región no válida (p. ej. us-east-1). | Недопустимый регион (например, us-east-1). | 区域无效（例如 us-east-1）。
err.mkdir | Could not create the folder {dir}. Create it with your file manager and make it writable. | Não foi possível criar a pasta {dir}. Crie-a pelo gerenciador de arquivos e dê permissão de escrita. | No se pudo crear la carpeta {dir}. Créala con el administrador de archivos y dale permiso de escritura. | Не удалось создать папку {dir}. Создайте её через файловый менеджер и дайте права на запись. | 无法创建文件夹 {dir}。请用文件管理器创建它并设为可写。
err.not_writable | The folder {dir} is not writable. | A pasta {dir} não tem permissão de escrita. | La carpeta {dir} no tiene permiso de escritura. | Папка {dir} недоступна для записи. | 文件夹 {dir} 不可写。
err.not_empty | The folder {dir} already has files. Use an empty folder (or the data folder of a previous install). | A pasta {dir} já tem arquivos. Use uma pasta vazia (ou a pasta de dados de uma instalação anterior). | La carpeta {dir} ya tiene archivos. Usa una carpeta vacía (o la carpeta de datos de una instalación anterior). | В папке {dir} уже есть файлы. Используйте пустую папку (или папку данных от прошлой установки). | 文件夹 {dir} 中已有文件。请使用空文件夹（或之前安装的数据文件夹）。
probe.ok | ok | ok | ok | ОК | 正常
probe.rewrite | Friendly URLs (mod_rewrite / .htaccess) | URLs amigáveis (mod_rewrite / .htaccess) | URLs amigables (mod_rewrite / .htaccess) | ЧПУ (mod_rewrite / .htaccess) | 友好 URL（mod_rewrite / .htaccess）
probe.rewrite_fail | didn't work: the endpoint will have /index.php in its path | não funcionou: o endpoint vai usar /index.php no caminho | no funcionó: el endpoint usará /index.php en la ruta | не работает: адрес будет содержать /index.php | 未生效：端点路径中将包含 /index.php
probe.rewrite_help_html | Without rewrite, use the endpoint <code>{ep}</code>. Some clients don't accept a path in the endpoint: enable mod_rewrite (the .htaccess is ready) or set up nginx as shown in the README. | Sem rewrite, use o endpoint <code>{ep}</code>. Alguns clientes não aceitam caminho no endpoint; ative o mod_rewrite (o .htaccess já vem pronto) ou configure o nginx conforme o README. | Sin rewrite, usa el endpoint <code>{ep}</code>. Algunos clientes no aceptan una ruta en el endpoint; activa mod_rewrite (el .htaccess ya viene listo) o configura nginx como indica el README. | Без rewrite используйте адрес <code>{ep}</code>. Некоторые клиенты не принимают путь в адресе: включите mod_rewrite (.htaccess уже готов) или настройте nginx по README. | 没有 rewrite 时，请使用端点 <code>{ep}</code>。部分客户端不接受带路径的端点：请启用 mod_rewrite（.htaccess 已就绪），或按 README 配置 nginx。
probe.put | PUT method with a body | Método PUT com corpo | Método PUT con cuerpo | Метод PUT с телом запроса | 带请求体的 PUT 方法
probe.blocked | blocked (HTTP {s}) | bloqueado (HTTP {s}) | bloqueado (HTTP {s}) | заблокирован (HTTP {s}) | 被阻止（HTTP {s}）
probe.put_help | The server blocks PUT. Ask your host's support to allow the PUT and DELETE methods (usually a mod_security rule). | O servidor bloqueia PUT. Peça ao suporte da hospedagem para liberar os métodos PUT e DELETE (costuma ser regra do mod_security). | El servidor bloquea PUT. Pide al soporte del hosting que permita los métodos PUT y DELETE (suele ser una regla de mod_security). | Сервер блокирует PUT. Попросите поддержку хостинга разрешить методы PUT и DELETE (обычно это правило mod_security). | 服务器阻止了 PUT。请联系主机商支持开放 PUT 和 DELETE 方法（通常是 mod_security 规则）。
probe.auth | Authorization header reaches PHP | Cabeçalho Authorization chega ao PHP | La cabecera Authorization llega a PHP | Заголовок Authorization доходит до PHP | Authorization 标头能到达 PHP
probe.stripped | removed by the server | removido pelo servidor | eliminado por el servidor | удаляется сервером | 被服务器移除
probe.auth_help_html | The Authorization header doesn't reach PHP. The included .htaccess already tries to fix this; if it persists, ask support to enable <code>CGIPassAuth On</code>. | O cabeçalho Authorization não chega ao PHP. O .htaccess incluído já tenta resolver isso; se continuar, peça ao suporte para habilitar <code>CGIPassAuth On</code>. | La cabecera Authorization no llega a PHP. El .htaccess incluido ya intenta resolverlo; si persiste, pide al soporte que active <code>CGIPassAuth On</code>. | Заголовок Authorization не доходит до PHP. Прилагаемый .htaccess пытается это исправить; если не помогло, попросите поддержку включить <code>CGIPassAuth On</code>. | Authorization 标头无法到达 PHP。附带的 .htaccess 已尝试修复；如果问题仍在，请联系支持启用 <code>CGIPassAuth On</code>。
probe.fcgi | PHP via FastCGI ({sapi}) | PHP via FastCGI ({sapi}) | PHP vía FastCGI ({sapi}) | PHP через FastCGI ({sapi}) | 通过 FastCGI 运行 PHP（{sapi}）
probe.fcgi_note | uploads need Content-Length | uploads precisam de Content-Length | las subidas necesitan Content-Length | загрузкам нужен Content-Length | 上传需要 Content-Length
probe.fcgi_help_html | PHP runs via FastCGI, which can't receive bodies sent with "Transfer-Encoding: chunked". AWS CLI, boto3 and rclone work normally. In the AWS SDK for JavaScript, use <code>requestChecksumCalculation: "WHEN_REQUIRED"</code> (the panel's example already includes it). | O PHP roda via FastCGI, que não recebe corpos com "Transfer-Encoding: chunked". AWS CLI, boto3 e rclone funcionam normalmente. No AWS SDK para JavaScript, use <code>requestChecksumCalculation: "WHEN_REQUIRED"</code> (o exemplo do painel já traz isso). | PHP se ejecuta vía FastCGI, que no recibe cuerpos enviados con "Transfer-Encoding: chunked". AWS CLI, boto3 y rclone funcionan con normalidad. En el AWS SDK para JavaScript, usa <code>requestChecksumCalculation: "WHEN_REQUIRED"</code> (el ejemplo del panel ya lo incluye). | PHP работает через FastCGI, который не принимает тела запросов с «Transfer-Encoding: chunked». AWS CLI, boto3 и rclone работают как обычно. В AWS SDK для JavaScript укажите <code>requestChecksumCalculation: "WHEN_REQUIRED"</code> (пример в панели это уже содержит). | PHP 通过 FastCGI 运行，无法接收以 “Transfer-Encoding: chunked” 发送的请求体。AWS CLI、boto3 和 rclone 可正常使用。在 AWS SDK for JavaScript 中，请设置 <code>requestChecksumCalculation: "WHEN_REQUIRED"</code>（面板中的示例已包含）。
probe.head | Content-Length in HEAD responses | Content-Length nas respostas HEAD | Content-Length en las respuestas HEAD | Content-Length в ответах HEAD | HEAD 响应中的 Content-Length
probe.head_help_html | The server removes Content-Length from responses (common on Apache + PHP-FPM without mod_headers), so S3 clients won't know file sizes on HEAD. Ask support to enable <b>mod_headers</b> (the included .htaccess fixes the rest). | O servidor remove o Content-Length das respostas (comum em Apache + PHP-FPM sem mod_headers). Clientes S3 não vão saber o tamanho dos arquivos em HEAD. Peça ao suporte para ativar o <b>mod_headers</b> (o .htaccess incluído corrige o resto). | El servidor elimina el Content-Length de las respuestas (habitual en Apache + PHP-FPM sin mod_headers), así que los clientes S3 no sabrán el tamaño de los archivos en HEAD. Pide al soporte que active <b>mod_headers</b> (el .htaccess incluido corrige el resto). | Сервер удаляет Content-Length из ответов (типично для Apache + PHP-FPM без mod_headers), поэтому S3-клиенты не узнают размер файлов при HEAD. Попросите поддержку включить <b>mod_headers</b> (остальное исправит прилагаемый .htaccess). | 服务器会从响应中移除 Content-Length（在没有 mod_headers 的 Apache + PHP-FPM 上很常见），因此 S3 客户端在 HEAD 请求时无法得知文件大小。请联系支持启用 <b>mod_headers</b>（其余问题由附带的 .htaccess 解决）。
probe.delete | DELETE method | Método DELETE | Método DELETE | Метод DELETE | DELETE 方法
probe.clock | Server clock | Relógio do servidor | Reloj del servidor | Часы сервера | 服务器时钟
probe.clock_off | off by {m} min: S3 signatures need less than 15 min | diferença de {m} min: assinaturas S3 exigem menos de 15 min | desfase de {m} min: las firmas S3 exigen menos de 15 min | расхождение {m} мин: для подписей S3 нужно меньше 15 мин | 相差 {m} 分钟：S3 签名要求误差小于 15 分钟
done.title | Installed ✅ | Instalado ✅ | Instalado ✅ | Установлено ✅ | 安装完成 ✅
done.no_config_html | Couldn't write <b>config.php</b>. Create a file named <code>config.php</code> next to index.php with this content: | Não consegui gravar o <b>config.php</b>. Crie o arquivo <code>config.php</code> ao lado do index.php com este conteúdo: | No se pudo escribir <b>config.php</b>. Crea el archivo <code>config.php</code> junto a index.php con este contenido: | Не удалось записать <b>config.php</b>. Создайте файл <code>config.php</code> рядом с index.php с таким содержимым: | 无法写入 <b>config.php</b>。请在 index.php 旁创建 <code>config.php</code> 文件，内容如下：
done.keep | Save these API credentials (you can also see them and create more in the panel): | Guarde as credenciais da API (você também pode vê-las e criar outras no painel): | Guarda estas credenciales de la API (también puedes verlas y crear otras en el panel): | Сохраните учётные данные API (их также можно посмотреть и создать новые в панели): | 请保存以下 API 凭据（也可以在面板中查看并创建更多）：
done.reused | The data folder already had keys from a previous install: they were kept. | A pasta de dados já tinha chaves de uma instalação anterior: elas foram mantidas. | La carpeta de datos ya tenía claves de una instalación anterior: se han conservado. | В папке данных уже были ключи от прошлой установки — они сохранены. | 数据文件夹中已有之前安装的密钥：已保留。
done.open | Open the panel | Abrir o painel | Abrir el panel | Открыть панель | 打开面板
TXT;
}

/* ===== 01_core.php ===== */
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

/* ===== 02_storage.php ===== */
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

/* ===== 03_auth.php ===== */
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

/* ===== 04_s3.php ===== */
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

/* ===== 05_gc.php ===== */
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

/* ===== 06_admin.php ===== */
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
        if (auth_is_blocked()) throw s3err('SlowDown', ['Message' => t('err.too_many')]);
        $in = admin_input();
        $acc = admin_account();
        if (($in['user'] ?? '') !== ($acc['user'] ?? null) || !password_verify((string)($in['pass'] ?? ''), $acc['hash'] ?? '')) {
            auth_note_failure();
            admin_json(['error' => t('err.bad_login')], 401);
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
        admin_json(['error' => t('err.session'), 'code' => 'login'], 401);
        return;
    }
    $fn = 'admin_api_' . preg_replace('/[^a-z_]/', '', $action);
    if (!function_exists($fn)) {
        admin_json(['error' => t('err.unknown_action')], 404);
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
    if (!valid_bucket_name($name)) throw s3err('InvalidBucketName', ['Message' => t('err.bucket_name') . ' ' . t('newbucket.rules')]);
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
            if (!$rule['origins'] || !$rule['methods']) throw s3err('InvalidArgument', ['Message' => t('err.cors_rule')]);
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
            if (!is_array($d) || !isset($d['Statement'])) throw s3err('InvalidArgument', ['Message' => t('err.policy_json')]);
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
    if (!$m) throw s3err('NoSuchKey', ['Message' => t('err.not_found', ['key' => $from])]);
    if (!$overwrite && obj_head($b, $to)) throw s3err('InvalidRequest', ['Message' => t('err.exists', ['key' => $to])]);
    $dest = obj_path($b, $to);
    $ok = false;
    for ($i = 0; $i < 3 && !$ok; $i++) {
        obj_ensure_dirs($b, $to);
        $ok = @rename($m['_file'], $dest);
    }
    if (!$ok) throw s3err('InternalError', ['Message' => t('err.move_failed')]);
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
        if (str_starts_with($to, $from)) throw s3err('InvalidArgument', ['Message' => t('err.move_into_self')]);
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
        if (!isset($parts[$i])) throw s3err('InvalidPart', ['Message' => t('err.part_missing', ['n' => $i])]);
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
        if (!$found) throw s3err('InvalidArgument', ['Message' => t('err.key_not_found')]);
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
    if (!password_verify((string)($in['old'] ?? ''), $acc['hash'] ?? '')) throw s3err('AccessDenied', ['Message' => t('err.wrong_pass')]);
    $new = (string)($in['new'] ?? '');
    if (strlen($new) < 8) throw s3err('InvalidArgument', ['Message' => t('err.pass_min')]);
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

/* ===== 07_admin_ui.php ===== */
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

/* ===== 08_setup.php ===== */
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

/* ===== 09_main.php ===== */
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

s3php_main();
