"""Sends PUTs with STREAMING-AWS4-HMAC-SHA256-PAYLOAD (signed chunks), with and without trailer, plus a tampered chunk."""
import base64, binascii, datetime, hashlib, hmac, http.client, os, sys
from urllib.parse import urlsplit

EP, AK, SK = os.environ["S3_ENDPOINT"], os.environ["S3_KEY"], os.environ["S3_SECRET"]
u = urlsplit(EP)
BASE = u.path.rstrip("/")
REGION = "us-east-1"
EMPTY = hashlib.sha256(b"").hexdigest()


def hm(k, m):
    return hmac.new(k, m.encode(), hashlib.sha256).digest()


def signing_key(date):
    k = hm(("AWS4" + SK).encode(), date)
    for p in (REGION, "s3", "aws4_request"):
        k = hm(k, p)
    return k


def request(method, path, headers, body=b""):
    c = http.client.HTTPConnection(u.netloc)
    c.request(method, path, body=body, headers=headers)
    r = c.getresponse()
    return r.status, r.read()


def signed_headers(method, path, extra, payload):
    now = datetime.datetime.now(datetime.timezone.utc)
    amz, date = now.strftime("%Y%m%dT%H%M%SZ"), now.strftime("%Y%m%d")
    h = {"host": u.netloc, "x-amz-date": amz, "x-amz-content-sha256": payload, **{k.lower(): v for k, v in extra.items()}}
    names = sorted(h)
    canon = "\n".join([method, path, "", "".join(f"{n}:{h[n]}\n" for n in names), ";".join(names), payload])
    scope = f"{date}/{REGION}/s3/aws4_request"
    sts = "\n".join(["AWS4-HMAC-SHA256", amz, scope, hashlib.sha256(canon.encode()).hexdigest()])
    key = signing_key(date)
    sig = hmac.new(key, sts.encode(), hashlib.sha256).hexdigest()
    h["Authorization"] = f"AWS4-HMAC-SHA256 Credential={AK}/{scope}, SignedHeaders={';'.join(names)}, Signature={sig}"
    return h, key, amz, scope, sig


def chunked_body(data, key, amz, scope, seed, size=65536, trailer=None, tamper=False):
    out, prev = b"", seed
    chunks = [data[i:i + size] for i in range(0, len(data), size)] + [b""]
    for i, ch in enumerate(chunks):
        sts = "\n".join(["AWS4-HMAC-SHA256-PAYLOAD", amz, scope, prev, EMPTY, hashlib.sha256(ch).hexdigest()])
        prev = hmac.new(key, sts.encode(), hashlib.sha256).hexdigest()
        if tamper and i == 1:
            ch = b"X" + ch[1:]
        out += f"{len(ch):x};chunk-signature={prev}\r\n".encode() + ch + b"\r\n"
    if trailer:
        out = out[:-2]  # final chunk: trailers follow directly
        out += trailer.encode() + b"\r\n"
        sts = "\n".join(["AWS4-HMAC-SHA256-TRAILER", amz, scope, prev, hashlib.sha256((trailer + "\n").encode()).hexdigest()])
        tsig = hmac.new(key, sts.encode(), hashlib.sha256).hexdigest()
        out += f"x-amz-trailer-signature:{tsig}\r\n\r\n".encode()
    return out


ok = True
bucket = "chunk-test"
h, *_ = signed_headers("PUT", f"{BASE}/{bucket}", {}, EMPTY)
request("PUT", f"{BASE}/{bucket}", h)
data = os.urandom(200_000)
for name, payload, trailer, tamper, expect in [
    ("signed chunks", "STREAMING-AWS4-HMAC-SHA256-PAYLOAD", None, False, 200),
    ("signed chunks + trailer", "STREAMING-AWS4-HMAC-SHA256-PAYLOAD-TRAILER",
     "x-amz-checksum-crc32:" + base64.b64encode((binascii.crc32(data) & 0xffffffff).to_bytes(4, "big")).decode(), False, 200),
    ("bad trailer checksum", "STREAMING-AWS4-HMAC-SHA256-PAYLOAD-TRAILER", "x-amz-checksum-crc32:AAAAAA==", False, 400),
    ("tampered chunk", "STREAMING-AWS4-HMAC-SHA256-PAYLOAD", None, True, 403),
]:
    path = f"{BASE}/{bucket}/{name.replace(' ', '-')}"
    extra = {"content-encoding": "aws-chunked", "x-amz-decoded-content-length": str(len(data))}
    if trailer:
        extra["x-amz-trailer"] = trailer.split(":")[0]
    h, key, amz, scope, seed = signed_headers("PUT", path, extra, payload)
    body = chunked_body(data, key, amz, scope, seed, trailer=trailer, tamper=tamper)
    h["Content-Length"] = str(len(body))
    st, resp = request("PUT", path, h, body)
    good = st == expect
    if good and expect == 200:
        g, *_ = signed_headers("GET", path, {}, EMPTY)
        st2, got = request("GET", path, g)
        good = got == data
    print("  ok  " if good else "  FAIL", name, st, resp[:150] if not good else "")
    ok &= good
    g, *_ = signed_headers("DELETE", path, {}, EMPTY)
    request("DELETE", path, g)
g, *_ = signed_headers("DELETE", f"{BASE}/{bucket}", {}, EMPTY)
request("DELETE", f"{BASE}/{bucket}", g)
sys.exit(0 if ok else 1)
