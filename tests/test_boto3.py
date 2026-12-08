"""
Integration tests with boto3. Usage:
  S3_ENDPOINT=http://127.0.0.1:8090 S3_KEY=... S3_SECRET=... python tests/test_boto3.py
"""
import hashlib
import io
import os
import sys
import time

import boto3
from boto3.s3.transfer import TransferConfig
from botocore.config import Config
from botocore.exceptions import ClientError

EP = os.environ["S3_ENDPOINT"]
s3 = boto3.client(
    "s3",
    endpoint_url=EP,
    aws_access_key_id=os.environ["S3_KEY"],
    aws_secret_access_key=os.environ["S3_SECRET"],
    region_name="us-east-1",
    config=Config(s3={"addressing_style": "path"}, retries={"max_attempts": 1}),
)
B = "test-" + str(int(time.time()))
passed = failed = 0


def check(name, cond, detail=""):
    global passed, failed
    if cond:
        passed += 1
        print("  ok  ", name)
    else:
        failed += 1
        print("  FAIL", name, detail)


def err_code(fn, *a, **kw):
    try:
        fn(*a, **kw)
        return None
    except ClientError as e:
        return e.response["Error"]["Code"]


def http(method, url, data=None, headers=None):
    import http.client
    from urllib.parse import urlsplit
    u = urlsplit(url)
    conn = (http.client.HTTPSConnection if u.scheme == "https" else http.client.HTTPConnection)(u.netloc)
    conn.request(method, u.path + ("?" + u.query if u.query else ""), body=data, headers=headers or {})
    r = conn.getresponse()
    out = (r.status, r.read(), dict(r.getheaders()))
    conn.close()
    return out


print("buckets")
s3.create_bucket(Bucket=B)
check("create bucket", B in [b["Name"] for b in s3.list_buckets()["Buckets"]])
check("create again -> owned", err_code(s3.create_bucket, Bucket=B) == "BucketAlreadyOwnedByYou")
check("head bucket", s3.head_bucket(Bucket=B)["ResponseMetadata"]["HTTPStatusCode"] == 200)
check("head missing bucket", err_code(s3.head_bucket, Bucket="nao-existe-xyz") in ("404", "NoSuchBucket"))
check("location", s3.get_bucket_location(Bucket=B).get("LocationConstraint") in (None, ""))
check("invalid name", err_code(s3.create_bucket, Bucket="Bad_Name") in ("InvalidBucketName",))

print("objects")
body = b"hello world " * 100
r = s3.put_object(Bucket=B, Key="a.txt", Body=body, ContentType="text/plain", Metadata={"autor": "gustavo"}, CacheControl="max-age=60")
check("put etag md5", r["ETag"].strip('"') == hashlib.md5(body).hexdigest(), r["ETag"])
h = s3.head_object(Bucket=B, Key="a.txt")
check("head size", h["ContentLength"] == len(body))
check("head ct", h["ContentType"] == "text/plain", h["ContentType"])
check("head meta", h["Metadata"] == {"autor": "gustavo"}, h["Metadata"])
check("head cache-control", h.get("CacheControl") == "max-age=60")
g = s3.get_object(Bucket=B, Key="a.txt")
check("get body", g["Body"].read() == body)
g = s3.get_object(Bucket=B, Key="a.txt", Range="bytes=6-10")
check("range", g["Body"].read() == b"world" and g["ContentRange"] == f"bytes 6-10/{len(body)}")
g = s3.get_object(Bucket=B, Key="a.txt", Range="bytes=-5")
check("suffix range", g["Body"].read() == body[-5:])
check("bad range", err_code(s3.get_object, Bucket=B, Key="a.txt", Range="bytes=99999-") == "InvalidRange")
check("if-none-match 304", err_code(s3.get_object, Bucket=B, Key="a.txt", IfNoneMatch=r["ETag"]) == "304")
check("if-match 412", err_code(s3.get_object, Bucket=B, Key="a.txt", IfMatch='"x"') == "PreconditionFailed")
check("missing key", err_code(s3.get_object, Bucket=B, Key="nope") == "NoSuchKey")
check("put if-none-match *", err_code(s3.put_object, Bucket=B, Key="a.txt", Body=b"x", IfNoneMatch="*") == "PreconditionFailed")
g = s3.get_object(Bucket=B, Key="a.txt", ResponseContentType="application/x-test", ResponseContentDisposition="attachment")
check("response overrides", g["ContentType"] == "application/x-test" and g["ContentDisposition"] == "attachment")
s3.put_object(Bucket=B, Key="empty", Body=b"")
check("empty object", s3.get_object(Bucket=B, Key="empty")["Body"].read() == b"")

