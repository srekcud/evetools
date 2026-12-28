#!/usr/bin/env bash
set -uo pipefail

readonly script_dir="$(cd "$(dirname "$0")" && pwd)"
readonly wt_php="$script_dir/wt-php.sh"
readonly paratest_workers="${GATES_PARATEST_WORKERS:-4}"
readonly loaded_machine_timeout_ms=30000
readonly build_outputs=(frontend/tsconfig.tsbuildinfo frontend/tsconfig.node.tsbuildinfo frontend/vite.config.js)

usage() {
  echo "usage: $0 <worktree> [--front|--no-front]" >&2
  exit 64
}

[[ $# -ge 1 && $# -le 2 ]] || usage
worktree="$(cd "$1" && pwd)" || usage
front_mode="${2:-auto}"
[[ "$front_mode" == auto || "$front_mode" == --front || "$front_mode" == --no-front ]] || usage

readonly log_dir="$worktree/.claude/state/gates"
rm -rf "$log_dir"
mkdir -p "$log_dir"

front_touched() {
  case "$front_mode" in
    --front) return 0 ;;
    --no-front) return 1 ;;
  esac
  local base
  base="$(git -C "$worktree" merge-base HEAD origin/main)"
  ! git -C "$worktree" diff --quiet "$base" -- frontend \
    || [[ -n "$(git -C "$worktree" ls-files --others --exclude-standard -- frontend)" ]]
}

run_gate() {
  local name="$1"
  shift
  local started
  started="$(date +%s)"
  "$@" > "$log_dir/$name.log" 2>&1
  local exit_code=$?
  echo "$name $exit_code $(( $(date +%s) - started ))" > "$log_dir/$name.result"
}

frontend_build() {
  npm --prefix "$worktree/frontend" run build
  local exit_code=$?
  git -C "$worktree" checkout -- "${build_outputs[@]}"
  return "$exit_code"
}

started="$(date +%s)"

php_lane() {
  if [[ -n "${TEST_TOKEN:-}" ]]; then
    run_gate phpunit "$wt_php" "$worktree" integration vendor/bin/phpunit --no-coverage
  else
    run_gate phpunit "$wt_php" "$worktree" integration vendor/bin/paratest --processes="$paratest_workers" --no-coverage
  fi
  run_gate phpstan "$wt_php" "$worktree" phpstan
  run_gate deptrac "$wt_php" "$worktree" unit vendor/bin/deptrac analyse --no-progress
}

frontend_checks_lane() {
  run_gate lint npm --prefix "$worktree/frontend" run lint
  run_gate build frontend_build
}

php_lane &

if front_touched; then
  if [[ ! -d "$worktree/frontend/node_modules" ]]; then
    npm --prefix "$worktree/frontend" ci --no-audit --no-fund > "$log_dir/npm-ci.log" 2>&1 \
      || { echo "npm ci a échoué, voir $log_dir/npm-ci.log" >&2; wait; exit 1; }
  fi
  run_gate vitest npm --prefix "$worktree/frontend" test -- --testTimeout="$loaded_machine_timeout_ms" --hookTimeout="$loaded_machine_timeout_ms" &
  frontend_checks_lane &
fi

wait

failed=0
printf '%-8s %-4s %s\n' gate rc durée
for result in "$log_dir"/*.result; do
  read -r name exit_code duration < "$result"
  printf '%-8s %-4s %ss\n' "$name" "$exit_code" "$duration"
  [[ "$exit_code" == 0 ]] || { failed=1; echo "  log : $log_dir/$name.log"; }
done
echo "total $(( $(date +%s) - started ))s"
exit "$failed"
