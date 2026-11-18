<?php

namespace App\Http\Controllers;

use App\Content\BlogPage;
use App\Content\BlogRepository;
use App\Content\PageRepository;
use Illuminate\Http\Response;

/** RSS 2.0 feed of the newest live posts (`/blog/feed.xml`). */
class BlogFeedController extends Controller
{
    public function __invoke(BlogRepository $blog, PageRepository $pages): Response
    {
        abort_if($pages->isHidden(BlogPage::KEY), 404);

        return response()
            ->view('feed.blog', ['posts' => $blog->feed(), 'seo' => $pages->seo(BlogPage::KEY)])
            ->header('Content-Type', 'application/rss+xml; charset=UTF-8');
    }
}
