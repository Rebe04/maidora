{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
    <channel>
        <title>{{ $seo['title'] }}</title>
        <link>{{ url('/blog') }}</link>
        <description>{{ $seo['description'] }}</description>
        <language>en-au</language>
        <atom:link href="{{ url('/blog/feed.xml') }}" rel="self" type="application/rss+xml" />
        @if ($posts->isNotEmpty())
            <lastBuildDate>{{ $posts->first()->published_at->toRssString() }}</lastBuildDate>
        @endif
        @foreach ($posts as $post)
            <item>
                <title>{{ $post->title }}</title>
                <link>{{ url($post->path()) }}</link>
                <guid isPermaLink="true">{{ url($post->path()) }}</guid>
                <pubDate>{{ $post->published_at->toRssString() }}</pubDate>
                @if ($post->category)
                    <category>{{ $post->category->name }}</category>
                @endif
                <description>{{ $post->excerpt ?: \Illuminate\Support\Str::limit(\App\Support\RichText::plainText($post->body), 300) }}</description>
            </item>
        @endforeach
    </channel>
</rss>
