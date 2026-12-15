# API calls spend most of their time in per-row Hansard queries, and `num` returns HTTP 500

## Summary

Measured from a US client through Cloudflare's Ashburn edge on 15 December 2026, with no API key. A request that does no database work has a median time of about 0.70s. A normal Hansard search or a day of debate headings is about 1.0s to 1.5s. The slowest successful call was `getHansard` with `order=p` (who uses a word), at 1.29s to 3.14s. Nothing timed out.

Passing `num` (any value tried, including 1 and 20) returns an empty HTTP 500. Omitting `num` succeeds and returns 20 rows. There is no `getComments` method.

The added time above the 0.70s median lines up with per-row SQL in the Hansard search and the day listing, and with one office query per member on `getRepresentatives`. JSON versus XML was the same speed. A very common search word was only a little slower than a narrower one. Responses are not cached at Cloudflare (`cf-cache-status: DYNAMIC` on every sample, no `Cache-Control`).

Public HTML pages (`/`, `/search/`, `/mps`, `/senators`, `/debates/`) could not be timed. Cloudflare answered them with a Turnstile challenge (HTTP 403, `cf-mitigated: challenge`) for both curl and headless Chrome. Those debate and search pages call the same `HANSARDLIST` methods as the API, so they do at least the work measured here, plus HTML.

This environment has no Docker, PHP, or MySQL, so these queries were not run under `EXPLAIN`. Index comments below are inferred from `db/schema.sql` and the SQL in the code.

## How this was measured

No API key was available. `GET /api/<method>` without `key` returns HTTP 401 and this body, and does not run the function:

`{"error":"No API key provided. Please see http://www.openaustralia.org/api/key for more information."}`

The public docs explorer does run the function. `conf/httpd-docker.conf` rewrites `/api/docs/<method>` to `docs=1`, and the live site behaved the same way. Docs mode skips the key check and `api_log_call`, forces verbose output, skips the 304 path, and wraps the payload in the HTML documentation page (`www/docs/api/index.php` lines 16 to 21 and 36 to 38). A keyed call would add one `api_key` lookup and, in a transaction, an `api_stats` insert plus an `api_daily_usage` upsert (`www/docs/api/api_functions.php` lines 62 to 86). That extra write was not timed.

The docs page itself is not what makes these calls slow. The docs shell (function not run) and the key rejection have the same 0.70s median.

Client: curl, sequential, 1.5s pause, 7 runs unless noted, 90s limit (120s for `num=100`, `order=p`, and debate gids). Zero timeouts. Times are curl `time_total`. TLS to the Ashburn edge (`cf-ray` suffix `IAD`) was about 0.02s and TCP connect about 0.001s, so almost all of the time is after the edge connection (origin work, plus the edge-to-origin hop). The same trivial URL often came back in about 0.27s and often in about 0.70s. That split was not diagnosed. Medians sit on the slower cluster. p95 is a linear interpolation; with 7 samples it sits next to the slowest run.

Wire size is compressed bytes on the wire. Payload size is the verbose JS (or XML) document embedded in the HTML page, not the HTML.

Parameters were taken from the live data that morning: representative sitting day 2026-11-26 (68 sitting days in 2026; Senate also sat that day, 57 days in 2026), Anthony Albanese (person id 10007, member id 6, Grayndler), Carol Brown (person id 10071, Tasmania), postcode 2000. The busiest subsection that day was gid `2026-11-26.115.2` ("Economy", `contentcount` 25).

## Benchmark

