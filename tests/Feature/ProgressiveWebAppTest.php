<?php

namespace Tests\Feature;

use Tests\TestCase;

class ProgressiveWebAppTest extends TestCase
{
    public function test_manifest_declares_installable_app_and_shipped_icons(): void
    {
        $manifest = json_decode(
            file_get_contents(public_path('manifest.webmanifest')),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        $this->assertSame('UiTM Event Calendar', $manifest['name']);
        $this->assertSame('UEC', $manifest['short_name']);
        $this->assertSame('/', $manifest['id']);
        $this->assertSame('/', $manifest['start_url']);
        $this->assertSame('/', $manifest['scope']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('#C4F044', $manifest['theme_color']);

        foreach ($manifest['icons'] as $icon) {
            $iconPath = public_path(ltrim($icon['src'], '/'));

            $this->assertFileExists($iconPath);
            $dimensions = getimagesize($iconPath);
            $this->assertSame($icon['sizes'], $dimensions[0].'x'.$dimensions[1]);
            $this->assertSame('image/png', $dimensions['mime']);
        }

        $this->assertFileExists(public_path('icons/apple-touch-icon.png'));
        $this->assertFileExists(public_path('offline.html'));
        $this->assertFileExists(public_path('service-worker.js'));
    }

    public function test_shared_layout_links_the_manifest_and_exposes_a_graceful_install_entry(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('rel="manifest"', false)
            ->assertSee('icons/apple-touch-icon.png', false)
            ->assertSee('data-pwa-install', false)
            ->assertSee('uecPwaInstallHelp', false);

        $applicationScript = file_get_contents(resource_path('js/uec.js'));

        $this->assertStringContainsString("navigator.serviceWorker.register('/service-worker.js'", $applicationScript);
        $this->assertStringContainsString("window.addEventListener('beforeinstallprompt'", $applicationScript);
        $this->assertStringContainsString("window.addEventListener('appinstalled'", $applicationScript);
        $this->assertStringContainsString('In Safari, tap Share', $applicationScript);
    }

    public function test_service_worker_uses_a_positive_same_origin_static_allowlist(): void
    {
        $serviceWorker = file_get_contents(public_path('service-worker.js'));

        $this->assertStringContainsString('const EXACT_STATIC_PATHS = new Set([', $serviceWorker);
        $this->assertStringContainsString('const VERSIONED_VITE_ASSET =', $serviceWorker);
        $this->assertStringContainsString("if (request.method !== 'GET')", $serviceWorker);
        $this->assertStringContainsString('url.origin !== self.location.origin', $serviceWorker);
        $this->assertStringContainsString("request.mode === 'navigate'", $serviceWorker);
        $this->assertStringContainsString('no-store', $serviceWorker);
        $this->assertStringContainsString("['*', 'cookie', 'authorization']", $serviceWorker);
        $this->assertStringContainsString("request.headers.has('authorization')", $serviceWorker);
        $this->assertStringNotContainsString("'/reports'", $serviceWorker);
        $this->assertStringNotContainsString("'/tickets'", $serviceWorker);
        $this->assertStringContainsString('cacheName.startsWith(CACHE_PREFIX)', $serviceWorker);
    }
}
