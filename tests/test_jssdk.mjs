// Integration test with the AWS JS SDK v3 (aws-chunked bodies with trailing checksums).
// Install deps with `pnpm install` in tests/ (or just run tests/run.sh --js):
//   S3_ENDPOINT=... S3_KEY=... S3_SECRET=... node test_jssdk.mjs
import { S3Client, CreateBucketCommand, PutObjectCommand, GetObjectCommand, HeadObjectCommand, ListObjectsV2Command,
  DeleteObjectCommand, DeleteBucketCommand, CopyObjectCommand } from "@aws-sdk/client-s3";
import { Upload } from "@aws-sdk/lib-storage";
import { getSignedUrl } from "@aws-sdk/s3-request-presigner";
import { Readable } from "node:stream";
import crypto from "node:crypto";

const s3 = new S3Client({
  endpoint: process.env.S3_ENDPOINT, region: "us-east-1", forcePathStyle: true,
  credentials: { accessKeyId: process.env.S3_KEY, secretAccessKey: process.env.S3_SECRET },
  // PHP-FPM hosts cannot receive chunked request bodies: S3_WHEN_REQUIRED=1 makes the SDK send Content-Length.
  ...(process.env.S3_WHEN_REQUIRED ? { requestChecksumCalculation: "WHEN_REQUIRED" } : {}),
});
let pass = 0, fail = 0;
const check = (n, c, d = "") => { if (c) { pass++; console.log("  ok  ", n); } else { fail++; console.log("  FAIL", n, d); } };
const B = "js-" + Date.now();
await s3.send(new CreateBucketCommand({ Bucket: B }));

// Buffer body (default checksum CRC32 in header or trailer)
await s3.send(new PutObjectCommand({ Bucket: B, Key: "buf.txt", Body: "Olá mundo", ContentType: "text/plain" }));
const g = await s3.send(new GetObjectCommand({ Bucket: B, Key: "buf.txt" }));
check("buffer put/get", (await g.Body.transformToString()) === "Olá mundo");

// Stream body with known length -> aws-chunked with trailer
const big = crypto.randomBytes(3 * 1024 * 1024 + 7);
await s3.send(new PutObjectCommand({ Bucket: B, Key: "stream.bin", Body: Readable.from([big.subarray(0, 1e6), big.subarray(1e6)]), ContentLength: big.length }));
const g2 = await s3.send(new GetObjectCommand({ Bucket: B, Key: "stream.bin", ChecksumMode: "ENABLED" }));
check("stream put (aws-chunked trailer)", Buffer.from(await g2.Body.transformToByteArray()).equals(big));

for (const alg of ["CRC32", "CRC32C", "SHA1", "SHA256"]) {
  const r = await s3.send(new PutObjectCommand({ Bucket: B, Key: "alg-" + alg, Body: process.env.S3_WHEN_REQUIRED ? big.subarray(0, 100000) : Readable.from([big.subarray(0, 100000)]), ContentLength: 100000, ChecksumAlgorithm: alg }));
  check("checksum " + alg, !!r["Checksum" + alg], JSON.stringify(r));
}

// Multipart via lib-storage with a stream of unknown length
const data = crypto.randomBytes(11 * 1024 * 1024);
const up = new Upload({ client: s3, params: { Bucket: B, Key: "mpu/js.bin", Body: Readable.from([data]) }, partSize: 5 * 1024 * 1024, queueSize: 2 });
await up.done();
const h = await s3.send(new HeadObjectCommand({ Bucket: B, Key: "mpu/js.bin" }));
check("lib-storage multipart", h.ContentLength === data.length && h.ETag.includes("-3"), h.ETag);
const g3 = await s3.send(new GetObjectCommand({ Bucket: B, Key: "mpu/js.bin" }));
check("multipart content", Buffer.from(await g3.Body.transformToByteArray()).equals(data));

await s3.send(new CopyObjectCommand({ Bucket: B, Key: "copia ç.txt", CopySource: `${B}/${encodeURIComponent("buf.txt")}` }));
check("copy", (await (await s3.send(new GetObjectCommand({ Bucket: B, Key: "copia ç.txt" }))).Body.transformToString()) === "Olá mundo");

const url = await getSignedUrl(s3, new GetObjectCommand({ Bucket: B, Key: "copia ç.txt" }), { expiresIn: 60 });
check("presigned v4 get", (await (await fetch(url)).text()) === "Olá mundo");
const purl = await getSignedUrl(s3, new PutObjectCommand({ Bucket: B, Key: "pre put.txt" }), { expiresIn: 60 });
const pr = await fetch(purl, { method: "PUT", body: "via fetch" });
check("presigned v4 put", pr.status === 200, pr.status + " " + (await pr.text()));

const l = await s3.send(new ListObjectsV2Command({ Bucket: B }));
check("list", l.KeyCount === 9, l.KeyCount);
for (const o of l.Contents) await s3.send(new DeleteObjectCommand({ Bucket: B, Key: o.Key }));
await s3.send(new DeleteBucketCommand({ Bucket: B }));
console.log(`\n${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
