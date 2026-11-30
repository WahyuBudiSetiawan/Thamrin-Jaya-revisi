// Halaman produk & reveal: CSS scroll-driven animations utama; fallback JS bila belum didukung.
const supportsViewTimeline = window.CSS?.supports?.('(animation-timeline: view()) and (animation-range: entry)') ?? false;
if (!supportsViewTimeline) {
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
    const desktop = matchMedia('(min-width: 821px)');
    const sections = [...document.querySelectorAll('[data-parallax]')];
    const reveals = [...document.querySelectorAll('[data-reveal]')];

    if (reducedMotion.matches || !('IntersectionObserver' in window)) {
        reveals.forEach(element => element.classList.add('is-in'));
    } else {
        const observer = new IntersectionObserver(entries => entries.forEach(entry => {
            if (entry.isIntersecting) { entry.target.classList.add('is-in'); observer.unobserve(entry.target); }
        }), { threshold: 0.2 });
        reveals.forEach(element => observer.observe(element));
    }

    if (sections.length && !reducedMotion.matches) {
        let queued = false;
        const activeSections = new Set();
        const update = () => {
            queued = false;
            if (!desktop.matches) return;
            const height = innerHeight;
            activeSections.forEach(section => {
                const rect = section.getBoundingClientRect();
                if (rect.bottom < -height || rect.top > height * 2) return;
                const progress = (rect.top + rect.height / 2 - height / 2) / height;
                section.querySelector('[data-parallax-bg]')?.style.setProperty('--shift', `${(-progress * 120).toFixed(1)}px`);
                section.querySelector('[data-parallax-float]')?.style.setProperty('--float', `${(progress * 40).toFixed(1)}px`);
            });
        };
        const schedule = () => { if (!queued) { queued = true; requestAnimationFrame(update); } };
        if ('IntersectionObserver' in window) {
            const visibility = new IntersectionObserver(entries => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) activeSections.add(entry.target);
                    else activeSections.delete(entry.target);
                });
                schedule();
            }, { threshold: 0 });
            sections.forEach(section => visibility.observe(section));
        } else {
            sections.forEach(section => activeSections.add(section));
        }
        addEventListener('scroll', schedule, { passive: true });
        addEventListener('resize', schedule);
        update();
    }
}