print("checksums")
r = s3.put_object(Bucket=B, Key="crc.bin", Body=b"x" * 1000, ChecksumAlgorithm="CRC32")
check("put crc32", "ChecksumCRC32" in r, r.keys())
r = s3.put_object(Bucket=B, Key="sha.bin", Body=b"y" * 1000, ChecksumAlgorithm="SHA256")
check("put sha256", "ChecksumSHA256" in r)
r = s3.put_object(Bucket=B, Key="crc32c.bin", Body=b"z" * 1000, ChecksumAlgorithm="CRC32C")
check("put crc32c", "ChecksumCRC32C" in r)
g = s3.get_object(Bucket=B, Key="crc.bin", ChecksumMode="ENABLED")
check("get checksum mode", g["Body"].read() == b"x" * 1000 and "ChecksumCRC32" in g)

print("weird keys")
weird = ["pasta com espaço/ação+1 (2).txt", "a//b", "../x", "~tilde", "日本/ファイル.txt", "x" * 250 + "/y" + "z" * 300,
         "dir/", "dir/sub/deep.txt", "per%cent", "q?uestion#hash", "a.~o", "trail/~e"]
for k in weird:
    s3.put_object(Bucket=B, Key=k, Body=k.encode())
    got = s3.get_object(Bucket=B, Key=k)["Body"].read()
    check(f"roundtrip {k[:40]!r}", got == k.encode())

print("listing")
allkeys = sorted(["a.txt", "empty", "crc.bin", "sha.bin", "crc32c.bin"] + weird, key=lambda s: s.encode())
listed = []
token = None
while True:
    kw = {"Bucket": B, "MaxKeys": 3}
    if token:
        kw["ContinuationToken"] = token
    r = s3.list_objects_v2(**kw)
    listed += [o["Key"] for o in r.get("Contents", [])]
    if not r["IsTruncated"]:
        break
    token = r["NextContinuationToken"]
check("v2 paginated full listing sorted", listed == allkeys, f"\n{listed}\n{allkeys}")
r = s3.list_objects_v2(Bucket=B, Delimiter="/")
cps = [p["Prefix"] for p in r.get("CommonPrefixes", [])]
keys = [o["Key"] for o in r.get("Contents", [])]
exp_cps = sorted({k[: k.index("/") + 1] for k in allkeys if "/" in k}, key=lambda s: s.encode())
exp_keys = [k for k in allkeys if "/" not in k]
check("delimiter prefixes", cps == exp_cps, f"{cps} vs {exp_cps}")
check("delimiter keys", keys == exp_keys, f"{keys} vs {exp_keys}")
r = s3.list_objects_v2(Bucket=B, Prefix="dir/", Delimiter="/")
check("prefix dir/", [o["Key"] for o in r.get("Contents", [])] == ["dir/"] and [p["Prefix"] for p in r.get("CommonPrefixes", [])] == ["dir/sub/"], r)
r = s3.list_objects_v2(Bucket=B, Prefix="cr")
check("partial prefix", [o["Key"] for o in r["Contents"]] == ["crc.bin", "crc32c.bin"])
r = s3.list_objects_v2(Bucket=B, Prefix="a", Delimiter="/")
check("partial prefix + delim", [o["Key"] for o in r.get("Contents", [])] == ["a.txt", "a.~o"] and [p["Prefix"] for p in r.get("CommonPrefixes", [])] == ["a/"], r)
# v1 with marker pagination + delimiter
v1 = []
marker = ""
while True:
    r = s3.list_objects(Bucket=B, Marker=marker, MaxKeys=2, Delimiter="/")
    items = [o["Key"] for o in r.get("Contents", [])] + [p["Prefix"] for p in r.get("CommonPrefixes", [])]
    v1 += items
    if not r["IsTruncated"]:
        break
    marker = r.get("NextMarker") or max(items)
