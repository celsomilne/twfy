<?php

/**
 * @file
 * The federal API and pages, on production's published members and latest sitting week (tests/Live/run.sh).
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/Support/LiveSite.php';

use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Models\PostcodeLookup;

beforeAll(fn () => LiveSite::prepare());

beforeEach(function () {
    LiveSite::skipUnlessServed();
    $this->day = LiveSite::latestDay(1);
    // The first speech of the House's latest day by a known speaker, its speaker, and a word from its heading.
    $speech = Hansard::query()->toBase()->where('major', 1)->where('hdate', $this->day)
      ->where('htype', HansardType::Speech->value)->where('speaker_id', '>', 0)->orderBy('hpos')->first();
    $this->person = (string) Member::where('member_id', $speech->speaker_id)->value('person_id');
    preg_match('/\p{L}{6,}/u', strip_tags(Epobject::where('epobject_id', $speech->subsection_id)->value('body')), $word);
    $this->word = $word[0];
    // A sitting member of each house, a postcode in the member's division, and the Senate's latest day and a speech in it.
    $this->member = Member::where('house', 1)->where('left_house', '9999-12-31')->orderBy('member_id')->first();
    $this->senator = Member::where('house', 2)->where('left_house', '9999-12-31')->orderBy('member_id')->first();
    $this->postcode = (string) PostcodeLookup::where('name', $this->member->constituency)->min('postcode');
    $this->senateDay = LiveSite::latestDay(101);
    $gid = Hansard::query()->toBase()->where('major', 101)->where('hdate', $this->senateDay)
      ->where('htype', HansardType::Speech->value)->orderBy('hpos')->value('gid');
    $this->senateGid = substr((string) $gid, strrpos((string) $gid, '/') + 1);
});

// The members and the latest sitting week are loaded from what production publishes, so these calls must give
// production's own answer, apart from what LiveSite::comparable() leaves out.
describe('answers as production does', function () {
    it('answers :dataset', function (string $method, array $params) {
        $answer = LiveSite::api($method, $params);
        // An error or nothing, given by both, would pass without checking anything.
        expect($answer)->not->toBeEmpty()->not->toHaveKey('error')
            ->and(LiveSite::comparable($answer))->toBe(LiveSite::comparable(LiveSite::production($method, $params)));
    })->with([
        'getRepresentative by id' => ['getRepresentative', fn () => ['id' => (string) $this->member->person_id]],
        'getRepresentative by division' => ['getRepresentative', fn () => ['division' => $this->member->constituency]],
        'getRepresentatives by postcode' => ['getRepresentatives', fn () => ['postcode' => $this->postcode]],
        'getRepresentatives by party' => ['getRepresentatives', fn () => ['party' => $this->member->party]],
        'getRepresentatives by search' => ['getRepresentatives', fn () => ['search' => $this->member->last_name]],
        'getSenator by id' => ['getSenator', fn () => ['id' => (string) $this->senator->person_id]],
        'getSenators by party' => ['getSenators', fn () => ['party' => $this->senator->party]],
        'getSenators by state' => ['getSenators', fn () => ['state' => $this->senator->constituency]],
        'getSenators by search' => ['getSenators', fn () => ['search' => $this->senator->last_name]],
        'getDivisions by postcode' => ['getDivisions', fn () => ['postcode' => $this->postcode]],
        "getDebates for the House's latest day" => ['getDebates', fn () => ['type' => 'representatives', 'date' => $this->day]],
        "getDebates for the Senate's latest day" => ['getDebates', fn () => ['type' => 'senate', 'date' => $this->senateDay]],
        'getDebates for a Senate speech' => ['getDebates', fn () => ['type' => 'senate', 'gid' => $this->senateGid]],
    ]);
});

describe('getRepresentatives', function () {
    it('lists every sitting member', function () {
        expect(LiveSite::api('getRepresentatives'))->toHaveCount(LiveSite::sittingInPublishedFile('representatives.xml'));
    });

    it('lists every member sitting on a past date', function () {
        expect(LiveSite::api('getRepresentatives', ['date' => '2012-06-01']))
            ->toHaveCount(LiveSite::sittingInPublishedFile('representatives.xml', '2012-06-01'));
    });
});

describe('getSenators', function () {
    it('lists every sitting senator', function () {
        expect(LiveSite::api('getSenators'))->toHaveCount(LiveSite::sittingInPublishedFile('senators.xml'));
    });

    it('lists every senator sitting on a past date', function () {
        expect(LiveSite::api('getSenators', ['date' => '2012-06-01']))
            ->toHaveCount(LiveSite::sittingInPublishedFile('senators.xml', '2012-06-01'));
    });
});

describe('getDebates', function () {
    describe('with a date', function () {
        it("gives the day's sections", function () {
            expect(LiveSite::api('getDebates', ['type' => 'representatives', 'date' => $this->day]))->not->toBeEmpty();
        });

        it('links each heading to a page', function () {
            $sections = LiveSite::api('getDebates', ['type' => 'representatives', 'date' => $this->day]);
            $headings = array_merge(array_column($sections, 'entry'), ...array_column($sections, 'subs'));
            expect(LiveSite::brokenLinks($headings))->toBe([]);
        });
    });

    describe('with a person', function () {
        it('finds their speeches that day', function () {
            $rows = LiveSite::api('getDebates', ['type' => 'representatives', 'person' => $this->person])['rows'];
            expect(array_column($rows, 'hdate'))->toContain($this->day);
        });
    });
});

describe('getHansard', function () {
    describe('with a search', function () {
        it('finds the day', function () {
            $rows = LiveSite::api('getHansard', ['search' => $this->word, 'order' => 'd'])['rows'];
            expect(array_column($rows, 'hdate'))->toContain($this->day);
        });
    });
});

describe('the search page', function () {
    it('links to the day', function () {
        expect(LiveSite::page('/search/?s=' . urlencode($this->word)))->toContain('?id=' . $this->day);
    });
});
