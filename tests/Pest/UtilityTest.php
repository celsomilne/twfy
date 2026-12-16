<?php

/**
 * @file
 */

use League\Plates\Engine;

require_once __DIR__ . '/../../www/includes/utility.php';

describe('get_plates_engine()', function () {
    it('returns a Plates engine', function () {
        expect(get_plates_engine())->toBeInstanceOf(Engine::class);
    });

    // page.php's footer render and a page-specific template both call this in
    // the same request, so sharing one instance is the point, not a detail.
    describe('when called again', function () {
        it('returns the same instance', function () {
            expect(get_plates_engine())->toBe(get_plates_engine());
        });
    });
});

describe('member_full_name()', function () {
    describe('with a Victorian or South Australian house', function () {
        it('gives the name without a title', function (int $house) {
            expect(member_full_name($house, 'Ms', 'Zara', 'Crossing', 'Testville'))->toBe('Zara Crossing');
        })->with([5, 6, 7, 8]);
    });
});
