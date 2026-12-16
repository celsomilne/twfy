# Docker development environment

Read this for setup, configuration, seeding and port clashes. [`AGENTS.md`](../AGENTS.md) has the test and
lint commands and the headline `make` targets; the rest are below.

One stack, defined in `.devcontainer/compose.yaml`, serves every way of working: `make`, plain `docker compose`
(through the root `compose.yaml`), and the dev container in VS Code, RubyMine, Codespaces or
`devcontainer up --workspace-folder .`. They all share the same containers and data.

```
make up           # everything, including the app at http://localhost, once it's ready
make services-up  # MySQL and Elasticsearch only, for host-side tools
make status       # each container's health and host ports
make logs         # follow the logs (SERVICE=<name> for one container)
make shell        # a shell in the app container, or a fresh one if it has stopped
make down         # stop and remove the containers, keeping the data
make clean        # also remove built images and dependencies, so the next start rebuilds; keeps the data
make clobber      # also remove the data, and prune unused Docker images and cache machine-wide
```

`make up` and `make services-up` return once every service passes its healthcheck. Run `make` for the full list.
A start that takes longer than `START_LIMIT` (in `.devcontainer/compose.yaml`) counts as failed and is reported loudly on purpose;
see ["If the app won't start"](../README.md#if-the-app-wont-start) in the README.

`conf/general` is gitignored, and only host-side tools need it (`cp conf/general-example.local-dev conf/general`):
the container reads `conf/general-docker`, and its `DB_*` environment variables win over both (`phinx.php`). On start,
the `webhost` container installs `vendor/` and builds `tailwind.css` if they're missing, makes
`storage/framework/views` writable for Apache (Blade compiles views there as `www-data`), then applies pending
migrations. Seed data and the search index are separate steps:

```
make docker-db-seed       # sample members, hansard, postcodes, ...
make xapian-index-docker  # build the Xapian search index
```

`_mysqldata/` and `_xapiandb/` hold the database and index on the host, so `make clobber` removes them from inside a
container, as some files are owned by container users.

## Port clashes

| Variable          | Default         | Publishes or points at                                                  |
|-------------------|-----------------|-------------------------------------------------------------------------|
| `TWFY_HTTP_PORT`  | 80              | the site                                                                |
| `TWFY_MYSQL_PORT` | 3306            | MySQL. `Makefile.dev` passes it on to host-side scripts as `DB_PORT`    |
| `TWFY_ELASTICSEARCH_PORT` | 9201    | Elasticsearch, on 127.0.0.1. Not 9200, which They Vote for You's stack uses. `make test-all` passes it on to the specs as `ELASTICSEARCH_TEST_URL` |
| `TWFY_MAILPIT_PORT` | 8025          | Mailpit's web interface, where the site's outgoing mail is caught       |
| `PHPLIB_PATH`     | `../../phplib`  | the sibling phplib checkout. Relative to `.devcontainer/`, so an absolute path is simplest in a worktree |
| `PERLLIB_PATH`    | `../perllib`    | the sibling perllib checkout, for `make xapian-index-docker`. Relative to the repo root |
| `PARSER_PATH`     | `../openaustralia-parser` | the sibling parser checkout, for `make docker-db-seed`. Relative to the repo root |

Put overrides in `.env` at the repo root, which is gitignored, with different values in each worktree. Compose reads
it however you start the stack. Containers and data are named `twfy` (`name:` in `compose.yaml`), so a second checkout of
this repo, such as a worktree, shares them unless its `.env` also sets its own `COMPOSE_PROJECT_NAME`. For
host-side commands to see the same values, put `dotenv` in a gitignored `.envrc` if you use direnv, or
run `set -a; . ./.env; set +a`. Variables already set in your shell win over `.env`, and a worktree inside the main
checkout (such as under `.claude/worktrees/`) picks up the main checkout's `.envrc`, so give each worktree its own
`.envrc`. Services you rarely need from the host get a random port, which `make status` shows.
To see what holds a port, use `ss -ltnp | grep 3306` (Linux) or `lsof -iTCP:3306 -sTCP:LISTEN` (macOS); a database
server installed on the host is the usual culprit.

## Testing against live data

`make test-live` checks the site against real data before a pull request goes up. It is never run by CI, which has no
network. It runs `tests/Live/run.sh`, which:

1. starts a MySQL 8.4 container of its own, `twfy-live-mysql`, on 127.0.0.1:3317, with its data in memory, and migrates
   it. The database name, user and password are `conf/general`'s, so that `search/index.pl` finds it too;
2. loads the federal members and the latest sitting week of both houses from production's published XML at
   [data.openaustralia.org.au](https://data.openaustralia.org.au/), with `scripts/importxml.php`, and the postcodes
   from the parser's `data/postcodes.csv`;
3. loads the members of every state the checkout knows (`State::chambers()`) from the parser's `data/<state>`;
4. fetches the last 28 days of Hansard for the states in `LIVE_STATES` with the parser's `fetch-<state>.rb`, and loads
   them. The default is `nsw vic`, as South Australia's fetcher needs Chrome;
5. builds a Xapian index, when the Perl and PHP bindings are both installed (otherwise search uses MySQL);
6. serves the site with `php -S` on 127.0.0.1:8317, through `tests/Live/Support/router.php`, which does what Apache's
   rewrite rules do. `tests/Live/Support/settings.php` gives it the container's database and the index, and takes
   everything else from `conf/general`;
7. runs the specs in `tests/Live` (the `Live` suite in `phpunit.xml`, which the default suites leave out) against the
   site over HTTP, then removes the container. As the federal data is what production publishes, the federal specs
   check each API call's answer against production's own, from its API explorer, which needs no key.

Downloads are kept in `tmp/live` and used again on the next run. A failed step is named, with the end of its output.

| Setting                          | Default                   |                                                         |
|----------------------------------|---------------------------|---------------------------------------------------------|
| `LIVE_ARGS="--refresh"`          |                           | fetch everything again                                  |
| `LIVE_ARGS="--keep"`             |                           | leave the database and site running, to look around     |
| `LIVE_STATES`                    | `nsw vic`                 | the states whose Hansard is fetched; `""` for none      |
| `LIVE_DAYS`                      | 28                        | how many days of state Hansard                          |
| `LIVE_DB_PORT`, `LIVE_HTTP_PORT` | 3317, 8317                | the database's and the site's ports on 127.0.0.1        |
| `PARSER_PATH`                    | `../openaustralia-parser` | the parser checkout, which needs its gems installed     |

The state specs cover each chamber `State::chambers()` returns, so a new state is tested once it loads. Add its seat
counts to `LIVE_STATE_SEATS` in `tests/Live/StatesTest.php`. A chamber with nothing loaded, or an API call the checkout
doesn't have, is skipped.
