<?php

/**
 * @file
 */

include_once 'api_getStateMembers.php';

use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Parliament\StateChamber;

/**
 *
 */
function api_getStateMember_front() {
    ?>
    <p><big>Fetch a particular member of a state parliament.</big></p>

    <h4>Arguments</h4>
    <dl>
        <dt>id (required)</dt>
        <dd>The person ID of the member, as getStateMembers or a speech's speaker gives it. This returns each of their
            terms in a state parliament, the latest first, with the fields getStateMembers gives.</dd>
    </dl>

    <?php
}

/**
 * Every term a person has had in a state parliament, the latest first.
 */
function api_getStateMember_id(string $id): void {
    $houses = [];
    foreach (State::cases() as $state) {
        array_push($houses, ...array_map(fn (StateChamber $chamber): int => $chamber->number(), $state->chambers()));
    }
    $members = Member::where('person_id', (int) $id)->whereIn('house', $houses)->orderByDesc('left_house')->get();
    if ($members->isEmpty()) {
        api_error('Unknown person ID', 404);
        return;
    }
    _api_getStateMembers_output($members);
}
