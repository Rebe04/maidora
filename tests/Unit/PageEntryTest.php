<?php

namespace Tests\Unit;

use App\Support\PageEntry;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

class PageEntryTest extends TestCase
{
    private string $manifest;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manifest = tempnam(sys_get_temp_dir(), 'manifest');
        file_put_contents($this->manifest, json_encode([
            'resources/css/app.css' => ['file' => 'assets/app.css', 'src' => 'resources/css/app.css', 'isEntry' => true],
            'resources/js/app.tsx' => ['file' => 'assets/app.js', 'src' => 'resources/js/app.tsx', 'isEntry' => true, 'css' => ['assets/app.css']],
            'resources/js/pages/home.tsx' => ['file' => 'assets/home.js', 'src' => 'resources/js/pages/home.tsx', 'isDynamicEntry' => true],
            '_edit-abc.js' => ['file' => 'assets/edit-abc.js', 'isDynamicEntry' => true],
        ]));
        PageEntry::useManifest($this->manifest);
        // The real Vite, away from a dev server's `public/hot` (which would switch it to hot mode).
        $this->withVite();
        Vite::useHotFile(sys_get_temp_dir().'/maidora-no-hot');
    }

    protected function tearDown(): void
    {
        PageEntry::useManifest(null);
        @unlink($this->manifest);

        parent::tearDown();
    }

    public function test_a_page_in_the_manifest_is_preloaded_with_the_app(): void
    {
        $this->assertSame(['resources/css/app.css', 'resources/js/app.tsx', 'resources/js/pages/home.tsx'], PageEntry::for('home'));
    }

    public function test_a_page_without_its_own_manifest_key_falls_back_to_the_app_only(): void
    {
        $this->assertSame(['resources/css/app.css', 'resources/js/app.tsx'], PageEntry::for('admin/pages/edit'));
    }

    public function test_the_build_links_the_stylesheet_once(): void
    {
        $public = sys_get_temp_dir().'/maidora-public-'.uniqid();
        mkdir($public.'/build', recursive: true);
        copy($this->manifest, $public.'/build/manifest.json');
        $this->app->usePublicPath($public);

        try {
            $html = (string) Vite::getFacadeRoot()(PageEntry::for('home'));
        } finally {
            @unlink($public.'/build/manifest.json');
            @rmdir($public.'/build');
            @rmdir($public);
        }

        $this->assertSame(1, preg_match_all('#rel="stylesheet" href="[^"]*/build/assets/app\.css"#', $html));
    }
}
