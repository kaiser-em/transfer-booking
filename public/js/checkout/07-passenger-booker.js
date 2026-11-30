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
        const {
            checkoutRoot, firstNameInput, lastNameInput, pickupSignInput, airportCard,
            toggleMyself, toggleGuest, guestFields, paxMinusBtn, paxPlusBtn, paxInputEl
        } = ctx;

        // 5. Bascule Booker Type (Myself / Guest)
        if (toggleMyself && toggleGuest && guestFields) {
            toggleMyself.addEventListener('click', function () {
                toggleMyself.classList.add('active');
                toggleGuest.classList.remove('active');
                guestFields.style.display = 'none';
            });

            toggleGuest.addEventListener('click', function () {
                toggleGuest.classList.add('active');
                toggleMyself.classList.remove('active');
                guestFields.style.display = 'block';
            });
        }

        // 6. Auto-remplissage de la pancarte : Prénom titré + NOM EN MAJUSCULE
        const updateGreetingSign = () => {
            const fName = firstNameInput ? firstNameInput.value.trim() : '';
            const lName = lastNameInput ? lastNameInput.value.trim() : '';
            if (pickupSignInput && !pickupSignInput.dataset.manualEdit) {
                const isSignVisible = airportCard && airportCard.style.display !== 'none' && checkoutRoot.querySelector('#etb-chk-sign-field')?.style.display !== 'none';
                if (isSignVisible && (fName || lName)) {
                    // 1. Prénom : Première lettre en majuscule, reste en minuscule (ex: "krasimir" -> "Krasimir")
                    const formattedFirst = fName ? fName.split(/(\s+|-)/).map(part => {
                        if (part.trim() === '' || part === '-') return part;
                        return part.charAt(0).toUpperCase() + part.slice(1).toLowerCase();
                    }).join('') : '';

                    // 2. Nom : Tout en majuscule (ex: "ivanov" -> "IVANOV")
                    const formattedLast = lName ? lName.toUpperCase() : '';

                    // 3. Combinaison harmonieuse
                    if (formattedFirst && formattedLast) {
                        pickupSignInput.value = `${formattedFirst} ${formattedLast}`;
                    } else {
                        pickupSignInput.value = formattedLast || formattedFirst;
                    }
                } else {
                    pickupSignInput.value = ''; // Reste vide si masqué
                }
            }
        };
        ctx.updateGreetingSign = updateGreetingSign;

        if (firstNameInput) firstNameInput.addEventListener('input', updateGreetingSign);

        // Majuscule automatique sur le nom de famille (Last Name) lors de la saisie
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

        // 7. Compteurs Passagers et Bagages
        if (paxMinusBtn && paxPlusBtn && paxInputEl) {
            paxMinusBtn.addEventListener('click', function () {
                let val = parseInt(paxInputEl.value, 10) || 1;
                if (val > 1) {
                    paxInputEl.value = val - 1;
                }
            });

            paxPlusBtn.addEventListener('click', function () {
                let val = parseInt(paxInputEl.value, 10) || 1;
                const maxLimit = parseInt(paxInputEl.dataset.max, 10) || 3;
                if (val < maxLimit) {
                    paxInputEl.value = val + 1;
                }
            });
        }
    });
})(window.etbApp);
