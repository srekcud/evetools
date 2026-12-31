#!/usr/bin/env bash
set -euo pipefail

readonly BASE_IMAGE="${BASE_IMAGE:-evetools-base:latest}"
readonly POSTGRES_IMAGE=postgres:16-alpine
readonly SHELLCHECK_IMAGE=koalaman/shellcheck:stable
readonly READY_TIMEOUT_SECONDS=60
readonly FIXTURE_REFERENCE=bbbbbbbb
readonly FINDER_METHOD='App\Service\Industry\Blueprint\OriginalBlueprintFinder::visibleBlueprintsOf'
readonly FAKE_COMPOSE_VERSION_ACCEPTED=v2.30.0
readonly FAKE_COMPOSE_VERSION_REFUSED=v2.20.0
readonly EXIT_USAGE=64
readonly EXIT_NO_DEPLOYED_VERSION=66
readonly EXIT_OLD_COMPOSE=69

cd "$(dirname "$(readlink -f "${BASH_SOURCE[0]}")")/../.."

tool_directory="$PWD/tools/profile-prod-reads"
fixture_directory="$PWD/tests/infra/fixtures/profile-prod-reads"
suffix="$$"
network="evetools-profile-test-${suffix}"
postgres="evetools-profile-test-pg-${suffix}"
workspace="$(mktemp -d)"
failures=0

