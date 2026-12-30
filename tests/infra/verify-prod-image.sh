#!/usr/bin/env bash
set -euo pipefail

readonly PLACEHOLDER_HOST=warmup.invalid
readonly WARMUP_VARIABLES='DATABASE_URL|REDIS_URL|DEFAULT_URI'

cd "$(dirname "$(readlink -f "${BASH_SOURCE[0]}")")/../.."

image="evetools-app:verify-$$"
broken_context="$(mktemp -d)"
failures=0

cleanup() {
    docker image rm --force "$image" "${image}-broken" > /dev/null 2>&1 || true
    rm -rf "$broken_context"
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

in_image() {
    docker run --rm --network none --entrypoint sh "$image" -c "$1"
}

docker build --quiet --tag "$image" . > /dev/null

for artifact in \
    App_KernelProdContainer.php \
    url_matching_routes.php \
    url_generating_routes.php \
    doctrine/orm/default_metadata.php \
    validation.php \
    serialization.php; do
    status=0
    in_image "test -s var/cache/prod/${artifact}" || status=$?
    report "$status" "var/cache/prod/${artifact} is in the image"
done

status=0
in_image "! grep -rq '${PLACEHOLDER_HOST}' var" || status=$?
report "$status" "no warmup placeholder in var/"

status=0
docker image inspect --format '{{range .Config.Env}}{{println .}}{{end}}' "$image" \
    | grep -Eq "^(${WARMUP_VARIABLES})=" && status=1
report "$status" "no warmup variable in the image environment"

status=0
docker history --no-trunc --format '{{.CreatedBy}}' "$image" \
    | grep -E "^(ENV|ARG) .*(${WARMUP_VARIABLES}|${PLACEHOLDER_HOST})" > /dev/null && status=1
report "$status" "no warmup value persisted by ENV or ARG"

status=0
in_image 'test ! -s .env && test ! -e .env.local && ! ls config/jwt/*.pem > /dev/null 2>&1' || status=$?
report "$status" "no .env value and no JWT key in the image"

status=0
in_image 'php -r "exit(php_ini_loaded_file() === false ? 1 : 0);"' || status=$?
report "$status" "a php.ini is loaded"

status=0
in_image 'test "$(php -r "echo ini_get(\"zend.assertions\");")" = "-1"' || status=$?
report "$status" "assertions are off in the CLI"

status=0
in_image 'test "$(php -r "echo ini_get(\"opcache.jit\");")" = "tracing"' || status=$?
report "$status" "the JIT is set to tracing in the CLI"

status=0
in_image 'test "$(php -r "echo ini_get(\"opcache.jit_buffer_size\");")" = "64M"' || status=$?
report "$status" "the JIT buffer stays at 64M"

status=0
in_image 'test "$(php -r "echo ini_get(\"opcache.validate_timestamps\");")" = "0"' || status=$?
report "$status" "php-prod.ini still overrides the php.ini"

status=0
in_image 'test "$(php -r "echo ini_get(\"display_errors\");")" != "1"' || status=$?
report "$status" "errors are not displayed to clients"

probe_context="$(mktemp -d)"
cat > "$probe_context/probe.php" <<'PHP'
<?php
$jit = opcache_get_status(false)['jit'] ?? [];
echo json_encode([
    'sapi' => PHP_SAPI,
    'ini' => php_ini_loaded_file() !== false,
    'assertions' => ini_get('zend.assertions'),
    'jit' => ini_get('opcache.jit'),
    'jitOn' => $jit['on'] ?? false,
]);
PHP
probe_container="evetools-probe-$$"
docker run --detach --rm --name "$probe_container" --entrypoint frankenphp \
    --volume "$probe_context:/probe:ro" "$image" \
    php-server --root /probe --listen :8080 > /dev/null
runtime_answer=""
for _ in $(seq 1 50); do
    runtime_answer="$(docker exec "$probe_container" php -r 'echo @file_get_contents("http://127.0.0.1:8080/probe.php");' 2> /dev/null || true)"
    [[ -n "$runtime_answer" ]] && break
    sleep 0.2
done
docker rm --force "$probe_container" > /dev/null 2>&1 || true
rm -rf "$probe_context"

status=0
[[ "$runtime_answer" == '{"sapi":"frankenphp","ini":true,"assertions":"-1","jit":"tracing","jitOn":true}' ]] || status=1
report "$status" "the FrankenPHP runtime loads the php.ini with assertions off and the JIT on"

status=0
in_image 'test "$DOCTRINE_DEPRECATIONS" = disabled' || status=$?
report "$status" "Doctrine deprecations are disabled in the image environment"

status=0
in_image "php -r 'require \"vendor/autoload.php\"; \$_ENV[\"DOCTRINE_DEPRECATIONS\"] = \$_SERVER[\"DOCTRINE_DEPRECATIONS\"] ??= \"trigger\"; Doctrine\\Deprecations\\Deprecation::trigger(\"doctrine/orm\", \"https://example.invalid\", \"probe\"); exit([] === Doctrine\\Deprecations\\Deprecation::getTriggeredDeprecations() ? 0 : 1);'" || status=$?
report "$status" "a Doctrine deprecation is neither tracked nor triggered after the framework boot"

status=0
in_image "php bin/console debug:container monolog.handler.deprecation --env=prod > /dev/null 2>&1" && status=1
report "$status" "no production log handler is dedicated to the deprecation channel"

status=0
in_image 'test -d vendor/symfony/web-profiler-bundle' || status=$?
report "$status" "the profiler bundle is installed without dev dependencies"

status=0
in_image "grep -q '_profiler_home' var/cache/prod/url_generating_routes.php" || status=$?
report "$status" "the profiler routes are registered in production"

status=0
in_image 'php bin/console debug:container "Symfony\Component\HttpKernel\Profiler\Profiler" --env=prod > /dev/null 2>&1' || status=$?
report "$status" "the profiler service is reachable as Profiler::class in production"

git ls-files -z --cached --others --exclude-standard \
    | xargs -0 -I{} cp --parents --no-dereference {} "$broken_context"
cat > "$broken_context/config/packages/zz_broken_warmup.yaml" <<'YAML'
framework:
    router:
        default_uri: '%env(VARIABLE_NO_BUILD_PROVIDES)%'
YAML
status=0
docker build --quiet --tag "${image}-broken" "$broken_context" > /dev/null 2>&1 && status=1
report "$status" "a broken cache warmup fails the build"

if ((failures > 0)); then
    echo "${failures} check(s) failed"
    exit 1
fi
echo "all checks passed"
