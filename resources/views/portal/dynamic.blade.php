@php
$subsidiaryLayout = $site->company_id !== null;
$primary = '#6d28d9';
$secondary = preg_match('/^#[a-fA-F0-9]{6}$/', $site->secondary_color ?? '') ? $site->secondary_color : '#101820';
$font = in_array($site->font_family, ['Inter','Roboto','Poppins','Montserrat','Arial'], true) ? $site->font_family.', sans-serif' : 'var(--font-sans)';
$title = $page->meta_title ?: ($site->seo_title ?: $site->resolvedName());
$description = $page->meta_description ?: ($site->seo_description ?: ($company?->summary ?? ''));
$canonicalUrl = $onePage ? route('company.show', $company->slug) : $content->pageUrl($page);
$heroSection = in_array($sections->first()?->type, ['gateway', 'group', 'carousel'], true) ? $sections->first() : null;
$heroSlide = $heroSection?->items()->where('is_active', true)->orderBy('sort_order')->first();
$heroImage = \App\Actions\Cms\MediaManager::url($heroSlide?->image_path) ?: \App\Actions\Cms\MediaManager::url($company?->banner_path);
$luminance = function (string $hex): float {
    [$red, $green, $blue] = array_map(fn (string $channel): float => (hexdec($channel) / 255) <= .03928 ? (hexdec($channel) / 255) / 12.92 : ((hexdec($channel) / 255 + .055) / 1.055) ** 2.4, str_split(ltrim($hex, '#'), 2));

    return .2126 * $red + .7152 * $green + .0722 * $blue;
};
$onBrand = 1.05 / ($luminance($primary) + .05) >= ($luminance($primary) + .05) / .05 ? '#ffffff' : '#16130f';
$contactEmail = filter_var($contact['email'] ?? '', FILTER_VALIDATE_EMAIL) ? $contact['email'] : null;
// Every direct WhatsApp button goes to the first shared contact (Pak Cahyo); the 3-number picker is the floating panel only.
$footerWhatsapp = config('contacts.whatsapp.0.number');
$socialLinks = collect($site->social_links ?? [])->filter(fn ($url): bool => $url && preg_match('#^https?://#i', $url) && filter_var($url, FILTER_VALIDATE_URL));
@endphp
<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $title }}</title><meta name="description" content="{{ $description }}"><meta name="theme-color" content="{{ $primary }}"><link rel="canonical" href="{{ $canonicalUrl }}"><meta property="og:title" content="{{ $title }}"><meta property="og:description" content="{{ $description }}"><meta property="og:url" content="{{ $canonicalUrl }}"><meta property="og:type" content="website">
@if($preview)<meta name="robots" content="noindex,nofollow">@endif
@if($og = \App\Actions\Cms\MediaManager::url($page->og_image_path ?: $site->logo_path))<meta property="og:image" content="{{ $og }}">@endif
@if($favicon = \App\Actions\Cms\MediaManager::url($site->favicon_path))<link rel="icon" href="{{ $favicon }}">@endif
@if($subsidiaryLayout && $heroImage)<link rel="preload" as="image" href="{{ $heroImage }}" fetchpriority="high">@endif
@fonts
@vite(['resources/css/app.css', 'resources/js/app.js'])
<style>
.cms-public{--red:{{ $primary }};--on-brand:{{ $onBrand }};--brand-secondary:{{ $secondary }};font-family:{{ $font }}}
@if(($site->theme_settings['container_width'] ?? null) === 'wide').cms-public{--cms-width:1500px}@endif
@if(($site->theme_settings['button_style'] ?? null) === 'square').cms-public .button{border-radius:0}@endif
</style></head><body class="cms-public is-{{ $site->appearance() }} theme-{{ $template }}{{ $subsidiaryLayout ? ' layout-subsidiary' : '' }}">
@if($preview)<div class="cms-preview" role="status">Preview admin — termasuk konten draft/nonaktif. Form pengiriman pesan tidak aktif. <a href="{{ route('admin.sites.pages.edit', [$site, $page]) }}">Kembali ke editor</a></div>@endif
<a class="skip-link" href="#main">Langsung ke konten</a>
<header class="cms-header"><div class="shell cms-header-bar"><div class="cms-brand-group"><x-brand/>@if($company)<span class="cms-brand-divider" aria-hidden="true"></span><a class="cms-brand" href="{{ route('company.show', $company->slug) }}">@if($logo = \App\Actions\Cms\MediaManager::url($site->logo_path))<img class="brand-logo" src="{{ $logo }}" alt="{{ $site->logo_alt ?: $site->resolvedName() }}">@else<strong>{{ $site->resolvedName() }}</strong>@endif</a>@endif</div><button type="button" class="cms-menu-toggle" data-menu-toggle aria-controls="navigation" aria-expanded="false" aria-label="Menu"><span></span><span></span></button><nav id="navigation" class="cms-nav" aria-label="Navigasi utama">@include('portal.dynamic-menu', ['nodes' => $headerMenu])@if(!$company)<a class="nav-cta" href="{{ $footerWhatsapp ? 'https://wa.me/'.$footerWhatsapp.'?text='.urlencode('Halo '.$site->resolvedName().', saya ingin bertanya lebih lanjut mengenai layanan Anda.') : route('group.contact') }}" @if($footerWhatsapp) target="_blank" rel="noopener noreferrer" @endif><span>Hubungi kami</span><i aria-hidden="true"><svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17 17 7M8 7h9v9"/></svg></i></a>@endif</nav></div></header>
<main id="main">
@if($company?->is_demo)<p class="cms-demo">Konten contoh · Perlu diverifikasi oleh perusahaan.</p>@endif
@unless($heroSection)<div class="shell cms-pagehead"><h1>{{ $page->title }}</h1></div>@endunless
<div class="shell cms-notices"><x-feedback/></div>
@if($onePage)
@php
$blocks = [];
foreach ($clusters as $clusterKey => $entries) { $blocks[] = ['key' => $clusterKey, 'id' => 'cluster-'.$clusterKey, 'entries' => $entries]; }
if ($subsidiaryLayout) {
    // Globalindo: the product catalogue follows "Tentang Kami" instead of sitting at the end of the page.
    $byKey = collect($blocks)->keyBy('key');
    $homeEntries = collect($byKey['home']['entries'] ?? []);
    $cut = $homeEntries->search(fn ($entry) => $entry['section']->type === 'about');
    if ($cut !== false && isset($byKey['service'])) {
        // Order: hero..about, history + vision/mission, catalogue, remaining home sections, remaining about-us, contact.
        $aboutUs = collect($byKey['about-us']['entries'] ?? []);
        $early = $aboutUs->filter(fn ($entry) => in_array($entry['section']->type, ['history', 'vision_mission'], true))->values();
        $late = $aboutUs->reject(fn ($entry) => in_array($entry['section']->type, ['history', 'vision_mission'], true))->values();
        $blocks = [];
        $blocks[] = ['key' => 'home', 'id' => 'cluster-home', 'entries' => $homeEntries->slice(0, $cut + 1)->all()];
        $blocks[] = ['key' => 'about-us', 'id' => 'cluster-about-us', 'entries' => $early->all()];
        $blocks[] = $byKey['service'];
        $blocks[] = ['key' => 'home', 'id' => null, 'entries' => $homeEntries->slice($cut + 1)->all()];
        $blocks[] = ['key' => 'about-us', 'id' => null, 'entries' => $late->all()];
        if (isset($byKey['contact'])) { $blocks[] = $byKey['contact']; }
    }
}
@endphp
@foreach($blocks as $block)
<div @class(['cms-cluster', 'cms-cluster-'.$block['key'], 'cms-deferred' => $heroSection && ! $loop->first]) @if($block['id']) id="{{ $block['id'] }}" @endif>
@foreach($block['entries'] as $entry)
@php($page = $entry['page'])
@php($section = $entry['section'])
@php($sectionAnchor = $entry['anchor'])
@php($records = $content->records($section, $site, $preview))
@include('portal.dynamic-section', ['band' => $loop->even])
@endforeach
</div>
@endforeach
@else
@foreach($sections as $section)
@php($sectionAnchor = $section->key)
@php($records = $content->records($section, $site, $preview))
@include('portal.dynamic-section', ['band' => $loop->even])
@endforeach
@endif
</main>
@include('portal.footer')
@if($subsidiaryLayout)@include('portal.whatsapp-panel')
@elseif($footerWhatsapp)<a class="wa-float" href="https://wa.me/{{ $footerWhatsapp }}?text={{ urlencode('Halo '.$site->resolvedName().', saya ingin bertanya lebih lanjut mengenai layanan Anda.') }}" target="_blank" rel="noopener noreferrer" aria-label="Chat WhatsApp {{ $site->resolvedName() }}"><svg viewBox="0 0 32 32" aria-hidden="true"><path d="M16 3C9.1 3 3.5 8.6 3.5 15.5c0 2.5.7 4.8 1.9 6.8L3 29l6.9-2.3c1.9 1 4 1.6 6.1 1.6 6.9 0 12.5-5.6 12.5-12.5S22.9 3 16 3zm0 22.7c-2 0-3.9-.5-5.5-1.5l-.4-.2-4.1 1.4 1.3-4-.3-.4a10.2 10.2 0 0 1-1.6-5.5C5.4 9.7 10.2 5 16 5s10.6 4.7 10.6 10.5S21.8 25.7 16 25.7zm5.8-7.9c-.3-.2-1.9-.9-2.1-1-.3-.1-.5-.2-.7.2-.2.3-.8 1-1 1.2-.2.2-.4.2-.7.1-.3-.2-1.3-.5-2.5-1.6-.9-.8-1.5-1.8-1.7-2.1-.2-.3 0-.5.1-.6.1-.1.3-.4.4-.5.1-.2.2-.3.3-.5.1-.2 0-.4 0-.5 0-.2-.7-1.7-1-2.3-.2-.6-.5-.5-.7-.5h-.6c-.2 0-.5.1-.8.4-.3.3-1 1-1 2.4s1 2.8 1.2 3c.1.2 2 3.1 4.9 4.3.7.3 1.2.5 1.6.6.7.2 1.3.2 1.8.1.5-.1 1.9-.8 2.1-1.5.3-.7.3-1.3.2-1.5-.1-.1-.3-.2-.6-.4z"/></svg></a>@endif
</body></html>
