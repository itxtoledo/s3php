# S3PHP

**Turn any cheap PHP web host into your own Amazon S3‑compatible storage.**

One PHP file. No database. Files are stored on the server's disk. Works with the AWS CLI, boto3, the AWS SDKs, rclone and anything else that talks S3. Comes with a built‑in web panel to browse, preview, upload and download files.

> 🇧🇷 [Leia em português](README.pt-BR.md)

Good for: test and dev environments, side projects, backups, and light real use on a host you trust.
Not for: high traffic or performance‑critical workloads. It favors compatibility and safety over speed.

---

## Quick start (5 minutes)

**You need:** any web host with **PHP 8.1+** (shared hosting is fine). Apache, LiteSpeed or nginx.

1. **Download** the two files from the [`dist/`](dist) folder:
   - [`dist/index.php`](dist/index.php)
   - [`dist/.htaccess`](dist/.htaccess) (a hidden file, so make sure your FTP client shows hidden files)

2. **Upload** both files to the root of a domain or subdomain, for example `https://s3.example.com/`.
   A subdomain of its own is best (see [Limitations](#limitations)).

3. **Open** `https://s3.example.com/` in your browser. The setup wizard opens and:
   - checks that your host supports everything (URL rewriting, PUT/DELETE, auth headers, clock…),
   - asks for a data folder and an admin username/password,
   - creates your first **access key** and **secret key**. Copy them!

   > ⚠️ The wizard is open to anyone until setup is done, so run it right after uploading.

4. **Done.** Use these settings in any S3 client:

   | Setting | Value |
   |---|---|
   | Endpoint | `https://s3.example.com` |
   | Region | `us-east-1` |
   | Access key / Secret key | from the setup page |
   | Addressing style | path‑style (`force_path_style` / `forcePathStyle: true`) |

The admin panel is at `https://s3.example.com/_admin`.

---

## Use it from your tools

**AWS CLI**

```sh
aws configure --profile mys3          # paste the access key, secret key, region us-east-1
aws --profile mys3 --endpoint-url https://s3.example.com s3 mb s3://photos
aws --profile mys3 --endpoint-url https://s3.example.com s3 cp ./cat.jpg s3://photos/
aws --profile mys3 --endpoint-url https://s3.example.com s3 sync ./backup s3://photos/backup
```

**Python (boto3)**

```python
import boto3

s3 = boto3.client(
    "s3",
    endpoint_url="https://s3.example.com",
    aws_access_key_id="YOUR_ACCESS_KEY",
    aws_secret_access_key="YOUR_SECRET_KEY",
    region_name="us-east-1",
)
s3.upload_file("cat.jpg", "photos", "cat.jpg")
print(s3.generate_presigned_url("get_object", Params={"Bucket": "photos", "Key": "cat.jpg"}))
```

**JavaScript (AWS SDK v3)**

```js
import { S3Client, PutObjectCommand } from "@aws-sdk/client-s3";

const s3 = new S3Client({
  endpoint: "https://s3.example.com",
  region: "us-east-1",
  forcePathStyle: true,
  credentials: { accessKeyId: "YOUR_ACCESS_KEY", secretAccessKey: "YOUR_SECRET_KEY" },
  requestChecksumCalculation: "WHEN_REQUIRED", // needed on PHP-FPM hosts, see Limitations
});
await s3.send(new PutObjectCommand({ Bucket: "photos", Key: "hello.txt", Body: "Hello!" }));
```

**rclone**

```ini
[mys3]
type = s3
provider = Other
endpoint = https://s3.example.com
access_key_id = YOUR_ACCESS_KEY
secret_access_key = YOUR_SECRET_KEY
region = us-east-1
force_path_style = true
```

The admin panel's **Settings** page shows these snippets already filled in with your endpoint.

---

## The admin panel (`/_admin`)

- Browse buckets and folders as a **thumbnail grid** or a list.
- **Preview** images full screen (← → to move between them), plus video, audio, PDF and text files.
- **Upload** by drag and drop, folders included, with progress bars. Big files go up in parts.
- **Download**, rename/move, delete (one or many) and create folders.
- Edit metadata (Content‑Type, Cache‑Control, custom `x-amz-meta-*`, public read) and create **temporary share links**.
- Buckets: create, delete, make public, CORS, bucket policy, auto‑expiry rules and disk usage.
- **API keys**: create as many as you want, read‑only or read/write, optionally limited to some buckets (wildcards like `backup-*` work).
- Change the admin password and run maintenance.

The panel and the setup wizard speak **English, Português, Español, Русский and 中文**. They follow your browser's language, and you can switch with the language menu (on the login screen, in the sidebar and in the wizard). The S3 API itself always answers in English, like AWS does.

Thumbnails need PHP's **GD** extension (optional; without it you see icons). The panel loads Tailwind CSS and Alpine.js from a CDN.

---

## What's supported

| Area | Operations |
|---|---|
| Service | ListBuckets |
| Buckets | CreateBucket, DeleteBucket, HeadBucket, GetBucketLocation, ListObjects (v1 and v2), ListObjectVersions, ListMultipartUploads, DeleteObjects (batch) |
| Bucket settings | CORS, bucket policy (for anonymous/public access), ACL `public-read` / `private`, lifecycle (expire after N days or a date, abort old multipart uploads), tagging |
| Objects | PutObject, GetObject (with ranges and conditional headers), HeadObject, DeleteObject, CopyObject, object tagging, object ACL, conditional writes (`If-None-Match: *`) |
| Multipart | CreateMultipartUpload, UploadPart, UploadPartCopy, CompleteMultipartUpload, AbortMultipartUpload, ListParts |
| Browser uploads | HTML form POST with a signed policy (PostObject), CORS preflight |
| Auth | AWS Signature V4 (headers, presigned URLs, streaming `aws-chunked` uploads) and Signature V2 |
| Checksums | CRC32, CRC32C, SHA1, SHA256, Content‑MD5 |

**Not supported:** versioning, Object Lock, replication, server‑side encryption, S3 Select, event notifications, IAM/STS.

**Tested with** boto3, the AWS CLI and the AWS SDK for JavaScript v3 on:

| Server | Result |
|---|---|
| PHP built‑in server | ✅ all tests pass |
| Apache + mod_php | ✅ all tests pass |
| Apache + PHP‑FPM | ✅ all tests pass (JS SDK needs `WHEN_REQUIRED`, see below) |
| nginx + PHP‑FPM | ✅ all tests pass ([config below](#nginx)) |

---

## How files are stored

There's no database. Everything lives in the data folder you chose during setup:

```
data/
  buckets/photos/bucket.json         bucket settings
  buckets/photos/o/2024/cat.jpg.~o   one file per object: small metadata header + the content
  multipart/                         uploads in progress
  tmp/  thumbs/  locks/              temporary files, thumbnails, locks
  keys.json  admin.json              API keys and the panel login
```

- **One file per object.** Metadata sits at the start of the file, which matters on hosts that limit the number of files.
- **Object keys become folders** (`2024/cat.jpg` → `2024/cat.jpg.~o`). Names are encoded safely, so a key can't escape the data folder.
- **Safe writes.** Uploads are written to a temp file and then renamed, so nobody ever sees a half‑written file.
- **Low memory.** Everything is streamed. A 5 GB upload uses as little memory as a 5 KB one.
- **Self‑cleaning, no cron needed.** At most once an hour, a request cleans up temp files, abandoned uploads (after 7 days), old thumbnails and expired objects.

To **back up** everything, copy the data folder. To **move** to another host, copy the data folder and `index.php`/`.htaccess`, then run the setup again pointing to the same folder. Your keys and files are kept.

---

## Limitations

- **Install at the root of a domain or subdomain** (`s3.example.com`, not `example.com/s3`). A subfolder mostly works, but boto3 has a bug that breaks `list_buckets()` when the endpoint has a path.
- **PHP‑FPM hosts can't receive "chunked" uploads** (uploads sent without a size up front). S3PHP rejects them with a clear error instead of saving an empty file. AWS CLI, boto3, rclone and the panel are fine. For the **JavaScript SDK** add `requestChecksumCalculation: "WHEN_REQUIRED"` and upload Buffers or files. nginx doesn't have this problem.
- **Apache + PHP‑FPM** needs `mod_headers` (almost always enabled) so file sizes show up in responses. The included `.htaccess` handles it, and the setup wizard warns you if it's missing.
- **No URL rewriting?** Then the endpoint becomes `https://s3.example.com/index.php`, which some clients dislike.
- HTML form uploads are limited by PHP's `upload_max_filesize`. Regular uploads and multipart are not.
- Very long transfers depend on your host's timeouts. For big files, prefer multipart with 8–16 MB parts (the AWS CLI and SDKs do this automatically).
- Virtual‑host style URLs (`photos.s3.example.com`) need wildcard DNS and the `vhost_domain` option.

---

## Configuration

Setup writes a `config.php` next to `index.php`. You can edit it by hand:

| Option | Default | What it does |
|---|---|---|
| `data_dir` | set by setup | where files are stored |
| `region` | `us-east-1` | region reported to clients (any region in a signature is accepted) |
| `public_url` | auto | public URL of the endpoint, useful behind a proxy |
| `vhost_domain` | empty | base domain for virtual‑host style URLs |
| `max_buckets` | `1000` | |
| `max_object_size` | `0` (no limit) | max bytes per PutObject |
| `min_part_size` | `0` | minimum multipart part size (real S3 uses 5 MiB) |
| `admin_chunk_size` | 8 MiB | part size used by the panel's uploader |
| `multipart_expire_days` | `7` | delete abandoned multipart uploads after this many days |
| `gc_probability` | `0.01` | share of requests that may trigger the cleanup |
| `debug` | `false` | include the canonical request in signature errors |

To run the setup again, delete `config.php`. Your data and keys stay in the data folder.

---

## nginx

Apache and LiteSpeed use the included `.htaccess`. For nginx, send every request to `index.php`, so `config.php` and the data folder are never served directly:

```nginx
client_max_body_size 0;

location / {
    rewrite ^ /index.php last;
}
location = /index.php {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root/index.php;
    fastcgi_param SCRIPT_NAME /index.php;
    fastcgi_param HTTP_AUTHORIZATION $http_authorization;
    fastcgi_pass unix:/run/php/php-fpm.sock;
    fastcgi_request_buffering on;   # lets chunked uploads work
    fastcgi_read_timeout 3600;
}
```

---

## Development

The source is split into files in `src/`. `build.php` joins them into the single `dist/index.php`.

```sh
php -S 127.0.0.1:8080 dev/index.php   # run from source, then open http://127.0.0.1:8080
php build.php                          # rebuild dist/index.php and dist/.htaccess
tests/run.sh                           # build, start a fresh server, run the boto3 + signed-upload tests
tests/run.sh --js                      # same, plus the AWS JS SDK tests (needs node + pnpm)
```

| File | What's inside |
|---|---|
| `src/01_core.php` | request parsing, responses, errors, helpers |
| `src/02_storage.php` | object file format, key → path mapping, listing, multipart |
| `src/03_auth.php` | API keys, Signature V4/V2, request body reading (aws‑chunked, checksums) |
| `src/04_s3.php` | the S3 operations, CORS, policies, form uploads |
| `src/05_gc.php` | automatic cleanup |
| `src/06_admin.php` | admin panel API |
| `src/07_admin_ui.php` | admin panel UI (Tailwind + Alpine.js) |
| `src/08_setup.php` | setup wizard |
| `src/09_main.php` | routing |
| `src/00_i18n.php` | translations of the panel and the wizard (one line per text, all five languages) |

## License

[MIT](LICENSE)
