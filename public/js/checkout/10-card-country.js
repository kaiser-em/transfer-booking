/**
 * Elite Transfer Booking — Checkout : saisie carte et pays
 *
 * Formatage numéro / expiration / CVC, marque de carte et select de pays personnalisé.
 *
 * Extrait de booking-widget.js (initCheckoutApp, lignes 4640-4733 de la version monolithique).
 * Contexte partagé : voir checkout/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.checkout.register('card-country', function (ctx) {
        const { checkoutRoot, cardNumInput, cardExpInput, cardCvcInput, cardBrandBadges } = ctx;

        // 9. Formatage et allumage de la marque de carte
        if (cardNumInput) {
            cardNumInput.addEventListener('input', function () {
                let val = this.value.replace(/\D/g, '').substring(0, 16);
                let formatted = val.replace(/(\d{4})(?=\d)/g, '$1 ');
                this.value = formatted;

                cardBrandBadges.forEach(b => b.classList.remove('active'));
                if (val.startsWith('4')) {
                    const visa = checkoutRoot.querySelector('.etb-brand-badge.visa');
                    if (visa) visa.classList.add('active');
                } else if (/^(5[1-5]|2[2-7])/.test(val)) {
                    const mc = checkoutRoot.querySelector('.etb-brand-badge.mc');
                    if (mc) mc.classList.add('active');
                } else if (/^(34|37)/.test(val)) {
                    const amex = checkoutRoot.querySelector('.etb-brand-badge.amex');
                    if (amex) amex.classList.add('active');
                }
            });
        }

        if (cardExpInput) {
            cardExpInput.addEventListener('keydown', function (e) {
                if (e.key === 'Backspace') {
                    const val = this.value;
                    if (val.length === 5 && this.selectionStart >= 3) {
                        e.preventDefault();
                        this.value = val.substring(0, 1);
                    } else if (val.endsWith(' / ')) {
                        e.preventDefault();
                        this.value = val.slice(0, -3);
                    }
                }
            });

            cardExpInput.addEventListener('input', function (e) {
                if (e.inputType === 'deleteContentBackward') return;
                let digits = this.value.replace(/\D/g, '');

                if (digits.length >= 1) {
                    if (digits.length === 1 && parseInt(digits, 10) > 1) digits = '0' + digits;
                    if (digits.length >= 2) {
                        let month = parseInt(digits.substring(0, 2), 10);
                        if (month === 0) month = 1;
                        if (month > 12) month = 12;
                        digits = String(month).padStart(2, '0') + digits.substring(2);
                    }
                }

                digits = digits.substring(0, 4);
                this.value = (digits.length >= 2) ? (digits.substring(0, 2) + ' / ' + digits.substring(2)) : digits;
            });
        }

        if (cardCvcInput) {
            cardCvcInput.addEventListener('input', function () {
                this.value = this.value.replace(/\D/g, '').substring(0, 4);
            });
        }

        // 10. Custom Select Pays
        const countrySelectWrapper = checkoutRoot.querySelector('#etb-country-custom-select');
        if (countrySelectWrapper) {
            const countryTrigger = countrySelectWrapper.querySelector('.etb-custom-select-trigger');
            const countryLabel   = countrySelectWrapper.querySelector('#etb-country-selected-label');
            const countryOptions = countrySelectWrapper.querySelectorAll('.etb-custom-option');
            const countryInput   = checkoutRoot.querySelector('#etb-card-country');

            countryTrigger.addEventListener('click', function (e) {
                e.stopPropagation();
                countrySelectWrapper.classList.toggle('is-open');
            });

            countryOptions.forEach(opt => {
                opt.addEventListener('click', function (e) {
                    e.stopPropagation();
                    countryOptions.forEach(o => o.classList.remove('selected'));
                    this.classList.add('selected');

                    const val  = this.dataset.val;
                    const text = this.textContent.trim();

                    if (countryLabel) countryLabel.textContent = text;
                    if (countryInput) countryInput.value = val;

                    countrySelectWrapper.classList.remove('is-open');
                });
            });

            document.addEventListener('click', function (e) {
                if (!countrySelectWrapper.contains(e.target)) {
                    countrySelectWrapper.classList.remove('is-open');
                }
            });
        }
    });
})(window.etbApp);
