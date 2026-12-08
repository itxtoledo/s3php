<?php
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
