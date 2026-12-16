<?php

/**
 * @file
 * The API's state parliament debates and members, for New South Wales. The people and debates are made up.
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../../www/includes/utility.php';
require_once __DIR__ . '/../../www/includes/easyparliament/hansardlist.php';
require_once __DIR__ . '/../../www/docs/api/api_functions.php';
require_once __DIR__ . '/../../www/docs/api/api_getDebates.php';
require_once __DIR__ . '/../../www/docs/api/api_getStateMember.php';
require_once __DIR__ . '/../../www/includes/lib_filter.php';

use Illuminate\Database\Capsule\Manager as DB;
use OpenAustralia\TWFY\Features\UserFeatures;
use OpenAustralia\TWFY\Models\ApiKey;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Models\User;

uses(TransactionalTestCase::class);

const API_STATES_DAY = '2026-03-05';

/**
 * Makes an API call with a query string, and returns its status and its JSON, decoded.
 */
function api_states_call(array $query, callable $call): array {
    $saved = $_GET;
    $_GET = $query + ['output' => 'js'];
    http_response_code(200);
    ob_start();
    try {
        $call();
    } finally {
        $body = ob_get_clean();
        $_GET = $saved;
        $status = http_response_code() ?: 200;
        http_response_code(200);
    }

    return ['status' => $status, 'json' => json_decode($body, true)];
}

/**
 * Sets the globals a search reads, as init.php makes them: the input filter and the page, whose headings don't matter here.
 */
function api_states_search_globals(): void {
    $GLOBALS['filter'] = new lib_filter();
    $GLOBALS['PAGE'] = new class {

        /**
         *
         */
        public function __call(string $name, array $arguments): mixed {
            return null;
        }

    };
}

/**
 * Makes a getDebates call for the NSW Legislative Assembly.
 */
function api_states_debates(array $query): array {
    return api_states_call($query, fn () => api_getDebates_type('nsw-assembly'));
}

/**
 * Saves one item of the day's debates in the NSW Legislative Assembly, and returns it.
 *
 * @param array<string, mixed> $row
 *   Anything to set on the hansard row.
 */
function api_states_item(string $body, string $gid, array $row = []): Hansard {
    $text = Epobject::create(['title' => '', 'body' => $body, 'type' => 1]);

    return Hansard::create($row + [
        'epobject_id' => $text->epobject_id,
        'gid' => 'uk.org.publicwhip/nswla/' . API_STATES_DAY . '.' . $gid,
        'htype' => 10,
        'speaker_id' => 0,
        'major' => 201,
        'minor' => 0,
        'section_id' => 0,
        'subsection_id' => 0,
        'hpos' => (int) str_replace('.', '', $gid),
        'hdate' => API_STATES_DAY,
        'htime' => null,
        'source_url' => '',
        'proof' => false,
    ]);
}

/**
 * Saves a term in a NSW chamber.
 *
 * @param array<string, mixed> $row
 *   Anything to set on the member row.
 */
function api_states_member(int $memberId, string $first, array $row = []): Member {
    return Member::create($row + [
        'member_id' => $memberId,
        'house' => 3,
        'title' => '',
        'first_name' => $first,
        'last_name' => 'Apispec',
        'constituency' => 'Testville',
        'party' => 'Example Party',
        'entered_house' => '2023-03-25',
        'entered_reason' => 'general_election',
        'left_house' => '9999-12-31',
        'left_reason' => 'still_in_office',
        'person_id' => intdiv($memberId - 3000000, 10) + 3000000,
    ]);
}

beforeEach(function () {
    UserFeatures::setSite(UserFeatures::STATE_PARLIAMENTS, true);

    api_states_member(3040001, 'Sam');
    api_states_member(3040011, 'Ada', ['party' => 'Other Party', 'constituency' => 'Exampleton']);
    api_states_member(3040021, 'Former', ['entered_house' => '2015-03-28', 'left_house' => '2019-03-22', 'left_reason' => 'retired']);
    api_states_member(3040032, 'Councillor', ['house' => 4, 'constituency' => '']);
    // Sam's earlier term in the Council.
    api_states_member(3040002, 'Sam', ['house' => 4, 'constituency' => '', 'entered_house' => '2011-03-26', 'left_house' => '2015-03-01', 'left_reason' => 'resigned']);

    $bills = api_states_item('Bills', '1.1');
    $this->bill = api_states_item('Example Bill 2026', '1.2', ['htype' => 11, 'section_id' => $bills->epobject_id]);
    $this->speech = api_states_item('<p>I thank the House.</p>', '1.3', [
        'htype' => 12,
        'speaker_id' => 3040001,
        'section_id' => $bills->epobject_id,
        'subsection_id' => $this->bill->epobject_id,
        'htime' => '10:24:27',
    ]);
    api_states_item('<p>Motion agreed to.</p>', '1.4', ['htype' => 13, 'section_id' => $bills->epobject_id, 'subsection_id' => $this->bill->epobject_id]);
    $questions = api_states_item('Questions Without Notice', '2.1');
    api_states_item('<p>My question is to the Premier.</p>', '2.2', [
        'htype' => 12,
        'speaker_id' => 3040011,
        'section_id' => $questions->epobject_id,
        'subsection_id' => $questions->epobject_id,
    ]);
});

