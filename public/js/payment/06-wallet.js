/**
 * Elite Transfer Booking — Page de paiement : Apple Pay / Google Pay
 *
 * Moteur officiel Stripe Payment Request pour les portefeuilles.
 *
 * Extrait de booking-widget.js (initStandalonePaymentPage, lignes 5525-5681 de la version monolithique).
 * Contexte partagé : voir payment/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.payment.register('wallet', function (ctx) {
        const { escapeHtml, etbT } = etbApp.utils;
        const { payRoot, countryEl, amountInput, currencySym, parseMoneyValue, stripe, elements } = ctx;

        // ── 2. Moteur Officiel Apple Pay & Google Pay (Sécurisé Stripe avec Référence Unifiée) ──
        const currentAmountVal   = parseMoneyValue(amountInput ? amountInput.value : 0);
        const bookingIdValue     = payRoot.querySelector('#etb-pay-booking-id')?.value || '';

        // Récupération de la référence officielle LimoExpress (ex: 205/2026) avec repli sécurisé
        const limoRefVal         = payRoot.querySelector('#etb-pay-limo-id')?.value;
        const missionDisplayRef  = (limoRefVal && limoRefVal !== 'OK') ? ('#' + limoRefVal) : ('#' + bookingIdValue);

        if (currentAmountVal > 0) {
            ctx.walletPaymentRequest = stripe.paymentRequest({
                country: (countryEl && countryEl.value) ? countryEl.value : 'FR',
                currency: 'eur',
                total: {
                    label: etbT('Mission %s').replace('%s', missionDisplayRef), // Affiché dans la fenêtre Apple Pay / GPay
                    amount: Math.round(currentAmountVal * 100),
                },
                requestPayerName: true,
                requestPayerEmail: true,
            });

            const isDarkTheme = document.documentElement.getAttribute('data-etb-theme') !== 'light'
                             && localStorage.getItem('etb_theme_mode') !== 'light';

            // Détection matérielle et montage des boutons officiels
            ctx.walletPaymentRequest.canMakePayment().then(function (result) {
                if (!result) return;

                // A. Apple Pay disponible UNIQUEMENT (Affiche le pourboire + le bouton)
                if (result.applePay) {
                    const appleWrap     = payRoot.querySelector('#etb-apple-pay-active-wrap');
                    const appleFallback = payRoot.querySelector('#etb-apple-pay-fallback');
                    if (appleWrap) {
                        const appleBtn = elements.create('paymentRequestButton', {
                            paymentRequest: ctx.walletPaymentRequest,
                            style: { paymentRequestButton: { theme: isDarkTheme ? 'dark' : 'light', height: '48px', type: 'default' } }
                        });
                        appleBtn.mount('#etb-apple-pay-mount');
                        appleWrap.style.display = 'block';
                        if (appleFallback) appleFallback.style.display = 'none';
                    }
                }

                // B. Google Pay disponible UNIQUEMENT (Affiche le pourboire + le bouton)
                if (result.googlePay) {
                    const googleWrap     = payRoot.querySelector('#etb-google-pay-active-wrap');
                    const googleFallback = payRoot.querySelector('#etb-google-pay-fallback');
                    if (googleWrap) {
                        const googleBtn = elements.create('paymentRequestButton', {
                            paymentRequest: ctx.walletPaymentRequest,
                            style: { paymentRequestButton: { theme: isDarkTheme ? 'dark' : 'light', height: '48px', type: 'default' } }
                        });
                        googleBtn.mount('#etb-google-pay-mount');
                        googleWrap.style.display = 'block';
                        if (googleFallback) googleFallback.style.display = 'none';
                    }
                }
            });

            // C. Traitement réel et sécurisé de la transaction bancaire
            ctx.walletPaymentRequest.on('paymentmethod', async function (ev) {
                const bookingIdVal  = payRoot.querySelector('#etb-pay-booking-id')?.value || '0';
                const amountVal     = parseFloat(payRoot.querySelector('#etb-pay-amount')?.value || 0);
                const emailVal      = ev.payerEmail || payRoot.querySelector('#etb-pay-email')?.value.trim() || '';
                const cardholderVal = ev.payerName || payRoot.querySelector('#etb-pay-cardholder')?.value.trim() || 'Wallet Client';

                // 1. Création de l'intention de paiement Stripe
                const intentData = new FormData();
                intentData.append('action', 'etb_create_payment_intent');
                intentData.append('nonce', etbAjax.nonce);
                intentData.append('amount', amountVal);
                intentData.append('currency', 'eur');
                intentData.append('name', cardholderVal);
                intentData.append('email', emailVal);
                                intentData.append('route', 'Settlement Mission ' + missionDisplayRef);
                intentData.append('booking_id', bookingIdVal);
                intentData.append('access_token', payRoot.querySelector('#etb-pay-access')?.value || '');
                intentData.append('tip_percentage', payRoot.querySelector('#etb-pay-tip-percent')?.value || '0');
                intentData.append('tip_amount', payRoot.querySelector('#etb-pay-tip-amount')?.value || '0');
                try {
                    const intentRes = await fetch(etbAjax.ajax_url, { method: 'POST', body: intentData }).then(r => r.json());
                    if (!intentRes.success) {
                        ev.complete('fail');
                        ctx.showPayFeedback(intentRes.data.message || etbT('Payment initialization failed.'), 'error');
                        return;
                    }

                    // 2. Débit sécurisé via Stripe
                    const confirmRes = await stripe.confirmCardPayment(
                        intentRes.data.client_secret,
                        { payment_method: ev.paymentMethod.id },
                        { handleActions: false }
                    );

                    if (confirmRes.error) {
                        ev.complete('fail');
                        ctx.showPayFeedback(confirmRes.error.message, 'error');
                        return;
                    }

                    ev.complete('success');

                    // 3. Clôture de la mission dans WordPress & LimoExpress
                    const pm = ev.paymentMethod;
                    const walletBrand = (pm.card && pm.card.wallet && pm.card.wallet.type)
                        ? ( 'apple_pay' === pm.card.wallet.type ? 'Apple Pay' : 'Google Pay' )
                        : ( pm.card ? pm.card.brand : 'Wallet' );

                    const updateData = new FormData();
                    updateData.append('action', 'etb_settle_quote_payment');
                    updateData.append('nonce', etbAjax.nonce);
                    updateData.append('booking_id', bookingIdVal);
                    updateData.append('access_token', payRoot.querySelector('#etb-pay-access')?.value || '');
                    updateData.append('amount', amountVal);
                    updateData.append('payment_intent_id', confirmRes.paymentIntent.id);
                    updateData.append('card_last4', pm.card ? pm.card.last4 : 'Wallet');
                    updateData.append('card_brand', walletBrand);
                    updateData.append('card_exp', (pm.card && pm.card.exp_month) ? (pm.card.exp_month + '/' + pm.card.exp_year) : '');
                    updateData.append('tip_amount', payRoot.querySelector('#etb-pay-tip-amount')?.value || '0');
                    updateData.append('tip_percentage', payRoot.querySelector('#etb-pay-tip-percent')?.value || '0');

                    const settleRes = await fetch(etbAjax.ajax_url, { method: 'POST', body: updateData }).then(u => u.json());
                    if (settleRes.success) {
                        // Écran de confirmation de paiement réussi unifié avec Mission #205/2026
                        const layoutEl = payRoot.querySelector('.etb-checkout-layout');
                        if (layoutEl) {
                            layoutEl.style.setProperty('display', 'block', 'important');
                            layoutEl.innerHTML = '<div class="etb-checkout-card etb-success-card etb-success-card--wide">'
                                + '<div class="etb-success-icon">'
                                + '<svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>'
                                + '</div>'
                                + '<h2 class="etb-success-title">' + etbT('Payment Authorized Successfully!') + '</h2>'
                                + '<p class="etb-success-subtitle">'
                                + etbT('Your payment of %s for Mission %s via %s has been processed.')
                                    .replace('%s', () => '<strong>' + amountVal.toFixed(2) + ' ' + currencySym + '</strong>')
                                    .replace('%s', () => '<strong>' + escapeHtml(missionDisplayRef) + '</strong>')
                                    .replace('%s', () => '<strong>' + escapeHtml(walletBrand) + '</strong>')
                                + '</p>'
                                + '<div class="etb-success-details etb-success-details--center">'
                                + '<p>' + etbT('An official paid confirmation receipt has been sent to %s.').replace('%s', () => '<strong>' + (escapeHtml(emailVal) || etbT('your email')) + '</strong>') + '</p>'
                                + '<p>' + etbT('Your booking is confirmed. We will update you once a chauffeur is assigned, typically the day before.') + '</p>'
                                + '</div>'
                                + '<div class="etb-success-actions">'
+ '<a href="' + encodeURI(etbAjax.home_url || '/') + '" class="etb-chk-submit-btn etb-success-btn">' + etbT('Return to Home') + '</a>'
+ '<a href="' + encodeURI(etbAjax.transfer_url || '/') + '" class="etb-chk-submit-btn etb-success-btn etb-success-btn-secondary etb-return-to-booking">' + etbT('Return to Booking') + '</a>'
+ '</div>'
                                + '</div>';
                            const modifyWrap = payRoot.querySelector('#etb-pay-modify-reservation-wrap');
                            if ( modifyWrap ) modifyWrap.remove();
                            payRoot.scrollIntoView({ behavior: 'smooth', block: 'start' });
                        }
                    } else {
                        ctx.showPayFeedback(settleRes.data.message || etbT('Payment registered but dispatch update failed.'), 'error');
                    }
                } catch (err) {
                    console.error('Wallet error:', err);
                    ev.complete('fail');
                    ctx.showPayFeedback(etbT('Communication error during wallet processing.'), 'error');
                }
            });
        }
    });
})(window.etbApp);
