/**
 * Elite Transfer Booking — Démarrage : sauvegarde avant « Return to Booking »
 *
 * Extrait de booking-widget.js (lignes 5879-5906 de la version monolithique).
 */
(function () {
    'use strict';

    // Sauvegarde de l'état du checkout avant redirection "Return to Booking"
    // afin que la page de transfert puisse restaurer les champs (date, heure,
    // pickup, dropoff, durée, mode) au retour via ce lien.
    document.addEventListener('click', function (e) {
        const link = e.target.closest('.etb-return-to-booking');
        if (!link) return;
        const checkoutRoot = document.querySelector('#etb-checkout-app');
        if (!checkoutRoot) return;

        const modeInput     = checkoutRoot.querySelector('#etb-chk-mode');
        const pickupInput   = checkoutRoot.querySelector('#etb-chk-pickup');
        const dropoffInput  = checkoutRoot.querySelector('#etb-chk-dropoff');
        const durationInput = checkoutRoot.querySelector('#etb-chk-duration');
        const dateInput     = checkoutRoot.querySelector('#etb-chk-date');
        const timeInput     = checkoutRoot.querySelector('#etb-chk-time');

        const formState = {
            mode:    modeInput ? modeInput.value : '',
            pickup:  pickupInput ? pickupInput.value : '',
            dropoff: dropoffInput ? dropoffInput.value : '',
            duration: durationInput ? durationInput.value : '4',
            date:    dateInput ? dateInput.value : '',
            time:    timeInput ? timeInput.value : ''
        };
        try {
            sessionStorage.setItem('etb_quick_form_state', JSON.stringify(formState));
        } catch (err) {}
    });
})();