check("v1 paginated with delimiter", sorted(v1, key=lambda s: s.encode()) == sorted(exp_cps + exp_keys, key=lambda s: s.encode()), v1)
# generic delimiter
r = s3.list_objects_v2(Bucket=B, Delimiter=".")
cps = [p["Prefix"] for p in r.get("CommonPrefixes", [])]
check("non-slash delimiter", "a." in cps and "crc." in cps, cps)
r = s3.list_object_versions(Bucket=B, Prefix="a.")
check("list versions", [v["Key"] for v in r.get("Versions", [])] == ["a.txt", "a.~o"])

print("copy")
r = s3.copy_object(Bucket=B, Key="copy.txt", CopySource={"Bucket": B, "Key": "a.txt"})
h = s3.head_object(Bucket=B, Key="copy.txt")
check("copy keeps meta", h["Metadata"] == {"autor": "gustavo"} and h["ContentType"] == "text/plain")
s3.copy_object(Bucket=B, Key="copy.txt", CopySource={"Bucket": B, "Key": "copy.txt"}, MetadataDirective="REPLACE", Metadata={"x": "1"}, ContentType="text/csv")
h = s3.head_object(Bucket=B, Key="copy.txt")
check("self copy replace", h["Metadata"] == {"x": "1"} and h["ContentType"] == "text/csv", h)
check("self copy without change", err_code(s3.copy_object, Bucket=B, Key="copy.txt", CopySource={"Bucket": B, "Key": "copy.txt"}) == "InvalidRequest")
s3.copy_object(Bucket=B, Key="weird copy/日本.txt", CopySource={"Bucket": B, "Key": "日本/ファイル.txt"})
check("copy unicode", s3.get_object(Bucket=B, Key="weird copy/日本.txt")["Body"].read() == "日本/ファイル.txt".encode())

print("multipart")
data = os.urandom(12 * 1024 * 1024 + 123)
cfg = TransferConfig(multipart_threshold=5 * 1024 * 1024, multipart_chunksize=5 * 1024 * 1024, max_concurrency=3)
s3.upload_fileobj(io.BytesIO(data), B, "big/file.bin", Config=cfg)
h = s3.head_object(Bucket=B, Key="big/file.bin")
check("mpu size", h["ContentLength"] == len(data))
check("mpu etag -3", h["ETag"].strip('"').endswith("-3"), h["ETag"])
out = io.BytesIO()
s3.download_fileobj(B, "big/file.bin", out, Config=cfg)
check("mpu download (ranged, parallel)", out.getvalue() == data)
# manual multipart with upload_part_copy and list parts
mp = s3.create_multipart_upload(Bucket=B, Key="manual.bin", ContentType="application/x-manual")
uid = mp["UploadId"]
p1 = s3.upload_part(Bucket=B, Key="manual.bin", UploadId=uid, PartNumber=1, Body=data[: 5 * 1024 * 1024])
p2 = s3.upload_part_copy(Bucket=B, Key="manual.bin", UploadId=uid, PartNumber=2, CopySource={"Bucket": B, "Key": "a.txt"}, CopySourceRange="bytes=0-9")
lp = s3.list_parts(Bucket=B, Key="manual.bin", UploadId=uid)
check("list parts", [p["PartNumber"] for p in lp["Parts"]] == [1, 2])
mu = s3.list_multipart_uploads(Bucket=B)
check("list uploads", any(u["UploadId"] == uid for u in mu.get("Uploads", [])))
check("complete bad etag", err_code(s3.complete_multipart_upload, Bucket=B, Key="manual.bin", UploadId=uid,
      MultipartUpload={"Parts": [{"PartNumber": 1, "ETag": '"bad"'}]}) == "InvalidPart")
s3.complete_multipart_upload(Bucket=B, Key="manual.bin", UploadId=uid, MultipartUpload={"Parts": [
    {"PartNumber": 1, "ETag": p1["ETag"]}, {"PartNumber": 2, "ETag": p2["CopyPartResult"]["ETag"]}]})
