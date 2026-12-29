#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"
[[ -x /start-container.sh ]] || { echo "Railpack PHP startup script missing" >&2; exit 1; }

export QUEUE_CONNECTION=database
export DB_QUEUE_RETRY_AFTER="${DB_QUEUE_RETRY_AFTER:-120}"
(( DB_QUEUE_RETRY_AFTER > 90 )) || { echo "DB_QUEUE_RETRY_AFTER must exceed 90" >&2; exit 1; }

if [[ ${FCM_ENABLED:-false} == true || ${FCM_ENABLED:-} == 1 ]]; then
    : "${FCM_CREDENTIALS_BASE64:?Set Firebase credentials in Railway}"
    export FCM_CREDENTIALS_PATH="$PWD/storage/app/private/firebase-service-account.json"
    mkdir -p storage/app/private
    tmp=$(mktemp storage/app/private/.firebase.XXXXXX)
    trap 'rm -f "$tmp"' EXIT
    printf '%s' "$FCM_CREDENTIALS_BASE64" | base64 --decode > "$tmp"
    php -r '$v=json_decode(file_get_contents($argv[1]),true); if(empty($v["client_email"]) || empty($v["private_key"])) { fwrite(STDERR,"Invalid Firebase credentials\n"); exit(1); }' "$tmp"
    mv -f "$tmp" "$FCM_CREDENTIALS_PATH"
    trap - EXIT
fi
unset FCM_CREDENTIALS_BASE64
php artisan config:clear

echo "Starting Railpack web server"
/start-container.sh &
web=$!
echo "Starting Laravel database queue worker"
php artisan queue:work database --tries=3 --timeout=90 --sleep=3 -v &
worker=$!

shutdown() {
    trap - TERM INT
    kill -TERM "$worker" "$web" 2>/dev/null || true
    wait "$worker" || true
    wait "$web" || true
}
trap 'shutdown; exit 0' TERM INT
# Railway's On Failure policy restarts both processes if either exits.
wait -n "$web" "$worker" || true
echo "Web server or queue worker stopped unexpectedly" >&2
shutdown
exit 1
