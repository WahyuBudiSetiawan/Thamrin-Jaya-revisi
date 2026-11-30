// Sinkronisasi validasi form (:user-invalid) dengan ARIA dan fallback browser lama.
const controls = [...document.querySelectorAll('input, select, textarea')].filter(el => el.type !== 'hidden');
if (controls.length) {
    const supportsUserInvalid = window.CSS?.supports?.('selector(:user-invalid)') ?? false;
    const supportsHas = window.CSS?.supports?.('selector(:has(a))') ?? false;
    const dirtyState = new WeakMap();
    const flagged = new WeakSet();
    const announced = new WeakSet();

    const announcer = document.createElement('div');
    announcer.setAttribute('aria-live', 'polite');
    announcer.classList.add('visually-hidden');
    document.body?.append(announcer);
    let announceTimer;
    let announcedField;

    const linkError = (el, shown) => {
        const errorId = el.dataset.error;
        if (!errorId) return;
        const ids = (el.getAttribute('aria-describedby') || '').split(/\s+/).filter(id => id && id !== errorId);
        if (shown) ids.push(errorId);
        if (ids.length) el.setAttribute('aria-describedby', ids.join(' '));
        else el.removeAttribute('aria-describedby');
    };

    const setClientErrorText = (el, message) => {
        const errorId = el.dataset.error;
        if (!errorId) return;
        const errorEl = document.getElementById(errorId);
        if (!errorEl) return;
        errorEl.textContent = message ? `Periksa isian: ${message}` : '';
    };

    const spokenText = node => {
        const copy = node.cloneNode(true);
        copy.querySelectorAll('[aria-hidden="true"]').forEach(n => n.remove());
        return copy.textContent.replace(/\s+/g, ' ').trim();
    };

    const announceError = el => {
        const error = el.dataset.error ? document.getElementById(el.dataset.error) : null;
        if (!error || !error.textContent.trim()) return;
        const label = el.labels?.[0] ? `${spokenText(el.labels[0])}: ` : '';
        clearTimeout(announceTimer);
        announcer.textContent = '';
        announcedField = el;
        announceTimer = setTimeout(() => {
            announcer.textContent = label + spokenText(error);
        }, 500);
    };

    const syncParentFallback = el => {
        if (supportsHas) return;
        const container = el.closest('.field, .checkbox-row');
        if (!container) return;
        const hasError = Boolean(container.querySelector(':is(:user-invalid, .user-invalid-fallback)'));
        container.classList.toggle('has-error-fallback', hasError);
    };

    const isElementInvalid = el => {
        if (supportsUserInvalid) return el.matches(':user-invalid');
        const state = dirtyState.get(el);
        return Boolean(state?.hasInteracted && state?.hasBlurred && !el.validity.valid);
    };

    const syncField = (el, announce = false) => {
        if (!el?.matches?.('input, select, textarea') || el.type === 'hidden') return;
        const invalid = isElementInvalid(el);
        if (!supportsUserInvalid) {
            const state = dirtyState.get(el);
            const active = Boolean(state?.hasInteracted && state?.hasBlurred);
            el.classList.toggle('user-invalid-fallback', active && !el.validity.valid);
            el.classList.toggle('user-valid-fallback', active && el.validity.valid);
        }
        syncParentFallback(el);

        if (invalid) {
            setClientErrorText(el, el.validationMessage);
            if (announce && !announced.has(el)) {
                announceError(el);
                announced.add(el);
            }
            el.setAttribute('aria-invalid', 'true');
            linkError(el, true);
            flagged.add(el);
        } else if (flagged.has(el) || el.getAttribute('aria-invalid') !== 'true') {
            setClientErrorText(el, '');
            el.setAttribute('aria-invalid', 'false');
            linkError(el, false);
            flagged.delete(el);
            announced.delete(el);
            if (announcedField === el) {
                clearTimeout(announceTimer);
                announcer.textContent = '';
            }
        }
    };

    controls.forEach(el => {
        if (el.getAttribute('aria-invalid') !== 'true') {
            el.setAttribute('aria-invalid', 'false');
        }
    });

    document.addEventListener('blur', event => {
        const el = event.target;
        if (!el?.matches?.('input, select, textarea') || el.type === 'hidden') return;
        if (!supportsUserInvalid) {
            const state = dirtyState.get(el) || { hasInteracted: false, hasBlurred: false };
            state.hasBlurred = true;
            dirtyState.set(el, state);
        }
        syncField(el, true);
    }, true);

    document.addEventListener('input', event => {
        const el = event.target;
        if (!el?.matches?.('input, select, textarea') || el.type === 'hidden') return;
        if (!supportsUserInvalid) {
            const state = dirtyState.get(el) || { hasInteracted: false, hasBlurred: false };
            state.hasInteracted = true;
            dirtyState.set(el, state);
        }
        if (el.hasAttribute('aria-invalid') || flagged.has(el)) {
            syncField(el, false);
        }
    });

    document.addEventListener('change', event => {
        const el = event.target;
        if (!el?.matches?.('input, select, textarea') || el.type === 'hidden') return;
        if (!supportsUserInvalid) {
            const state = dirtyState.get(el) || { hasInteracted: false, hasBlurred: false };
            state.hasInteracted = true;
            if (el.type === 'checkbox' || el.tagName === 'SELECT') state.hasBlurred = true;
            dirtyState.set(el, state);
        }
        syncField(el, true);
    }, true);

    document.addEventListener('invalid', event => {
        const el = event.target;
        if (!el?.matches?.('input, select, textarea') || el.type === 'hidden') return;
        if (!supportsUserInvalid) {
            dirtyState.set(el, { hasInteracted: true, hasBlurred: true });
        }
        announced.add(el);
        syncField(el, false);
    }, true);

    document.addEventListener('reset', event => {
        const form = event.target;
        setTimeout(() => {
            [...(form?.elements || [])].forEach(el => {
                dirtyState.delete(el);
                el.classList.remove('user-invalid-fallback', 'user-valid-fallback');
                el.closest('.field, .checkbox-row')?.classList.remove('has-error-fallback');
                if (el.matches?.('input, select, textarea') && el.type !== 'hidden') {
                    setClientErrorText(el, '');
                    el.setAttribute('aria-invalid', 'false');
                    linkError(el, false);
                    flagged.delete(el);
                    announced.delete(el);
                }
            });
        });
    }, true);
}
