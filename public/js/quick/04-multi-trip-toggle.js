/**
 * Elite Transfer Booking — Widget de réservation rapide : multi-trajets : éléments, état et bascule
 *
 * Éléments du panier multi-trajets, état cartTrips / isMultiBookingEnabled, interrupteur et persistance du panier.
 *
 * Extrait de booking-widget.js (initQuickWidget, lignes 340-396 de la version monolithique).
 * Contexte partagé : voir quick/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.quick.register('multi-trip-toggle', function (ctx) {
        const { etbT } = etbApp.utils;
        const { quickRoot, bookBtnLabel } = ctx;

// Éléments du panier Multi-booking et du bouton doré flottant au-dessus de la barre
        const bridgeTripWrap  = quickRoot.querySelector('#etb-bridge-trip-wrap');
        ctx.bridgeTripWrap = bridgeTripWrap;
        const bridgeTripBtn   = quickRoot.querySelector('#etb-bridge-trip-btn');
        ctx.bridgeTripBtn = bridgeTripBtn;
        const bridgeTripLabel = quickRoot.querySelector('#etb-bridge-trip-label');
        ctx.bridgeTripLabel = bridgeTripLabel;
        const tripsCartEl     = quickRoot.querySelector('#etb-quick-trips-cart');
        ctx.tripsCartEl = tripsCartEl;
        const tripsCountEl    = quickRoot.querySelector('#etb-cart-trips-count');
        ctx.tripsCountEl = tripsCountEl;
        const tripsListEl     = quickRoot.querySelector('#etb-cart-trips-list');
        ctx.tripsListEl = tripsListEl;
        ctx.cartTrips = [];

          // Note (#16 revert) : variable conservée pour éviter un ReferenceError
        // dans le bloc `if (addTripBtn)` plus bas. Reste à null (jamais assignée),
        // donc la branche est inerte — c'est du code mort inoffensif.
        const addTripBtn      = null;


        // Toggle d'activation Multi-Booking
        const multiTripToggle = quickRoot.querySelector('#etb-multi-trip-toggle');
        ctx.multiTripToggle = multiTripToggle;
        // Lire le setting depuis l'admin (défaut: désactivé si pas de config)
        // Price Checker : jamais de multi-trajets (pas de case, pas de panier).
        const adminMultiBookingEnabled = !ctx.isPriceChecker && (typeof etbAjax !== 'undefined' && etbAjax.enable_multibooking === '1');
        ctx.adminMultiBookingEnabled = adminMultiBookingEnabled;
        ctx.isMultiBookingEnabled = adminMultiBookingEnabled;

        if (multiTripToggle) {
            // Masquer le toggle si la fonctionnalité est désactivée depuis l'admin
            if (!adminMultiBookingEnabled) {
                multiTripToggle.parentElement.style.display = 'none';
                multiTripToggle.checked = false;
            } else {
                multiTripToggle.addEventListener('change', (e) => {
                    ctx.isMultiBookingEnabled = e.target.checked;
                    sessionStorage.setItem('etb_multi_booking_enabled', ctx.isMultiBookingEnabled ? '1' : '0');

                    if (!ctx.isMultiBookingEnabled) {
                        // Désactivation : On vide le panier et on masque les boutons
                        ctx.cartTrips = [];
                        saveCartToStorage();
                        ctx.renderTripsCart();

                        if (ctx.selectedCar) {
                            if (bridgeTripWrap) bridgeTripWrap.style.display = 'none';
                            if (bookBtnLabel) bookBtnLabel.textContent = ctx.selectedCar.isQuote ? etbT('Request') : etbT('Book Trip');
                        }
                    } else {
                        // Activation : On réaffiche le bouton d'ajout si une voiture est déjà sélectionnée
                        if (ctx.selectedCar && bridgeTripWrap && bridgeTripLabel) {
                            bridgeTripWrap.style.display = 'flex';
                            bridgeTripLabel.textContent = etbT('Add another trip');
                        }
                    }
                });
            }
        }

        // ── GESTION DE LA PERSISTANCE VIP (SESSIONSTORAGE) ──
        const saveCartToStorage = () => {
            try {
                sessionStorage.setItem('etb_cart_trips', JSON.stringify(ctx.cartTrips));
            } catch (e) {}
        };
        ctx.saveCartToStorage = saveCartToStorage;
    });
})(window.etbApp);
