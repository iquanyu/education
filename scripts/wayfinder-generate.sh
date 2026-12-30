#!/usr/bin/env bash
set -euo pipefail

LOCK_DIR="${TMPDIR:-/tmp}/edu-wayfinder.lock"
mkdir -p "$(dirname "$LOCK_DIR")"

if ! mkdir "$LOCK_DIR" 2>/dev/null; then
    # Another generate is already running; skip to avoid filesystem races.
    exit 0
fi

cleanup() {
    rmdir "$LOCK_DIR" 2>/dev/null || true
}
trap cleanup EXIT

# Stale route:cache omits newly added endpoints (e.g. payments.refund) from generated TS.
if [[ -d bootstrap/cache ]]; then
    shopt -s nullglob
    route_cache_files=(bootstrap/cache/routes*.php)
    shopt -u nullglob
    if ((${#route_cache_files[@]} > 0)); then
        php artisan route:clear >/dev/null 2>&1 || true
    fi
fi

# Always generate form helpers — vite formVariants: true depends on them.
# Bare `php artisan wayfinder:generate` (or this script without flags) used to
# drop `.form()` and break Login / ForgotPassword / 2FA pages.
args=("$@")
has_with_form=0
for arg in "${args[@]+"${args[@]}"}"; do
    if [[ "$arg" == "--with-form" ]]; then
        has_with_form=1
        break
    fi
done
if [[ $has_with_form -eq 0 ]]; then
    args+=(--with-form)
fi

php artisan wayfinder:generate "${args[@]}"
