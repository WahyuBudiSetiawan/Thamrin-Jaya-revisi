<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\SectionItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModernWebGuidanceMarkupTest extends TestCase
{
    use RefreshDatabase;

    public function test_holding_and_subsidiary_pages_render_modern_popover_dialog_priority_and_deferred_markup(): void
    {
        $this->seed();

        $homeHtml = $this->get('/')->assertOk()
            ->assertSee('fetchpriority="high"', false)
            ->assertSee('fetchpriority="low"', false)
            ->assertSee('class="tj-footer"', false)
            ->assertSee('class="tj-logo"', false)
            ->assertSee('images/logo.webp', false)
            ->assertDontSee('tj-cmyk', false)
            ->assertSee('class="tj-footer__brand-copy"', false)
            ->assertSee('Menghubungkan keahlian. Menciptakan peluang bersama.')
            ->assertSee('aria-label="Navigasi footer"', false)
            ->assertSee('aria-label="Unit usaha"', false)
            ->assertSee('class="tj-footer__contacts"', false)
            ->assertSee('href="tel:+6282131464648"', false)
            ->getContent();
        $this->assertSame(1, substr_count($homeHtml, 'fetchpriority="high"'));

        $this->get(route('group.showcase', 'cigarette-material'))->assertOk()
            ->assertSee('class="tj-footer"', false)
            ->assertSee('images/logo.webp', false)
            ->assertSee('Unit Usaha');

        $globalindo = Company::where('slug', 'globalindo')->firstOrFail();
        $hero = $globalindo->site->pages()->where('slug', 'home')->firstOrFail()
            ->sections()->where('key', 'hero')->firstOrFail();
        SectionItem::factory()->for($hero, 'section')->create(['title' => 'Slide kedua', 'sort_order' => 2]);

        $response = $this->get(route('company.show', 'globalindo'))->assertOk()
            ->assertSee('id="wa-panel" role="dialog" aria-label="Hubungi via WhatsApp" popover="auto"', false)
            ->assertSee('popovertarget="wa-panel" popovertargetaction="hide"', false)
            ->assertSee('popovertarget="wa-panel" data-wa-toggle', false)
            ->assertDontSee('class="wa-panel" id="wa-panel" role="dialog" aria-label="Hubungi via WhatsApp" hidden', false)
            ->assertSee('closedby="any"', false)
            ->assertSee('autocomplete="name"', false)
            ->assertSee('autocomplete="email"', false)
            ->assertSee('autocomplete="tel"', false)
            ->assertSee('class="field-client-error"', false)
            ->assertSee('class="cms-cluster cms-cluster-home"  id="cluster-home"', false)
            ->assertSee('class="cms-cluster cms-cluster-about-us cms-deferred"', false)
            ->assertSee('class="tj-footer"', false)
            ->assertSee('class="tj-logo"', false)
            ->assertSee('class="tj-footer__brand-copy"', false)
            ->assertDontSee('tj-cmyk', false)
            ->assertSee('fetchpriority="high"', false)
            ->assertSee('fetchpriority="low"', false);

        $multipack = Company::where('slug', 'multipack')->firstOrFail();
        $multipack->site->update(['logo_path' => 'images/multipack-light.webp']);
        $this->get(route('company.show', 'multipack'))->assertOk()
            ->assertSee('images/multipack-light.webp', false)
            ->assertSee('images/multipack.webp', false);

        $html = $response->getContent();
        preg_match_all('/\bid="([^"]+)"/', $html, $ids);
        $this->assertSame($ids[1], array_values(array_unique($ids[1])));
        $this->assertLessThanOrEqual(2, substr_count($html, 'fetchpriority="high"'));
    }

    public function test_server_validation_errors_mark_fields_with_aria_invalid(): void
    {
        $this->seed();

        $this->from(route('company.show', 'globalindo'))
            ->followingRedirects()
            ->post(route('company.inquiry', 'globalindo'), ['email' => 'not-an-email'])
            ->assertOk()
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('class="field-error"', false);
    }
}
