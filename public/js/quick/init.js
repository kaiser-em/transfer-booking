/**
 * Elite Transfer Booking — Widget de réservation rapide : orchestrateur
 *
 * Point d'entrée du widget [etb_transfer] : localise la racine #etb-quick-widget-app puis exécute
 * les modules dans l'ordre.
 *
 * IMPORTANT : l'ORDRE de la liste PARTS ci-dessous est l'ordre d'exécution d'origine
 * du code monolithique (les modules partagent des variables via `ctx`). Ne pas réordonner
 * sans vérifier les dépendances (un module ne peut lire à l'initialisation que ce
 * qu'ont publié les modules précédents).
 *
 * Contexte (ctx) :
 *   - isPriceChecker (booléen) : true pour [etb_price_checker] (voir 16-price-checker.js)
 *   - propriétés d'état modifiables : autoPriceBlocked, cartTrips, isMultiBookingEnabled, currentMode, selectedCar, isQuoteMode, isSubmittingQuote
 *   - les autres éléments/fonctions partagés sont publiés par le module qui les définit
 *     (`ctx.nom = nom`) et destructurés en tête des modules qui les utilisent.
 */
(function (etbApp) {
    'use strict';

    const PARTS = [
        'dom',
        'auto-price',
        'fleet-dom',
        'multi-trip-toggle',
        'state-urgency',
        'form-inputs',
        'time-picker',
        'address-autocomplete',
        'mode-switch',
        'fleet-pricing',
        'show-prices',
        'car-selection',
        'trips-cart',
        'book-now',
        'session-restore',
        'price-checker',
    ];

    etbApp.initQuickWidget = function () {
        const quickRoot = document.querySelector('#etb-quick-widget-app');
        if (!quickRoot) return;

        // Variante Price Checker ([etb_price_checker]) : flotte masquée jusqu'au clic sur « Show Prices ».
        const ctx = { quickRoot, isPriceChecker: quickRoot.getAttribute('data-etb-variant') === 'price-checker' };
        etbApp.runParts('quick', PARTS, ctx);
    };
})(window.etbApp);
