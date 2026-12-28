#!/usr/bin/env bash
set -euo pipefail

readonly POSTGRES_IMAGE=postgres:16-alpine
readonly REDIS_IMAGE=redis:7-alpine
readonly PUBLIC_ROUTE=/api/me
readonly EXPECTED_STATUS=401
readonly PARALLEL_REQUESTS=24
readonly WORKER_COUNT=8
readonly WORKER_LOOP_LIMIT=500
readonly REQUESTS_PAST_THE_LOOP_LIMIT=$((WORKER_COUNT * WORKER_LOOP_LIMIT))
readonly READY_TIMEOUT_SECONDS=60

cd "$(dirname "$(readlink -f "${BASH_SOURCE[0]}")")/../.."

suffix="$$"
image="evetools-app:worker-${suffix}"
network="evetools-worker-${suffix}"
postgres="evetools-worker-pg-${suffix}"
redis="evetools-worker-redis-${suffix}"
app="evetools-worker-app-${suffix}"
failures=0

cleanup() {
    docker rm --force "$app" "$postgres" "$redis" > /dev/null 2>&1 || true
    docker network rm "$network" > /dev/null 2>&1 || true
    docker image rm --force "$image" > /dev/null 2>&1 || true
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

app_address() {
    docker inspect --format '{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}' "$app"
}

wait_until_serving() {
    local deadline=$((SECONDS + READY_TIMEOUT_SECONDS))
    until curl --silent --output /dev/null "http://$(app_address)/health"; do
        ((SECONDS < deadline)) || return 1
        sleep 0.2
    done
}

statuses_of_parallel_requests() {
    local count="$1"
    local address
    address="$(app_address)"
    seq 1 "$count" | xargs -P 8 -I{} curl --silent --output /dev/null --write-out '%{http_code}\n' "http://${address}${PUBLIC_ROUTE}" | sort | uniq -c | tr -s ' ' | tr '\n' ' '
}

start_app() {
    docker rm --force "$app" > /dev/null 2>&1 || true
    docker run --detach --name "$app" --network "$network" --cpus 2 --memory 1536m \
        --env APP_ENV=prod --env APP_SECRET=worker-check-secret-worker-check-secret \
        --env "DATABASE_URL=postgresql://app:app@${postgres}:5432/app?serverVersion=16" \
        --env "REDIS_URL=redis://${redis}:6379" \
        --env MESSENGER_TRANSPORT_DSN=in-memory:// --env LOCK_DSN=flock \
        --env DEFAULT_URI=http://localhost --env ESI_BASE_URL=http://127.0.0.1:1/latest --env CORS_ALLOW_ORIGIN=x \
        --env EVE_CLIENT_ID=x --env EVE_CLIENT_SECRET=x --env EVE_CALLBACK_URL=http://localhost/callback \
        --env ESI_TOKEN_ENCRYPTION_KEY=AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= \
        --env JWT_PASSPHRASE=x --env JWT_SECRET_KEY=/app/config/jwt/private.pem --env JWT_PUBLIC_KEY=/app/config/jwt/public.pem \
        --env ADMIN_CHARACTER_IDS=1 \
        --env MERCURE_URL=http://127.0.0.1/.well-known/mercure --env MERCURE_PUBLIC_URL=http://localhost/.well-known/mercure \
        --env MERCURE_RESOURCE_IDENTIFIER=https://localhost \
        --env MERCURE_JWT_SECRET=0123456789abcdef0123456789abcdef \
        --env MERCURE_PUBLISHER_JWT_KEY=0123456789abcdef0123456789abcdef \
        --env MERCURE_SUBSCRIBER_JWT_KEY=0123456789abcdef0123456789abcdef \
        --env VAPID_PUBLIC_KEY=x --env VAPID_PRIVATE_KEY=x --env VAPID_SUBJECT=mailto:worker@check.invalid \
        "$image" > /dev/null
    wait_until_serving
}

docker build --quiet --tag "$image" . > /dev/null
docker network create "$network" > /dev/null
docker run --detach --name "$postgres" --network "$network" --env POSTGRES_USER=app --env POSTGRES_PASSWORD=app --env POSTGRES_DB=app "$POSTGRES_IMAGE" > /dev/null
docker run --detach --name "$redis" --network "$network" "$REDIS_IMAGE" > /dev/null
until docker exec "$postgres" pg_isready --username app --quiet; do sleep 0.5; done

start_app
status=0
docker logs "$app" 2>&1 | grep -Eq '"msg":"FrankenPHP started[^}]*"worker_threads":[1-9]' || status=1
report "$status" "FrankenPHP started worker threads"

status=0
cold_start_statuses="$(statuses_of_parallel_requests 10)"
[[ "$cold_start_statuses" == " 10 ${EXPECTED_STATUS} " ]] || status=1
report "$status" "10 parallel requests on a cold container all answer ${EXPECTED_STATUS} (${cold_start_statuses})"

status=0
looping_statuses="$(statuses_of_parallel_requests "$REQUESTS_PAST_THE_LOOP_LIMIT")"
[[ "$looping_statuses" == " ${REQUESTS_PAST_THE_LOOP_LIMIT} ${EXPECTED_STATUS} " ]] || status=1
report "$status" "${REQUESTS_PAST_THE_LOOP_LIMIT} requests, enough for a worker to reach its loop limit, all answer ${EXPECTED_STATUS} (${looping_statuses})"

docker exec "$postgres" psql --username app --dbname app --tuples-only --command \
    "select count(pg_terminate_backend(pid)) from pg_stat_activity where datname = 'app' and pid <> pg_backend_pid()" > /dev/null
status=0
reconnect_statuses="$(statuses_of_parallel_requests "$PARALLEL_REQUESTS")"
[[ "$reconnect_statuses" == " ${PARALLEL_REQUESTS} ${EXPECTED_STATUS} " ]] || status=1
report "$status" "${PARALLEL_REQUESTS} requests after the server closed every connection all answer ${EXPECTED_STATUS} (${reconnect_statuses})"

status=0
[[ "$(docker inspect --format '{{.State.Status}} {{.RestartCount}}' "$app")" == "running 0" ]] || status=1
report "$status" "the container is still running and never restarted"

if ((failures > 0)); then
    echo "${failures} check(s) failed"
    exit 1
fi
echo "all checks passed"
