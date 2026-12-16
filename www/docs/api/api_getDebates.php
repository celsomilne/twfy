<?php

/**
 * @file
 */

include_once 'api_getHansard.php';

use Illuminate\Support\Collection;
use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Parliament\StateChamber;
use OpenAustralia\TWFY\States\DayOutline;

/**
 *
 */
function api_getDebates_front() {
    $states = api_state_parliaments_enabled() ? array_keys(api_state_chambers()) : [];
    ?>
    <p><big>Fetch Debates.</big></p>
    <p>This includes Oral Questions.</p>
    <h4>Arguments</h4>
    <p>Note you can only supply <strong>one</strong> of the following search terms at present.</p>
    <dl>
        <dt>type (required)</dt>
        <dd>One of "representatives" or "senate"<?php
        if ($states) {
            print ', or a state parliament chamber: "' . implode('", "', $states) . '"';
        }
        ?>.</dd>
        <dt>date</dt>
        <dd>Fetch the debates for this date.</dd>
        <dt>search</dt>
        <dd>Fetch the debates that contain this term.</dd>
        <dt>person</dt>
        <dd>Fetch the debates by a particular person ID.</dd>
        <dt>gid</dt>
        <dd>Fetch the speech or debate that matches this GID.</dd>
        <dt>order (optional, when using search or person)</dt>
        <dd><kbd>d</kbd> for date ordering, <kbd>r</kbd> for relevance ordering.</dd>
        <dt>page (optional, when using search or person)</dt>
        <dd>Page of results to return.</dd>
        <dt>num (optional, when using search or person)</dt>
        <dd>Number of results to return.</dd>
    </dl>

    <?php if ($states) { ?>
    <h4>State parliaments</h4>
    <p>For a state parliament chamber, use date, gid, year, search or person.
    Items have the same fields as federal ones. Their <kbd>listurl</kbd> links to the topic on our state parliament pages, and the <kbd>url</kbd> a year gives is the address of a sitting day without its date.
    A speaker's <kbd>person_id</kbd> works with getStateMember.</p>
    <?php } ?>

    <h4>Proof (draft) Hansard</h4>
    <p>Each item has a <kbd>proof</kbd> field. It is <kbd>true</kbd> when the Parliament had not yet published the final text when we fetched it, so the text may differ from the final version.
    It is <kbd>false</kbd> when the text was final when we fetched it, and <kbd>null</kbd> when we do not know.
    In XML output, <kbd>proof</kbd> contains <kbd>true</kbd> or <kbd>false</kbd>, and is empty when we do not know.</p>

    <h4>Example Response (search)</h4>
    <pre>{
            "info" : {
                "s" : "cows section:lords",
                "results_per_page" : 20,
                "page" : 1,
                "total_results" : 24,
                "first_result" : 1
            },
            "searchdescription" : "containing the word 'cows' in Senate debates",
            "rows" : [{
                "gid" : "2009-02-11.70.21",
                "hdate" : "2009-02-11",
                "htype" : "12",
                "major" : "101",
                "section_id" : "5316",
                "subsection_id" : "5317",
                "relevance" : 99,
                "speaker_id" : "100114",
                "hpos" : "221",
                "proof" : false,
                "body" : "Shut the door. I can hear the <span class=\"hi\">cows</span> coming home!",
                "listurl" : "/senate/?id=2009-02-11.66.2&amp;s=cows+section%3Alords#g70.21",
                "speaker" : {
                    "member_id" : "100114",
                    "title" : "",
                    "first_name" : "Barnaby",
                    "last_name" : "Joyce",
                    "house" : "2",
                    "constituency" : "Queensland",
                    "party" : "National Party",
                    "person_id" : "10350",
                    "url" : "/senator/?m=100114"
                },
                "parent" : {
                    "body" : "Appropriation (Nation Building and Jobs) Bill (No. 1) 2008-2009; Appropriation (Nation Building and Jobs) Bill (No. 2) 2008-2009; Household Stimulus Package Bill 2009; Tax Bonus for Working Australians Bill 2009; Tax Bonus for Working Australians (Consequential Amendments) Bill 2009; Commonwealth Inscribed Stock Amendment Bill 2009: In Committee"
                }
            }]
        }
        </pre>
    <?php
}

/**
 *
 */
