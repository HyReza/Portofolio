import { useState } from 'react';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { AutoTranslateButton } from '@/components/AutoTranslateButton';
import { Search, ChevronDown, ChevronUp, Sparkles } from 'lucide-react';
import { usePage } from '@inertiajs/react';

interface Props {
    pathPrefix: '/blog' | '/projects';
    slug: string;
    fallbackTitleId: string;
    fallbackTitleEn: string;
    fallbackExcerptId: string;
    fallbackExcerptEn: string;
    fallbackContentId?: string;
    fallbackContentEn?: string;
    metaTitleId: string;
    metaTitleEn: string;
    metaDescriptionId: string;
    metaDescriptionEn: string;
    onChange: (field: 'meta_title_id' | 'meta_title_en' | 'meta_description_id' | 'meta_description_en', value: string) => void;
}

function stripAndTruncate(text: string, limit = 160): string {
    const clean = text.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
    if (clean.length <= limit) return clean;
    return `${clean.slice(0, limit - 3).trim()}...`;
}

export function SeoMetaCard({
    pathPrefix,
    slug,
    fallbackTitleId,
    fallbackTitleEn,
    fallbackExcerptId,
    fallbackExcerptEn,
    fallbackContentId = '',
    fallbackContentEn = '',
    metaTitleId,
    metaTitleEn,
    metaDescriptionId,
    metaDescriptionEn,
    onChange,
}: Props) {
    const [showCustom, setShowCustom] = useState(
        Boolean(metaTitleId || metaTitleEn || metaDescriptionId || metaDescriptionEn),
    );
    const { props } = usePage<{ seoBaseUrl?: string }>();
    const baseUrl = (props.seoBaseUrl || (typeof window !== 'undefined' ? window.location.origin : 'https://www.rezaedisaputra.com')).replace(/\/+$/, '');

    const previewTitle =
        metaTitleId ||
        metaTitleEn ||
        fallbackTitleId ||
        fallbackTitleEn ||
        'Judul Halaman Anda';

    const previewDesc = stripAndTruncate(
        metaDescriptionId ||
            metaDescriptionEn ||
            fallbackExcerptId ||
            fallbackExcerptEn ||
            fallbackContentId ||
            fallbackContentEn ||
            'Deskripsi meta otomatis akan diambil dari ringkasan atau konten Anda.',
        160,
    );

    const previewUrl = `${baseUrl}${pathPrefix}/${slug || 'slug-otomatis'}`;

    return (
        <Card>
            <CardHeader className="px-4 sm:px-6 py-3 sm:py-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-2">
                        <Search className="h-4 w-4 text-indigo-500" />
                        <CardTitle className="text-sm sm:text-base">SEO & Preview Pencarian Google</CardTitle>
                    </div>
                    <span className="inline-flex items-center gap-1 rounded-full bg-emerald-500/10 px-2.5 py-0.5 text-[11px] font-medium text-emerald-600 dark:text-emerald-400">
                        <Sparkles className="h-3 w-3" />
                        Otomatis Aktif
                    </span>
                </div>
                <CardDescription className="text-xs">
                    Meta title, meta description, canonical URL, Open Graph, JSON-LD, dan Sitemap terisi otomatis. Anda bisa mengosongkan kolom kustom di bawah kecuali ingin mengubah teks khusus untuk Google.
                </CardDescription>
            </CardHeader>
            <CardContent className="px-4 sm:px-6 space-y-4">
                {/* Live Google SERP Preview */}
                <div className="rounded-xl border border-neutral-200 bg-white p-4 dark:border-neutral-800 dark:bg-neutral-950">
                    <p className="text-[11px] font-medium uppercase tracking-wider text-neutral-400 mb-2">
                        Preview Hasil Pencarian Google
                    </p>
                    <p className="truncate text-xs text-emerald-700 dark:text-emerald-400">
                        {previewUrl}
                    </p>
                    <p className="mt-0.5 line-clamp-1 text-base font-medium text-blue-700 dark:text-blue-400">
                        {previewTitle}
                    </p>
                    <p className="mt-1 line-clamp-2 text-xs leading-relaxed text-neutral-600 dark:text-neutral-400">
                        {previewDesc}
                    </p>
                </div>

                <button
                    type="button"
                    onClick={() => setShowCustom((prev) => !prev)}
                    className="flex items-center gap-1.5 text-xs font-medium text-indigo-600 hover:text-indigo-500 dark:text-indigo-400"
                >
                    {showCustom ? <ChevronUp className="h-3.5 w-3.5" /> : <ChevronDown className="h-3.5 w-3.5" />}
                    {showCustom ? 'Sembunyikan Kustomisasi SEO (Opsional)' : 'Kustomisasi Meta Title & Description (Opsional)'}
                </button>

                {showCustom && (
                    <div className="space-y-4 border-t pt-4 dark:border-neutral-800">
                        <div className="grid gap-4 md:grid-cols-2">
                            <div className="space-y-1.5">
                                <div className="flex items-center justify-between">
                                    <Label className="text-xs">Custom Meta Title (ID)</Label>
                                    <span className="text-[10px] text-neutral-400">{metaTitleId.length}/60</span>
                                </div>
                                <Input
                                    value={metaTitleId}
                                    onChange={(e) => onChange('meta_title_id', e.target.value)}
                                    placeholder={fallbackTitleId || 'Otomatis dari Judul (ID)'}
                                />
                            </div>
                            <div className="space-y-1.5">
                                <div className="flex items-center justify-between">
                                    <Label className="text-xs">Custom Meta Title (EN)</Label>
                                    <div className="flex items-center gap-2">
                                        <span className="text-[10px] text-neutral-400">{metaTitleEn.length}/60</span>
                                        <AutoTranslateButton sourceText={metaTitleId} onTranslate={(t) => onChange('meta_title_en', t)} />
                                    </div>
                                </div>
                                <Input
                                    value={metaTitleEn}
                                    onChange={(e) => onChange('meta_title_en', e.target.value)}
                                    placeholder={fallbackTitleEn || 'Auto from Title (EN)'}
                                />
                            </div>
                        </div>
                        <div className="grid gap-4 md:grid-cols-2">
                            <div className="space-y-1.5">
                                <div className="flex items-center justify-between">
                                    <Label className="text-xs">Custom Meta Description (ID)</Label>
                                    <span className="text-[10px] text-neutral-400">{metaDescriptionId.length}/160</span>
                                </div>
                                <textarea
                                    className="border-input bg-background min-h-[72px] w-full rounded-md border px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                                    value={metaDescriptionId}
                                    onChange={(e) => onChange('meta_description_id', e.target.value)}
                                    placeholder="Otomatis dari Excerpt / Konten (ID)"
                                />
                            </div>
                            <div className="space-y-1.5">
                                <div className="flex items-center justify-between">
                                    <Label className="text-xs">Custom Meta Description (EN)</Label>
                                    <div className="flex items-center gap-2">
                                        <span className="text-[10px] text-neutral-400">{metaDescriptionEn.length}/160</span>
                                        <AutoTranslateButton sourceText={metaDescriptionId} onTranslate={(t) => onChange('meta_description_en', t)} />
                                    </div>
                                </div>
                                <textarea
                                    className="border-input bg-background min-h-[72px] w-full rounded-md border px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                                    value={metaDescriptionEn}
                                    onChange={(e) => onChange('meta_description_en', e.target.value)}
                                    placeholder="Auto from Excerpt / Content (EN)"
                                />
                            </div>
                        </div>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
