#!/bin/sh
# Builds dist/index.php, starts it on PHP's built-in server with a fresh data
# folder, runs the setup and then the test suites against it.
#
#   tests/run.sh            boto3 + signed-chunk tests
#   tests/run.sh --js       also the AWS SDK for JavaScript v3 tests
#
# Needs: php 8.1+, python3 (creates tests/.run/venv with boto3), and for --js node + pnpm.
set -e
cd "$(dirname "$0")/.."
ROOT=$(pwd)
RUN="$ROOT/tests/.run"
PORT=${PORT:-8090}

php build.php >/dev/null
rm -rf "$RUN/www" "$RUN/data"
mkdir -p "$RUN/www"
cp dist/index.php "$RUN/www/index.php"

if [ ! -x "$RUN/venv/bin/python" ]; then
  python3 -m venv "$RUN/venv"
  "$RUN/venv/bin/pip" install -q 'boto3' 'botocore[crt]'
fi

php -S "127.0.0.1:$PORT" -t "$RUN/www" "$RUN/www/index.php" >"$RUN/server.log" 2>&1 &
PHP_PID=$!
trap 'kill $PHP_PID 2>/dev/null' EXIT
sleep 1

export S3_ENDPOINT="http://127.0.0.1:$PORT"
curl -sf -X POST "$S3_ENDPOINT/_setup/install" -H 'Content-Type: application/json' \
  -d "{\"data_dir\":\"$RUN/data\",\"user\":\"admin\",\"pass\":\"admin-test-pass\"}" >"$RUN/install.json"
export S3_KEY=$("$RUN/venv/bin/python" -c "import json;print(json.load(open('$RUN/install.json'))['key']['ak'])")
export S3_SECRET=$("$RUN/venv/bin/python" -c "import json;print(json.load(open('$RUN/install.json'))['key']['sk'])")

"$RUN/venv/bin/python" tests/test_boto3.py
"$RUN/venv/bin/python" tests/test_signed_chunks.py

if [ "$1" = "--js" ]; then
  [ -d tests/node_modules ] || (cd tests && pnpm install --silent)
  node tests/test_jssdk.mjs
fi
