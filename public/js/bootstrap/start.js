/**
 * Elite Transfer Booking — Démarrage : lancement des widgets
 *
 * Chargé APRÈS tous les modules (core, quick, checkout, payment) : si le DOM est déjà prêt,
 * les widgets s'initialisent immédiatement à l'exécution de ce fichier.
 * Extrait de booking-widget.js (lignes 5849-5877 de la version monolithique).
 */
(function (etbApp) {
    'use strict';

        // Lancement au chargement de la page
    const startApp = function () {
        etbApp.initThemeDetector();

        // Initialisation conditionnelle : On ne lance le module que si son conteneur HTML existe
        if ( document.querySelector('#etb-quick-widget-app') ) {
            etbApp.initQuickWidget();
        }
        if ( document.querySelector('#etb-checkout-app') ) {
            etbApp.initCheckoutApp();
        }
        if ( document.querySelector('#etb-payment-page-app') ) {
            etbApp.initStandalonePaymentPage();
        }
    };

    const safeStartApp = function () {
        try {
            startApp();
        } catch (err) {
            console.error('ETB: Erreur lors de l initialisation du widget:', err);
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', safeStartApp);
    } else {
        safeStartApp();
    }
})(window.etbApp);
