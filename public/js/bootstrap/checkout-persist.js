/**
 * Elite Transfer Booking — Démarrage : sauvegarde continue du checkout
 *
 * Extrait de booking-widget.js (lignes 5908-5972 de la version monolithique).
 */
(function () {
    'use strict';

    // Sauvegarde continue des informations du checkout (client, pourboire, pax, bagages, sièges, notes)
    // afin de les restaurer au retour Transfert → Checkout via sessionStorage (clé etb_checkout_data).
    (function () {
        var chkRoot = document.querySelector('#etb-checkout-app');
        if (!chkRoot) return;

        var saveCheckoutData = function () {
            var tipPill = chkRoot.querySelector('.etb-tip-pill.active');
            var bookerType = chkRoot.querySelector('input[name="etb_booker_type"]:checked');
            var g = function (id) {
                var el = chkRoot.querySelector(id);
                return el ? el.value : '';
            };
            var getCountryIso2 = function (itiInst) {
                if (!itiInst) return '';
                var c = typeof itiInst.getSelectedCountry === 'function'
                    ? itiInst.getSelectedCountry()
                    : (typeof itiInst.getSelectedCountryData === 'function' ? itiInst.getSelectedCountryData() : null);
                return c && c.iso2 ? c.iso2 : '';
            };
            var data = {
                mode:            g('#etb-chk-mode'),
                pickup:          g('#etb-chk-pickup'),
                dropoff:         g('#etb-chk-dropoff'),
                duration:        g('#etb-chk-duration'),
                date:            g('#etb-chk-date'),
                time:            g('#etb-chk-time'),
                vehicle_id:      g('#etb-chk-vehicle-id'),
                price:           g('#etb-chk-price'),
                is_urgent:       g('#etb-chk-is-urgent') === '1',
                is_upon_request: g('#etb-chk-is-upon-request') === '1',
                first_name:      g('#etb-passenger-first-name'),
                last_name:    g('#etb-passenger-last-name'),
                email:        g('#etb-passenger-email'),
                phone:        g('#etb-passenger-phone'),
                booker_type:       bookerType ? bookerType.value : 'myself',
                booker_first_name: g('#etb-booker-first-name'),
                booker_last_name:  g('#etb-booker-last-name'),
                booker_name:       g('#etb-booker-name'),
                booker_email:      g('#etb-booker-email'),
                booker_phone:      g('#etb-booker-phone'),
                billing_company:   g('#etb-billing-company'),
                billing_address:   g('#etb-billing-address'),
                phone_country:  getCountryIso2(chkRoot.phoneIti),
                booker_phone_country: getCountryIso2(chkRoot.bookerPhoneIti),
                flight:       g('#etb-flight-number'),
                sign:         g('#etb-pickup-sign'),
                occasions:  (function(){
                    var sel = chkRoot.querySelector('#etb-chk-occasion-select');
                    return sel ? sel.value : '';
                })(),
                notes:        g('#etb-chauffeur-notes'),
                pax:          g('#etb-chk-pax-input') || '1',
                bag:          g('#etb-chk-bag-input') || '0',
                medium:       g('#etb-chk-medium-bag-input') || '0',
                cabin:        g('#etb-chk-cabin-bag-input') || '0',
                baby:         g('#etb-chk-baby-seats') || '0',
                booster:      g('#etb-chk-booster-seats') || '0',
                tip:          tipPill ? ((tipPill.querySelector('input[type="radio"]') || {}).value || '0') : '0'
            };
            try {
                sessionStorage.setItem('etb_checkout_data', JSON.stringify(data));
            } catch (err) {}
        };

        // À chaque saisie ou sélection dans le formulaire checkout (y compris changement de pays téléphone)
        chkRoot.addEventListener('input', saveCheckoutData);
        chkRoot.addEventListener('change', saveCheckoutData);
        chkRoot.addEventListener('countrychange', saveCheckoutData);

        // Les boutons +/- et les pilules de pourboire modifient l'état sans event input : sauvegarde au clic
        chkRoot.addEventListener('click', function (e) {
            if (e.target.closest('.etb-pax-minus,.etb-pax-plus,.etb-bag-minus,.etb-bag-plus,.etb-cabin-bag-minus,.etb-cabin-bag-plus,.etb-seat-minus,.etb-seat-plus,.etb-booster-minus,.etb-booster-plus,.etb-tip-pill,#etb-bags-save,#etb-bags-clear')) {
                setTimeout(saveCheckoutData, 0);
            }
        });
    })();
})();
