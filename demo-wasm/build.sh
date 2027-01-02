#!/usr/bin/env bash
# Builds the demo that runs in the browser: PHP compiled to WebAssembly with the app inside (php-wasm-builder), the
# demo database, and the page in public/. Check it with demo-wasm/check.mjs.
# Needs Docker (buildx), PHP, Composer and Node; the first build takes ~20 minutes, later ones reuse Docker's cache.
set -euo pipefail
cd "$(dirname "$0")/.."
ROOT=$PWD OUT=$PWD/demo-wasm STAGE=$PWD/demo-wasm/.stage/app

# The builder (https://github.com/lyrixx/php-wasm-builder, MIT) at a known commit; BUILDER= uses your own clone
BUILDER_COMMIT=b62670861a15e2cb58499832b999c5b56e4d147f
if [ -z "${BUILDER:-}" ]; then
    BUILDER=$OUT/.builder
    [ -d "$BUILDER" ] || git clone -q https://github.com/lyrixx/php-wasm-builder "$BUILDER"
    git -C "$BUILDER" fetch -q origin "$BUILDER_COMMIT" 2>/dev/null || true
    git -C "$BUILDER" -c advice.detachedHead=false checkout -q "$BUILDER_COMMIT"
fi

# Frontend with URLs under the served path, no SSR
WASM_DEMO=1 npx vp build

# One key for the demo database and the app in the browser (anything encrypted in the database)
export APP_KEY="base64:$(head -c32 /dev/urandom | base64)"

# The demo database: the demo user and the showcase (jobs in every stage, replies, cover letters, AI use)
php artisan demo:reset
php artisan demo:state showcase

# The app as the repo has it, production dependencies only
rm -rf "$STAGE" && mkdir -p "$STAGE"
git ls-files -z --cached --others --exclude-standard | grep -zvE '^(demo-wasm|tests|todo|docs|ui-changes)/' |
    rsync -a --from0 --files-from=- ./ "$STAGE/"
rsync -a public/build/ "$STAGE/public/build/"
cp database/demo.sqlite "$STAGE/database/demo-seed.sqlite"
date +%s > "$STAGE/build-id"
{ cat "$OUT/env"; echo "APP_KEY=$APP_KEY"; } > "$STAGE/.env"
composer install --working-dir="$STAGE" --no-dev --classmap-authoritative --no-interaction --no-progress --no-scripts
(cd "$STAGE" && php artisan package:discover >/dev/null)
# Smaller download: what the browser never runs. The Anthropic SDK and what only it needs (the demo's AI is
# DemoGateway), tinker's shell, date translations other than English, docs and tests of packages, the frontend's
# sources. Files Composer loads on every start stay (vendor/composer/autoload_files.php).
keep=$(sed -n "s|.*vendorDir \. '\([^']*\)'.*|$STAGE/vendor\1|p" "$STAGE/vendor/composer/autoload_files.php")
{
    find "$STAGE"/vendor/{anthropic-ai,standard-webhooks,psy} "$STAGE"/resources/{js,css} -type f
    find "$STAGE/vendor/nesbot/carbon/src/Carbon/Lang" -type f ! -name 'en.php' ! -name 'en_*.php'
    find "$STAGE/vendor" -type f \( -name '*.md' -o -path '*/tests/*' -o -path '*/docs/*' \)
} | sort -u | grep -vxFf <(echo "$keep") | xargs -r -d "\n" rm
find "$STAGE"/{vendor,resources} -type d -empty -delete
rm -f "$STAGE"/bootstrap/cache/{config,routes-v7,events}.php

# BAKE_CACHE=gha (the deploy workflow): the compiled PHP comes from GitHub's cache instead of ~20 minutes of building
cache=''
[ -z "${BAKE_CACHE:-}" ] || cache=",\"cache-from\":[\"type=$BAKE_CACHE,scope=php-wasm\"],
 \"cache-to\":[\"type=$BAKE_CACHE,scope=php-wasm,mode=max\"]"
cat > "$OUT/.stage/bake.json" <<EOF
{"group":{"default":{"targets":["demo"]}},"target":{"demo":{
 "dockerfile":"$BUILDER/docker/Dockerfile","context":"$BUILDER/docker","contexts":{"embed":"$STAGE"},
 "args":{"PHP_VERSION":"8.5.14","TARGETS":"web","MEMORY":"256mb","EMBED_AT":"/app","OPCACHE":"runtime",
  "EXTENSIONS":"ctype dom fileinfo filter gd iconv mbstring openssl pdo_sqlite session simplexml tokenizer xml xmlreader xmlwriter zip zlib"},
 "output":["type=local,dest=$OUT/public/build"]$cache}}}
EOF
docker buildx bake -f "$OUT/.stage/bake.json" --allow=fs.read="$BUILDER" --allow=fs.read="$STAGE" \
    --allow=fs.write="$OUT/public/build"
chmod -R a+rX "$OUT/public/build"
du -sh "$OUT/public/build"/* && gzip -c "$OUT/public/build/php-web.wasm" | wc -c | numfmt --to=iec
