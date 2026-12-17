import { Head, usePage } from '@inertiajs/react';
import { useApp } from '@/hooks/useApp';

export interface SeoMeta {
    meta_title_id?: string | null;
    meta_title_en?: string | null;
    meta_description_id?: string | null;
    meta_description_en?: string | null;
    og_image?: string | null;
    schema_markup?: Record<string, any> | null;
}

export interface ArticleMeta {
    publishedTime?: string | null;
    modifiedTime?: string | null;
    author?: string;
    section?: string;
    tags?: string[];
}

export interface BreadcrumbItem {
    name: string;
    path: string;
}

interface Props {
    title: string;
    description?: string;
    keywords?: string;
    author?: string;
    url?: string;
    prevUrl?: string | null;
    nextUrl?: string | null;
    type?: 'website' | 'article' | 'profile' | string;
    image?: string | null;
    imageAlt?: string;
    robots?: string;
    noIndex?: boolean;
    appendBrand?: boolean;
    seoMeta?: SeoMeta | null;
    article?: ArticleMeta | null;
    breadcrumbs?: BreadcrumbItem[];
    schemaMarkup?: Record<string, any> | Record<string, any>[] | null;
}

function cleanDescription(text: string | null | undefined, limit = 160): string {
    if (!text) return '';
    let clean = text;

    if (clean.includes('BAHASA INDONESIA:')) {
        clean = clean.split('BAHASA INDONESIA:')[1]?.trim() || clean;
        for (const marker of ['ENGLISH:', 'EN:']) {
            if (clean.includes(marker)) {
                clean = clean.split(marker)[0]?.trim() || clean;
            }
        }
    }

    clean = clean.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
    if (clean.length > limit) {
        let truncated = clean.slice(0, limit - 3);
        const lastSpace = truncated.lastIndexOf(' ');
        if (lastSpace > limit * 0.6) {
            truncated = truncated.slice(0, lastSpace);
        }
        clean = `${truncated.replace(/[\s.,;:-]+$/, '')}...`;
    }
    return clean;
}

function toAbsoluteUrl(baseUrl: string, pathOrUrl: string | null | undefined, fallbackPath: string): string {
    const cleanBase = baseUrl.replace(/\/+$/, '');
    const target = pathOrUrl || fallbackPath;
    if (/^https?:\/\//i.test(target)) {
        return target;
    }
    if (target.startsWith('/')) {
        return `${cleanBase}${target}`;
    }
    if (target.startsWith('storage/') || target.startsWith('assets/')) {
        return `${cleanBase}/${target}`;
    }
    return `${cleanBase}/storage/${target.replace(/^\/+/, '')}`;
}