describe('getDebates', function () {
    describe('for a state chamber with a date', function () {
        beforeEach(function () {
            $this->day = api_states_debates(['date' => API_STATES_DAY]);
        });

        it('lists each section with its subsections', function () {
            $outline = array_map(fn (array $section): array => [$section['entry']['body'], array_column($section['subs'], 'body')], $this->day['json']);

            expect($outline)->toBe([['Bills', ['Example Bill 2026']], ['Questions Without Notice', []]]);
        });

        it('counts the speeches under a heading', function () {
            expect(array_column(array_column($this->day['json'], 'entry'), 'contentcount'))->toBe(['0', '1']);
        });

        it('starts a heading with what follows it', function () {
            expect($this->day['json'][0]['subs'][0]['excerpt'])->toBe('I thank the House.');
        });

        it('gives the gid without its prefix', function () {
            expect($this->day['json'][0]['subs'][0]['gid'])->toBe(API_STATES_DAY . '.1.2');
        });

        it('links a heading to its topic', function () {
            expect($this->day['json'][1]['entry']['listurl'])->toBe('/states/nsw/assembly/' . API_STATES_DAY . '/2');
        });

        it('gives whether it is a proof', function () {
            expect($this->day['json'][0]['entry']['proof'])->toBeFalse();
        });
    });

    describe('for a state chamber with a day it did not sit', function () {
        it('answers 404', function () {
            expect(api_states_debates(['date' => '2026-03-06'])['status'])->toBe(404);
        });
    });

    describe('for a state chamber with an impossible date', function () {
        it('answers 400', function () {
            expect(api_states_debates(['date' => '2026-02-31'])['status'])->toBe(400);
        });
    });

    describe('for a state chamber with a subsection gid', function () {
        beforeEach(function () {
            $this->rows = api_states_debates(['gid' => API_STATES_DAY . '.1.2'])['json'];
        });

        it('gives its headings and what it holds', function () {
            expect(array_column($this->rows, 'body'))->toBe(['Bills', 'Example Bill 2026', '<p>I thank the House.</p>', '<p>Motion agreed to.</p>']);
        });

        it('gives a speech its speaker', function () {
            expect([$this->rows[2]['speaker']['person_id'], $this->rows[2]['speaker']['url']])->toBe(['3004000', '/states/nsw/members/4000']);
        });

        it('links a speech to its place in the topic', function () {
            expect($this->rows[2]['listurl'])->toBe('/states/nsw/assembly/' . API_STATES_DAY . '/1#' . API_STATES_DAY . '.1.3');
        });
    });

    describe('for a state chamber with a section gid', function () {
        it('gives the speeches directly under it', function () {
            $rows = api_states_debates(['gid' => API_STATES_DAY . '.2.1'])['json'];

            expect(array_column($rows, 'body'))->toBe(['Questions Without Notice', '<p>My question is to the Premier.</p>']);
        });

        it('gives its subsections when it has nothing of its own', function () {
            $rows = api_states_debates(['gid' => API_STATES_DAY . '.1.1'])['json'];

            expect(array_column($rows, 'body'))->toBe(['Bills', 'Example Bill 2026']);
        });
    });

    describe('for a state chamber with more speakers', function () {
        it('reads them in one query', function () {
            $queries = function (): int {
                DB::connection()->flushQueryLog();
                DB::connection()->enableQueryLog();
                api_states_debates(['gid' => API_STATES_DAY . '.1.2']);
                DB::connection()->disableQueryLog();
                return count(DB::connection()->getQueryLog());
            };
            $before = $queries();
            api_states_item('<p>I second it.</p>', '1.5', ['htype' => 12, 'speaker_id' => 3040011, 'section_id' => $this->speech->section_id, 'subsection_id' => $this->bill->epobject_id]);

            expect($queries())->toBe($before);
        });
    });

    describe('for a state chamber with an unknown gid', function () {
        it('answers 404', function () {
            expect(api_states_debates(['gid' => API_STATES_DAY . '.9.9'])['status'])->toBe(404);
        });
    });

    describe('for a state chamber with a year', function () {
        it('gives the days it sat', function () {
            expect(api_states_debates(['year' => '2026'])['json'])->toBe(['url' => '/states/nsw/assembly/', 'dates' => [API_STATES_DAY]]);
        });
    });

    describe('for a state chamber with a search', function () {
        beforeEach(function () {
            api_states_search_globals();
        });

        afterEach(function () {
            unset($GLOBALS['filter'], $GLOBALS['PAGE']);
        });

        it('searches only that chamber', function () {
            expect(api_states_debates(['search' => 'bill'])['json']['info']['s'])->toBe('bill section:nswla');
        });
    });

    describe('for a state chamber with a person', function () {
        beforeEach(function () {
            api_states_search_globals();
        });

        afterEach(function () {
            unset($GLOBALS['filter'], $GLOBALS['PAGE']);
        });

        it('searches their speeches there', function () {
            expect(api_states_debates(['person' => '3000123'])['json']['info']['s'])->toBe('speaker:3000123 section:nswla');
        });
    });

    describe('for a state chamber while State parliaments are off', function () {
        it('does not know the type', function () {
            UserFeatures::setSite(UserFeatures::STATE_PARLIAMENTS, false);

            expect(api_states_debates(['date' => API_STATES_DAY])['json'])->toBe(['error' => 'Unknown type']);
        });
    });

    describe('for a state chamber with the key of someone they are on for', function () {
        it('gives the day', function () {
            UserFeatures::setSite(UserFeatures::STATE_PARLIAMENTS, false);
            $owner = User::create(['firstname' => 'Ada', 'lastname' => 'Apispec', 'email' => 'ada.apispec@example.test', 'status' => 'User', 'password' => 'a-hash']);
            UserFeatures::setOverride($owner, UserFeatures::STATE_PARLIAMENTS, true);
            $key = ApiKey::create(['api_key' => 'apistatesspec', 'user_id' => $owner->user_id, 'commercial' => false, 'created' => '2026-01-01 00:00:00', 'reason' => 'Test']);

            expect(api_states_debates(['key' => $key->api_key, 'date' => API_STATES_DAY])['status'])->toBe(200);
        });
    });
});

