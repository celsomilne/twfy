<?php

/**
 * @file
 * State parliaments' debates in search results. Uses fictional members and debates.
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../../www/includes/utility.php';
require_once __DIR__ . '/../../www/includes/easyparliament/hansardlist.php';
require_once __DIR__ . '/Support/MemberFixtures.php';

use Illuminate\Support\Facades\DB;
use OpenAustralia\TWFY\Features\UserFeatures;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;

uses(TransactionalTestCase::class);

/**
 * Stores one hansard item.
 */
function state_search_item(int $id, string $gid, int $htype, int $major, int $section, int $subsection, string $body, int $speaker = 0): void {
    Epobject::create(['epobject_id' => $id, 'body' => $body, 'type' => 1]);
    Hansard::create([
        'epobject_id' => $id,
        'gid' => "uk.org.publicwhip/$gid",
        'htype' => $htype,
        'speaker_id' => $speaker,
        'major' => $major,
        'section_id' => $section,
        'subsection_id' => $subsection,
        'hpos' => $id % 100,
        'hdate' => '2026-11-19',
    ]);
}

/**
 * The search loader's rows for some gids, as if Xapian had found them.
 *
 * @param list<string> $gids
 *   The gids, without "uk.org.publicwhip/".
 *
 * @return list<array<string, mixed>>
 *   The rows.
 */
function state_search_rows(array $gids): array {
    global $SEARCHENGINE;

    $SEARCHENGINE = new class(array_map(fn (string $gid): string => "uk.org.publicwhip/$gid", $gids)) {

        /**
         * @param list<string> $gids
         *   What the search finds.
         */
        public function __construct(private array $gids) {
        }

        public function query_description_long(): string {
            return 'containing the word zebra';
        }

        public function run_count(): int {
            return count($this->gids);
        }

        public function run_search(int $first_result, int $results_per_page, string $sort_order): void {
        }

        /**
         * @return list<string>
         *   The gids.
         */
        public function get_gids(): array {
            return $this->gids;
        }

        /**
         * @return list<int>
         *   A relevance for each gid.
         */
        public function get_relevances(): array {
            return array_fill(0, count($this->gids), 50);
        }

        public function position_of_first_word(string $text): int {
            return 0;
        }

        public function highlight(string $text): string {
            return $text;
        }

    };

    // "pop" keeps the search out of the search log.
    return (new DEBATELIST())->_get_data_by_search(['s' => 'zebra', 'pop' => 1])['rows'];
}

beforeEach(function () {
    // The legacy search code reads the sections from this global.
    global $hansardmajors;
    include __DIR__ . '/../../www/includes/dbtypes.php';
    $this->searchEngine = $GLOBALS['SEARCHENGINE'] ?? null;

    MemberFixtures::term(3978011, ['house' => 3, 'first_name' => 'Zara', 'last_name' => 'Crossing', 'constituency' => 'Testville']);
    state_search_item(9780001, 'nswla/2026-11-19.3.1', 10, 201, 9780001, 9780001, 'Bills');
    state_search_item(9780002, 'nswla/2026-11-19.3.2', 11, 201, 9780001, 9780002, 'Road Safety Bill 2026');
    state_search_item(9780003, 'nswla/2026-11-19.3.3', 12, 201, 9780001, 9780002, '<p>A zebra crossing for Testville.</p>', 3978011);
    state_search_item(9780011, 'vicla/2026-11-19.2.1', 10, 301, 9780011, 9780011, 'Statements');
    state_search_item(9780012, 'vicla/2026-11-19.2.2', 13, 301, 9780011, 9780011, '<p>A zebra petition was tabled.</p>');
});

afterEach(function () {
    $GLOBALS['SEARCHENGINE'] = $this->searchEngine;
});

describe('SEARCHENGINE::majors()', function () {
    describe('with the State parliaments feature off', function () {
        it('leaves out the state chambers', function () {
            expect((new SEARCHENGINE('zebra'))->majors())->not->toContain(201);
        });
    });

    describe('with the State parliaments feature on', function () {
        beforeEach(function () {
            UserFeatures::setSite(UserFeatures::STATE_PARLIAMENTS, true);
        });

        it('adds every loaded state chamber', function () {
            expect(array_diff((new SEARCHENGINE('zebra'))->majors(), [1, 2, 3, 4, 5, 6, 7, 8, 101, 104]))
              ->toEqualCanonicalizing([201, 202, 301, 302, 401, 402, 701, 702]);
        });

        it('leaves them out when told to, for alerts', function () {
            expect((new SEARCHENGINE('zebra', false))->majors())->not->toContain(201);
        });
    });
});

describe('HANSARDLIST::_get_data_by_search()', function () {
    describe('with a state speech', function () {
        it('links to the speech on its topic page', function () {
            expect(state_search_rows(['nswla/2026-11-19.3.3'])[0]['listurl'])->toBe('/states/nsw/assembly/2026-11-19/3#2026-11-19.3.3');
        });

        it('heads it with its chamber and headings', function () {
            expect(state_search_rows(['nswla/2026-11-19.3.3'])[0]['parent']['body'])
              ->toBe('New South Wales Legislative Assembly &#8212; Bills: Road Safety Bill 2026');
        });

        it('links its speaker to their state profile', function () {
            expect(state_search_rows(['nswla/2026-11-19.3.3'])[0]['speaker']['url'])->toBe('/states/nsw/members/97801');
        });
    });

    describe('with a state heading', function () {
        it('makes the heading its own title', function () {
            expect(state_search_rows(['nswla/2026-11-19.3.1'])[0])
              ->toMatchArray(['body' => '', 'parent' => ['body' => 'New South Wales Legislative Assembly &#8212; Bills']]);
        });
    });

    describe('with results from several state chambers', function () {
        it('asks the database the same number of times as for one', function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            state_search_rows(['nswla/2026-11-19.3.3']);
            $one = count(DB::getQueryLog());

            DB::flushQueryLog();
            state_search_rows(['nswla/2026-11-19.3.3', 'nswla/2026-11-19.3.2', 'vicla/2026-11-19.2.2']);

            expect(count(DB::getQueryLog()))->toBe($one);
        });
    });
});
