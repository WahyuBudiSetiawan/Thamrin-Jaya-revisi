<?php

namespace Tests\Feature;

use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SyncCompanyProfilesTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_command_updates_five_profiles_and_adds_drive_galleries_to_matching_companies(): void
    {
        $this->seed();
        $globalindoBefore = Company::where('slug', 'globalindo')->firstOrFail()->getAttributes();

        $this->artisan('cms:sync-company-profiles', ['--dry-run' => true])->assertSuccessful();
        $this->assertTrue(Company::where('slug', 'maxtech')->firstOrFail()->is_demo);

        $this->artisan('cms:sync-company-profiles')->assertSuccessful();
        $this->artisan('cms:sync-company-profiles')->assertSuccessful();

        $globalindoExpected = $globalindoBefore;
        $globalindoExpected['banner_path'] ??= 'images/drive-globalindo-product-01.webp';
        $globalindoExpected['gateway_image_path'] ??= 'images/globalindo-building.webp';
        $globalindo = Company::where('slug', 'globalindo')->firstOrFail();
        $globalindoExpected['updated_at'] = $globalindo->updated_at->toDateTimeString();
        $this->assertSame($globalindoExpected, $globalindo->getAttributes());
        $this->assertSame(
            4,
            $globalindo->site->pages()->where('slug', 'services')->firstOrFail()
                ->sections()->where('key', 'drive-assets-gallery')->firstOrFail()
                ->items()->active()->count(),
        );
        $this->get('/')->assertOk()->assertSee($globalindoExpected['gateway_image_path'], false);

        $maxtech = Company::where('slug', 'maxtech')->firstOrFail();
        $this->assertFalse($maxtech->is_demo);
        $this->assertSame('PT Maxtech Solution Indonesia', $maxtech->name);
        $this->assertSame('6281230169949', $maxtech->whatsapp);
        $this->assertSame('ptmaxtechsolutionindonesia@gmail.com', $maxtech->email);
        $this->assertNull($maxtech->map_query);
        $this->assertSame(3, $maxtech->products()->active()->count());
        $this->assertFalse($maxtech->products()->where('name', 'Layanan Jasa Service & Sparepart')->exists());
        $this->assertTrue($maxtech->services()->where('services.slug', 'machine-service-spare-parts')->exists());
        $this->assertSame('images/drive-maxtech-plant-01.webp', $maxtech->services()->where('services.slug', 'machine-service-spare-parts')->firstOrFail()->image_path);
        $this->assertSame(0, $maxtech->processSteps()->active()->count());
        $this->assertSame('images/maxtech-company-building.webp', $maxtech->gateway_image_path);
        $maxtechPage = $maxtech->site->pages()->where('slug', 'services')->firstOrFail();
        $this->assertSame(6, $maxtechPage->sections()->where('key', 'drive-assets-gallery')
            ->firstOrFail()->items()->active()->count());
        $this->get(route('company.show', 'maxtech'))
            ->assertSee('images/drive-maxtech-machine-hlp.webp', false)
            ->assertSee('images/drive-maxtech-plant-02.webp', false)
            ->assertSee('Service & Spare Part Mesin');

        $multipack = Company::where('slug', 'multipack')->firstOrFail();
        $this->assertFalse($multipack->is_demo);
        $this->assertSame('images/multipack-building.jpg', $multipack->banner_path);
        $this->assertSame('(0343) 4503300', $multipack->phone);
        $this->assertSame('6282230436554', $multipack->whatsapp);
        $this->assertSame('-7.5925994,112.7682586', $multipack->map_query);
        $this->assertSame('https://www.instagram.com/multipack_thamrinjaya/', $multipack->site->social_links['instagram'] ?? null);
        $this->assertSame(5, $multipack->products()->active()->count());
        $this->assertSame(5, $multipack->processSteps()->active()->count());

        $sinarJaya = Company::where('slug', 'sinar-jaya')->firstOrFail();
        $this->assertNull($sinarJaya->phone);
        $this->assertSame('6281357893685', $sinarJaya->whatsapp);
        $this->assertSame(10, $sinarJaya->products()->active()->count());
        $this->assertSame(6, $sinarJaya->pillars()->active()->count());
        $presentation = $sinarJaya->site->pages()->where('slug', 'services')->firstOrFail()
            ->sections()->where('key', 'company-presentation-video')->firstOrFail();
        $this->assertSame('video', $presentation->type);
        $this->assertSame('videos/sinar-jaya-company-presentation.mp4', $presentation->body);
        if (is_file(public_path($presentation->body))) {
            $this->get(route('company.show', 'sinar-jaya'))
                ->assertSee('class="cms-video-player"', false)
                ->assertSee('data-video-stage', false)
                ->assertSee('data-video-play', false)
                ->assertSee('Putar video profil perusahaan')
                ->assertSee('loading="lazy"', false)
                ->assertSee('sinar-jaya-company-presentation.mp4', false);
        }

        $topPrinting = Company::where('slug', 'top-printing')->firstOrFail();
        $this->assertSame('Top Printing Jaya', $topPrinting->name);
        $this->assertSame('https://www.tiktok.com/@topprintingjaya.id', $topPrinting->site->social_links['tiktok'] ?? null);
        $this->assertSame(8, $topPrinting->products()->active()->count());
        $hte = Company::where('slug', 'hte-rotopack')->firstOrFail();
        $this->assertSame('images/hte-company-building.webp', $hte->gateway_image_path);
        $this->assertSame(2, $hte->products()->active()->count());
        $this->assertFalse($hte->products()->where('name', 'Jasa Die Cutting & Embossing')->exists());
        $this->assertTrue($hte->services()->where('services.slug', 'die-cutting-embossing')->exists());
        $this->get(route('company.show', 'hte-rotopack'))
            ->assertSee('Jasa Die Cutting & Embossing')
            ->assertSee('Galeri Produk')
            ->assertSee('images/products/hte/IMG_4911-edit.webp', false)
            ->assertSee('images/products/hte/IMG_4912-edit.webp', false)
            ->assertSee('images/products/hte/IMG_4924-edit.webp', false)
            ->assertDontSee('images/products/hte/IMG_4905-edit.webp', false);

        $this->get(route('company.show', 'globalindo'))
            ->assertSee('Galeri Produk')
            ->assertSee('images/products/globalindo/02-utama-IMG_4577-edit.webp', false)
            ->assertSee('images/products/globalindo/55-utama-IMG_4598-edit.webp', false)
            ->assertSee('Lihat 71 foto produk lainnya');

        foreach (['maxtech', 'hte-rotopack', 'multipack', 'sinar-jaya', 'top-printing'] as $slug) {
            $company = Company::where('slug', $slug)->firstOrFail();
            $this->get(route('company.show', $slug))
                ->assertOk()
                ->assertSee($company->name)
                ->assertSee($company->email)
                ->assertDontSee('Konten contoh');
        }

        $this->get(route('company.show', 'multipack'))
            ->assertSee('400.000')
            ->assertSee('PT. Guntner Indonesia')
            ->assertSee('https://www.instagram.com/multipack_thamrinjaya/', false);
    }
}
