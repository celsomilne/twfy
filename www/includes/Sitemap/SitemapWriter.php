<?php

namespace OpenAustralia\TWFY\Sitemap;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;

/**
 * Writes sitemap.xml and the numbered, compressed files of addresses that it lists.
 */
class SitemapWriter
{
    private const XMLNS = 'http://www.sitemaps.org/schemas/sitemap/0.9';

    /**
     * The most bytes in one file before compression. The protocol's limit is 50 MB.
     */
    private const MAX_BYTES = 10485760;

    private string $urls = '';

    private int $count = 0;

    private ?Carbon $latest = null;

    /**
     * The entries of sitemap.xml so far, one for each file written.
     *
     * @var list<string>
     */
    private array $files = [];

    /**
     * @param  string  $folder
     *                          Where sitemap.xml goes, with the other files in sitemaps/ under it.
     * @param  string  $site
     *                        The start of every address, such as https://www.openaustralia.org.au.
     * @param  int  $maxUrls
     *                        The most addresses in one file, which the protocol limits to 50,000.
     */
    public function __construct(private readonly string $folder, private readonly string $site, private readonly int $maxUrls = 50000)
    {
        File::ensureDirectoryExists("$folder/sitemaps");
    }

    /**
     * Adds a page.
     *
     * @param  string  $path
     *                        Its address from the root of the site, such as /mps/. Not encoded for XML.
     * @param  string  $frequency
     *                             How often it changes: hourly, daily, weekly or monthly.
     * @param  Carbon|null  $modified
     *                                 When it last changed, if known.
     */
    public function add(string $path, string $frequency, ?Carbon $modified = null): void
    {
        $url = '<url><loc>'.e($this->site.$path)."</loc><changefreq>$frequency</changefreq>".$this->lastModified($modified).'</url>';
        if ($this->count === $this->maxUrls || strlen($this->urls) + strlen($url) > self::MAX_BYTES) {
            $this->finishFile();
        }
        $this->urls .= $url;
        $this->count++;
        $this->latest = max($this->latest, $modified);
    }

    /**
     * Writes the last file, and then sitemap.xml, so that it never lists a file that isn't there.
     */
    public function finish(): void
    {
        $this->finishFile();
        File::replace("$this->folder/sitemap.xml", '<?xml version="1.0" encoding="UTF-8"?><sitemapindex xmlns="'.self::XMLNS.'">'.implode('', $this->files).'</sitemapindex>', 0644);
    }

    /**
     * Writes the addresses so far to the next numbered file.
     */
    private function finishFile(): void
    {
        $name = 'sitemaps/sitemap'.(count($this->files) + 1).'.xml.gz';
        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="'.self::XMLNS."\">$this->urls</urlset>";
        File::replace("$this->folder/$name", gzencode($xml), 0644);
        $this->files[] = '<sitemap><loc>'.e("$this->site/$name").'</loc>'.$this->lastModified($this->latest).'</sitemap>';
        $this->urls = '';
        $this->count = 0;
        $this->latest = null;
    }

    /**
     * The lastmod element, or nothing when the time isn't known.
     */
    private function lastModified(?Carbon $time): string
    {
        return $time ? '<lastmod>'.$time->copy()->utc()->toIso8601String().'</lastmod>' : '';
    }
}
