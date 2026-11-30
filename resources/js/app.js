import './showcase';
import './navbar';
import './portal-hero';
import './forms';

const menuToggle = document.querySelector('[data-menu-toggle]');
const navigation = document.querySelector('#navigation');
menuToggle?.addEventListener('click', () => {
    const open = menuToggle.getAttribute('aria-expanded') !== 'true';
    menuToggle.setAttribute('aria-expanded', String(open));
    navigation.classList.toggle('is-open', open);
});

const homeAdminShortcut = document.querySelector('[data-admin-shortcut]');
if (homeAdminShortcut) {
    let logoClickCount = 0;
    let logoClickReset;

    homeAdminShortcut.addEventListener('click', event => {
        if (
            event.button !== 0
            || event.metaKey
            || event.ctrlKey
            || event.shiftKey
            || event.altKey
            || event.detail === 0
        ) {
            return;
        }

        event.preventDefault();
        logoClickCount += 1;
        window.clearTimeout(logoClickReset);

        if (logoClickCount >= 2) {
            window.location.assign(homeAdminShortcut.dataset.adminShortcut);
            return;
        }

        window.scrollTo(0, 0);
        logoClickReset = window.setTimeout(() => {
            logoClickCount = 0;
        }, 450);
    });
}

navigation?.querySelectorAll('a').forEach(link => link.addEventListener('click', () => {
    navigation.classList.remove('is-open');
    menuToggle?.setAttribute('aria-expanded', 'false');
}));

const megaMenus = [...document.querySelectorAll('.mega-menu')];
document.addEventListener('click', event => {
    megaMenus.forEach(menu => {
        if (!menu.contains(event.target)) menu.open = false;
    });
});
document.addEventListener('keydown', event => {
    if (event.key === 'Escape') {
        const menu = megaMenus.filter(menu => menu.open).at(-1);
        if (menu) { menu.open = false; menu.querySelector('summary').focus(); }
        if (navigation?.classList.contains('is-open')) {
            navigation.classList.remove('is-open');
            menuToggle?.setAttribute('aria-expanded', 'false');
            menuToggle?.focus();
        }
    }
});

let supportsDisplayTransition;
function canTransitionDisplay() {
    if (supportsDisplayTransition !== undefined) return supportsDisplayTransition;
    if (!window.CSS?.supports?.('transition-behavior', 'allow-discrete') || !document.body) {
        return false;
    }
    const probe = document.createElement('div');
    probe.style.cssText = 'transition: display 1s allow-discrete !important; display: block;';
    document.body.appendChild(probe);
    getComputedStyle(probe).display;
    probe.style.display = 'none';
    supportsDisplayTransition = getComputedStyle(probe).display === 'block';
    probe.remove();
    return supportsDisplayTransition;
}

function supportsTopLayerExit() {
    return Boolean(window.CSS?.supports?.('overlay', 'auto') && canTransitionDisplay());
}

async function closeTopLayer(element, closeFn) {
    if (matchMedia('(prefers-reduced-motion: reduce)').matches || supportsTopLayerExit()) {
        closeFn();
        return;
    }
    element.setAttribute('data-closing', '');
    const animations = element.getAnimations({ subtree: true });
    if (animations.length > 0) {
        await Promise.race([
            Promise.allSettled(animations.map(a => a.finished)),
            new Promise(resolve => setTimeout(resolve, 1500)),
        ]);
    }
    if (!element.hasAttribute('data-closing')) return;
    element.removeAttribute('data-closing');
    closeFn();
}

document.querySelectorAll('[data-open-dialog]').forEach(button => {
    button.addEventListener('click', () => {
        const dialog = document.getElementById(button.dataset.openDialog);
        if (!dialog) return;
        dialog.removeAttribute('data-closing');
        dialog.showModal();
    });
});

const supportsClosedBy = 'closedBy' in HTMLDialogElement.prototype;
document.querySelectorAll('dialog').forEach(dialog => {
    dialog.querySelector('[data-close-dialog]')?.addEventListener('click', () => {
        closeTopLayer(dialog, () => dialog.close());
    });
    dialog.addEventListener('cancel', event => {
        event.preventDefault();
        closeTopLayer(dialog, () => dialog.close());
    });
    if (!supportsClosedBy) {
        dialog.addEventListener('click', event => {
            if (event.target !== dialog) return;
            const rect = dialog.getBoundingClientRect();
            const isContent = rect.top <= event.clientY
                && event.clientY <= rect.top + rect.height
                && rect.left <= event.clientX
                && event.clientX <= rect.left + rect.width;
            if (!isContent) closeTopLayer(dialog, () => dialog.close());
        });
    }
    dialog.querySelector('[data-inquire]')?.addEventListener('click', event => {
        const subject = document.querySelector('#inquiry-subject');
        if (subject) subject.value = `Inquiry: ${event.currentTarget.dataset.inquire}`;
        dialog.removeAttribute('data-closing');
        dialog.close();
        window.setTimeout(() => subject?.focus({ preventScroll: true }), 100);
    });
});

document.querySelectorAll('[data-product-filter]').forEach(filter => filter.addEventListener('change', event => {
    (filter.closest('[data-catalog]') ?? document).querySelectorAll('[data-category]').forEach(card => {
        card.hidden = event.target.value !== 'all' && card.dataset.category !== event.target.value;
    });
}));

document.querySelectorAll('form[data-confirm]').forEach(form => {
    form.addEventListener('submit', event => {
        if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
});

document.querySelectorAll('[data-video-stage]').forEach(stage => {
    const video = stage.querySelector('video');
    const playButton = stage.querySelector('[data-video-play]');
    if (!video || !playButton) return;

    const updatePlayButton = () => {
        stage.classList.toggle('is-playing', !video.paused && !video.ended);
    };

    playButton.addEventListener('click', async () => {
        try {
            await video.play();
        } catch {
            video.controls = true;
            video.focus();
        }
    });
    video.addEventListener('play', updatePlayButton);
    video.addEventListener('pause', updatePlayButton);
    video.addEventListener('ended', updatePlayButton);
});

import './subsidiary';

// Panel kontak WhatsApp: native Popover API + fallback untuk browser lama.
const supportsPopover = Object.hasOwn(HTMLElement.prototype, 'popover');
document.querySelectorAll('[data-wa-widget]').forEach(widget => {
    const toggle = widget.querySelector('[data-wa-toggle]');
    const panel = widget.querySelector('.wa-panel');
    const closeButton = widget.querySelector('[data-wa-close]');
    if (!toggle || !panel) return;

    if (supportsPopover) {
        panel.addEventListener('beforetoggle', event => {
            if (event.newState === 'open') panel.removeAttribute('data-closing');
        });
        closeButton?.addEventListener('click', event => {
            event.preventDefault();
            closeTopLayer(panel, () => {
                if (panel.matches(':popover-open')) panel.hidePopover();
                toggle.focus();
            });
        });
        return;
    }

    const setOpen = open => {
        panel.classList.toggle('is-open', open);
        toggle.setAttribute('aria-expanded', String(open));
    };
    setOpen(false);
    toggle.addEventListener('click', () => setOpen(!panel.classList.contains('is-open')));
    closeButton?.addEventListener('click', () => { setOpen(false); toggle.focus(); });
    document.addEventListener('click', event => { if (!widget.contains(event.target)) setOpen(false); });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && panel.classList.contains('is-open')) { setOpen(false); toggle.focus(); }
    });
});
