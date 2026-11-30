// Hero landing: foto perusahaan berganti halus (cross-fade) dengan zoom pelan. Tidak ada geser/carousel.
const INTERVAL = 6500;

function initHero(hero) {
    const slides = [...hero.querySelectorAll('[data-ph-slide]')];
    const dots = [...hero.querySelectorAll('[data-ph-dot]')];
    if (slides.length < 2) return;

    let current = 0;
    let timer = null;
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');

    function show(next) {
        if (next === current) return;
        slides[current].classList.remove('is-active');
        dots[current]?.classList.remove('is-active');
        dots[current]?.removeAttribute('aria-current');
        current = next;
        slides[current].classList.add('is-active');
        dots[current]?.classList.add('is-active');
        dots[current]?.setAttribute('aria-current', 'true');
    }

    function schedule() {
        clearTimeout(timer);
        if (document.hidden || reduced.matches) return;
        timer = setTimeout(() => { show((current + 1) % slides.length); schedule(); }, INTERVAL);
    }

    dots.forEach((dot, index) => dot.addEventListener('click', () => { show(index); schedule(); }));
    document.addEventListener('visibilitychange', schedule);
    schedule();
}

document.querySelectorAll('[data-ph-hero]').forEach(initHero);

// Carousel logo klien: tombol panah + geser otomatis pelan (berhenti saat disorot/difokus).
document.querySelectorAll('[data-pc]').forEach(wrap => {
    const track = wrap.querySelector('[data-pc-track]');
    const step = () => Math.max(160, track.clientWidth * 0.6);
    const move = dir => {
        const end = track.scrollLeft + track.clientWidth >= track.scrollWidth - 4;
        const behavior = matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
        if (dir > 0 && end) track.scrollTo({ left: 0, behavior });
        else track.scrollBy({ left: dir * step(), behavior });
    };
    wrap.querySelector('[data-pc-prev]').addEventListener('click', () => move(-1));
    wrap.querySelector('[data-pc-next]').addEventListener('click', () => move(1));
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    let paused = false;
    wrap.addEventListener('mouseenter', () => { paused = true; });
    wrap.addEventListener('mouseleave', () => { paused = false; });
    wrap.addEventListener('focusin', () => { paused = true; });
    wrap.addEventListener('focusout', () => { paused = false; });
    setInterval(() => { if (!paused && !document.hidden && track.scrollWidth > track.clientWidth) move(1); }, 3500);
});

// Video Drive dimuat hanya setelah diklik, agar halaman tetap ringan.
document.querySelectorAll('[data-pv]').forEach(frame => {
    frame.querySelector('[data-pv-play]')?.addEventListener('click', () => {
        const iframe = document.createElement('iframe');
        iframe.src = frame.dataset.src;
        iframe.title = 'Video company profile';
        iframe.allow = 'autoplay; fullscreen';
        iframe.allowFullscreen = true;
        iframe.referrerPolicy = 'no-referrer';
        frame.replaceChildren(iframe);
        frame.classList.add('is-playing');
    });
});
