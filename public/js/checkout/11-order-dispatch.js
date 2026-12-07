/**
 * Elite Transfer Booking — Checkout : retour étape 1 et envoi de la commande
 *
 * Lien retour vers les coordonnées et fonction universelle de finalisation et dispatch.
 *
 * Extrait de booking-widget.js (initCheckoutApp, lignes 4736-4900 de la version monolithique).
 * Contexte partagé : voir checkout/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.checkout.register('order-dispatch', function (ctx) {
        const { escapeHtml, etbT } = etbApp.utils;
        const { checkoutRoot, formEl, submitText, requestText, step1Panel, step2Panel, backToStep1Btn } = ctx;

        const getIdleMainLabel = () => {
            if (ctx.isUrgentRide) return etbT('Request Urgent Booking');
            if (ctx.isSpecialApprovalFlow || ctx.isQuoteRide) return etbT('Submit Request');
            return etbT('Book & Pay');
        };

        // 11. Lien retour : Revenir à l'Étape 1 (Coordonnées)
        if (backToStep1Btn) {
            backToStep1Btn.addEventListener('click', function (e) {
                e.preventDefault();
                if (step2Panel) step2Panel.style.display = 'none';
                if (step1Panel) step1Panel.style.display = 'block';
                ctx.currentCheckoutStep = 1;
                if (ctx.isSpecialApprovalFlow && requestText) {
                    requestText.textContent = getIdleMainLabel();
                } else if (submitText && !ctx.isSpecialApprovalFlow) {
                    submitText.textContent = getIdleMainLabel();
                }
                checkoutRoot.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        }

        // 11bis. Fonction universelle de finalisation et dispatch (Accessible pour Étape 1 & Étape 2)
        const executeFinalOrderDispatch = (paymentLogsData, isPayLater = false, isSubmitRequest = false) => {
            // Force la synchronisation des données de l'onglet actif juste avant l'envoi
            if (typeof window.etbForceSyncActiveLeg === 'function') window.etbForceSyncActiveLeg();

            if (ctx.isSpecialApprovalFlow && requestText) {
                requestText.textContent = etbT('Dispatching ...');
            } else if (submitText && !ctx.isSpecialApprovalFlow) {
                submitText.textContent = isPayLater ? etbT('Registering...') : etbT('Dispatching ...');
            }

            const emailVal = checkoutRoot.querySelector('#etb-passenger-email')?.value.trim() || '';
            const tipVal   = checkoutRoot.querySelector('#etb-chk-tip-amount')?.value || '0';

            const formData = new FormData(formEl);

            // Surcharge du pourboire : le HTML peut avoir "None" checked par défaut,
            // on force la valeur réelle de la pilule active et du montant calculé.
            var activeTipPct = 0;
            var activeTipPill = checkoutRoot.querySelector('.etb-tip-pill.active');
            if (activeTipPill) {
                activeTipPct = parseInt(activeTipPill.dataset.tip, 10) || 0;
            }
            formData.set('etb_driver_tip', String(activeTipPct));
            formData.set('etb_tip_amount', String(tipVal));

            // Injection du numéro international certifié E.164 (ex: +33612345678) pour LimoExpress
            if (ctx.phoneIti) {
                const fullPhone = ctx.phoneIti.getNumber();
                if (fullPhone) {
                    formData.set('etb_phone', fullPhone);
                }
            }

            // Injection du téléphone réservataire (Booker Phone) en E.164 pour l'admin
            if (ctx.bookerPhoneIti) {
                const bookerFullPhone = ctx.bookerPhoneIti.getNumber();
                if (bookerFullPhone) {
                    formData.set('etb_booker_phone', bookerFullPhone);
                }
            }

            formData.append('action', 'etb_submit_checkout');
            formData.append('nonce', etbAjax.nonce);
            if (isPayLater) {
                formData.set('etb_pay_later', '1');
            }
            if (isSubmitRequest) {
                formData.set('etb_submit_request', '1');
            }

            fetch(etbAjax.ajax_url, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(res => {
                if (res.success) {
                    // On NE vide PAS etb_checkout_data ici : il est nécessaire au retour
                    // depuis la page de paiement pour restaurer le pourboire (et les autres
                    // infos du checkout) dans le récapitulatif. Le nettoyage interviendra
                    // uniquement si besoin après confirmation finale du paiement.

                    // SI PAIEMENT IMMÉDIAT : Redirection vers la page de paiement
                    const isExplicitPayLater = isPayLater || formData.get('etb_pay_later') === '1';
                    const isUrgentBooking    = formData.get('etb_is_urgent') === '1';
                    const isUponRequest      = formData.get('etb_is_upon_request') === '1';

                    // On ne redirige PAS si c'est urgent, upon request, quote ou validation manuelle serveur
                    const serverManualApproval = !!(res.data && res.data.requires_manual_approval);
                    if (!ctx.isQuoteRide && !ctx.isSpecialApprovalFlow && !isExplicitPayLater && !isUrgentBooking && !isUponRequest && !serverManualApproval && res.data && res.data.payment_url) {
                        if (submitText) submitText.textContent = etbT('Opening Payment...');
                        window.location.href = res.data.payment_url;
                        return;
                    }

                    // Déverrouillage si écran de confirmation sur place
                    ctx.setCheckoutButtonsLocked(false);

                    // Affichage de l'écran de confirmation
                    const homeReturnUrl = (typeof etbAjax !== 'undefined' && etbAjax.home_url)
                        ? etbAjax.home_url
                        : (window.location.origin + '/');

                   const leftCol = checkoutRoot.querySelector('.etb-checkout-left-col');
                    if (leftCol) {
                        const rawRef = String(res.data.booking_ref || res.data.booking_id || '').replace(/^#+/, '');
                        const finalDisplayRef = rawRef ? ('#' + rawRef) : ('#' + res.data.booking_id);
                        let successTitle    = etbT('Reservation Registered (Payment Pending)');
                        let successSubtitle = etbT('Your reservation %s has been registered.').replace('%s', '<strong>' + escapeHtml(finalDisplayRef) + '</strong>');
                        let successDetails  = '<p style="margin: 6px 0;">' + etbT('An email with your secure payment link has been sent to %s.').replace('%s', '<strong>' + escapeHtml(emailVal) + '</strong>') + '</p>'
                            + '<p style="margin: 6px 0;">' + etbT('You can complete your payment anytime before pickup to confirm your chauffeur.') + '</p>';

                       if (isSubmitRequest) {
                            successTitle    = etbT('Quote Request Submitted!');
                            successSubtitle = etbT('Request %s has been sent to our team.').replace('%s', '<strong>' + escapeHtml(finalDisplayRef) + '</strong>');
                            successDetails  = '<p style="margin: 6px 0;">' + etbT('Confirmation send to %s.').replace('%s', '<strong>' + escapeHtml(emailVal) + '</strong>') + '</p>'
                                + '<p style="margin: 6px 0;">' + etbT('Personalized quote within %s.').replace('%s', '<strong>' + etbT('1 hour') + '</strong>') + '</p>';
                       } else if (isUrgentBooking) {
                            successTitle    = etbT('Availability Request Submitted!');
                            successSubtitle = etbT('Availability request %s has been sent to our team.').replace('%s', '<strong>' + escapeHtml(finalDisplayRef) + '</strong>');
                            successDetails  = '<p style="margin: 6px 0;">' + etbT('Our team is immediately verifying chauffeur allocation for your pickup time.') + '</p>'
                                + '<p style="margin: 6px 0;">' + etbT('You will receive final confirmation within %s.').replace('%s', '<strong>' + etbT('1 hour') + '</strong>') + '</p>';
                       } else if (isUponRequest) {
                            successTitle    = etbT('Request Submitted!');
                            successSubtitle = etbT('Your request %s has been sent to our team.').replace('%s', '<strong>' + escapeHtml(finalDisplayRef) + '</strong>');
                            successDetails  = '<p style="margin: 6px 0;">' + etbT('A confirmation email will be sent to you as soon as possible.').replace('%s', '<strong>' + escapeHtml(emailVal) + '</strong>') + '</p>';
                       } else if (ctx.isQuoteRide) {
                            successTitle    = etbT('Quote Request Submitted!');
                            successSubtitle = etbT('Your quote request %s has been sent to our team.').replace('%s', '<strong>' + escapeHtml(finalDisplayRef) + '</strong>');
                            successDetails  = '<p style="margin: 6px 0;">' + etbT('Confirmation sent to %s.').replace('%s', '<strong>' + escapeHtml(emailVal) + '</strong>') + '</p>'
                                + '<p style="margin: 6px 0;">' + etbT('Personalized quote within %s.').replace('%s', '<strong>' + etbT('1 hour') + '</strong>') + '</p>';
                       }

                        // Masquage propre de la colonne droite et centrage
                        const rightCol = checkoutRoot.querySelector('.etb-checkout-right-col');
                        if (rightCol) rightCol.style.setProperty('display', 'none', 'important');

                        // Masquage de l'en-tête de checkout (bouton "Edit Ride Details" + titre de page)
                        // car l'écran de succès possède déjà son propre titre (Quote Request / Urgent Booking / Reservation)
                        const topNav = checkoutRoot.querySelector('.etb-checkout-top-nav');
                        if (topNav) topNav.style.setProperty('display', 'none', 'important');

                        const layoutGrid = checkoutRoot.querySelector('.etb-checkout-layout');
                        if (layoutGrid) {
                            layoutGrid.style.setProperty('grid-template-columns', '1fr', 'important');
                            layoutGrid.style.setProperty('max-width', '680px', 'important');
                            layoutGrid.style.setProperty('margin', '0 auto', 'important');
                        }

                        leftCol.innerHTML = '<div class="etb-checkout-card etb-success-card">'
                            + '<div class="etb-success-icon">'
                            + '<svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>'
                            + '</div>'
                            + '<h2 class="etb-success-title">' + successTitle + '</h2>'
                            + '<p class="etb-success-subtitle">' + successSubtitle + '</p>'
                            + '<div class="etb-success-details">'
                            + successDetails
                            + '</div>'
                            + '<div class="etb-success-actions">'
                            + '<a href="' + encodeURI(homeReturnUrl) + '" class="etb-chk-submit-btn etb-success-btn">' + etbT('Return to Home') + '</a>'
                            + '<a href="' + encodeURI(etbAjax.transfer_url || '/') + '" class="etb-chk-submit-btn etb-success-btn etb-success-btn-secondary etb-return-to-booking">' + etbT('Return to Booking') + '</a>'
                            + '</div>'
                            + '</div>';

                        checkoutRoot.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                } else {
                    ctx.setCheckoutButtonsLocked(false);
                    ctx.showFeedback(res.data.message || etbT('Booking creation failed.'), 'error');
                }
            })
            .catch(err => {
                console.error('Final dispatch error:', err);
                ctx.setCheckoutButtonsLocked(false);
                ctx.showFeedback(etbT('Communication error. Please try again.'), 'error');
            });
        };
        ctx.executeFinalOrderDispatch = executeFinalOrderDispatch;
    });
})(window.etbApp);