export function SeoHead({
    title,
    description,
    keywords,
    author,
    url,
    prevUrl,
    nextUrl,
    type,
    image,
    imageAlt,
    robots,
    noIndex = false,
    appendBrand = true,
    seoMeta,
    article,
    breadcrumbs,
    schemaMarkup,
}: Props) {
    const { lang } = useApp();
    const { url: inertiaUrl, props } = usePage<{
        siteProfile?: Record<string, { value_id: string | null; value_en: string | null }>;
        seoBaseUrl?: string;
    }>();

    const sp = props.siteProfile || {};
    const pv = (key: string) =>
        lang === 'id'
            ? sp[key]?.value_id || sp[key]?.value_en || ''
            : sp[key]?.value_en || sp[key]?.value_id || '';

    const profileName = pv('name') || 'Reza Edi Saputra';
    const siteName = pv('meta_site_title') || `${profileName} - AI Engineer & Full-Stack Developer`;

    const configuredBase = (
        props.seoBaseUrl ||
        pv('website_url') ||
        (typeof window !== 'undefined' ? window.location.origin : '')
    ).replace(/\/+$/, '');

    // Build exact canonical URL for the current route (never hardcoded to homepage!)
    const resolvedCanonical = (() => {
        if (url && /^https?:\/\//i.test(url)) {
            return url;
        }
        const [rawPath, rawQuery] = (inertiaUrl || '/').split('?');
        const normalizedPath = rawPath === '/' ? '/' : rawPath.replace(/\/+$/, '');
        let canonical = `${configuredBase}${normalizedPath}`;
        if (rawQuery) {
            const params = new URLSearchParams(rawQuery);
            const pageNum = params.get('page');
            if (pageNum && /^\d+$/.test(pageNum) && Number(pageNum) > 1) {
                canonical += `?page=${Number(pageNum)}`;
            }
        }
        return canonical;
    })();

    const customTitle = lang === 'id'
        ? seoMeta?.meta_title_id || seoMeta?.meta_title_en
        : seoMeta?.meta_title_en || seoMeta?.meta_title_id;

    const rawTitle = customTitle || title;
    const finalTitle =
        appendBrand && rawTitle && !rawTitle.toLowerCase().includes(profileName.toLowerCase())
            ? `${rawTitle} - ${profileName}`
            : rawTitle || siteName;

    const customDesc = lang === 'id'
        ? seoMeta?.meta_description_id || seoMeta?.meta_description_en
        : seoMeta?.meta_description_en || seoMeta?.meta_description_id;

    const finalDescription = cleanDescription(
        customDesc || description || pv('meta_site_description') || pv('bio') || '',
    );

    const fallbackPhoto = pv('about_page_photo') || pv('profile_photo') || '/assets/img/profil.jpeg';
    const finalImage = toAbsoluteUrl(configuredBase, seoMeta?.og_image || image, fallbackPhoto);
    const finalImageAlt = imageAlt || finalTitle;

    const finalType = type || 'website';
    const finalAuthor = author || pv('meta_author') || profileName;
    const finalRobots = noIndex
        ? 'noindex, nofollow'
        : robots || 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';

    const globalKeywords = pv('meta_keywords');
    const finalKeywords = (() => {
        const merged = [keywords, globalKeywords].filter(Boolean).join(', ');
        if (!merged) return '';
        const seen = new Set<string>();
        const unique: string[] = [];
        for (const item of merged.split(',')) {
            const trimmed = item.trim();
            if (!trimmed) continue;
            const lower = trimmed.toLowerCase();
            if (!seen.has(lower)) {
                seen.add(lower);
                unique.push(trimmed);
            }
        }
        return unique.slice(0, 25).join(', ');
    })();

    const ogLocale = lang === 'id' ? 'id_ID' : 'en_US';
    const ogLocaleAlternate = lang === 'id' ? 'en_US' : 'id_ID';

    // Assemble unified @graph JSON-LD payload
    const finalSchema = (() => {
        const nodes: Record<string, any>[] = [];
        const rawSchema = schemaMarkup || seoMeta?.schema_markup;

        if (Array.isArray(rawSchema)) {
            for (const item of rawSchema) {
                if (item && typeof item === 'object') {
                    const { '@context': _ctx, ...rest } = item;
                    nodes.push(rest);
                }
            }
        } else if (rawSchema && typeof rawSchema === 'object') {
            if (Array.isArray(rawSchema['@graph'])) {
                nodes.push(...rawSchema['@graph']);
            } else {
                const { '@context': _ctx, ...rest } = rawSchema;
                nodes.push(rest);
            }
        }

        if (breadcrumbs && breadcrumbs.length > 0) {
            nodes.push({
                '@type': 'BreadcrumbList',
                itemListElement: breadcrumbs.map((crumb, idx) => ({
                    '@type': 'ListItem',
                    position: idx + 1,
                    name: crumb.name,
                    item:
                        crumb.path === '/'
                            ? `${configuredBase}/`
                            : `${configuredBase}/${crumb.path.replace(/^\/+/, '')}`,
                })),
            });
        }

        if (nodes.length === 0) return null;

        return {
            '@context': 'https://schema.org',
            '@graph': nodes,
        };
    })();

    return (
        <Head>
            <title>{finalTitle}</title>
            <meta head-key="description" name="description" content={finalDescription} />
            {finalKeywords && <meta head-key="keywords" name="keywords" content={finalKeywords} />}
            <meta head-key="author" name="author" content={finalAuthor} />
            <meta head-key="robots" name="robots" content={finalRobots} />
            <link head-key="canonical" rel="canonical" href={resolvedCanonical} />
            {prevUrl && <link head-key="prev" rel="prev" href={prevUrl} />}
            {nextUrl && <link head-key="next" rel="next" href={nextUrl} />}

            {/* Open Graph / Facebook */}
            <meta head-key="og:type" property="og:type" content={finalType} />
            <meta head-key="og:url" property="og:url" content={resolvedCanonical} />
            <meta head-key="og:title" property="og:title" content={finalTitle} />
            <meta head-key="og:description" property="og:description" content={finalDescription} />
            <meta head-key="og:image" property="og:image" content={finalImage} />
            <meta head-key="og:image:alt" property="og:image:alt" content={finalImageAlt} />
            <meta head-key="og:site_name" property="og:site_name" content={siteName} />
            <meta head-key="og:locale" property="og:locale" content={ogLocale} />
            <meta head-key="og:locale:alternate" property="og:locale:alternate" content={ogLocaleAlternate} />

            {/* Article-specific Open Graph tags */}
            {article?.publishedTime && (
                <meta head-key="article:published_time" property="article:published_time" content={article.publishedTime} />
            )}
            {article?.modifiedTime && (
                <meta head-key="article:modified_time" property="article:modified_time" content={article.modifiedTime} />
            )}
            {article?.author && (
                <meta head-key="article:author" property="article:author" content={article.author} />
            )}
            {article?.section && (
                <meta head-key="article:section" property="article:section" content={article.section} />
            )}
            {article?.tags?.map((tag, idx) => (
                <meta key={tag} head-key={`article:tag-${idx}`} property="article:tag" content={tag} />
            ))}

            {/* Twitter / X */}
            <meta head-key="twitter:card" name="twitter:card" content="summary_large_image" />
            <meta head-key="twitter:url" name="twitter:url" content={resolvedCanonical} />
            <meta head-key="twitter:title" name="twitter:title" content={finalTitle} />
            <meta head-key="twitter:description" name="twitter:description" content={finalDescription} />
            <meta head-key="twitter:image" name="twitter:image" content={finalImage} />

            {/* JSON-LD Schema */}
            {finalSchema && (
                <script head-key="json-ld" type="application/ld+json">
                    {JSON.stringify(finalSchema)}
                </script>
            )}
        </Head>
    );
}
