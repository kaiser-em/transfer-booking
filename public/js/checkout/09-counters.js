/**
 * Elite Transfer Booking — Checkout : compteurs bagages, sièges et rehausseurs
 *
 * Compteurs +/-, lecture du pourboire courant et mise à jour immédiate du prix.
 *
 * Extrait de booking-widget.js (initCheckoutApp, lignes 4552-4637 de la version monolithique).
 * Contexte partagé : voir checkout/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.checkout.register('counters', function (ctx) {
        const {
            checkoutRoot, bagMinusBtn, bagPlusBtn, bagInputEl, cabinBagMinusBtn, cabinBagPlusBtn,
            cabinBagInputEl, seatMinusBtn, seatPlusBtn, seatInput, boosterMinusBtn, boosterPlusBtn,
            boosterInput, recalculateTotalWithTip
        } = ctx;

        if (bagMinusBtn && bagPlusBtn && bagInputEl) {
            bagMinusBtn.addEventListener('click', function () {
                let val = parseInt(bagInputEl.value, 10) || 0;
                if (val > 0) {
                    bagInputEl.value = val - 1;
                }
            });

            bagPlusBtn.addEventListener('click', function () {
                let val = parseInt(bagInputEl.value, 10) || 0;
                // Déverrouillé : le client peut ajouter ses bagages librement (jusqu'à 20)
                if (val < 20) {
                    bagInputEl.value = val + 1;
                }
            });
        }

        // Compteur Cabin Bags (Bagages cabine) déverrouillé jusqu'à 20
        if (cabinBagMinusBtn && cabinBagPlusBtn && cabinBagInputEl) {
            cabinBagMinusBtn.addEventListener('click', function () {
                let val = parseInt(cabinBagInputEl.value, 10) || 0;
                if (val > 0) {
                    cabinBagInputEl.value = val - 1;
                }
            });

            cabinBagPlusBtn.addEventListener('click', function () {
                let val = parseInt(cabinBagInputEl.value, 10) || 0;
                if (val < 20) {
                    cabinBagInputEl.value = val + 1;
                }
            });
        }

        // Récupère le pourcentage de pourboire actuellement sélectionné
        const getCurrentTipPercent = () => {
            const activeTipPill = checkoutRoot.querySelector('.etb-tip-pill.active');
            return activeTipPill ? (parseInt(activeTipPill.dataset.tip, 10) || 0) : 0;
        };

        // 8. Contrôle des sièges enfants (+/-) avec mise à jour immédiate
        if (seatMinusBtn && seatPlusBtn && seatInput) {
            seatMinusBtn.addEventListener('click', function () {
                let val = parseInt(seatInput.value, 10) || 0;
                if (val > 0) {
                    seatInput.value = val - 1;
                    const activePill = checkoutRoot.querySelector('.etb-tip-pill.active');
                    const tipPct = activePill ? (parseInt(activePill.dataset.tip, 10) || 0) : 0;
                    recalculateTotalWithTip(tipPct);
                }
            });

            seatPlusBtn.addEventListener('click', function () {
                let val = parseInt(seatInput.value, 10) || 0;
                // Plafonné à 2 sièges bébé maximum
                if (val < 2) {
                    seatInput.value = val + 1;
                    const activePill = checkoutRoot.querySelector('.etb-tip-pill.active');
                    const tipPct = activePill ? (parseInt(activePill.dataset.tip, 10) || 0) : 0;
                    recalculateTotalWithTip(tipPct);
                }
            });
        }

        if (boosterMinusBtn && boosterPlusBtn && boosterInput) {
            boosterMinusBtn.addEventListener('click', function () {
                let val = parseInt(boosterInput.value, 10) || 0;
                if (val > 0) {
                    boosterInput.value = val - 1;
                    const activePill = checkoutRoot.querySelector('.etb-tip-pill.active');
                    const tipPct = activePill ? (parseInt(activePill.dataset.tip, 10) || 0) : 0;
                    recalculateTotalWithTip(tipPct);
                }
            });

            boosterPlusBtn.addEventListener('click', function () {
                let val = parseInt(boosterInput.value, 10) || 0;
                // Plafonné à 3 rehausseurs maximum
                if (val < 3) {
                    boosterInput.value = val + 1;
                    const activePill = checkoutRoot.querySelector('.etb-tip-pill.active');
                    const tipPct = activePill ? (parseInt(activePill.dataset.tip, 10) || 0) : 0;
                    recalculateTotalWithTip(tipPct);
                }
            });
        }
    });
})(window.etbApp);
