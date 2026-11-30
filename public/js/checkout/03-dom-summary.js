/**
 * Elite Transfer Booking — Checkout : DOM du récapitulatif et état de prix
 *
 * Tableau comptable, colonne récapitulative, pourboire, devise et état (étape, prix de base, devis).
 *
 * Extrait de booking-widget.js (initCheckoutApp, lignes 3517-3549 de la version monolithique).
 * Contexte partagé : voir checkout/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.checkout.register('dom-summary', function (ctx) {
        const { checkoutRoot } = ctx;

        // Éléments du tableau comptable gauche
        const payBaseFareEl   = checkoutRoot.querySelector('#etb-pay-base-fare');
        const payTipRowEl     = checkoutRoot.querySelector('#etb-pay-tip-row');
        ctx.payTipRowEl = payTipRowEl;
        const payTipAmountEl  = checkoutRoot.querySelector('#etb-pay-tip-amount');
        ctx.payTipAmountEl = payTipAmountEl;
        const payGrandTotalEl = checkoutRoot.querySelector('#etb-pay-grand-total');
        ctx.payGrandTotalEl = payGrandTotalEl;
        const payTotalDueEl   = checkoutRoot.querySelector('#etb-pay-total-due');
        ctx.payTotalDueEl = payTotalDueEl;

        // Éléments de la colonne droite (Summary Sticky)
        const sumVehicleName  = checkoutRoot.querySelector('#etb-chk-summary-vehicle-name');
        const sumImg          = checkoutRoot.querySelector('#etb-chk-summary-img');
        const sumPax          = checkoutRoot.querySelector('#etb-chk-pax-count');
        ctx.sumPax = sumPax;
        const sumBag          = checkoutRoot.querySelector('#etb-chk-bag-count');
        ctx.sumBag = sumBag;
        const sumPickup       = checkoutRoot.querySelector('#etb-chk-summary-pickup');
        ctx.sumPickup = sumPickup;
        const sumDropoff      = checkoutRoot.querySelector('#etb-chk-summary-dropoff');
        ctx.sumDropoff = sumDropoff;
        const sumDropoffRow   = checkoutRoot.querySelector('#etb-chk-timeline-dropoff-row');
        ctx.sumDropoffRow = sumDropoffRow;
        const sumDuration     = checkoutRoot.querySelector('#etb-chk-summary-duration');
        ctx.sumDuration = sumDuration;
        const sumDurationRow  = checkoutRoot.querySelector('#etb-chk-timeline-duration-row');
        ctx.sumDurationRow = sumDurationRow;
        const sumDatetime     = checkoutRoot.querySelector('#etb-chk-summary-datetime');
        ctx.sumDatetime = sumDatetime;
        const sumBasePrice    = checkoutRoot.querySelector('#etb-chk-breakdown-base');
        ctx.sumBasePrice = sumBasePrice;
        const sumTotalPrice   = checkoutRoot.querySelector('#etb-chk-total-price');
        ctx.sumTotalPrice = sumTotalPrice;

        // Éléments pourboire
        const tipPills        = checkoutRoot.querySelectorAll('.etb-tip-pill');
        ctx.tipPills = tipPills;
        const tipAmountInput  = checkoutRoot.querySelector('#etb-chk-tip-amount');
        ctx.tipAmountInput = tipAmountInput;
        const tipRow          = checkoutRoot.querySelector('#etb-chk-tip-row');
        ctx.tipRow = tipRow;
        const tipPercentText  = checkoutRoot.querySelector('#etb-chk-tip-percent');
        ctx.tipPercentText = tipPercentText;
        const tipBreakdown    = checkoutRoot.querySelector('#etb-chk-breakdown-tip');
        ctx.tipBreakdown = tipBreakdown;

        const currency = (typeof etbAjax !== 'undefined' && etbAjax.currency) ? etbAjax.currency : '€';
        ctx.currency = currency;

        // Variables d'état globales déclarées en premier pour éviter toute ReferenceError
        ctx.currentCheckoutStep = 1;
        ctx.baseNumericPrice = 0;
        ctx.isQuoteRide = false;
    });
})(window.etbApp);
