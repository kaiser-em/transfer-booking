/**
 * Elite Transfer Booking — Checkout : dropdown custom Occasion avec icônes
 *
 * Affiche un .etb-luxury-select (trigger + menu) pour l'occasion, tandis que
 * le <select> natif #etb-chk-occasion-select reste la source de vérité (formulaire,
 * sessionStorage, code per-leg). Sur mobile (pointer: coarse) le custom est masqué
 * et le select natif s'affiche.
 *
 * Contexte partagé : voir checkout/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.checkout.register('occasion-select', function (ctx) {
        const { checkoutRoot, occasionSelect } = ctx;
        if (!occasionSelect) return;

        const triggerEl  = checkoutRoot.querySelector('#etb-occasion-trigger');
        const wrapperEl  = checkoutRoot.querySelector('#etb-occasion-custom-select');
        const menuEl     = wrapperEl ? wrapperEl.querySelector('.etb-occasion-options') : null;
        if (!triggerEl || !menuEl) {
            console.warn('Occasion selector elements not found');
            console.error('Missing elements:', { triggerEl, wrapperEl, menuEl });
            return;
        }

        // ════════════════════════════════════════════════════════════════════════
        // AIDEURS
        // ════════════════════════════════════════════════════════════════════════

        const getIconId = (value) => {
            if (!value) return 'sparkles';
            const map = {
                'Other':       'sparkles',
                'Airport':     'plane',
                'Transfer':    'route',
                'Tour':        'map',
                'Wedding':     'heart',
                'Bachelor':    'martini',
                'Anniversary': 'gift',
                'Sightseeing': 'camera',
                'Wine Tour':   'wine',
                'Shuttle':     'bus',
            };
            return map[value] || 'sparkles';
        };

        const getLabel = (value) => {
            const opt = occasionSelect.querySelector('option[value="' + CSS.escape(value) + '"]');
            return opt ? opt.textContent : value;
        };

        const setTriggerVisual = (value) => {
            if (!triggerEl) return;
            const labelEl = triggerEl.querySelector('.etb-occasion-trigger-label');
            const useEl   = triggerEl.querySelector('.etb-occasion-trigger-icon use');
            const isEmpty = !value;

            triggerEl.dataset.value = value;
            if (labelEl) labelEl.textContent = getLabel(value);
            if (useEl) useEl.setAttribute('href', '#etb-occ-' + getIconId(value));

            // has-value pour le style (bordure or quand sélectionné)
            triggerEl.classList.toggle('has-value', !isEmpty);
        };

        const syncMenuSelection = (value) => {
            if (!menuEl) return;
            menuEl.querySelectorAll('.etb-occasion-option').forEach((opt) => {
                const isSel = opt.dataset.val === value;
                opt.classList.toggle('is-selected', isSel);
                opt.setAttribute('aria-selected', isSel ? 'true' : 'false');
            });
        };

        const closeSelect = () => {
            if (!triggerEl || !menuEl) return;
            triggerEl.classList.remove('is-open');
            triggerEl.setAttribute('aria-expanded', 'false');
            menuEl.hidden = true;
        };

        const openSelect = () => {
            if (!triggerEl || !menuEl) return;
            menuEl.hidden = false;
            triggerEl.classList.add('is-open');
            triggerEl.setAttribute('aria-expanded', 'true');

            const selected = menuEl.querySelector('.etb-luxury-select-option.is-selected') ||
                             menuEl.querySelector('.etb-luxury-select-option');
            if (selected && typeof selected.focus === 'function') selected.focus();
        };

        // ════════════════════════════════════════════════════════════════════════
        // ÉVÉNEMENTS
        // ════════════════════════════════════════════════════════════════════════

        // Clic sur le trigger : ouvre / ferme
        triggerEl.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            if (triggerEl.classList.contains('is-open')) {
                closeSelect();
            } else {
                openSelect();
            }
        });

        // Clic sur une option du menu
        menuEl.addEventListener('click', function (e) {
            const opt = e.target.closest('.etb-occasion-option');
            if (!opt) return;
            e.preventDefault();
            e.stopPropagation();

            const value = opt.dataset.val;
            occasionSelect.value = value;
            occasionSelect.dispatchEvent(new Event('change', { bubbles: true }));

            setTriggerVisual(value);
            syncMenuSelection(value);
            closeSelect();

            if (typeof triggerEl.focus === 'function') triggerEl.focus();
        });

        // Quand le select natif change (autre code, ex. changement de trajet)
        occasionSelect.addEventListener('change', function () {
            const value = occasionSelect.value;
            setTriggerVisual(value);
            syncMenuSelection(value);
        });

        // Fermeture au clic outside
        document.addEventListener('click', function (e) {
            if (!triggerEl.classList.contains('is-open')) return;
            if (e.target.closest('#etb-occasion-custom-select')) return;
            closeSelect();
        });

        // Navigation clavier dans le menu
        document.addEventListener('keydown', function (e) {
            if (!triggerEl.classList.contains('is-open')) return;
            const opts = Array.from(menuEl.querySelectorAll('.etb-occasion-option'));
            if (!opts.length) return;
            const idx = opts.indexOf(document.activeElement);

            if (e.key === 'Escape') {
                e.preventDefault();
                closeSelect();
                if (typeof triggerEl.focus === 'function') triggerEl.focus();
            } else if (e.key === 'ArrowDown') {
                e.preventDefault();
                const next = opts[idx >= 0 && idx < opts.length - 1 ? idx + 1 : 0];
                if (next) next.focus();
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                const prev = idx > 0 ? idx - 1 : opts.length - 1;
                if (opts[prev]) opts[prev].focus();
            } else if (e.key === 'Tab') {
                closeSelect();
            }
        });

        // ═══════════════════════════════════════════════════════════════════════
        // API publique (pour mise à jour programmatique depuis 08-legs.js)
        // ════════════════════════════════════════════════════════════════════════

        ctx.syncOccasionSelect = function (value) {
            if (!occasionSelect) return;
            occasionSelect.value = value || '';
            setTriggerVisual(occasionSelect.value);
            syncMenuSelection(occasionSelect.value);
        };

        // Initialisation : caler le trigger sur la valeur actuelle du select natif
        setTriggerVisual(occasionSelect.value);
        syncMenuSelection(occasionSelect.value);
    });
})(window.etbApp);
