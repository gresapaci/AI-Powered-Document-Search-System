<?php

namespace Tests\Feature;

use App\Mail\WorkspaceInvitationMail;
use Tests\TestCase;

class BrandingTest extends TestCase
{
    public function test_all_logo_and_favicon_assets_exist_and_are_valid_images(): void
    {
        $expected = [
            'images/documind-logo.png' => [1254, 1254],
            'favicon-16x16.png' => [16, 16],
            'favicon-32x32.png' => [32, 32],
            'favicon-48x48.png' => [48, 48],
            'apple-touch-icon.png' => [180, 180],
            'android-chrome-192x192.png' => [192, 192],
            'android-chrome-512x512.png' => [512, 512],
        ];

        foreach ($expected as $file => [$w, $h]) {
            $info = getimagesize(public_path($file));
            $this->assertSame([$w, $h], [$info[0], $info[1]], $file);
            $this->assertSame('image/png', $info['mime'], $file);
        }

        $this->assertFileExists(public_path('favicon.ico'));
        $this->assertSame("\x00\x00\x01\x00", substr(file_get_contents(public_path('favicon.ico')), 0, 4));
    }

    public function test_pages_link_the_favicon_and_use_correct_titles(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('/favicon-32x32.png', false)
            ->assertSee('/apple-touch-icon.png', false)
            ->assertSee('<title>DocuMind AI — Intelligent Document Search</title>', false)
            ->assertDontSee('<title>Laravel', false);

        $this->get('/login')->assertOk()
            ->assertSee('/favicon.ico', false)
            ->assertSee('<title>DocuMind AI — Intelligent Document Search</title>', false);
    }

    public function test_landing_links_to_existing_auth_pages_and_github(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('href="/login"', false)
            ->assertSee('href="/register"', false)
            ->assertSee('https://github.com/gresapaci/AI-Powered-Document-Search-System', false)
            ->assertSee('id="features"', false)
            ->assertSee('id="how-it-works"', false)
            ->assertSee('id="feedback"', false)
            ->assertDontSee('Pricing', false)
            ->assertDontSee('Continue with Google', false);
    }

    public function test_invitation_email_uses_the_logo_over_the_public_app_url(): void
    {
        config(['app.url' => 'https://documind.example.org']);

        $html = (new WorkspaceInvitationMail('Ada', 'Acme', 'member', 'https://documind.example.org/dashboard#invite=abc', 'abc'))->render();

        $this->assertStringContainsString('src="https://documind.example.org/images/documind-logo-email.png"', $html);
        $this->assertStringContainsString('https://documind.example.org/dashboard#invite=abc', $html);
        $this->assertFileExists(public_path('images/documind-logo-email.png'));
    }
}
