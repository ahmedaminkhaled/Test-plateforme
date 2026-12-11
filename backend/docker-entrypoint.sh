#!/bin/sh
set -eu

worker_pid=""

cleanup() {
  if [ -n "$worker_pid" ]; then
    kill "$worker_pid" 2>/dev/null || true
  fi
}

trap cleanup INT TERM EXIT

# Laravel's built-in queue worker runs inside this same container.
php artisan queue:work database \
  --sleep=1 \
  --tries=1 \
  --timeout=900 \
  >/tmp/laravel-queue.log 2>&1 &
worker_pid=$!

exec php artisan serve --host=0.0.0.0 --port="${PORT:-8000}"
