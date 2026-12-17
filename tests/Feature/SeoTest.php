<?php

use App\Models\Blog;
use App\Models\BlogTag;
use App\Models\Profile;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Profile::create([
        'key' => 'name',
        'value_id' => 'Reza Edi Saputra',
        'value_en' => 'Reza Edi Saputra',
        'type' => 'text',
    ]);
    Profile::create([
        'key' => 'title',
        'value_id' => 'AI Engineer & Full-Stack Developer',
        'value_en' => 'AI Engineer & Full-Stack Developer',
        'type' => 'text',
    ]);
    Profile::create([
        'key' => 'website_url',
        'value_id' => 'https://www.rezaedisaputra.com/',
        'value_en' => 'https://www.rezaedisaputra.com/',
        'type' => 'text',
    ]);
    Profile::create([
        'key' => 'meta_site_title',
        'value_id' => 'Reza Edi Saputra - AI Engineer & Full-Stack Developer',
        'value_en' => 'Reza Edi Saputra - AI Engineer & Full-Stack Developer',
        'type' => 'text',
    ]);
    Profile::create([
        'key' => 'meta_site_description',
        'value_id' => "Pengantar AI...\n\nBAHASA INDONESIA:\nPortfolio profesional Reza Edi Saputra, Software Engineer spesialis AI & Full-Stack.",
        'value_en' => 'Professional portfolio of Reza Edi Saputra, AI Engineer & Full-Stack Developer.',
        'type' => 'text',
    ]);
});

test('every public page has its own unique title, description, canonical url, og tags, and json-ld', function () {
    $pages = [
        ['path' => '/', 'canonical' => 'https://www.rezaedisaputra.com/', 'expectedTitle' => 'Reza Edi Saputra'],
        ['path' => '/about', 'canonical' => 'https://www.rezaedisaputra.com/about', 'expectedTitle' => 'About Reza Edi Saputra'],
        ['path' => '/blog', 'canonical' => 'https://www.rezaedisaputra.com/blog', 'expectedTitle' => 'Blog'],
        ['path' => '/projects', 'canonical' => 'https://www.rezaedisaputra.com/projects', 'expectedTitle' => 'Project Portfolio'],
        ['path' => '/certificates', 'canonical' => 'https://www.rezaedisaputra.com/certificates', 'expectedTitle' => 'Certificates'],
        ['path' => '/testimonials', 'canonical' => 'https://www.rezaedisaputra.com/testimonials', 'expectedTitle' => 'Testimonials'],
        ['path' => '/contact', 'canonical' => 'https://www.rezaedisaputra.com/contact', 'expectedTitle' => 'Contact Reza Edi Saputra'],
        ['path' => '/linkedin', 'canonical' => 'https://www.rezaedisaputra.com/linkedin', 'expectedTitle' => 'LinkedIn Posts'],
        ['path' => '/instagram', 'canonical' => 'https://www.rezaedisaputra.com/instagram', 'expectedTitle' => 'Instagram Gallery'],
        ['path' => '/chat', 'canonical' => 'https://www.rezaedisaputra.com/chat', 'expectedTitle' => 'Public Chat Room'],
        ['path' => '/badges', 'canonical' => 'https://www.rezaedisaputra.com/badges', 'expectedTitle' => 'Achievement Badges'],
    ];

    $titles = [];

    foreach ($pages as $page) {
        $response = $this->get($page['path']);
        $response->assertOk();

        $html = $response->getContent();
        expect($html)->toContain('<link data-inertia="canonical" rel="canonical" href="'.$page['canonical'].'" />');
        expect($html)->toContain('<meta data-inertia="og:url" property="og:url" content="'.$page['canonical'].'" />');
        expect($html)->toContain('<meta data-inertia="robots" name="robots" content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1" />');
        expect($html)->toContain('<script data-inertia="json-ld" type="application/ld+json">');
        expect($html)->toContain('rel="alternate" type="application/rss+xml"');
        expect($html)->toContain('rel="sitemap" type="application/xml"');

        preg_match('/<title data-inertia="">(.*?)<\/title>/', $html, $matches);
        expect($matches[1] ?? '')->toContain($page['expectedTitle']);
        $titles[] = $matches[1] ?? '';
    }

    // All 11 public pages have distinct titles
    expect(count(array_unique($titles)))->toBe(count($pages));
});

test('blog detail page renders full article SEO, BlogPosting JSON-LD, and exact canonical url', function () {
    $tag = BlogTag::create([
        'name_id' => 'Kecerdasan Buatan',
        'name_en' => 'Artificial Intelligence',
        'slug' => 'artificial-intelligence',
    ]);

    $blog = Blog::create([
        'title_id' => 'Panduan Lengkap Laravel SEO',
        'title_en' => 'Complete Guide to Laravel SEO',
        'slug' => 'complete-guide-to-laravel-seo',
        'excerpt_id' => 'Pelajari cara optimasi SEO Laravel untuk Google Search.',
        'excerpt_en' => 'Learn how to optimize Laravel SEO for Google Search.',
        'content_id' => '<p>Konten artikel lengkap tentang SEO Laravel.</p>',
        'content_en' => '<p>Full article content about Laravel SEO best practices.</p>',
        'thumbnail' => 'blogs/thumbnails/laravel-seo.webp',
        'status' => 'published',
    ]);
    $blog->tags()->attach($tag->id);

    // Auto-populated published_at on publish
    expect($blog->fresh()->published_at)->not->toBeNull();

    $response = $this->get('/blog/complete-guide-to-laravel-seo');
    $response->assertOk();

    $html = $response->getContent();
    expect($html)->toContain('<title data-inertia="">Complete Guide to Laravel SEO | Reza Edi Saputra</title>');
    expect($html)->toContain('<link data-inertia="canonical" rel="canonical" href="https://www.rezaedisaputra.com/blog/complete-guide-to-laravel-seo" />');
    expect($html)->toContain('<meta data-inertia="og:type" property="og:type" content="article" />');
    expect($html)->toContain('<meta data-inertia="og:image" property="og:image" content="https://www.rezaedisaputra.com/storage/blogs/thumbnails/laravel-seo.webp" />');
    expect($html)->toContain('property="article:published_time"');
    expect($html)->toContain('property="article:tag" content="Artificial Intelligence"');
    expect($html)->toContain('"@type":"BlogPosting"');
    expect($html)->toContain('"@type":"BreadcrumbList"');
});

