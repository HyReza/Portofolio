<?php

namespace App\Services;

use App\Models\Blog;
use App\Models\Profile;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class SeoService
{
    public const SITEMAP_CACHE_KEY = 'seo.sitemap.xml';

    public const FEED_CACHE_KEY = 'seo.feed.xml';

    public const CACHE_VERSION_KEY = 'seo.cache_version';

    public static function cacheVersion(): string
    {
        return (string) Cache::get(self::CACHE_VERSION_KEY, '1');
    }

    public static function clearCache(): void
    {
        Cache::forever(self::CACHE_VERSION_KEY, (string) microtime(true));
        Cache::forget(self::SITEMAP_CACHE_KEY);
        Cache::forget(self::FEED_CACHE_KEY);
    }

    /**
     * Load profile settings safely (keyed by key).
     */
    public function getProfiles(): Collection
    {
        try {
            return Profile::ordered()->get()->keyBy('key');
        } catch (\Throwable) {
            return collect();
        }
    }

    /**
     * Resolve the canonical site base URL without trailing slash.
     */
    public function baseUrl(?Request $request = null, ?Collection $profiles = null): string
    {
        $profiles ??= $this->getProfiles();
        $configured = $this->profileValue($profiles, 'website_url', 'en')
            ?: $this->profileValue($profiles, 'meta_og_url', 'en');

        if ($configured && filter_var($configured, FILTER_VALIDATE_URL)) {
            return rtrim($configured, '/');
        }

        if ($request) {
            $host = $request->getSchemeAndHttpHost();
            if ($host) {
                return rtrim($host, '/');
            }
        }

        return rtrim((string) config('app.url', 'http://localhost'), '/');
    }

    /**
     * Build the exact canonical URL for the current request path.
     */
    public function canonicalUrl(Request $request, ?Collection $profiles = null, ?string $pathOverride = null): string
    {
        $base = $this->baseUrl($request, $profiles);
        $path = $pathOverride ?? $request->getPathInfo();
        $normalizedPath = '/'.ltrim((string) $path, '/');

        if ($normalizedPath === '/') {
            $url = $base.'/';
        } else {
            $url = $base.rtrim($normalizedPath, '/');
        }

        $pageNumber = $request->query('page');
        if (is_numeric($pageNumber) && (int) $pageNumber > 1) {
            $url .= '?page='.(int) $pageNumber;
        }

        return $url;
    }

    /**
     * Convert any relative asset/storage path into a full absolute URL.
     */
    public function absoluteImageUrl(?string $path, ?Request $request = null, ?Collection $profiles = null): string
    {
        $base = $this->baseUrl($request, $profiles);

        if (empty($path)) {
            $profiles ??= $this->getProfiles();
            $fallback = $this->profileValue($profiles, 'about_page_photo', 'en')
                ?: $this->profileValue($profiles, 'profile_photo', 'en')
                ?: '/assets/img/profil.jpeg';

            return filter_var($fallback, FILTER_VALIDATE_URL)
                ? $fallback
                : $base.'/'.ltrim($fallback, '/');
        }

        if (filter_var($path, FILTER_VALIDATE_URL)) {
            return $path;
        }

        if (str_starts_with($path, '/')) {
            return $base.$path;
        }

        if (str_starts_with($path, 'storage/') || str_starts_with($path, 'assets/')) {
            return $base.'/'.$path;
        }

        return $base.'/storage/'.ltrim($path, '/');
    }

    /**
     * Clean raw description text (strip HTML, AI prompt preamble, collapse whitespace, limit length).
     */
    public function cleanDescription(?string $text, int $limit = 160): string
    {
        if (empty($text)) {
            return '';
        }

        $clean = $text;

        if (str_contains($clean, 'BAHASA INDONESIA:')) {
            $parts = explode('BAHASA INDONESIA:', $clean, 2);
            $clean = trim($parts[1]);
            foreach (['ENGLISH:', 'EN:'] as $marker) {
                if (str_contains($clean, $marker)) {
                    $clean = trim(explode($marker, $clean, 2)[0]);
                }
            }
        }

        $clean = html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $clean = preg_replace('/\s+/u', ' ', $clean) ?? $clean;
        $clean = trim($clean);

        if ($limit > 0 && mb_strlen($clean) > $limit) {
            $truncated = mb_substr($clean, 0, $limit - 3);
            $lastSpace = mb_strrpos($truncated, ' ');
            if ($lastSpace !== false && $lastSpace > (int) ($limit * 0.6)) {
                $truncated = mb_substr($truncated, 0, $lastSpace);
            }
            $clean = rtrim($truncated, " \t\n\r\0\x0B.,;:-").'...';
        }

        return $clean;
    }

    /**
     * Build complete SEO payload for any Inertia page (used in Blade SSR head and shared props).
     *
     * @param  array<string, mixed>  $page
     * @return array<string, mixed>
     */
    public function forPage(array $page, Request $request): array
    {
        $locale = app()->getLocale();
        $isId = $locale === 'id';
        $profiles = $this->getProfiles();
        $baseUrl = $this->baseUrl($request, $profiles);

        $profileName = $this->profileValue($profiles, 'name', $locale) ?: 'Reza Edi Saputra';
        $profileJobTitle = $this->profileValue($profiles, 'title', $locale) ?: 'AI Engineer & Full-Stack Developer';
        $siteName = $this->profileValue($profiles, 'meta_site_title', $locale) ?: ($profileName.' - '.$profileJobTitle);
        $metaAuthor = $this->profileValue($profiles, 'meta_author', $locale) ?: $profileName;
        $globalKeywords = $this->profileValue($profiles, 'meta_keywords', $locale)
            ?: 'software engineer, AI engineer, full stack developer, '.$profileName.', portfolio, web development, blog';

        $defaultDescription = $this->cleanDescription(
            $this->profileValue($profiles, 'meta_site_description', $locale)
                ?: $this->profileValue($profiles, 'bio', $locale)
                ?: ($isId
                    ? "Portfolio profesional {$profileName}, {$profileJobTitle}. Artikel teknologi, proyek web & AI, serta sertifikasi profesional."
                    : "Professional portfolio of {$profileName}, {$profileJobTitle}. Tech articles, AI & full-stack web projects, and certifications.")
        );

        $defaultImage = $this->absoluteImageUrl(null, $request, $profiles);
        $logoUrl = $baseUrl.'/assets/img/logo.png';
        $canonical = $this->canonicalUrl($request, $profiles);

        $component = (string) ($page['component'] ?? '');
        $props = is_array($page['props'] ?? null) ? $page['props'] : [];

        $title = $siteName;
        $description = $defaultDescription;
        $keywords = $globalKeywords;
        $image = $defaultImage;
        $imageAlt = $siteName;
        $ogType = 'website';
        $robots = 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';
        $prevUrl = null;
        $nextUrl = null;
        $articleMeta = null;
        $graph = [];

        $personSchema = $this->buildPersonSchema($profiles, $baseUrl, $defaultImage, $locale);
        $websiteSchema = $this->buildWebsiteSchema($baseUrl, $siteName, $defaultDescription, $profileName);

        // Non-public / private / error routes must never be indexed
        if ($this->isNoIndexComponent($component, $request)) {
            $robots = 'noindex, nofollow';
        }

        switch ($component) {
            case 'home':
                $title = $siteName;
                $description = $defaultDescription;
                $graph[] = $websiteSchema;
                $graph[] = $personSchema;

                $featuredBlogs = $props['blogs'] ?? [];
                if (! empty($featuredBlogs)) {
                    $graph[] = $this->buildBlogItemListSchema($featuredBlogs, $baseUrl, $locale, $isId ? 'Artikel Terbaru' : 'Latest Articles');
                }
                break;

            case 'public/about':
                $aboutTitle = $isId ? "Tentang {$profileName} - {$profileJobTitle}" : "About {$profileName} - {$profileJobTitle}";
                $title = $aboutTitle;
                $aboutBio = $this->profileValue($profiles, 'about_page_subtitle', $locale)
                    ?: $this->profileValue($profiles, 'about_page_bio', $locale)
                    ?: $this->profileValue($profiles, 'bio', $locale);
                $description = $this->cleanDescription($aboutBio) ?: $defaultDescription;
                $ogType = 'profile';
                $keywords = $this->mergeKeywords([
                    $profileName,
                    $profileJobTitle,
                    $isId ? 'tentang saya, profil, pengalaman kerja, pendidikan, keahlian' : 'about me, profile, experience, education, skills',
                    $globalKeywords,
                ]);

                $enrichedPerson = $this->enrichPersonWithAboutData($personSchema, $props, $locale);
                $graph[] = [
                    '@type' => 'ProfilePage',
                    '@id' => $canonical.'#profilepage',
                    'url' => $canonical,
                    'name' => $title,
                    'description' => $description,
                    'mainEntity' => $enrichedPerson,
                ];
                $graph[] = $this->buildBreadcrumbSchema($baseUrl, [
                    ['name' => $isId ? 'Beranda' : 'Home', 'url' => $baseUrl.'/'],
                    ['name' => $isId ? 'Tentang' : 'About', 'url' => $canonical],
                ]);
                break;

            case 'public/blog':
                $blogsData = $props['blogs'] ?? [];
                $blogItems = $this->val($blogsData, 'data', []);
                $currentPage = (int) $this->val($blogsData, 'current_page', 1);
                $lastPage = (int) $this->val($blogsData, 'last_page', 1);

                $pageSuffix = $currentPage > 1 ? ($isId ? " - Halaman {$currentPage}" : " - Page {$currentPage}") : '';
                $title = ($isId ? 'Blog & Artikel Teknologi' : 'Blog & Tech Articles').$pageSuffix.' - '.$profileName;
                $description = $this->cleanDescription(
                    $isId
                        ? "Kumpulan artikel, tutorial, dan panduan praktis tentang AI, Software Engineering, Laravel, React, dan Web Development oleh {$profileName}."
                        : "Collection of articles, tutorials, and practical guides on AI, Software Engineering, Laravel, React, and Web Development by {$profileName}."
                );

                $tagNames = [];
                foreach ($blogItems as $item) {
                    foreach ($this->val($item, 'tags', []) as $tag) {
                        $tName = $this->localizedVal($tag, 'name_id', 'name_en', $locale);
                        if ($tName) {
                            $tagNames[] = $tName;
                        }
                    }
                }
                $keywords = $this->mergeKeywords(array_merge(
                    [$isId ? 'blog teknologi, artikel pemrograman, tutorial web, artikel AI' : 'tech blog, programming articles, web tutorials, AI articles', $profileName],
                    $tagNames,
                    [$globalKeywords]
                ));

                if ($currentPage > 1) {
                    $prevUrl = $currentPage === 2 ? $baseUrl.'/blog' : $baseUrl.'/blog?page='.($currentPage - 1);
                }
                if ($currentPage < $lastPage) {
                    $nextUrl = $baseUrl.'/blog?page='.($currentPage + 1);
                }

                $graph[] = [
                    '@type' => 'Blog',
                    '@id' => $canonical.'#blog',
                    'url' => $canonical,
                    'name' => $title,
                    'description' => $description,
                    'author' => ['@id' => $baseUrl.'/#person'],
                    'publisher' => ['@id' => $baseUrl.'/#person'],
                ];
                $graph[] = $personSchema;
                if (! empty($blogItems)) {
                    $graph[] = $this->buildBlogItemListSchema($blogItems, $baseUrl, $locale, $isId ? 'Daftar Artikel Blog' : 'Blog Articles');
                }
                $graph[] = $this->buildBreadcrumbSchema($baseUrl, [
                    ['name' => $isId ? 'Beranda' : 'Home', 'url' => $baseUrl.'/'],
                    ['name' => 'Blog', 'url' => $baseUrl.'/blog'],
                ]);
                break;

            case 'public/blog-show':
                $blog = $props['blog'] ?? null;
                if ($blog) {
                    $seoMeta = $this->val($blog, 'seo_meta') ?? $this->val($blog, 'seoMeta');
                    $blogSlug = $this->val($blog, 'slug', '');
                    $canonical = $blogSlug ? $baseUrl.'/blog/'.$blogSlug : $canonical;

                    $blogTitle = $this->localizedVal($blog, 'title_id', 'title_en', $locale);
                    $customTitle = $this->localizedVal($seoMeta, 'meta_title_id', 'meta_title_en', $locale);
                    $customDesc = $this->localizedVal($seoMeta, 'meta_description_id', 'meta_description_en', $locale);
                    $customImage = $this->val($seoMeta, 'og_image');

                    $rawContent = $this->localizedVal($blog, 'content_id', 'content_en', $locale);
                    $rawExcerpt = $this->localizedVal($blog, 'excerpt_id', 'excerpt_en', $locale);

                    $title = $customTitle ?: ($blogTitle ? "{$blogTitle} | {$profileName}" : $siteName);
                    $description = $this->cleanDescription($customDesc ?: ($rawExcerpt ?: $rawContent)) ?: $defaultDescription;

                    $thumbnail = $customImage ?: $this->val($blog, 'thumbnail');
                    if ($thumbnail) {
                        $image = $this->absoluteImageUrl($thumbnail, $request, $profiles);
                    }
                    $imageAlt = $blogTitle ?: $title;
                    $ogType = 'article';

                    if ($this->val($blog, 'status') !== 'published') {
                        $robots = 'noindex, nofollow';
                    }

                    $tags = [];
                    foreach ($this->val($blog, 'tags', []) as $tag) {
                        $tName = $this->localizedVal($tag, 'name_id', 'name_en', $locale);
                        if ($tName) {
                            $tags[] = $tName;
                        }
                    }

                    $keywords = $this->mergeKeywords(array_merge(
                        $tags,
                        [$blogTitle, $profileName, 'blog', 'article'],
                        [$globalKeywords]
                    ));

                    $publishedAt = $this->toIso8601($this->val($blog, 'published_at') ?: $this->val($blog, 'created_at'));
                    $modifiedAt = $this->toIso8601($this->val($blog, 'updated_at') ?: $publishedAt);
                    $readingTime = (int) ($this->val($blog, 'reading_time', 1) ?: 1);
                    $wordCount = str_word_count(strip_tags((string) $rawContent));

                    $articleMeta = [
                        'published_time' => $publishedAt,
                        'modified_time' => $modifiedAt,
                        'author' => $metaAuthor,
                        'section' => $tags[0] ?? 'Technology',
                        'tags' => $tags,
                    ];

                    $customSchema = $this->val($seoMeta, 'schema_markup');
                    if (is_array($customSchema) && ! empty($customSchema)) {
                        $graph[] = $customSchema;
                    } else {
                        $blogPosting = [
                            '@type' => 'BlogPosting',
                            '@id' => $canonical.'#article',
                            'mainEntityOfPage' => [
                                '@type' => 'WebPage',
                                '@id' => $canonical,
                            ],
                            'headline' => Str::limit($blogTitle ?: $title, 110, ''),
                            'description' => $description,
                            'image' => [$image],
                            'url' => $canonical,
                            'inLanguage' => $isId ? 'id-ID' : 'en-US',
                            'author' => [
                                '@type' => 'Person',
                                '@id' => $baseUrl.'/#person',
                                'name' => $metaAuthor,
                                'url' => $baseUrl.'/about',
                            ],
                            'publisher' => [
                                '@type' => 'Person',
                                '@id' => $baseUrl.'/#person',
                                'name' => $profileName,
                                'url' => $baseUrl.'/',
                                'image' => $logoUrl,
                            ],
                            'timeRequired' => "PT{$readingTime}M",
                        ];

                        if ($publishedAt) {
                            $blogPosting['datePublished'] = $publishedAt;
                        }
                        if ($modifiedAt) {
                            $blogPosting['dateModified'] = $modifiedAt;
                        }
                        if ($wordCount > 0) {
                            $blogPosting['wordCount'] = $wordCount;
                        }
                        if (! empty($tags)) {
                            $blogPosting['keywords'] = implode(', ', $tags);
                            $blogPosting['articleSection'] = $tags[0];
                        }

                        $interactions = [];
                        $likesCount = (int) $this->val($blog, 'likes_count', 0);
                        $commentsCount = (int) $this->val($blog, 'comments_count', 0);
                        if ($likesCount > 0) {
                            $interactions[] = [
                                '@type' => 'InteractionCounter',
                                'interactionType' => 'https://schema.org/LikeAction',
                                'userInteractionCount' => $likesCount,
                            ];
                        }
                        if ($commentsCount > 0) {
                            $interactions[] = [
                                '@type' => 'InteractionCounter',
                                'interactionType' => 'https://schema.org/CommentAction',
                                'userInteractionCount' => $commentsCount,
                            ];
                        }
                        if (! empty($interactions)) {
                            $blogPosting['interactionStatistic'] = $interactions;
                        }

                        $graph[] = $blogPosting;
                    }

                    $graph[] = $this->buildBreadcrumbSchema($baseUrl, [
                        ['name' => $isId ? 'Beranda' : 'Home', 'url' => $baseUrl.'/'],
                        ['name' => 'Blog', 'url' => $baseUrl.'/blog'],
                        ['name' => $blogTitle ?: $title, 'url' => $canonical],
                    ]);
                }
                break;

            case 'public/projects':
                $title = ($isId ? 'Portofolio Proyek' : 'Project Portfolio').' - '.$profileName;
                $description = $this->cleanDescription(
                    $isId
                        ? "Jelajahi galeri proyek digital, implementasi AI, sistem cerdas, dan aplikasi web full-stack yang dikembangkan oleh {$profileName}."
                        : "Explore the gallery of digital projects, AI implementations, intelligent systems, and full-stack web applications built by {$profileName}."
                );
                $keywords = $this->mergeKeywords([
                    $isId ? 'portofolio proyek, proyek web, proyek AI, aplikasi full-stack' : 'project portfolio, web projects, AI projects, full-stack apps',
                    $profileName,
                    $globalKeywords,
                ]);

                $graph[] = [
                    '@type' => 'CollectionPage',
                    '@id' => $canonical.'#collection',
                    'url' => $canonical,
                    'name' => $title,
                    'description' => $description,
                ];
                $projects = $props['projects'] ?? [];
                if (! empty($projects)) {
                    $graph[] = $this->buildProjectItemListSchema($projects, $baseUrl, $locale);
                }
                $graph[] = $this->buildBreadcrumbSchema($baseUrl, [
                    ['name' => $isId ? 'Beranda' : 'Home', 'url' => $baseUrl.'/'],
                    ['name' => $isId ? 'Proyek' : 'Projects', 'url' => $canonical],
                ]);
                break;

            case 'public/project-show':
                $project = $props['project'] ?? null;
                if ($project) {
                    $seoMeta = $this->val($project, 'seo_meta') ?? $this->val($project, 'seoMeta');
                    $projectSlug = $this->val($project, 'slug', '');
                    $canonical = $projectSlug ? $baseUrl.'/projects/'.$projectSlug : $canonical;

                    $projectTitle = $this->localizedVal($project, 'title_id', 'title_en', $locale);
                    $customTitle = $this->localizedVal($seoMeta, 'meta_title_id', 'meta_title_en', $locale);
                    $customDesc = $this->localizedVal($seoMeta, 'meta_description_id', 'meta_description_en', $locale);
                    $customImage = $this->val($seoMeta, 'og_image');

                    $rawExcerpt = $this->localizedVal($project, 'excerpt_id', 'excerpt_en', $locale)
                        ?: $this->localizedVal($project, 'content_id', 'content_en', $locale);

                    $title = $customTitle ?: ($projectTitle ? "{$projectTitle} - {$profileName}" : $siteName);
                    $description = $this->cleanDescription($customDesc ?: $rawExcerpt) ?: $defaultDescription;

                    $thumbnail = $customImage ?: $this->val($project, 'thumbnail');
                    if ($thumbnail) {
                        $image = $this->absoluteImageUrl($thumbnail, $request, $profiles);
                    }
                    $imageAlt = $projectTitle ?: $title;

                    if ($this->val($project, 'status') !== 'published') {
                        $robots = 'noindex, nofollow';
                    }

                    $techStack = $this->val($project, 'tech_stack', []);
                    if (! is_array($techStack)) {
                        $techStack = [];
                    }

                    $keywords = $this->mergeKeywords(array_merge(
                        [$projectTitle],
                        $techStack,
                        [$profileName, 'project', 'portfolio', $globalKeywords]
                    ));

                    $customSchema = $this->val($seoMeta, 'schema_markup');
                    if (is_array($customSchema) && ! empty($customSchema)) {
                        $graph[] = $customSchema;
                    } else {
                        $projectSchema = [
                            '@type' => 'SoftwareSourceCode',
                            '@id' => $canonical.'#project',
                            'name' => $projectTitle ?: $title,
                            'description' => $description,
                            'image' => $image,
                            'url' => $canonical,
                            'author' => [
                                '@type' => 'Person',
                                '@id' => $baseUrl.'/#person',
                                'name' => $metaAuthor,
                                'url' => $baseUrl.'/about',
                            ],
                        ];
                        if ($repo = $this->val($project, 'repo_url')) {
                            $projectSchema['codeRepository'] = $repo;
                        }
                        if (! empty($techStack)) {
                            $projectSchema['programmingLanguage'] = $techStack;
                            $projectSchema['keywords'] = implode(', ', $techStack);
                        }
                        if ($publishedAt = $this->toIso8601($this->val($project, 'published_at'))) {
                            $projectSchema['datePublished'] = $publishedAt;
                        }
                        if ($modifiedAt = $this->toIso8601($this->val($project, 'updated_at'))) {
                            $projectSchema['dateModified'] = $modifiedAt;
                        }
                        $graph[] = $projectSchema;
                    }

                    $graph[] = $this->buildBreadcrumbSchema($baseUrl, [
                        ['name' => $isId ? 'Beranda' : 'Home', 'url' => $baseUrl.'/'],
                        ['name' => $isId ? 'Proyek' : 'Projects', 'url' => $baseUrl.'/projects'],
                        ['name' => $projectTitle ?: $title, 'url' => $canonical],
                    ]);
                }
                break;

            case 'public/certificates':
                $certs = $props['certificates'] ?? [];
                $title = ($isId ? 'Sertifikat & Kredensial' : 'Certificates & Credentials').' - '.$profileName;
                $certNames = [];
                foreach ($certs as $cert) {
                    $cTitle = $this->localizedVal($cert, 'title', 'title_en', $locale);
                    if ($cTitle) {
                        $certNames[] = $cTitle;
                        if (count($certNames) >= 3) {
                            break;
                        }
                    }
                }
                $description = $this->cleanDescription(
                    ! empty($certNames)
                        ? ($isId
                            ? "Daftar sertifikasi profesional {$profileName} termasuk ".implode(', ', $certNames).' dan kredensial teknologi lainnya.'
                            : "Professional certifications of {$profileName} including ".implode(', ', $certNames).' and other technology credentials.')
                        : ($isId
                            ? "Eksplorasi sertifikat profesional, lisensi, dan kredensial teknologi milik {$profileName}."
                            : "Explore professional certifications, licenses, and technology credentials earned by {$profileName}.")
                );
                $keywords = $this->mergeKeywords([
                    $isId ? 'sertifikat, kredensial, sertifikasi IT, lisensi' : 'certificates, credentials, IT certifications, licenses',
                    $profileName,
                    $globalKeywords,
                ]);

                $graph[] = [
                    '@type' => 'CollectionPage',
                    '@id' => $canonical.'#certificates',
                    'url' => $canonical,
                    'name' => $title,
                    'description' => $description,
                ];
                if (! empty($certs)) {
                    $certItems = [];
                    $pos = 1;
                    foreach ($certs as $cert) {
                        $cTitle = $this->localizedVal($cert, 'title', 'title_en', $locale);
                        if (! $cTitle) {
                            continue;
                        }
                        $cred = [
                            '@type' => 'EducationalOccupationalCredential',
                            'name' => $cTitle,
                        ];
                        if ($issuer = $this->val($cert, 'issuer')) {
                            $cred['recognizedBy'] = [
                                '@type' => 'Organization',
                                'name' => $issuer,
                            ];
                        }
                        if ($credUrl = $this->val($cert, 'credential_url')) {
                            $cred['url'] = $credUrl;
                        }
                        $certItems[] = [
                            '@type' => 'ListItem',
                            'position' => $pos++,
                            'item' => $cred,
                        ];
                        if ($pos > 30) {
                            break;
                        }
                    }
                    if (! empty($certItems)) {
                        $graph[] = [
                            '@type' => 'ItemList',
                            'name' => $isId ? 'Sertifikasi Profesional' : 'Professional Certifications',
                            'itemListElement' => $certItems,
                        ];
                    }
                }
                $graph[] = $this->buildBreadcrumbSchema($baseUrl, [
                    ['name' => $isId ? 'Beranda' : 'Home', 'url' => $baseUrl.'/'],
                    ['name' => $isId ? 'Sertifikat' : 'Certificates', 'url' => $canonical],
                ]);
                break;

            case 'public/testimonials':
                $title = ($isId ? 'Testimoni & Rekomendasi' : 'Testimonials & Recommendations').' - '.$profileName;
                $description = $this->cleanDescription(
                    $isId
                        ? "Testimoni, ulasan klien, dan rekomendasi rekan kerja untuk {$profileName} dalam proyek software engineering dan AI."
                        : "Client testimonials, reviews, and colleague recommendations for {$profileName} in software engineering and AI projects."
                );
                $keywords = $this->mergeKeywords([
                    $isId ? 'testimoni, ulasan klien, rekomendasi' : 'testimonials, client reviews, recommendations',
                    $profileName,
                    $globalKeywords,
                ]);
                $graph[] = [
                    '@type' => 'CollectionPage',
                    '@id' => $canonical.'#testimonials',
                    'url' => $canonical,
                    'name' => $title,
                    'description' => $description,
                ];
                $graph[] = $this->buildBreadcrumbSchema($baseUrl, [
                    ['name' => $isId ? 'Beranda' : 'Home', 'url' => $baseUrl.'/'],
                    ['name' => $isId ? 'Testimoni' : 'Testimonials', 'url' => $canonical],
                ]);
                break;

            case 'public/contact':
                $title = ($isId ? "Hubungi {$profileName}" : "Contact {$profileName}").' - '.$profileJobTitle;
                $description = $this->cleanDescription(
                    $isId
                        ? "Hubungi {$profileName} untuk konsultasi proyek digital, freelance, kolaborasi AI, dan pengembangan web full-stack."
                        : "Get in touch with {$profileName} for digital project inquiries, freelance work, AI collaboration, and full-stack web development."
                );
                $keywords = $this->mergeKeywords([
                    $isId ? 'kontak, hubungi, freelance, kolaborasi proyek' : 'contact, hire, freelance, project collaboration',
                    $profileName,
                    $globalKeywords,
                ]);
                $graph[] = [
                    '@type' => 'ContactPage',
                    '@id' => $canonical.'#contact',
                    'url' => $canonical,
                    'name' => $title,
                    'description' => $description,
                    'mainEntity' => $personSchema,
                ];
                $graph[] = $this->buildBreadcrumbSchema($baseUrl, [
                    ['name' => $isId ? 'Beranda' : 'Home', 'url' => $baseUrl.'/'],
                    ['name' => $isId ? 'Kontak' : 'Contact', 'url' => $canonical],
                ]);
                break;

            case 'public/linkedin':
                $title = ($isId ? 'Postingan LinkedIn' : 'LinkedIn Posts').' - '.$profileName;
                $description = $this->cleanDescription(
                    $isId
                        ? "Kumpulan postingan profesional, insight karier, dan pemikiran teknologi {$profileName} di LinkedIn."
                        : "Professional posts, career insights, and technology thoughts shared by {$profileName} on LinkedIn."
                );
                $graph[] = [
                    '@type' => 'CollectionPage',
                    '@id' => $canonical.'#linkedin',
                    'url' => $canonical,
                    'name' => $title,
                    'description' => $description,
                ];
                $graph[] = $this->buildBreadcrumbSchema($baseUrl, [
                    ['name' => $isId ? 'Beranda' : 'Home', 'url' => $baseUrl.'/'],
                    ['name' => 'LinkedIn', 'url' => $canonical],
                ]);
                break;

            case 'public/instagram':
                $title = ($isId ? 'Galeri Instagram' : 'Instagram Gallery').' - '.$profileName;
                $description = $this->cleanDescription(
                    $isId
                        ? "Kumpulan postingan dan momen terbaru dari {$profileName} di Instagram."
                        : "Latest Instagram posts, highlights, and moments shared by {$profileName}."
                );
                $graph[] = [
                    '@type' => 'CollectionPage',
                    '@id' => $canonical.'#instagram',
                    'url' => $canonical,
                    'name' => $title,
                    'description' => $description,
                ];
                $graph[] = $this->buildBreadcrumbSchema($baseUrl, [
                    ['name' => $isId ? 'Beranda' : 'Home', 'url' => $baseUrl.'/'],
                    ['name' => 'Instagram', 'url' => $canonical],
                ]);
                break;

            case 'public/chat':
                $title = ($isId ? 'Ruang Chat Publik' : 'Public Chat Room').' - '.$profileName;
                $description = $this->cleanDescription(
                    $isId
                        ? "Diskusi interaktif dan ruang chat publik bersama {$profileName} serta pengunjung portofolio lainnya."
                        : "Interactive public chat room and guestbook with {$profileName} and portfolio visitors."
                );
                $graph[] = [
                    '@type' => 'WebPage',
                    '@id' => $canonical.'#chat',
                    'url' => $canonical,
                    'name' => $title,
                    'description' => $description,
                ];
                $graph[] = $this->buildBreadcrumbSchema($baseUrl, [
                    ['name' => $isId ? 'Beranda' : 'Home', 'url' => $baseUrl.'/'],
                    ['name' => $isId ? 'Ruang Chat' : 'Chat Room', 'url' => $canonical],
                ]);
                break;

            case 'public/badges':
                $title = ($isId ? 'Koleksi Badge & Pencapaian' : 'Achievement Badges').' - '.$profileName;
                $description = $this->cleanDescription(
                    $isId
                        ? "Kumpulan badge interaktif dan pencapaian eksplorasi di website portofolio {$profileName}."
                        : "Interactive achievement badges and exploration milestones on {$profileName}'s portfolio website."
                );
                $graph[] = [
                    '@type' => 'WebPage',
                    '@id' => $canonical.'#badges',
                    'url' => $canonical,
                    'name' => $title,
                    'description' => $description,
                ];
                $graph[] = $this->buildBreadcrumbSchema($baseUrl, [
                    ['name' => $isId ? 'Beranda' : 'Home', 'url' => $baseUrl.'/'],
                    ['name' => $isId ? 'Badge' : 'Badges', 'url' => $canonical],
                ]);
                break;

            case 'errors/error':
                $status = (int) ($props['status'] ?? 404);
                $title = "{$status} - {$profileName}";
                $robots = 'noindex, nofollow';
                break;

            default:
                if ($robots !== 'noindex, nofollow') {
                    $graph[] = $websiteSchema;
                }
                break;
        }

        if ($imageAlt === $siteName) {
            $imageAlt = $title;
        }

        $jsonLd = ! empty($graph) ? [
            '@context' => 'https://schema.org',
            '@graph' => $graph,
        ] : null;

        return [
            'title' => $title,
            'description' => $description,
            'keywords' => $keywords,
            'author' => $metaAuthor,
            'robots' => $robots,
            'canonical' => $canonical,
            'prev_url' => $prevUrl,
            'next_url' => $nextUrl,
            'site_name' => $siteName,
            'base_url' => $baseUrl,
            'feed_url' => $baseUrl.'/feed.xml',
            'og' => [
                'type' => $ogType,
                'url' => $canonical,
                'title' => $title,
                'description' => $description,
                'image' => $image,
                'image_alt' => $imageAlt,
                'site_name' => $siteName,
                'locale' => $isId ? 'id_ID' : 'en_US',
                'locale_alternate' => $isId ? 'en_US' : 'id_ID',
            ],
            'article' => $articleMeta,
            'twitter' => [
                'card' => 'summary_large_image',
                'url' => $canonical,
                'title' => $title,
                'description' => $description,
                'image' => $image,
            ],
            'json_ld' => $jsonLd,
        ];
    }

    /**
     * Determine whether a component/route should have noindex, nofollow.
     */
    public function isNoIndexComponent(string $component, Request $request): bool
    {
        if (
            str_starts_with($component, 'admin/')
            || str_starts_with($component, 'auth/')
            || str_starts_with($component, 'settings/')
            || str_starts_with($component, 'errors/')
            || $component === 'dashboard'
        ) {
            return true;
        }

        $path = ltrim($request->getPathInfo(), '/');

        return str_starts_with($path, 'admin')
            || str_starts_with($path, 'settings')
            || str_starts_with($path, 'dashboard')
            || str_starts_with($path, 'login')
            || str_starts_with($path, 'register')
            || str_starts_with($path, 'forgot-password')
            || str_starts_with($path, 'reset-password')
            || str_starts_with($path, 'two-factor-challenge')
            || str_starts_with($path, 'email/verify');
    }

    /**
     * Build Person JSON-LD node.
     *
     * @return array<string, mixed>
     */
    private function buildPersonSchema(Collection $profiles, string $baseUrl, string $imageUrl, string $locale): array
    {
        $name = $this->profileValue($profiles, 'name', $locale) ?: 'Reza Edi Saputra';
        $jobTitle = $this->profileValue($profiles, 'title', $locale) ?: 'AI Engineer & Full-Stack Developer';
        $bio = $this->cleanDescription($this->profileValue($profiles, 'bio', $locale));
        $email = $this->profileValue($profiles, 'email', $locale);

        $sameAs = array_values(array_filter([
            $this->profileValue($profiles, 'github_url', 'en'),
            $this->profileValue($profiles, 'linkedin_url', 'en'),
            $this->profileValue($profiles, 'instagram_url', 'en'),
            $this->profileValue($profiles, 'twitter_url', 'en'),
        ], fn ($v) => ! empty($v) && filter_var($v, FILTER_VALIDATE_URL)));

        $person = [
            '@type' => 'Person',
            '@id' => $baseUrl.'/#person',
            'name' => $name,
            'jobTitle' => $jobTitle,
            'url' => $baseUrl.'/',
            'image' => $imageUrl,
        ];

        if ($bio) {
            $person['description'] = $bio;
        }
        if ($email) {
            $person['email'] = 'mailto:'.$email;
        }
        if (! empty($sameAs)) {
            $person['sameAs'] = $sameAs;
        }

        return $person;
    }

    /**
     * Enrich Person JSON-LD with education, career, skills, and achievements for /about.
     *
     * @param  array<string, mixed>  $person
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private function enrichPersonWithAboutData(array $person, array $props, string $locale): array
    {
        $skills = [];
        foreach ($props['skillCategories'] ?? [] as $cat) {
            foreach ($this->val($cat, 'skills', []) as $skill) {
                $sName = $this->localizedVal($skill, 'name_id', 'name_en', $locale);
                if ($sName) {
                    $skills[] = $sName;
                }
            }
        }
        if (! empty($skills)) {
            $person['knowsAbout'] = array_values(array_unique($skills));
        }

        $alumni = [];
        foreach ($props['educations'] ?? [] as $edu) {
            $inst = $this->localizedVal($edu, 'institution', 'institution_en', $locale);
            if ($inst) {
                $alumni[] = [
                    '@type' => 'CollegeOrUniversity',
                    'name' => $inst,
                ];
            }
        }
        if (! empty($alumni)) {
            $person['alumniOf'] = $alumni;
        }

        $awards = [];
        foreach ($props['achievements'] ?? [] as $ach) {
            $aTitle = $this->localizedVal($ach, 'title_id', 'title_en', $locale);
            if ($aTitle) {
                $awards[] = $aTitle;
            }
        }
        if (! empty($awards)) {
            $person['award'] = $awards;
        }

        return $person;
    }

    /**
     * Build WebSite JSON-LD node with SearchAction targeting /blog.
     *
     * @return array<string, mixed>
     */
    private function buildWebsiteSchema(string $baseUrl, string $siteName, string $description, string $authorName): array
    {
        return [
            '@type' => 'WebSite',
            '@id' => $baseUrl.'/#website',
            'url' => $baseUrl.'/',
            'name' => $siteName,
            'description' => $description,
            'publisher' => [
                '@id' => $baseUrl.'/#person',
                'name' => $authorName,
            ],
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => [
                    '@type' => 'EntryPoint',
                    'urlTemplate' => $baseUrl.'/blog?q={search_term_string}',
                ],
                'query-input' => 'required name=search_term_string',
            ],
        ];
    }

    /**
     * Build BreadcrumbList JSON-LD node.
     *
     * @param  array<int, array{name: string, url: string}>  $items
     * @return array<string, mixed>
     */
    private function buildBreadcrumbSchema(string $baseUrl, array $items): array
    {
        $elements = [];
        foreach (array_values($items) as $index => $item) {
            $elements[] = [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $item['name'],
                'item' => $item['url'],
            ];
        }

        return [
            '@type' => 'BreadcrumbList',
            'itemListElement' => $elements,
        ];
    }

    /**
     * Build ItemList JSON-LD for blog listings.
     *
     * @param  iterable<mixed>  $blogs
     * @return array<string, mixed>
     */
    private function buildBlogItemListSchema(iterable $blogs, string $baseUrl, string $locale, string $listName): array
    {
        $items = [];
        $position = 1;

        foreach ($blogs as $blog) {
            $slug = $this->val($blog, 'slug');
            $title = $this->localizedVal($blog, 'title_id', 'title_en', $locale);
            if (! $slug || ! $title) {
                continue;
            }
            $items[] = [
                '@type' => 'ListItem',
                'position' => $position++,
                'url' => $baseUrl.'/blog/'.$slug,
                'name' => $title,
            ];
        }

        return [
            '@type' => 'ItemList',
            'name' => $listName,
            'itemListElement' => $items,
        ];
    }

    /**
     * Build ItemList JSON-LD for project listings.
     *
     * @param  iterable<mixed>  $projects
     * @return array<string, mixed>
     */
    private function buildProjectItemListSchema(iterable $projects, string $baseUrl, string $locale): array
    {
        $items = [];
        $position = 1;

        foreach ($projects as $project) {
            $slug = $this->val($project, 'slug');
            $title = $this->localizedVal($project, 'title_id', 'title_en', $locale);
            if (! $slug || ! $title) {
                continue;
            }
            $items[] = [
                '@type' => 'ListItem',
                'position' => $position++,
                'url' => $baseUrl.'/projects/'.$slug,
                'name' => $title,
            ];
        }

        return [
            '@type' => 'ItemList',
            'name' => $locale === 'id' ? 'Daftar Proyek' : 'Projects List',
            'itemListElement' => $items,
        ];
    }

    private function profileValue(Collection $profiles, string $key, string $locale): string
    {
        if (! $profiles->has($key)) {
            return '';
        }

        $p = $profiles->get($key);

        return $locale === 'id'
            ? (string) ($p->value_id ?: $p->value_en ?: '')
            : (string) ($p->value_en ?: $p->value_id ?: '');
    }

    private function val(mixed $data, string $key, mixed $default = null): mixed
    {
        if (empty($data)) {
            return $default;
        }
        if (is_array($data)) {
            return $data[$key] ?? $default;
        }
        if (is_object($data)) {
            return $data->{$key} ?? $default;
        }

        return $default;
    }

    private function localizedVal(mixed $data, string $keyId, string $keyEn, string $locale, string $default = ''): string
    {
        if ($locale === 'id') {
            return (string) ($this->val($data, $keyId) ?: $this->val($data, $keyEn) ?: $default);
        }

        return (string) ($this->val($data, $keyEn) ?: $this->val($data, $keyId) ?: $default);
    }

    private function toIso8601(mixed $date): ?string
    {
        if (empty($date)) {
            return null;
        }
        if ($date instanceof \DateTimeInterface) {
            return $date->format(\DateTimeInterface::ATOM);
        }
        try {
            return \Illuminate\Support\Carbon::parse((string) $date)->toAtomString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Merge & deduplicate keyword strings cleanly.
     *
     * @param  array<int, string|null>  $parts
     */
    private function mergeKeywords(array $parts): string
    {
        $seen = [];
        $result = [];

        foreach ($parts as $part) {
            if (empty($part)) {
                continue;
            }
            foreach (explode(',', $part) as $word) {
                $trimmed = trim($word);
                if ($trimmed === '') {
                    continue;
                }
                $lower = mb_strtolower($trimmed);
                if (! isset($seen[$lower])) {
                    $seen[$lower] = true;
                    $result[] = $trimmed;
                }
            }
        }

        return implode(', ', array_slice($result, 0, 25));
    }
}
