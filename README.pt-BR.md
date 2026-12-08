# S3PHP

> 🇺🇸 [Read in English](README.md)

Transforma qualquer hospedagem PHP numa **API compatível com Amazon S3**, gravando os arquivos no próprio disco. Não usa banco de dados. É um único `index.php` (+ `.htaccess`), com instalação pelo navegador e um painel de administração embutido.

Feito para testes, ambientes de desenvolvimento e uso leve em hospedagens confiáveis. O foco é compatibilidade e robustez, não velocidade.

## Instalação

1. Gere o arquivo único: `php build.php` (cria `dist/index.php` e `dist/.htaccess`).
2. Envie os dois arquivos para a hospedagem, de preferência na raiz de um subdomínio (ex.: `s3.seudominio.com`).
3. Abra o endereço no navegador. O assistente verifica o servidor (rewrite, PUT/DELETE, cabeçalho Authorization, FastCGI, relógio etc.), pede a pasta de dados e o usuário/senha do painel e cria a primeira chave de API.
4. Pronto: endpoint `https://s3.seudominio.com`, região `us-east-1`, endereçamento por caminho (path-style).

Depois da instalação, tudo é feito pela API S3 ou pelo painel (`/_admin`). Para refazer a instalação, apague o `config.php`. Os dados e as chaves ficam na pasta de dados.

> O assistente fica aberto até alguém concluir a instalação. Instale logo depois de enviar os arquivos.

## Painel de administração (`/_admin`)

- Navegador de arquivos em grade (com miniaturas) ou lista, pastas, filtro por prefixo e paginação.
- Pré-visualização de imagem em tela cheia (com ← →), vídeo, áudio, PDF e texto; botão "abrir inteiro".
- Upload com arrastar e soltar (inclusive pastas), em partes de 8 MB (diminui sozinho se o servidor recusar o tamanho), com barra de progresso.
- Download, renomear/mover arquivos e pastas, excluir (também em lote), criar pasta.
- Editar metadados (Content-Type, Cache-Control, Content-Disposition, `x-amz-meta-*`, leitura pública) e gerar links pré-assinados.
- Buckets: criar, excluir, leitura pública, CORS, política e expiração automática, além de calcular o uso.
- Chaves de API: criar, ativar/desativar, somente leitura ou leitura e escrita, restrição por bucket (com curingas).
- Configurações: exemplos prontos (AWS CLI, rclone, boto3, JS, PHP), troca de senha, limpeza manual, envios multipart pendentes e informações do sistema.

O painel e o assistente de instalação estão em **inglês, português, espanhol, russo e chinês**: seguem o idioma do navegador e podem ser trocados no menu de idioma (tela de login, barra lateral e assistente). A API S3 sempre responde em inglês, como a AWS.

Miniaturas precisam da extensão GD (opcional); sem ela o painel mostra ícones. O painel carrega Tailwind e Alpine.js por CDN.

## Operações S3 suportadas

| Grupo | Operações |
|---|---|
| Serviço | ListBuckets |
| Bucket | CreateBucket, DeleteBucket, HeadBucket, GetBucketLocation, ListObjects (v1), ListObjectsV2, ListObjectVersions (sem versionamento real), ListMultipartUploads, DeleteObjects |
| Config. de bucket | CORS (Get/Put/Delete), Policy (Get/Put/Delete, avaliada para acesso anônimo), ACL (`public-read`/`private`), Lifecycle (expiração por dias/data e AbortIncompleteMultipartUpload), Tagging, GetBucketVersioning; consultas comuns sem efeito (encryption, ownershipControls etc.) respondem como o S3 |
| Objeto | PutObject, GetObject (Range, If-Match/None-Match/Modified-Since, `response-*`), HeadObject, DeleteObject, CopyObject (COPY/REPLACE de metadados e tags), Get/Put/DeleteObjectTagging, Get/PutObjectAcl, escrita condicional (`If-None-Match: *`, `If-Match`) |
| Multipart | CreateMultipartUpload, UploadPart, UploadPartCopy (com range), CompleteMultipartUpload (ETag `md5-N` como no S3), AbortMultipartUpload, ListParts |
| Navegador | POST de formulário (PostObject) com política assinada; preflight CORS |
| Autenticação | AWS Signature V4 (cabeçalho, URL pré-assinada, corpo `aws-chunked` assinado ou não, com checksums no trailer) e Signature V2 (padrão do `generate_presigned_url` do boto3) |
| Checksums | CRC32, CRC32C, SHA1, SHA256 (validados no envio, devolvidos com `x-amz-checksum-mode: ENABLED`), Content-MD5 |

Fora do escopo: versionamento, Object Lock, replicação, criptografia no servidor, S3 Select, notificações e IAM/STS.

## Como os dados ficam no disco

```
<pasta de dados>/
  buckets/<bucket>/bucket.json      configurações do bucket
  buckets/<bucket>/o/fotos/a.jpg.~o um arquivo por objeto: cabeçalho JSON (metadados) + conteúdo
  multipart/<uploadId>/              partes de envios em andamento
  tmp/  thumbs/  locks/              temporários, miniaturas, travas
  keys.json  admin.json              chaves de API e login do painel
```