| Call | n | median | p95 | min | max | wire | payload | Result |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | --- |
| No key, `getRepresentatives` | 7 | 0.70s | 0.72s | 0.26s | 0.72s | 102 | 102 | 401, error JSON |
| No key, `getHansard?search=housing` | 7 | 0.72s | 1.30s | 0.26s | 1.47s | 102 | 102 | 401, error JSON |
| Docs page, function not run | 7 | 0.73s | 0.84s | 0.28s | 0.86s | 9.5KB | | 200, HTML only |
| Docs `getDebates` with no parameter | 7 | 0.70s | 0.73s | 0.28s | 0.74s | 9.8KB | 145 | 200, error JSON |
| `getComments` | 7 | 0.93s | 0.96s | 0.50s | 0.96s | 10KB | | 404. Not a method (`api_get_methods()`) |
| `getRepresentatives` (current, 150 rows) | 7 | 1.14s | 1.32s | 0.73s | 1.38s | 20KB | 116KB | 200 |
| `getRepresentatives?search=Albanese` | 7 | 0.48s | 0.77s | 0.29s | 0.78s | 9.2KB | 848 | 200, one row |
| `getRepresentatives?party=Labor` | 7 | 0.93s | 1.14s | 0.89s | 1.22s | 16KB | 70KB | 200 |
| `getRepresentatives?date=2013-09-07` | 7 | 0.45s | 0.93s | 0.29s | 0.94s | 8.9KB | 4 | 200, empty object |
| `getRepresentatives?postcode=2000` | 7 | 0.72s | 0.80s | 0.29s | 0.83s | 9.2KB | 858 | 200 |
| `getRepresentative?id=10007` | 7 | 0.72s | 0.94s | 0.29s | 0.96s | 9.4KB | 848 | 200 |
| `getRepresentative?division=Grayndler` | 7 | 0.71s | 0.86s | 0.28s | 0.91s | 9.5KB | 846 | 200 |
| `getSenators` (current, 76 rows) | 7 | 0.89s | 0.93s | 0.61s | 0.93s | 15KB | 61KB | 200 |
| `getSenators?state=Tasmania` | 7 | 0.78s | 1.53s | 0.31s | 1.66s | 10KB | 8.1KB | 200 |
| `getSenators?search=Brown` | 7 | 0.73s | 0.75s | 0.29s | 0.75s | 9.2KB | 557 | 200 |
| `getSenators?party=Liberal` | 7 | 0.92s | 0.95s | 0.32s | 0.95s | 12KB | 22KB | 200 |
| `getSenator?id=10071` | 7 | 0.71s | 0.81s | 0.29s | 0.85s | 8.9KB | 493 | 200 |
| `getDivisions` | 7 | 0.74s | 1.38s | 0.30s | 1.64s | 8.8KB | 4 | 200, empty object |
| `getDivisions?search=Sydney` | 7 | 0.28s | 0.59s | 0.28s | 0.71s | 8.8KB | 4 | 200, empty object |
| `getDivisions?postcode=2000` | 7 | 0.73s | 0.77s | 0.29s | 0.79s | 8.8KB | 25 | 200, Sydney |
| `getDebates` representatives `date=2026-11-26` | 7 | 1.44s | 1.56s | 1.01s | 1.58s | 23KB | 107KB | 200, headings |
| same date, Senate | 7 | 1.45s | 1.84s | 0.99s | 2.00s | 21KB | 103KB | 200, headings |
| same representatives date, `output=xml` | 7 | 1.47s | 1.61s | 1.42s | 1.66s | 23KB | 114KB | 200 |
| `getDebates` representatives `search=housing` | 7 | 1.27s | 1.31s | 0.80s | 1.31s | 16KB | 24KB | 200, 20 rows |
| same, `num=100` | 7 | | | | | 0 | | 500, empty body, all 7 |
| `getDebates` senate `search=climate` | 7 | 1.29s | 1.56s | 1.19s | 1.60s | 15KB | 26KB | 200 |
| `getDebates` representatives `year=2026` | 7 | 0.88s | 0.91s | 0.47s | 0.91s | 10KB | 991 | 200, 68 dates |
| `getHansard?search=housing` | 7 | 1.02s | 1.24s | 0.81s | 1.24s | 15KB | 24KB | 200. Reported `total_results` 10000 |
| same, `order=r` | 7 | 1.22s | 1.39s | 0.94s | 1.40s | 15KB | 25KB | 200 |
| `getHansard?search=the` | 7 | 1.41s | 1.49s | 1.00s | 1.51s | 14KB | 25KB | 200, still 20 rows |
| `getHansard?search=housing&num=100` | 7 | | | | | 0 | | 500, empty body, all 7 |
| `getHansard?person=10007` (person id) | 7 | 0.84s | 0.97s | 0.49s | 0.98s | 13KB | 21KB | 200, `total_results` 12486 |
| `getHansard?person=6` (member id) | 7 | 0.74s | 0.84s | 0.28s | 0.88s | 9.1KB | 161 | 200, 0 results |
| `getHansard?search=housing&order=p` | 4 | 1.65s | 2.92s | 1.29s | 3.14s | 15KB | 49KB | 200 |
| `getDebates` gid `2026-11-26.3.1` (first section) | 7 | 0.76s | 0.95s | 0.32s | 0.96s | 9.6KB | | 200, docs page, no payload |
| `getDebates` gid `2026-11-26.115.2` (busiest, 25 speeches) | 7 | 0.98s | 1.13s | 0.56s | 1.17s | 32KB | 83KB | 200 |

Follow-up checks, one request each unless noted, same client and pause, after the table above:

