/**
 * Elite Transfer Booking — Page de paiement : montage de Stripe Elements
 *
 * Vérification de la configuration Stripe (retourne false pour interrompre), montage carte/expiration/CVC, thème sombre/clair.
 *
 * Extrait de booking-widget.js (initStandalonePaymentPage, lignes 5454-5522 de la version monolithique).
 * Contexte partagé : voir payment/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.payment.register('stripe-elements', function (ctx) {
        const { etbT } = etbApp.utils;
        const { feedbackEl } = ctx;

        // Vérification de Stripe
        if (typeof Stripe === 'undefined' || typeof etbAjax === 'undefined' || etbAjax.stripe_enabled !== '1' || !etbAjax.stripe_pk) {
            if (feedbackEl) {
                feedbackEl.textContent = etbT('Payment gateway is currently in test mode or unconfigured.');
                feedbackEl.className = 'etb-chk-feedback is-error';
                feedbackEl.style.display = 'block';
            }
            return false;
        }

        const stripe = Stripe(etbAjax.stripe_pk);
        ctx.stripe = stripe;
        const elements = stripe.elements();
        ctx.elements = elements;

                // NOTE (Modification #6) : le bloc de "Payment Request" historique a été
        // supprimé car :
        //   - il utilisait une variable non déclarée `paymentRequest` (ReferenceError en strict mode),
        //   - il ciblait des sélecteurs inexistants (#etb-wallet-payment-wrapper, #etb-payment-request-button),
        //   - il était redondant avec le moteur officiel Apple/Google Pay situé plus bas
        //     (fonction `walletPaymentRequest.canMakePayment()` — voir plus bas dans le fichier).
        // Le vrai moteur Wallet reste intact et fonctionnel.

        // Style adaptatif Dark / Light

        // Style adaptatif Dark / Light
        const getElementStyle = () => {
            const isLight = document.documentElement.getAttribute('data-etb-theme') === 'light'
                         || localStorage.getItem('etb_theme_mode') === 'light';
            return {
                base: {
                    color: isLight ? '#1e293b' : '#ffffff',
                    fontFamily: "'Inter', -apple-system, sans-serif",
                    fontSize: '14px',
                    fontWeight: '500',
                    letterSpacing: '0.03em',
                    '::placeholder': { color: isLight ? '#94a3b8' : 'rgba(148, 163, 184, 0.6)' }
                },
                invalid: {
                    color: '#f87171',
                    iconColor: '#f87171'
                }
            };
        };

        // Montage des 3 éléments individuels de Stripe avec détecteur de marque à gauche (Photo 2)
        const cardNumber = elements.create('cardNumber', {
            style: getElementStyle(),
            showIcon: true,
            iconStyle: 'solid'
        });
        ctx.cardNumber = cardNumber;
        const cardExpiry = elements.create('cardExpiry', { style: getElementStyle() });
        const cardCvc    = elements.create('cardCvc', { style: getElementStyle() });


        if (document.querySelector('#etb-card-number-mount')) cardNumber.mount('#etb-card-number-mount');
        if (document.querySelector('#etb-card-expiry-mount')) cardExpiry.mount('#etb-card-expiry-mount');
        if (document.querySelector('#etb-card-cvc-mount')) cardCvc.mount('#etb-card-cvc-mount');

        // Écoute de la bascule Dark/Light mode pour mettre à jour la couleur du texte DANS les iframes Stripe
        document.addEventListener('etb_theme_changed', function(e) {
            const isLight = (e.detail.theme === 'light');
            const newStyle = {
                base: {
                    color: isLight ? '#1e293b' : '#ffffff',
                    '::placeholder': { color: isLight ? '#94a3b8' : 'rgba(148, 163, 184, 0.6)' }
                }
            };
            if (cardNumber) cardNumber.update({ style: newStyle });
            if (cardExpiry) cardExpiry.update({ style: newStyle });
            if (cardCvc)    cardCvc.update({ style: newStyle });
        });
    });
})(window.etbApp);