function api_getDebates_type($t) {
    if ($t == 'representatives') {
        $list = 'DEBATE';
        $type = 'debates';
    } elseif ($t == 'senate') {
        $list = 'LORDSDEBATE';
        $type = 'lords';
    } elseif ($chamber = api_state_chamber($t)) {
        _api_getDebates_state($chamber);
        return;
    } else {
        api_error('Unknown type');
        return;
    }
    if ($d = get_http_var('date')) {
        _api_getHansard_date($list, $d);
    } elseif (get_http_var('search') || get_http_var('person')) {
        $s = get_http_var('search');
        $pid = get_http_var('person');
        _api_getHansard_search([
            's' => $s,
            'pid' => $pid,
            'type' => $type,
        ]);
    } elseif ($gid = get_http_var('gid')) {
        $redirect = _api_getHansard_gid($list, $gid);
        if (is_string($redirect)) {
            $URL = $_SERVER['REQUEST_URI'];
            $URL = str_replace($gid, $redirect, $URL);
            // header('Location: //' . DOMAIN . $URL);
            // exit;.
        }
    } elseif ($y = get_http_var('year')) {
        _api_getHansard_year($list, $y);
    } else {
        api_error('That is not a valid search.');
    }
}

/**
 *
 */
function api_getDebates_date($d) {
    api_error('You must supply a type');
}

/**
 *
 */
function api_getDebates_search($s) {
    api_error('You must supply a type');
}

/**
 *
 */
function api_getDebates_person($p) {
    api_error('You must supply a type');
}

/**
 *
 */
function api_getDebates_gid($p) {
    api_error('You must supply a type');
}

/**
 * Answers a getDebates call for a state parliament chamber, from the rows its pages show.
 */
function _api_getDebates_state(StateChamber $chamber): void {
    if ($d = get_http_var('date')) {
        _api_getDebates_state_date($chamber, $d);
    } elseif (get_http_var('search') || get_http_var('person')) {
        _api_getHansard_search([
            's' => get_http_var('search'),
            'pid' => get_http_var('person'),
            'type' => basename($chamber->gidPrefix()),
        ]);
    } elseif ($gid = get_http_var('gid')) {
        _api_getDebates_state_gid($chamber, $gid);
    } elseif ($y = get_http_var('year')) {
        _api_getDebates_state_year($chamber, $y);
    } else {
        api_error('That is not a valid search.');
    }
}

/**
 * A state chamber's sitting day as a federal one is given: each section heading, with its subsection headings.
 */
function _api_getDebates_state_date(StateChamber $chamber, string $date): void {
    if (!preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $date, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        api_error('No data to display');
        return;
    }
    $day = _api_getDebates_state_day($chamber, sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]));
    $sections = $day->where('htype', HansardType::MajorHeading->value);
    if ($sections->isEmpty()) {
        api_error('No data to display', 404);
        return;
    }
    $subsections = $day->where('htype', HansardType::MinorHeading->value);
    $rows = _api_getDebates_state_rows($chamber, $day, $sections->concat($subsections));
    $out = [];
    foreach ($sections as $section) {
        $out[] = [
            'entry' => $rows[$section->epobject_id],
            'subs' => $subsections->where('section_id', $section->epobject_id)->map(fn (Hansard $sub): array => $rows[$sub->epobject_id])->values()->all(),
        ];
    }
    api_output($out);
}

/**
 * One item of a state chamber's debates as a federal one is given: its headings, then what it holds.
 *
 * A heading holds the items under it. A section heading with none of its own holds its subsection headings instead.
 */
function _api_getDebates_state_gid(StateChamber $chamber, string $gid): void {
    // A gid starts with its sitting day, so only that day is read.
    $day = preg_match('/^\d{4}-\d{2}-\d{2}(?=\.)/', $gid, $m) ? _api_getDebates_state_day($chamber, $m[0]) : collect();
    $item = $day->firstWhere('gid', $chamber->gidPrefix() . $gid);
    if ($item === null) {
        api_error('Nothing', 404);
        return;
    }
    $section = $item->type === HansardType::MajorHeading ? $item : $day->firstWhere('epobject_id', $item->section_id);
    $subsection = match ($item->type) {
        HansardType::MajorHeading => null,
        HansardType::MinorHeading => $item,
        default => $item->subsection_id === $item->section_id ? null : $day->firstWhere('epobject_id', $item->subsection_id),
    };
    $contents = match ($item->type) {
        HansardType::MajorHeading => $day->where('section_id', $item->epobject_id)->where('subsection_id', $item->epobject_id),
        HansardType::MinorHeading => $day->where('subsection_id', $item->epobject_id),
        default => collect([$item]),
    };
    if ($item->type === HansardType::MajorHeading && $contents->isEmpty()) {
        $contents = $day->where('htype', HansardType::MinorHeading->value)->where('section_id', $item->epobject_id);
    }
    $shown = collect([$section, $subsection])->filter()->concat($contents);
    api_output(array_values(_api_getDebates_state_rows($chamber, $day, $shown)));
}

/**
 * The days in a year a state chamber sat, as a federal one's are given.
 */
