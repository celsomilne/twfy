<?php

/**
 * @file
 * Each loaded state chamber's API and pages, on the parser's members files and Hansard fetched live (tests/Live/run.sh).
 *
 * The chambers come from State::chambers(), so a state is covered once it is loaded. A chamber with nothing loaded
 * is skipped, as is a call this checkout's API doesn't have.
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/Support/LiveSite.php';

use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Parliament\StateChamber;

// How many seats each chamber has, by its API name.
const LIVE_STATE_SEATS = [
    'nsw-assembly' => 93,
    'nsw-council' => 42,
    'vic-assembly' => 88,
    'vic-council' => 40,
    'qld-assembly' => 93,
    'wa-assembly' => 59,
    'wa-council' => 37,
    'sa-assembly' => 47,
    'sa-council' => 22,
    'tas-assembly' => 35,
    'tas-council' => 15,
    'act-assembly' => 25,
    'nt-assembly' => 25,
];

/**
 * Every loaded chamber, by its API name, such as "nsw-assembly".
 *
 * @return array<string, array{\OpenAustralia\TWFY\Parliament\StateChamber}>
 *   The chambers, as a dataset.
 */
function liveStateChambers(): array {
    $chambers = [];
    foreach (State::cases() as $state) {
        foreach ($state->chambers() as $chamber) {
            $chambers[$state->value . '-' . $chamber->slug()] = [$chamber];
        }
    }
    return $chambers;
}

/**
 * The chamber's API name.
 */
function liveStateName(StateChamber $chamber): string {
    return $chamber->state()->value . '-' . $chamber->slug();
}

/**
 * Calls getDebates for the chamber.
 *
 * @param array<string, string> $params
 *   The parameters besides the type.
 */
function liveStateDebates(StateChamber $chamber, array $params): mixed {
    return LiveSite::api('getDebates', ['type' => liveStateName($chamber)] + $params);
}

/**
 * The latest day of the chamber's debates, skipping the spec when none are loaded.
 */
function liveStateDay(StateChamber $chamber): string {
    $day = LiveSite::latestDay($chamber->major());
    if ($day === null) {
        test()->markTestSkipped('No ' . liveStateName($chamber) . ' debates are loaded');
    }
    return $day;
}

/**
 * The first speech of the chamber's latest day by a known speaker, as an unknown one's speaker_id is 0.
 */
function liveStateSpeech(StateChamber $chamber): Hansard {
    return Hansard::onDay($chamber->major(), liveStateDay($chamber))
      ->where('htype', HansardType::Speech->value)
      ->where('speaker_id', '>', 0)
      ->orderBy('hpos')
      ->firstOrFail();
}

/**
 * The gid of the first speech of the chamber's latest day, as the API gives it.
 */
function liveStateGid(StateChamber $chamber): string {
    return substr(liveStateSpeech($chamber)->gid, strlen($chamber->gidPrefix()));
}

beforeAll(fn () => LiveSite::prepare());

beforeEach(fn () => LiveSite::skipUnlessServed());

describe('getStateMembers', function () {
    it('lists a member for every seat', function (StateChamber $chamber) {
        if (Member::inHouse($chamber)->doesntExist()) {
            $this->markTestSkipped('No ' . liveStateName($chamber) . ' members are loaded');
        }
        expect(LiveSite::api('getStateMembers', ['chamber' => liveStateName($chamber)]))
          ->toHaveCount(LIVE_STATE_SEATS[liveStateName($chamber)]);
    })->with(liveStateChambers());
});

describe('getDebates', function () {
    describe('with a date', function () {
        it("gives the day's sections", function (StateChamber $chamber) {
            expect(liveStateDebates($chamber, ['date' => liveStateDay($chamber)]))->not->toBeEmpty();
        })->with(liveStateChambers());

        it('links each heading to a page', function (StateChamber $chamber) {
            $sections = liveStateDebates($chamber, ['date' => liveStateDay($chamber)]);
            $headings = array_merge(array_column($sections, 'entry'), ...array_column($sections, 'subs'));
            expect(LiveSite::brokenLinks($headings))->toBe([]);
        })->with(liveStateChambers());
    });

    describe('with a gid', function () {
        it('gives the speech', function (StateChamber $chamber) {
            $gid = liveStateGid($chamber);
            expect(array_column(liveStateDebates($chamber, ['gid' => $gid]), 'gid'))->toContain($gid);
        })->with(liveStateChambers());

        it("links to the speaker's page", function (StateChamber $chamber) {
            $gid = liveStateGid($chamber);
            $speech = collect(liveStateDebates($chamber, ['gid' => $gid]))->firstWhere('gid', $gid);
            expect(LiveSite::status($speech['speaker']['url']))->toBe(200);
        })->with(liveStateChambers());
    });

    describe('with a year', function () {
        it('gives the latest day', function (StateChamber $chamber) {
            $day = liveStateDay($chamber);
            expect(liveStateDebates($chamber, ['year' => substr($day, 0, 4)])['dates'])->toContain($day);
        })->with(liveStateChambers());
    });

    describe('with a person', function () {
        it('finds their speeches that day', function (StateChamber $chamber) {
            $person = Member::where('member_id', liveStateSpeech($chamber)->speaker_id)->value('person_id');
            $rows = liveStateDebates($chamber, ['person' => (string) $person])['rows'] ?? [];
            expect(array_column($rows, 'hdate'))->toContain(liveStateDay($chamber));
        })->with(liveStateChambers());
    });
});
