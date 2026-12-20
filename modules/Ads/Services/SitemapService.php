<?php

namespace Modules\Ads\Services;

use Illuminate\Support\Facades\Storage;
use Modules\Ads\Repositories\PublicAdRepository;
use Modules\Ads\Support\AdSlug;
use Modules\Catalog\Services\CategoryService;

/**
 * Builds `sitemap.xml` (a sitemap index) with `sitemap-categories.xml` and `sitemap-ads-N.xml` on the public disk (Epic 8 D13).
 * URLs are absolute, from `app.frontend_url`; a file holds at most `app.sitemap_max_urls` URLs.
 */
class SitemapService
{
    public function __construct(private PublicAdRepository $ads, private CategoryService $categories) {}

    /**
     * @return int the number of URLs written
     */
    public function build(): int
    {
        $disk = Storage::disk('public');
        $files = ['sitemap-categories.xml'];

        // shortcut: categories go in one file, a tree never nears 50,000 nodes; split like the ads if it does.
        $categoryPaths = $this->categoryPaths($this->categories->visibleTree('ar'));
        $disk->put('sitemap-categories.xml', $this->urlset($categoryPaths));
        $total = count($categoryPaths);

        $chunk = [];

        foreach ($this->ads->sitemapAds() as $ad) {
            $chunk[] = AdSlug::pathFor($ad->id, $ad->title);

            if (count($chunk) >= (int) config('app.sitemap_max_urls')) {
                $files[] = $this->writeAds($chunk, count($files));
                $total += count($chunk);
                $chunk = [];
            }
        }

        if ($chunk !== []) {
            $files[] = $this->writeAds($chunk, count($files));
            $total += count($chunk);
        }

        foreach ($disk->files() as $stale) {
            if (preg_match('/^sitemap-ads-\d+\.xml$/', $stale) === 1 && ! in_array($stale, $files, true)) {
                $disk->delete($stale);
            }
        }

        $disk->put('sitemap.xml', $this->index($files));

        return $total;
    }

    /**
     * @param  list<string>  $paths
     */
    private function writeAds(array $paths, int $filesSoFar): string
    {
        $file = 'sitemap-ads-'.$filesSoFar.'.xml';
        Storage::disk('public')->put($file, $this->urlset($paths));

        return $file;
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @return list<string>
     */
    private function categoryPaths(array $nodes): array
    {
        $paths = [];

        foreach ($nodes as $node) {
            $paths[] = $node['path'];
            array_push($paths, ...$this->categoryPaths($node['children']));
        }

        return $paths;
    }

    /**
     * @param  list<string>  $paths
     */
    private function urlset(array $paths): string
    {
        $urls = array_map(fn (string $path): string => '<url><loc>'.$this->absolute($path).'</loc></url>', $paths);

        return '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n".implode("\n", $urls)."\n</urlset>\n";
    }

    /**
     * @param  list<string>  $files
     */
    private function index(array $files): string
    {
        $entries = array_map(fn (string $file): string => '<sitemap><loc>'.$this->absolute('/'.$file).'</loc></sitemap>', $files);

        return '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n".implode("\n", $entries)."\n</sitemapindex>\n";
    }

    private function absolute(string $path): string
    {
        return htmlspecialchars(rtrim((string) config('app.frontend_url'), '/').$path, ENT_XML1);
    }
}
