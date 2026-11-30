/**
 * Elite Transfer Booking — Page de paiement : onglets de paiement
 *
 * Navigation entre carte et portefeuille, boutons de repli.
 *
 * Extrait de booking-widget.js (initStandalonePaymentPage, lignes 5196-5226 de la version monolithique).
 * Contexte partagé : voir payment/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.payment.register('tabs', function (ctx) {
        const { payRoot } = ctx;

        // ── 0. Navigation interactive entre les onglets de paiement ──
        const tabButtons = payRoot.querySelectorAll('.etb-pay-tab-btn');
        const panels     = payRoot.querySelectorAll('.etb-pay-panel');

        const switchPaymentTab = function (targetTab) {
            // Mise à jour visuelle des boutons d'onglets (pilotée par CSS thématisé)
            tabButtons.forEach(btn => {
                btn.classList.toggle('active', btn.dataset.tab === targetTab);
            });

            // Affichage du panneau correspondant
            panels.forEach(p => p.style.display = 'none');
            const activePanel = payRoot.querySelector('#etb-panel-' + targetTab);
            if (activePanel) {
                activePanel.style.display = 'block';
            }
        };

        tabButtons.forEach(btn => {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                switchPaymentTab(this.dataset.tab);
            });
        });

        // Boutons de repli : "Pay with Credit Card instead"
        payRoot.querySelectorAll('.etb-switch-to-card-btn').forEach(btn => {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                switchPaymentTab('card');
            });
        });
    });
})(window.etbApp);
