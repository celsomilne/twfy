<?php

namespace OpenAustralia\TWFY\Sitemap;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Enums\House;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Member;

// For make_member_url(), which profile addresses use.
require_once __DIR__.'/../utility.php';

/**
 * The pages the sitemap tells search engines about: the federal debates and members, the news and the fixed pages.
 */
class SitePages
{
    /**
     * Pages whose content rarely changes.
     */
    private const FIXED = ['/mps/', '/senators/', '/about/', '/contact/', '/help/', '/houserules/', '/mp/', '/privacy/', '/search/', '/alert/'];

    /**
     * Adds every page, the most often changed first.
     */
    public function addTo(SitemapWriter $sitemap): void
    {
        $news = $this->news();
        $latest = collect(House::cases())->mapWithKeys(fn (House $house): array => [$house->value => $this->latestChange($house)]);
        $latestNews = $news->max('modified');

        $sitemap->add('/', 'hourly', collect([$latestNews])->concat($latest)->filter()->max());
        $sitemap->add('/debates/', 'daily', $latest[House::Representatives->value]);
        $sitemap->add('/hansard/', 'daily', $latest->filter()->max());
        $sitemap->add('/senate/', 'daily', $latest[House::Senate->value]);
        $sitemap->add('/news/', 'weekly', $latestNews);
        foreach (self::FIXED as $path) {
            $sitemap->add($path, 'monthly');
        }

        foreach (House::cases() as $house) {
            $this->addDebates($sitemap, $house);
        }
        foreach ($this->members() as $member) {
            $sitemap->add($member->profile_url, 'daily');
        }
        foreach ($news as $item) {
            $sitemap->add($item['url'], 'monthly', $item['modified']);
        }
    }

    /**
     * Adds each of a house's sitting days, and each proceeding, topic and speech in them.
     */
    private function addDebates(SitemapWriter $sitemap, House $house): void
    {
        $items = fn () => Hansard::query()->toBase()->where('major', $house->debatesMajor());

        $days = $items()->groupBy('hdate')->orderBy('hdate')->select('hdate')->selectRaw('MAX(modified) AS modified')->get();
        foreach ($days as $day) {
            $sitemap->add($house->dayUrl(Carbon::parse($day->hdate)), 'monthly', $this->time($day->modified));
        }

        // A heading changes when anything under it does.
        $changed = fn (string $heading) => $items()->where($heading, '!=', 0)->groupBy($heading)->selectRaw("$heading, MAX(modified) AS modified")->pluck('modified', $heading);
        $proceedings = $changed('section_id');
        $topics = $changed('subsection_id');
        $topicCounts = $items()->where('htype', HansardType::MinorHeading->value)->groupBy('section_id')->selectRaw('section_id, COUNT(*) AS topics')->pluck('topics', 'section_id');

        foreach ($items()->select(['epobject_id', 'gid', 'htype', 'modified'])->lazyById(5000, 'epobject_id') as $item) {
            // A proceeding with one topic redirects to it.
            if ($item->htype === HansardType::MajorHeading->value && (int) $topicCounts->get($item->epobject_id) === 1) {
                continue;
            }
            $modified = max($item->modified, $proceedings->get($item->epobject_id), $topics->get($item->epobject_id));
            $sitemap->add($house->debateUrl(substr($item->gid, strlen($house->gidPrefix()))), 'monthly', $this->time($modified));
        }
    }

    /**
     * When anything on the house's latest sitting day last changed.
     */
    private function latestChange(House $house): ?Carbon
    {
        $items = Hansard::query()->toBase()->where('major', $house->debatesMajor());

        return $this->time((clone $items)->where('hdate', (clone $items)->max('hdate'))->max('modified'));
    }

    /**
     * Each person's latest term in federal Parliament.
     *
     * @return Collection<int, Member>
     *                                 The terms.
     */
    private function members(): Collection
    {
        return Member::query()->federal()->orderBy('person_id')->orderByDesc('entered_house')->get()->unique('person_id');
    }

    /**
     * The news items.
     *
     * @return Collection<int, array{url: string, modified: Carbon}>
     *                                                               The items.
     */
    private function news(): Collection
    {
        global $all_news;
        require_once __DIR__.'/../../docs/news/editme.php';

        return collect($all_news)->values()->map(fn (array $item): array => [
            'url' => news_individual_link($item[2], $item[0]),
            'modified' => Carbon::parse($item[2]),
        ]);
    }

    /**
     * A time from the database, which keeps them in UTC.
     */
    private function time(?string $time): ?Carbon
    {
        return $time === null ? null : Carbon::parse($time, 'UTC');
    }
}
