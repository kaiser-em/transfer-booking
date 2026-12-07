/**
 * Elite Transfer Booking — Widget de réservation rapide : bascule Trajet simple / À l'heure
 *
 * Gestion des boutons de mode et de l'affichage des colonnes associées.
 *
 * Extrait de booking-widget.js (initQuickWidget, lignes 1383-1470 de la version monolithique).
 * Contexte partagé : voir quick/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.quick.register('mode-switch', function (ctx) {
        const { etbT } = etbApp.utils;
        const {
            modeBtns, dropoffCol, durationCol, errorNotice, fleetSection, carCards, bookingBar,
            quoteNoticeEl, updateFleetHeading, bridgeTripWrap, saveFormState
        } = ctx;

        // 2. Bascule de Mode : Trajet simple vs À l'heure
        modeBtns.forEach(btn => {
            btn.addEventListener('click', function () {
                modeBtns.forEach(b => b.classList.remove('active'));
                this.classList.add('active');
                ctx.currentMode = this.dataset.mode;

                if (ctx.currentMode === 'hourly') {
                    if (dropoffCol) dropoffCol.style.display = 'none';
                    if (durationCol) durationCol.style.display = 'flex';
                } else {
                    if (dropoffCol) dropoffCol.style.display = 'flex';
                    if (durationCol) durationCol.style.display = 'none';
                }

                // Réinitialise l'état pour le nouveau mode
                ctx.isQuoteMode = false;
                if (quoteNoticeEl) quoteNoticeEl.classList.remove('is-visible');
                if (errorNotice) errorNotice.style.display = 'none';

                // La flotte reste toujours visible, quel que soit le mode ou le panier
                // (Price Checker : elle reste masquée, voir 16-price-checker.js)
                if (fleetSection && !ctx.isPriceChecker) fleetSection.style.display = 'block';

                                // En mode horaire, recalcul direct et affichage instantané de la flotte
                if (ctx.currentMode === 'hourly' && fleetSection && fleetSection.style.display !== 'none') {
                    ctx.recalculateHourlyFleet();
                }
                ctx.selectedCar = null;

                // 🔒 UX Fix : au changement de mode (transfer ⇄ hourly), on masque la barre
                // de confirmation tant qu'aucun véhicule n'a été re-sélectionné.
                // Condition sur cartTrips pour préserver le multi-trip (réactivable).
                if (ctx.cartTrips.length === 0) {
                    if (bookingBar) bookingBar.classList.remove('is-visible');
                    if (bridgeTripWrap) bridgeTripWrap.style.display = 'none';
                }

                carCards.forEach(c => {
                    c.classList.remove('selected');
                    delete c.dataset.calculatedPrice; // masque le prix tant qu'aucun calcul transfert n'a été fait
                    const b = c.querySelector('.etb-quick-select-btn');
                    if (b) b.textContent = etbT('Select');

                    // Nettoie les résidus du mode horaire (prix "X hours", all-inclusive, détail)
                    // Le .etb-quick-price-detail n'est pas caché par le CSS sans data-calculated-price.
                    const priceBox = c.querySelector('.etb-quick-price-display');
                    if (priceBox) priceBox.innerHTML = '';
                    const detailEl = c.querySelector('.etb-quick-price-detail');
                    if (detailEl) { detailEl.innerHTML = ''; detailEl.style.display = 'none'; }
                    const allIncl = c.querySelector('.etb-quick-all-inclusive');
                    if (allIncl) allIncl.style.display = '';

                    // Réinitialise l'affichage du pied de carte (prix + info + Select)
                    // Il sera réaffiché par recalculateHourlyFleet / refreshLiveTransferPricing
                    // dès que le formulaire sera complet.
                    const footer = c.querySelector('.etb-quick-card-footer');
                    if (footer) {
                        footer.style.display = '';
                        footer.classList.remove('etb-quick-footer-hidden');
                    }

                    const km = c.querySelector('.etb-quick-km-info');
                    if (km) {
                        km.textContent = '';
                        km.classList.remove('is-visible');
                    }
                });

                updateFleetHeading();

                // PRÉSERVATION CRITIQUE DU PANIER ET DE LA BARRE LORS DU CHANGEMENT DE MODE
                if (fleetSection && !ctx.isPriceChecker) fleetSection.style.display = 'block';

                // En mode horaire : recalcul et réveil IMMÉDIATS des cartes sur la durée active (ex: 4h)
                if (ctx.isPriceChecker) {
                    // Price Checker : aucun calcul tant que le client n'a pas cliqué sur « Show Prices »
                } else if (ctx.currentMode === 'hourly') {
                    ctx.recalculateHourlyFleet();
                    updateFleetHeading();
                    if (fleetSection && fleetSection.style.display !== 'none') {
                        carCards.forEach(c => {
                            if (!c.classList.contains('etb-hidden')) c.style.display = 'flex';
                        });
                    }
                } else if (ctx.currentMode === 'transfer' && fleetSection && fleetSection.style.display !== 'none') {
                    // Si on repasse en transfert et que des coordonnées existent, rafraîchir en direct
                    ctx.refreshLiveTransferPricing();
                }
                saveFormState();
            });
        });
    });
})(window.etbApp);
