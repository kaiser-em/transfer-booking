/**
 * Elite Transfer Booking — Widget de réservation rapide : restauration de session
 *
 * Restauration du formulaire (retour du checkout), sauvegarde sur changement et réveil via BFCache (pageshow).
 *
 * Extrait de booking-widget.js (initQuickWidget, lignes 3106-3239 de la version monolithique).
 * Contexte partagé : voir quick/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.quick.register('session-restore', function (ctx) {
        const { etbT } = etbApp.utils;
        const {
            quickRoot, pickupInput, pickupClearBtn, dropoffInput, dropoffClearBtn, durationSelect,
            dateInput, dateTextEl, timeInput, getPriceBtn, bookNowBtn, multiTripToggle,
            adminMultiBookingEnabled, saveFormState, checkIsUrgent, formatCustomDate, pickupLatEl,
            pickupLngEl, dropoffLatEl, dropoffLngEl, refreshLiveTransferPricing
        } = ctx;

         // ── RESTAURATION AUTOMATIQUE DE LA SESSION (RETOUR DU CHECKOUT OU ACTUALISATION) ──
        const restoreQuickSession = () => {

                // 0. Restauration de l'état du switch Multi-Booking (respecte le setting admin)
            try {
                const storedMb = sessionStorage.getItem('etb_multi_booking_enabled');
                if (storedMb === '1' && adminMultiBookingEnabled) {
                    ctx.isMultiBookingEnabled = true;
                    if (multiTripToggle) multiTripToggle.checked = true;
                } else {
                    ctx.isMultiBookingEnabled = false;
                    if (multiTripToggle) multiTripToggle.checked = false;
                }
            } catch (e) {}

            // 1. Restauration des champs du formulaire
            try {
                const savedState = sessionStorage.getItem('etb_quick_form_state');
                if (savedState) {
                    const st = JSON.parse(savedState);
                    if (st) {
                        if (st.pickup && pickupInput) {
                            pickupInput.value = st.pickup;
                            if (pickupClearBtn) pickupClearBtn.classList.add('is-visible');
                        }
                        if (st.pickupLat && pickupLatEl) pickupLatEl.value = st.pickupLat;
                        if (st.pickupLng && pickupLngEl) pickupLngEl.value = st.pickupLng;
                        if (st.dropoff && dropoffInput) {
                            dropoffInput.value = st.dropoff;
                            if (dropoffClearBtn) dropoffClearBtn.classList.add('is-visible');
                        }
                        if (st.dropoffLat && dropoffLatEl) dropoffLatEl.value = st.dropoffLat;
                        if (st.dropoffLng && dropoffLngEl) dropoffLngEl.value = st.dropoffLng;
                        if (st.date && dateInput) {
                            dateInput.value = st.date;
                            if (dateTextEl && typeof formatCustomDate === 'function') {
                                dateTextEl.textContent = formatCustomDate(st.date);
                            }
                        }
                        if (st.time && timeInput) {
                            timeInput.value = st.time;
                        }
                        if (st.duration && durationSelect) {
                            durationSelect.value = st.duration;
                        }
                        if (st.mode && st.mode !== ctx.currentMode) {
                            const targetModeBtn = quickRoot.querySelector(`.etb-quick-mode-btn[data-mode="${st.mode}"]`);
                            if (targetModeBtn) targetModeBtn.click();
                        }
                    }
                }
            } catch (e) {}

                       // 2. Restauration du panier — ⏸️ DÉSACTIVÉ (Multi-Trip OFF)
            //    Le Multi-Trip est temporairement désactivé côté UI (toggle masqué).
            //    Pour réactiver la fonctionnalité, décommenter simplement ce bloc.
            //
            // try {
            //     const storedCart = sessionStorage.getItem('etb_cart_trips');
            //     if (storedCart) {
            //         const parsedCart = JSON.parse(storedCart);
            //         if (Array.isArray(parsedCart) && parsedCart.length > 0) {
            //             cartTrips = parsedCart;
            //             renderTripsCart();
            //         }
            //     }
            // } catch (e) {}

            // Nettoyage préventif : purge toute donnée multi-trip résiduelle du sessionStorage
            // pour éviter l'affichage fantôme du panier au retour du checkout.
            try {
                sessionStorage.removeItem('etb_cart_trips');
                sessionStorage.removeItem('etb_multi_booking_enabled');
            } catch (e) {}

           // 3. RÉVEIL AUTOMATIQUE DES PRIX ET DE LA FLOTTE (inactif sur le Price Checker : clic obligatoire)
            // (Simule intelligemment le clic sur "Show Prices" si les champs sont prêts)
            if (ctx.isPriceChecker) return;
            setTimeout(() => {
                const hasPickup = pickupInput && pickupInput.value.trim() !== '';
                const hasDate   = dateInput && dateInput.value.trim() !== '';
                const hasTime   = timeInput && timeInput.value.trim() !== '-- : --' && timeInput.value.trim() !== '';

                if (hasPickup && hasDate && hasTime) {
                    if (ctx.currentMode === 'hourly') {
                        if (getPriceBtn) getPriceBtn.click();
                    } else if (ctx.currentMode === 'transfer') {
                        // Déclencher le calcul transfert en direct (gère les GPS et l'affichage)
                        refreshLiveTransferPricing();
                    }
                }
            }, 100);
        };

        // Sauvegarde de l'état du formulaire à chaque saisie
        if (pickupInput)  pickupInput.addEventListener('change', saveFormState);
        if (dropoffInput) dropoffInput.addEventListener('change', saveFormState);
        if (dateInput)    dateInput.addEventListener('change', saveFormState);
        if (timeInput)    timeInput.addEventListener('change', saveFormState);

        // Lancement immédiat de la restauration
        restoreQuickSession();

                // Réveil forcé en cas de retour via le cache du navigateur (Bfcache / History Back)
                window.addEventListener('pageshow', function () {
            if (bookNowBtn) {
                bookNowBtn.disabled = false;
                ctx.isSubmittingQuote = false; // 🔒 Reset le guard au retour BFCache

                // ♻️ Réinitialisation du libellé (évite qu'il reste bloqué
                //    sur "Securing quote..." au retour du checkout via BFCache).
                //    On recalcule le libellé selon l'état de sélection réel.
                const labelEl = bookNowBtn.querySelector('#etb-quick-book-btn-label');
                if (labelEl) {
                    if (ctx.selectedCar && ctx.selectedCar.isQuote) {
                        labelEl.textContent = etbT('Request Quote');
                    } else if (ctx.selectedCar && ctx.selectedCar.isUponRequest) {
                        labelEl.textContent = etbT('Request Availability');
                    } else if (checkIsUrgent()) {
                        labelEl.textContent = etbT('Request Availability');
                    } else {
                        labelEl.textContent = etbT('Book Trip');
                    }
                }
            }

            // ⏸️ Multi-Trip DÉSACTIVÉ : plus d'affichage automatique du panier au retour.
            //    Pour réactiver, décommenter simplement le bloc ci-dessous.
            //
            // if (cartTrips.length > 0) {
            //     renderTripsCart();
            // }

            // Nettoyage préventif : purge tout panier résiduel (y compris en mémoire BFCache)
            ctx.cartTrips = [];
        });
    });
})(window.etbApp);
