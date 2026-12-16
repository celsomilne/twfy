<?php

/**
 * @file
 * Which API keys work.
 */

require_once __DIR__ . '/../bootstrap.php';

use OpenAustralia\TWFY\Models\ApiKey;

uses(TransactionalTestCase::class);

describe('ApiKey::active()', function () {
    beforeEach(function () {
        $this->key = ApiKey::create([
            'user_id' => 1,
            'api_key' => 'testkey991aaaaaaaaaaaaaa',
            'commercial' => 0,
            'created' => '2025-01-01 00:00:00',
            'reason' => 'Test',
        ]);
    });

    it('includes an enabled key', function () {
        expect(ApiKey::active()->where('api_key', $this->key->api_key)->exists())->toBeTrue();
    });

    it('leaves out a disabled key', function () {
        $this->key->update(['disabled' => '2025-01-02 00:00:00']);

        expect(ApiKey::active()->where('api_key', $this->key->api_key)->exists())->toBeFalse();
    });

    it('leaves out a deleted key', function () {
        $this->key->update(['deleted_at' => '2025-01-02 00:00:00']);

        expect(ApiKey::active()->where('api_key', $this->key->api_key)->exists())->toBeFalse();
    });

    it('leaves out an expired key', function () {
        $this->key->update(['expires_at' => '2025-01-02 00:00:00']);

        expect(ApiKey::active()->where('api_key', $this->key->api_key)->exists())->toBeFalse();
    });

});
