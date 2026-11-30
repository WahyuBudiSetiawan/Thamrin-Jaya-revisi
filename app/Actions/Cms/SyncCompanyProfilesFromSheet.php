<?php

namespace App\Actions\Cms;

use App\Models\Company;
use App\Models\Page;
use App\Models\PageSection;
use App\Models\Pillar;
use App\Models\ProcessStep;
use App\Models\Product;
use App\Models\SectionItem;
use App\Models\Service;
use App\Models\Site;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class SyncCompanyProfilesFromSheet
{
    /**
     * Synchronize verified company profile data collected from the Google Form spreadsheet.
     *
     * @return list<array{slug: string, name: string, products: int, pillars: int, process_steps: int, clients: int, capacity: int}>
     */
    public function sync(bool $dryRun = false): array
    {
        $summary = [];

        foreach ($this->profiles() as $slug => $payload) {
            $company = Company::with('site')->where('slug', $slug)->first();
            if (! $company) {
                continue;
            }

            $this->validatePayload($payload);

            $summary[] = [
                'slug' => $slug,
                'name' => $payload['company']['name'],
                'products' => count($payload['products']),
                'pillars' => count($payload['pillars']),
                'process_steps' => count($payload['process_steps']),
                'clients' => count($payload['clients']),
                'capacity' => count($payload['capacity']),
            ];

            if ($dryRun) {
                continue;
            }

            $this->persistCompany($company, $payload);
        }

        if (! $dryRun) {
            $this->syncSinarJayaPresentation();
            $this->syncDriveAssetGalleries();
            $this->syncCertifications();
        }

        return $summary;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function validatePayload(array $payload): void
    {
        Validator::make($payload['company'], [
            'name' => ['required', 'string', 'max:255'],
            'short_name' => ['required', 'string', 'max:80'],
            'sector' => ['required', 'string', 'max:120'],
            'tagline' => ['required', 'string', 'max:200'],
            'summary' => ['required', 'string', 'max:600'],
            'about' => ['nullable', 'string', 'max:10000'],
            'history' => ['nullable', 'string', 'max:5000'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'regex:/^[+0-9() .-]+$/', 'max:40'],
            'whatsapp' => ['nullable', 'regex:/^[1-9][0-9]{7,14}$/'],
            'address' => ['nullable', 'string', 'max:1000'],
            'map_query' => ['nullable', 'string', 'max:255'],
            'is_demo' => ['required', 'boolean'],
        ])->validate();

        Validator::make($payload['site'], [
            'name' => ['required', 'string', 'max:255'],
            'logo_alt' => ['nullable', 'string', 'max:255'],
            'footer_description' => ['nullable', 'string', 'max:2000'],
            'copyright_text' => ['nullable', 'string', 'max:255'],
            'seo_title' => ['nullable', 'string', 'max:255'],
            'seo_description' => ['nullable', 'string', 'max:500'],
            'social_links' => ['nullable', 'array:instagram,facebook,linkedin,youtube,tiktok,website'],
            'social_links.*' => ['nullable', 'url:http,https', 'max:2048'],
        ])->validate();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function persistCompany(Company $company, array $payload): void
    {
        DB::transaction(function () use ($company, $payload): void {
            $attributes = $payload['company'];
            $bannerAsset = $payload['banner_asset'] ?? null;
            if (! $company->banner_path && $this->isValidBundledAsset($bannerAsset)) {
                $attributes['banner_path'] = $bannerAsset;
            }
            $aboutAsset = $payload['about_asset'] ?? null;
            if (! $company->about_image_path && $this->isValidBundledAsset($aboutAsset)) {
                $attributes['about_image_path'] = $aboutAsset;
            }

            $company->update($attributes);
            $this->syncSiteAndRelations($company, $payload);

            $site = $company->site()->first();
            if ($site) {
                $this->syncMediaBackedSectionItems($site, $payload['clients']);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function syncSiteAndRelations(Company $company, array $payload): void
    {
        $this->syncProducts($company, $payload['products']);
        $this->syncServices($company, $payload['services'] ?? []);
        $this->syncPillars($company, $payload['pillars']);
        $this->syncProcessSteps($company, $payload['process_steps']);

        $site = $company->site()->first();
        if (! $site) {
            return;
        }

        $siteAttributes = $payload['site'];
        if (($site->social_links ?? null) !== null && $siteAttributes['social_links'] === null) {
            unset($siteAttributes['social_links']);
        }
        $site->update($siteAttributes);

        $this->syncHeroSlide($site, $company);
        $this->syncVisionMission($site, $payload['vision_mission']);
        $this->syncItemsSection($site, 'home', 'capacity', $payload['capacity']);
        $this->syncItemsSection($site, 'home', 'clients', $payload['clients'], skipImageSave: true);
    }

    /**
     * @param  list<array{name: string, category: string, description: string, specifications: string}>  $items
     */
    private function syncProducts(Company $company, array $items): void
    {
        $names = [];
        foreach (array_values($items) as $index => $item) {
            $names[] = $item['name'];
            $existing = Product::where('company_id', $company->id)->where('name', $item['name'])->first();
            if ($existing) {
                $existing->update([
                    'category' => $item['category'],
                    'description' => $item['description'],
                    'specifications' => $item['specifications'],
                    'sort_order' => $index + 1,
                    'is_active' => true,
                ]);
            } else {
                $company->products()->create([
                    'name' => $item['name'],
                    'category' => $item['category'],
                    'description' => $item['description'],
                    'specifications' => $item['specifications'],
                    'sort_order' => $index + 1,
                    'is_active' => true,
                ]);
            }
        }

        foreach (Product::where('company_id', $company->id)->whereNotIn('name', $names)->get() as $stale) {
            if ($stale->image_path === null) {
                $stale->delete();
            } else {
                $stale->update(['is_active' => false]);
            }
        }
    }

    /**
     * @param  list<array{slug: string, name: string, description: string, image_asset?: string}>  $items
     */
    private function syncServices(Company $company, array $items): void
    {
        foreach (array_values($items) as $index => $item) {
            $service = Service::firstOrNew(['slug' => $item['slug']]);
            $attributes = [
                'name' => $item['name'],
                'description' => $item['description'],
                'sort_order' => $index + 1,
                'is_active' => true,
            ];
            $imageAsset = $item['image_asset'] ?? null;
            if ($this->isValidBundledAsset($imageAsset) && ! $service->image_path) {
                $attributes['image_path'] = $imageAsset;
            }
            $service->fill($attributes)->save();

            $pivot = DB::table('company_service')
                ->where('company_id', $company->id)
                ->where('service_id', $service->id)
                ->value('sort_order');
            $sortOrder = $pivot ?? ((int) DB::table('company_service')->where('company_id', $company->id)->max('sort_order') + 1);
            $company->services()->syncWithoutDetaching([$service->id => ['sort_order' => $sortOrder]]);
        }
    }

    /**
     * @param  list<array{title: string, description: string}>  $items
     */
    private function syncPillars(Company $company, array $items): void
    {
        $titles = [];
        foreach (array_values($items) as $index => $item) {
            $titles[] = $item['title'];
            Pillar::updateOrCreate(
                ['company_id' => $company->id, 'title' => $item['title']],
                ['description' => $item['description'], 'sort_order' => $index + 1, 'is_active' => true]
            );
        }

        Pillar::where('company_id', $company->id)->whereNotIn('title', $titles)->delete();
    }

    /**
     * @param  list<array{title: string, description: string}>  $items
     */
    private function syncProcessSteps(Company $company, array $items): void
    {
        $titles = [];
        foreach (array_values($items) as $index => $item) {
            $titles[] = $item['title'];
            $existing = ProcessStep::where('company_id', $company->id)->where('title', $item['title'])->first();
            if ($existing) {
                $existing->update([
                    'description' => $item['description'],
                    'sort_order' => $index + 1,
                    'is_active' => true,
                ]);
            } else {
                $company->processSteps()->create([
                    'title' => $item['title'],
                    'description' => $item['description'],
                    'sort_order' => $index + 1,
                    'is_active' => true,
                ]);
            }
        }

        foreach (ProcessStep::where('company_id', $company->id)->whereNotIn('title', $titles)->get() as $stale) {
            if ($stale->image_path === null) {
                $stale->delete();
            } else {
                $stale->update(['is_active' => false]);
            }
        }
    }

    private function syncHeroSlide(Site $site, Company $company): void
    {
        $section = $this->findSection($site, 'home', 'hero');
        if (! $section) {
            return;
        }

        $slide = $section->items()->where('key', 'primary-slide')->first();
        if (! $slide) {
            return;
        }

        $updates = [
            'title' => $company->tagline,
            'body' => $company->summary,
        ];
        if ($company->banner_path && ! $slide->image_path && MediaManager::url($company->banner_path)) {
            $updates['image_path'] = $company->banner_path;
            $updates['image_alt'] = $company->name;
        }
        $slide->update($updates);
    }

    /**
     * @param  array{vision: array{title: string, body: string}, mission: array{title: string, body: string}}|null  $visionMission
     */
    private function syncVisionMission(Site $site, ?array $visionMission): void
    {
        $page = $site->pages()->where('slug', 'about-us')->first();
        $section = $page?->sections()->where('key', 'vision-mission')->first();
        if (! $page || ! $section || ! $visionMission) {
            return;
        }

        $section->update(['is_active' => true]);
        foreach (['vision' => 1, 'mission' => 2] as $key => $order) {
            SectionItem::updateOrCreate(
                ['page_section_id' => $section->id, 'key' => $key],
                [
                    'title' => $visionMission[$key]['title'],
                    'body' => $visionMission[$key]['body'],
                    'sort_order' => $order,
                    'is_active' => true,
                ]
            );
        }

        $site->menus()->where('key', 'header')->first()?->items()
            ->where('page_id', $page->id)
            ->where('anchor', 'vision-mission')
            ->update(['is_active' => true]);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function syncItemsSection(Site $site, string $pageSlug, string $sectionKey, array $items, bool $skipImageSave = false): void
    {
        $section = $this->findSection($site, $pageSlug, $sectionKey);
        if (! $section) {
            return;
        }

        if ($items === []) {
            $section->update(['is_active' => false]);

            return;
        }

        $section->update(['is_active' => true]);
        $keys = [];
        foreach (array_values($items) as $index => $item) {
            $keys[] = $item['key'];
            $attributes = [
                'title' => $item['title'],
                'subtitle' => $item['subtitle'] ?? null,
                'body' => $item['body'] ?? null,
                'value' => $item['value'] ?? null,
                'unit' => $item['unit'] ?? null,
                'settings' => $item['settings'] ?? null,
                'sort_order' => $index + 1,
                'is_active' => true,
            ];
            if (! $skipImageSave && isset($item['image_alt'])) {
                $attributes['image_alt'] = $item['image_alt'];
            }

            SectionItem::updateOrCreate(
                ['page_section_id' => $section->id, 'key' => $item['key']],
                $attributes
            );
        }

        foreach (SectionItem::where('page_section_id', $section->id)->whereNotIn('key', $keys)->get() as $stale) {
            if ($stale->image_path === null && $stale->file_path === null) {
                $stale->delete();
            } else {
                $stale->update(['is_active' => false]);
            }
        }
    }

    /**
     * Apply bundled local image assets on section items without overwriting uploaded media.
     *
     * @param  list<array<string, mixed>>  $clients
     */
    private function syncMediaBackedSectionItems(Site $site, array $clients): void
    {
        $section = $this->findSection($site, 'home', 'clients');
        if (! $section || $clients === []) {
            return;
        }

        foreach ($clients as $item) {
            $asset = $item['image_asset'] ?? null;
            if (! $this->isValidBundledAsset($asset)) {
                continue;
            }
            $record = SectionItem::where('page_section_id', $section->id)->where('key', $item['key'])->first();
            if ($record && ! $record->image_path) {
                $record->update([
                    'image_path' => $asset,
                    'image_alt' => $item['image_alt'] ?? $record->title,
                ]);
            }
        }
    }

    private function syncSinarJayaPresentation(): void
    {
        $company = Company::with('site')->where('slug', 'sinar-jaya')->first();
        $page = $company?->site?->pages()->where('slug', 'services')->first();
        if (! $page) {
            return;
        }

        $section = $page->sections()->firstOrNew(['key' => 'company-presentation-video']);
        $section->fill([
            'type' => 'video',
            'variant' => 'default',
            'title' => 'Video Profil CV. Sinar Jaya',
            'subtitle' => 'Kenali perusahaan CV. Sinar Jaya melalui video presentasi.',
            'body' => 'videos/sinar-jaya-company-presentation.mp4',
            'settings' => ['source' => 'manual'],
            'sort_order' => 2,
            'is_active' => true,
        ])->save();
    }

    /**
     * Add the curated Drive photos to each matching company's existing services page.
     *
     * @return array<string, list<array{key: string, title: string, subtitle: string, image_asset: string, image_alt: string}>>
     */
    private function driveAssetGalleries(): array
    {
        return [
            'maxtech' => [
                ['key' => 'drive-machine-hlp', 'title' => 'Mesin HLP', 'subtitle' => 'Mesin', 'image_asset' => 'images/drive-maxtech-machine-hlp.webp', 'image_alt' => 'Mesin HLP untuk pengemasan rokok'],
                ['key' => 'drive-machine-maker', 'title' => 'Mesin pembuat rokok', 'subtitle' => 'Mesin', 'image_asset' => 'images/drive-maxtech-machine-maker.webp', 'image_alt' => 'Mesin pembuat rokok untuk lini produksi'],
                ['key' => 'drive-machine-tax-stamp', 'title' => 'Mesin potong pita cukai', 'subtitle' => 'Mesin', 'image_asset' => 'images/drive-maxtech-machine-tax-stamp.webp', 'image_alt' => 'Mesin pemotong pita cukai'],
                ['key' => 'drive-machine-wrapping', 'title' => 'Mesin wrapping', 'subtitle' => 'Mesin', 'image_asset' => 'images/drive-maxtech-machine-wrapping.webp', 'image_alt' => 'Mesin wrapping untuk pengemasan rokok'],
                ['key' => 'drive-factory-01', 'title' => 'Fasilitas produksi', 'subtitle' => 'Fasilitas', 'image_asset' => 'images/drive-maxtech-plant-01.webp', 'image_alt' => 'Fasilitas dan mesin di area kerja PT Maxtech Solution Indonesia'],
                ['key' => 'drive-factory-02', 'title' => 'Fasilitas produksi', 'subtitle' => 'Fasilitas', 'image_asset' => 'images/drive-maxtech-plant-02.webp', 'image_alt' => 'Fasilitas dan mesin di area kerja PT Maxtech Solution Indonesia'],
            ],            'globalindo' => [
                ['key' => 'drive-product-01', 'title' => 'Contoh produk kemasan', 'subtitle' => 'Produk', 'image_asset' => 'images/drive-globalindo-product-01.webp', 'image_alt' => 'Contoh produk kemasan PT. Globalindo'],
                ['key' => 'drive-product-02', 'title' => 'Contoh produk kemasan', 'subtitle' => 'Produk', 'image_asset' => 'images/drive-globalindo-product-02.webp', 'image_alt' => 'Contoh produk kemasan PT. Globalindo'],
                ['key' => 'drive-product-03', 'title' => 'Contoh produk kemasan', 'subtitle' => 'Produk', 'image_asset' => 'images/drive-globalindo-product-03.webp', 'image_alt' => 'Contoh produk kemasan PT. Globalindo'],
                ['key' => 'drive-product-04', 'title' => 'Contoh produk kemasan', 'subtitle' => 'Produk', 'image_asset' => 'images/drive-globalindo-product-04.webp', 'image_alt' => 'Contoh produk kemasan PT. Globalindo'],
                ['key' => 'drive-product-juta', 'title' => 'Kemasan JUTA', 'subtitle' => 'Produk', 'image_asset' => 'images/products/globalindo/16-utama-IMG_4582-edit.webp', 'image_alt' => 'Kemasan JUTA PT. Globalindo'],
                ['key' => 'drive-product-paracetamol', 'title' => 'Kemasan Paracetamol', 'subtitle' => 'Produk', 'image_asset' => 'images/products/globalindo/33-utama-IMG_4552-edit.webp', 'image_alt' => 'Kemasan Paracetamol PT. Globalindo'],
                ['key' => 'drive-product-oatmeal', 'title' => 'Kemasan OatMeal', 'subtitle' => 'Produk', 'image_asset' => 'images/products/globalindo/49-utama-IMG_4586-edit.webp', 'image_alt' => 'Kemasan OatMeal PT. Globalindo'],
                ['key' => 'drive-product-netuno', 'title' => 'Kemasan NETUNO', 'subtitle' => 'Produk', 'image_asset' => 'images/products/globalindo/54-utama-IMG_4597-edit.webp', 'image_alt' => 'Kemasan NETUNO PT. Globalindo'],
                ['key' => 'drive-product-tuna-saku', 'title' => 'Kemasan Tuna Saku', 'subtitle' => 'Produk', 'image_asset' => 'images/products/globalindo/429-navy3-IMG_0345-edit.webp', 'image_alt' => 'Kemasan Tuna Saku PT. Globalindo'],
                ['key' => 'drive-product-fulhouse', 'title' => 'Kemasan Fulhouse', 'subtitle' => 'Produk', 'image_asset' => 'images/products/globalindo/444-navy3-IMG_0332-edit.webp', 'image_alt' => 'Kemasan Fulhouse PT. Globalindo'],
            ],
            'hte-rotopack' => [
                ['key' => 'drive-machine-01', 'title' => 'Mesin dan proses produksi', 'subtitle' => 'Fasilitas', 'image_asset' => 'images/drive-hte-machine-01.webp', 'image_alt' => 'Mesin produksi PT. HTE Rotopack Indonesia'],
                ['key' => 'drive-machine-02', 'title' => 'Mesin dan proses produksi', 'subtitle' => 'Fasilitas', 'image_asset' => 'images/drive-hte-machine-02.webp', 'image_alt' => 'Mesin produksi PT. HTE Rotopack Indonesia'],
                ['key' => 'drive-product-01', 'title' => 'Contoh kemasan fleksibel', 'subtitle' => 'Produk', 'image_asset' => 'images/drive-hte-product-01.webp', 'image_alt' => 'Contoh kemasan fleksibel PT. HTE Rotopack Indonesia'],
                ['key' => 'drive-product-02', 'title' => 'Contoh kemasan fleksibel', 'subtitle' => 'Produk', 'image_asset' => 'images/drive-hte-product-02.webp', 'image_alt' => 'Contoh kemasan fleksibel PT. HTE Rotopack Indonesia'],
                ['key' => 'drive-product-03', 'title' => 'Contoh kemasan fleksibel', 'subtitle' => 'Produk', 'image_asset' => 'images/drive-hte-product-03.webp', 'image_alt' => 'Contoh kemasan fleksibel PT. HTE Rotopack Indonesia'],
                ['key' => 'drive-product-film-merah', 'title' => 'Gulungan film merah', 'subtitle' => 'Produk', 'image_asset' => 'images/products/hte/IMG_4905-edit.webp', 'image_alt' => 'Gulungan film merah PT. HTE Rotopack Indonesia'],
                ['key' => 'drive-product-dus-palet', 'title' => 'Dus di palet', 'subtitle' => 'Produk', 'image_asset' => 'images/products/hte/IMG_4911-edit.webp', 'image_alt' => 'Dus di palet PT. HTE Rotopack Indonesia'],
                ['key' => 'drive-product-tumpukan-dus', 'title' => 'Tumpukan dus di palet', 'subtitle' => 'Produk', 'image_asset' => 'images/products/hte/IMG_4912-edit.webp', 'image_alt' => 'Tumpukan dus di palet PT. HTE Rotopack Indonesia'],
                ['key' => 'drive-product-gulungan-film', 'title' => 'Gulungan film', 'subtitle' => 'Produk', 'image_asset' => 'images/products/hte/IMG_4924-edit.webp', 'image_alt' => 'Gulungan film PT. HTE Rotopack Indonesia'],
            ],
            'multipack' => [
                ['key' => 'drive-factory-01', 'title' => 'Fasilitas produksi', 'subtitle' => 'Pabrik', 'image_asset' => 'images/drive-multipack-factory-01.webp', 'image_alt' => 'Fasilitas produksi PT. Multipack Thamrin Jaya'],
                ['key' => 'drive-factory-02', 'title' => 'Fasilitas produksi', 'subtitle' => 'Pabrik', 'image_asset' => 'images/drive-multipack-factory-02.webp', 'image_alt' => 'Fasilitas produksi PT. Multipack Thamrin Jaya'],
                ['key' => 'drive-factory-03', 'title' => 'Fasilitas produksi', 'subtitle' => 'Pabrik', 'image_asset' => 'images/drive-multipack-factory-03.webp', 'image_alt' => 'Fasilitas produksi PT. Multipack Thamrin Jaya'],
                ['key' => 'drive-product-01', 'title' => 'Contoh produk karton box', 'subtitle' => 'Produk', 'image_asset' => 'images/drive-multipack-product-01.webp', 'image_alt' => 'Contoh produk karton box PT. Multipack Thamrin Jaya'],
                ['key' => 'drive-product-02', 'title' => 'Contoh produk karton box', 'subtitle' => 'Produk', 'image_asset' => 'images/drive-multipack-product-02.webp', 'image_alt' => 'Contoh produk karton box PT. Multipack Thamrin Jaya'],
                ['key' => 'drive-product-03', 'title' => 'Contoh produk karton box', 'subtitle' => 'Produk', 'image_asset' => 'images/drive-multipack-product-03.webp', 'image_alt' => 'Contoh produk karton box PT. Multipack Thamrin Jaya'],
                ['key' => 'drive-product-04', 'title' => 'Contoh produk karton box', 'subtitle' => 'Produk', 'image_asset' => 'images/drive-multipack-product-04.webp', 'image_alt' => 'Contoh produk karton box PT. Multipack Thamrin Jaya'],
                ['key' => 'drive-product-idul-fitri', 'title' => 'Kardus Idul Fitri', 'subtitle' => 'Produk', 'image_asset' => 'images/products/multipack/322-navy3-IMG_0422-edit.webp', 'image_alt' => 'Kardus Idul Fitri PT. Multipack Thamrin Jaya'],
                ['key' => 'drive-product-octopus', 'title' => 'Kardus Octopus', 'subtitle' => 'Produk', 'image_asset' => 'images/products/multipack/366-navy3-IMG_0417-edit.webp', 'image_alt' => 'Kardus Octopus PT. Multipack Thamrin Jaya'],
                ['key' => 'drive-product-kardus-kuning', 'title' => 'Kardus kuning', 'subtitle' => 'Produk', 'image_asset' => 'images/products/multipack/412-navy3-IMG_0408-edit.webp', 'image_alt' => 'Kardus kuning PT. Multipack Thamrin Jaya'],
            ],
            'top-printing' => [
                ['key' => 'drive-factory-01', 'title' => 'Fasilitas produksi', 'subtitle' => 'Pabrik', 'image_asset' => 'images/drive-topprinting-factory-01.webp', 'image_alt' => 'Fasilitas produksi Top Printing Jaya'],
                ['key' => 'drive-factory-02', 'title' => 'Fasilitas produksi', 'subtitle' => 'Pabrik', 'image_asset' => 'images/drive-topprinting-factory-02.webp', 'image_alt' => 'Fasilitas produksi Top Printing Jaya'],
                ['key' => 'drive-machine-01', 'title' => 'Mesin produksi', 'subtitle' => 'Mesin', 'image_asset' => 'images/drive-topprinting-machine-01.webp', 'image_alt' => 'Mesin produksi Top Printing Jaya'],
                ['key' => 'drive-machine-02', 'title' => 'Mesin produksi', 'subtitle' => 'Mesin', 'image_asset' => 'images/drive-topprinting-machine-02.webp', 'image_alt' => 'Mesin produksi Top Printing Jaya'],
                ['key' => 'drive-product-01', 'title' => 'Contoh hasil cetak dan kemasan', 'subtitle' => 'Produk', 'image_asset' => 'images/drive-topprinting-product-01.webp', 'image_alt' => 'Contoh hasil cetak dan kemasan Top Printing Jaya'],
                ['key' => 'drive-product-02', 'title' => 'Contoh hasil cetak dan kemasan', 'subtitle' => 'Produk', 'image_asset' => 'images/drive-topprinting-product-02.webp', 'image_alt' => 'Contoh hasil cetak dan kemasan Top Printing Jaya'],
                ['key' => 'drive-product-03', 'title' => 'Contoh hasil cetak dan kemasan', 'subtitle' => 'Produk', 'image_asset' => 'images/drive-topprinting-product-03.webp', 'image_alt' => 'Contoh hasil cetak dan kemasan Top Printing Jaya'],
                ['key' => 'drive-product-04', 'title' => 'Contoh hasil cetak dan kemasan', 'subtitle' => 'Produk', 'image_asset' => 'images/drive-topprinting-product-04.webp', 'image_alt' => 'Contoh hasil cetak dan kemasan Top Printing Jaya'],
                ['key' => 'drive-product-idul-fitri', 'title' => 'Kartu Idul Fitri', 'subtitle' => 'Produk', 'image_asset' => 'images/products/top-printing/80-navy-IMG_0476-edit.webp', 'image_alt' => 'Kartu Idul Fitri Top Printing Jaya'],
                ['key' => 'drive-product-clean-mom', 'title' => 'Kemasan Clean Mom', 'subtitle' => 'Produk', 'image_asset' => 'images/products/top-printing/125-navy2-IMG_0483-edit.webp', 'image_alt' => 'Kemasan Clean Mom Top Printing Jaya'],
                ['key' => 'drive-product-wedding-dani-reantika', 'title' => 'Undangan Dani & Reantika', 'subtitle' => 'Produk', 'image_asset' => 'images/products/top-printing/314-navy3-IMG_0463-edit.webp', 'image_alt' => 'Undangan pernikahan Dani dan Reantika Top Printing Jaya'],
                ['key' => 'drive-product-warung-teko', 'title' => 'Kemasan Warung Teko', 'subtitle' => 'Produk', 'image_asset' => 'images/products/top-printing/320-navy3-IMG_0458-edit.webp', 'image_alt' => 'Kemasan Warung Teko Top Printing Jaya'],
                ['key' => 'drive-product-manov', 'title' => 'Kemasan MANOV', 'subtitle' => 'Produk', 'image_asset' => 'images/products/top-printing/330-navy3-IMG_0480-edit.webp', 'image_alt' => 'Kemasan MANOV Top Printing Jaya'],
            ],
        ];
    }

    private function syncDriveAssetGalleries(): void
    {
        $gatewayImageAssets = [
            'globalindo' => 'images/globalindo-building.webp',
            'hte-rotopack' => 'images/hte-company-building.webp',
            'maxtech' => 'images/maxtech-company-building.webp',
        ];
        $bannerAssets = [
            'globalindo' => 'images/drive-globalindo-product-01.webp',
            'maxtech' => 'images/drive-maxtech-machine-hlp.webp',
        ];

        foreach ($this->driveAssetGalleries() as $slug => $items) {
            $company = Company::with('site')->where('slug', $slug)->first();
            if (! $company) {
                continue;
            }

            $gatewayImageAsset = $gatewayImageAssets[$slug] ?? null;
            if (! $company->gateway_image_path && $this->isValidBundledAsset($gatewayImageAsset)) {
                $company->update(['gateway_image_path' => $gatewayImageAsset]);
            }
            $bannerAsset = $bannerAssets[$slug] ?? null;
            if (! $company->banner_path && $this->isValidBundledAsset($bannerAsset)) {
                $company->update(['banner_path' => $bannerAsset]);
            }

            $site = $company->site;
            $page = $site?->pages()->where('slug', 'services')->first();
            if (! $page) {
                continue;
            }

            DB::transaction(function () use ($page, $items): void {
                $section = PageSection::firstOrCreate(
                    ['page_id' => $page->id, 'key' => 'drive-assets-gallery'],
                    [
                        'type' => 'carousel',
                        'variant' => 'default',
                        'title' => 'Galeri Produk & Fasilitas',
                        'subtitle' => 'Pilihan produk, mesin, dan fasilitas produksi',
                        'settings' => ['source' => 'items'],
                        'sort_order' => 3,
                        'is_active' => true,
                    ],
                );

                $section->update([
                    'title' => 'Galeri Produk & Fasilitas',
                    'subtitle' => 'Pilihan produk, mesin, dan fasilitas produksi',
                    'is_active' => true,
                ]);

                $processSection = $page->sections()->where('key', 'process')->first();
                if ($processSection && $processSection->sort_order <= $section->sort_order) {
                    $processSection->update(['sort_order' => $section->sort_order + 1]);
                }

                $keys = [];
                foreach (array_values($items) as $index => $item) {
                    $asset = $item['image_asset'];
                    if (! $this->isValidBundledAsset($asset)) {
                        continue;
                    }

                    $keys[] = $item['key'];
                    $record = SectionItem::firstOrNew([
                        'page_section_id' => $section->id,
                        'key' => $item['key'],
                    ]);
                    $attributes = [
                        'title' => $item['title'],
                        'subtitle' => $item['subtitle'],
                        'image_alt' => $item['image_alt'],
                        'sort_order' => $index + 1,
                        'is_active' => true,
                    ];
                    if (! $record->image_path) {
                        $attributes['image_path'] = $asset;
                    }
                    $record->fill($attributes)->save();
                }

                SectionItem::where('page_section_id', $section->id)
                    ->whereNotIn('key', $keys)
                    ->update(['is_active' => false]);
            });
        }
    }


    /**
     * Activate the Maxtech certifications section and register the verified
     * ISO 22000 + Halal Indonesia logos as a bundled asset.
     */
    private function syncCertifications(): void
    {
        $company = Company::with('site')->where('slug', 'maxtech')->first();
        $page = $company?->site?->pages()->where('slug', 'about-us')->first();
        $section = $page?->sections()->where('key', 'certifications')->first();
        if (! $page || ! $section) {
            return;
        }

        $asset = 'images/certifications/iso-22000-halal.webp';
        if (! $this->isValidBundledAsset($asset)) {
            return;
        }

        $section->update(['is_active' => true]);

        SectionItem::updateOrCreate(
            ['page_section_id' => $section->id, 'key' => 'iso-22000-halal'],
            [
                'title' => 'ISO 22000 & Halal Indonesia',
                'body' => 'Sertifikasi ISO 22000 Food Safety Management System dan Halal Indonesia.',
                'image_path' => $asset,
                'image_alt' => 'Logo sertifikasi ISO 22000 dan Halal Indonesia',
                'sort_order' => 1,
                'is_active' => true,
            ],
        );

        $company->site->menus()->where('key', 'header')->first()?->items()
            ->where('page_id', $page->id)
            ->where('anchor', 'certifications')
            ->update(['is_active' => true]);
    }

    private function isValidBundledAsset(mixed $path): bool
    {
        return is_string($path)
            && preg_match('#^images/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\.(webp|png|jpe?g|svg)$#D', $path) === 1
            && is_file(public_path($path));
    }

    private function findSection(Site $site, string $pageSlug, string $sectionKey): ?PageSection
    {
        /** @var Page|null $page */
        $page = $site->pages()->where('slug', $pageSlug)->first();

        return $page?->sections()->where('key', $sectionKey)->first();
    }

    /**
     * Structured company data mapped from "Form Pengumpulan Data Website Company Profile (Jawaban)".
     *
     * @return array<string, array<string, mixed>>
     */
    private function profiles(): array
    {
        return [
            'maxtech' => [
                'company' => [
                    'name' => 'PT Maxtech Solution Indonesia',
                    'short_name' => 'Maxtech',
                    'sector' => 'Cigarette Machinery',
                    'tagline' => 'Produksi Lebih Cepat, Hasil Lebih Banyak.',
                    'summary' => 'Penyedia, pengembang, dan layanan teknis mesin industri rokok sejak tahun 2023. Solusi mesin yang efisien, presisi, dan berkelanjutan.',
                    'about' => "Maxtech Solution Indonesia adalah perusahaan yang bergerak di bidang penyediaan, pengembangan, dan layanan teknis mesin industri rokok (cigarette machinery) sejak tahun 2023. Kami hadir sebagai mitra terpercaya bagi pelaku industri tembakau yang membutuhkan solusi mesin yang efisien, presisi, dan berkelanjutan.\n\nDengan mesin rokok MK8, HLP, dan Wrapping (made in India dan China), kami mendukung pemilik pabrik rokok melalui mesin yang up to date, pemeriksaan mekanik, layanan jasa servis dan maintenance, serta penyediaan spare part.",
                    'history' => 'Berdiri sejak tahun 2023 di Pagak, Beji, Pasuruan, PT Maxtech Solution Indonesia melayani penyediaan mesin produksi rokok, pemeriksaan mekanik, layanan perawatan (maintenance), dan penyediaan suku cadang bagi pelaku industri rokok.',
                    'email' => 'ptmaxtechsolutionindonesia@gmail.com',
                    'phone' => '0812-3016-9949',
                    'whatsapp' => '6281230169949',
                    'address' => 'Lk. Bakalan RT 001 RW 001, Pagak, Kec. Beji, Pasuruan',
                    'map_query' => null,
                    'is_demo' => false,
                ],
                'site' => [
                    'name' => 'PT Maxtech Solution Indonesia',
                    'logo_alt' => 'Logo PT Maxtech Solution Indonesia',
                    'footer_description' => 'Penyedia, pengembang, dan layanan teknis mesin industri rokok (MK8, HLP, Wrapping) sejak tahun 2023.',
                    'copyright_text' => 'PT Maxtech Solution Indonesia',
                    'seo_title' => 'PT Maxtech Solution Indonesia',
                    'seo_description' => 'Penyedia mesin rokok MK8, HLP, dan Wrapping, layanan jasa service, pemeriksaan mekanik, dan penyediaan spare part sejak 2023.',
                    'social_links' => null,
                ],
                'products' => [
                    [
                        'name' => 'Mesin Maker (MK8)',
                        'category' => 'Mesin Rokok',
                        'description' => 'Mesin pembuat batang rokok MK8 untuk lini produksi yang efisien, presisi, dan berkelanjutan bagi pabrik rokok.',
                        'specifications' => "Kategori: Mesin Rokok\nTeknologi: Mesin made in India dan China\nDukungan: Pemeriksaan mekanik, maintenance, dan spare part",
                    ],
                    [
                        'name' => 'Mesin HLP',
                        'category' => 'Mesin Rokok',
                        'description' => 'Mesin pengemas Hinge Lid Packer (HLP) untuk kebutuhan pengemasan rokok dengan kinerja produksi yang andal.',
                        'specifications' => "Kategori: Mesin Rokok\nTeknologi: Mesin made in India dan China\nDukungan: Pemeriksaan mekanik, maintenance, dan spare part",
                    ],
                    [
                        'name' => 'Mesin Wrapping',
                        'category' => 'Mesin Rokok',
                        'description' => 'Mesin pembungkus kemasan rokok untuk menjaga kerapian serta perlindungan hasil pengemasan pada lini produksi.',
                        'specifications' => "Kategori: Mesin Rokok\nTeknologi: Mesin made in India dan China\nDukungan: Pemeriksaan mekanik, maintenance, dan spare part",
                    ],
                ],
                'services' => [
                    [
                        'slug' => 'machine-service-spare-parts',
                        'name' => 'Service & Spare Part Mesin',
                        'description' => 'Pemeriksaan mekanik, maintenance berkala, dan penyediaan suku cadang untuk mesin industri rokok.',
                        'image_asset' => 'images/drive-maxtech-plant-01.webp',
                    ],
                ],
                'pillars' => [
                    ['title' => 'Mesin Up To Date', 'description' => 'Menyediakan mesin rokok MK8, HLP, dan Wrapping dari India dan China yang disesuaikan dengan kebutuhan lini produksi.'],
                    ['title' => 'Layanan Jasa Service', 'description' => 'Dukungan pemeriksaan mekanik dan perawatan berkala (maintenance) untuk menjaga performa mesin tetap optimal.'],
                    ['title' => 'Penyedia Sparepart', 'description' => 'Menyediakan suku cadang mesin rokok untuk mendukung kelancaran operasional dan kemitraan jangka panjang.'],
                ],
                'process_steps' => [],
                'vision_mission' => [
                    'vision' => ['title' => 'Visi', 'body' => 'Menjadi penyedia solusi teknologi mesin rokok terbaik di Indonesia.'],
                    'mission' => ['title' => 'Misi', 'body' => "Mengembangkan sistem kerja profesional.\nMengutamakan kepuasan klien.\nMenjalin hubungan kemitraan jangka panjang."],
                ],
                'capacity' => [],
                'clients' => [],
            ],
            'hte-rotopack' => [
                'banner_asset' => 'images/drive-hte-machine-02.webp',
                'about_asset' => 'images/drive-hte-machine-01.webp',
                'company' => [
                    'name' => 'PT. HTE Rotopack Indonesia',
                    'short_name' => 'HTE Rotopack',
                    'sector' => 'Flexible Packaging',
                    'tagline' => 'Cetakan Presisi, Tampilan Menginspirasi.',
                    'summary' => 'Perusahaan manufaktur flexible packaging berbahan plastik, aluminium foil, dan kertas dengan teknologi cetak rotogravure presisi tinggi serta standar food grade.',
                    'about' => "PT. HTE Rotopack Indonesia adalah perusahaan manufaktur yang bergerak di bidang flexible packaging (kemasan fleksibel) berbahan dasar plastik, aluminium foil, dan kertas dengan menerapkan teknologi cetak rotogravure printing presisi tinggi. Dengan memadukan teknologi mesin modern, standar kontrol kualitas (Quality Control) yang ketat, serta bahan baku bersertifikasi food grade, PT. HTE Rotopack Indonesia memastikan setiap kemasan tidak hanya tampil menarik secara visual (shelf-appeal), tetapi juga mampu menjaga kualitas, keamanan, dan ketahanan produk di dalamnya secara optimal.\n\nKami melayani pembuatan packaging food grade berkualitas tinggi serta menerima jasa die cutting dan embossing (paper sheet).",
                    'history' => 'Didirikan pada tahun 2024 di Dusun Ledok, Kemirisewu, Kec. Pandaan, Kab. Pasuruan, Jawa Timur, PT. HTE Rotopack Indonesia menghadirkan solusi manufaktur kemasan fleksibel rotogravure berstandar food grade dan GMP.',
                    'email' => 'purchasing.hte@gmail.com',
                    'phone' => '0822-6449-0519',
                    'whatsapp' => '6282264490519',
                    'address' => 'Dusun Ledok RT 003 RW 005, Kemirisewu, Kec. Pandaan, Kab. Pasuruan, Prov. Jawa Timur',
                    'map_query' => '-7.61990306,112.72657034',
                    'is_demo' => false,
                ],
                'site' => [
                    'name' => 'PT. HTE Rotopack Indonesia',
                    'logo_alt' => 'Logo PT. HTE Rotopack Indonesia',
                    'footer_description' => 'Manufaktur flexible packaging rotogravure presisi tinggi berstandar food grade dan GMP.',
                    'copyright_text' => 'PT. HTE Rotopack Indonesia',
                    'seo_title' => 'PT. HTE Rotopack Indonesia',
                    'seo_description' => 'Manufaktur kemasan fleksibel (flexible packaging) rotogravure food grade serta jasa die cutting dan embossing.',
                    'social_links' => null,
                ],
                'products' => [
                    [
                        'name' => 'Packaging Food Grade',
                        'category' => 'Packaging & Kemasan Fleksibel',
                        'description' => 'Produk unggulan kemasan fleksibel berkualitas tinggi yang diproduksi dengan standar higienitas GMP dan bahan bersertifikasi food grade untuk makanan, minuman, dan farmasi.',
                        'specifications' => "Standar: Food Grade & Good Manufacturing Practice (GMP)\nPengujian QC: Seal strength, bond strength, leakage test, solvent residue test",
                    ],
                    [
                        'name' => 'Kemasan Fleksibel & Roll Stock',
                        'category' => 'Packaging & Kemasan Fleksibel',
                        'description' => 'Kemasan fleksibel dalam bentuk roll stock maupun kantong (three-side seal, center seal, standing pouch, dan zipper pouch) dengan struktur barrier khusus.',
                        'specifications' => "Material: PET, OPP, CPP, Nylon, Aluminium Foil, LLDPE, Paper\nTeknologi: Rotogravure printing multi-warna\nFungsi: Perlindungan terhadap oksigen dan kelembapan",
                    ],
                ],
                'services' => [
                    [
                        'slug' => 'die-cutting-embossing',
                        'name' => 'Jasa Die Cutting & Embossing',
                        'description' => 'Layanan die cutting dan embossing pada paper sheet dengan hasil potong dan tekstur yang presisi.',
                        'image_asset' => 'images/drive-hte-machine-01.webp',
                    ],
                ],
                'pillars' => [
                    ['title' => 'Teknologi Cetak Rotogravure Presisi Tinggi', 'description' => 'Menggunakan mesin cetak rotogravure modern multi-warna yang menghasilkan gradasi warna tajam, stabil dari cetakan pertama hingga jutaan lembar, serta detail grafis presisi.'],
                    ['title' => 'Kualitas Produk Berstandar Food Grade & Higienis', 'description' => 'Proses produksi menerapkan standar higienitas Good Manufacturing Practice (GMP), menjamin kemasan aman untuk kontak langsung dengan produk makanan, minuman, dan farmasi.'],
                    ['title' => 'Solusi Kemasan Terintegrasi (End-to-End)', 'description' => 'Layanan terpadu dari konsultasi struktur material, formulasi daya tahan barrier, desain grafis, hingga finishing roll stock dan kantong (three-side seal, center seal, standing pouch, zipper pouch).'],
                    ['title' => 'Fleksibilitas Material & Struktur Barrier Khusus', 'description' => 'Memproses berbagai kombinasi material fleksibel seperti PET, OPP, CPP, Nylon, Alu Foil, LLDPE, dan Paper sesuai tingkat ketahanan produk mitra bisnis.'],
                    ['title' => 'Pengawasan Kualitas Ketat (Quality Assurance)', 'description' => 'Dilengkapi laboratorium QC untuk pengujian kekuatan las (seal strength), daya rekat laminasi (bond strength), ketahanan bocor (leakage test), dan pengujian sisa pelarut (solvent residue test).'],
                    ['title' => 'Komitmen Layanan & Ketepatan Waktu Delivery', 'description' => 'Menerapkan manajemen rantai pasok dan penjadwalan produksi yang terencana untuk menjamin ketepatan waktu pengiriman sesuai kesepakatan mitra.'],
                ],
                'process_steps' => [
                    ['title' => 'Konsultasi Material & Barrier', 'description' => 'Konsultasi struktur material (PET, OPP, CPP, Nylon, Alu Foil, LLDPE, Paper), formulasi ketahanan oksigen serta kelembapan, dan persiapan desain grafis.'],
                    ['title' => 'Printing Rotogravure', 'description' => 'Proses cetak rotogravure multi-warna berpresisi tinggi dengan konsistensi warna yang stabil.'],
                    ['title' => 'Die Cutting, Embossing & Finishing', 'description' => 'Pengerjaan finishing roll stock, pembentukan kantong kemasan, serta jasa die cutting dan embossing paper sheet.'],
                    ['title' => 'Pengujian QC & Pengiriman', 'description' => 'Pengujian seal strength, bond strength, leakage test, dan solvent residue test di laboratorium QC sebelum pengiriman terjadwal.'],
                ],
                'vision_mission' => [
                    'vision' => ['title' => 'Visi', 'body' => 'Menjadi perusahaan manufaktur kemasan fleksibel rotogravure terdepan di Indonesia yang dikenal atas inovasi, kualitas unggul, serta kepedulian terhadap keberlanjutan lingkungan.'],
                    'mission' => [
                        'title' => 'Misi',
                        'body' => "Inovasi & Kualitas Produk: Menghasilkan produk kemasan fleksibel berkualitas tinggi melalui penerapan teknologi mutakhir dan perbaikan berkelanjutan (continuous improvement).\nKepuasan Pelanggan: Memberikan solusi pengemasan yang efisien, tepat waktu, dan berorientasi pada kebutuhan spesifik setiap klien demi mendukung pertumbuhan bisnis mitra.\nStandar Keamanan & Kehigienisan: Menerapkan sistem manajemen mutu dan standar higienitas tertinggi untuk menjamin keamanan produk akhir bagi konsumen.\nKeberlanjutan Lingkungan (Sustainability): Mengembangkan solusi kemasan ramah lingkungan, termasuk penggunaan material ramah daur ulang (recyclable packaging) dan efisiensi energi dalam proses manufaktur.\nPengembangan SDM: Membangun budaya kerja yang aman, profesional, dan inklusif guna meningkatkan kompetensi serta kesejahteraan seluruh karyawan.",
                    ],
                ],
                'capacity' => [],
                'clients' => [
                    ['key' => 'client-sinar-jaya', 'title' => 'CV. Sinar Jaya', 'image_asset' => 'images/sinarjaya.webp', 'image_alt' => 'Logo CV. Sinar Jaya'],
                    ['key' => 'client-globalindo', 'title' => 'PT. Globalindo Thamrin Jaya', 'image_asset' => 'images/globalindo.webp', 'image_alt' => 'Logo PT. Globalindo Thamrin Jaya'],
                ],
            ],
            'multipack' => [
                'banner_asset' => 'images/multipack-building.jpg',
                'about_asset' => 'images/drive-multipack-factory-02.webp',
                'company' => [
                    'name' => 'PT. Multipack Thamrin Jaya',
                    'short_name' => 'Multipack',
                    'sector' => 'Kardus & Karton',
                    'tagline' => 'Super Team, Satu Tekad, Utamakan Kualitas.',
                    'summary' => 'Produsen box karton terpercaya sejak 2012 dengan fokus pada ketahanan, presisi, dan keandalan operasional untuk berbagai model B-flute, C-flute, E-flute, dan BC-flute.',
                    'about' => "Produsen box karton terpercaya yang berfokus pada ketahanan, presisi, dan keandalan operasional. Kami melayani segala jenis pembuatan produk packaging berbahan karton atau kardus berbagai model, ukuran, dan kualitas seperti B-flute, C-flute, E-flute, dan BC-flute dengan bahan white kraft atau brown kraft sesuai kebutuhan konsumen.\n\nDengan dukungan mesin Flexo 5 warna, Automatic Glue Machine, Diecut Press, Diecut Sirline, Slitter Machine, dan Stitching Machine, kami juga menyediakan free design & layout consultation, prototyping dummy, laminasi doff/glossy & water-repellent, MOQ fleksibel, layanan express, armada pengiriman mandiri, serta pengujian Bursting Test dan Ring Crush Test.",
                    'history' => 'Berdiri sejak tahun 2012 di Jl. Raya Bakalan No. 19, Pagak, Beji, Pasuruan, PT. Multipack Thamrin Jaya memproduksi beragam kemasan karton box dengan kapasitas 400.000 sheet per bulan untuk berbagai brand industri nasional.',
                    'email' => 'multipackthamrinjaya@gmail.com',
                    'phone' => '(0343) 4503300',
                    'whatsapp' => '6282230436554',
                    'address' => 'Jl. Raya Bakalan No. 19, Pagak, Kec. Beji, Pasuruan, Jawa Timur 67154',
                    'map_query' => '-7.5925994,112.7682586',
                    'is_demo' => false,
                ],
                'site' => [
                    'name' => 'PT. Multipack Thamrin Jaya',
                    'logo_alt' => 'Logo PT. Multipack Thamrin Jaya',
                    'footer_description' => 'Produsen box karton terpercaya sejak 2012 dengan kapasitas 400.000 sheet per bulan.',
                    'copyright_text' => 'PT. Multipack Thamrin Jaya',
                    'seo_title' => 'PT. Multipack Thamrin Jaya',
                    'seo_description' => 'Produsen box karton (RSC, Die-Cut, Top-Bottom, OSC, FOL) berbagai flute dengan kualitas teruji dan pengiriman mandiri.',
                    'social_links' => ['instagram' => 'https://www.instagram.com/multipack_thamrinjaya/'],
                ],
                'products' => [
                    [
                        'name' => 'Standard Slotted Container (RSC / Box Reguler)',
                        'category' => 'Karton Box',
                        'description' => 'Jenis box paling populer dan ekonomis dengan empat flap (penutup) di atas dan bawah yang bertemu di tengah saat dilipat. Cocok untuk pengiriman barang umum, mi instan, minyak goreng, barang elektronik, dan logistik harian.',
                        'specifications' => "Jenis flute: B-Flute, C-Flute, E-Flute, BC-Flute (Single/Double Wall)\nBahan: White Kraft atau Brown Kraft\nCetak & finishing: Flexographic printing, laminasi doff/glossy, water-repellent",
                    ],
                    [
                        'name' => 'Die-Cut Box (Box Potongan Khusus / Custom)',
                        'category' => 'Karton Box',
                        'description' => 'Dibuat menggunakan cetakan khusus (moulding) sehingga bentuknya presisi, dapat langsung dirakit tanpa isolasi, dan memiliki pengunci sendiri. Cocok untuk box sepatu, box arsip, kemasan produk kecantikan, dan hampers.',
                        'specifications' => "Fitur opsional: Handle, lubang ventilasi, perforasi sobekan\nLayanan: Free design & sample dummy sebelum produksi massal",
                    ],
                    [
                        'name' => 'Top-Bottom (Box Tutup Pisah)',
                        'category' => 'Karton Box',
                        'description' => 'Terdiri dari dua bagian terpisah, yaitu wadah bawah dan tutup atas yang melekat dengan cara disungkupkan. Cocok untuk box kain/pakaian, kemasan kemeja, sarung, sepatu premium, dan barang pecah belah.',
                        'specifications' => "Jenis flute: E-Flute, B-Flute, C-Flute\nBahan: White Kraft atau Brown Kraft\nMOQ: Fleksibel (UMKM hingga industri besar)",
                    ],
                    [
                        'name' => 'Overlap Slotted Container (OSC)',
                        'category' => 'Karton Box',
                        'description' => 'Mirip RSC dengan flap penutup yang saling tumpang tindih (overlap) sehingga memberikan perlindungan ekstra pada bagian atas dan bawah. Cocok untuk pengiriman barang berat atau produk berukuran panjang/ramping.',
                        'specifications' => "Jenis flute: B-Flute, C-Flute, BC-Flute\nPengujian QC: Bursting Test & Ring Crush Test",
                    ],
                    [
                        'name' => 'Full Overlap Container (FOL)',
                        'category' => 'Karton Box',
                        'description' => 'Flap penutup atas dan bawah menutup penuh hingga ke batas pinggir lawan sehingga sangat kokoh saat ditumpuk secara horizontal. Ideal untuk kemasan produk industri berbobot berat dan peralatan mesin.',
                        'specifications' => "Konstruksi: Single/Double Wall berketahanan tumpuk tinggi\nPengiriman: Armada truk pabrik mandiri",
                    ],
                ],
                'pillars' => [
                    ['title' => 'Kualitas Terjamin', 'description' => 'Didukung mesin berteknologi tinggi (Flexo 5 warna, Automatic Glue, Diecut) dan pengujian ketat (Bursting Test & Ring Crush Test) untuk hasil cetak rapi dan ketahanan optimal.'],
                    ['title' => 'Kustomisasi Tanpa Batas', 'description' => 'Ukuran, bentuk, ketebalan single/double wall (B, C, E, dan BC-flute), desain cetak, handle, lubang ventilasi, hingga finishing khusus dapat disesuaikan sepenuhnya.'],
                    ['title' => 'Profesional & Responsif', 'description' => 'Didukung tim berpengalaman, konsultasi desain & sample dummy gratis, layanan express/rush order, serta armada pengiriman mandiri.'],
                    ['title' => 'Harga Kompetitif', 'description' => 'Solusi harga pabrik langsung dengan MOQ fleksibel untuk bisnis skala UMKM hingga industri besar tanpa mengorbankan kualitas.'],
                    ['title' => 'Terpercaya oleh Brand Ternama', 'description' => 'Telah melayani berbagai perusahaan manufaktur dan brand nasional terkemuka dengan komitmen ketepatan waktu produksi.'],
                ],
                'process_steps' => [
                    ['title' => 'Tahap Design', 'description' => 'Proses perencanaan visual mulai dari pembuatan konsep, pemilihan warna, ukuran, pemilihan jenis flute & gramatur kertas, hingga file desain siap cetak.'],
                    ['title' => 'Loading Bahan Baku', 'description' => 'Proses menyiapkan dan memasukkan bahan seperti karton (White/Brown Kraft), tinta, dan pelat cetak ke mesin produksi agar siap digunakan.'],
                    ['title' => 'Slitter atau Potong', 'description' => 'Tahap pemotongan bahan karton menjadi ukuran tertentu dengan mesin slitter/potong presisi sesuai spesifikasi produksi.'],
                    ['title' => 'Tahap Cetak', 'description' => 'Proses mencetak desain ke permukaan karton menggunakan mesin Flexo 5 warna dan pembentukan pola melalui Diecut Press / Sirline sesuai kebutuhan.'],
                    ['title' => 'Finish dan Loading Pengiriman', 'description' => 'Proses pengeleman (Automatic Glue) / stitching, pengikatan rapi, pemeriksaan kualitas akhir, serta pengiriman menggunakan armada mandiri ke lokasi pelanggan.'],
                ],
                'vision_mission' => [
                    'vision' => ['title' => 'Visi', 'body' => 'Menjadikan perusahaan manufaktur karton box yang baik dan dapat diandalkan, mengutamakan kualitas yang sesuai kebutuhan pelanggan dan memberikan pelayanan yang memuaskan.'],
                    'mission' => [
                        'title' => 'Misi',
                        'body' => "Menyelesaikan order tepat waktu.\nMenjaga kualitas produk bersama tim.\nMelakukan inovasi teknologi secara berkesinambungan untuk mencapai kualitas dan efisiensi yang maksimal.\nMemberikan harga yang kompetitif.\nMemperhatikan kesejahteraan karyawan.",
                    ],
                ],
                'capacity' => [
                    ['key' => 'capacity-sheet', 'title' => 'Kapasitas Produksi', 'value' => '400.000', 'unit' => 'sheet per bulan', 'settings' => ['icon' => 'factory']],
                    ['key' => 'capacity-machines', 'title' => 'Lini Mesin Produksi', 'value' => '6', 'unit' => 'mesin (Flexo 5 warna, Glue, Diecut, Slitter, Stitching)', 'settings' => ['icon' => 'quality']],
                ],
                'clients' => [
                    ['key' => 'client-guntner', 'title' => 'PT. Guntner Indonesia'],
                    ['key' => 'client-panasonic', 'title' => 'PT. Panasonic Gobel Life Solutions Manufacturing Indonesia'],
                    ['key' => 'client-arisu', 'title' => 'PT. Arisu Indonesia'],
                    ['key' => 'client-benoa', 'title' => 'PT. Satu Enam Delapan Benoa'],
                    ['key' => 'client-delta', 'title' => 'PT. Delta Hitech Textiles'],
                    ['key' => 'client-sinar-bintang', 'title' => 'PT. Sinar Bintang Mulia'],
                    ['key' => 'client-agromina', 'title' => 'PT. Agromina Wicaksana'],
                    ['key' => 'client-batu-karang', 'title' => 'PT. Batu Karang'],
                ],
            ],
            'sinar-jaya' => [
                'company' => [
                    'name' => 'CV. Sinar Jaya',
                    'short_name' => 'Sinar Jaya',
                    'sector' => 'Cigarette Materials',
                    'tagline' => 'One Stop Shopping Bahan Pelengkap Rokok.',
                    'summary' => 'Penyedia bahan kemasan dan bahan baku industri rokok sejak 12 Maret 2012 dengan penjualan lengkap satu pintu, siap pakai maupun custom order.',
                    'about' => "CV. Sinar Jaya hadir sejak 12 Maret 2012 sebagai mitra one stop shopping untuk kebutuhan bahan pelengkap dan bahan kemasan industri rokok, melayani perusahaan rokok dari skala pemula hingga besar.\n\nKami menyediakan pengadaan lengkap satu pintu (siap pakai maupun custom order) yang didukung gudang penyimpanan luas, armada pengiriman, kantor & customer service center, sistem inventory terkomputerisasi, area quality control, serta fasilitas loading & unloading.",
                    'history' => 'Didirikan pada 12 Maret 2012 di Ledok, Kemiri Sewu, Kec. Pandaan, Pasuruan, CV. Sinar Jaya berfokus pada penyediaan bahan baku dan bahan kemasan pelengkap industri rokok secara lengkap satu pintu.',
                    'email' => 'cig.sinarjaya@gmail.com',
                    'phone' => null,
                    'whatsapp' => '6281357893685',
                    'address' => 'Ledok, Kemiri Sewu, Kec. Pandaan, Pasuruan, Jawa Timur 67156',
                    'map_query' => 'Ledok, Kemiri Sewu, Kec. Pandaan, Pasuruan, Jawa Timur 67156',
                    'is_demo' => false,
                ],
                'site' => [
                    'name' => 'CV. Sinar Jaya',
                    'logo_alt' => 'Logo CV. Sinar Jaya',
                    'footer_description' => 'One stop shopping bahan kemasan dan bahan baku pelengkap industri rokok sejak 2012.',
                    'copyright_text' => 'CV. Sinar Jaya',
                    'seo_title' => 'CV. Sinar Jaya',
                    'seo_description' => 'Penyedia lengkap bahan pelengkap rokok satu pintu (Etiket, CTP, Filter, Bobin, Aluminium Foil, Inner Frame, OPP, Lem, Kertas Ball).',
                    'social_links' => null,
                ],
                'products' => [
                    ['name' => 'Etiket', 'category' => 'Bahan Kemasan Rokok', 'description' => 'Etiket kemasan rokok yang tersedia siap pakai maupun melalui pesanan custom sesuai kebutuhan merek dan produksi.', 'specifications' => "Layanan: Penjualan satu pintu (siap pakai & custom order)\nDukungan: Konsultasi bahan & kontrol kualitas"],
                    ['name' => 'CTP', 'category' => 'Bahan Baku Industri', 'description' => 'Material CTP (Cigarette Tipping Paper) untuk kebutuhan lini produksi rokok dengan ketersediaan stok terkelola.', 'specifications' => "Layanan: Siap pakai & custom order\nPengiriman: Armada pengiriman langsung"],
                    ['name' => 'Filter', 'category' => 'Bahan Baku Industri', 'description' => 'Komponen filter rokok dengan kualitas terjaga untuk melengkapi proses manufaktur rokok.', 'specifications' => "Layanan: Siap pakai & custom order\nQC: Pemeriksaan di area quality control"],
                    ['name' => 'Bobin', 'category' => 'Bahan Kemasan Rokok', 'description' => 'Material bobin gulungan untuk mendukung kelancaran proses produksi mesin rokok.', 'specifications' => "Layanan: Siap pakai & custom order\nStok: Sistem inventory terkomputerisasi"],
                    ['name' => 'Aluminium Foil', 'category' => 'Bahan Kemasan Rokok', 'description' => 'Lapisan aluminium foil untuk menjaga kesegaran dan perlindungan kemasan rokok.', 'specifications' => "Layanan: Siap pakai & custom order\nPenyimpanan: Gudang penyimpanan luas"],
                    ['name' => 'Inner Frame', 'category' => 'Bahan Kemasan Rokok', 'description' => 'Inner frame kemasan rokok dengan kesesuaian ukuran dan struktur untuk proses pengemasan.', 'specifications' => "Layanan: Siap pakai & custom order\nSasaran: Pabrik rokok pemula hingga skala besar"],
                    ['name' => 'OPP Pack', 'category' => 'Bahan Kemasan Rokok', 'description' => 'Film OPP Pack untuk pembungkusan bungkus rokok dengan tampilan rapi dan perlindungan optimal.', 'specifications' => "Layanan: Siap pakai & custom order\nPengiriman: Tepat waktu sesuai jadwal"],
                    ['name' => 'OPP Press', 'category' => 'Bahan Kemasan Rokok', 'description' => 'Film OPP Press untuk pembungkusan selopan/karton dalam lini pengemasan industri rokok.', 'specifications' => "Layanan: Siap pakai & custom order\nDukungan: Konsultasi bahan oleh tim CS"],
                    ['name' => 'Lem Bobin, Lem CTP & Lem Etiket', 'category' => 'Bahan Perekat Industri', 'description' => 'Perekat khusus untuk aplikasi bobin, CTP, dan etiket pada proses produksi dan pengemasan rokok.', 'specifications' => "Varian: Lem Bobin, Lem CTP, Lem Etiket\nLayanan: Penjualan lengkap satu pintu"],
                    ['name' => 'Kertas Ball', 'category' => 'Bahan Kemasan Rokok', 'description' => 'Kertas ball untuk pembungkusan dan distribusi akhir produk rokok.', 'specifications' => "Layanan: Siap pakai & custom order\nFasilitas: Loading & unloading memadai"],
                ],
                'pillars' => [
                    ['title' => 'Lengkap Semua Bahan', 'description' => 'Penjualan satu pintu untuk seluruh kebutuhan bahan pelengkap rokok, baik siap pakai maupun custom order.'],
                    ['title' => 'Kualitas Terjamin & Terpercaya', 'description' => 'Didukung gudang penyimpanan luas, sistem inventory terkomputerisasi, dan area quality control.'],
                    ['title' => 'Harga Kompetitif', 'description' => 'Penawaran harga bersaing untuk mendukung efisiensi pengadaan pelanggan skala pemula hingga besar.'],
                    ['title' => 'Pelayanan Cepat & Tepat Waktu', 'description' => 'Pengiriman on-time dengan armada sendiri dan layanan konsultasi melalui customer service center.'],
                    ['title' => 'Mitra Solusi, Bukan Sekadar Supplier', 'description' => 'Berkomitmen membangun kemitraan jangka panjang dalam konsultasi bahan hingga pengadaan custom.'],
                    ['title' => 'Jangkauan Luas', 'description' => 'Melayani kebutuhan bahan baku dan kemasan bagi berbagai perusahaan rokok secara berkelanjutan.'],
                ],
                'process_steps' => [],
                'vision_mission' => [
                    'vision' => ['title' => 'Visi', 'body' => 'Menjadi perusahaan penyedia bahan industri terpercaya dan terlengkap di Indonesia yang mendukung pertumbuhan inovasi, presisi, dan keberlanjutan mitra usaha.'],
                    'mission' => [
                        'title' => 'Misi',
                        'body' => "Menyediakan semua kebutuhan bahan dengan kualitas terbaik, harga bersaing, dan pengiriman tepat waktu.\nMenjadi mitra yang berkomitmen membangun hubungan jangka panjang berbasis kepercayaan dan pelayanan prima.\nMendorong inovasi dalam pengadaan dan distribusi bahan untuk mendukung efisiensi produksi pelanggan.\nMenjunjung integritas dan profesionalisme dalam setiap proses bisnis.",
                    ],
                ],
                'capacity' => [],
                'clients' => [],
            ],
            'top-printing' => [
                'banner_asset' => 'images/drive-topprinting-factory-01.webp',
                'about_asset' => 'images/drive-topprinting-machine-02.webp',
                'company' => [
                    'name' => 'Top Printing Jaya',
                    'short_name' => 'Top Printing',
                    'sector' => 'Digital Printing & Konveksi',
                    'tagline' => 'Your Printing Solutions.',
                    'summary' => 'Perusahaan advertising, konveksi, cetak kain sublim, cetak digital print, dan rigid box sejak 2022 dengan hasil cetak tajam, custom minimum order fleksibel, dan proses cepat.',
                    'about' => "Top Printing Jaya adalah perusahaan advertising, konveksi, cetak kain (sublim), cetak digital print, dan pembuatan rigid box sejak tahun 2022. Kami membantu konsumen memperkuat branding produk melalui hasil cetak tajam dan tidak luntur menggunakan mesin Grando dengan kapasitas produksi 500 m/hari.\n\nKami melayani pesanan custom dengan minimum order terjangkau, proses cepat, serta layanan free design (sesuai MOQ) bagi perusahaan travel, instansi, dan event organizer (EO).",
                    'history' => 'Berdiri sejak tahun 2022 di Jl. Raya Bakalan No. 1A, Pagak, Kec. Beji, Kab. Pasuruan, Top Printing Jaya melayani kebutuhan cetak sublimasi, digital printing, konveksi, dan kemasan rigid box.',
                    'email' => 'boxpackaging.id@gmail.com',
                    'phone' => '081259539186',
                    'whatsapp' => '6281259539186',
                    'address' => 'Jl. Raya Bakalan No. 1A, Pagak, Kec. Beji, Kab. Pasuruan, Jawa Timur 67154',
                    'map_query' => 'TOP PRINTING JAYA, Jl. Raya Bakalan A No.1, Pagak, Kec. Beji, Pasuruan, Jawa Timur 67154',
                    'is_demo' => false,
                ],
                'site' => [
                    'name' => 'Top Printing Jaya',
                    'logo_alt' => 'Logo Top Printing Jaya',
                    'footer_description' => 'Advertising, konveksi, cetak kain sublim, digital printing, dan rigid box sejak 2022.',
                    'copyright_text' => 'Top Printing Jaya',
                    'seo_title' => 'Top Printing Jaya',
                    'seo_description' => 'Layanan cetak sublim, digital printing, konveksi, stiker, softbox, dan hardbox / rigid box dengan hasil cetak tajam dan custom order.',
                    'social_links' => [
                        'instagram' => 'https://www.instagram.com/topprinting_id/',
                        'tiktok' => 'https://www.tiktok.com/@topprintingjaya.id',
                    ],
                ],
                'products' => [
                    ['name' => 'Jersey Custom', 'category' => 'Cetak Kain', 'description' => 'Jersey konveksi dengan cetak sublimasi penuh warna yang tajam dan tidak luntur untuk komunitas, instansi, dan event.', 'specifications' => "Proses: Cetak sublim mesin Grando\nKeunggulan: Warna tajam, tidak luntur, bisa custom dengan MOQ rendah"],
                    ['name' => 'Hijab Printing', 'category' => 'Cetak Kain', 'description' => 'Hijab bermotif custom dengan hasil cetak halus dan tahan lama.', 'specifications' => "Proses: Cetak kain sublim\nFasilitas: Free design sesuai MOQ"],
                    ['name' => 'Sajadah Printing', 'category' => 'Cetak Kain', 'description' => 'Sajadah cetak custom dengan motif rapi untuk kebutuhan suvenir travel, instansi, dan acara.', 'specifications' => "Proses: Sublimasi digital\nKapasitas cetak: Hingga 500 m/hari"],
                    ['name' => 'Cover Koper', 'category' => 'Cetak Kain', 'description' => 'Cover koper custom dengan identitas visual jelas, populer untuk biro perjalanan dan travel.', 'specifications' => "Proses: Konveksi & cetak sublim\nTarget pengguna: Perusahaan travel, instansi, dan EO"],
                    ['name' => 'Syal & Baju / Kemeja', 'category' => 'Cetak Kain', 'description' => 'Produksi syal, baju, dan kemeja seragam custom untuk kebutuhan promosi, instansi, dan event organizer.', 'specifications' => "Layanan: Konveksi & cetak sublim\nCustom: Desain dan ukuran sesuai kebutuhan"],
                    ['name' => 'Label & Stiker', 'category' => 'Cetak Stiker & Label', 'description' => 'Cetak label kemasan dan stiker promosi berbagai bentuk untuk memperkuat branding produk.', 'specifications' => "Proses: Digital printing\nKegunaan: Branding produk & materi promosi"],
                    ['name' => 'Softbox', 'category' => 'Cetak Box', 'description' => 'Kemasan softbox cetak custom untuk melindungi dan mempercantik tampilan produk.', 'specifications' => "Layanan: Cetak box & free design sesuai MOQ\nProses: Cepat dengan minimum order terjangkau"],
                    ['name' => 'Hardbox / Rigid Box', 'category' => 'Cetak Box', 'description' => 'Kemasan rigid box (hardbox) kokoh dengan finishing cetak rapi untuk produk premium dan hampers.', 'specifications' => "Keunggulan: Konstruksi rigid kokoh & tampilan branding eksklusif\nCustom: Bisa pesan sesuai minimum order"],
                ],
                'pillars' => [
                    ['title' => 'Hasil Cetak Tajam & Tidak Luntur', 'description' => 'Cetak sublim dan digital print menggunakan mesin Grando menghasilkan warna tajam serta daya tahan warna yang baik.'],
                    ['title' => 'Custom dengan Minimum Order Rendah', 'description' => 'Mendukung pesanan custom jersey, hijab, cover koper, stiker, softbox, dan hardbox sesuai kebutuhan klien.'],
                    ['title' => 'Proses Cepat (500 m/hari)', 'description' => 'Kapasitas produksi harian mencapai 500 meter untuk menjawab kebutuhan jadwal travel, instansi, dan event organizer.'],
                    ['title' => 'Free Design & Dukungan Branding', 'description' => 'Tersedia layanan desain gratis (sesuai MOQ) untuk membantu konsumen memaksimalkan branding produk.'],
                ],
                'process_steps' => [
                    ['title' => 'Konsultasi & Free Design (MOQ)', 'description' => 'Diskusi kebutuhan branding produk, pemilihan jenis cetak kain/stiker/box, dan penyiapan desain gratis sesuai ketentuan MOQ.'],
                    ['title' => 'Persiapan Material & Pola', 'description' => 'Penyiapan bahan kain konveksi, media stiker, atau konstruksi softbox dan rigid box.'],
                    ['title' => 'Cetak Sublim & Digital Print (Grando)', 'description' => 'Proses cetak menggunakan mesin Grando dengan ketajaman warna tinggi dan kapasitas hingga 500 m/hari.'],
                    ['title' => 'Konveksi, Finishing & Pengiriman', 'description' => 'Tahap jahit/finishing produk, pemeriksaan hasil cetak agar tidak luntur, dan penyerahan pesanan tepat waktu.'],
                ],
                'vision_mission' => [
                    'vision' => ['title' => 'Visi', 'body' => 'Menjadi sebuah perusahaan dalam bidang promosi yang profesional, berkualitas, memiliki kredibilitas, dan totalitas dalam mewujudkan keinginan customer.'],
                    'mission' => ['title' => 'Misi', 'body' => 'Memberikan solusi cetak berkualitas tinggi, terpercaya, dan inovatif untuk mendukung kekuatan brand pelanggan.'],
                ],
                'capacity' => [
                    ['key' => 'capacity-sublim', 'title' => 'Kapasitas Cetak', 'value' => '500', 'unit' => 'meter / hari', 'settings' => ['icon' => 'factory']],
                ],
                'clients' => [
                    ['key' => 'client-greenfield', 'title' => 'PT. Greenfield Indonesia'],
                ],
            ],
        ];
    }
}
