<?php

/**
 * @file
 * Rows written through models keep the database's time, which is UTC in production, not PHP's Sydney time.
 */

use OpenAustralia\TWFY\EmailSuppressions;
use OpenAustralia\TWFY\Models\ApiKey;
use OpenAustralia\TWFY\Models\Editqueue;
use OpenAustralia\TWFY\Models\EmailSuppression;
use OpenAustralia\TWFY\Models\Glossary;
use OpenAustralia\TWFY\Models\User;

require_once __DIR__.'/../bootstrap.php';
require_once __DIR__.'/Support/MemberFixtures.php';

uses(TransactionalTestCase::class);

const CLOCK_SPEC_EMAIL = 'pat.clockspec@example.test';

/**
 * Seconds between a stored UTC time and now.
 */
function clock_spec_age(?string $time): int
{
    return abs(time() - (int) strtotime($time.' UTC'));
}

beforeEach(function () {
    $this->timezone = date_default_timezone_get();
    date_default_timezone_set('Australia/Sydney');
});

afterEach(function () {
    date_default_timezone_set($this->timezone);
});

it('stamps a new row with the time in UTC', function (Closure $create) {
    $row = $create()->fresh();
    expect(clock_spec_age($row->getRawOriginal('created_at')))->toBeLessThan(60)
        ->and(clock_spec_age($row->getRawOriginal('updated_at')))->toBeLessThan(60);
})->with([
    'user' => [fn () => User::create(['firstname' => 'Pat', 'lastname' => 'Clockspec', 'email' => CLOCK_SPEC_EMAIL, 'password' => 'stored-hash'])],
    'API key' => [fn () => ApiKey::issue(1, 'Clock spec', false, 'Clock spec', ApiKey::EXPIRY_DAYS[0])],
    'member' => [fn () => MemberFixtures::term(97901)],
    'glossary term' => [fn () => Glossary::create(['title' => 'Clock spec', 'body' => 'A term', 'type' => 2, 'visible' => true])],
    'glossary suggestion' => [fn () => Editqueue::create(['user_id' => 1, 'edit_type' => 1, 'title' => 'Clock spec', 'body' => 'A term'])],
]);

describe('an email suppression', function () {
    beforeEach(function () {
        EmailSuppressions::suppress(CLOCK_SPEC_EMAIL, 'hard_bounce');
        $this->row = fn (string $column): ?string => EmailSuppression::where('email', CLOCK_SPEC_EMAIL)->first()->getRawOriginal($column);
    });

    it('starts at the time in UTC', function (string $column) {
        expect(clock_spec_age(($this->row)($column)))->toBeLessThan(60);
    })->with(['suppressed_at', 'created_at']);

    it('is lifted at the time in UTC', function () {
        EmailSuppressions::lift(CLOCK_SPEC_EMAIL);
        expect(clock_spec_age(($this->row)('lifted_at')))->toBeLessThan(60);
    });
});
