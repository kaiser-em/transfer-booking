/**
 * Elite Transfer Booking — Checkout : Dropdowns personnalisés (Passagers & Bagages)
 *
 * Gère :
 *  1) Le dropdown personnalisé Passagers (.etb-pax-custom-select ↔ #etb-chk-pax-input)
 *  2) Le bouton "Add Bags" / aperçu "9S, 4L" et le popup #etb-bags-modal
 *     avec ses 2 dropdowns personnalisés (Small / Large, 0→20)
 *  3) Positionnement intelligent (fixed + auto-flip haut/bas) pour éviter tout
 *     rognage par les conteneurs à défilement, et navigation clavier complète.
 *
 * Les valeurs des bagages vivent dans des champs cachés soumis avec le formulaire :
 *   Small  → #etb-chk-cabin-bag-input   (name etb_cabin_bag_count)
 *   Large  → #etb-chk-bag-input         (name etb_luggage_count)
 *   (Le champ Medium reste présent à 0 pour compatibilité avec les anciennes données.)
 *
 * Contexte partagé : voir checkout/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.checkout.register('bags-modal', function (ctx) {
        const { etbT } = etbApp.utils;
        const {
            checkoutRoot, paxInputEl,
            babySeatInput, boosterSeatInput,
            bagsTriggerBtn, bagsPreviewEl, bagsModalEl, bagsSegmentEl,
            bagsSaveBtn, bagsClearBtn,
            bagInputEl, cabinBagInputEl
        } = ctx;

        const bagsTotalEl = checkoutRoot.querySelector('#etb-bags-total');

        // Le popup bagages est porté dans document.body à l'ouverture (voir openModal)
        // pour échapper au containing block créé par le backdrop-filter de #etb-checkout-app
        // (sinon position:fixed se cale sur toute la page et le popup s'affiche hors écran).
        // On doit donc chercher ses éléments internes dans la racine ET dans le modal.
        const scopeRoots = () => (bagsModalEl ? [checkoutRoot, bagsModalEl] : [checkoutRoot]);
        const scopedQuery = (sel) => {
            for (const root of scopeRoots()) {
                const found = root.querySelector(sel);
                if (found) return found;
            }
            return null;
        };
        const scopedQueryAll = (sel) => {
            const out = [];
            scopeRoots().forEach((root) => {
                root.querySelectorAll(sel).forEach((el) => {
                    if (!out.includes(el)) out.push(el);
                });
            });
            return out;
        };
        const inScope = (el) => !!el && scopeRoots().some((root) => root.contains(el));

        const refreshTotal = (state) => {
            if (!bagsTotalEl) return;
            const total = (state.small || 0) + (state.large || 0);
            bagsTotalEl.innerHTML = '<strong>' + total + '</strong> ' + etbT('Bags');
        };

        // Ordre d'affichage de l'aperçu : 9S, 4L
        const BAG_TYPES = [
            { key: 'small',  input: cabinBagInputEl,   short: 'S', label: 'Small Bags' },
            { key: 'large',  input: bagInputEl,        short: 'L', label: 'Large Bags' }
        ];

        const clampQty = (v) => {
            const n = parseInt(v, 10);
            if (isNaN(n) || n < 0) return 0;
            return n > 20 ? 20 : n;
        };

        // ══════════════════════════════════════════════════════════════
        // CONTRÔLEUR UNIFIÉ DES DROPDOWNS PERSONNALISÉS (.etb-luxury-select)
        // ══════════════════════════════════════════════════════════════
        let activeSelect = null;

        const getMenuForSelect = (selectEl) => {
            if (!selectEl) return null;
            return selectEl._portalMenu || selectEl.querySelector('.etb-luxury-select-menu');
        };

        const positionMenu = (selectEl, menu) => {
            const trigger = selectEl.querySelector('.etb-luxury-select-trigger');
            if (!trigger || !menu) return;

            const rect = trigger.getBoundingClientRect();
            const gap  = 6;
            const menuWidth = Math.max(rect.width, 96);
            const maxMenuHeight = 220;

            menu.style.position  = 'fixed';
            menu.style.width     = menuWidth + 'px';
            menu.style.left      = Math.max(8, Math.min(rect.right - menuWidth, window.innerWidth - menuWidth - 8)) + 'px';

            const naturalHeight = Math.min(maxMenuHeight, menu.scrollHeight || maxMenuHeight);
            const spaceBelow = window.innerHeight - rect.bottom - gap - 12;
            const spaceAbove = rect.top - gap - 12;
            const openUp = spaceBelow < naturalHeight && spaceAbove > spaceBelow;
            const availableHeight = Math.max(100, Math.min(maxMenuHeight, openUp ? spaceAbove : spaceBelow));

            menu.style.maxHeight = availableHeight + 'px';

            if (openUp) {
                menu.style.top    = 'auto';
                menu.style.bottom = (window.innerHeight - rect.top + gap) + 'px';
                menu.dataset.placement = 'top';
            } else {
                menu.style.bottom = 'auto';
                menu.style.top    = (rect.bottom + gap) + 'px';
                menu.dataset.placement = 'bottom';
            }
        };

        const closeSelect = (selectEl) => {
            if (!selectEl) return;
            const trigger = selectEl.querySelector('.etb-luxury-select-trigger');
            const menu    = getMenuForSelect(selectEl);
            selectEl.classList.remove('is-open');
            if (trigger) trigger.setAttribute('aria-expanded', 'false');
            if (menu) {
                menu.hidden = true;
                menu.style.top = '';
                menu.style.bottom = '';
                menu.style.left = '';
                menu.style.width = '';
                menu.style.maxHeight = '';
                delete menu.dataset.placement;
                if (menu.parentNode === document.body) {
                    selectEl.appendChild(menu);
                }
            }
            if (activeSelect === selectEl) activeSelect = null;
        };

        const closeAllSelects = (exceptEl) => {
            scopedQueryAll('.etb-luxury-select.is-open').forEach((el) => {
                if (el !== exceptEl) closeSelect(el);
            });
            if (!exceptEl) activeSelect = null;
        };

        const openSelect = (selectEl) => {
            if (!selectEl) return;
            const trigger = selectEl.querySelector('.etb-luxury-select-trigger');
            const menu    = getMenuForSelect(selectEl);
            if (!trigger || !menu) return;

            closeAllSelects(selectEl);

            // Portail vers document.body pour que position:fixed soit toujours relatif au viewport
            // (sans être affecté par transform / backdrop-filter / overflow:hidden des cartes/modals)
            selectEl._portalMenu = menu;
            menu._ownerSelect = selectEl;
            if (menu.parentNode !== document.body) {
                document.body.appendChild(menu);
            }

            menu.hidden = false;
            positionMenu(selectEl, menu);

            selectEl.classList.add('is-open');
            trigger.setAttribute('aria-expanded', 'true');
            activeSelect = selectEl;

            const selected = menu.querySelector('.etb-luxury-select-option.is-selected') || menu.querySelector('.etb-luxury-select-option');
            if (selected) {
                selected.scrollIntoView({ block: 'nearest' });
                if (typeof selected.focus === 'function') selected.focus();
            }
        };

        const setSelectVisualValue = (selectEl, value, markPositive) => {
            if (!selectEl) return;
            const valStr  = String(value);
            const valueEl = selectEl.querySelector('.etb-luxury-select-value');
            const menu    = getMenuForSelect(selectEl);
            const options = menu ? menu.querySelectorAll('.etb-luxury-select-option') : [];
            selectEl.dataset.value = valStr;
            if (valueEl) valueEl.textContent = valStr;
            if (markPositive) {
                selectEl.classList.toggle('has-value', parseInt(valStr, 10) > 0);
            }
            options.forEach((opt) => {
                const isSel = opt.dataset.value === valStr;
                opt.classList.toggle('is-selected', isSel);
                opt.setAttribute('aria-selected', isSel ? 'true' : 'false');
            });
        };

        // Délégation globale sur document (les menus ouverts sont portés dans document.body)
        document.addEventListener('click', function (e) {
            const trigger = e.target.closest('.etb-luxury-select-trigger');
            if (trigger && inScope(trigger)) {
                e.preventDefault();
                e.stopPropagation();
                const selectEl = trigger.closest('.etb-luxury-select');
                if (selectEl.classList.contains('is-open')) {
                    closeSelect(selectEl);
                } else {
                    openSelect(selectEl);
                }
                return;
            }

            const opt = e.target.closest('.etb-luxury-select-option');
            if (opt) {
                const menu = opt.closest('.etb-luxury-select-menu');
                const selectEl = (menu && menu._ownerSelect) || opt.closest('.etb-luxury-select');
                if (selectEl && inScope(selectEl)) {
                    e.preventDefault();
                    e.stopPropagation();
                    const val = opt.dataset.value;

                    if (selectEl.classList.contains('etb-pax-custom-select')) {
                        const maxPax = parseInt(paxInputEl && paxInputEl.dataset.max, 10) || 1;
                        const clamped = Math.max(1, Math.min(parseInt(val, 10) || 1, maxPax));
                        setSelectVisualValue(selectEl, clamped, false);
                        closeSelect(selectEl);
                        if (paxInputEl) {
                            paxInputEl.value = String(clamped);
                            paxInputEl.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    } else if (selectEl.classList.contains('etb-bags-custom-select')) {
                        const key = selectEl.dataset.bagType;
                        const clamped = clampQty(val);
                        const t = BAG_TYPES.find((b) => b.key === key);
                        setSelectVisualValue(selectEl, clamped, true);
                        closeSelect(selectEl);
                        if (t && t.input) t.input.value = String(clamped);
                        refreshPreview();
                        refreshTotal(readSelectState());
                    } else if (selectEl.classList.contains('etb-baby-seat-custom-select')) {
                        const maxSeats = parseInt(babySeatInput && babySeatInput.dataset.max, 10) || 2;
                        const clamped = Math.max(0, Math.min(parseInt(val, 10) || 0, maxSeats));
                        setSelectVisualValue(selectEl, clamped, true);
                        closeSelect(selectEl);
                        if (babySeatInput) {
                            babySeatInput.value = String(clamped);
                            babySeatInput.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    } else if (selectEl.classList.contains('etb-booster-seat-custom-select')) {
                        const maxSeats = parseInt(boosterSeatInput && boosterSeatInput.dataset.max, 10) || 3;
                        const clamped = Math.max(0, Math.min(parseInt(val, 10) || 0, maxSeats));
                        setSelectVisualValue(selectEl, clamped, true);
                        closeSelect(selectEl);
                        if (boosterSeatInput) {
                            boosterSeatInput.value = String(clamped);
                            boosterSeatInput.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    }

                    const tr = selectEl.querySelector('.etb-luxury-select-trigger');
                    if (tr && typeof tr.focus === 'function') tr.focus();
                    return;
                }
            }

            if (activeSelect && !e.target.closest('.etb-luxury-select') && !e.target.closest('.etb-luxury-select-menu')) {
                closeAllSelects();
            }
        });

        // Navigation clavier dans les menus ouverts
        document.addEventListener('keydown', function (e) {
            if (!activeSelect) return;
            const menu = getMenuForSelect(activeSelect);
            if (!menu || menu.hidden) return;

            const opts = Array.from(menu.querySelectorAll('.etb-luxury-select-option'));
            if (!opts.length) return;
            const idx = opts.indexOf(document.activeElement);

            if (e.key === 'ArrowDown') {
                e.preventDefault();
                const next = opts[idx >= 0 && idx < opts.length - 1 ? idx + 1 : 0];
                if (next) next.focus();
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                const prev = opts[idx > 0 ? idx - 1 : opts.length - 1];
                if (prev) prev.focus();
            } else if (e.key === 'Home') {
                e.preventDefault();
                opts[0].focus();
            } else if (e.key === 'End') {
                e.preventDefault();
                opts[opts.length - 1].focus();
            } else if (e.key === 'Tab') {
                closeAllSelects();
            }
        });

        // Repositionnement / fermeture au scroll ou resize
        window.addEventListener('resize', () => {
            if (activeSelect) {
                const menu = getMenuForSelect(activeSelect);
                if (menu) positionMenu(activeSelect, menu);
            }
        });
        window.addEventListener('scroll', (e) => {
            if (!activeSelect) return;
            const menu = getMenuForSelect(activeSelect);
            if (menu && (e.target === menu || menu.contains(e.target))) return;
            closeAllSelects();
        }, true);

        // ══════════════════════════════════════════════════════════════
        // SYNCHRONISATION DU DROPDOWN PASSAGERS
        // ══════════════════════════════════════════════════════════════
        const paxCustomEl = checkoutRoot.querySelector('.etb-pax-custom-select');

        ctx.syncPaxCustomSelect = function (val) {
            if (!paxCustomEl) return;
            const maxPax = parseInt(paxInputEl && paxInputEl.dataset.max, 10) || 1;
            const clamped = Math.max(1, Math.min(parseInt(val, 10) || 1, maxPax));
            setSelectVisualValue(paxCustomEl, clamped, false);
        };

        if (paxInputEl) {
            paxInputEl.addEventListener('change', function () {
                ctx.syncPaxCustomSelect(paxInputEl.value);
            });
            ctx.syncPaxCustomSelect(paxInputEl.value);
        }

        // ══════════════════════════════════════════════════════════════
        // SYNCHRONISATION DU DROPDOWN BABY SEAT
// ============================================
const babySeatCustomEl = checkoutRoot.querySelector('.etb-baby-seat-custom-select');

ctx.syncBabySeatCustomSelect = function (val) {
    if (!babySeatCustomEl) return;
    const maxSeats = parseInt(babySeatInput && babySeatInput.dataset.max, 10) || 2;
    const clamped = Math.max(0, Math.min(parseInt(val, 10) || 0, maxSeats));
    setSelectVisualValue(babySeatCustomEl, clamped, true);
};

if (babySeatInput) {
    babySeatInput.addEventListener('change', function () {
        ctx.syncBabySeatCustomSelect(babySeatInput.value);
    });
    ctx.syncBabySeatCustomSelect(babySeatInput.value);
}

// SYNCHRONISATION DU DROPDOWN BOOSTER SEAT
// ============================================
const boosterSeatCustomEl = checkoutRoot.querySelector('.etb-booster-seat-custom-select');

ctx.syncBoosterSeatCustomSelect = function (val) {
    if (!boosterSeatCustomEl) return;
    const maxSeats = parseInt(boosterSeatInput && boosterSeatInput.dataset.max, 10) || 3;
    const clamped = Math.max(0, Math.min(parseInt(val, 10) || 0, maxSeats));
    setSelectVisualValue(boosterSeatCustomEl, clamped, true);
};

if (boosterSeatInput) {
    boosterSeatInput.addEventListener('change', function () {
        ctx.syncBoosterSeatCustomSelect(boosterSeatInput.value);
    });
    ctx.syncBoosterSeatCustomSelect(boosterSeatInput.value);
}

// Recalcul du total (sièges enfants + pourboire) quand une sélection de siège change
const onSeatsChange = function () {
    if (typeof ctx.recalculateTotalWithTip === 'function') {
        const tipPill = checkoutRoot.querySelector('.etb-tip-pill.active');
        const tipPct = tipPill ? (parseInt(tipPill.dataset.tip, 10) || 0) : 0;
        ctx.recalculateTotalWithTip(tipPct);
    }
};
if (babySeatInput) babySeatInput.addEventListener('change', onSeatsChange);
if (boosterSeatInput) boosterSeatInput.addEventListener('change', onSeatsChange);

// LOGIQUE DES BAGAGES & MODAL
        // ══════════════════════════════════════════════════════════════
        const readState = () => {
            const state = {};
            BAG_TYPES.forEach((t) => {
                state[t.key] = t.input ? clampQty(t.input.value) : 0;
            });
            return state;
        };

        const readSelectState = () => {
            const state = {};
            BAG_TYPES.forEach((t) => {
                const cs = scopedQuery('.etb-bags-custom-select[data-bag-type="' + t.key + '"]');
                state[t.key] = cs ? clampQty(cs.dataset.value || 0) : 0;
            });
            return state;
        };

        const writeState = (state) => {
            BAG_TYPES.forEach((t) => {
                if (t.input) t.input.value = String(clampQty(state[t.key]));
            });
        };

        const refreshCustomSelect = (key, value) => {
            const cs = scopedQuery('.etb-bags-custom-select[data-bag-type="' + key + '"]');
            if (!cs) return;
            const v = clampQty(value);
            setSelectVisualValue(cs, v, true);
            closeSelect(cs);
        };

        // ── APERÇU : bouton "Add Bags" ou pilule or "9S, 3M, 4L" ──
        const refreshPreview = () => {
            const state = readState();
            const total = state.small + state.large;

            const sumBag = ctx.sumBag;
            if (sumBag) sumBag.textContent = String(total);

            if (!bagsPreviewEl || !bagsTriggerBtn) return;
            const parts = BAG_TYPES
                .filter((t) => state[t.key] > 0)
                .map((t) => state[t.key] + t.short);

            if (parts.length === 0) {
                bagsPreviewEl.hidden = true;
                bagsPreviewEl.textContent = '';
                bagsTriggerBtn.classList.add('is-empty');
                bagsTriggerBtn.classList.remove('is-filled');
                const emptyEl = bagsTriggerBtn.querySelector('.etb-chk-bags-trigger-empty');
                if (emptyEl) emptyEl.hidden = false;
                const editEl = bagsTriggerBtn.querySelector('.etb-chk-bags-edit');
                if (editEl) editEl.hidden = true;
            } else {
                bagsPreviewEl.hidden = false;
                bagsPreviewEl.textContent = parts.join(', ');
                bagsTriggerBtn.classList.remove('is-empty');
                bagsTriggerBtn.classList.add('is-filled');
                const emptyEl = bagsTriggerBtn.querySelector('.etb-chk-bags-trigger-empty');
                if (emptyEl) emptyEl.hidden = true;
                const editEl = bagsTriggerBtn.querySelector('.etb-chk-bags-edit');
                if (editEl) editEl.hidden = false;
            }
        };
        ctx.refreshBagsPreview = refreshPreview;
        window.etbRefreshBagsPreview = refreshPreview;

        // ── Ouverture / fermeture modal ──
        let lastFocused = null;

        const openModal = () => {
            // Portail vers document.body : garantit que position:fixed se cale sur le
            // viewport et non sur #etb-checkout-app (qui a un backdrop-filter).
            if (bagsModalEl && bagsModalEl.parentNode !== document.body) {
                document.body.appendChild(bagsModalEl);
            }

            const state = readState();
            BAG_TYPES.forEach((t) => {
                refreshCustomSelect(t.key, state[t.key]);
            });
            refreshTotal(readSelectState());

            if (bagsSegmentEl) {
                const activeTab = checkoutRoot.querySelector('.etb-chk-leg-tab-btn.active');
                const tabs = checkoutRoot.querySelectorAll('.etb-chk-leg-tab-btn');
                if (tabs.length > 1 && activeTab) {
                    const idx = (parseInt(activeTab.dataset.legIndex, 10) || 0) + 1;
                    bagsSegmentEl.textContent = etbT('Segment') + ' ' + idx;
                    bagsSegmentEl.hidden = false;
                } else {
                    bagsSegmentEl.hidden = true;
                }
            }

            lastFocused = document.activeElement;
            bagsModalEl.hidden = false;
            void bagsModalEl.offsetWidth;
            bagsModalEl.classList.add('is-open');
            document.body.classList.add('etb-bags-modal-open');
        };

        const closeModal = () => {
            closeAllSelects();
            bagsModalEl.classList.remove('is-open');
            document.body.classList.remove('etb-bags-modal-open');
            bagsModalEl.hidden = true;
            if (lastFocused && typeof lastFocused.focus === 'function') lastFocused.focus();
        };

        const syncActiveLeg = () => {
            if (typeof window.etbForceSyncActiveLeg === 'function') {
                window.etbForceSyncActiveLeg();
            }
        };

        if (bagsTriggerBtn) {
            bagsTriggerBtn.addEventListener('click', function (e) {
                e.preventDefault();
                openModal();
            });
        }

        if (bagsModalEl) {
            bagsModalEl.querySelectorAll('[data-etb-bags-close]').forEach((el) => {
                el.addEventListener('click', function (e) {
                    e.preventDefault();
                    closeModal();
                });
            });
        }

        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            if (activeSelect) {
                e.preventDefault();
                const trigger = activeSelect.querySelector('.etb-luxury-select-trigger');
                closeAllSelects();
                if (trigger && typeof trigger.focus === 'function') trigger.focus();
                return;
            }
            if (bagsModalEl && !bagsModalEl.hidden) {
                e.preventDefault();
                closeModal();
            }
        });

        // Save & Close
        if (bagsSaveBtn) {
            bagsSaveBtn.addEventListener('click', function (e) {
                e.preventDefault();
                const state = readSelectState();
                writeState(state);
                refreshPreview();
                refreshTotal(state);
                syncActiveLeg();
                closeModal();
            });
        }

        // Clear
        if (bagsClearBtn) {
            bagsClearBtn.addEventListener('click', function (e) {
                e.preventDefault();
                writeState({ small: 0, large: 0 });
                BAG_TYPES.forEach((t) => {
                    refreshCustomSelect(t.key, 0);
                    if (t.input) t.input.value = '0';
                });
                refreshTotal({ small: 0, large: 0 });
                refreshPreview();
                syncActiveLeg();
                closeModal();
            });
        }

        // Changements externes sur les champs cachés (mode édition, restauration, multi-trajets)
        BAG_TYPES.forEach((t) => {
            if (!t.input) return;
            t.input.addEventListener('change', function () {
                refreshCustomSelect(t.key, t.input.value);
                refreshPreview();
            });
        });

        refreshPreview();
    });
})(window.etbApp);
