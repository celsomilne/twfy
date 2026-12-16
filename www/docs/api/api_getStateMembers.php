<?php

/**
 * @file
 */

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use OpenAustralia\TWFY\Enums\MemberOrder;
use OpenAustralia\TWFY\Models\Member;

/**
 *
 */
function api_getStateMembers_front() {
    ?>
    <p><big>Fetch a list of members of a state parliament chamber.</big></p>

    <h4>Arguments</h4>
    <dl>
        <dt>chamber (required)</dt>
        <dd>The chamber: one of "<?php print implode('", "', array_keys(api_state_chambers())); ?>".</dd>
        <dt>date (optional)</dt>
        <dd>Fetch the list of members as it was on this date. Without it, the list is of the members sitting now.</dd>
        <dt>party (optional)</dt>
        <dd>Fetch the list of members from the given party, named as the list gives it.</dd>
        <dt>search (optional)</dt>
        <dd>Fetch the list of members with every word of this in their name or electorate.</dd>
    </dl>

    <p>Each member has the fields getRepresentatives gives, with <kbd>constituency</kbd> holding their electorate, or
    their region for an upper house that has them. <kbd>parliament</kbd> and <kbd>chamber</kbd> name where they sit, and
    <kbd>url</kbd> is their page on this site. Their <kbd>person_id</kbd> works with getStateMember.</p>

    <h4>Example Response</h4>
    <pre>
        [{
            "member_id" : "3040011",
            "house" : "3",
            "first_name" : "Ada",
            "last_name" : "Example",
            "constituency" : "Exampleton",
            "party" : "Example Party",
            "entered_house" : "2023-03-25",
            "left_house" : "9999-12-31",
            "entered_reason" : "general_election",
            "left_reason" : "still_in_office",
            "person_id" : "3004001",
            "title" : "Ms",
            "lastupdate" : "2026-03-06 07:12:44",
            "full_name" : "Ada Example",
            "name" : "Ada Example",
            "parliament" : "nsw",
            "chamber" : "assembly",
            "url" : "/states/nsw/members/4001"
        }]
    </pre>
    <?php
}

/**
 * The members of a state chamber, as the chamber's members page lists them, or on a date.
 */
function api_getStateMembers_chamber(string $name): void {
    $chamber = api_state_chamber($name);
    if ($chamber === null) {
        api_error('Unknown chamber');
        return;
    }
    $search = get_http_var('search');
    $party = get_http_var('party');
    $date = get_http_var('date');
    if ($date === '') {
        $members = Member::sittingList($chamber, MemberOrder::LastName, $search, $party === '' ? null : $party);
    } elseif ($parsed = parse_date($date)) {
        $members = Member::inHouse($chamber)
          ->coveringDate($parsed['iso'])
          ->matching($search)
          ->when($party !== '', fn (Builder $query): Builder => $query->ofParty($party))
          ->orderBy('last_name')
          ->orderBy('first_name')
          ->get();
    } else {
        api_error('Invalid date format');
        return;
    }
    _api_getStateMembers_output($members);
}

/**
 *
 */
function api_getStateMembers_date($date) {
    api_error('You must supply a chamber');
}

/**
 *
 */
function api_getStateMembers_party($party) {
    api_error('You must supply a chamber');
}

/**
 *
 */
function api_getStateMembers_search($search) {
    api_error('You must supply a chamber');
}

/**
 * Sends state parliament members as federal ones are sent, last changed when the latest of them was.
 *
 * @param \Illuminate\Support\Collection<int, \OpenAustralia\TWFY\Models\Member> $members
 *   The members.
 */
function _api_getStateMembers_output(Collection $members): void {
    $lastModified = $members->max(fn (Member $member): int => (int) $member->lastupdate?->getTimestamp());
    api_output($members->map(_api_getStateMembers_row(...))->values()->all(), $lastModified);
}

/**
 * A state parliament member with the fields a federal one has, and the parliament and chamber they sit in.
 */
function _api_getStateMembers_row(Member $member): array {
    $chamber = $member->memberHouse();
    // The API has always given the columns as strings, without HTML entities.
    $row = array_map(fn (mixed $value): ?string => $value === null ? null : html_entity_decode((string) $value), $member->getAttributes());
    $row['full_name'] = html_entity_decode($member->full_name);
    $row['name'] = $row['full_name'];
    $row['party'] = html_entity_decode($member->party_name);
    $row['parliament'] = $chamber->state()->value;
    $row['chamber'] = $chamber->slug();
    $row['url'] = $member->profile_url;
    if ($member->avatar_url) {
        $row['image'] = $member->avatar_url;
    }
    return $row;
}
