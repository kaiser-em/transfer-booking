/**
 * Elite Transfer Booking — Widget de réservation rapide : références DOM du formulaire
 *
 * Sélection des champs principaux du formulaire (adresses, date, heure, durée, bouton prix, flotte).
 *
 * Extrait de booking-widget.js (initQuickWidget, lignes 245-259 de la version monolithique).
 * Contexte partagé : voir quick/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.quick.register('dom', function (ctx) {
        const { quickRoot } = ctx;

        // 1. Éléments du DOM
        const modeBtns       = quickRoot.querySelectorAll('.etb-quick-mode-btn');
        ctx.modeBtns = modeBtns;
        const dropoffCol     = quickRoot.querySelector('#etb-quick-dropoff-col');
        ctx.dropoffCol = dropoffCol;
        const durationCol    = quickRoot.querySelector('#etb-quick-duration-col');
        ctx.durationCol = durationCol;
        const pickupInput    = quickRoot.querySelector('#etb-quick-pickup');
        ctx.pickupInput = pickupInput;
        const pickupClearBtn = quickRoot.querySelector('#etb-quick-clear-pickup');
        ctx.pickupClearBtn = pickupClearBtn;
        const dropoffInput   = quickRoot.querySelector('#etb-quick-dropoff');
        ctx.dropoffInput = dropoffInput;
        const dropoffClearBtn= quickRoot.querySelector('#etb-quick-clear-dropoff');
        ctx.dropoffClearBtn = dropoffClearBtn;
        const durationSelect = quickRoot.querySelector('#etb-quick-duration'); // C'est maintenant un input hidden
        ctx.durationSelect = durationSelect;

        const dateInput      = quickRoot.querySelector('#etb-quick-date');
        ctx.dateInput = dateInput;
        const dateTextEl     = quickRoot.querySelector('#etb-quick-date-text'); // <-- Ajout de la sélection du texte
        ctx.dateTextEl = dateTextEl;
        const timeInput      = quickRoot.querySelector('#etb-quick-time');
        ctx.timeInput = timeInput;
        const getPriceBtn    = quickRoot.querySelector('#etb-quick-get-price-btn');
        ctx.getPriceBtn = getPriceBtn;
        const errorNotice    = quickRoot.querySelector('#etb-quick-error');
        ctx.errorNotice = errorNotice;
        const fleetSection   = quickRoot.querySelector('#etb-quick-fleet-section');
        ctx.fleetSection = fleetSection;
    });
})(window.etbApp);
