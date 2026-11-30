<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#f6f4ee">
  <meta name="description" content="@yield('description', 'Kenali enam unit bisnis PT Thamrin Jaya Group: kemasan, material, mesin industri, dan digital printing.')">
  <title>@yield('title', 'Thamrin Jaya Group — Bersama, memberi nilai.')</title>
  @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
  <a href="#main" class="skip-link">Langsung ke konten</a>
  <div class="topbar"><div class="shell"><span>PT THAMRIN JAYA GROUP</span><span>Kolaborasi yang menggerakkan bisnis <span aria-hidden="true">↗</span></span></div></div>
  <header class="site-header">
    <div class="shell nav-row">
      <x-brand/>
      <button type="button" class="mobile-toggle" data-menu-toggle aria-controls="navigation" aria-expanded="false">Menu <span>☰</span></button>
      <nav id="navigation" class="navigation" aria-label="Navigasi utama">
        <a href="{{ route('home') }}" @if(request()->routeIs('home')) aria-current="page" @endif>Home</a>
        <a href="{{ route('home') }}#about">About Us</a>
        <details class="mega-menu">
          <summary>Our Businesses <span>⌄</span></summary>
          <div class="mega-panel">
            <span class="eyebrow">TEMUKAN SOLUSI ANDA</span>
            <div class="mega-grid">
              @foreach($navigationCompanies as $unit)
              <a href="{{ route('company.show', $unit->slug) }}"><strong>{{ $unit->short_name }} <span>↗</span></strong><small>{{ $unit->sector }}</small></a>
              @endforeach
            </div>
          </div>
        </details>
        <a class="nav-contact" href="{{ route('home') }}#contact">Let’s Talk <span>↗</span></a>
      </nav>
    </div>
  </header>
  <main id="main">@yield('content')</main>

  @php
    $footerWhatsapp = config('contacts.whatsapp.0.number');
    $footerPhones = config('contacts.whatsapp', []);
    $footerMessage = urlencode('Halo PT Thamrin Jaya Group, saya ingin bertanya lebih lanjut mengenai layanan Anda.');
  @endphp
  <footer class="tj-footer" style="--tj-art:url('{{ asset('images/ilustrasi-footer.svg') }}')">
    <div class="tj-footer__top">
      <a href="{{ route('home') }}" class="tj-footer__brand">
        <img class="tj-logo" src="{{ asset('images/logo.webp') }}" alt="" loading="lazy" decoding="async">
        <span class="tj-footer__brand-copy">
          <strong>PT Thamrin Jaya Group</strong>
          <span>Menghubungkan keahlian. Menciptakan peluang bersama.</span>
        </span>
      </a>

      <nav class="tj-footer__nav" aria-label="Footer">
        <a href="{{ route('home') }}">Home</a>
        <a href="{{ route('home') }}#about">About Us</a>
        <a href="{{ route('home') }}#businesses">Our Businesses</a>
        <a href="{{ route('home') }}#contact">Contact</a>
      </nav>

      @if($footerWhatsapp)
      <a class="tj-footer__wa" target="_blank" rel="noopener noreferrer" href="https://wa.me/{{ $footerWhatsapp }}?text={{ $footerMessage }}">
        Hubungi kami via WhatsApp <span aria-hidden="true">→</span>
      </a>
      @endif
    </div>

    @if($navigationCompanies->isNotEmpty())
    <nav class="tj-footer__network" aria-label="Unit usaha">
      <span>Unit Usaha</span>
      @foreach($navigationCompanies as $unit)
      <a href="{{ route('company.show', $unit->slug) }}">{{ $unit->short_name }}</a>
      @endforeach
    </nav>
    @endif

    <div class="tj-footer__bottom">
      <span class="tj-footer__copy">© {{ date('Y') }} PT Thamrin Jaya Group</span>
      <div class="tj-footer__contacts">
        @foreach($footerPhones as $footerPhone)
        <a href="tel:+{{ $footerPhone['number'] }}">{{ $footerPhone['display'] }}</a>
        @endforeach
      </div>
      <a class="tj-footer__admin" href="{{ route('login') }}">Admin ↗</a>
    </div>
  </footer>
</body>
</html>
