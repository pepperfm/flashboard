#!/usr/bin/env bash
set -eu

host=$(mktemp -d)
cleanup() {
    rm -rf "$host"
}
trap cleanup EXIT
trap 'exit 0' TERM INT
export FLASHBOARD_BROWSER_ROOT="$host"
export APP_ENV=testing
export APP_KEY="base64:$(openssl rand -base64 32)"
export DB_CONNECTION=sqlite
export DB_DATABASE="$host/database.sqlite"
export SESSION_DRIVER=file
export CACHE_STORE=array
export LOG_CHANNEL=stderr

mkdir -p "$host/bootstrap/cache" "$host/public/vendor/flashboard" "$host/storage/framework/sessions" "$host/storage/framework/views"
touch "$DB_DATABASE" "$host/public/favicon.ico"
ln -s "$PWD/public/build" "$host/public/vendor/flashboard/build"
php -S 127.0.0.1:18962 -t "$host/public" tests/browser/router.php
