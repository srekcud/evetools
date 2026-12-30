#!/usr/bin/env bash
set -euo pipefail

tool_directory="$(cd "$(dirname "$(readlink -f "${BASH_SOURCE[0]}")")" && pwd)"
readonly tool_directory
readonly deploy_directory="${EVETOOLS_DIR:-/opt/evetools}"
readonly image_repository=ghcr.io/srekcud/evetools-app
readonly excimer_package=excimer-1.2.8
readonly container_name=evetools-profile-2071
readonly build_container_name=evetools-profile-2071-build
readonly minimum_available_memory_mebibytes=1024
readonly minimum_compose_version=2.24.0
readonly removal_wait_attempts=5
readonly removal_wait_seconds=2
readonly session_settings="-c default_transaction_read_only=on -c statement_timeout=120000 -c idle_in_transaction_session_timeout=60000"
readonly database_application_name="evetools-profile-2071"
readonly numeric_pattern='^[0-9]+$'
readonly path_pattern='^[A-Za-z0-9_/.-]+$'

usage() {
    cat >&2 <<'USAGE'
usage: run.sh projects
       run.sh check
       run.sh profile --project=ID_OR_NAME [--project=...] [--reads=bom,place-actions,sourcing-decisions]
                      [--passes=4] [--period-ms=1] [--speedscope]
       run.sh verify-clean

environment: EVETOOLS_DIR (default /opt/evetools), PROFILE_OUT (default ~/evetools-profile-<date>),
             EVE_CHARACTER_ID (main character of the project owner, default: first ADMIN_CHARACTER_IDS)
USAGE
    exit 64
}

require_compose_version() {
    local installed
    installed="$(docker compose version --short | sed 's/^v//')"
    if [[ "$(printf '%s\n%s\n' "$minimum_compose_version" "$installed" | sort -V | head -n 1)" != "$minimum_compose_version" ]]; then
        echo "docker compose ${installed} is older than ${minimum_compose_version} (profile.compose.yml needs the !override tag)" >&2
        exit 69
    fi
}

available_memory_mebibytes() {
    awk '/^MemAvailable:/ { print int($2 / 1024) }' /proc/meminfo
}

volume_names() {
    docker volume ls --quiet | sort
}

leftover_containers() {
    docker ps --all --quiet --filter "name=^${container_name}"
}

verify_clean() {
    local leftovers attempts=0
    leftovers="$(leftover_containers)"
    while [[ -n "$leftovers" && $attempts -lt $removal_wait_attempts ]]; do
        sleep "$removal_wait_seconds"
        leftovers="$(leftover_containers)"
        attempts=$((attempts + 1))
    done
    if [[ -n "$leftovers" ]]; then
        echo "leftover profiling containers: ${leftovers}" >&2
        echo "remove with: docker rm --force --volumes ${container_name} ${build_container_name}" >&2
        return 1
    fi
    echo "no leftover profiling container; volumes on the host: $(volume_names | wc -l)"
}

build_excimer() {
    local output_directory="$1" image="$2"
    local extension_directory="${output_directory}/ext"
    if [[ -f "${extension_directory}/excimer.so" ]]; then
        echo "==> excimer: reusing ${extension_directory}/excimer.so"
        return
    fi
    echo "==> excimer: compiling ${excimer_package} in a container without secrets, database or volumes"
    docker run --rm --name "$build_container_name" --entrypoint sh \
        --volume "${extension_directory}:/ext" \
        "$image" -c "
            set -eu
            IPE_PROCESSOR_COUNT=1 install-php-extensions ${excimer_package} > /ext/install.log 2>&1 || { tail -n 20 /ext/install.log >&2; exit 1; }
            cp \"\$(php -r 'echo ini_get(\"extension_dir\");')/excimer.so\" /ext/excimer.so
        "
}

run_in_throwaway_container() {
    local output_directory="$1" needs_excimer="$2"
    shift 2

    cd "$deploy_directory"
    APP_VERSION="$(cat .deployed-version)"
    export APP_VERSION
    local image="${image_repository}:${APP_VERSION}"
    local compose=(docker compose -f docker-compose.yaml -f docker-compose.prod.yml -f "${tool_directory}/profile.compose.yml")

    echo "==> image: ${image}"
    echo "==> output: ${output_directory}"
    echo "==> available memory: $(available_memory_mebibytes) MiB, load: $(cut -d' ' -f1-3 /proc/loadavg)"

    local volumes_before run_status=0
    volumes_before="$(volume_names)"

    if [[ "$needs_excimer" == yes ]]; then
        build_excimer "$output_directory" "$image"
    fi

    "${compose[@]}" run --rm --no-deps -T \
        --name "$container_name" \
        --entrypoint sh \
        --volume "${tool_directory}:/profile:ro" \
        --volume "${output_directory}:/out" \
        --volume "${output_directory}/ext:/ext:ro" \
        --env PGOPTIONS="$session_settings" \
        --env PGAPPNAME="$database_application_name" \
        --env APP_DEBUG=0 \
        --env LOCK_DSN=flock \
        --env MESSENGER_TRANSPORT_DSN=in-memory:// \
        --env MERCURE_URL=http://127.0.0.1:1/.well-known/mercure \
        --env ESI_BASE_URL=http://127.0.0.1:1 \
        app /profile/container.sh "$@" 2> >(tee "${output_directory}/container.stderr.log" | grep --line-buffered -v '^{"message"' >&2) || run_status=$?

    local added_volumes
    added_volumes="$(comm -13 <(echo "$volumes_before") <(volume_names))"
    if [[ -n "$added_volumes" ]]; then
        echo "!! new volumes on the host, check them and remove each with docker volume rm <name>:" >&2
        echo "$added_volumes" >&2
    fi
    verify_clean || run_status=$?
    return "$run_status"
}

main() {
    [[ $# -ge 1 ]] || usage
    local command="$1"
    shift

    case "$command" in
        verify-clean)
            verify_clean
            return
            ;;
        projects | check | profile) ;;
        *) usage ;;
    esac

    require_compose_version
    [[ -r "${deploy_directory}/.deployed-version" ]] || { echo "no .deployed-version in ${deploy_directory}: set EVETOOLS_DIR" >&2; exit 66; }
    if [[ -n "${EVE_CHARACTER_ID:-}" && ! "$EVE_CHARACTER_ID" =~ $numeric_pattern ]]; then
        echo "EVE_CHARACTER_ID must be a number" >&2
        exit 64
    fi
    local memory
    memory="$(available_memory_mebibytes)"
    if ((memory < minimum_available_memory_mebibytes)); then
        echo "only ${memory} MiB available, ${minimum_available_memory_mebibytes} needed: not starting" >&2
        exit 75
    fi

    local output_directory="${PROFILE_OUT:-$HOME/evetools-profile-$(date +%F-%H%M)}"
    if [[ ! "$output_directory" =~ $path_pattern ]]; then
        echo "PROFILE_OUT may only contain letters, digits and _ / . -" >&2
        exit 64
    fi
    umask 077
    mkdir -p "$output_directory/ext"
    output_directory="$(cd "$output_directory" && pwd)"

    local driver_arguments=("$command" "$@")
    if [[ -n "${EVE_CHARACTER_ID:-}" ]]; then
        driver_arguments+=("--eve-character-id=${EVE_CHARACTER_ID}")
    fi
    local needs_excimer=yes
    [[ "$command" == projects ]] && needs_excimer=no
    run_in_throwaway_container "$output_directory" "$needs_excimer" "${driver_arguments[@]}"
}

main "$@"