| Call | time | Result |
| --- | ---: | --- |
| `getHansard?search=housing&num=1` | 0.61s | 500, empty body |
| `num=5`, `10`, `15`, `20`, `25`, `40` | 0.78s to 0.97s | 500, empty body, every one |
| `getHansard?search=housing` (no `num`) | 1.22s | 200, 20 rows, `total_results` 10000 |
| `getHansard?search=housing&page=2` | 1.27s | 200, rows from position 21 |
| `getRepresentatives?date=2024-06-01` | 0.74s | 200, empty object |
| `getRepresentatives?date=2026-01-15` | 0.75s | 200, empty object |
| `getHansard?search=the&order=p` (3 runs) | 1.27s, 1.53s, 1.50s | 200, about 41KB of counts |

Raw rows: `benchmarks/api-perf/raw.jsonl`, `summary.json`, `discovery.json`, `followup.jsonl`. Script: `benchmarks/api_perf.py`.

## Diagnosis, by impact

1. **Any explicit `num` crashes the search.** `getHansard` and `getDebates` pass `get_http_var('num')` straight through (`www/docs/api/api_getHansard.php` lines 113 to 118). `_get_data_by_search` keeps that string as the page size when it is non-empty (`www/includes/easyparliament/hansardlist.php` lines 1108 to 1114) and passes it to Xapian as `get_mset($first_result, $results_per_page)` (`www/includes/easyparliament/searchengine.php` line 438). The default path uses the integer 20 and returns 200. `page=2` also returns 200: the offset is computed with arithmetic, so the value that reaches `get_mset` is an int, while the echoed `page` field is still the string `"2"`. Every explicit `num` from 1 to 100 returned HTTP 500 with an empty body, `x-powered-by: PHP/8.3.36`, in under a second. Inferred: the binding throws when the page size is a string, and the throwable is not the custom `error_handler` (that handler prints a message; these bodies were empty, which matches `display_errors` off). This is not the 32MB `memory_limit` in `www/includes/easyparliament/init.php` line 11. `num=1` dies as well, and a 25-speech debate (83KB) succeeded.

2. **Hansard search does one query per hit, then more queries per hit.** For each of the 20 gids, `_get_data_by_search` loads the full `epobject.body` with its own query (`hansardlist.php` lines 1209 to 1213), trims it in PHP, then `_get_speaker` (member row, then `moffice`), then `_get_section` / `_get_subsection`, then often another query for the parent gid (`hansardlist.php` lines 1289 to 1337 and 1947 to 1950). The gid lookup itself can use the unique `hansard.gid` key. Inferred from `db/schema.sql`: that is a point read, not a table scan. The cost is the number of round trips. A housing search was median 1.02s (`getHansard`) and 1.27s (representatives only), against a 0.70s median for a call that does no query. `search=the` was 1.41s and still returned 20 rows, because the default search collapses matches (`searchengine.php` around the `get_mset(0, 500)` in `run_count`). The count is not exact once 500 matches are filled: the code then uses `get_matches_estimated()` (`searchengine.php` lines 402 to 411). Housing reported `total_results` 10000, which is that estimate. The website search page calls this same method (`www/docs/search/index.php` builds a `SEARCHENGINE` and `HANSARDLIST->display('search')`). The API sets `pop=1`, so it skips the search log; the website does not.

3. **A day of debates issues a count and an excerpt query per heading.** `_get_data_by_date` loads every section, then a query per section for its subsections (`hansardlist.php` lines 880 to 928). `_get_hansard_data` then, for every section and subsection, runs `COUNT(*)` of speeches and a join to `epobject` for the first body (`hansardlist.php` lines 1781 to 1837). The representatives day 2026-11-26 has 34 top-level sections and came back in median 1.44s (min 1.01s, so the whole faster cluster of the trivial call, max 0.72s, sits below every run). Payload 107KB of headings, not speeches. The same day as XML was 1.47s. Serialisation is not the difference. `www/docs/debates/index.php` uses this same `display('date')` for `/debates/?d=`. Inferred from the indexes: `hdate`, `section_id`, `subsection_id`, and `(major, hdate, proof, modified)` exist, so these are index lookups repeated once per heading, not a full scan of `hansard`. There is no composite key on `(section_id, subsection_id, htype)` for the count.

4. **`order=p` pulls up to 10,000 Xapian hits, then one large `IN`.** `search_by_usage` (`searchengine.php` lines 571 to 594) runs a count, then `run_search(0, 10000)`, then `SELECT gid, speaker_id, hdate FROM hansard WHERE gid IN ?` and a member/office query. Housing took 1.29s to 3.14s (n=4, first run the slowest). The common word `the` took 1.27s to 1.53s (n=3). The cap keeps it in that range, but it is the slowest successful call, and the website uses the same function for "who says this most" (`www/docs/search/index.php`).