cleanup() {
    docker rm --force "$postgres" > /dev/null 2>&1 || true
    docker network rm "$network" > /dev/null 2>&1 || true
    rm -rf "$workspace"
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

contains() {
    grep -qF -- "$2" <<< "$1"
}

absent() {
    ! grep -qF -- "$2" <<< "$1"
}

check_text() {
    local status=0
    "$1" "$2" "$3" || status=$?
    report "$status" "$4"
}

shellcheck_status=0
docker run --rm --volume "${tool_directory}:/mnt:ro" "$SHELLCHECK_IMAGE" /mnt/run.sh /mnt/container.sh > /dev/null || shellcheck_status=$?
report "$shellcheck_status" "run.sh and container.sh pass shellcheck"

report_text="$(python3 -I "$tool_directory/analyze.py" "$fixture_directory" --reference "$FIXTURE_REFERENCE" --top 4)"
check_text contains "$report_text" '| bom | Slow (aaaaaaaa) | 5 000 | 500 | 400 | 57 |' "analyze: the summary shows the warm wall, the ESI artefact, the SQL time and the query count"
check_text contains "$report_text" 'Shares are against 4 500 ms' "analyze: the ESI artefact is removed from the wall the shares are computed on"
check_text contains "$report_text" "| \`${FINDER_METHOD}\` | 3 000 | 67% |" "analyze: the deepest App frame owns the time of its vendor calls"
check_text absent "$report_text" 'Stopwatch::measure' "analyze: the timing wrappers never own time"
check_text absent "$report_text" 'ColdOnly' "analyze: the cold pass stays out of the warm tables"
check_text contains "$report_text" "| \`${FINDER_METHOD}\` | 2 800 | 3 000 | 200 |" "analyze: the comparison lists the methods that grew against the reference"
check_text contains "$report_text" 'Repeated statement (120 calls' "analyze: a statement repeated 30 times or more is flagged"
check_text contains "$report_text" 'corporation_id = ?' "analyze: literals are replaced in statements"
check_text absent "$report_text" '98000001' "analyze: no literal value survives in statements"

mkdir -p "$workspace/bin" "$workspace/server"
cat > "$workspace/bin/docker" <<'FAKE'
#!/usr/bin/env bash
line="$*"
echo "${line//$'\n'/ }" >> "$FAKE_DOCKER_LOG"
if [[ "$1 $2" == "compose version" ]]; then
    echo "$FAKE_COMPOSE_VERSION"
fi
FAKE
chmod +x "$workspace/bin/docker"
echo V0.99 > "$workspace/server/.deployed-version"

run_fake() {
    local version="$1"
    shift
    : > "$workspace/docker.log"
    PATH="$workspace/bin:$PATH" FAKE_DOCKER_LOG="$workspace/docker.log" FAKE_COMPOSE_VERSION="$version" \
        EVETOOLS_DIR="$workspace/server" PROFILE_OUT="$workspace/out" "$tool_directory/run.sh" "$@" > "$workspace/run.out" 2>&1
}

status=0
run_fake "$FAKE_COMPOSE_VERSION_ACCEPTED" profile --project=Leviathan --passes=2 || status=$?
report "$status" "run.sh profile launches the container with a fake docker"
launch="$(grep ' run ' "$workspace/docker.log" || true)"
for expected in \
    'docker-compose.prod.yml' \
    '--name evetools-profile-2071 ' \
    "--volume ${workspace}/out/ext:/ext:ro" \
    "${tool_directory}/profile.compose.yml" \
    ' run --rm --no-deps -T' \
    "--volume ${tool_directory}:/profile:ro" \
    '--env PGOPTIONS=-c default_transaction_read_only=on' \
    '--env MESSENGER_TRANSPORT_DSN=in-memory://' \
    '--env LOCK_DSN=flock' \
    '--env ESI_BASE_URL=http://127.0.0.1:1' \
    '--env MERCURE_URL=http://127.0.0.1:1/' \
    ' app /profile/container.sh profile --project=Leviathan --passes=2'; do
    check_text contains "$launch" "$expected" "run.sh: the throwaway container is started with ${expected}"
done
check_text absent "$launch" 'service-ports' "run.sh: no port of the service is published"

build="$(grep '^run --rm --name evetools-profile-2071-build' "$workspace/docker.log" || true)"
check_text contains "$build" 'excimer-1.2.8' "run.sh: Excimer is compiled with a pinned version"
check_text contains "$build" "--volume ${workspace}/out/ext:/ext" "run.sh: the compilation only sees the extension folder"
check_text absent "$build" '--env' "run.sh: the compilation container receives no environment variable"
check_text absent "$build" '--network' "run.sh: the compilation container joins no production network"
check_text absent "$build" 'PGOPTIONS' "run.sh: the compilation container has no database settings"
check_text absent "$build" 'jwt' "run.sh: the compilation container has no key"

override="$(cat "$tool_directory/profile.compose.yml")"
check_text contains "$override" '- 127.0.0.1' "profile.compose.yml: the DNS of the container points nowhere"
check_text contains "$override" '"login.eveonline.com:127.0.0.1"' "profile.compose.yml: the SSO host is redirected to the loopback"
check_text contains "$override" '"esi.evetech.net:127.0.0.1"' "profile.compose.yml: the ESI host is redirected to the loopback"
check_text contains "$override" 'cpus: "1"' "profile.compose.yml: the container is limited to one CPU"
check_text contains "$override" 'init: true' "profile.compose.yml: an init process forwards the interrupt to PHP"
check_text absent "$override" 'caddy' "profile.compose.yml: the shared Caddy volumes are not mounted"
mount_count="$(grep -c '^      - \./' "$tool_directory/profile.compose.yml")"
status=0
[[ "$mount_count" == 1 ]] || status=1
report "$status" "profile.compose.yml: the key folder is the only mount kept from the service"

status=0
run_fake "$FAKE_COMPOSE_VERSION_REFUSED" projects || status=$?
[[ "$status" == "$EXIT_OLD_COMPOSE" ]] && status=0 || status=1
report "$status" "run.sh refuses a Docker Compose older than the !override support"

status=0
run_fake "$FAKE_COMPOSE_VERSION_ACCEPTED" unknown || status=$?
[[ "$status" == "$EXIT_USAGE" ]] && status=0 || status=1
report "$status" "run.sh rejects an unknown command"

rm -f "$workspace/server/.deployed-version"
status=0
run_fake "$FAKE_COMPOSE_VERSION_ACCEPTED" projects || status=$?
[[ "$status" == "$EXIT_NO_DEPLOYED_VERSION" ]] && status=0 || status=1
report "$status" "run.sh stops without a deployed version"

session_settings="$(sed -n 's/^readonly session_settings="\(.*\)"$/\1/p' "$tool_directory/run.sh")"

status=0
docker run --rm --entrypoint sh --volume "${tool_directory}:/profile:ro" "$BASE_IMAGE" -c 'php -l /profile/driver.php' > /dev/null || status=$?
report "$status" "driver.php has no syntax error on the PHP of the base image"

status=0
guard_answer="$(docker run --rm --entrypoint php --volume "${tool_directory}:/profile:ro" "$BASE_IMAGE" /profile/driver.php check 2>&1)" || status=$?
[[ "$status" == 1 ]] && contains "$guard_answer" 'can reach the outside' && status=0 || status=1
report "$status" "driver.php refuses to start when the SSO host resolves outside the container"

status=0
open_answer="$(docker run --rm --entrypoint php --add-host login.eveonline.com:127.0.0.1 --add-host esi.evetech.net:127.0.0.1 --volume "${tool_directory}:/profile:ro" "$BASE_IMAGE" /profile/driver.php check 2>&1)" || status=$?
[[ "$status" != 0 ]] && absent "$open_answer" 'can reach the outside' && status=0 || status=1
report "$status" "driver.php goes past the egress guard when both hosts resolve to the loopback"

selectors_of() {
    docker run --rm --entrypoint php --volume "${tool_directory}:/profile:ro" --volume "${fixture_directory}:/fixture:ro" "$BASE_IMAGE" /fixture/probe-options.php profile "$@" 2>&1
}

status=0
[[ "$(selectors_of --project=Leviathan)" == '["Leviathan"]' ]] || status=1
report "$status" "driver.php reads one --project as one selector"

status=0
[[ "$(selectors_of --project=Leviathan,Nomad)" == '["Leviathan","Nomad"]' ]] || status=1
report "$status" "driver.php reads a comma separated --project as several selectors"

status=0
repeated_answer="$(selectors_of --project=Leviathan --project=Nomad)"
[[ "$repeated_answer" == '["Leviathan","Nomad"]' ]] || status=1
report "$status" "driver.php keeps every repeated --project (got ${repeated_answer})"

status=0
mixed_answer="$(selectors_of --project=Leviathan,Nomad --passes=2 --project=Cargo)"
[[ "$mixed_answer" == '["Leviathan","Nomad","Cargo"]' ]] || status=1
report "$status" "driver.php appends a repeated --project to a comma separated one (got ${mixed_answer})"

docker network create "$network" > /dev/null
docker run --detach --name "$postgres" --network "$network" --network-alias pg --tmpfs /var/lib/postgresql/data \
    --env POSTGRES_PASSWORD=probe "$POSTGRES_IMAGE" > /dev/null
ready=1
for _ in $(seq 1 "$READY_TIMEOUT_SECONDS"); do
    if docker exec "$postgres" pg_isready --username postgres > /dev/null 2>&1; then
        ready=0
        break
    fi
    sleep 1
done
report "$ready" "a throwaway PostgreSQL is ready"

answer="$(docker run --rm --network "$network" --env PGOPTIONS="$session_settings" --volume "${fixture_directory}:/fixture:ro" --entrypoint php "$BASE_IMAGE" /fixture/probe-read-only.php 2> /dev/null || true)"
status=0
[[ "$answer" == '["on",1,"25006"]' ]] || status=1
report "$status" "with the session settings of run.sh a read works and a write fails with SQLSTATE 25006 (got ${answer})"

excimer_answer="$(docker run --rm --entrypoint sh "$BASE_IMAGE" -c '
IPE_PROCESSOR_COUNT=1 install-php-extensions excimer > /tmp/install.log 2>&1 || { tail -n 5 /tmp/install.log; exit 1; }
php -r "
\$profiler = new ExcimerProfiler();
\$profiler->setPeriod(0.001);
\$profiler->setEventType(EXCIMER_REAL);
\$profiler->start();
usleep(30000);
\$profiler->stop();
echo extension_loaded(\"excimer\") && \$profiler->getLog()->formatCollapsed() !== \"\" ? \"profiled\" : \"empty\";
"
' 2>&1 || true)"
status=0
[[ "$excimer_answer" == profiled ]] || status=1
report "$status" "Excimer compiles on the base image and records a profile (got ${excimer_answer})"

if ((failures > 0)); then
    echo "${failures} check(s) failed"
    exit 1
fi
echo "all checks passed"
