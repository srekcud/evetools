#!/usr/bin/env bash
set -uo pipefail

readonly script_dir="$(cd "$(dirname "$0")" && pwd)"
readonly wt_php="$script_dir/wt-php.sh"
readonly paratest_workers="${GATES_PARATEST_WORKERS:-4}"
readonly loaded_machine_timeout_ms=30000
readonly mutation_threads="${GATES_MUTATION_THREADS:-4}"
readonly mutation_min_covered_msi=80
readonly industry_core_paths=(src/Industry/Domain src/Industry/Application tests/Unit/Industry infection-core.json5)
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

changed_since_base() {
  local base
  base="$(git -C "$worktree" merge-base HEAD origin/main)"
  ! git -C "$worktree" diff --quiet "$base" -- "$@" \
    || [[ -n "$(git -C "$worktree" ls-files --others --exclude-standard -- "$@")" ]]
}

front_touched() {
  case "$front_mode" in
    --front) return 0 ;;
    --no-front) return 1 ;;
  esac
  changed_since_base frontend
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

mutation_lane() {
  local base
  base="$(git -C "$worktree" merge-base HEAD origin/main)"
  if [[ -n "$(git -C "$worktree" diff --name-only --diff-filter=AM "$base" -- 'src/*.php')" ]]; then
    run_gate mutation "$wt_php" "$worktree" unit -d memory_limit=2G vendor/bin/infection \
      --threads="$mutation_threads" --no-progress --ignore-msi-with-no-mutations \
      --git-diff-lines --git-diff-base="$base" \
      --test-framework-extra-args=--testsuite=Unit \
      --min-covered-msi="$mutation_min_covered_msi"
  fi
  if changed_since_base "${industry_core_paths[@]}"; then
    run_gate msi-core "$wt_php" "$worktree" unit -d memory_limit=2G vendor/bin/infection \
      --configuration=infection-core.json5 --threads="$mutation_threads" --no-progress --with-uncovered
  fi
}

frontend_checks_lane() {
  run_gate lint npm --prefix "$worktree/frontend" run lint
  run_gate build frontend_build
}

php_lane &
mutation_lane &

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
