<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        @if (request()->is('/'))
            {{-- Brand intro (E5): a teal cover from the very first paint on the session's first visit; BrandIntro takes over. --}}
            {{-- If the app never takes over, the class still goes at 4 s (it also holds the hero entrance). --}}
            <script>try{if(!sessionStorage.getItem('maidora:intro')&&!matchMedia('(prefers-reduced-motion: reduce)').matches){document.documentElement.classList.add('intro-pending');setTimeout(function(){document.documentElement.classList.remove('intro-pending')},4000)}}catch(e){}</script>
            <style>html.intro-pending body::after{content:'';position:fixed;inset:0;z-index:200;background:#1f7a6c;animation:intro-failsafe 0s 4s forwards}@keyframes intro-failsafe{to{visibility:hidden}}</style>
        @endif

        {{-- With SSR running, the rendered page provides <title> and the description itself. --}}
        @inertiaHead

        @if (empty($__inertiaSsrResponse))
            <title inertia>{{ $meta['title'] ?? config('app.name', 'Laravel') }}</title>
            @isset($meta)
                <meta name="description" content="{{ $meta['description'] }}" inertia="description">
            @endisset
        @endif

        @isset($meta)
            <link rel="canonical" href="{{ url()->current() }}">
            <meta property="og:type" content="{{ $meta['type'] ?? 'website' }}">
            @if (! empty($meta['published']))
                <meta property="article:published_time" content="{{ $meta['published'] }}">
            @endif
            @if (! empty($meta['feed']))
                <link rel="alternate" type="application/rss+xml" title="Maidora Blog" href="{{ url('/blog/feed.xml') }}">
            @endif
            <meta property="og:site_name" content="Maidora Cleaning Services">
            <meta property="og:locale" content="en_AU">
            <meta property="og:title" content="{{ $meta['title'] }}">
            <meta property="og:description" content="{{ $meta['description'] }}">
            <meta property="og:url" content="{{ url()->current() }}">
            @if (! empty($meta['image']))
                <meta property="og:image" content="{{ $meta['image'] }}">
                <meta name="twitter:card" content="summary_large_image">
            @endif
            @if (! empty($meta['noindex']))
                <meta name="robots" content="noindex, nofollow">
            @endif
            @foreach ($meta['schema'] ?? [] as $schema)
                <script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
            @endforeach
        @endisset

        <meta name="theme-color" content="#1F7A6C">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="icon" href="/favicon.ico" sizes="any">

        @routes
        @viteReactRefresh
        @vite(\App\Support\PageEntry::for($page['component']))
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
