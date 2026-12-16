<?php

/**
 * @file
 * Someone's own API keys on /account/api-keys. Uses fictional users and keys.
 */

require_once __DIR__ . '/../../../bootstrap.php';
require_once __DIR__ . '/../../Support/AccountRequests.php';
require_once __DIR__ . '/../../Support/MemberPageStubs.php';

use Illuminate\Support\Facades\DB;
use OpenAustralia\TWFY\Models\ApiKey;
use OpenAustralia\TWFY\Models\ApiStat;
use OpenAustralia\TWFY\Models\User;

uses(TransactionalTestCase::class);

defined('WEBPATH') || define('WEBPATH', '/');

beforeEach(function () {
    MemberPageStubs::bind();

    $this->user = User::create(['firstname' => 'Pat', 'lastname' => 'Keyspec', 'email' => 'pat.keyspec@example.test', 'password' => 'stored-hash', 'confirmed' => true]);
    $this->session = AccountRequests::signIn($this->user);
    $this->key = ApiKey::forceCreate(['user_id' => $this->user->user_id, 'api_key' => 'keyspecAaaaaaaaaaaaaaaaa', 'name' => 'Pat keyspec app', 'commercial' => 0, 'created' => '2026-01-01 00:00:00', 'reason' => 'Key specs']);
    $this->page = fn () => AccountRequests::send('GET', '/account/api-keys', [], $this->session)->getContent();
});

afterEach(function () {
    MemberPageStubs::restoreVisitor();
    laravel_spec_new_request();
});

/**
 * Logs a call with the key, the given number of hours ago by the database's clock.
 */
function keyspec_call(string $key, int $hoursAgo): void {
    ApiStat::forceCreate(['api_key' => $key, 'ip_address' => '127.0.0.1', 'query_time' => DB::raw("NOW() - INTERVAL $hoursAgo HOUR"), 'query' => 'getSenators']);
}

/**
 * Another person's key.
 */
function keyspec_other_key(): ApiKey {
    $other = User::create(['firstname' => 'Sam', 'lastname' => 'Keyspec', 'email' => 'sam.keyspec@example.test', 'password' => 'stored-hash', 'confirmed' => true]);

    return ApiKey::forceCreate(['user_id' => $other->user_id, 'api_key' => 'keyspecBbbbbbbbbbbbbbbbb', 'commercial' => 0, 'created' => '2026-01-01 00:00:00', 'reason' => 'Key specs']);
}

describe('GET /account/api-keys', function () {
    it('needs a signed-in user', function () {
        expect(AccountRequests::send('GET', '/account/api-keys')->getStatusCode())->toBe(302);
    });

    it('names the key', function () {
        expect(($this->page)())->toContain('Pat keyspec app');
    });

    it('shows the key', function () {
        expect(($this->page)())->toContain('keyspecAaaaaaaaaaaaaaaaa');
    });

    it('leaves out a deleted key', function () {
        $this->key->update(['deleted_at' => '2026-02-01 00:00:00']);

        expect(($this->page)())->toContain('any keys yet')->not->toContain('keyspecAaaaaaaaaaaaaaaaa');
    });

    it('leaves out another person\'s key', function () {
        keyspec_other_key();

        expect(($this->page)())->toContain('keyspecAaaaaaaaaaaaaaaaa')->not->toContain('keyspecBbbbbbbbbbbbbbbbb');
    });

    it('shows when the key expires', function () {
        $this->key->update(['expires_at' => '2027-03-04 00:00:00']);

        expect(($this->page)())->toContain('Expires 4 March 2027.');
    });

    it('shows an expired key as expired', function () {
        $this->key->update(['expires_at' => '2026-02-03 00:00:00']);

        expect(($this->page)())->toContain('Expired 3 February 2026.');
    });

    it('counts calls by period', function () {
        foreach ([1, 2, 30, 24 * 10, 24 * 60] as $hoursAgo) {
            keyspec_call('keyspecAaaaaaaaaaaaaaaaa', $hoursAgo);
        }

        expect(($this->page)())->toContain('Calls in the last 24 hours: 2, week: 3, month: 4, all time: 5');
    });

    it('counts calls in one query', function () {
        ApiKey::forceCreate(['user_id' => $this->user->user_id, 'api_key' => 'keyspecCcccccccccccccccc', 'commercial' => 0, 'created' => '2026-01-01 00:00:00', 'reason' => 'Key specs']);
        DB::flushQueryLog();
        DB::enableQueryLog();
        ($this->page)();

        expect(collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'api_stats'))->count())->toBe(1);
    });
});

