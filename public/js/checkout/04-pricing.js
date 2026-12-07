/**
 * Elite Transfer Booking — Checkout : calcul des suppléments et du total
 *
 * Supplément sièges enfants et recalcul du total incluant sièges et pourboire.
 *
 * Extrait de booking-widget.js (initCheckoutApp, lignes 3552-3662 de la version monolithique).
 * Contexte partagé : voir checkout/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.checkout.register('pricing', function (ctx) {
        const { etbT } = etbApp.utils;
        const {
            checkoutRoot, submitText, seatInput, boosterInput, payTipRowEl, payTipAmountEl,
            payGrandTotalEl, payTotalDueEl, sumTotalPrice, tipAmountInput, tipRow, tipPercentText,
            tipBreakdown, currency
        } = ctx;

        // Calcul du supplément des sièges enfants payants (Baby > 1 = 50€, Booster > 2 = 50€)
        const calculateChildSeatsFee = () => {
            const babyCount    = parseInt(seatInput ? seatInput.value : 0, 10) || 0;
            const boosterCount = parseInt(boosterInput ? boosterInput.value : 0, 10) || 0;

            // Règle métier : 1er Baby Seat offert, 2 premiers Booster Seats offerts
            const paidBaby    = Math.max(0, babyCount - 1);
            const paidBooster = Math.max(0, boosterCount - 2);

            const feeBaby    = paidBaby * 50;
            const feeBooster = paidBooster * 50;

            // 1. Affichage dynamique de la ligne Siège Bébé
            const babyRow   = checkoutRoot.querySelector('#etb-chk-baby-seats-row');
            const babyLabel = checkoutRoot.querySelector('#etb-chk-baby-seats-label');
            const babyVal   = checkoutRoot.querySelector('#etb-chk-breakdown-baby-seats');

            if (babyRow) {
                if (feeBaby > 0) {
                    babyRow.style.setProperty('display', 'flex', 'important');
                    if (babyLabel) babyLabel.textContent = `${etbT('Extra Baby Seat')} (${paidBaby})`;
                    if (babyVal) babyVal.textContent = `+ ${feeBaby.toFixed(2)} ${currency}`;
                } else {
                    babyRow.style.setProperty('display', 'none', 'important');
                }
            }

            // 2. Affichage dynamique de la ligne Rehausseur (Booster)
            const boosterRow   = checkoutRoot.querySelector('#etb-chk-booster-seats-row');
            const boosterLabel = checkoutRoot.querySelector('#etb-chk-booster-seats-label');
            const boosterVal   = checkoutRoot.querySelector('#etb-chk-breakdown-booster-seats');

            if (boosterRow) {
                if (feeBooster > 0) {
                    boosterRow.style.setProperty('display', 'flex', 'important');
                    if (boosterLabel) boosterLabel.textContent = `${etbT('Extra Booster Seat')} (${paidBooster})`;
                    if (boosterVal) boosterVal.textContent = `+ ${feeBooster.toFixed(2)} ${currency}`;
                } else {
                    boosterRow.style.setProperty('display', 'none', 'important');
                }
            }

            return feeBaby + feeBooster;
        };

        // 2. Fonction de recalcul du total incluant sièges enfants et pourboire
        const recalculateTotalWithTip = (tipPercent) => {
            const isManualFlow = !!(ctx.isSpecialApprovalFlow || ctx.isUrgentRide || ctx.isUponRequestRide || ctx.isQuoteRide);
            if (isManualFlow) {
                tipPercent = 0;
            }

            if (ctx.isQuoteRide) {
                if (tipRow) {
                    tipRow.classList.remove('is-visible');
                    tipRow.style.setProperty('display', 'none', 'important');
                }
                if (payTipRowEl) {
                    payTipRowEl.classList.add('is-hidden');
                    payTipRowEl.style.setProperty('display', 'none', 'important');
                }
                if (tipAmountInput) tipAmountInput.value = '0';
                if (sumTotalPrice) sumTotalPrice.textContent = etbT('Custom Quote');
                if (payGrandTotalEl) payGrandTotalEl.textContent = etbT('Custom Quote');
                if (payTotalDueEl) payTotalDueEl.textContent = etbT('Custom Quote');
                return;
            }

            // Prise en compte du supplément sièges
            const seatsFee = calculateChildSeatsFee();

            // Le pourboire se calcule STRICTEMENT sur le tarif de transport (Base Fare), jamais sur les sièges enfants
            const tipVal = isManualFlow ? 0 : Math.round((ctx.baseNumericPrice * (tipPercent / 100)) * 100) / 100;
            if (tipAmountInput) tipAmountInput.value = tipVal.toFixed(2);

            const subtotalBeforeTip = ctx.baseNumericPrice + seatsFee;
            const totalWithTip   = subtotalBeforeTip + tipVal;
            const formattedTotal = totalWithTip.toFixed(2) + ' ' + currency;

            if (tipVal > 0) {
                if (tipRow) {
                    tipRow.classList.add('is-visible');
                    tipRow.style.setProperty('display', 'flex', 'important');
                }
                if (tipPercentText) tipPercentText.textContent = `${tipPercent}%`;
                if (tipBreakdown) tipBreakdown.textContent = `+ ${tipVal.toFixed(2)} ${currency}`;
                if (sumTotalPrice) sumTotalPrice.textContent = formattedTotal;

                if (payTipRowEl) {
                    payTipRowEl.classList.remove('is-hidden');
                    payTipRowEl.style.setProperty('display', 'flex', 'important');
                }
                if (payTipAmountEl) payTipAmountEl.textContent = `+ ${tipVal.toFixed(2)} ${currency}`;
                if (payGrandTotalEl) payGrandTotalEl.textContent = formattedTotal;
                if (payTotalDueEl) payTotalDueEl.textContent = formattedTotal;
            } else {
                const subtotalFormatted = subtotalBeforeTip.toFixed(2) + ' ' + currency;

                if (tipRow) {
                    tipRow.classList.remove('is-visible');
                    tipRow.style.setProperty('display', 'none', 'important');
                }
                if (sumTotalPrice) sumTotalPrice.textContent = subtotalFormatted;

                if (payTipRowEl) {
                    payTipRowEl.classList.add('is-hidden');
                    payTipRowEl.style.setProperty('display', 'none', 'important');
                }
                if (payGrandTotalEl) payGrandTotalEl.textContent = subtotalFormatted;
                if (payTotalDueEl) payTotalDueEl.textContent = subtotalFormatted;
            }

            if (ctx.currentCheckoutStep === 2 && submitText && !isManualFlow) {
                const finalBtnTotal = (tipVal > 0) ? formattedTotal : (subtotalBeforeTip.toFixed(2) + ' ' + currency);
                submitText.textContent = etbT('Pay %s Now').replace('%s', finalBtnTotal);
            }
        };
        ctx.recalculateTotalWithTip = recalculateTotalWithTip;
    });
})(window.etbApp);
