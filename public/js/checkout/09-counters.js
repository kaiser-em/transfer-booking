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
            checkoutRoot, seatMinusBtn, seatPlusBtn, seatInput, boosterMinusBtn, boosterPlusBtn,
            boosterInput, recalculateTotalWithTip
        } = ctx;

        // Les compteurs de bagages (+/-) ont été remplacés par le popup "Bags"
        // (module checkout/13-bags-modal) : voir #etb-chk-bags-trigger.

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
