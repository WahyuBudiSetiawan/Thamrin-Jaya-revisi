@if($subsidiaryLayout)
@php
$gxVisuals = config('subsidiary_visuals.'.($company?->slug ?? ''), config('subsidiary_visuals.default'));
$gxLogo = \App\Actions\Cms\MediaManager::url($site->logo_path);
$gxBanner = \App\Actions\Cms\MediaManager::url($company?->banner_path);
$gxParts = preg_split('/\s*&\s*/', (string) $company?->sector, 2);
if (count($gxParts) < 2) { $gxWords = explode(' ', (string) $company?->sector, 2); $gxParts = [$gxWords[0], $gxWords[1] ?? '']; }
$gxContact = $contactEmail ?: ($contact['phone'] ?? null);
@endphp
<section class="cms-hero gx-hero" id="{{ $sectionAnchor }}" aria-label="{{ $section->title ?: $page->title }}">
@if($preview && !$section->is_active)<p class="demo-note shell">Section nonaktif</p>@endif
<div class="shell">
<div class="cms-hero-track gx-track" id="{{ $sectionAnchor }}-slides" @if($records->count() > 1) tabindex="0" role="region" aria-label="{{ $section->title ?: $page->title }}" @endif>
@forelse($records as $item)
@php($gxBg = \App\Actions\Cms\MediaManager::url($item->image_path) ?: $gxBanner)
<div class="cms-hero-slide gx-slide" @if($gxBg) style="--gx-bg:url('{{ $gxBg }}')" @endif>
<svg class="gx-ribbon" viewBox="0 0 420 460" aria-hidden="true" focusable="false"><path id="gx-ribbon-{{ $loop->index }}" d="M30 450C40 300 230 330 250 190S360 40 410 20" fill="none" stroke="currentColor" stroke-width="40" stroke-linecap="round"/><text><textPath href="#gx-ribbon-{{ $loop->index }}" startOffset="4%">{{ Str::upper($company?->sector ?: $site->resolvedName()) }} • {{ Str::upper($company?->short_name ?: '') }} • {{ Str::upper($company?->sector ?: '') }} •</textPath></text></svg>
<aside class="gx-card">
@if($gxLogo)<img class="gx-card-logo" src="{{ $gxLogo }}" alt="{{ $site->logo_alt ?: $site->resolvedName() }}" @if($loop->first) decoding="async" @else fetchpriority="low" loading="lazy" decoding="async" @endif>@endif
<p class="gx-card-title">{{ $gxParts[0] ?? '' }} <span aria-hidden="true">✱</span><br>{{ $gxParts[1] ?? '' }}<em>solusi untuk Anda</em></p>
@if($gxContact)<span class="gx-pill">{{ $gxContact }}<i aria-hidden="true">↗</i></span>@endif
</aside>
<div class="cms-hero-copy gx-copy">
<{{ $loop->first ? 'h1' : 'h2' }}>{{ $item->title }}</{{ $loop->first ? 'h1' : 'h2' }}>
@if($item->subtitle)<p class="cms-hero-sub">{{ $item->subtitle }}</p>@endif
@if($item->body)<p class="cms-hero-lead cms-copy">{{ $item->body }}</p>@endif
@if($link = $content->link($item->link_url, $page, $preview))<div class="cms-hero-actions"><a class="button" href="{{ $link }}">{{ $item->link_label ?: 'Selengkapnya' }} <span aria-hidden="true">→</span></a></div>@endif
</div>
@php($gxIllustration = !$gxBg && $company && in_array($company->illustration, ['boxes', 'carton', 'pouch', 'machine', 'rolls', 'print'], true) ? asset('images/'.$company->illustration.'.svg') : null)
@if($gxIllustration)<img class="gx-illustration" src="{{ $gxIllustration }}" alt="Ilustrasi bidang {{ $company->sector }}" @if($loop->first) fetchpriority="high" decoding="async" @else fetchpriority="low" loading="lazy" decoding="async" @endif>@endif
<div class="gx-photos" aria-hidden="true"><img src="{{ asset($gxVisuals[0]) }}" alt="" @if($loop->first) fetchpriority="high" decoding="async" @else fetchpriority="low" loading="lazy" decoding="async" @endif><img src="{{ asset($gxVisuals[1]) }}" alt="" @if($loop->first) decoding="async" @else fetchpriority="low" loading="lazy" decoding="async" @endif></div>
</div>
@empty
<div class="cms-hero-slide gx-slide"><div class="cms-hero-copy gx-copy"><h1>{{ $section->title ?: $page->title }}</h1></div></div>
@endforelse
</div>
@if($subsidiaryLayout && $records->count() > 1)
<div class="gp-carousel-controls" data-carousel-controls hidden>
<button type="button" class="gp-carousel-button" data-carousel-prev aria-controls="{{ $sectionAnchor }}-slides" aria-label="Slide sebelumnya">←</button>
<span data-carousel-status aria-live="polite" aria-atomic="true">1 / {{ $records->count() }}</span>
<button type="button" class="gp-carousel-button" data-carousel-next aria-controls="{{ $sectionAnchor }}-slides" aria-label="Slide berikutnya">→</button>
</div>
@endif
</div>
</section>
@else
<section class="cms-hero" id="{{ $sectionAnchor }}" aria-label="{{ $section->title ?: $page->title }}">
@if($preview && !$section->is_active)<p class="demo-note shell">Section nonaktif</p>@endif
<div class="cms-hero-track" id="{{ $sectionAnchor }}-slides" @if($records->count() > 1) tabindex="0" role="region" aria-label="{{ $section->title ?: $page->title }}" @endif>
@forelse($records as $item)
<div class="cms-hero-slide">
<div class="shell cms-hero-copy">
@if($company?->sector)<p class="cms-kicker">{{ $company->sector }}</p>@endif
<{{ $loop->first ? 'h1' : 'h2' }}>{{ $item->title }}</{{ $loop->first ? 'h1' : 'h2' }}>
@if($item->subtitle)<p class="cms-hero-sub">{{ $item->subtitle }}</p>@endif
@if($item->body)<p class="cms-hero-lead cms-copy">{{ $item->body }}</p>@endif
@if($link = $content->link($item->link_url, $page, $preview))<div class="cms-hero-actions"><a class="button" href="{{ $link }}">{{ $item->link_label ?: 'Selengkapnya' }} <span aria-hidden="true">→</span></a></div>@endif
</div>
@php($image = \App\Actions\Cms\MediaManager::url($item->image_path) ?: \App\Actions\Cms\MediaManager::url($company?->banner_path))
@php($illustration = $company && in_array($company->illustration, ['boxes', 'carton', 'pouch', 'machine', 'rolls', 'print'], true) ? asset('images/'.$company->illustration.'.svg') : null)
@if($image || $illustration)<div class="shell cms-hero-visual"><img class="cms-hero-image" src="{{ $image ?: $illustration }}" alt="{{ $image ? ($item->image_alt ?: $item->title) : 'Ilustrasi bidang '.$company->sector }}" @if($loop->first) fetchpriority="high" decoding="async" @else fetchpriority="low" loading="lazy" decoding="async" @endif>@if(!$image)<span class="cms-image-label">Ilustrasi bidang</span>@endif</div>@endif
</div>
@empty
<div class="cms-hero-slide"><div class="shell cms-hero-copy"><h1>{{ $section->title ?: $page->title }}</h1></div></div>
@endforelse
</div>
@if($subsidiaryLayout && $records->count() > 1)
<div class="shell gp-carousel-controls" data-carousel-controls hidden>
<button type="button" class="gp-carousel-button" data-carousel-prev aria-controls="{{ $sectionAnchor }}-slides" aria-label="Slide sebelumnya">←</button>
<span data-carousel-status aria-live="polite" aria-atomic="true">1 / {{ $records->count() }}</span>
<button type="button" class="gp-carousel-button" data-carousel-next aria-controls="{{ $sectionAnchor }}-slides" aria-label="Slide berikutnya">→</button>
</div>
@endif
</section>
@endif
