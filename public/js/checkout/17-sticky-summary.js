/**
 * Elite Transfer Booking — Checkout : colonne récapitulative « sticky »
 *
 * Le thème (Touriza) impose html,body{overflow-x:hidden}, ce qui crée un conteneur de
 * défilement sur <body> et casse position:sticky. La section « Layout 2 Colonnes » de
 * etb-checkout.css corrige déjà la majorité des cas ; ce module est un filet de sécurité
 * pour les styles que le thème injecte tardivement.
 *
 * Stratégie :
 *  - Forcer en inline !important les propriétés critiques de la colonne (priorité maximale
 *    face aux feuilles de style du thème) ;
 *  - Neutraliser overflow sur les ancêtres qui créeraient un conteneur de défilement.
 *
 * Le `top` n'est PAS forcé ici : il reste piloté par le CSS afin de respecter la barre
 * d'administration WordPress (`.admin-bar .etb-checkout-right-col`).
 *
 * Contexte partagé : voir checkout/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.checkout.register('sticky-summary', function (ctx) {
        const rightCol = ctx.checkoutRoot.querySelector('.etb-checkout-right-col');
        if (!rightCol) return;

        const forceOverflowVisible = function (el) {
            el.style.setProperty('overflow', 'visible', 'important');
        };

        const enforceSticky = function () {
            rightCol.style.setProperty('position', 'sticky', 'important');
            rightCol.style.setProperty('align-self', 'start', 'important');

            // Aucun ancêtre ne doit être un conteneur de défilement.
            let el = rightCol.parentElement;
            while (el && el !== document.documentElement) {
                const computed = window.getComputedStyle(el);
                if (computed.overflow !== 'visible' ||
                    computed.overflowX !== 'visible' ||
                    computed.overflowY !== 'visible') {
                    forceOverflowVisible(el);
                }
                el = el.parentElement;
            }

            // html/body : même correction qu'en CSS, mais en inline (priorité maximale).
            [document.documentElement, document.body].forEach(function (root) {
                if (root) forceOverflowVisible(root);
            });
        };

        enforceSticky();

        // Le thème peut injecter ses styles après l'initialisation du checkout.
        if (document.readyState === 'complete') {
            enforceSticky();
        } else {
            window.addEventListener('load', enforceSticky, { once: true });
        }
    });
})(window.etbApp);
