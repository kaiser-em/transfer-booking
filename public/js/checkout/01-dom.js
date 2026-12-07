/**
 * Elite Transfer Booking — Checkout : références DOM du formulaire
 *
 * Champs de la course, passager, réservant, compteurs (passagers, bagages, sièges) et champs carte.
 *
 * Extrait de booking-widget.js (initCheckoutApp, lignes 3252-3320 de la version monolithique).
 * Contexte partagé : voir checkout/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.checkout.register('dom', function (ctx) {
        const { checkoutRoot } = ctx;

        // 1. Éléments du formulaire et panneaux
        const formEl          = checkoutRoot.querySelector('#etb-checkout-form');
        ctx.formEl = formEl;
        const submitBtn       = checkoutRoot.querySelector('#etb-chk-submit-btn');
        ctx.submitBtn = submitBtn;
        const submitText      = checkoutRoot.querySelector('#etb-chk-submit-text');
        ctx.submitText = submitText;
        const requestBtn      = checkoutRoot.querySelector('#etb-chk-request-btn');
        ctx.requestBtn = requestBtn;
        const requestText     = checkoutRoot.querySelector('#etb-chk-request-text');
        ctx.requestText = requestText;
        const submitQuoteBtn  = checkoutRoot.querySelector('#etb-chk-submit-quote-btn');
        ctx.submitQuoteBtn = submitQuoteBtn;
        const whatsappBtn     = checkoutRoot.querySelector('#etb-chk-whatsapp-btn');
        ctx.whatsappBtn = whatsappBtn;
        const submitQuoteText = submitQuoteBtn ? submitQuoteBtn.querySelector('span') : null;
        ctx.submitQuoteText = submitQuoteText;
        const feedbackEl      = checkoutRoot.querySelector('#etb-chk-feedback');
        ctx.feedbackEl = feedbackEl;

        const step1Panel      = checkoutRoot.querySelector('#etb-chk-step-1');
        ctx.step1Panel = step1Panel;
        const step2Panel      = checkoutRoot.querySelector('#etb-chk-step-2');
        ctx.step2Panel = step2Panel;
        const backToStep1Btn  = checkoutRoot.querySelector('#etb-chk-back-to-step1');
        ctx.backToStep1Btn = backToStep1Btn;
        const occasionSelect  = checkoutRoot.querySelector('#etb-chk-occasion-select');
        ctx.occasionSelect = occasionSelect; // Ajout du sélecteur pour le champ occasion

        // Champs cachés de la course
        const modeInput       = checkoutRoot.querySelector('#etb-chk-mode');
        ctx.modeInput = modeInput;
        const pickupInput     = checkoutRoot.querySelector('#etb-chk-pickup');
        ctx.pickupInput = pickupInput;
        const dropoffInput    = checkoutRoot.querySelector('#etb-chk-dropoff');
        ctx.dropoffInput = dropoffInput;
        const durationInput   = checkoutRoot.querySelector('#etb-chk-duration');
        ctx.durationInput = durationInput;
        const dateInput       = checkoutRoot.querySelector('#etb-chk-date');
        ctx.dateInput = dateInput;
        const timeInput       = checkoutRoot.querySelector('#etb-chk-time');
        ctx.timeInput = timeInput;
        const vehicleIdInput  = checkoutRoot.querySelector('#etb-chk-vehicle-id');
        ctx.vehicleIdInput = vehicleIdInput;
        const priceInput      = checkoutRoot.querySelector('#etb-chk-price');
        ctx.priceInput = priceInput;

        // Champs passager
        const firstNameInput  = checkoutRoot.querySelector('#etb-passenger-first-name');
        ctx.firstNameInput = firstNameInput;
        const lastNameInput   = checkoutRoot.querySelector('#etb-passenger-last-name');
        ctx.lastNameInput = lastNameInput;
        const pickupSignInput = checkoutRoot.querySelector('#etb-pickup-sign');
        ctx.pickupSignInput = pickupSignInput;
        const airportCard     = checkoutRoot.querySelector('#etb-chk-airport-card');
        ctx.airportCard = airportCard;
        const occasionCard    = checkoutRoot.querySelector('#etb-chk-occasion-card');
        ctx.occasionCard = occasionCard;
        // const occasionSelect     = checkoutRoot.querySelector('#etb-chk-occasion-select');
        // ctx.occasionSelect = occasionSelect;

        // Custom Select Occasions (avec icônes SVG)
        console.log('ETB DEBUG: Initializing Custom Occasions');
        const occasionCustomWrap = checkoutRoot.querySelector('#etb-occasion-custom-select');
        const syncOccasionDropdown = function () {
            if (!occasionCustomWrap || !occasionSelect) return;

            const trigger      = occasionCustomWrap.querySelector('#etb-occasion-trigger');
            const triggerIcon  = occasionCustomWrap.querySelector('#etb-occasion-trigger-icon');
            const triggerLabel = occasionCustomWrap.querySelector('#etb-occasion-trigger-label');
            const options      = occasionCustomWrap.querySelectorAll('.etb-occasion-option');
            const placeholder  = occasionCustomWrap.dataset.placeholder || 'Select occasion...';
            const currentVal   = occasionSelect.value || '';

            if (!triggerIcon.dataset.defaultSvg) {
                triggerIcon.dataset.defaultSvg = triggerIcon.innerHTML;
            }

            let matchedOpt = null;
            options.forEach(opt => {
                const isMatch = currentVal !== '' && opt.dataset.val === currentVal;
                opt.classList.toggle('selected', isMatch);
                opt.setAttribute('aria-selected', isMatch ? 'true' : 'false');
                if (isMatch) matchedOpt = opt;
            });

            if (matchedOpt) {
                const optIcon  = matchedOpt.querySelector('.etb-occasion-option-icon');
                const optLabel = matchedOpt.querySelector('.etb-occasion-option-label');
                if (optIcon) triggerIcon.innerHTML = optIcon.innerHTML;
                if (optLabel) triggerLabel.textContent = optLabel.textContent.trim();
                triggerLabel.classList.remove('is-placeholder');
                occasionCustomWrap.classList.add('has-value');
            } else {
                triggerIcon.innerHTML = triggerIcon.dataset.defaultSvg || '';
                triggerLabel.textContent = placeholder;
                triggerLabel.classList.add('is-placeholder');
                occasionCustomWrap.classList.remove('has-value');
            }
            if (trigger) {
                trigger.setAttribute('aria-expanded', occasionCustomWrap.classList.contains('is-open') ? 'true' : 'false');
            }
        };
        ctx.syncOccasionDropdown = syncOccasionDropdown;

        if (occasionCustomWrap && occasionSelect) {
            const trigger = occasionCustomWrap.querySelector('#etb-occasion-trigger');
            const options = Array.from(occasionCustomWrap.querySelectorAll('.etb-occasion-option'));

            const setOpenState = (open) => {
                occasionCustomWrap.classList.toggle('is-open', open);
                if (occasionCard) {
                    occasionCard.classList.toggle('etb-chk-occasion-dropdown-open', open);
                }
                if (trigger) {
                    trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
                }
            };

            const selectOption = (opt) => {
                if (!opt) return;
                const val = opt.dataset.val || '';
                if (occasionSelect.value !== val) {
                    occasionSelect.value = val;
                    occasionSelect.dispatchEvent(new Event('change', { bubbles: true }));
                } else {
                    syncOccasionDropdown();
                }
                setOpenState(false);
                if (trigger) trigger.focus();
            };

            if (trigger) {
                trigger.addEventListener('click', (e) => {
                    e.stopPropagation();
                    const willOpen = !occasionCustomWrap.classList.contains('is-open');
                    setOpenState(willOpen);
                    if (willOpen) {
                        const selected = options.find(o => o.classList.contains('selected'));
                        if (selected) selected.scrollIntoView({ block: 'nearest' });
                    }
                });

                trigger.addEventListener('keydown', (e) => {
                    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                        e.preventDefault();
                        if (!occasionCustomWrap.classList.contains('is-open')) {
                            setOpenState(true);
                        }
                        const selectedIdx = options.findIndex(o => o.classList.contains('selected'));
                        const targetIdx = e.key === 'ArrowDown'
                            ? (selectedIdx >= 0 ? Math.min(selectedIdx + 1, options.length - 1) : 0)
                            : (selectedIdx > 0 ? selectedIdx - 1 : options.length - 1);
                        if (options[targetIdx]) options[targetIdx].focus();
                    } else if (e.key === 'Escape') {
                        setOpenState(false);
                    }
                });
            }

            options.forEach((opt, idx) => {
                opt.addEventListener('click', (e) => {
                    e.stopPropagation();
                    selectOption(opt);
                });

                opt.addEventListener('keydown', (e) => {
                    if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        const next = options[Math.min(idx + 1, options.length - 1)];
                        if (next) next.focus();
                    } else if (e.key === 'ArrowUp') {
                        e.preventDefault();
                        const prev = options[Math.max(idx - 1, 0)];
                        if (prev) prev.focus();
                    } else if (e.key === 'Home') {
                        e.preventDefault();
                        if (options[0]) options[0].focus();
                    } else if (e.key === 'End') {
                        e.preventDefault();
                        if (options[options.length - 1]) options[options.length - 1].focus();
                    } else if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        selectOption(opt);
                    } else if (e.key === 'Escape') {
                        e.preventDefault();
                        setOpenState(false);
                        if (trigger) trigger.focus();
                    }
                });
            });

            document.addEventListener('click', (e) => {
                if (!occasionCustomWrap.contains(e.target)) {
                    setOpenState(false);
                }
            });

            occasionSelect.addEventListener('change', syncOccasionDropdown);
            occasionSelect.addEventListener('etb:occasion-sync', syncOccasionDropdown);
            syncOccasionDropdown();
        }

        const phoneInputEl    = checkoutRoot.querySelector('#etb-passenger-phone');
        ctx.phoneInputEl = phoneInputEl;
        const bookerPhoneInputEl = checkoutRoot.querySelector('#etb-booker-phone');
        ctx.bookerPhoneInputEl = bookerPhoneInputEl;

        // Bascule Myself vs Guest
        const toggleMyself    = checkoutRoot.querySelector('#etb-toggle-myself');
        ctx.toggleMyself = toggleMyself;
        const toggleGuest     = checkoutRoot.querySelector('#etb-toggle-guest');
        ctx.toggleGuest = toggleGuest;
        const guestFields     = checkoutRoot.querySelector('#etb-guest-booker-fields');
        ctx.guestFields = guestFields;

        // Compteurs passagers (anciens boutons +/- retirés : select plafonné)
        const paxInputEl      = checkoutRoot.querySelector('#etb-chk-pax-input');
        ctx.paxInputEl = paxInputEl;
        const paxHint         = checkoutRoot.querySelector('#etb-chk-max-pax-hint');
        ctx.paxHint = paxHint;
        ctx.paxMinusBtn = null;
        ctx.paxPlusBtn  = null;

        /**
         * Reconstruit les options du dropdown personnalisé Passagers (1..maxPax)
         * et applique la valeur désirée en la plafonnant.
         */
        ctx.rebuildPaxOptions = function (maxPax, desired) {
            maxPax = parseInt(maxPax, 10) || 1;
            if (!paxInputEl) return 1;
            var current = parseInt(paxInputEl.value, 10) || 1;
            var next    = Math.min(parseInt(desired, 10) || current, maxPax);
            if (next < 1) next = 1;

            var paxCustomEl = checkoutRoot.querySelector('.etb-pax-custom-select');
            var paxMenuEl   = paxCustomEl ? (paxCustomEl._portalMenu || paxCustomEl.querySelector('.etb-luxury-select-menu')) : null;
            var existingOpts = paxMenuEl ? paxMenuEl.querySelectorAll('.etb-luxury-select-option').length : 0;

            if (paxInputEl.dataset.max !== String(maxPax) || existingOpts !== maxPax) {
                if (paxMenuEl) {
                    var html = '';
                    var checkSvg = '<svg class="etb-luxury-select-check" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>';
                    for (var i = 1; i <= maxPax; i++) {
                        var isSel = (i === next);
                        html += '<button type="button" role="option" data-value="' + i + '" aria-selected="' + (isSel ? 'true' : 'false') + '" class="etb-luxury-select-option' + (isSel ? ' is-selected' : '') + '"><span class="etb-luxury-select-opt-label">' + i + '</span>' + checkSvg + '</button>';
                    }
                    paxMenuEl.innerHTML = html;
                }
                paxInputEl.dataset.max = String(maxPax);
            }
            paxInputEl.value = String(next);
            if (typeof ctx.syncPaxCustomSelect === 'function') {
                ctx.syncPaxCustomSelect(next);
            }
            if (paxHint) paxHint.textContent = etbApp.utils.etbT('Max:') + ' ' + maxPax;
            return next;
        };

        const bagInputEl      = checkoutRoot.querySelector('#etb-chk-bag-input');
        ctx.bagInputEl = bagInputEl;
        ctx.bagMinusBtn = null;
        ctx.bagPlusBtn  = null;
        ctx.bagHint     = null;

        const cabinBagInputEl  = checkoutRoot.querySelector('#etb-chk-cabin-bag-input');
        ctx.cabinBagInputEl = cabinBagInputEl;
        ctx.cabinBagMinusBtn = null;
        ctx.cabinBagPlusBtn  = null;

        // ── NOUVEAU : popup Bagages (2 types : Small / Large) ──
        const mediumBagInputEl = checkoutRoot.querySelector('#etb-chk-medium-bag-input');
        ctx.mediumBagInputEl = mediumBagInputEl;
        const bagsTriggerBtn   = checkoutRoot.querySelector('#etb-chk-bags-trigger');
        ctx.bagsTriggerBtn = bagsTriggerBtn;
        const bagsPreviewEl    = checkoutRoot.querySelector('#etb-chk-bags-preview');
        ctx.bagsPreviewEl = bagsPreviewEl;
        const bagsModalEl      = checkoutRoot.querySelector('#etb-bags-modal');
        ctx.bagsModalEl = bagsModalEl;
        const bagsSegmentEl    = checkoutRoot.querySelector('#etb-bags-modal-segment');
        ctx.bagsSegmentEl = bagsSegmentEl;
        const bagsSaveBtn      = checkoutRoot.querySelector('#etb-bags-save');
        ctx.bagsSaveBtn = bagsSaveBtn;
        const bagsClearBtn     = checkoutRoot.querySelector('#etb-bags-clear');
        ctx.bagsClearBtn = bagsClearBtn;
        ctx.bagSelectEls = {
            small:  checkoutRoot.querySelector('#etb-bag-small-select'),
            medium: checkoutRoot.querySelector('#etb-bag-medium-select'),
            large:  checkoutRoot.querySelector('#etb-bag-large-select')
        };
        ctx.bagLabelEls = {
            small:  checkoutRoot.querySelector('#etb-bags-row-small-label'),
            medium: checkoutRoot.querySelector('#etb-bags-row-medium-label'),
            large:  checkoutRoot.querySelector('#etb-bags-row-large-label')
        };

        // Baby Seat dropdown (replaces stepper)
        const babySeatInput       = checkoutRoot.querySelector('#etb-chk-baby-seats');
        ctx.babySeatInput = babySeatInput;
        const babySeatCustomSelect = checkoutRoot.querySelector('.etb-baby-seat-custom-select');
        ctx.babySeatCustomSelect = babySeatCustomSelect;
        const babySeatTrigger     = checkoutRoot.querySelector('#etb-chk-baby-seat-trigger');
        ctx.babySeatTrigger = babySeatTrigger;

        // Booster Seat dropdown (replaces stepper)
        const boosterSeatInput       = checkoutRoot.querySelector('#etb-chk-booster-seats');
        ctx.boosterSeatInput = boosterSeatInput;
        const boosterSeatCustomSelect = checkoutRoot.querySelector('.etb-booster-seat-custom-select');
        ctx.boosterSeatCustomSelect = boosterSeatCustomSelect;
        const boosterSeatTrigger     = checkoutRoot.querySelector('#etb-chk-booster-seat-trigger');
        ctx.boosterSeatTrigger = boosterSeatTrigger;

        // Legacy stepper buttons (kept for compatibility, will be null)
        ctx.seatMinusBtn = null;
        ctx.seatPlusBtn = null;
        ctx.boosterMinusBtn = null;
        ctx.boosterPlusBtn = null;

        // Aliases compatibles avec l'ancien nom utilisé par pricing/counters (seatInput = baby seat)
        ctx.seatInput = babySeatInput;
        ctx.boosterInput = boosterSeatInput;
   // Champs de carte bancaire & Initialisation Stripe
        // Note (#17 revert) : ces 3 variables ciblent des sélecteurs qui n'existent
        // pas dans le template (Stripe Elements est utilisé). Les querySelector
        // retournent null → les blocs `if (cardNumInput)` plus bas sont inertes.
        // MAIS leur suppression totale (déclaration + tous les if) est trop risquée
        // pour un gain cosmétique → on les laisse en place.
        const cardNumInput    = checkoutRoot.querySelector('#etb-card-number');
        ctx.cardNumInput = cardNumInput;
        const cardExpInput    = checkoutRoot.querySelector('#etb-card-expiry');
        ctx.cardExpInput = cardExpInput;
        const cardCvcInput    = checkoutRoot.querySelector('#etb-card-cvc');
        ctx.cardCvcInput = cardCvcInput;
        const cardBrandBadges = checkoutRoot.querySelectorAll('.etb-brand-badge');
        ctx.cardBrandBadges = cardBrandBadges;
    });
})(window.etbApp);