5. **Nothing is cached.** No sample sent `Cache-Control` or `Last-Modified`. Every `cf-cache-status` was `DYNAMIC`. `api_header` can send `Last-Modified` and return 304, but only when the caller passes `$last_mod`, and docs mode skips that block entirely (`api_functions.php` lines 142 to 148 and 171 to 194). Search and debate output call `api_output` without a timestamp. A past sitting day does not change. Every repeat still pays the origin cost above.

6. **The current member list does one office query and several file checks per person.** `_api_getMP_row` runs `SELECT * FROM moffice WHERE to_date="9999-12-31" AND person = ?` for every row (`www/docs/api/api_getMP.php` lines 90 to 93) and `find_rep_image` can `is_file` up to six paths (`www/includes/easyparliament/member.php` lines 797 to 819). 150 representatives: median 1.14s, 116KB. One representative: median 0.72s, in line with the trivial call. `moffice.person` is indexed, so each office query should be a point read (inferred). `LIKE '%Labor%'` and `LIKE '%Albanese%'` were not slower than the floor in any way that stands out from the noise (party median 0.93s, name search median 0.48s, and that name search sat in the faster cluster). The `member` table is the current and former members, not Hansard. A leading-wildcard `LIKE` cannot use the `name` or `party` columns, and there is no index on `party` (`db/schema.sql` `member` keys: primary `member_id`, `person_id`, `constituency`, `house`, `(left_house, house)`). That is not where the time went.

7. **Every request boots the whole legacy stack, including Laravel.** `www/includes/easyparliament/init.php` line 105 calls `twfy_laravel()` before the API reads the parameters. The key rejection still has median 0.70s. The same rejection also returned in 0.26s, with TLS steady at 0.02s, so this is not a fixed 0.70s of PHP, and it was not split from the edge-to-origin hop. Treat a slimmer front controller as worthwhile only after an origin timer shows the PHP portion.

## Suggested fixes

| | Fix | Size |
| --- | --- | --- |
| 1 | Cast `num` to an int before `get_mset`, and reject a non-numeric `num` with the normal API error instead of an empty 500. | S |
| 2 | In `_get_data_by_search`, load the page of gids in one `WHERE gid IN (...)` query, and batch the speaker, office, and section heading reads. Do not select `epobject.body` beyond the extract. | M |
| 3 | In `_get_data_by_date` / `_get_hansard_data`, replace the per-heading `COUNT(*)` and excerpt queries with one grouped query for the day. | M |
| 4 | Stop `search_by_usage` materialising up to 10,000 gids on the request. Store per-person counts, or aggregate inside the search index. | M |
| 5 | Send `Cache-Control: public` and `Last-Modified` for Hansard responses that are a past date or a gid, including on the docs path if it keeps running the real function. Search pages can use a short max-age. | S |
| 6 | On `getRepresentatives` / `getSenators`, load offices for the whole result in one `WHERE person IN (...)` query, and stop stating image files one path at a time (or cache the path on the row). | S |
| 7 | Drop the extra quotes in `api_getMembers_date` (`www/docs/api/api_getMembers.php` line 92). It passes `'"YYYY-MM-DD"'` into `date(?)`. The bound value is not a date, the comparisons fail, and the API encodes the empty array as `{}`. Observed for 2013-09-07, 2024-06-01, and 2026-01-15. | S |
| 8 | `getDivisions` and `getDivisions?search=Sydney` return `{}`. The SQL requires `main_name` and `from_date <= today <= to_date` (`www/docs/api/api_getConstituencies.php` lines 49 to 52 and 85). Postcode 2000 still resolves to Sydney through `postcode_lookup`. Inferred: no `constituency` row matched that predicate on 15 December 2026. Confirm the loaded `todate` values and fix the data or the predicate. | S |
| 9 | A slimmer bootstrap for `/api/` that does not boot Laravel. Do this after the origin time is measured on its own. The floor is sometimes already about 0.27s. | L |

Checked and not worth a change on these numbers: hand-rolled JSON versus XML (1.44s versus 1.47s on the same day), and Xapian on a common word (1.41s versus 1.02s for housing, both capped at 20 collapsed hits). `run_count` plus `run_search` does hit Xapian twice (`searchengine.php` lines 402 and 438). That is real work, and it is smaller than the per-row SQL.

`getHansard?person=` searches `speaker:<id>`, and the index term is the person id (`search/index.pl` line 157), not the member id. Person 10007 returned 12,486 hits. Member id 6 returned none. The docs call that argument a person id, which matches the index.

A section gid whose only child is one subsection returns no body. `_get_data_by_gid` returns a redirected gid (`hansardlist.php` lines 2233 to 2234) before the template runs, and the redirect header in `api_getDebates.php` (lines 110 to 115) is commented out. gid `2026-11-26.3.1` produced a docs page with an empty result. The busiest gid did return the debate.