g = s3.get_object(Bucket=B, Key="manual.bin")
check("manual mpu content", g["Body"].read() == data[: 5 * 1024 * 1024] + body[:10] and g["ContentType"] == "application/x-manual")
mp = s3.create_multipart_upload(Bucket=B, Key="aborted.bin")
s3.abort_multipart_upload(Bucket=B, Key="aborted.bin", UploadId=mp["UploadId"])
check("abort", err_code(s3.list_parts, Bucket=B, Key="aborted.bin", UploadId=mp["UploadId"]) == "NoSuchUpload")

print("tagging / acl / cors / policy / lifecycle")
s3.put_object_tagging(Bucket=B, Key="a.txt", Tagging={"TagSet": [{"Key": "k", "Value": "v"}]})
check("object tags", s3.get_object_tagging(Bucket=B, Key="a.txt")["TagSet"] == [{"Key": "k", "Value": "v"}])
s3.put_object(Bucket=B, Key="tagged", Body=b"1", Tagging="a=1&b=2")
check("tagging header", len(s3.get_object_tagging(Bucket=B, Key="tagged")["TagSet"]) == 2)
s3.put_bucket_cors(Bucket=B, CORSConfiguration={"CORSRules": [{"AllowedOrigins": ["https://exemplo.com"], "AllowedMethods": ["GET", "PUT"], "AllowedHeaders": ["*"], "ExposeHeaders": ["ETag"], "MaxAgeSeconds": 600}]})
check("cors get", s3.get_bucket_cors(Bucket=B)["CORSRules"][0]["AllowedOrigins"] == ["https://exemplo.com"])
st, _, hd = http("OPTIONS", f"{EP}/{B}/a.txt", headers={"Origin": "https://exemplo.com", "Access-Control-Request-Method": "PUT", "Access-Control-Request-Headers": "content-type"})
check("cors preflight", st == 200 and hd.get("Access-Control-Allow-Origin") == "https://exemplo.com", (st, hd))
st, _, hd = http("OPTIONS", f"{EP}/{B}/a.txt", headers={"Origin": "https://evil.com", "Access-Control-Request-Method": "PUT"})
check("cors preflight denied", st == 403)
st, _, _ = http("GET", f"{EP}/{B}/a.txt")
check("anonymous denied", st == 403)
s3.put_bucket_policy(Bucket=B, Policy='{"Version":"2012-10-17","Statement":[{"Effect":"Allow","Principal":"*","Action":"s3:GetObject","Resource":"arn:aws:s3:::%s/dir/*"}]}' % B)
st, b2, _ = http("GET", f"{EP}/{B}/dir/sub/deep.txt")
check("policy allows anonymous read", st == 200 and b2 == b"dir/sub/deep.txt")
st, _, _ = http("GET", f"{EP}/{B}/a.txt")
check("policy scoped", st == 403)
st, _, _ = http("GET", f"{EP}/{B}?list-type=2")
check("anonymous list denied", st == 403)
s3.put_object_acl(Bucket=B, Key="a.txt", ACL="public-read")
st, _, _ = http("GET", f"{EP}/{B}/a.txt")
check("object acl public-read", st == 200)
acl = s3.get_object_acl(Bucket=B, Key="a.txt")
check("get object acl", any(g["Grantee"].get("URI", "").endswith("AllUsers") for g in acl["Grants"]))
s3.put_bucket_acl(Bucket=B, ACL="public-read")
st, _, _ = http("GET", f"{EP}/{B}?list-type=2")
check("bucket acl public list", st == 200)
s3.put_bucket_acl(Bucket=B, ACL="private")
s3.put_bucket_lifecycle_configuration(Bucket=B, LifecycleConfiguration={"Rules": [{"ID": "r1", "Status": "Enabled", "Filter": {"Prefix": "tmp/"}, "Expiration": {"Days": 3}}]})
check("lifecycle get", s3.get_bucket_lifecycle_configuration(Bucket=B)["Rules"][0]["ID"] == "r1")
check("versioning", s3.get_bucket_versioning(Bucket=B).get("Status") is None)
s3.put_bucket_tagging(Bucket=B, Tagging={"TagSet": [{"Key": "env", "Value": "test"}]})
check("bucket tagging", s3.get_bucket_tagging(Bucket=B)["TagSet"][0]["Key"] == "env")

