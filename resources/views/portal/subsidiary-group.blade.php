@php
$groupTitle = $section->title ?: 'The Group';
$groupDescription = $section->subtitle ?: $records->count().' perusahaan di bawah satu grup, masing-masing menekuni bidangnya sendiri.';
@endphp
<section class="cms-section gp-group tg-section" id="{{ $sectionAnchor }}" aria-labelledby="{{ $sectionAnchor }}-title">
<div class="shell">
@if($preview && !$section->is_active)<p class="demo-note">Section nonaktif</p>@endif
<header class="tg-head">
<span class="tg-eyebrow">Bagian dari Thamrin Jaya Group</span>
<h2 class="tg-title" id="{{ $sectionAnchor }}-title">@if($groupTitle === 'The Group')The <span>Group</span>@else{{ $groupTitle }}@endif</h2>
<p>{{ $groupDescription }}</p>
</header>
<div class="gp-group-grid tg-grid">
@forelse($records as $unit)
@php
$unitAccent = preg_match('/^#[a-fA-F0-9]{6}$/', $unit->site?->primary_color ?? '') ? $unit->site->primary_color : 'var(--red)';
$unitLogo = \App\Actions\Cms\MediaManager::url($unit->site?->logo_path);
$unitDescription = $unit->summary ?: ($unit->tagline ?: 'Kenali profil dan layanan '.$unit->short_name.'.');
$isCurrentUnit = $company?->is($unit) ?? false;
@endphp
<a class="gp-group-unit tg-card{{ $isCurrentUnit ? ' is-current' : '' }}" href="{{ route('company.show', $unit->slug) }}" style="--tg-brand: {{ $unitAccent }};" @if($isCurrentUnit) aria-current="page" @endif>
@if($isCurrentUnit)<span class="tg-badge">Anda di sini</span>@endif
<div class="gp-unit-logo tg-logo {{ $unit->site?->appearance() === 'light' ? 'on-light' : 'on-dark' }}">
@if($unitLogo)<img src="{{ $unitLogo }}" alt="" loading="lazy" decoding="async">@else<strong aria-hidden="true">{{ $unit->short_name }}</strong>@endif
</div>
<span class="cms-kicker tg-cat">{{ $unit->sector }}</span>
<h3>{{ $unit->name }}</h3>
<p class="tg-summary">{{ $unitDescription }}</p>
<span class="tg-go">{{ $isCurrentUnit ? 'Halaman ini' : 'Lihat profil' }} <span aria-hidden="true">→</span></span>
</a>
@empty<p class="empty-state">Informasi unit bisnis sedang diperbarui.</p>@endforelse
</div>
</div>
</section>
