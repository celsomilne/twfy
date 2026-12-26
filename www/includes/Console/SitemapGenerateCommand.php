<?php

namespace OpenAustralia\TWFY\Console;

use Illuminate\Console\Command;
use OpenAustralia\TWFY\Sitemap\SitemapWriter;
use OpenAustralia\TWFY\Sitemap\SitePages;

/**
 * Writes the sitemap that tells search engines which pages the site has.
 */
class SitemapGenerateCommand extends Command
{
    protected $signature = 'sitemap:generate {--output-dir= : The folder for sitemap.xml, the web root by default}';

    protected $description = 'Writes sitemap.xml and the files it lists';

    /**
     * Writes the files.
     */
    public function handle(SitePages $pages): int
    {
        $folder = rtrim($this->option('output-dir') ?: public_path(), '/');
        $sitemap = new SitemapWriter($folder, 'https://'.DOMAIN);
        $pages->addTo($sitemap);
        $sitemap->finish();
        $this->line("Wrote $folder/sitemap.xml", verbosity: 'v');

        return self::SUCCESS;
    }
}
