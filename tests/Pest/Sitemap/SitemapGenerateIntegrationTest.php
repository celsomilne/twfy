<?php

/**
 * @file
 * The sitemap:generate command and the files it writes. Uses made-up debates and members.
 */

require_once __DIR__.'/../../bootstrap.php';
require_once __DIR__.'/../Support/MemberFixtures.php';

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Sitemap\SitemapWriter;

defined('DOMAIN') || define('DOMAIN', 'www.example.org');

uses(TransactionalTestCase::class);

/**
 * Saves an item of made-up debates on 4 March 2036, last changed at an hour that day.
 *
 * @param  array<string, int>  $row
 *                                   Columns to set beyond the defaults.
 */
function sitemap_spec_item(int $id, string $gid, int $htype, int $hour, array $row = []): void
{
    Hansard::create($row + [
        'epobject_id' => $id,
        'gid' => "uk.org.publicwhip/$gid",
        'htype' => $htype,
        'major' => 1,
        'hdate' => '2036-03-04',
        'modified' => "2036-03-04 $hour:00:00",
    ]);
}

/**
 * Each address in the sitemap's files, with when it last changed.
 *
 * @return array<string, string>
 *                               The last change, or an empty string, by address.
 */
function sitemap_spec_pages(string $folder): array
{
    $pages = [];
    foreach (simplexml_load_file("$folder/sitemap.xml")->sitemap as $file) {
        $path = $folder.parse_url((string) $file->loc, PHP_URL_PATH);
        foreach (simplexml_load_string(gzdecode(File::get($path)))->url as $url) {
            $pages[(string) $url->loc] = (string) $url->lastmod;
        }
    }

    return $pages;
}

beforeEach(function () {
    $this->folder = sys_get_temp_dir().'/sitemap-spec-'.bin2hex(random_bytes(4));
});

afterEach(function () {
    File::deleteDirectory($this->folder);
});

describe('sitemap:generate', function () {
    beforeEach(function () {
        $this->site = 'https://'.DOMAIN;
        sitemap_spec_item(990001, 'debate/2036-03-04.1.1', 10, 10);
        sitemap_spec_item(990002, 'debate/2036-03-04.1.2', 11, 10, ['section_id' => 990001]);
        sitemap_spec_item(990003, 'debate/2036-03-04.1.3', 12, 15, ['section_id' => 990001, 'subsection_id' => 990002]);
        sitemap_spec_item(990004, 'debate/2036-03-04.1.4', 11, 11, ['section_id' => 990001]);
        sitemap_spec_item(990005, 'lords/2036-03-04.2.1', 10, 9, ['major' => 101]);
        sitemap_spec_item(990006, 'lords/2036-03-04.2.2', 11, 9, ['major' => 101, 'section_id' => 990005]);
        sitemap_spec_item(990007, 'nswla/2036-03-04.3.1', 12, 9, ['major' => 201]);
        MemberFixtures::term(990010, ['person_id' => 990010, 'last_name' => 'Early', 'entered_house' => '2030-01-01', 'left_house' => '2033-01-01']);
        MemberFixtures::term(990011, ['person_id' => 990010, 'last_name' => 'Later', 'entered_house' => '2033-01-01']);
        MemberFixtures::term(990012, ['house' => 3, 'last_name' => 'Statesample']);
        Artisan::call('sitemap:generate', ['--output-dir' => $this->folder]);
        $this->pages = sitemap_spec_pages($this->folder);
    });

    it('lists a speech at its own address', function () {
        expect($this->pages["$this->site/debates/?id=2036-03-04.1.3"])->toBe('2036-03-04T15:00:00+00:00');
    });

    it('dates a heading by the latest change under it', function (string $id, string $hour) {
        expect($this->pages["$this->site/debates/?id=2036-03-04.$id"])->toBe("2036-03-04T$hour:00:00+00:00");
    })->with(['proceeding' => ['1.1', '15'], 'topic' => ['1.2', '15'], 'topic without speeches' => ['1.4', '11']]);

    it('leaves out a proceeding that redirects to its only topic', function () {
        expect(array_keys($this->pages))->toContain("$this->site/senate/?id=2036-03-04.2.2")->not->toContain("$this->site/senate/?id=2036-03-04.2.1");
    });

    it('lists each house\'s sitting day', function (string $path, string $hour) {
        expect($this->pages["$this->site/$path/?d=2036-03-04"])->toBe("2036-03-04T$hour:00:00+00:00");
    })->with([['debates', '15'], ['senate', '09']]);

    it('dates the front page by the latest change to the debates', function () {
        expect($this->pages["$this->site/"])->toBe('2036-03-04T15:00:00+00:00');
    });

    it('lists a member once, by their latest term', function () {
        expect(array_values(preg_grep('/early|later/', array_keys($this->pages))))->toHaveCount(1)->{0}->toContain('/mp/robin_later/');
    });

    it('leaves out state debates and members', function () {
        expect(preg_grep('/2036-03-04\.3|statesample/', array_keys($this->pages)))->toBe([]);
    });

    it('lists the news', function () {
        expect($this->pages)->toHaveKey("$this->site/news/archives/2008/06/16/public_launch_of");
    });
});

describe('SitemapWriter', function () {
    it('starts another file when one is full', function () {
        $sitemap = new SitemapWriter($this->folder, 'https://example.org', 2);
        foreach (['/a', '/b', '/c'] as $path) {
            $sitemap->add($path, 'monthly');
        }
        $sitemap->finish();

        expect(array_map('basename', glob("$this->folder/sitemaps/*")))->toBe(['sitemap1.xml.gz', 'sitemap2.xml.gz'])
            ->and(array_keys(sitemap_spec_pages($this->folder)))->toBe(['https://example.org/a', 'https://example.org/b', 'https://example.org/c']);
    });

    it('escapes an address', function () {
        $sitemap = new SitemapWriter($this->folder, 'https://example.org');
        $sitemap->add('/?a=1&b=2', 'monthly');
        $sitemap->finish();

        expect(array_keys(sitemap_spec_pages($this->folder)))->toBe(['https://example.org/?a=1&b=2']);
    });
});
