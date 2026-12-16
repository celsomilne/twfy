#!/usr/bin/env bash
# run.sh.  Runs the live suite (tests/Live), for `make test-live`.
# Starts a MySQL 8.4 container of its own, loads production's published data into
# it, serves the site from this checkout with PHP's built-in server, and runs the
# specs against the site over HTTP. CI never runs this.
#
# What it loads:
#   - federal members, and the latest sitting week of both houses, from
#     data.openaustralia.org.au (production's own published XML)
#   - every loaded state's members, from the parser's data/<state> files
#   - each state in LIVE_STATES's Hansard for the last LIVE_DAYS days, fetched
#     from the Parliament by the parser's fetch-<state>.rb
# Downloads are kept in tmp/live and reused on later runs; --refresh fetches
# them again.
#
# Options:
#   --refresh  fetch everything again instead of reusing tmp/live
#   --keep     leave the database and the site running afterwards, to look
#              around; the next run replaces them
#
# Settings, from the environment:
#   LIVE_STATES    states whose Hansard is fetched (default "nsw vic", the
#                  fetchers that need no Chrome); "" fetches none
#   LIVE_DAYS      how many days back to fetch state Hansard (default 28)
#   LIVE_DB_PORT   the database's port on 127.0.0.1 (default 3317)
#   LIVE_HTTP_PORT the site's port on 127.0.0.1 (default 8317)
#   PARSER_PATH    the openaustralia-parser checkout (default ../openaustralia-parser)

set -Eeuo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/../.."
ROOT="$PWD"

refresh=false
keep=false
for arg in "$@"; do
    case "$arg" in
        --refresh) refresh=true ;;
        --keep) keep=true ;;
        *) echo "Usage: $0 [--refresh] [--keep]" 1>&2; exit 2 ;;
    esac
done

STATES="${LIVE_STATES-nsw vic}"
DAYS="${LIVE_DAYS:-28}"
DB_PORT="${LIVE_DB_PORT:-3317}"
HTTP_PORT="${LIVE_HTTP_PORT:-8317}"
PARSER="$(cd "${PARSER_PATH:-../openaustralia-parser}" && pwd)"
CACHE="$ROOT/tmp/live"
CONTAINER=twfy-live-mysql
DATA_URL=https://data.openaustralia.org.au
USER_AGENT="OpenAustralia.org.au live tests (https://github.com/openaustralia/twfy)"
SETTINGS="$ROOT/tests/Live/Support/settings.php"

step="checking the settings"
start=$SECONDS
step() {
    step="$1"
    echo "==> $1 ($((SECONDS - start))s)"
}

# Tries a command once a second until it works, giving up after the number of tries given first.
retry() {
    local tries=$1
    shift
    until "$@" 2>/dev/null; do
        ((--tries > 0)) || return 1
        sleep 1
    done
}

server=""
finish() {
    local rc=$?
    if [[ $rc -ne 0 ]]; then
        echo "test-live: failed while $step" 1>&2
    fi
    if [[ "$keep" == "true" ]]; then
        echo "Kept: the site at http://127.0.0.1:$HTTP_PORT, the database at 127.0.0.1:$DB_PORT (container $CONTAINER)"
        return
    fi
    if [[ -n "$server" ]]; then
        kill "$server" 2>/dev/null || true
    fi
    docker rm -f "$CONTAINER" >/dev/null 2>&1 || true
}
trap finish EXIT

# The container is made with conf/general's database name, user and password,
# so that search/index.pl, which reads them from there, finds it too.
if [[ ! -f conf/general ]]; then
    echo "test-live: no conf/general. Copy conf/general-example.local-dev to it first." 1>&2
    exit 1
fi
# shellcheck source=/dev/null
source ../shlib/deployfns
read_conf conf/general
export DB_HOST="127.0.0.1:$DB_PORT" DB_USER DB_PASSWORD DB_NAME LIVE_DB_PORT="$DB_PORT"

# The states whose members and debates this checkout can load.
# shellcheck disable=SC2016
loaded="$(php -r 'require "vendor/autoload.php"; foreach (OpenAustralia\TWFY\Enums\State::cases() as $s) { if ($s->chambers()) { echo $s->value, " "; } }')"

for state in $STATES; do
    if [[ " $loaded " != *" $state "* ]]; then
        echo "test-live: this checkout can't load $state Hansard (it loads: $loaded)" 1>&2
        exit 1
    fi
done

mkdir -p "$CACHE"
step "starting MySQL 8.4 on port $DB_PORT"
# Whatever an earlier run kept goes first.
if [[ -f "$CACHE/server.pid" ]]; then
    kill "$(cat "$CACHE/server.pid")" 2>/dev/null || true
    rm "$CACHE/server.pid"
fi
docker rm -f "$CONTAINER" >/dev/null 2>&1 || true
# The data lives in memory, so it goes with the container.
docker run -d --name "$CONTAINER" -p "127.0.0.1:$DB_PORT:3306" --tmpfs /var/lib/mysql \
    -e MYSQL_RANDOM_ROOT_PASSWORD=yes -e MYSQL_DATABASE="$DB_NAME" \
    -e MYSQL_USER="$DB_USER" -e MYSQL_PASSWORD="$DB_PASSWORD" mysql:8.4 >/dev/null
retry 120 php -r 'mysqli_report(MYSQLI_REPORT_OFF); exit(@mysqli_connect(getenv("DB_HOST"), getenv("DB_USER"), getenv("DB_PASSWORD"), getenv("DB_NAME")) ? 0 : 1);'

