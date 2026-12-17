#!/usr/bin/env bash
#
# Run the whole PHPUnit suite, database and HTTP tests included, against throwaway services.
#
#   composer test:isolated                                  # everything CI runs
#   composer test:isolated -- --exclude-group slow          # any PHPUnit arguments
#   composer test:isolated -- phpunit_tests/Repositories
#
# What it sets up, and removes again at the end:
#   - a copy of this checkout, uncommitted changes included, in a temporary folder. The tests and the
#     servers run there, so nothing in your checkout is written to: not .env.local, not jsondata/
#   - a Postgres container on a free port, migrated and marked as a test database
#   - the API and the WebSocket server on free ports, serving that copy
#
# It needs Docker and an installed vendor/ folder. It never touches a server or database that is already
# running, so it can be used in several worktrees at once.
#
# Environment:
#   KEEP_TEST_FILES=1   keep the temporary folder (with its logs/) to look into a failure
#
# A run that is killed (kill -9) can't clean up. Its container and its temporary folder have the same name:
#   docker ps --filter 'name=^litcal-test\.'     # then: docker rm -f -v <name>

set -euo pipefail

cd "$(dirname "$0")/.."

fail() {
    echo "test:isolated: $*" >&2
    exit 1
}

command -v docker > /dev/null || fail "Docker is needed for the test database."
docker info > /dev/null 2>&1 || fail "Docker is installed but not running."
[ -f vendor/autoload.php ] || fail "vendor/ is missing, run 'composer install' first."

WORK="$(mktemp -d "${TMPDIR:-/tmp}/litcal-test.XXXXXXXX")"
CONTAINER=""
API_PID=""
WS_PID=""