describe('getStateMembers', function () {
    describe('with a chamber', function () {
        beforeEach(function () {
            $this->members = api_states_call([], fn () => api_getStateMembers_chamber('nsw-assembly'))['json'];
        });

        it('lists the members sitting in it', function () {
            expect(array_column($this->members, 'full_name'))->toBe(['Ada Apispec', 'Sam Apispec']);
        });

        it('names where they sit', function () {
            expect([$this->members[0]['parliament'], $this->members[0]['chamber']])->toBe(['nsw', 'assembly']);
        });

        it('gives the fields federal members have', function () {
            expect($this->members[0])->toHaveKeys(['member_id', 'house', 'constituency', 'party', 'entered_house', 'left_house', 'person_id', 'full_name', 'name']);
        });

        it('links to their page', function () {
            expect($this->members[0]['url'])->toBe('/states/nsw/members/4001');
        });
    });

    describe('with a chamber and a date', function () {
        it('lists the members on that date', function () {
            $members = api_states_call(['date' => '2018-01-01'], fn () => api_getStateMembers_chamber('nsw-assembly'))['json'];

            expect(array_column($members, 'full_name'))->toBe(['Former Apispec']);
        });
    });

    describe('with a chamber and a party', function () {
        it('lists the members of the party', function () {
            $members = api_states_call(['party' => 'Other Party'], fn () => api_getStateMembers_chamber('nsw-assembly'))['json'];

            expect(array_column($members, 'full_name'))->toBe(['Ada Apispec']);
        });
    });

    describe('with an unknown chamber', function () {
        it('answers 400', function () {
            expect(api_states_call([], fn () => api_getStateMembers_chamber('nsw-house'))['status'])->toBe(400);
        });
    });

    describe('without a chamber', function () {
        it('asks for one', function () {
            expect(api_states_call([], fn () => api_getStateMembers_party('Other Party'))['json'])->toBe(['error' => 'You must supply a chamber']);
        });
    });
});

describe('getStateMember', function () {
    describe('with a state person id', function () {
        it('gives each term, the latest first', function () {
            $terms = api_states_call([], fn () => api_getStateMember_id('3004000'))['json'];

            expect(array_column($terms, 'chamber'))->toBe(['assembly', 'council']);
        });
    });

    describe('with an unknown person id', function () {
        it('answers 404', function () {
            expect(api_states_call([], fn () => api_getStateMember_id('3999999'))['status'])->toBe(404);
        });
    });
});

describe('api_get_methods()', function () {
    describe('while State parliaments are on', function () {
        it('lists the state member calls', function () {
            expect(api_get_methods())->toHaveKeys(['getStateMember', 'getStateMembers']);
        });
    });

    describe('while State parliaments are off', function () {
        it('leaves the state member calls out', function () {
            UserFeatures::setSite(UserFeatures::STATE_PARLIAMENTS, false);

            expect(api_get_methods())->not->toHaveKey('getStateMembers');
        });
    });
});