function _api_getDebates_state_year(StateChamber $chamber, string $year): void {
    if (!is_numeric($year)) {
        api_error('Please supply a year');
        return;
    }
    $dates = Hansard::query()
      ->toBase()
      ->where('major', $chamber->major())
      ->whereYear('hdate', (int) $year)
      ->distinct()
      ->orderBy('hdate')
      ->pluck('hdate');
    api_output([
        'url' => route('states.debates', [$chamber->state()->value, $chamber->slug()], false) . '/',
        'dates' => $dates->all(),
    ]);
}

/**
 * Every item of a state chamber's sitting day in order, without its text.
 *
 * @return \Illuminate\Support\Collection<int, \OpenAustralia\TWFY\Models\Hansard>
 *   The items, or none when the chamber did not sit that day.
 */
function _api_getDebates_state_day(StateChamber $chamber, string $date): Collection {
    return Hansard::onDay($chamber->major(), $date)
      ->orderBy('hpos')
      ->get(['epobject_id', 'htype', 'gid', 'hpos', 'section_id', 'subsection_id', 'hdate', 'htime', 'source_url', 'major', 'proof', 'speaker_id']);
}

/**
 * Items of a state chamber's sitting day with the fields federal items have.
 *
 * A heading also has how many speeches are under it and the start of the first item under it. Speeches and other
 * items have their speaker. The texts are read in one query and the speakers in another.
 *
 * @param \OpenAustralia\TWFY\Parliament\StateChamber $chamber
 *   The chamber.
 * @param \Illuminate\Support\Collection<int, \OpenAustralia\TWFY\Models\Hansard> $day
 *   Every item of the day, from _api_getDebates_state_day().
 * @param \Illuminate\Support\Collection<int, \OpenAustralia\TWFY\Models\Hansard> $items
 *   The items to give, from the same day.
 *
 * @return array<int, array<string, mixed>>
 *   The items in the order given, by epobject_id.
 */
function _api_getDebates_state_rows(StateChamber $chamber, Collection $day, Collection $items): array {
    $isHeading = fn (Hansard $item): bool => in_array($item->type, [HansardType::MajorHeading, HansardType::MinorHeading], true);
    $under = fn (Hansard $heading): Collection => $heading->type === HansardType::MajorHeading
        ? $day->where('section_id', $heading->epobject_id)->where('subsection_id', $heading->epobject_id)
        : $day->where('subsection_id', $heading->epobject_id);
    $first = $items->filter($isHeading)->mapWithKeys(fn (Hansard $heading): array => [$heading->epobject_id => $under($heading)->first()?->epobject_id]);
    $bodies = Epobject::whereIn('epobject_id', $items->pluck('epobject_id')->concat($first->filter()))->pluck('body', 'epobject_id');
    $speakers = Member::whereIn('member_id', $items->reject($isHeading)->pluck('speaker_id')->filter()->unique())->get()->keyBy('member_id');

    $rows = [];
    foreach ($items as $item) {
        // The API has always given these columns as strings.
        $row = array_map(fn (mixed $value): ?string => $value === null ? null : (string) $value, $item->getAttributes());
        $row['gid'] = fix_gid_from_db($row['gid']);
        $row['proof'] = HANSARDLIST::proof_from_db($item->getAttributes()['proof']);
        $row['body'] = (string) ($bodies[$item->epobject_id] ?? '');
        $row['listurl'] = DayOutline::topicUrl($chamber, $item->hdate, $item->topic);
        if ($isHeading($item)) {
            unset($row['speaker_id']);
            $row['contentcount'] = (string) $under($item)->where('htype', HansardType::Speech->value)->count();
            $firstId = $first[$item->epobject_id];
            if ($firstId !== null && isset($bodies[$firstId])) {
                $row['excerpt'] = trim_characters($bodies[$firstId], 0, 200);
            }
        } else {
            $row['listurl'] .= '#' . $item->anchor;
            $speaker = $speakers[$item->speaker_id] ?? null;
            $row['speaker'] = $speaker ? _api_getDebates_state_speaker($speaker) : [];
        }
        $rows[$item->epobject_id] = $row;
    }
    return $rows;
}

/**
 * A state parliament speaker as a federal one is given.
 */
function _api_getDebates_state_speaker(Member $member): array {
    $speaker = [
        'member_id' => (string) $member->member_id,
        'title' => $member->title,
        'first_name' => $member->first_name,
        'last_name' => $member->last_name,
        'house' => (string) $member->house,
        'constituency' => $member->constituency,
        'party' => $member->party_name,
        'person_id' => (string) $member->person_id,
        'url' => $member->profile_url,
    ];
    if ($member->avatar_url) {
        $speaker['image'] = $member->avatar_url;
    }
    return $speaker;
}
