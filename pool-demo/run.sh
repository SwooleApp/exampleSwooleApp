#!/usr/bin/env bash
# Runs every scenario of the pool demo in Docker and prints what each one does.
#
#   ./run.sh                 all scenarios
#   ./run.sh old-warmup      one scenario (old-lazy, old-warmup, old-direct, old-tx, new, new-warmup, new-tx)
#
# Needs Docker and a SwooleApp checkout with connection pools next to this repository
# (SWOOLEAPP_DIR, default ../../SwooleApp relative to this folder).
set -euo pipefail

DEMO_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SWOOLEAPP_DIR="$(cd "${SWOOLEAPP_DIR:-$DEMO_DIR/../../SwooleApp}" && pwd)"
IMAGE="${IMAGE:-phpswoole/swoole:6.0-php8.3}"
NET=pool-demo-net
php_run() {
  docker run --rm --network "$NET" -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer -e APP_HOST=pool-demo-app \
    -v "$DEMO_DIR":/demo -v "$SWOOLEAPP_DIR":/swooleapp:ro -w /demo "$IMAGE" "$@"
}

cleanup() {
  docker rm -f pool-demo-app pool-demo-redis >/dev/null 2>&1 || true
  docker network rm "$NET" >/dev/null 2>&1 || true
}
trap cleanup EXIT

cleanup
docker network create "$NET" >/dev/null
docker run -d --rm --name pool-demo-redis --network "$NET" redis:7.4.1-bookworm >/dev/null

if [ ! -f "$DEMO_DIR/vendor/autoload.php" ]; then
  echo "==> composer install (SwooleApp from $SWOOLEAPP_DIR)"
  php_run composer install --no-interaction --quiet
fi

scenario() {
  local name="$1" server="$2" client_mode="$3" title="$4"; shift 4
  echo
  echo "################ $name — $title"
  docker rm -f pool-demo-app >/dev/null 2>&1 || true
  docker run -d --name pool-demo-app --network "$NET" -e REDIS_HOST=pool-demo-redis "$@" \
    -v "$DEMO_DIR":/demo -v "$SWOOLEAPP_DIR":/swooleapp:ro -w /demo "$IMAGE" php "$server" >/dev/null
  php_run php client.php "$client_mode"
  echo "  --- server log:"
  docker logs pool-demo-app 2>&1 | grep -v '^\s*$' | grep -v '^Process started' | sort | uniq -c | sort -rn | head -6 | sed 's/^/  /'
  docker rm -f pool-demo-app >/dev/null
}

run() {
  case "$1" in
    old-lazy)   scenario "$1" old-server.php load "state container, pool untouched in the master (as in exampleSwooleApp)" -e OLD_MODE=lazy ;;
    old-warmup) scenario "$1" old-server.php load "state container, master checks Redis at startup" -e OLD_MODE=warmup ;;
    old-direct) scenario "$1" old-server.php load "state container holds one connection opened in the master" -e OLD_MODE=direct ;;
    old-tx)     scenario "$1" old-server.php tx   "state container, a transaction fails (1 worker, pool of 1)" -e OLD_MODE=lazy -e WORKERS=1 -e POOL_SIZE=1 ;;
    new)        scenario "$1" new-server.php load "connectionPools" ;;
    new-warmup) scenario "$1" new-server.php load "connectionPools, master checks Redis at startup" -e NEW_MODE=warmup ;;
    new-tx)     scenario "$1" new-server.php tx   "connectionPools, a transaction fails (1 worker, pool of 1)" -e WORKERS=1 -e POOL_SIZE=1 ;;
    *) echo "unknown scenario: $1" >&2; exit 1 ;;
  esac
}

if [ "$#" -eq 0 ]; then
  for s in old-lazy old-warmup old-direct old-tx new new-warmup new-tx; do run "$s"; done
else
  for s in "$@"; do run "$s"; done
fi
