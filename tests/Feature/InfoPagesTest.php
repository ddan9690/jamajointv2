<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InfoPagesTest extends TestCase
{
    public function test_public_info_pages_render_for_guests(): void
    {
        $this->get('/about')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Info/About'));

        $this->get('/faq')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Info/Faq'));

        $this->get('/privacy-policy')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Info/PrivacyPolicy'));

        $this->get('/terms')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Info/Terms'));

        $sitemap = $this->get('/sitemap.xml');
        $sitemap->assertOk();
        $this->assertStringContainsString('application/xml', (string) $sitemap->headers->get('content-type'));
        $this->assertStringContainsString('/about', $sitemap->getContent());
        $this->assertStringContainsString('/faq', $sitemap->getContent());
    }
}
