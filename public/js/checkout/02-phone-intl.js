/**
 * Elite Transfer Booking — Checkout : téléphones internationaux
 *
 * État Stripe/carte et initialisation d'intl-tel-input pour les téléphones passager et réservant.
 *
 * Extrait de booking-widget.js (initCheckoutApp, lignes 3322-3514 de la version monolithique).
 * Contexte partagé : voir checkout/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.checkout.register('phone-intl', function (ctx) {
        const { checkoutRoot, phoneInputEl, bookerPhoneInputEl } = ctx;

        let stripeInstance    = null;
        let stripeCardElement = null;
        let detectedBrand     = 'card';

        // Détection du pays par IP avec fallback robuste.
        // Évite le globe 🌐 (aucun pays sélectionné) quand ipapi.co ne répond pas.
        // Essaie ipapi.co, puis ipinfo.io, puis force 'fr' (France) après 3 s.
        var detectCountryByIP = function (callback) {
            var resolved = false;
            var timer = setTimeout(function () {
                if (!resolved) { resolved = true; callback('fr'); }
            }, 3000);
            var tryFetch = function (url) {
                return fetch(url)
                    .then(function (res) { return res.json(); })
                    .then(function (data) {
                        var code = data && (data.country_code || data.country);
                        if (code && !resolved) {
                            resolved = true;
                            clearTimeout(timer);
                            callback(String(code).toLowerCase());
                        }
                    })
                    .catch(function () { /* essaie le service suivant */ });
            };
            tryFetch('https://ipapi.co/json/').then(function () {
                if (!resolved) {
                    tryFetch('https://ipinfo.io/json').catch(function () {
                        if (!resolved) { resolved = true; clearTimeout(timer); callback('fr'); }
                    });
                }
            });
        };

        // Initialisation de la librairie internationale de téléphone (245 pays)
        ctx.phoneIti = null;
        ctx.bookerPhoneIti = null;
        if (typeof window.intlTelInput !== 'undefined' && phoneInputEl) {
            ctx.phoneIti = window.intlTelInput(phoneInputEl, {
                initialCountry: "auto",
                preferredCountries: ["fr", "mc", "gb", "us", "ch", "ae", "de", "it"],
                // Exclut Guernesey, Jersey et l'Île de Man pour que +44 reste TOUJOURS sur le Royaume-Uni (GB)
                excludeCountries: ["gg", "je", "im"],
                separateDialCode: true,
                autoPlaceholder: "aggressive",
                // Attache le dropdown au body uniquement sur mobile pour éviter qu'il
                // soit coupé en bas d'écran. Sur desktop on garde le comportement
                // par défaut (dropdown dans le champ) pour ne pas casser le positionnement.
                dropdownContainer: window.matchMedia('(max-width: 768px)').matches ? document.body : undefined,
                // utils.js est déjà inclus dans le bundle local intlTelInputWithUtils.min.js
                utilsScript: '',
                geoIpLookup: detectCountryByIP
            });
            checkoutRoot.phoneIti = ctx.phoneIti;
        }

        // Le champ "Téléphone du réservataire" possède sa propre instance intl-tel-input,
        // totalement indépendante de celle du champ passager ci-dessus.
        if (typeof window.intlTelInput !== 'undefined' && bookerPhoneInputEl) {
            ctx.bookerPhoneIti = window.intlTelInput(bookerPhoneInputEl, {
                initialCountry: "auto",
                preferredCountries: ["fr", "mc", "gb", "us", "ch", "ae", "de", "it"],
                // Exclut Guernesey, Jersey et l'Île de Man pour que +44 reste TOUJOURS sur le Royaume-Uni (GB)
                excludeCountries: ["gg", "je", "im"],
                separateDialCode: true,
                autoPlaceholder: "aggressive",
                dropdownContainer: window.matchMedia('(max-width: 768px)').matches ? document.body : undefined,
                // utils.js est déjà inclus dans le bundle local intlTelInputWithUtils.min.js
                utilsScript: '',
                geoIpLookup: detectCountryByIP
            });
            checkoutRoot.bookerPhoneIti = ctx.bookerPhoneIti;
        }

        if (typeof window.intlTelInput !== 'undefined' && phoneInputEl) {
            // Formateur universel certifié par Google libphonenumber (couvre les 245 pays)
            const formatPhoneDigitsByCountry = function (digits, iso2) {
                if (!digits) return '';
                iso2 = (iso2 || 'fr').toLowerCase();

                // 1. Si libphonenumber (utils.js) est disponible, formatage officiel au standard national
                if (typeof window.intlTelInputUtils !== 'undefined') {
                    try {
                        const countryData = ctx.phoneIti ? ctx.phoneIti.getSelectedCountryData() : null;
                        const dialCode    = countryData ? ('+' + countryData.dialCode) : '';
                        const formatted   = window.intlTelInputUtils.formatNumber(
                            dialCode + digits,
                            iso2,
                            window.intlTelInputUtils.numberFormat.NATIONAL
                        );
                        // Retrait du 0 initial si l'indicatif est séparé visuellement
                        return formatted.replace(/^0/, '').trim();
                    } catch (e) {}
                }

                // 2. Règles de repli soignées en attendant le chargement de utils.js
                if (iso2 === 'fr' || iso2 === 'mc') {
                    const first = digits.charAt(0);
                    const rest  = digits.substring(1);
                    const parts = rest.match(/.{1,2}/g) || [];
                    return (first + ' ' + parts.join(' ')).trim();
                }
                if (iso2 === 'us' || iso2 === 'ca') {
                    if (digits.length <= 3) return digits;
                    if (digits.length <= 6) return digits.slice(0, 3) + ' ' + digits.slice(3);
                    return digits.slice(0, 3) + ' ' + digits.slice(3, 6) + ' ' + digits.slice(6, 10);
                }
                if (iso2 === 'gb') {
                    if (digits.length <= 4) return digits;
                    if (digits.length <= 7) return digits.slice(0, 4) + ' ' + digits.slice(4);
                    return digits.slice(0, 4) + ' ' + digits.slice(4, 7) + ' ' + digits.slice(7, 11);
                }
                if (iso2 === 'de' || iso2 === 'ch' || iso2 === 'at') {
                    if (digits.length <= 3) return digits;
                    if (digits.length <= 7) return digits.slice(0, 3) + ' ' + digits.slice(3);
                    return digits.slice(0, 3) + ' ' + digits.slice(3, 7) + ' ' + digits.slice(7);
                }
                if (iso2 === 'es') {
                    if (digits.length <= 3) return digits;
                    return digits.slice(0, 3) + ' ' + digits.slice(3).replace(/(\d{2})(?=\d)/g, '$1 ');
                }

                // Espacement fluide par blocs naturels de 3 ou 4 pour les autres pays
                if (digits.length > 6) {
                    return digits.slice(0, 3) + ' ' + digits.slice(3, 6) + ' ' + digits.slice(6);
                }
                return digits.replace(/(\d{3})(?=\d)/g, '$1 ').trim();
            };



            // Écouteur en direct sur la frappe et le copier-coller
            const handlePhoneInputLive = function (e) {
                // 0. NE PAS interférer si l'utilisateur efface sur mobile (Retour arrière)
                if (e && (e.inputType === 'deleteContentBackward' || e.inputType === 'deleteContentForward')) {
                    return;
                }

                // Mémorisation de la position du curseur sur mobile
                let cursorPosition = this.selectionStart;
                let oldLength      = this.value.length;
                let val            = this.value;

                // 1. Si le client colle un numéro international complet avec + ou 00
                if (val.includes('+') || val.startsWith('00')) {
                    let cleanPasted = val.replace(/[^\d+]/g, '');
                    if (cleanPasted.startsWith('00')) {
                        cleanPasted = '+' + cleanPasted.substring(2);
                    }

                    // Bascule de pays sécurisée (+44 verrouillé sur Royaume-Uni, +1 sur USA)
                    if (cleanPasted.startsWith('+44')) {
                        ctx.phoneIti.setCountry('gb');
                    } else if (cleanPasted.startsWith('+1')) {
                        ctx.phoneIti.setCountry('us');
                    } else {
                        ctx.phoneIti.setNumber(cleanPasted);
                    }

                    // Nettoie l'input visible pour ne garder que le numéro national sans '+'
                    const countryData  = ctx.phoneIti.getSelectedCountryData();
                    const dialCode     = countryData ? countryData.dialCode : '';
                    let nationalDigits = cleanPasted.replace(/\D/g, '');

                    if (dialCode && nationalDigits.startsWith(dialCode)) {
                        nationalDigits = nationalDigits.substring(dialCode.length);
                    }
                    if (nationalDigits.startsWith('0')) {
                        nationalDigits = nationalDigits.substring(1);
                    }
                    this.value = formatPhoneDigitsByCountry(nationalDigits, countryData ? countryData.iso2 : 'fr');
                    return;
                }

                // 2. Élimination formelle de tout signe '+' ou parenthèses dans le champ
                val = val.replace(/\+/g, '').replace(/\(0\)/g, '');

                // 3. Extraction des chiffres
                let digits = val.replace(/\D/g, '');

                // 4. Retrait de l'indicatif s'il a été tapé au début sans le '+'
                const countryData = ctx.phoneIti ? ctx.phoneIti.getSelectedCountryData() : null;
                const dialCode    = countryData ? countryData.dialCode : '';
                const iso2        = countryData ? countryData.iso2 : 'fr';

                if (dialCode && digits.startsWith(dialCode) && digits.length > dialCode.length) {
                    digits = digits.substring(dialCode.length);
                }

                // 5. Retrait du 0 initial
                if (digits.startsWith('0')) {
                    digits = digits.substring(1);
                }

                // 6. Plafond mondial strict de 15 chiffres (E.164)
                if (digits.length > 15) {
                    digits = digits.substring(0, 15);
                }

                // 7. Formatage dynamique en direct
                let formatted = formatPhoneDigitsByCountry(digits, iso2);
                this.value = formatted;

                // 8. Restauration fluide du curseur
                if (cursorPosition !== null) {
                    let newCursor = cursorPosition + (formatted.length - oldLength);
                    this.setSelectionRange(newCursor, newCursor);
                }
            };

            phoneInputEl.addEventListener('input', handlePhoneInputLive);

            // Re-formatage automatique si on change de drapeau
            phoneInputEl.addEventListener('countrychange', function () {
                let digits = phoneInputEl.value.replace(/\D/g, '');
                const countryData = ctx.phoneIti ? ctx.phoneIti.getSelectedCountryData() : null;
                const iso2        = countryData ? countryData.iso2 : 'fr';
                phoneInputEl.value = formatPhoneDigitsByCountry(digits, iso2);
            });
        }
    });
})(window.etbApp);
