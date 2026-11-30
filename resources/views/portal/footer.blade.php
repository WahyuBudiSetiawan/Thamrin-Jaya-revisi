@php
$content ??= app(\App\Actions\Cms\PublicContent::class);
$subsidiaryLayout = $site->company_id !== null;
$company ??= $site->company;
$contact ??= $site->resolvedContactDetails();
$contactEmail ??= (filter_var($contact['email'] ?? '', FILTER_VALIDATE_EMAIL) ? $contact['email'] : null);
$socialLinks ??= collect($site->social_links ?? [])->filter(fn ($url): bool => $url && preg_match('#^https?://#i', $url) && filter_var($url, FILTER_VALIDATE_URL));
$footerWhatsapp = ($subsidiaryLayout ? ($contact['whatsapp'] ?? null) : null) ?: config('contacts.whatsapp.0.number');

$logoPath = $site->logo_path;
if ($logoPath && $site->appearance() !== 'dark' && str_ends_with($logoPath, '-light.webp')) {
    $darkTwin = str_replace('-light.webp', '.webp', $logoPath);
    if (is_file(public_path($darkTwin))) {
        $logoPath = $darkTwin;
    }
}
$footerLogo = \App\Actions\Cms\MediaManager::url($logoPath) ?: (! $subsidiaryLayout ? asset('images/logo.webp') : null);
$footerCompanies = $content->companies();
$groupPhones = config('contacts.whatsapp', []);
$groupPhoneNumbers = collect($groupPhones)->pluck('number')->map(fn ($phone): string => preg_replace('/\D/', '', (string) $phone));
$sitePhone = trim((string) ($contact['phone'] ?? ''));
$normalizedSitePhone = preg_replace('/\D/', '', $sitePhone);
$siteAddress = trim((string) ($contact['address'] ?? ''));
$footerTagline = $site->footer_description ?: ($company?->tagline ?: 'Menghubungkan keahlian. Menciptakan peluang bersama.');
$footerUrl = $subsidiaryLayout && $company ? route('company.show', $company->slug) : route('home');
$waMessage = urlencode('Halo '.$site->resolvedName().', saya ingin bertanya lebih lanjut mengenai layanan Anda.');
@endphp
<footer class="tj-footer" style="--tj-art:url('{{ asset('images/ilustrasi-footer.svg') }}')">
  <div class="tj-footer__top">
    <a href="{{ $footerUrl }}" class="tj-footer__brand">
      @if($footerLogo)<img class="tj-logo" src="{{ $footerLogo }}" alt="" loading="lazy" decoding="async">@endif
      <span class="tj-footer__brand-copy">
        <strong>{{ $site->resolvedName() }}</strong>
        <span>{{ $footerTagline }}</span>
      </span>
    </a>

    @if(!empty($footerMenu))
    <nav class="tj-footer__nav" aria-label="Navigasi footer">
      @include('portal.dynamic-menu', ['nodes' => $footerMenu])
    </nav>
    @endif

    @if($footerWhatsapp)
    <a class="tj-footer__wa" target="_blank" rel="noopener noreferrer" href="https://wa.me/{{ $footerWhatsapp }}?text={{ $waMessage }}">
      Hubungi kami via WhatsApp <span aria-hidden="true">→</span>
    </a>
    @endif
  </div>

  @if($footerCompanies->isNotEmpty())
  <nav class="tj-footer__network" aria-label="Unit usaha">
    <span>Unit Usaha</span>
    @foreach($footerCompanies as $unit)
    <a href="{{ route('company.show', $unit->slug) }}" @if($company?->id === $unit->id) aria-current="page" @endif>{{ $unit->short_name }}</a>
    @endforeach
  </nav>
  @endif

  <div class="tj-footer__bottom">
    <span class="tj-footer__copy">© {{ date('Y') }} {{ $site->copyright_text ?: $site->resolvedName() }}</span>
    <div class="tj-footer__contacts">
      @if(!$subsidiaryLayout)
        @foreach($groupPhones as $groupPhone)
        <a href="tel:+{{ $groupPhone['number'] }}">{{ $groupPhone['display'] }}</a>
        @endforeach
        @if($sitePhone && !$groupPhoneNumbers->contains($normalizedSitePhone))
        <a href="tel:{{ preg_replace('/[^0-9+]/', '', $sitePhone) }}">{{ $sitePhone }}</a>
        @endif
      @elseif($sitePhone)
      <a href="tel:{{ preg_replace('/[^0-9+]/', '', $sitePhone) }}">{{ $sitePhone }}</a>
      @endif
      @if($contactEmail)<a href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a>@endif
    </div>
    @if($socialLinks->isNotEmpty())
    <nav class="tj-footer__social" aria-label="Media sosial">
      @foreach($socialLinks as $label => $url)
      <a href="{{ $url }}" target="_blank" rel="noopener noreferrer">{{ ucfirst($label) }} <span aria-hidden="true">↗</span></a>
      @endforeach
    </nav>
    @endif
  </div>
  @if($siteAddress)<p class="tj-footer__address">{{ $siteAddress }}</p>@endif
</footer>
