/**
 * Elite Transfer Booking — Page de paiement : orchestrateur
 *
 * Point d'entrée de la page de paiement [etb_payment] : localise la racine #etb-payment-page-app puis exécute
 * les modules dans l'ordre. Un module peut interrompre la chaîne en retournant false (ex. Stripe non configuré).
 *
 * IMPORTANT : l'ORDRE de la liste PARTS ci-dessous est l'ordre d'exécution d'origine
 * du code monolithique (les modules partagent des variables via `ctx`). Ne pas réordonner
 * sans vérifier les dépendances (un module ne peut lire à l'initialisation que ce
 * qu'ont publié les modules précédents).
 *
 * Contexte (ctx) :
 *   - propriétés d'état modifiables : walletPaymentRequest
 *   - les autres éléments/fonctions partagés sont publiés par le module qui les définit
 *     (`ctx.nom = nom`) et destructurés en tête des modules qui les utilisent.
 */
(function (etbApp) {
    'use strict';

    const PARTS = [
        'dom',
        'country-select',
        'tabs',
        'tip',
        'stripe-elements',
        'wallet',
        'card-payment',
    ];

    etbApp.initStandalonePaymentPage = function () {
        const payRoot = document.querySelector('#etb-payment-page-app');
        if (!payRoot) return;

        const ctx = { payRoot };
        etbApp.runParts('payment', PARTS, ctx);
    };
})(window.etbApp);
