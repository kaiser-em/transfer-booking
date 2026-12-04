/**
 * Elite Transfer Booking — Checkout : orchestrateur
 *
 * Point d'entrée de la page checkout [etb_checkout] : localise la racine #etb-checkout-app puis exécute
 * les modules dans l'ordre.
 *
 * IMPORTANT : l'ORDRE de la liste PARTS ci-dessous est l'ordre d'exécution d'origine
 * du code monolithique (les modules partagent des variables via `ctx`). Ne pas réordonner
 * sans vérifier les dépendances (un module ne peut lire à l'initialisation que ce
 * qu'ont publié les modules précédents).
 *
 * Contexte (ctx) :
 *   - propriétés d'état modifiables : phoneIti, bookerPhoneIti, currentCheckoutStep, baseNumericPrice, isQuoteRide
 *   - les autres éléments/fonctions partagés sont publiés par le module qui les définit
 *     (`ctx.nom = nom`) et destructurés en tête des modules qui les utilisent.
 */
(function (etbApp) {
    'use strict';

    const PARTS = [
        'dom',
        'phone-intl',
        'dom-summary',
        'pricing',
        'handoff',
        'tip-ui',
        'passenger-booker',
        'legs',
        'counters',
        'occasion-select',
        'sticky-summary',
        'bags-modal',
        'card-country',
        'order-dispatch',
        'submit',
    ];

    etbApp.initCheckoutApp = function () {
        const checkoutRoot = document.querySelector('#etb-checkout-app');
        if (!checkoutRoot) return;

        const ctx = { checkoutRoot };
        etbApp.runParts('checkout', PARTS, ctx);
    };
})(window.etbApp);
