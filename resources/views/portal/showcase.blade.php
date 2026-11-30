@php
$primary = '#6d28d9';
$secondary = preg_match('/^#[a-fA-F0-9]{6}$/', $site->secondary_color ?? '') ? $site->secondary_color : '#101820';
$title = $showcase['title'].' — '.$site->resolvedName();
$whatsapp = config('contacts.whatsapp.0.number');
$shapeBg = true;
@endphp
<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $title }}</title><meta name="description" content="{{ $showcase['intro'] }}"><meta name="theme-color" content="{{ $primary }}"><link rel="canonical" href="{{ route('group.showcase', $service->slug) }}">
@fonts
@vite(['resources/css/app.css', 'resources/js/app.js'])
<style>.cms-public{--red:{{ $primary }};--on-brand:#ffffff;--brand-secondary:{{ $secondary }}}</style></head>
<body class="cms-public is-{{ $site->appearance() }} theme-group-gateway showcase-page">
<a class="skip-link" href="#main">Langsung ke konten</a>
<header class="cms-header"><div class="shell cms-header-bar"><x-brand/><button type="button" class="cms-menu-toggle" data-menu-toggle aria-controls="navigation" aria-expanded="false" aria-label="Menu"><span></span><span></span></button><nav id="navigation" class="cms-nav" aria-label="Navigasi utama">@include('portal.dynamic-menu', ['nodes' => $headerMenu])</nav></div></header>
<main id="main">
<section class="sc-hero" data-parallax>
@php($heroTiles = collect($showcase['products'])->values())
<div class="sc-bg" data-parallax-bg style="--base:#3f8fb8">@if($shapeBg)<div class="sc-shapes" aria-hidden="true"><i class="s1"></i><i class="s2"></i><i class="s3"></i><i class="s4"></i><i class="s5"></i></div>@else<div class="sc-tiles" aria-hidden="true">@for($i = 0; $i < 12; $i++)<img @class(['is-photo' => ($heroTiles[$i % $heroTiles->count()]['fit'] ?? 'cutout') === 'photo']) src="{{ asset($heroTiles[$i % $heroTiles->count()]['image']) }}" alt="" loading="lazy" decoding="async">@endfor</div>@endif</div>
<div class="sc-shade"></div>
<div class="shell sc-hero-inner">
<div class="sc-hero-copy" data-reveal>
<span class="sc-kicker">{{ $showcase['tagline'] }}</span>
<h1>{{ $showcase['title'] }}</h1>
<p class="sc-hero-lead">{{ $showcase['intro'] }}</p>
</div>
<ol class="sc-index" data-reveal aria-label="Daftar produk">
@php($groups = collect($showcase['products'])->groupBy(fn ($product) => $product['group'] ?? ''))
@if($groups->count() > 1)@foreach($groups as $groupName => $items)<li><a href="#{{ $items->first()['key'] }}"><span>{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>{{ $groupName }}</a></li>@endforeach
@else @foreach($showcase['products'] as $product)<li><a href="#{{ $product['key'] }}"><span>{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>{{ $product['name'] }}</a></li>@endforeach @endif
</ol>
</div>
<a class="sc-scroll" href="#{{ $showcase['products'][0]['key'] }}" aria-label="Lihat produk"><span></span></a>
</section>

@foreach($showcase['products'] as $product)
<section class="sc-product {{ $loop->even ? 'is-flip' : '' }}{{ $shapeBg ? ' v'.(($loop->index % 3) + 1) : '' }}" id="{{ $product['key'] }}" data-parallax>
<div class="sc-bg" data-parallax-bg style="--base:#3f8fb8">@if($shapeBg)<div class="sc-shapes" aria-hidden="true"><i class="s1"></i><i class="s2"></i><i class="s3"></i><i class="s4"></i><i class="s5"></i></div>@else<div class="sc-tiles" aria-hidden="true">@for($i = 0; $i < 12; $i++)<img @class(['is-photo' => ($product['fit'] ?? 'cutout') === 'photo']) src="{{ asset($product['image']) }}" alt="" loading="lazy" decoding="async">@endfor</div>@endif</div>
<div class="sc-shade"></div>
<div class="shell sc-product-inner">
<div class="sc-copy" data-reveal>
<span class="sc-kicker">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }} · {{ $product['kicker'] }}</span>
<h2>{{ $product['name'] }}</h2>
<span class="sc-rule" aria-hidden="true"></span>
<h3>{{ $product['headline'] }}</h3>
<p>{{ $product['body'] }}</p>
<a class="sc-button" href="{{ $whatsapp ? 'https://wa.me/'.$whatsapp.'?text='.urlencode('Halo, saya tertarik dengan '.$product['name'].'. Mohon informasinya.') : route('group.contact') }}" @if($whatsapp) target="_blank" rel="noopener noreferrer" @endif>Tanyakan produk <span aria-hidden="true">→</span></a>
</div>
<figure @class(['sc-figure', 'is-photo' => ($product['fit'] ?? 'cutout') === 'photo']) data-reveal data-parallax-float><img src="{{ asset($product['image']) }}" alt="{{ $product['alt'] }}" loading="lazy"></figure>
</div>
</section>
@endforeach

<section class="sc-units" data-parallax>
<div class="sc-bg" data-parallax-bg style="--base:#3f8fb8">@if($shapeBg)<div class="sc-shapes" aria-hidden="true"><i class="s1"></i><i class="s2"></i><i class="s3"></i><i class="s4"></i><i class="s5"></i></div>@else<div class="sc-tiles" aria-hidden="true">@for($i = 0; $i < 12; $i++)<img @class(['is-photo' => ($heroTiles[$i % $heroTiles->count()]['fit'] ?? 'cutout') === 'photo']) src="{{ asset($heroTiles[$i % $heroTiles->count()]['image']) }}" alt="" loading="lazy" decoding="async">@endfor</div>@endif</div>
<div class="sc-shade"></div>
<div class="shell sc-units-inner" data-reveal>
<span class="sc-kicker">Penyedia</span>
<h2>{{ $showcase['title'] }} oleh unit kami</h2>
<span class="sc-rule" aria-hidden="true"></span>
<div class="sc-unit-list">@foreach($units as $unit)<a href="{{ route('company.show', $unit->slug) }}"><strong>{{ $unit->short_name }}</strong><small>{{ $unit->sector }}</small><span aria-hidden="true">↗</span></a>@endforeach</div>
<a class="sc-button" href="{{ route('group.contact') }}">Hubungi kami <span aria-hidden="true">→</span></a>
</div>
</section>
</main>
@include('portal.footer')
@if($whatsapp)<a class="wa-float" href="https://wa.me/{{ $whatsapp }}" target="_blank" rel="noopener noreferrer" aria-label="Chat WhatsApp"><svg viewBox="0 0 32 32" aria-hidden="true"><path d="M16 3C9.1 3 3.5 8.6 3.5 15.5c0 2.5.7 4.8 1.9 6.8L3 29l6.9-2.3c1.9 1 4 1.6 6.1 1.6 6.9 0 12.5-5.6 12.5-12.5S22.9 3 16 3zm0 22.7c-2 0-3.9-.5-5.5-1.5l-.4-.2-4.1 1.4 1.3-4-.3-.4a10.2 10.2 0 0 1-1.6-5.5C5.4 9.7 10.2 5 16 5s10.6 4.7 10.6 10.5S21.8 25.7 16 25.7zm5.8-7.9c-.3-.2-1.9-.9-2.1-1-.3-.1-.5-.2-.7.2-.2.3-.8 1-1 1.2-.2.2-.4.2-.7.1-.3-.2-1.3-.5-2.5-1.6-.9-.8-1.5-1.8-1.7-2.1-.2-.3 0-.5.1-.6.1-.1.3-.4.4-.5.1-.2.2-.3.3-.5.1-.2 0-.4 0-.5 0-.2-.7-1.7-1-2.3-.2-.6-.5-.5-.7-.5h-.6c-.2 0-.5.1-.8.4-.3.3-1 1-1 2.4s1 2.8 1.2 3c.1.2 2 3.1 4.9 4.3.7.3 1.2.5 1.6.6.7.2 1.3.2 1.8.1.5-.1 1.9-.8 2.1-1.5.3-.7.3-1.3.2-1.5-.1-.1-.3-.2-.6-.4z"/></svg></a>@endif
</body></html>
