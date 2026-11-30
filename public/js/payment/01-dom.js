/**
 * Elite Transfer Booking — Page de paiement : références DOM
 *
 * Formulaire, bouton, retours et état du paiement par portefeuille.
 *
 * Extrait de booking-widget.js (initStandalonePaymentPage, lignes 5076-5082 de la version monolithique).
 * Contexte partagé : voir payment/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.payment.register('dom', function (ctx) {
        const { payRoot } = ctx;

        const payForm       = payRoot.querySelector('#etb-standalone-payment-form');
        const payBtn        = payRoot.querySelector('#etb-standalone-pay-btn');
        ctx.payBtn = payBtn;
        const payText       = payRoot.querySelector('#etb-standalone-pay-text');
        ctx.payText = payText;
        const feedbackEl    = payRoot.querySelector('#etb-standalone-pay-feedback');
        ctx.feedbackEl = feedbackEl;
        const cardholderEl  = payRoot.querySelector('#etb-pay-cardholder');
        const countryEl     = payRoot.querySelector('#etb-pay-card-country');
        ctx.countryEl = countryEl;
        ctx.walletPaymentRequest = null;
    });
})(window.etbApp);
