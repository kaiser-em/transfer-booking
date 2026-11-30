/**
 * Elite Transfer Booking — Page de paiement : select de pays
 *
 * Select personnalisé du pays avec détection clavier.
 *
 * Extrait de booking-widget.js (initStandalonePaymentPage, lignes 5086-5193 de la version monolithique).
 * Contexte partagé : voir payment/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.payment.register('country-select', function (ctx) {
        const { payRoot, countryEl } = ctx;

        // Custom Select Pays sur la page de paiement avec détection clavier & saut par lettre (Typeahead)
        const countrySelect = payRoot.querySelector('#etb-pay-country-select');
        if (countrySelect) {
            const trigger    = countrySelect.querySelector('.etb-custom-select-trigger');
            const label      = countrySelect.querySelector('#etb-pay-country-label');
            const optionsBox = countrySelect.querySelector('.etb-custom-select-options');
            const options    = countrySelect.querySelectorAll('.etb-custom-option');

            trigger.addEventListener('click', function (e) {
                e.stopPropagation();
                countrySelect.classList.toggle('is-open');
            });

            const selectOption = function (opt) {
                options.forEach(o => o.classList.remove('selected', 'highlighted'));
                opt.classList.add('selected');
                const val = opt.dataset.val;
                if (label) label.textContent = opt.textContent.trim();
                if (countryEl) countryEl.value = val;
                countrySelect.classList.remove('is-open');
                trigger.focus();
            };

            options.forEach(opt => {
                opt.addEventListener('click', function (e) {
                    e.stopPropagation();
                    selectOption(this);
                });
            });

            // ── Navigation au clavier (Saut de lettre A-Z, Cycle & Touche Entrée) ──
            let keyBuffer   = '';
            let keyTimer    = null;
            let lastKeyChar = '';
            let cycleIndex  = 0;

            const handleKeyboardSearch = function (e) {
                if (e.key === 'Escape') {
                    countrySelect.classList.remove('is-open');
                    return;
                }

                if (e.key === 'Enter') {
                    if (countrySelect.classList.contains('is-open')) {
                        const highlighted = countrySelect.querySelector('.etb-custom-option.highlighted')
                                         || countrySelect.querySelector('.etb-custom-option.selected');
                        if (highlighted) {
                            e.preventDefault();
                            selectOption(highlighted);
                            return;
                        }
                    }
                }

                // Détection de toute touche alphabétique (A-Z)
                if (e.key.length === 1 && !e.ctrlKey && !e.altKey && !e.metaKey) {
                    e.preventDefault();

                    // Ouvre automatiquement la liste si elle est fermée
                    if (!countrySelect.classList.contains('is-open')) {
                        countrySelect.classList.add('is-open');
                    }

                    const pressedChar = e.key.toLowerCase();
                    clearTimeout(keyTimer);

                    // Cas 1 : Répétition de la même lettre (ex: F, puis F, puis F ➔ France ➔ Fiji ➔ Finland)
                    if (pressedChar === lastKeyChar && keyBuffer.length === 1) {
                        const letterMatches = Array.from(options).filter(opt =>
                            opt.textContent.trim().toLowerCase().startsWith(pressedChar)
                        );

                        if (letterMatches.length > 0) {
                            cycleIndex = (cycleIndex + 1) % letterMatches.length;
                            const targetOpt = letterMatches[cycleIndex];
                            options.forEach(o => o.classList.remove('highlighted'));
                            targetOpt.classList.add('highlighted');
                            targetOpt.scrollIntoView({ block: 'nearest' });
                        }
                    } else {
                        // Cas 2 : Recherche continue (ex: "sp" ➔ Spain)
                        keyBuffer += pressedChar;
                        cycleIndex = 0;

                        const matchedOpt = Array.from(options).find(opt =>
                            opt.textContent.trim().toLowerCase().startsWith(keyBuffer)
                        );

                        if (matchedOpt) {
                            options.forEach(o => o.classList.remove('highlighted'));
                            matchedOpt.classList.add('highlighted');
                            matchedOpt.scrollIntoView({ block: 'nearest' });
                        }
                    }

                    lastKeyChar = pressedChar;
                    keyTimer = setTimeout(() => {
                        keyBuffer = '';
                        lastKeyChar = '';
                    }, 700);
                }
            };

            countrySelect.addEventListener('keydown', handleKeyboardSearch);

            document.addEventListener('click', function (e) {
                if (!countrySelect.contains(e.target)) countrySelect.classList.remove('is-open');
            });
        }
    });
})(window.etbApp);
