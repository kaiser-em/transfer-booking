/**
 * Elite Transfer Booking — Widget de réservation rapide : DOM flotte et barre de réservation
 *
 * Cartes véhicules, barre de réservation, bandeaux (devis, urgence, sur demande) et titre de la flotte.
 *
 * Extrait de booking-widget.js (initQuickWidget, lignes 317-336 de la version monolithique).
 * Contexte partagé : voir quick/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.quick.register('fleet-dom', function (ctx) {
        const { etbT } = etbApp.utils;
        const { quickRoot } = ctx;

        const carCards       = quickRoot.querySelectorAll('.etb-quick-car-item');
        ctx.carCards = carCards;
        const bookingBar     = quickRoot.querySelector('#etb-quick-booking-bar');
        ctx.bookingBar = bookingBar;
        const selectedNameEl = quickRoot.querySelector('#etb-quick-selected-name');
        const selectedTotEl  = quickRoot.querySelector('#etb-quick-selected-total');
        ctx.selectedTotEl = selectedTotEl;
        const bookNowBtn     = quickRoot.querySelector('#etb-quick-book-now-btn');
        ctx.bookNowBtn = bookNowBtn;
        const quoteNoticeEl  = quickRoot.querySelector('#etb-quick-quote-notice');
        ctx.quoteNoticeEl = quoteNoticeEl;
        const whatsappBtn    = quickRoot.querySelector('#etb-quick-whatsapp-btn');
        ctx.whatsappBtn = whatsappBtn;
        const bookBtnLabel   = quickRoot.querySelector('#etb-quick-book-btn-label');
        ctx.bookBtnLabel = bookBtnLabel;
        const urgentNoticeEl = quickRoot.querySelector('#etb-quick-urgent-notice');
        ctx.urgentNoticeEl = urgentNoticeEl;
        const uponRequestNoticeEl = quickRoot.querySelector('#etb-quick-upon-request-notice'); // <-- NOUVEAU
        ctx.uponRequestNoticeEl = uponRequestNoticeEl;
        const fleetHeading        = quickRoot.querySelector('#etb-quick-fleet-heading');

        // Met à jour le titre de la flotte selon que des prix soient affichés ou non
        const updateFleetHeading = () => {
            const hasPrice = Array.from(carCards).some(c => c.dataset.calculatedPrice);
            if (!fleetHeading) return;
            fleetHeading.textContent = hasPrice
                ? (fleetHeading.dataset.titleChoose || etbT('Please choose your vehicle'))
                : (fleetHeading.dataset.titleInfo || etbT('Please provide information for the above fields to see vehicle prices'));
        };
        ctx.updateFleetHeading = updateFleetHeading;
    });
})(window.etbApp);
