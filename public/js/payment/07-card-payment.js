/**
 * Elite Transfer Booking — Page de paiement : paiement par carte
 *
 * Traitement du paiement au clic et affichage des retours.
 *
 * Extrait de booking-widget.js (initStandalonePaymentPage, lignes 5684-5846 de la version monolithique).
 * Contexte partagé : voir payment/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.payment.register('card-payment', function (ctx) {
        const { escapeHtml, etbT } = etbApp.utils;
        const { payRoot, payBtn, payText, feedbackEl, currencySym, stripe, cardNumber } = ctx;

        // ── 3. Traitement officiel du paiement par Carte Bancaire au clic sur le bouton ──
        if (payBtn) {
            payBtn.addEventListener('click', async function (e) {
                e.preventDefault();
                if (feedbackEl) feedbackEl.style.display = 'none';

                const bookingIdVal  = payRoot.querySelector('#etb-pay-booking-id')?.value || '0';
                const amountVal     = parseFloat(payRoot.querySelector('#etb-pay-amount')?.value || 0);
                const emailVal      = payRoot.querySelector('#etb-pay-email')?.value.trim() || '';
                const cardholderVal = payRoot.querySelector('#etb-pay-cardholder')?.value.trim() || '';
                const countryVal    = payRoot.querySelector('#etb-pay-card-country')?.value || 'FR';
                const limoRefVal    = payRoot.querySelector('#etb-pay-limo-id')?.value;
                const kymarkRefVal  = payRoot.querySelector('#etb-pay-kymark-trip-number')?.value;
                const missionRef    = (kymarkRefVal && kymarkRefVal !== '0') ? ('#' + kymarkRefVal)
                                    : ((limoRefVal && limoRefVal !== 'OK') ? ('#' + limoRefVal) : ('#' + bookingIdVal));

                // Validations obligatoires
                if (!emailVal || !emailVal.includes('@')) {
                    showPayFeedback(etbT('Please enter a valid email address to receive your receipt.'), 'error');
                    payRoot.querySelector('#etb-pay-email')?.focus();
                    return;
                }
                if (!cardholderVal) {
                    showPayFeedback(etbT('Please enter the name on the card.'), 'error');
                    payRoot.querySelector('#etb-pay-cardholder')?.focus();
                    return;
                }
                if (amountVal <= 0) {
                    showPayFeedback(etbT('Invalid payment amount.'), 'error');
                    return;
                }

                // Verrouillage du bouton pendant l'autorisation bancaire
                const originalBtnText = payText ? payText.textContent : etbT('Pay Now');
                payBtn.disabled = true;
                if (payText) payText.textContent = etbT('Authorizing payment...');

                try {

                    // ÉTAPE A : Création de l'intention de paiement Stripe
                    const intentData = new FormData();
                    intentData.append('action', 'etb_create_payment_intent');
                    intentData.append('nonce', etbAjax.nonce);
                    intentData.append('amount', amountVal);
                    intentData.append('currency', 'eur');
                    intentData.append('name', cardholderVal);
                    intentData.append('email', emailVal);
                    intentData.append('phone', payRoot.querySelector('#etb-pay-client-phone')?.value || '');
                    intentData.append('country', countryVal);
                    intentData.append('route', 'Online Settlement Mission ' + missionRef);
                    intentData.append('booking_id', bookingIdVal);
                    intentData.append('access_token', payRoot.querySelector('#etb-pay-access')?.value || '');
                    intentData.append('tip_percentage', payRoot.querySelector('#etb-pay-tip-percent')?.value || '0');
                    intentData.append('tip_amount', payRoot.querySelector('#etb-pay-tip-amount')?.value || '0');

                    const intentRes = await fetch(etbAjax.ajax_url, { method: 'POST', body: intentData }).then(r => r.json());

                    if (!intentRes.success) {
                        payBtn.disabled = false;
                        if (payText) payText.textContent = originalBtnText;
                        showPayFeedback(intentRes.data.message || etbT('Payment initialization failed.'), 'error');
                        return;
                    }

                    // ÉTAPE B : Sécurisation 3D Secure et confirmation bancaire via Stripe.js
                    const confirmRes = await stripe.confirmCardPayment(intentRes.data.client_secret, {
                        payment_method: {
                            card: cardNumber,
                            billing_details: {
                                name: cardholderVal,
                                email: emailVal,
                                address: { country: countryVal }
                            }
                        }
                    });

                    if (confirmRes.error) {
                        payBtn.disabled = false;
                        if (payText) payText.textContent = originalBtnText;
                        showPayFeedback(confirmRes.error.message || etbT('Payment authorization failed.'), 'error');
                        return;
                    }

                    // ÉTAPE C : Clôture officielle de la mission dans WordPress & LimoExpress
                    if (payText) payText.textContent = etbT('Confirming mission...');

                    const paymentIntent = confirmRes.paymentIntent;
                    let last4 = '4242';
                    let brand = 'card';
                    let exp   = '';

                    if (paymentIntent.charges && paymentIntent.charges.data && paymentIntent.charges.data.length > 0) {
                        const cardDetails = paymentIntent.charges.data[0].payment_method_details?.card;
                        if (cardDetails) {
                            last4 = cardDetails.last4 || last4;
                            brand = cardDetails.brand || brand;
                            exp   = (cardDetails.exp_month && cardDetails.exp_year)
                                ? `${cardDetails.exp_month}/${String(cardDetails.exp_year).slice(-2)}`
                                : '';
                        }
                    }

                    const settleData = new FormData();
                    settleData.append('action', 'etb_settle_quote_payment');
                    settleData.append('nonce', etbAjax.nonce);
                    settleData.append('booking_id', bookingIdVal);
                    settleData.append('access_token', payRoot.querySelector('#etb-pay-access')?.value || '');
                    settleData.append('amount', amountVal);
                    settleData.append('payment_intent_id', paymentIntent.id);
                    settleData.append('card_last4', last4);
                    settleData.append('card_brand', brand);
                    settleData.append('card_exp', exp);
                    settleData.append('tip_amount', payRoot.querySelector('#etb-pay-tip-amount')?.value || '0');
                    settleData.append('tip_percentage', payRoot.querySelector('#etb-pay-tip-percent')?.value || '0');

                    const settleRes = await fetch(etbAjax.ajax_url, { method: 'POST', body: settleData }).then(u => u.json());

                    if (settleRes.success) {
                        // Écran de confirmation de paiement réussi
                        const layoutEl = payRoot.querySelector('.etb-checkout-layout');
                        if (layoutEl) {
                            layoutEl.style.setProperty('display', 'block', 'important');
                            layoutEl.innerHTML = '<div class="etb-checkout-card etb-success-card etb-success-card--wide">'
                                + '<div class="etb-success-icon">'
                                + '<svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>'
                                + '</div>'
                                + '<h2 class="etb-success-title">' + etbT('Payment Authorized Successfully!') + '</h2>'
                                + '<p class="etb-success-subtitle">'
                                + etbT('Your payment of %s for Mission %s has been processed.')
                                    .replace('%s', () => '<strong>' + amountVal.toFixed(2) + ' ' + currencySym + '</strong>')
                                    .replace('%s', () => '<strong>' + escapeHtml(missionRef) + '</strong>')
                                + '</p>'
                                + '<div class="etb-success-details etb-success-details--center">'
                                + '<p>' + etbT('An official paid confirmation receipt has been sent to %s.').replace('%s', () => '<strong>' + escapeHtml(emailVal) + '</strong>') + '</p>'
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
                        payBtn.disabled = false;
                        if (payText) payText.textContent = originalBtnText;
                        showPayFeedback(settleRes.data?.message || etbT('Payment registered, but dispatch status update failed.'), 'error');
                    }
                } catch (err) {
                    console.error('Credit card payment error:', err);
                    payBtn.disabled = false;
                    if (payText) payText.textContent = originalBtnText;
                    showPayFeedback(etbT('Communication error during payment. Please try again.'), 'error');
                }
            });
        }

        const showPayFeedback = (msg, type) => {
            if (!feedbackEl) return;
            feedbackEl.textContent = msg;
            feedbackEl.className = 'etb-chk-feedback is-' + type;
            feedbackEl.style.display = 'block';
            feedbackEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
        };
        ctx.showPayFeedback = showPayFeedback;
    });
})(window.etbApp);
