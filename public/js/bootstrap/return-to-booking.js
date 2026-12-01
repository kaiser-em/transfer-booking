/**
 * Elite Transfer Booking — Démarrage : nettoyage avant « Return to Booking »
 *
 * Quand l'utilisateur clique sur « Submit Another / Return to Booking » depuis
 * l'écran de succès, on vide les données de transfert et on ne conserve dans le
 * checkout que les infos booker / passager (nom, prénom, email, téléphone).
 *
 * Sont vidés : flight number, pancarte, occasions, notes, pax, bagages,
 * baby seats, booster, tips, état du widget transfert, panier multi-trip.
 */
(function () {
    'use strict';

    document.addEventListener('click', function (e) {
        const link = e.target.closest('.etb-return-to-booking');
        if (!link) return;

        // 1. Vider l'état du widget de transfert (mode, pickup, dropoff, date, time…)
        try {
            sessionStorage.removeItem('etb_quick_form_state');
        } catch (err) {}

        // 2. Vider le panier multi-trip résiduel
        try {
            sessionStorage.removeItem('etb_cart_trips');
            sessionStorage.removeItem('etb_multi_booking_enabled');
        } catch (err) {}

        // 3. Nettoyer etb_checkout_data : ne garder que booker/passager infos
        try {
            var raw = sessionStorage.getItem('etb_checkout_data');
            if (raw) {
                var data = JSON.parse(raw);
                var keep = {
                    first_name:              data.first_name   || '',
                    last_name:               data.last_name    || '',
                    email:                   data.email        || '',
                    phone:                   data.phone        || '',
                    booker_type:             data.booker_type  || 'myself',
                    booker_name:             data.booker_name  || '',
                    booker_email:            data.booker_email || '',
                    booker_phone:            data.booker_phone || '',
                    phone_country:           data.phone_country  || '',
                    booker_phone_country:    data.booker_phone_country || ''
                };
                sessionStorage.setItem('etb_checkout_data', JSON.stringify(keep));
            }
        } catch (err) {}
    });
})();
