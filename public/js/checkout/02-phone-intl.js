/**
 * Elite Transfer Booking — Checkout : téléphones internationaux
 *
 * Initialisation d'intl-tel-input (v29.5.7, bundle local avec libphonenumber)
 * pour les téléphones passager (#etb-passenger-phone) et réservant (#etb-booker-phone) :
 *   - Détection automatique du pays et du drapeau par IP (avec repli fiable sur 'fr')
 *   - Formatage automatique en direct lors de la saisie
 *   - Normalisation et formatage automatique au copier-coller (+, 00, (0), points, tirets, autofill)
 *   - Restauration sans conflit avec la détection IP asynchrone
 *
 * Contexte partagé : voir checkout/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.checkout.register('phone-intl', function (ctx) {
        const { checkoutRoot, phoneInputEl, bookerPhoneInputEl } = ctx;

        const EXCLUDED_COUNTRIES = ['gg', 'je', 'im'];
        const PREFERRED_ORDER    = ['fr', 'mc', 'gb', 'us', 'ch', 'ae', 'de', 'it'];
        const EXCLUDED_TO_GB     = { gg: 'gb', je: 'gb', im: 'gb' };
        const IP_PROVIDERS = [
            { url: 'https://ipapi.co/json/',  extract: (d) => d && (d.country_code || d.country) },
            { url: 'https://ipinfo.io/json',  extract: (d) => d && d.country },
            { url: 'https://api.country.is/', extract: (d) => d && d.country },
        ];

        const getUtils = () => (window.intlTelInput && window.intlTelInput.utils) || null;

        const normalizeIso2 = (raw) => {
            if (!raw || typeof raw !== 'string') return '';
            let iso = raw.trim().toLowerCase();
            if (EXCLUDED_TO_GB[iso]) iso = EXCLUDED_TO_GB[iso];
            if (!/^[a-z]{2}$/.test(iso)) return '';
            if (window.intlTelInput && typeof window.intlTelInput.getAllCountries === 'function') {
                const known = window.intlTelInput.getAllCountries().some((c) => c.iso2 === iso);
                if (!known) return '';
            }
            return iso;
        };

        // Détection du pays par IP (Promise pour v29.5.7 initialCountryLookup),
        // mise en cache pour toute la page afin d'alimenter passager et réservant ensemble.
        let ipCountryPromise = null;
        const detectCountryByIP = () => {
            if (ipCountryPromise) return ipCountryPromise;

            ipCountryPromise = new Promise((resolve) => {
                let settled = false;
                const finish = (iso) => {
                    if (settled) return;
                    settled = true;
                    clearTimeout(globalTimer);
                    resolve(normalizeIso2(iso) || 'fr');
                };

                const globalTimer = setTimeout(() => finish('fr'), 3200);

                const fetchWithTimeout = (provider) => {
                    const ctrl  = typeof AbortController !== 'undefined' ? new AbortController() : null;
                    const timer = ctrl ? setTimeout(() => ctrl.abort(), 1600) : null;
                    return fetch(provider.url, ctrl ? { signal: ctrl.signal } : undefined)
                        .then((res) => (res && res.ok ? res.json() : null))
                        .then((data) => normalizeIso2(provider.extract(data)))
                        .catch(() => '')
                        .finally(() => { if (timer) clearTimeout(timer); });
                };

                (async () => {
                    for (let i = 0; i < IP_PROVIDERS.length; i++) {
                        if (settled) return;
                        const iso = await fetchWithTimeout(IP_PROVIDERS[i]);
                        if (iso) {
                            finish(iso);
                            return;
                        }
                    }
                    finish('fr');
                })();
            });

            return ipCountryPromise;
        };

        // Formate des chiffres nationaux pour un pays donné avec libphonenumber (as-you-type),
        // en retirant l'indicatif (+XX) puisque separateDialCode est actif.
        const formatDigitsForCountry = (digits, countryData) => {
            if (!digits) return '';
            const utils    = getUtils();
            const iso2     = (countryData && countryData.iso2) ? countryData.iso2 : 'fr';
            const dialCode = (countryData && countryData.dialCode) ? String(countryData.dialCode) : '';

            if (utils && typeof utils.formatNumberAsYouType === 'function' && dialCode) {
                try {
                    const formatted = utils.formatNumberAsYouType('+' + dialCode + digits, iso2);
                    const prefix    = '+' + dialCode;
                    if (formatted && formatted.startsWith(prefix)) {
                        const national = formatted.slice(prefix.length).replace(/^[\s-]+/, '');
                        if (national && !national.startsWith('+')) {
                            return national;
                        }
                    }
                } catch (e) {}
            }

            // Repli léger si utils indisponible
            return digits.replace(/(\d{3})(?=\d)/g, '$1 ').trim();
        };

        // Calcule la nouvelle position du curseur correspondant au même nombre de chiffres avant lui.
        const caretIndexForDigitCount = (formatted, digitCount) => {
            if (digitCount <= 0) return 0;
            let seen = 0;
            for (let i = 0; i < formatted.length; i++) {
                if (/[0-9]/.test(formatted.charAt(i))) {
                    seen++;
                    if (seen === digitCount) return i + 1;
                }
            }
            return formatted.length;
        };

        // Nettoie le préfixe trunk national (ex: 0 en France/UK/CH/DE/MG, 1 aux US/CA)
        // lorsque l'indicatif est déjà séparé. Préserve le 0 significatif (ex: Italie, Côte d'Ivoire).
        const stripTrunkPrefix = (digits, countryData, allowSingleZero) => {
            if (!digits || !countryData || !countryData.nationalPrefix) return digits;
            const prefix = String(countryData.nationalPrefix);
            if (prefix === '0') {
                // On garde "0" isolé ou "00..." pendant la frappe pour permettre de taper "0033..."
                if (/^0[1-9]/.test(digits)) {
                    return digits.slice(1);
                }
                if (allowSingleZero && digits === '0') {
                    return '';
                }
            } else if (prefix === '1' && countryData.dialCode === '1') {
                if (digits.length === 11 && digits.startsWith('1')) {
                    return digits.slice(1);
                }
            }
            return digits;
        };

        const dispatchPersistEvent = (inputEl) => {
            try {
                inputEl.dispatchEvent(new CustomEvent('input', {
                    bubbles: true,
                    cancelable: true,
                    detail: { isSetNumber: true },
                }));
            } catch (e) {}
        };

        // Applique une chaîne internationale (+... ou 00...) ou nationale sur l'instance iti.
        const applyPhoneString = (iti, inputEl, rawValue, allowCountrySwitch = true) => {
            if (!iti || !inputEl) return;
            const utils = getUtils();
            let cleaned = String(rawValue || '').replace(/^tel:\s*/i, '').trim();
            if (!cleaned) {
                inputEl.value = '';
                dispatchPersistEvent(inputEl);
                return;
            }

            // Retire (0) fréquent dans les numéros internationaux copiés (+33 (0) 6 12 34 56 78)
            cleaned = cleaned.replace(/\(\s*0\s*\)/g, '');
            let compact = cleaned.replace(/[\s().\-\/]/g, '');

            if (allowCountrySwitch && /^00[1-9]/.test(compact)) {
                compact = '+' + compact.slice(2);
            }

            if (allowCountrySwitch && compact.startsWith('+') && compact.length > 1) {
                const intlCompact = '+' + compact.replace(/\D/g, '').slice(0, 15);
                inputEl._etbInternalUpdate = true;
                try {
                    iti.setNumber(intlCompact);
                } finally {
                    inputEl._etbInternalUpdate = false;
                }

                const newCountry = iti.getSelectedCountry();
                if (newCountry && newCountry.iso2) {
                    inputEl.dataset.etbCountryLocked = newCountry.iso2;
                }

                // Si le numéro est partiel ou contenait un 0 trunk après +CC, on garantit un formatage net
                let currentDigits = inputEl.value.replace(/\D/g, '');
                if (newCountry && newCountry.dialCode && inputEl.value.trim().startsWith('+')) {
                    if (currentDigits.startsWith(newCountry.dialCode)) {
                        currentDigits = currentDigits.slice(newCountry.dialCode.length);
                    }
                }
                const cleanNational = stripTrunkPrefix(currentDigits, newCountry, true).slice(0, 15);
                const formatted = formatDigitsForCountry(cleanNational, newCountry);
                if (formatted && formatted !== inputEl.value) {
                    inputEl.value = formatted;
                }
                dispatchPersistEvent(inputEl);
                return;
            }

            // Cas national (sans + ni 00)
            const country = iti.getSelectedCountry();
            let digits    = compact.replace(/\D/g, '');

            // Si l'utilisateur a collé l'indicatif du pays sélectionné sans '+' (ex: 33612345678 en France)
            if (country && country.dialCode && digits.startsWith(country.dialCode) && digits.length > country.dialCode.length + 4) {
                if (utils && typeof utils.isValidNumber === 'function') {
                    const validWithPlus    = utils.isValidNumber('+' + digits, country.iso2);
                    const validWithoutPlus = utils.isValidNumber(digits, country.iso2);
                    if (validWithPlus && !validWithoutPlus) {
                        digits = digits.slice(country.dialCode.length);
                    }
                }
            }

            digits = stripTrunkPrefix(digits, country, true).slice(0, 15);
            inputEl.value = formatDigitsForCountry(digits, country);
            dispatchPersistEvent(inputEl);
        };

        // Initialise un champ téléphone avec intl-tel-input v29.5.7 et branche saisie + collage.
        const setupPhoneField = (inputEl) => {
            if (!inputEl || typeof window.intlTelInput === 'undefined') return null;

            const initialRawValue = (inputEl.value || '').trim();

            const iti = window.intlTelInput(inputEl, {
                initialCountry: '',
                initialCountryLookup: detectCountryByIP,
                countryOrder: PREFERRED_ORDER,
                excludeCountries: EXCLUDED_COUNTRIES,
                separateDialCode: true,
                countrySearch: true,
                formatAsYouType: true,
                strictMode: true,
                placeholderNumberPolicy: 'AGGRESSIVE',
                placeholderNumberType: 'MOBILE',
                countrySelectorMode: 'AUTO',
                dropdownParent: document.body,
                fullscreenParent: document.body,
                matchDropdownWidth: true,
            });

            // Si une valeur était déjà pré-remplie (ex: mode édition), on l'harmonise tout de suite.
            if (initialRawValue) {
                applyPhoneString(iti, inputEl, initialRawValue, true);
            }

            // Protège la sélection manuelle ou restaurée contre un retour tardif du geo-IP.
            if (iti.promise && typeof iti.promise.then === 'function') {
                iti.promise.then(() => {
                    const lockedIso = inputEl.dataset.etbCountryLocked;
                    if (lockedIso) {
                        const current = iti.getSelectedCountry();
                        if (!current || current.iso2 !== lockedIso) {
                            const prevVal = inputEl.value;
                            iti.setSelectedCountry(lockedIso);
                            if (prevVal) {
                                applyPhoneString(iti, inputEl, prevVal, false);
                            }
                        }
                    }
                }).catch(() => {});
            }

            // 1. Gestion complète du copier-coller (international +, 00, (0), ponctuation, national)
            inputEl.addEventListener('paste', function (e) {
                const clip = e.clipboardData ? e.clipboardData.getData('text') : '';
                if (!clip) return;

                e.preventDefault();
                e.stopImmediatePropagation();

                let cleaned = clip.replace(/^tel:\s*/i, '').trim().replace(/\(\s*0\s*\)/g, '');
                let compact = cleaned.replace(/[\s().\-\/]/g, '');
                if (/^00[1-9]/.test(compact)) {
                    compact = '+' + compact.slice(2);
                }

                // Collage d'un numéro international complet : remplace le champ et détecte le pays
                if (compact.startsWith('+') && compact.length > 1) {
                    applyPhoneString(iti, inputEl, compact, true);
                    const endPos = inputEl.value.length;
                    if (typeof inputEl.setSelectionRange === 'function') {
                        inputEl.setSelectionRange(endPos, endPos);
                    }
                    return;
                }

                // Collage national : fusionne avec la sélection courante (ou remplace si tout sélectionné)
                const selStart = inputEl.selectionStart !== null ? inputEl.selectionStart : inputEl.value.length;
                const selEnd   = inputEl.selectionEnd !== null ? inputEl.selectionEnd : inputEl.value.length;
                const before   = inputEl.value.slice(0, selStart).replace(/\D/g, '');
                const after    = inputEl.value.slice(selEnd).replace(/\D/g, '');
                let pastedDigits = compact.replace(/\D/g, '');

                const country = iti.getSelectedCountry();
                if (!before && !after && country && country.dialCode && pastedDigits.startsWith(country.dialCode) && pastedDigits.length > country.dialCode.length + 4) {
                    const utils = getUtils();
                    if (utils && typeof utils.isValidNumber === 'function') {
                        if (utils.isValidNumber('+' + pastedDigits, country.iso2) && !utils.isValidNumber(pastedDigits, country.iso2)) {
                            pastedDigits = pastedDigits.slice(country.dialCode.length);
                        }
                    }
                }

                let combined = stripTrunkPrefix(before + pastedDigits + after, country, true).slice(0, 15);
                const formatted = formatDigitsForCountry(combined, country);
                inputEl.value = formatted;

                const digitsBeforeCaret = stripTrunkPrefix(before + pastedDigits, country, true).length;
                const newCaret = caretIndexForDigitCount(formatted, Math.min(digitsBeforeCaret, combined.length));
                if (typeof inputEl.setSelectionRange === 'function') {
                    inputEl.setSelectionRange(newCaret, newCaret);
                }
                dispatchPersistEvent(inputEl);
            }, true);

            // 2. Normalisation complémentaire à la frappe et à l'autofill navigateur
            inputEl.addEventListener('input', function (e) {
                if (inputEl._etbInternalUpdate) return;
                if (e && e.detail && (e.detail.isSetNumber || e.detail.isCountryChange)) return;
                if (e && (e.inputType === 'deleteContentBackward' || e.inputType === 'deleteContentForward')) return;

                const raw = inputEl.value || '';
                if (!raw) return;

                // Autofill ou saisie d'un numéro international complet (+... ou 00...)
                const compact = raw.replace(/\(\s*0\s*\)/g, '').replace(/[\s().\-\/]/g, '');
                if (raw.includes('+') || (compact.length >= 6 && /^00[1-9]/.test(compact))) {
                    applyPhoneString(iti, inputEl, raw, true);
                    return;
                }

                // Retrait du 0 initial dès qu'un chiffre significatif suit (ex: "06" -> "6")
                // afin que formatAsYouType formate immédiatement "6 12 34 56 78".
                const country = iti.getSelectedCountry();
                if (country && country.nationalPrefix === '0' && /^0[1-9]/.test(compact)) {
                    const digits    = compact.slice(1, 16);
                    const formatted = formatDigitsForCountry(digits, country);
                    inputEl.value   = formatted;
                    if (typeof inputEl.setSelectionRange === 'function') {
                        inputEl.setSelectionRange(formatted.length, formatted.length);
                    }
                    dispatchPersistEvent(inputEl);
                }
            });

            // 3. Sur perte de focus : si un numéro "00..." a été saisi lentement au clavier, on le convertit
            inputEl.addEventListener('blur', function () {
                const compact = (inputEl.value || '').replace(/[\s().\-\/]/g, '');
                if (/^00[1-9]\d{4,}$/.test(compact)) {
                    applyPhoneString(iti, inputEl, compact, true);
                }
            });

            // 4. Changement de pays manuel : verrouille contre un geo-IP tardif et reformate les chiffres
            inputEl.addEventListener('countrychange', function () {
                const country = iti.getSelectedCountry();
                if (country && country.iso2) {
                    inputEl.dataset.etbCountryLocked = country.iso2;
                }
                const digits = stripTrunkPrefix((inputEl.value || '').replace(/\D/g, ''), country, true).slice(0, 15);
                if (digits) {
                    const formatted = formatDigitsForCountry(digits, country);
                    if (formatted !== inputEl.value) {
                        inputEl.value = formatted;
                    }
                }
            });

            return iti;
        };

        ctx.phoneIti = setupPhoneField(phoneInputEl);
        checkoutRoot.phoneIti = ctx.phoneIti;

        ctx.bookerPhoneIti = setupPhoneField(bookerPhoneInputEl);
        checkoutRoot.bookerPhoneIti = ctx.bookerPhoneIti;

        // Utilitaire exposé pour 05-handoff.js afin de restaurer proprement numéro + pays
        // depuis sessionStorage sans conflit avec initialCountryLookup.
        ctx.restorePhoneField = (iti, inputEl, savedPhone, savedCountryIso2) => {
            if (!iti || !inputEl) return;
            const iso = normalizeIso2(savedCountryIso2);
            if (iso) {
                inputEl.dataset.etbCountryLocked = iso;
                iti.setSelectedCountry(iso);
            }
            if (savedPhone) {
                applyPhoneString(iti, inputEl, savedPhone, !iso);
            }
        };
    });
})(window.etbApp);
