<?php

/**
 * @file
 */

use OpenAustralia\TWFY\Features\UserFeatures;
use OpenAustralia\TWFY\Models\ApiKey;
use OpenAustralia\TWFY\Models\Hansard;

/**
 * The site tests/Live/run.sh serves from this checkout, loaded with production's data.
 *
 * The specs read the site over HTTP, as anyone would, and its database to find what was loaded.
 */
final class LiveSite {

    /**
     * The API key the specs call with.
     */
    public const KEY = 'LiveSuiteKey000000000000';

    /**
     * How the specs name themselves to production.
     */
    private const USER_AGENT = 'OpenAustralia.org.au live tests (https://github.com/openaustralia/twfy)';

    /**
     * Skips the spec unless run.sh is serving the site.
     */
    public static function skipUnlessServed(): void {
        if (getenv('LIVE_URL') === false) {
            test()->markTestSkipped('Run with make test-live');
        }
    }

    /**
     * Gives the specs an API key, and shows the site the state parliaments, which are behind a flag until they launch.
     */
    public static function prepare(): void {
        if (getenv('LIVE_URL') === false) {
            return;
        }
        ApiKey::firstOrCreate(['api_key' => self::KEY], [
            'user_id' => 0,
            'commercial' => false,
            'created' => date('Y-m-d H:i:s'),
            'reason' => 'The live suite',
        ]);
        twfy_laravel();
        UserFeatures::setSite(UserFeatures::STATE_PARLIAMENTS, true);
    }

    /**
     * The HTTP status of a page on the site, without following redirects.
     */
    public static function status(string $path): int {
        return self::get($path)['status'];
    }

    /**
     * The HTML of a page on the site.
     */
    public static function page(string $path): string {
        return self::get($path)['body'];
    }

    /**
     * The answer to an API call, decoded, skipping the spec when this checkout's API doesn't have the call.
     *
     * @param array<string, string> $params
     *   The call's parameters.
     */
    public static function api(string $method, array $params = []): mixed {
        $body = self::get("/api/$method?" . http_build_query($params + ['key' => self::KEY, 'output' => 'js']))['body'];
        if (str_contains($body, 'Unknown function')) {
            test()->markTestSkipped("This checkout's API has no $method");
        }
        $data = json_decode($body, true);
        if (($data['error'] ?? null) === 'Unknown type') {
            test()->markTestSkipped("This checkout's $method has no type {$params['type']}");
        }
        return $data;
    }

    /**
     * Production's answer to the same API call, read from its API explorer (/api/docs/<method>), which needs no key.
     *
     * The explorer shows the call's output in the last <pre> of its page.
     *
     * @param array<string, string> $params
     *   The call's parameters.
     */
    public static function production(string $method, array $params = []): mixed {
        $url = (getenv('LIVE_PRODUCTION_URL') ?: 'https://www.openaustralia.org.au') . "/api/docs/$method?"
          . http_build_query($params + ['output' => 'js']);
        $context = stream_context_create(['http' => ['timeout' => 120, 'user_agent' => self::USER_AGENT]]);
        $page = file_get_contents($url, false, $context);
        if ($page === false || !preg_match_all('#<pre>(.*?)</pre>#s', $page, $pre)) {
            throw new RuntimeException("Production gave no answer to $url");
        }
        return json_decode(html_entity_decode(end($pre[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * An API answer without what differs between any two sites loaded from the same data: when each row was written,
     * the numbers MySQL gave the rows as they went in, and members' photos, which the parser's member-images.rb puts
     * on production's server rather than in the database.
     */
    public static function comparable(mixed $answer): mixed {
        if (!is_array($answer)) {
            return $answer;
        }
        $answer = array_diff_key($answer, array_flip([
            'lastupdate', 'created_at', 'updated_at', 'moffice_id', 'epobject_id', 'section_id', 'subsection_id', 'image',
        ]));
        return array_map(self::comparable(...), $answer);
    }

    /**
     * The latest day loaded of a chamber's debates, or null for none.
     */
    public static function latestDay(int $major): ?string {
        return Hansard::query()->toBase()->where('major', $major)->max('hdate');
    }

    /**
     * How many members were sitting on a day, by default now, in one of production's published members files, such as
     * senators.xml.
     */
    public static function sittingInPublishedFile(string $file, string $day = '9999-12-31'): int {
        $members = simplexml_load_file(getenv('LIVE_DATA') . '/members/' . $file)->xpath('//member');
        return count(array_filter($members, fn ($member) => (string) $member['fromdate'] <= $day && $day <= (string) $member['todate']));
    }

    /**
     * The links of headings from getDebates whose pages don't answer 200, with the status each gave.
     *
     * Federal section headings have no link, so only the others are tried. Headings with no links at all count as
     * one broken link, so that a spec can't pass on nothing.
     *
     * @param list<array<string, mixed>> $headings
     *   The headings.
     *
     * @return array<string, int>
     *   The statuses by link, empty when every page loads.
     */
    public static function brokenLinks(array $headings): array {
        $urls = array_unique(array_column($headings, 'listurl'));
        if ($urls === []) {
            return ['(no links)' => 0];
        }
        $broken = [];
        foreach ($urls as $url) {
            $status = self::status($url);
            if ($status !== 200) {
                $broken[$url] = $status;
            }
        }
        return $broken;
    }

    /**
     * Fetches a page, giving its status and body.
     *
     * @return array{status: int, body: string}
     *   The response.
     */
    private static function get(string $path): array {
        $context = stream_context_create(['http' => ['ignore_errors' => true, 'follow_location' => false, 'timeout' => 120]]);
        $body = file_get_contents(getenv('LIVE_URL') . $path, false, $context);
        preg_match('#^HTTP/\S+ (\d{3})#', $http_response_header[0] ?? '', $status);
        return ['status' => (int) ($status[1] ?? 0), 'body' => (string) $body];
    }

}
