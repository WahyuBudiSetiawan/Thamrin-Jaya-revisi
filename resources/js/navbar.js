// Navbar: CSS scroll-driven animation utama; fallback JS hanya bila belum didukung.
const header = document.querySelector('.cms-header');
const supportsScrollTimeline = window.CSS?.supports?.('(animation-timeline: scroll()) and (animation-range: 0% 100%)') ?? false;
if (header && !supportsScrollTimeline && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
    const update = () => header.classList.toggle('is-scrolled', scrollY > 12);
    addEventListener('scroll', update, { passive: true });
    update();
}