- **Um inode por objeto**: os metadados ficam no começo do próprio arquivo, porque hospedagens limitam o número de arquivos.
- **A chave vira árvore de pastas**, com os nomes codificados (sem path traversal, nomes longos viram hash). Assim a listagem com `delimiter=/` lê só uma pasta, e a ordem é a do S3 (bytes UTF-8).
- **Gravação atômica**: escreve em `tmp/` e faz `rename()`, então nunca aparece arquivo pela metade.
- **Memória constante**: tudo trafega em streaming e os hashes (MD5, SHA-256, CRC) são calculados numa única passada.
- **Limpeza automática** sem cron: em ~1% das requisições, no máximo uma vez por hora, depois de enviar a resposta. Apaga temporários, multipart abandonados (7 dias), miniaturas velhas e objetos expirados por lifecycle.

## Compatibilidade testada

| Ambiente | boto3 (84 testes) | JS SDK v3 (12) | aws-chunked assinado (4) | AWS CLI |
|---|---|---|---|---|
| PHP 8.4 servidor embutido | ✅ | ✅ | ✅ | ✅ (sync, multipart, rb --force) |
| Apache 2.4 + mod_php 8.3 | ✅ | ✅ | ✅ | |
| Apache 2.4 + PHP-FPM 8.3 | ✅ | ✅ com `WHEN_REQUIRED` | ✅ | |
| nginx + PHP-FPM 8.3 (config abaixo) | ✅ | ✅ | ✅ | |

Os testes ficam em `tests/` (`test_boto3.py`, `test_jssdk.mjs`, `test_signed_chunks.py`; `tests/run.sh` reconstrói e roda a suíte boto3).

## Limitações conhecidas (e o que fazer)

- **PHP-FPM / FastCGI não recebe corpos com `Transfer-Encoding: chunked`.** O servidor responde 411 com uma explicação em vez de gravar um arquivo vazio. AWS CLI, boto3, rclone e o painel enviam `Content-Length` e funcionam; no nginx (com `fastcgi_request_buffering on`) o problema não existe. No AWS SDK para JavaScript v3, use `requestChecksumCalculation: "WHEN_REQUIRED"` e corpos com tamanho conhecido (Buffer/arquivo).
- **Apache + PHP-FPM remove o `Content-Length` vindo do PHP.** O `.htaccess` incluído restaura com o `mod_headers` (o PHP repete o valor em `X-S3php-Length`). Sem `mod_headers`, respostas HEAD ficam sem tamanho; o assistente avisa.
- **Instale na raiz do domínio ou subdomínio.** Em subpasta (`/s3`) a API funciona, mas o boto3 tem um bug que quebra o `list_buckets()` quando o endpoint tem caminho.
- Sem `mod_rewrite`, o endpoint vira `https://site/index.php`, o que alguns clientes não aceitam.
- Uploads por formulário (PostObject) obedecem a `upload_max_filesize` do PHP. PUT e multipart não.
- Downloads e uploads longos dependem de `max_execution_time` (o script tenta `set_time_limit(0)`) e dos limites do proxy da hospedagem. Prefira multipart com partes de 8–16 MB.
- O endereçamento virtual-host (`bucket.dominio`) só funciona com DNS curinga e `vhost_domain` no `config.php`.

## nginx

```nginx
client_max_body_size 0;

# Tudo vai para o index.php: nenhum arquivo (config.php, pasta de dados) é servido direto.
location / {
    rewrite ^ /index.php last;
}
location = /index.php {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root/index.php;
    fastcgi_param SCRIPT_NAME /index.php;
    fastcgi_param HTTP_AUTHORIZATION $http_authorization;
    fastcgi_pass unix:/run/php/php-fpm.sock;
    fastcgi_request_buffering on;   # o nginx junta corpos chunked e envia com Content-Length
    fastcgi_read_timeout 3600;
}
```

## Opções do `config.php`

| Opção | Padrão | Descrição |
|---|---|---|
| `data_dir` | definido no setup | pasta de dados |
| `region` | `us-east-1` | região informada aos clientes (qualquer região assinada é aceita) |
| `public_url` | vazio (automático) | URL pública do endpoint, útil atrás de proxy |
| `vhost_domain` | vazio | domínio para endereçamento virtual-host |
| `max_buckets` | 1000 | |
| `max_object_size` | 0 (sem limite) | bytes por PUT |
| `min_part_size` | 0 | tamanho mínimo das partes multipart (o S3 usa 5 MiB) |
| `admin_chunk_size` | 8 MiB | tamanho das partes de upload do painel |
| `multipart_expire_days` | 7 | apaga envios multipart abandonados |
| `gc_probability` | 0.01 | fração das requisições que dispara a limpeza |
| `debug` | false | inclui o CanonicalRequest nos erros de assinatura |

## Desenvolvimento

```
src/01_core.php      requisição, respostas, erros, utilitários
src/02_storage.php   formato dos objetos, chave→caminho, listagem, multipart
src/03_auth.php      chaves de API, SigV4/SigV2, leitura do corpo (aws-chunked, checksums)
src/04_s3.php        operações S3, CORS, políticas, PostObject
src/05_gc.php        limpeza automática
src/06_admin.php     API do painel
src/07_admin_ui.php  interface do painel (Tailwind + Alpine)
src/08_setup.php     assistente de instalação
src/09_main.php      roteamento
src/00_i18n.php      traduções do painel e do assistente (uma linha por texto, nos cinco idiomas)
```

- Rodar em desenvolvimento: `php -S 127.0.0.1:8080 dev/index.php`.
- Gerar o arquivo único: `php build.php`.