step "migrating"
./vendor/bin/phinx migrate -c phinx.php -q

# Runs a command with its output in tmp/live/step.log, shown if it fails.
quietly() {
    if ! "$@" >"$CACHE/step.log" 2>&1; then
        tail -n 40 "$CACHE/step.log" 1>&2
        return 1
    fi
}

# Downloads a file unless it's saved already, or --refresh was given.
download() {
    if [[ "$refresh" == "true" || ! -s "$2" ]]; then
        mkdir -p "$(dirname "$2")"
        curl -fsS --retry 2 -A "$USER_AGENT" -o "$2.part" "$1"
        mv "$2.part" "$2"
    fi
}

step "loading federal members from $DATA_URL"
for file in divisions people representatives senators ministers; do
    download "$DATA_URL/members/$file.xml" "$CACHE/members/$file.xml"
done
RAWDATA="$CACHE/" PWMEMBERS="$CACHE/members/" DB_HOST=127.0.0.1 DB_PORT="$DB_PORT" \
    quietly php scripts/importxml.php --members --all

step "loading postcodes from $PARSER/data/postcodes.csv"
# What the parser's postcodes.rb does on production, without the Ruby setup it needs to reach this database.
# shellcheck disable=SC2016
quietly php -r '
    $db = new PDO("mysql:host=127.0.0.1;port=" . getenv("LIVE_DB_PORT") . ";dbname=" . getenv("DB_NAME"), getenv("DB_USER"), getenv("DB_PASSWORD"));
    $rows = array_slice(array_map("str_getcsv", file($argv[1], FILE_IGNORE_NEW_LINES)), 1);
    $db->beginTransaction();
    $db->exec("DELETE FROM postcode_lookup");
    $insert = $db->prepare("INSERT INTO postcode_lookup (postcode, name) VALUES (?, ?)");
    foreach ($rows as [$postcode, $name]) {
        $insert->execute([$postcode, $name]);
    }
    $db->commit();
' "$PARSER/data/postcodes.csv"

step "loading the latest federal sitting week from $DATA_URL"
download "$DATA_URL/scrapedxml/representatives_debates/" "$CACHE/representatives_debates.html"
last="$(grep -oE '[0-9]{4}-[0-9]{2}-[0-9]{2}\.xml' "$CACHE/representatives_debates.html" | sort | tail -n 1)"
last="${last%.xml}"
first="$(date -d "$last 6 days ago" +%Y-%m-%d)"
for house in representatives senate; do
    download "$DATA_URL/scrapedxml/${house}_debates/" "$CACHE/${house}_debates.html"
    grep -oE '[0-9]{4}-[0-9]{2}-[0-9]{2}\.xml' "$CACHE/${house}_debates.html" | sort -u | while read -r day; do
        if [[ ! "${day%.xml}" < "$first" ]]; then
            download "$DATA_URL/scrapedxml/${house}_debates/$day" "$CACHE/scrapedxml/${house}_debates/$day"
        fi
    done
done
RAWDATA="$CACHE/" DB_HOST=127.0.0.1 DB_PORT="$DB_PORT" \
    quietly php scripts/importxml.php --debates --senatedebates --from="$first" --to="$last"

for state in $loaded; do
    step "loading $state members from $PARSER/data/$state"
    quietly php -d auto_prepend_file="$SETTINGS" artisan hansard:load-state-members "$state" "$PARSER/data/$state"
done

for state in $STATES; do
    if [[ "$refresh" == "true" ]] || ! compgen -G "$CACHE/orig/${state}_*_debates/*" >/dev/null; then
        step "fetching $state Hansard for the last $DAYS days"
        "$PARSER/bin/run" "fetch-$state.rb" --output-dir="$CACHE" "$(date -d "$DAYS days ago" +%Y-%m-%d)" "$(date +%Y-%m-%d)"
    fi
    if compgen -G "$CACHE/orig/${state}_*_debates/*" >/dev/null; then
        step "loading $state Hansard"
        quietly php -d auto_prepend_file="$SETTINGS" artisan "hansard:load-$state" "$CACHE/orig"
    else
        echo "No $state sitting days in the last $DAYS days"
    fi
done

xapiandb=""
if perl -MSearch::Xapian -e 1 2>/dev/null && php -r 'exit(extension_loaded("xapian") ? 0 : 1);'; then
    step "building the Xapian index"
    xapiandb="$CACHE/xapian/"
    rm -rf "$xapiandb"
    mkdir -p "$xapiandb"
    DB_HOST=127.0.0.1 DB_PORT="$DB_PORT" quietly search/index.pl "$xapiandb" all
else
    echo "Not building a search index, as the Xapian bindings for Perl and PHP aren't both installed: search uses MySQL"
fi

step "serving the site on port $HTTP_PORT"
LIVE_DB_HOST="$DB_HOST" LIVE_XAPIANDB="$xapiandb" LIVE_DOMAIN="127.0.0.1:$HTTP_PORT" \
    php -S "127.0.0.1:$HTTP_PORT" -t www/docs tests/Live/Support/router.php >"$CACHE/server.log" 2>&1 &
server=$!
echo "$server" >"$CACHE/server.pid"
retry 30 curl -fs -o /dev/null "http://127.0.0.1:$HTTP_PORT/"

step "running the specs"
LIVE_URL="http://127.0.0.1:$HTTP_PORT" LIVE_DATA="$CACHE" ./vendor/bin/pest --testsuite=Live
step "done"
