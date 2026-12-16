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
});

describe('getRepresentatives', function () {
    it('lists every sitting member', function () {
        expect(LiveSite::api('getRepresentatives'))->toHaveCount(LiveSite::sittingInPublishedFile('representatives.xml'));
    });
});

describe('getSenators', function () {
    it('lists every sitting senator', function () {
        expect(LiveSite::api('getSenators'))->toHaveCount(LiveSite::sittingInPublishedFile('senators.xml'));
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