cleanup() {
    trap - EXIT INT TERM
    for pid in "$API_PID" "$WS_PID"; do
        if [ -n "$pid" ]; then
            kill -TERM "$pid" 2> /dev/null || true
            wait "$pid" 2> /dev/null || true
        fi
    done
    if [ -n "$CONTAINER" ]; then
        # By name: it exists only if Docker got as far as creating it.
        if docker inspect "$CONTAINER" > /dev/null 2>&1 && ! docker rm -f -v "$CONTAINER" > /dev/null; then
            echo "The test database could not be removed. Remove it with: docker rm -f -v $CONTAINER" >&2
        fi
    fi
    if [ -n "${KEEP_TEST_FILES:-}" ]; then
        echo "The test files are kept in $WORK"
    else
        rm -rf -- "${WORK:?}"
    fi
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

# Two free ports, with four digits: the schemas accept no other port in the links of a localhost response.
read -r API_PORT WS_PORT < <(php -r '
    $ports = range(8100, 9999);
    shuffle($ports);
    $found = [];
    foreach ($ports as $port) {
        // Nothing may answer over IPv6 either: "localhost" can lead there.
        if ($other = @fsockopen("tcp://[::1]", $port, $e, $m, 0.5)) {
            fclose($other);
            continue;
        }
        if ($socket = @stream_socket_server("tcp://127.0.0.1:$port")) {
            fclose($socket);
            $found[] = $port;
            if (count($found) === 2) {
                break;
            }
        }
    }
    echo implode(" ", $found), PHP_EOL;
')
[ -n "$WS_PORT" ] || fail "no free ports between 8100 and 9999."

echo "Copying the checkout to $WORK ..."
# Tracked and new files, without the ignored ones. A file deleted but not committed is listed and skipped.
git ls-files -z --cached --others --exclude-standard \
    | while IFS= read -r -d '' file; do
        if [ -e "$file" ] || [ -L "$file" ]; then printf '%s\0' "$file"; fi
    done \
    | tar --null --files-from=- -cf - \
    | tar -xf - -C "$WORK"
# Links are copied as links. One that leads out of the copy would let the run write somewhere else.
while IFS= read -r -d '' link; do
    case "$(realpath -m -- "$link")" in
        "$(realpath -- "$WORK")" | "$(realpath -- "$WORK")"/*) ;;
        *) fail "${link#"$WORK"/} is a link that leads out of the checkout, remove it first." ;;
    esac
done < <(find "$WORK" -type l -print0)
# A real copy: with a symlinked vendor/, Composer's autoloader would load this checkout's src/.
cp -aL vendor "$WORK/vendor"

# Shows that the database and the API that answer are the ones started here.
TOKEN="$(php -r 'echo bin2hex(random_bytes(16));')"

echo "Starting the test database ..."
# Named before it exists, so that the cleanup can find it even if Docker's answer never arrives.
CONTAINER="$(basename "$WORK")"
docker run -d --rm --name "$CONTAINER" \
    -e POSTGRES_PASSWORD=postgres -e PGUSER=postgres \
    -p 127.0.0.1::5432 \
    --tmpfs /var/lib/postgresql/data \
    postgres:17 -c fsync=off > /dev/null
DB_PORT="$(docker port "$CONTAINER" 5432/tcp | head -n 1 | sed 's/.*://' || true)"
[ -n "$DB_PORT" ] || fail "Docker did not publish the port of the test database."

ready=""
for _ in $(seq 1 60); do
    # Over TCP: while the image initialises itself, Postgres answers on its socket only.
    if docker exec "$CONTAINER" pg_isready -q -h 127.0.0.1 -U postgres 2> /dev/null; then
        ready=1
        break
    fi
    sleep 0.5
done
[ -n "$ready" ] || fail "the test database did not start."
docker exec -i "$CONTAINER" psql -q -U postgres -v ON_ERROR_STOP=1 < scripts/init-db.sql > /dev/null
# The tests refuse to empty a database without this mark (phpunit_tests/Support/TestDatabaseGuard.php).
docker exec "$CONTAINER" psql -q -U postgres -v ON_ERROR_STOP=1 \
    -c "ALTER DATABASE litcal SET litcal.test_database = 'on'" \
    -c "ALTER DATABASE litcal SET litcal.test_run = '$TOKEN'"

# The same settings as CI (.github/workflows/phpunit.yml).
cat .env.example - > "$WORK/.env.local" << EOF

APP_ENV=test
API_PROTOCOL=http
API_HOST=localhost
API_PORT=$API_PORT
API_BASE_PATH=
API_TEST_SERVER_DISPOSABLE=true
UNAUTHENTICATED_RATE_LIMIT=999999
WS_PROTOCOL=ws
WS_HOST=127.0.0.1
WS_PORT=$WS_PORT
DB_HOST=127.0.0.1
DB_PORT=$DB_PORT
DB_NAME=litcal
DB_USER=litcal
DB_PASSWORD=litcal_secure_password
# No Redis: without settings the WebSocket server would try 127.0.0.1:6379, and a Redis running there isn't ours.
# A socket that can't exist: only root can create a folder at the top of the filesystem.
REDIS_SOCKET=/nonexistent/litcal-test-no-redis.sock
EOF

cd "$WORK"
mkdir -p logs

# Everything below runs without the variables of the calling shell. The migrations and the servers let an exported
# variable win over .env.local, so a DB_HOST in the shell could lead them to another database.
ISOLATED=(env -i "PATH=$PATH" "HOME=$HOME" "LANG=${LANG:-C.UTF-8}" "TERM=${TERM:-dumb}" "TMPDIR=${TMPDIR:-/tmp}")

# With a Docker on another machine, the port would lead to whatever database runs on this one.
found="$("${ISOLATED[@]}" php -r '
    try {
        $db = new PDO("pgsql:host=127.0.0.1;port=$argv[1];dbname=litcal", "litcal", "litcal_secure_password");
        echo $db->query("SELECT current_setting(\x27litcal.test_run\x27, true)")->fetchColumn();
    } catch (PDOException) {
    }
' "$DB_PORT")"
[ "$found" = "$TOKEN" ] || fail "the test database can't be reached on port $DB_PORT. Is Docker running on this machine?"

echo "Applying the migrations ..."
"${ISOLATED[@]}" composer --quiet db:migrate

# A file that only our API serves: some tests write through it, so it must not be another server on that port.
rm -f -- public/test-isolated-token.txt
echo "$TOKEN" > public/test-isolated-token.txt

echo "Starting the API on port $API_PORT and the WebSocket server on port $WS_PORT ..."
"${ISOLATED[@]}" PHP_CLI_SERVER_WORKERS=6 php -S "localhost:$API_PORT" -t public > logs/test-api-server.log 2>&1 &
API_PID=$!
"${ISOLATED[@]}" php bin/LitCalTestServer.php > logs/test-ws-server.log 2>&1 &
WS_PID=$!

port_open() {
    php -r 'exit(@fsockopen($argv[1], (int) $argv[2], $e, $m, 1) ? 0 : 1);' "$1" "$2"
}
for server in "localhost:$API_PORT:$API_PID:API" "127.0.0.1:$WS_PORT:$WS_PID:WebSocket server"; do
    IFS=: read -r host port pid name <<< "$server"
    for _ in $(seq 1 60); do
        if port_open "$host" "$port"; then continue 2; fi
        kill -0 "$pid" 2> /dev/null || break
        sleep 0.5
    done
    tail -n 20 logs/test-*-server.log >&2
    fail "the $name did not start."
done

# The tests take whichever address of localhost answers, so each one that answers must be our API.
for address in 127.0.0.1 "[::1]"; do
    if port_open "$address" "$API_PORT"; then
        served="$(php -r 'echo trim((string) @file_get_contents($argv[1]));' "http://$address:$API_PORT/test-isolated-token.txt")"
        [ "$served" = "$TOKEN" ] || fail "another server answers on port $API_PORT, run the command again."
    fi
done
rm -f -- public/test-isolated-token.txt
kill -0 "$WS_PID" 2> /dev/null || fail "the WebSocket server stopped, run the command again."

status=0
# As in CI: some tests skip on a local server that may be out of date, and must fail on this one.
"${ISOLATED[@]}" CI=true vendor/bin/phpunit --display-warnings --exclude-group golden-master-generate "$@" || status=$?
exit "$status"