print("presigned")
url = s3.generate_presigned_url("get_object", Params={"Bucket": B, "Key": "pasta com espaço/ação+1 (2).txt"}, ExpiresIn=60)
st, b2, _ = http("GET", url)
check("presigned get", st == 200 and b2 == "pasta com espaço/ação+1 (2).txt".encode(), (st, b2[:200]))
url = s3.generate_presigned_url("put_object", Params={"Bucket": B, "Key": "presigned put.txt"}, ExpiresIn=60)
st, b2, _ = http("PUT", url, data=b"via presigned")
check("presigned put", st == 200 and s3.get_object(Bucket=B, Key="presigned put.txt")["Body"].read() == b"via presigned", (st, b2))
st, _, _ = http("GET", url.replace("X-Amz-Signature=", "X-Amz-Signature=0"))
check("tampered presign rejected", st == 403)
post = s3.generate_presigned_post(B, "form/${filename}", Conditions=[["content-length-range", 1, 1000]], ExpiresIn=60)
boundary = "----s3phptest"
parts = []
for k, v in post["fields"].items():
    parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode())
parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="file"; filename="up.txt"\r\nContent-Type: text/plain\r\n\r\n'.encode() + b"form upload" + b"\r\n")
parts.append(f"--{boundary}--\r\n".encode())
st, b2, _ = http("POST", post["url"], data=b"".join(parts), headers={"Content-Type": f"multipart/form-data; boundary={boundary}"})
check("POST policy upload", st == 204 and s3.get_object(Bucket=B, Key="form/up.txt")["Body"].read() == b"form upload", (st, b2))

print("auth")
bad = boto3.client("s3", endpoint_url=EP, aws_access_key_id=os.environ["S3_KEY"], aws_secret_access_key="wrong", region_name="us-east-1",
                   config=Config(s3={"addressing_style": "path"}, retries={"max_attempts": 1}))
check("wrong secret", err_code(bad.list_buckets) == "SignatureDoesNotMatch")
bad = boto3.client("s3", endpoint_url=EP, aws_access_key_id="NOPE", aws_secret_access_key="wrong", region_name="eu-west-1",
                   config=Config(s3={"addressing_style": "path"}, retries={"max_attempts": 1}))
check("unknown key", err_code(bad.list_buckets) == "InvalidAccessKeyId")
other_region = boto3.client("s3", endpoint_url=EP, aws_access_key_id=os.environ["S3_KEY"], aws_secret_access_key=os.environ["S3_SECRET"], region_name="auto",
                            config=Config(s3={"addressing_style": "path"}))
check("region 'auto' accepted", len(other_region.list_buckets()["Buckets"]) >= 1)

print("delete")
check("delete non-empty bucket", err_code(s3.delete_bucket, Bucket=B) == "BucketNotEmpty")
r = s3.delete_objects(Bucket=B, Delete={"Objects": [{"Key": "a.txt"}, {"Key": "copy.txt"}, {"Key": "does-not-exist"}]})
check("delete objects", len(r.get("Deleted", [])) == 3, r)
s3.delete_object(Bucket=B, Key="dir/sub/deep.txt")
check("delete prunes", s3.list_objects_v2(Bucket=B, Prefix="dir/").get("KeyCount") == 1)
pag = s3.get_paginator("list_objects_v2")
keys = [o["Key"] for p in pag.paginate(Bucket=B) for o in p.get("Contents", [])]
for i in range(0, len(keys), 1000):
    s3.delete_objects(Bucket=B, Delete={"Objects": [{"Key": k} for k in keys[i:i + 1000]]})
s3.delete_bucket(Bucket=B)
check("bucket deleted", B not in [b["Name"] for b in s3.list_buckets()["Buckets"]])

print(f"\n{passed} passed, {failed} failed")
sys.exit(1 if failed else 0)
