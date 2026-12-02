/**
 * Elite Transfer Booking — Checkout : réservant, pancarte et passagers
 *
 * Bascule Myself/Guest, pancarte automatique, majuscules du nom et compteur de passagers.
 *
 * Extrait de booking-widget.js (initCheckoutApp, lignes 4215-4294 de la version monolithique).
 * Contexte partagé : voir checkout/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.checkout.register('passenger-booker', function (ctx) {
        const { etbT } = etbApp.utils;
        const {
            checkoutRoot, firstNameInput, lastNameInput, pickupSignInput, airportCard,
            toggleMyself, toggleGuest, guestFields, paxInputEl
        } = ctx;

        const guestOnlyFields     = checkoutRoot.querySelector('#etb-guest-only-fields');
        const bookerHeadingEl     = checkoutRoot.querySelector('#etb-booker-billing-heading');
        const bookerFirstNameEl   = checkoutRoot.querySelector('#etb-booker-first-name');
        const bookerLastNameEl    = checkoutRoot.querySelector('#etb-booker-last-name');
        const bookerEmailEl       = checkoutRoot.querySelector('#etb-booker-email');
        const bookerPhoneEl       = checkoutRoot.querySelector('#etb-booker-phone');
        const bookerHiddenNameEl  = checkoutRoot.querySelector('#etb-booker-name');

        const syncBookerFullName = () => {
            if (!bookerHiddenNameEl) return;
            const fn = bookerFirstNameEl ? bookerFirstNameEl.value.trim() : '';
            const ln = bookerLastNameEl ? bookerLastNameEl.value.trim() : '';
            bookerHiddenNameEl.value = [fn, ln].filter(Boolean).join(' ');
        };

        const applyBookerMode = (isGuest) => {
            if (toggleMyself && toggleGuest) {
                toggleMyself.classList.toggle('active', !isGuest);
                toggleGuest.classList.toggle('active', isGuest);
            }
            if (guestOnlyFields) {
                guestOnlyFields.style.display = isGuest ? 'block' : 'none';
            }
            if (bookerHeadingEl) {
                bookerHeadingEl.textContent = isGuest
                    ? etbT('Booker / Billing Information')
                    : etbT('Billing Information');
            }
            [bookerFirstNameEl, bookerLastNameEl, bookerEmailEl, bookerPhoneEl].forEach((el) => {
                if (el) el.required = isGuest;
            });
        };
        ctx.applyBookerMode = applyBookerMode;

        // 5. Bascule Booker Type (Myself / Guest)
        if (toggleMyself && toggleGuest && guestFields) {
            toggleMyself.addEventListener('click', function () {
                applyBookerMode(false);
            });

            toggleGuest.addEventListener('click', function () {
                applyBookerMode(true);
            });
        }

        if (bookerFirstNameEl) {
            bookerFirstNameEl.addEventListener('input', syncBookerFullName);
        }
        if (bookerLastNameEl) {
            bookerLastNameEl.addEventListener('input', function () {
                const start = this.selectionStart;
                const end   = this.selectionEnd;
                this.value  = this.value.toUpperCase();
                if (start !== null && end !== null) {
                    this.setSelectionRange(start, end);
                }
                syncBookerFullName();
            });
        }

        // 6. Auto-remplissage de la pancarte : Prénom titré + NOM EN MAJUSCULE
        const updateGreetingSign = () => {
            const fName = firstNameInput ? firstNameInput.value.trim() : '';
            const lName = lastNameInput ? lastNameInput.value.trim() : '';
            if (pickupSignInput && !pickupSignInput.dataset.manualEdit) {
                const isSignVisible = airportCard && airportCard.style.display !== 'none' && checkoutRoot.querySelector('#etb-chk-sign-field')?.style.display !== 'none';
                if (isSignVisible && (fName || lName)) {
                    const formattedFirst = fName ? fName.split(/(\s+|-)/).map(part => {
                        if (part.trim() === '' || part === '-') return part;
                        return part.charAt(0).toUpperCase() + part.slice(1).toLowerCase();
                    }).join('') : '';

                    const formattedLast = lName ? lName.toUpperCase() : '';

                    if (formattedFirst && formattedLast) {
                        pickupSignInput.value = `${formattedFirst} ${formattedLast}`;
                    } else {
                        pickupSignInput.value = formattedLast || formattedFirst;
                    }
                } else {
                    pickupSignInput.value = '';
                }
            }
        };
        ctx.updateGreetingSign = updateGreetingSign;

        if (firstNameInput) firstNameInput.addEventListener('input', updateGreetingSign);

        if (lastNameInput) {
            lastNameInput.addEventListener('input', function () {
                const start = this.selectionStart;
                const end   = this.selectionEnd;
                this.value  = this.value.toUpperCase();
                if (start !== null && end !== null) {
                    this.setSelectionRange(start, end);
                }
                updateGreetingSign();
            });
        }

        if (pickupSignInput) {
            pickupSignInput.addEventListener('input', function () {
                this.dataset.manualEdit = '1';
            });
        }

        // 7. Select Passagers
        if (paxInputEl) {
            paxInputEl.addEventListener('change', function () {
                const maxLimit = parseInt(paxInputEl.dataset.max, 10) || 3;
                let val = parseInt(paxInputEl.value, 10) || 1;
                if (val > maxLimit) {
                    val = maxLimit;
                    paxInputEl.value = String(val);
                }
                if (ctx.sumPax) ctx.sumPax.textContent = String(val);
                if (typeof window.etbForceSyncActiveLeg === 'function') {
                    window.etbForceSyncActiveLeg();
                }
            });
        }
    });
})(window.etbApp);