describe('POST /account/api-keys', function () {
    beforeEach(function () {
        $this->make = fn (array $input) => AccountRequests::send('POST', '/account/api-keys', $input + ['name' => 'Second app', 'commercial' => '0', 'reason' => 'Testing', 'expiry' => '90'], $this->session);
    });

    it('makes a named key', function () {
        ($this->make)([]);

        expect($this->user->apiKeys()->where('name', 'Second app')->exists())->toBeTrue();
    });

    it('makes a key that works', function () {
        ($this->make)([]);

        expect(ApiKey::active()->where('name', 'Second app')->exists())->toBeTrue();
    });

    it('expires the key when chosen', function () {
        ($this->make)([]);

        expect(ApiKey::where('name', 'Second app')->value(DB::raw('DATEDIFF(expires_at, NOW())')))->toBe(90);
    });

    it('needs each field', function (string $field) {
        $status = ($this->make)([$field => ''])->getStatusCode();

        expect([$status, ApiKey::where('reason', 'Testing')->exists()])->toBe([302, false]);
    })->with(['name', 'commercial', 'reason', 'expiry']);

    it('refuses an expiry not offered', function () {
        $status = ($this->make)(['expiry' => '3650'])->getStatusCode();

        expect([$status, ApiKey::where('reason', 'Testing')->exists()])->toBe([302, false]);
    });

    it('needs a CSRF token', function () {
        expect(AccountRequests::send('POST', '/account/api-keys', ['name' => 'Second app', 'commercial' => '0', 'reason' => 'Testing', 'expiry' => '90'], $this->session, false)->getStatusCode())->toBe(419);
    });
});

describe('PUT /account/api-keys/{key}', function () {
    it('renames the key', function () {
        AccountRequests::send('PUT', '/account/api-keys/' . $this->key->id, ['name' => 'Renamed app'], $this->session);

        expect($this->key->fresh()->name)->toBe('Renamed app');
    });

    it('needs a name', function () {
        $status = AccountRequests::send('PUT', '/account/api-keys/' . $this->key->id, ['name' => ''], $this->session)->getStatusCode();

        expect([$status, $this->key->fresh()->name])->toBe([302, 'Pat keyspec app']);
    });

    it('leaves another person\'s key alone', function () {
        $other = keyspec_other_key();
        foreach ([$this->key, $other] as $key) {
            AccountRequests::send('PUT', '/account/api-keys/' . $key->id, ['name' => 'Renamed app'], $this->session);
        }

        expect([$this->key->fresh()->name, $other->fresh()->name])->toBe(['Renamed app', null]);
    });
});

describe('DELETE /account/api-keys/{key}', function () {
    it('stops the key working', function () {
        AccountRequests::send('DELETE', '/account/api-keys/' . $this->key->id, [], $this->session);

        expect(ApiKey::active()->where('api_key', 'keyspecAaaaaaaaaaaaaaaaa')->exists())->toBeFalse();
    });

    it('keeps the row for usage reports', function () {
        AccountRequests::send('DELETE', '/account/api-keys/' . $this->key->id, [], $this->session);

        expect($this->key->fresh()->deleted_at)->not->toBeNull();
    });

    it('leaves another person\'s key alone', function () {
        $other = keyspec_other_key();
        foreach ([$this->key, $other] as $key) {
            AccountRequests::send('DELETE', '/account/api-keys/' . $key->id, [], $this->session);
        }

        expect([$this->key->fresh()->deleted_at !== null, $other->fresh()->deleted_at])->toBe([true, null]);
    });

    it('needs a CSRF token', function () {
        expect(AccountRequests::send('DELETE', '/account/api-keys/' . $this->key->id, [], $this->session, false)->getStatusCode())->toBe(419);
    });
});
