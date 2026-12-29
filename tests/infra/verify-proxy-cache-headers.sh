#!/usr/bin/env bash
set -euo pipefail

readonly PROXY_HOST=evetools.local
readonly STARTUP_ATTEMPTS=30
readonly HASHED_ASSET_CACHE_CONTROL='public, max-age=31536000, immutable'
readonly FONT_CACHE_CONTROL='public, max-age=2592000'
readonly REVALIDATE_CACHE_CONTROL='no-cache'

cd "$(dirname "$(readlink -f "${BASH_SOURCE[0]}")")/../.."

image="${PROXY_IMAGE:-}"
built_image=""
container="evetools-proxy-verify-$$"
failures=0

cleanup() {
    docker rm --force --volumes "$container" > /dev/null 2>&1 || true
    if [[ -n "$built_image" ]]; then
        docker image rm --force "$built_image" > /dev/null 2>&1 || true
    fi
}
trap cleanup EXIT

report() {
    if [[ "$1" == 0 ]]; then
        echo "ok   $2"
    else
        echo "FAIL $2"
        failures=$((failures + 1))
    fi
}

if [[ -z "$image" ]]; then
    built_image="evetools-proxy:verify-$$"
    image="$built_image"
    docker build --quiet --file proxy/Dockerfile --tag "$image" . > /dev/null
fi

docker run --detach --name "$container" --publish 127.0.0.1::443 \
    --env DOMAIN="$PROXY_HOST" "$image" > /dev/null
port="$(docker port "$container" 443/tcp | head -n 1 | sed 's/.*://')"

fetch_headers() {
    curl --silent --insecure --head --resolve "${PROXY_HOST}:${port}:127.0.0.1" \
        "https://${PROXY_HOST}:${port}$1"
}

cache_control_of() {
    fetch_headers "$1" | tr -d '\r' | awk -F': ' 'tolower($1) == "cache-control" { print $2 }'
}

for attempt in $(seq 1 "$STARTUP_ATTEMPTS"); do
    fetch_headers / > /dev/null 2>&1 && break
    sleep 1
done

hashed_asset="$(docker exec "$container" sh -c 'cd /srv/frontend && find assets -type f -name "*.js" | head -n 1')"
font="$(docker exec "$container" sh -c 'cd /srv/frontend && find fonts -type f -name "*.woff2" | head -n 1')"

expect_cache_control() {
    local expected="$1" path="$2" actual
    actual="$(cache_control_of "$path")"
    status=0
    [[ "$actual" == "$expected" ]] || status=1
    report "$status" "${path} is served with Cache-Control: ${expected} (got: ${actual:-none})"
}

expect_no_immutable() {
    local path="$1" actual
    actual="$(cache_control_of "$path")"
    status=0
    [[ "$actual" != *immutable* ]] || status=1
    report "$status" "${path} is never served as immutable (got: ${actual:-none})"
}

expect_cache_control "$HASHED_ASSET_CACHE_CONTROL" "/${hashed_asset}"
expect_cache_control "$FONT_CACHE_CONTROL" "/${font}"
expect_cache_control "$REVALIDATE_CACHE_CONTROL" /
expect_cache_control "$REVALIDATE_CACHE_CONTROL" /index.html
expect_cache_control "$REVALIDATE_CACHE_CONTROL" /sw-notifications.js
expect_cache_control "$REVALIDATE_CACHE_CONTROL" /industry/projects
expect_cache_control "$REVALIDATE_CACHE_CONTROL" /auth/eve/callback
expect_no_immutable /assets/removed-by-a-newer-build-aaaaaaaa.js

if ((failures > 0)); then
    echo "${failures} check(s) failed"
    exit 1
fi
echo "all checks passed"
