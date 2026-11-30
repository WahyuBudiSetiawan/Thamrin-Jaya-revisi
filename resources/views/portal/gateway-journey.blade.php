@php
$total = $records->count();
$pad = fn (int $number): string => str_pad((string) $number, 2, '0', STR_PAD_LEFT);
$headingTag = $heroSection?->is($section) ? 'h1' : 'h2';
$unitTag = $headingTag === 'h1' ? 'h2' : 'h3';
$words = preg_split('/\s+/', trim((string) ($section->title ?: $site->resolvedName())));
$lastWord = count($words) > 1 ? array_pop($words) : null;
@endphp
<div class="journey-section" id="{{ $sectionAnchor ?? $section->key }}">
@if($preview && !$section->is_active)<p class="demo-note shell">Section nonaktif</p>@endif
@php
$photos = [
    ['file' => 'depan', 'alt' => 'Gedung PT Globalindo Thamrin Jaya dari sisi depan', 'width' => 1568, 'height' => 882],
    ['file' => 'kerja', 'alt' => 'Tim mengoperasikan mesin cetak di area produksi', 'width' => 1568, 'height' => 1176],
    ['file' => 'depan1', 'alt' => 'Area depan fasilitas produksi dengan kanopi', 'width' => 1568, 'height' => 1176],
    ['file' => 'kerja1', 'alt' => 'Gudang dengan tumpukan kardus dan rak penyimpanan', 'width' => 1568, 'height' => 1176],
    ['file' => 'room', 'alt' => 'Lobi gedung dengan tangga dan area tunggu', 'width' => 1568, 'height' => 1176],
];
@endphp
<section class="ph-hero" data-ph-hero aria-roledescription="carousel" aria-label="Galeri foto perusahaan">
<div class="ph-slides" aria-hidden="true">
@foreach($photos as $photo)
<div @class(['ph-slide', 'is-active' => $loop->first]) data-ph-slide><img src="{{ asset('images/portal/'.$photo['file'].'.webp') }}" alt="" width="{{ $photo['width'] }}" height="{{ $photo['height'] }}" decoding="async" @if($loop->first) fetchpriority="high" @else fetchpriority="low" loading="lazy" @endif></div>
@endforeach
</div>
<div class="ph-shade" aria-hidden="true"></div>
<div class="shell ph-inner">
<div class="ph-copy">
<span class="ph-eyebrow">{{ $site->resolvedName() }}</span>
<{{ $headingTag }} class="ph-title">Solusi kemasan <span>&amp; industri rokok</span> terpadu</{{ $headingTag }}>
<i class="ph-line" aria-hidden="true"></i>
<p>{{ $total ?: 6 }} perusahaan di bawah satu grup, melayani material rokok, kemasan cetak, mesin tembakau, serta karton dan converting untuk kebutuhan industri Anda.</p>
<div class="ph-actions"><a class="ph-btn" href="#unit-usaha">Jelajahi unit usaha <span aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M6 13l6 6 6-6"/></svg></span></a><a class="ph-btn is-ghost" href="#facilities">Lihat fasilitas</a></div>
</div>
<div class="ph-side">
<div class="ph-dots" role="group" aria-label="Pilih foto">@foreach($photos as $photo)<button type="button" @class(['is-active' => $loop->first]) data-ph-dot aria-label="Foto {{ $loop->iteration }}: {{ $photo['alt'] }}" @if($loop->first) aria-current="true" @endif></button>@endforeach</div>
</div>
</div>
</section>
@php
$photoGallery = [
    ['file' => 'depan', 'title' => 'Gedung Globalindo', 'description' => 'Area kantor dan fasilitas PT Globalindo Thamrin Jaya.'],
    ['file' => 'kerja', 'title' => 'Aktivitas produksi', 'description' => 'Mesin cetak dan tim yang bekerja di area produksi.'],
    ['file' => 'kerja1', 'title' => 'Area pergudangan', 'description' => 'Ruang penyimpanan produk dan material.'],
];
$photosByFile = collect($photos)->keyBy('file');
$clientUnits = $records->filter(fn ($unit) => $unit->site?->logo_path)->values();
@endphp
<section class="pa-section" id="facilities" aria-labelledby="facilities-title">
<div class="shell">
<div class="pa-head" data-reveal><h2 id="facilities-title">Sekilas fasilitas</h2><p>Dokumentasi gedung, aktivitas produksi, dan area pergudangan.</p></div>
<div class="pa-grid">
@foreach($photoGallery as $item)
@php
$photo = $photosByFile[$item['file']];
@endphp
<article class="pa-card" data-reveal>
<img class="pa-photo" src="{{ asset('images/portal/'.$photo['file'].'.webp') }}" alt="" width="{{ $photo['width'] }}" height="{{ $photo['height'] }}" loading="lazy" decoding="async">
<div class="pa-copy"><h3>{{ $item['title'] }}</h3><p>{{ $item['description'] }}</p></div>
</article>
@endforeach
</div>
</div>
</section>
@if($clientUnits->isNotEmpty())
<section class="pc-section" id="client" aria-labelledby="client-title">
<div class="shell">
<h2 class="pc-title" id="client-title" data-reveal>Dipercaya oleh perusahaan-perusahaan terkemuka</h2>
<div class="pc-wrap" data-pc>
<button type="button" class="pc-nav" data-pc-prev aria-label="Sebelumnya"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg></button>
<ul class="pc-track" data-pc-track tabindex="0" aria-label="Logo klien">
@foreach($clientUnits as $unit)<li><img src="{{ \App\Actions\Cms\MediaManager::url($unit->site->logo_path) }}" alt="{{ $unit->site->logo_alt ?: $unit->name }}" loading="lazy"></li>@endforeach
</ul>
<button type="button" class="pc-nav" data-pc-next aria-label="Berikutnya"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg></button>
</div>
</div>
</section>
@endif
@if($driveId = config('portal_video.drive_id'))
<section class="pv-section" id="profil" aria-labelledby="profil-title">
<div class="shell">
<div class="pv-head" data-reveal><span class="pg-eyebrow">Company profile</span><h2 class="pg-title" id="profil-title">Mengenal <span class="pj-grad">Thamrin Jaya Group</span></h2></div>
<div class="pv-frame" data-reveal data-pv data-src="https://drive.google.com/file/d/{{ $driveId }}/preview">
<button type="button" class="pv-play" data-pv-play aria-label="Putar video {{ config('portal_video.title') }}" style="--pv-img:url('{{ asset('images/portal/'.config('portal_video.poster').'.webp') }}')"><span class="pv-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="30" height="30" fill="currentColor"><path d="M8 5v14l11-7z"/></svg></span><span class="pv-cap">Putar video profil perusahaan</span></button>
<noscript><a class="pv-fallback" href="https://drive.google.com/file/d/{{ $driveId }}/view" target="_blank" rel="noopener noreferrer">Tonton video di Google Drive</a></noscript>
</div>
</div>
</section>
@endif
@if($records->isEmpty())
<p class="empty-state">Informasi unit bisnis sedang diperbarui.</p>
@else
<section class="pg-units" id="unit-usaha" aria-labelledby="unit-usaha-title">
<noscript><style>.pg-card{opacity:1!important;transform:none!important}</style></noscript>
<div class="shell">
<div class="pg-head" data-reveal>
<span class="pg-eyebrow">Unit usaha</span>
<h2 class="pg-title" id="unit-usaha-title">Unit usaha <span class="pj-grad">kami</span></h2>
<p>{{ $total }} perusahaan di bawah {{ $site->resolvedName() }}, masing-masing menekuni bidangnya sendiri.</p>
</div>
<div class="pg-grid" data-unit-grid>
@foreach($records as $unit)
@php
$accent = preg_match('/^#[a-fA-F0-9]{6}$/', $unit->site?->primary_color ?? '') ? $unit->site->primary_color : 'var(--red)';
$logo = \App\Actions\Cms\MediaManager::url($unit->site?->logo_path);
$photo = \App\Actions\Cms\MediaManager::url($unit->gateway_image_path ?: $unit->banner_path) ?: asset('images/'.$unit->illustration.'.svg');
@endphp
<article class="pg-card" id="company-{{ $unit->id }}" style="--c: {{ $accent }}; --n: {{ $loop->index % 3 }}" data-reveal>
<div class="pg-photo"><img src="{{ $photo }}" alt="{{ $unit->sector }}" width="640" height="400" loading="lazy" decoding="async"></div>
<div @class(['pg-logo', 'is-dark' => $unit->site?->appearance() !== 'light'])>@if($logo)<img src="{{ $logo }}" alt="{{ $unit->site->logo_alt ?: $unit->name }}" loading="lazy">@else<span aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($unit->short_name, 0, 2)) }}</span>@endif</div>
<div class="pg-body">
<span class="pg-no" aria-hidden="true">{{ $pad($loop->iteration) }}</span>
<span class="pg-sector">{{ $unit->sector }}</span>
<h3>{{ $unit->short_name }}</h3>
<p class="pg-name">{{ $unit->name }}</p>
<p class="pg-sum">{{ $unit->summary }}</p>
<a class="pg-link" href="{{ route('company.show', $unit->slug) }}"><span>Lihat profil</span><i aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></i></a>
</div>
</article>
@endforeach
</div>
</div>
</section>
@endif
</div>
