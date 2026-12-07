/**
 * Elite Transfer Booking — Widget de réservation rapide : variante « Price Checker »
 *
 * Spécifique au shortcode [etb_price_checker] (racine #etb-quick-widget-app[data-etb-variant="price-checker"]).
 * Sur [etb_transfer] ce module ne fait rien (ctx.isPriceChecker === false).
 *
 * Différence unique avec le widget Transfer : l'affichage des véhicules.
 *   - La flotte (cartes + prix) est MASQUÉE au chargement (style="display:none" dans le template).
 *   - Elle n'apparaît qu'au clic sur « Show Prices » (module 11 → showFleetSection → ctx.onFleetShown).
 *   - Tant que la flotte est masquée, aucun calcul automatique n'est lancé (voir les gardes
 *     `ctx.isPriceChecker` dans 02, 08, 09, 10, 15).
 *   - Si le client modifie ensuite un champ (adresse, date, heure, durée, mode), la flotte est
 *     re-masquée pour ne jamais afficher un prix périmé : il doit recliquer sur « Show Prices ».
 *
 * Tout le reste (sélection d'un véhicule, barre de confirmation, « Book this Trip », checkout)
 * est strictement identique à Transfer.
 *
 * Contexte partagé : voir quick/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.quick.register('price-checker', function (ctx) {
        if (!ctx.isPriceChecker) return;

        const { etbT } = etbApp.utils;
        const {
            quickRoot, fleetSection, carCards, bookingBar, quoteNoticeEl, urgentNoticeEl,
            uponRequestNoticeEl, pickupInput, dropoffInput, dateInput, timeInput, durationSelect,
            pickupLatEl, pickupLngEl, dropoffLatEl, dropoffLngEl, modeBtns, getPriceBtn,
            updateFleetHeading
        } = ctx;

        if (!fleetSection) return;

        // Empreinte des champs qui influencent le prix. Sert à savoir si le client a réellement
        // modifié quelque chose depuis le dernier « Show Prices » (ouvrir puis fermer le sélecteur
        // d'heure sans rien changer ne doit pas re-masquer la flotte).
        const snapshot = () => [
            ctx.currentMode,
            pickupInput ? pickupInput.value.trim() : '',
            dropoffInput ? dropoffInput.value.trim() : '',
            pickupLatEl ? pickupLatEl.value : '',
            pickupLngEl ? pickupLngEl.value : '',
            dropoffLatEl ? dropoffLatEl.value : '',
            dropoffLngEl ? dropoffLngEl.value : '',
            dateInput ? dateInput.value.trim() : '',
            timeInput ? timeInput.value.trim() : '',
            durationSelect ? durationSelect.value : ''
        ].join('|');

        let shownSnapshot = null;   // empreinte au moment où les prix affichés ont été demandés
        let pendingSnapshot = null; // empreinte prise au clic sur « Show Prices »

        const isFleetVisible = () => fleetSection.style.display !== 'none';

        // Appelé par showFleetSection() (10-fleet-pricing.js) à chaque affichage de la flotte.
        ctx.onFleetShown = function (el) {
            shownSnapshot = pendingSnapshot || snapshot();
            pendingSnapshot = null;

            if (el.classList.contains('etb-pc-revealed')) return; // déjà visible : simple actualisation
            el.classList.add('etb-pc-revealed');                  // déclenche l'animation d'apparition (CSS)

            // Sur une page d'accueil les cartes sont sous la ligne de flottaison : on les amène
            // doucement dans la vue (seulement si leur haut est dans le bas de l'écran).
            requestAnimationFrame(function () {
                const top = el.getBoundingClientRect().top;
                if (top > window.innerHeight * 0.6) {
                    const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                    el.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
                }
            });
        };

        // Re-masque la flotte et remet les cartes dans leur état initial (aucune sélection, aucun prix).
        const hideFleet = function () {
            if (!isFleetVisible()) return;

            fleetSection.style.display = 'none';
            fleetSection.classList.remove('etb-pc-revealed');
            shownSnapshot = null;

            ctx.selectedCar = null;
            ctx.isQuoteMode = false;
            // Le verrou de 2 s posé à la sélection d'un véhicule ne doit pas avaler le prochain « Show Prices »
            ctx.autoPriceBlocked = false;

            carCards.forEach(function (c) {
                c.classList.remove('selected');
                delete c.dataset.calculatedPrice;
                delete c.dataset.isQuote;
                delete c.dataset.isUponRequest;
                const btn = c.querySelector('.etb-quick-select-btn');
                if (btn) btn.textContent = etbT('Select');
            });

            if (bookingBar) bookingBar.classList.remove('is-visible');
            if (quoteNoticeEl) quoteNoticeEl.classList.remove('is-visible');
            if (urgentNoticeEl) urgentNoticeEl.style.display = 'none';
            if (uponRequestNoticeEl) uponRequestNoticeEl.style.display = 'none';

            if (typeof updateFleetHeading === 'function') updateFleetHeading();
        };
        ctx.hideFleetSection = hideFleet;

        // Re-masque seulement si les champs ont réellement changé depuis le dernier « Show Prices ».
        // Lecture différée (setTimeout 0) : les autres modules (date, durée, mode…) ont alors fini
        // de mettre à jour leurs valeurs.
        const onFormEdited = function () {
            setTimeout(function () {
                if (isFleetVisible() && shownSnapshot !== null && snapshot() !== shownSnapshot) {
                    hideFleet();
                }
            }, 0);
        };
        ctx.onFormEdited = onFormEdited;

        // Prend l'empreinte à l'instant du clic (phase de capture : avant le module 11, qui peut
        // afficher la flotte de façon synchrone en mode horaire).
        if (getPriceBtn) {
            getPriceBtn.addEventListener('click', function () { pendingSnapshot = snapshot(); }, true);
        }

        // Écoute de toutes les modifications possibles du formulaire
        [pickupInput, dropoffInput, dateInput, timeInput].forEach(function (el) {
            if (!el) return;
            el.addEventListener('input', onFormEdited);
            el.addEventListener('change', onFormEdited);
        });
        // Le sélecteur d'heure n'émet pas d'événement « change » : il passe par triggerAutoTransferPrice(),
        // qui rappelle ctx.onFormEdited sur le Price Checker (voir 02-auto-price.js).
        // Durée (liste personnalisée), croix d'effacement et bascule Aller simple / À l'heure :
        quickRoot.querySelectorAll('.etb-custom-option, .etb-quick-clear-btn').forEach(function (el) {
            el.addEventListener('click', onFormEdited);
        });
        if (modeBtns) {
            modeBtns.forEach(function (btn) { btn.addEventListener('click', onFormEdited); });
        }
    });
})(window.etbApp);
