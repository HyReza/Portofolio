<?php

namespace App\Http\Controllers;

use App\Models\Blog;
use App\Models\Certificate;
use App\Models\InstagramPost;
use App\Models\LinkedinPost;
use App\Models\Project;
use App\Models\Testimonial;
use App\Services\SeoService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class SeoController extends Controller
{
    public function __construct(
        private readonly SeoService $seoService,
    ) {}

    /**
     * Serve dynamic XML Sitemap including all public pages, published blogs (with images), and published projects.
     */
    public function sitemap(Request $request): Response
    {
        $profiles = $this->seoService->getProfiles();
        $baseUrl = $this->seoService->baseUrl($request, $profiles);
        $cacheKey = SeoService::SITEMAP_CACHE_KEY.'.'.SeoService::cacheVersion().'.'.md5($baseUrl);

        $xml = Cache::remember($cacheKey, now()->addHours(6), function () use ($request, $profiles, $baseUrl) {
            return $this->buildSitemapXml($request, $profiles, $baseUrl);
        });

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * Serve dynamic robots.txt with canonical Sitemap URL and admin/auth exclusions.
     */
    public function robots(Request $request): Response
    {
        $profiles = $this->seoService->getProfiles();
        $baseUrl = $this->seoService->baseUrl($request, $profiles);

        $lines = [
            'User-agent: *',
            'Allow: /',
            'Disallow: /admin',
            'Disallow: /admin/',
            'Disallow: /dashboard',
            'Disallow: /settings',
            'Disallow: /settings/',
            'Disallow: /login',
            'Disallow: /register',
            'Disallow: /forgot-password',
            'Disallow: /reset-password',
            'Disallow: /two-factor-challenge',
            'Disallow: /email/',
            'Disallow: /auth/',
            'Disallow: /api/',
            '',
            'Sitemap: '.$baseUrl.'/sitemap.xml',
            '',
        ];

        return response(implode("\n", $lines), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * Serve dynamic RSS 2.0 feed of published blog posts for Google & feed aggregators.
     */
    public function feed(Request $request): Response
    {
        $profiles = $this->seoService->getProfiles();
        $baseUrl = $this->seoService->baseUrl($request, $profiles);
        $cacheKey = SeoService::FEED_CACHE_KEY.'.'.SeoService::cacheVersion().'.'.md5($baseUrl);

        $xml = Cache::remember($cacheKey, now()->addHours(6), function () use ($request, $profiles, $baseUrl) {
            return $this->buildRssFeedXml($request, $profiles, $baseUrl);
        });

        return response($xml, 200, [
            'Content-Type' => 'application/rss+xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    private function buildSitemapXml(Request $request, $profiles, string $baseUrl): string
    {
        $latestBlogDate = Blog::published()->max('updated_at');
        $latestProjectDate = Project::published()->max('updated_at');
        $latestCertDate = Certificate::max('updated_at');
        $latestTestimonialDate = Testimonial::max('updated_at');
        $latestLinkedinDate = LinkedinPost::where('is_active', true)->max('updated_at');
        $latestInstagramDate = InstagramPost::where('is_active', true)->max('updated_at');
        $latestGlobalDate = collect([
            $latestBlogDate,
            $latestProjectDate,
            $latestCertDate,
            $latestTestimonialDate,
            $profiles->max('updated_at'),
        ])->filter()->max();

        $staticPages = [
            ['loc' => $baseUrl.'/', 'lastmod' => $latestGlobalDate, 'changefreq' => 'weekly', 'priority' => '1.0'],
            ['loc' => $baseUrl.'/about', 'lastmod' => $profiles->max('updated_at'), 'changefreq' => 'monthly', 'priority' => '0.9'],
            ['loc' => $baseUrl.'/blog', 'lastmod' => $latestBlogDate, 'changefreq' => 'daily', 'priority' => '0.9'],
            ['loc' => $baseUrl.'/projects', 'lastmod' => $latestProjectDate, 'changefreq' => 'weekly', 'priority' => '0.9'],
            ['loc' => $baseUrl.'/certificates', 'lastmod' => $latestCertDate, 'changefreq' => 'monthly', 'priority' => '0.8'],
            ['loc' => $baseUrl.'/testimonials', 'lastmod' => $latestTestimonialDate, 'changefreq' => 'monthly', 'priority' => '0.7'],
            ['loc' => $baseUrl.'/contact', 'lastmod' => $profiles->max('updated_at'), 'changefreq' => 'monthly', 'priority' => '0.7'],
            ['loc' => $baseUrl.'/linkedin', 'lastmod' => $latestLinkedinDate, 'changefreq' => 'weekly', 'priority' => '0.6'],
            ['loc' => $baseUrl.'/instagram', 'lastmod' => $latestInstagramDate, 'changefreq' => 'weekly', 'priority' => '0.6'],
            ['loc' => $baseUrl.'/badges', 'lastmod' => null, 'changefreq' => 'monthly', 'priority' => '0.5'],
            ['loc' => $baseUrl.'/chat', 'lastmod' => null, 'changefreq' => 'weekly', 'priority' => '0.5'],
        ];

        $out = [];
        $out[] = '<?xml version="1.0" encoding="UTF-8"?>';
        $out[] = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">';

        foreach ($staticPages as $entry) {
            $out[] = $this->renderUrlNode(
                loc: $entry['loc'],
                lastmod: $entry['lastmod'],
                changefreq: $entry['changefreq'],
                priority: $entry['priority'],
            );
        }

        // All published blog posts (with thumbnail image)
        $blogs = Blog::with('seoMeta')->latestPublished()->get();
        foreach ($blogs as $blog) {
            $imagePath = $blog->seoMeta?->og_image ?: $blog->thumbnail;
            $imageUrl = $imagePath ? $this->seoService->absoluteImageUrl($imagePath, $request, $profiles) : null;
            $title = $blog->title_id ?: $blog->title_en;

            $out[] = $this->renderUrlNode(
                loc: $baseUrl.'/blog/'.$blog->slug,
                lastmod: $blog->updated_at ?? $blog->published_at,
                changefreq: 'weekly',
                priority: '0.9',
                imageUrl: $imageUrl,
                imageTitle: $title,
            );
        }

        // All published projects (with thumbnail image)
        $projects = Project::with('seoMeta')->latestPublished()->get();
        foreach ($projects as $project) {
            $imagePath = $project->seoMeta?->og_image ?: $project->thumbnail;
            $imageUrl = $imagePath ? $this->seoService->absoluteImageUrl($imagePath, $request, $profiles) : null;
            $title = $project->title_id ?: $project->title_en;

            $out[] = $this->renderUrlNode(
                loc: $baseUrl.'/projects/'.$project->slug,
                lastmod: $project->updated_at ?? $project->published_at,
                changefreq: 'monthly',
                priority: '0.8',
                imageUrl: $imageUrl,
                imageTitle: $title,
            );
        }

        $out[] = '</urlset>';

        return implode("\n", $out)."\n";
    }

    private function buildRssFeedXml(Request $request, $profiles, string $baseUrl): string
    {
        $profileName = $profiles->get('name')?->value_en ?: ($profiles->get('name')?->value_id ?: 'Reza Edi Saputra');
        $siteTitle = $profiles->get('meta_site_title')?->value_en ?: ($profileName.' - Blog');
        $rawDesc = $profiles->get('meta_site_description')?->value_en ?: $profiles->get('meta_site_description')?->value_id;
        $siteDesc = $this->seoService->cleanDescription($rawDesc, 200)
            ?: "Articles, tutorials, and tech insights by {$profileName}.";

        $blogs = Blog::with(['tags', 'seoMeta'])->latestPublished()->limit(50)->get();
        $lastBuild = $blogs->first()?->updated_at ?? $blogs->first()?->published_at ?? now();

        $out = [];
        $out[] = '<?xml version="1.0" encoding="UTF-8"?>';
        $out[] = '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:content="http://purl.org/rss/1.0/modules/content/">';
        $out[] = '  <channel>';
        $out[] = '    <title>'.$this->xmlEscape($siteTitle.' - Blog').'</title>';
        $out[] = '    <link>'.$this->xmlEscape($baseUrl.'/blog').'</link>';
        $out[] = '    <description>'.$this->xmlEscape($siteDesc).'</description>';
        $out[] = '    <language>en</language>';
        $out[] = '    <lastBuildDate>'.Carbon::parse($lastBuild)->toRfc2822String().'</lastBuildDate>';
        $out[] = '    <atom:link href="'.$this->xmlEscape($baseUrl.'/feed.xml').'" rel="self" type="application/rss+xml" />';

        foreach ($blogs as $blog) {
            $link = $baseUrl.'/blog/'.$blog->slug;
            $title = $blog->title_en ?: $blog->title_id;
            $excerpt = $this->seoService->cleanDescription(
                $blog->excerpt_en ?: $blog->excerpt_id ?: $blog->content_en ?: $blog->content_id,
                300
            );
            $pubDate = Carbon::parse($blog->published_at ?? $blog->created_at ?? now())->toRfc2822String();
            $imagePath = $blog->seoMeta?->og_image ?: $blog->thumbnail;

            $out[] = '    <item>';
            $out[] = '      <title>'.$this->xmlEscape($title).'</title>';
            $out[] = '      <link>'.$this->xmlEscape($link).'</link>';
            $out[] = '      <guid isPermaLink="true">'.$this->xmlEscape($link).'</guid>';
            $out[] = '      <pubDate>'.$pubDate.'</pubDate>';
            $out[] = '      <description>'.$this->xmlEscape($excerpt).'</description>';

            foreach ($blog->tags as $tag) {
                $tagName = $tag->name_en ?: $tag->name_id;
                if ($tagName) {
                    $out[] = '      <category>'.$this->xmlEscape($tagName).'</category>';
                }
            }

            if ($imagePath) {
                $imgUrl = $this->seoService->absoluteImageUrl($imagePath, $request, $profiles);
                $out[] = '      <enclosure url="'.$this->xmlEscape($imgUrl).'" length="0" type="image/jpeg" />';
            }

            $out[] = '    </item>';
        }

        $out[] = '  </channel>';
        $out[] = '</rss>';

        return implode("\n", $out)."\n";
    }

    private function renderUrlNode(
        string $loc,
        mixed $lastmod,
        string $changefreq,
        string $priority,
        ?string $imageUrl = null,
        ?string $imageTitle = null,
    ): string {
        $lines = [
            '  <url>',
            '    <loc>'.$this->xmlEscape($loc).'</loc>',
        ];

        if (! empty($lastmod)) {
            try {
                $lines[] = '    <lastmod>'.Carbon::parse($lastmod)->toAtomString().'</lastmod>';
            } catch (\Throwable) {
                // Skip invalid date
            }
        }

        $lines[] = '    <changefreq>'.$changefreq.'</changefreq>';
        $lines[] = '    <priority>'.$priority.'</priority>';

        if ($imageUrl) {
            $lines[] = '    <image:image>';
            $lines[] = '      <image:loc>'.$this->xmlEscape($imageUrl).'</image:loc>';
            if ($imageTitle) {
                $lines[] = '      <image:title>'.$this->xmlEscape($imageTitle).'</image:title>';
            }
            $lines[] = '    </image:image>';
        }

        $lines[] = '  </url>';

        return implode("\n", $lines);
    }

    private function xmlEscape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
