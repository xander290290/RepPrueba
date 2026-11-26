<?php
declare(strict_types=1);

namespace App\Controllers\PublicApi;

use App\Controllers\Controller;
use App\Core\Request;
use App\Core\Response;

/** sitemap.xml con las páginas visibles y las noticias publicadas. */
final class SitemapController extends Controller
{
    public function sitemap(Request $request): Response
    {
        $xml = self::build(
            $this->app->config->publicSiteUrl(),
            array_column($this->app->pages()->visible(), 'slug'),
            $this->app->news()->publishedForSitemap(),
        );

        return new Response(200, ['Content-Type' => 'application/xml; charset=utf-8'], $xml);
    }

    /**
     * @param list<string> $slugs
     * @param list<array{id: int, updated_at: string}> $news
     */
    public static function build(string $siteUrl, array $slugs, array $news): string
    {
        $urls = [];
        foreach ($slugs as $slug) {
            $urls[] = ['loc' => $siteUrl . ($slug === 'inicio' ? '/' : '/' . rawurlencode($slug) . '/'), 'lastmod' => null];
        }
        foreach ($news as $item) {
            $urls[] = ['loc' => $siteUrl . '/noticias/' . $item['id'] . '/', 'lastmod' => $item['updated_at']];
        }

        $lines = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
        ];
        foreach ($urls as $url) {
            $entry = '  <url><loc>' . htmlspecialchars($url['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc>';
            if ($url['lastmod'] !== null) {
                $entry .= '<lastmod>' . $url['lastmod'] . '</lastmod>';
            }
            $lines[] = $entry . '</url>';
        }
        $lines[] = '</urlset>';

        return implode("\n", $lines) . "\n";
    }
}