test('draft blogs and projects return 404 to public visitors and are excluded from sitemap and rss feed', function () {
    Blog::create([
        'title_id' => 'Artikel Publish',
        'title_en' => 'Published Article',
        'slug' => 'published-article',
        'status' => 'published',
    ]);

    Blog::create([
        'title_id' => 'Artikel Draft',
        'title_en' => 'Draft Article',
        'slug' => 'draft-article',
        'status' => 'draft',
    ]);

    Project::create([
        'title_id' => 'Proyek Publish',
        'title_en' => 'Published Project',
        'slug' => 'published-project',
        'status' => 'published',
    ]);

    Project::create([
        'title_id' => 'Proyek Draft',
        'title_en' => 'Draft Project',
        'slug' => 'draft-project',
        'status' => 'draft',
    ]);

    $this->get('/blog/draft-article')->assertNotFound();
    $this->get('/projects/draft-project')->assertNotFound();
    $this->get('/blog/published-article')->assertOk();
    $this->get('/projects/published-project')->assertOk();

    // Sitemap contains published content and static pages, excludes drafts
    $sitemap = $this->get('/sitemap.xml');
    $sitemap->assertOk();
    $sitemap->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
    $xml = $sitemap->getContent();
    expect($xml)->toContain('<loc>https://www.rezaedisaputra.com/</loc>');
    expect($xml)->toContain('<loc>https://www.rezaedisaputra.com/blog</loc>');
    expect($xml)->toContain('<loc>https://www.rezaedisaputra.com/blog/published-article</loc>');
    expect($xml)->toContain('<loc>https://www.rezaedisaputra.com/projects/published-project</loc>');
    expect($xml)->not->toContain('draft-article');
    expect($xml)->not->toContain('draft-project');

    // RSS feed contains published blogs, excludes drafts
    $feed = $this->get('/feed.xml');
    $feed->assertOk();
    $feed->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8');
    $rss = $feed->getContent();
    expect($rss)->toContain('https://www.rezaedisaputra.com/blog/published-article');
    expect($rss)->toContain('Published Article');
    expect($rss)->not->toContain('draft-article');
});

test('dynamic robots.txt points to sitemap and disallows admin and auth routes', function () {
    $response = $this->get('/robots.txt');
    $response->assertOk();
    $response->assertHeader('Content-Type', 'text/plain; charset=UTF-8');

    $body = $response->getContent();
    expect($body)->toContain('User-agent: *');
    expect($body)->toContain('Allow: /');
    expect($body)->toContain('Disallow: /admin');
    expect($body)->toContain('Disallow: /login');
    expect($body)->toContain('Sitemap: https://www.rezaedisaputra.com/sitemap.xml');
});

test('auth and admin routes set noindex robots tag', function () {
    $login = $this->get('/login');
    $login->assertOk();
    $login->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    expect($login->getContent())->toContain('<meta data-inertia="robots" name="robots" content="noindex, nofollow" />');
});

test('admin can save custom seo meta on blog posts and sitemap auto updates', function () {
    $admin = User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
    ]);

    // Prime sitemap cache before creating blog
    $initialSitemap = $this->get('/sitemap.xml')->getContent();
    expect($initialSitemap)->not->toContain('custom-seo-article');

    $this->actingAs($admin)->post('/admin/blogs', [
        'title_id' => 'Artikel SEO Kustom',
        'title_en' => 'Custom SEO Article',
        'slug' => 'custom-seo-article',
        'content_id' => '<p>Konten ID</p>',
        'content_en' => '<p>Content EN</p>',
        'status' => 'published',
        'meta_title_id' => 'Judul Khusus Google ID',
        'meta_title_en' => 'Special Google Title EN',
        'meta_description_id' => 'Deskripsi khusus Google ID.',
        'meta_description_en' => 'Special Google Description EN.',
    ])->assertRedirect(route('admin.blogs.index'));

    // Sitemap automatically refreshed without manual cache clearing
    $updatedSitemap = $this->get('/sitemap.xml')->getContent();
    expect($updatedSitemap)->toContain('https://www.rezaedisaputra.com/blog/custom-seo-article');

    // Blog page uses custom SEO meta
    $blogResponse = $this->get('/blog/custom-seo-article');
    $blogResponse->assertOk();
    expect($blogResponse->getContent())->toContain('<title data-inertia="">Special Google Title EN</title>');
    expect($blogResponse->getContent())->toContain('content="Special Google Description EN."');
});
