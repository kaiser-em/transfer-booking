/**
 * Elite Transfer Booking — Checkout : validation et soumission
 *
 * Mutex anti-doublon, verrouillage des boutons, validation, clics Continue / Pay Later / Submit Request.
 *
 * Extrait de booking-widget.js (initCheckoutApp, lignes 4903-5064 de la version monolithique).
 * Contexte partagé : voir checkout/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.checkout.register('submit', function (ctx) {
        const { etbT } = etbApp.utils;
        const {
            checkoutRoot, submitBtn, submitText, requestBtn, requestText, submitQuoteBtn, whatsappBtn, submitQuoteText,
            feedbackEl, vehicleIdInput, firstNameInput, lastNameInput, phoneInputEl, bookerPhoneInputEl,
            executeFinalOrderDispatch
        } = ctx;

        // 12. Validation commune et gestion de soumission anti-doublon (Mutex Lock)
        let isSubmittingCheckout = false;

        const getIdleRequestLabel = () => {
            if (ctx.isUrgentRide) return etbT('Request Urgent Booking');
            return etbT('Submit Request');
        };

        const setCheckoutButtonsLocked = (locked, isPayLaterClick = false, activeBtn = null) => {
            isSubmittingCheckout = locked;

            const allButtons = [submitBtn, requestBtn, submitQuoteBtn, whatsappBtn].filter(Boolean);
            allButtons.forEach((btn) => {
                if (btn === activeBtn) {
                    btn.disabled = locked;
                    if (locked) {
                        btn.style.opacity = '0.85';
                        btn.style.pointerEvents = 'none';
                    } else {
                        btn.style.opacity = '1';
                        btn.style.pointerEvents = 'auto';
                        btn.style.display = '';
                    }
                } else {
                    if (locked) {
                        btn.style.display = 'none';
                        btn.disabled = true;
                    } else {
                        btn.style.display = '';
                        btn.disabled = false;
                    }
                }
            });

            if (submitBtn && submitText && !ctx.isSpecialApprovalFlow) {
                if (locked && activeBtn === submitBtn) {
                    submitText.textContent = ctx.isQuoteRide ? etbT('Submitting Quote Request...') : etbT('Securing & Redirecting...');
                } else if (!locked) {
                    submitText.textContent = ctx.isQuoteRide ? etbT('Submit Request') : etbT('Book & Pay');
                }
            }

            if (requestBtn && requestText) {
                if (locked && activeBtn === requestBtn) {
                    requestText.textContent = ctx.isQuoteRide ? etbT('Submitting Quote Request...') : etbT('Submitting Request...');
                } else if (!locked) {
                    requestText.textContent = getIdleRequestLabel();
                }
            }

            if (submitQuoteBtn && submitQuoteText) {
                if (locked && activeBtn === submitQuoteBtn) {
                    submitQuoteText.textContent = etbT('Submitting Quote Request...');
                } else if (!locked) {
                    submitQuoteText.textContent = etbT('Submit Request');
                }
            }

            if (payLaterLink) {
                if (locked) {
                    payLaterLink.style.pointerEvents = 'none';
                    payLaterLink.style.opacity = '0.4';
                    if (isPayLaterClick) payLaterLink.textContent = etbT('Registering order...');
                } else {
                    payLaterLink.style.pointerEvents = 'auto';
                    payLaterLink.style.opacity = '1';
                    payLaterLink.textContent = etbT('Or book now and Pay Later ➔');
                }
            }
        };
        ctx.setCheckoutButtonsLocked = setCheckoutButtonsLocked;

        const validatePhoneInstance = (inputEl, itiInstance, isRequired) => {
            const rawPhone    = inputEl ? inputEl.value.trim() : '';
            const digitsCount = rawPhone.replace(/\D/g, '').length;

            if (!rawPhone) {
                if (!isRequired) return true;
                showFeedback(etbT('Please enter a mobile phone number for chauffeur SMS updates.'), 'error');
                if (inputEl) inputEl.focus();
                return false;
            }

            if (digitsCount < 5) {
                showFeedback(etbT('Please enter a valid phone number for the selected country.'), 'error');
                if (inputEl) inputEl.focus();
                return false;
            }

            const hasUtils = !!(window.intlTelInput && window.intlTelInput.utils);
            if (itiInstance && typeof itiInstance.isValidNumber === 'function' && hasUtils) {
                if (!itiInstance.isValidNumber()) {
                    showFeedback(etbT('Please enter a valid phone number for the selected country.'), 'error');
                    if (inputEl) inputEl.focus();
                    return false;
                }
            }
            return true;
        };

        const validatePassengerStep = () => {
            const fNameVal  = firstNameInput ? firstNameInput.value.trim() : '';
            const lNameVal  = lastNameInput ? lastNameInput.value.trim() : '';
            const emailVal  = checkoutRoot.querySelector('#etb-passenger-email')?.value.trim() || '';
            const vehicleId = vehicleIdInput ? vehicleIdInput.value : '';

            if (!fNameVal || !lNameVal) {
                showFeedback(etbT('Please enter the passenger first and last name.'), 'error');
                return false;
            }
            if (!emailVal || !emailVal.includes('@')) {
                showFeedback(etbT('Please enter a valid email address for ride confirmation.'), 'error');
                return false;
            }

            // Validation du téléphone passager (obligatoire) et réservant (si mode Guest ou rempli)
            if (!validatePhoneInstance(phoneInputEl, ctx.phoneIti, true)) {
                return false;
            }

            const isGuestMode = checkoutRoot.querySelector('input[name="etb_booker_type"]:checked')?.value === 'guest';
            if (bookerPhoneInputEl && !validatePhoneInstance(bookerPhoneInputEl, ctx.bookerPhoneIti, isGuestMode)) {
                return false;
            }

            if (!vehicleId) {
                showFeedback(etbT('No vehicle selected. Please return and choose a vehicle.'), 'error');
                return false;
            }
            return true;
        };

        // Clic sur le Bouton Principal (Book & Pay standard uniquement)
        if (submitBtn) {
            submitBtn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                if (feedbackEl) feedbackEl.style.display = 'none';

                if (isSubmittingCheckout) return;
                if (!validatePassengerStep()) return;

                // Verrouillage immédiat et total de tous les boutons et liens
                setCheckoutButtonsLocked(true, false, submitBtn);

                executeFinalOrderDispatch(null, false);
            });
        }

        // Clic sur le Bouton de Demande (Urgent / Upon Request / Custom Quote)
        if (requestBtn) {
            requestBtn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                if (feedbackEl) feedbackEl.style.display = 'none';

                if (isSubmittingCheckout) return;
                if (!validatePassengerStep()) return;

                setCheckoutButtonsLocked(true, false, requestBtn);

                executeFinalOrderDispatch(null, false);
            });
        }

        // Clic sur le lien "Pay Later"
        const payLaterLink = checkoutRoot.querySelector('#etb-chk-pay-later-link');
        if (payLaterLink) {
            payLaterLink.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                if (feedbackEl) feedbackEl.style.display = 'none';

                if (isSubmittingCheckout) return;
                if (!validatePassengerStep()) return;

                // Verrouillage immédiat et total de tous les boutons et liens
                setCheckoutButtonsLocked(true, true);

                executeFinalOrderDispatch(null, true);
            });
        }


        // Clic sur le bouton "Submit Request" (Quote flow) - nouvelle UI deux boutons
        if (submitQuoteBtn) {
            submitQuoteBtn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                if (feedbackEl) feedbackEl.style.display = 'none';

                if (isSubmittingCheckout) return;
                if (!validatePassengerStep()) return;

                // Verrouillage immédiat et total de tous les boutons et liens
                setCheckoutButtonsLocked(true, true, submitQuoteBtn);

                // Quote flow : isPayLater = true (crée la réservation, envoie à Kymark comme quote)
                // isSubmitRequest = true : on envoie tous les détails (prix, tips, notes) avec statut quote
                executeFinalOrderDispatch(null, true, true);
            });
        }


        const showFeedback = function (msg, type) {
            if (!feedbackEl) return;
            feedbackEl.textContent = msg;
            feedbackEl.className = 'etb-chk-feedback is-' + type;
            feedbackEl.style.display = 'block';
            feedbackEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
        };
        ctx.showFeedback = showFeedback;
    });
})(window.etbApp);
