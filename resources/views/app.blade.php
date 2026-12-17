<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" translate="no" @class(['dark' => ($appearance ?? 'system') == 'dark', 'notranslate'])>

<head>
    @php
        $seo = app(\App\Services\SeoService::class)->forPage($page ?? [], request());
    @endphp
    <!-- Google Tag Manager -->
    <script>(function (w, d, s, l, i) {
            w[l] = w[l] || []; w[l].push({
                'gtm.start':
                    new Date().getTime(), event: 'gtm.js'
            }); var f = d.getElementsByTagName(s)[0],
                j = d.createElement(s), dl = l != 'dataLayer' ? '&l=' + l : ''; j.async = true; j.src =
                    'https://www.googletagmanager.com/gtm.js?id=' + i + dl; f.parentNode.insertBefore(j, f);
        })(window, document, 'script', 'dataLayer', 'GTM-T83R2HVS');</script>
    <!-- End Google Tag Manager -->
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="google" content="notranslate">

    <!-- Google tag (gtag.js) -->
    <script async src="https://www.googletagmanager.com/gtag/js?id=G-5R2LYSZ6QS"></script>
    <script>
        window.dataLayer = window.dataLayer || [];
        function gtag() { dataLayer.push(arguments); }
        gtag('js', new Date());
        gtag('config', 'G-5R2LYSZ6QS');
    </script>

    {{-- Inline script to detect system dark mode preference and apply it immediately --}}
    <script>
        (function () {
            const appearance = '{{ $appearance ?? "system" }}';

            if (appearance === 'system') {
                const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                if (prefersDark) {
                    document.documentElement.classList.add('dark');
                }
            }
        })();
    </script>

    {{-- Inline style to set the HTML background color based on our theme in app.css --}}
    <style>
        html {
            background-color: oklch(1 0 0);
        }

        html.dark {
            background-color: oklch(0.145 0 0);
        }
    </style>

    <link rel="icon" href="/assets/img/logo.png" type="image/png">
    <link rel="apple-touch-icon" href="/assets/img/logo.png">
    <link rel="manifest" href="/manifest.json">
    <link rel="alternate" type="application/rss+xml" title="{{ $seo['site_name'] }} RSS Feed" href="{{ $seo['feed_url'] }}">
    <link rel="sitemap" type="application/xml" title="Sitemap" href="{{ $seo['base_url'] }}/sitemap.xml">
    <meta name="theme-color" content="#6366f1">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="Reza Portfolio">

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link
        href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600|inter:400,500,600,700|sora:400,500,600,700&display=swap"
        rel="stylesheet" />

    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
    <x-inertia::head>
        <title data-inertia="">{{ $seo['title'] }}</title>
        <meta data-inertia="description" name="description" content="{{ $seo['description'] }}" />
        <meta data-inertia="keywords" name="keywords" content="{{ $seo['keywords'] }}" />
        <meta data-inertia="author" name="author" content="{{ $seo['author'] }}" />
        <meta data-inertia="robots" name="robots" content="{{ $seo['robots'] }}" />
        <link data-inertia="canonical" rel="canonical" href="{{ $seo['canonical'] }}" />
        @if(!empty($seo['prev_url']))
            <link data-inertia="prev" rel="prev" href="{{ $seo['prev_url'] }}" />
        @endif
        @if(!empty($seo['next_url']))
            <link data-inertia="next" rel="next" href="{{ $seo['next_url'] }}" />
        @endif

        <!-- Open Graph / Facebook -->
        <meta data-inertia="og:type" property="og:type" content="{{ $seo['og']['type'] }}" />
        <meta data-inertia="og:url" property="og:url" content="{{ $seo['og']['url'] }}" />
        <meta data-inertia="og:title" property="og:title" content="{{ $seo['og']['title'] }}" />
        <meta data-inertia="og:description" property="og:description" content="{{ $seo['og']['description'] }}" />
        <meta data-inertia="og:image" property="og:image" content="{{ $seo['og']['image'] }}" />
        <meta data-inertia="og:image:alt" property="og:image:alt" content="{{ $seo['og']['image_alt'] }}" />
        <meta data-inertia="og:site_name" property="og:site_name" content="{{ $seo['og']['site_name'] }}" />
        <meta data-inertia="og:locale" property="og:locale" content="{{ $seo['og']['locale'] }}" />
        <meta data-inertia="og:locale:alternate" property="og:locale:alternate" content="{{ $seo['og']['locale_alternate'] }}" />

        @if(!empty($seo['article']))
            @if(!empty($seo['article']['published_time']))
                <meta data-inertia="article:published_time" property="article:published_time" content="{{ $seo['article']['published_time'] }}" />
            @endif
            @if(!empty($seo['article']['modified_time']))
                <meta data-inertia="article:modified_time" property="article:modified_time" content="{{ $seo['article']['modified_time'] }}" />
            @endif
            @if(!empty($seo['article']['author']))
                <meta data-inertia="article:author" property="article:author" content="{{ $seo['article']['author'] }}" />
            @endif
            @if(!empty($seo['article']['section']))
                <meta data-inertia="article:section" property="article:section" content="{{ $seo['article']['section'] }}" />
            @endif
            @foreach(($seo['article']['tags'] ?? []) as $tagIdx => $tagName)
                <meta data-inertia="article:tag-{{ $tagIdx }}" property="article:tag" content="{{ $tagName }}" />
            @endforeach
        @endif

        <!-- Twitter / X -->
        <meta data-inertia="twitter:card" name="twitter:card" content="{{ $seo['twitter']['card'] }}" />
        <meta data-inertia="twitter:url" name="twitter:url" content="{{ $seo['twitter']['url'] }}" />
        <meta data-inertia="twitter:title" name="twitter:title" content="{{ $seo['twitter']['title'] }}" />
        <meta data-inertia="twitter:description" name="twitter:description" content="{{ $seo['twitter']['description'] }}" />
        <meta data-inertia="twitter:image" name="twitter:image" content="{{ $seo['twitter']['image'] }}" />

        <!-- Structured Data (JSON-LD) -->
        @if(!empty($seo['json_ld']))
            <script data-inertia="json-ld" type="application/ld+json">{!! json_encode($seo['json_ld'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
        @endif
    </x-inertia::head>
</head>

<body class="font-sans antialiased">
    <!-- Google Tag Manager (noscript) -->
    <noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-T83R2HVS" height="0" width="0"
            style="display:none;visibility:hidden"></iframe></noscript>
    <!-- End Google Tag Manager (noscript) -->
    <x-inertia::app />

    {{-- Register Service Worker for PWA --}}
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('/sw.js')
                    .then((reg) => {
                        console.log('PWA ServiceWorker registered successfully:', reg.scope);
                    })
                    .catch((err) => {
                        console.warn('PWA ServiceWorker registration failed:', err);
                    });
            });
        }
    </script>
</body>

</html>
