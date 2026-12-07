/**
 * Elite Transfer Booking — Widget de réservation rapide : calcul automatique du prix
 *
 * Détection de formulaire complet (transfert / à l'heure) et déclenchement automatique du calcul sans clic sur « Show Prices ».
 *
 * Extrait de booking-widget.js (initQuickWidget, lignes 266-316 de la version monolithique).
 * Contexte partagé : voir quick/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.quick.register('auto-price', function (ctx) {
        const { pickupInput, dropoffInput, dateInput, timeInput, getPriceBtn } = ctx;

        // ── CALCUL AUTOMATIQUE DU PRIX DE TRANSFERT ──
        // La flotte est déjà affichée (prix à 0) tant que les champs sont vides.
        // Dès que le client a renseigné pickup, dropoff, date et heure (adresses
        // validées avec leurs coordonnées GPS), le prix apparaît sur chaque véhicule
        // sans qu'il ait besoin de cliquer sur "Show Prices".
        let autoPriceLocked = false; // Empêche le double-déclenchement pendant un calcul

        const transferFormComplete = () => {
            if (ctx.currentMode !== 'transfer') return false;
            const pickupVal  = pickupInput ? pickupInput.value.trim() : '';
            const dropoffVal = dropoffInput ? dropoffInput.value.trim() : '';
            const dateVal    = dateInput ? dateInput.value.trim() : '';
            const timeVal    = timeInput ? timeInput.value.trim() : '';
            if (!pickupVal || !dropoffVal || !dateVal || !timeVal || timeVal === '-- : --') return false;
            const fromLat = ctx.pickupLatEl ? ctx.pickupLatEl.value : '';
            const fromLng = ctx.pickupLngEl ? ctx.pickupLngEl.value : '';
            const toLat   = ctx.dropoffLatEl ? ctx.dropoffLatEl.value : '';
            const toLng   = ctx.dropoffLngEl ? ctx.dropoffLngEl.value : '';
            return !!(fromLat && fromLng && toLat && toLng);
        };

        const hourlyFormComplete = () => {
            if (ctx.currentMode !== 'hourly') return false;
            const dateVal = dateInput ? dateInput.value.trim() : '';
            const timeVal = timeInput ? timeInput.value.trim() : '';
            if (!dateVal || !timeVal || timeVal === '-- : --') return false;
            return true;
        };
        ctx.hourlyFormComplete = hourlyFormComplete;

        // Quand l'utilisateur sélectionne manuellement un véhicule, on bloque le
        // recalcul automatique pendant 2 secondes afin qu'un fetch intempestif
        // ne vienne pas désélectionner la carte (les cartes sont toutes cachées
        // et désélectionnées lors du recalcul des prix).
        ctx.autoPriceBlocked = false;

        const triggerAutoTransferPrice = (caller = 'inconnu') => {
            // Price Checker : le prix n'est JAMAIS calculé automatiquement, uniquement au clic sur « Show Prices ».
            // (le sélecteur d'heure passe par ici : on prévient le module Price Checker qu'un champ a pu changer)
            if (ctx.isPriceChecker) { if (ctx.onFormEdited) ctx.onFormEdited(); return; }
            if (ctx.autoPriceBlocked || autoPriceLocked || !transferFormComplete()) return;
            autoPriceLocked = true;
            console.trace('[triggerAutoTransferPrice] appelé depuis:', caller, new Error().stack);
            setTimeout(() => {
                if (getPriceBtn) getPriceBtn.click();
            }, 300);
            // Réautorise un nouveau calcul automatique après un délai de sécurité.
            // Le bouton "Show Prices" reste désactivé pendant le fetch, ce qui
            // empêche tout appel double en attendant.
            setTimeout(() => { autoPriceLocked = false; }, 2500);
        };
        ctx.triggerAutoTransferPrice = triggerAutoTransferPrice;

        const resetAutoPriceLock = () => { autoPriceLocked = false; };

        // Surveillance des champs : tout saisie invalide le verrou, un changement
        // achevé relance le calcul automatique dès que le formulaire est complet.
        if (pickupInput)  { pickupInput.addEventListener('input', resetAutoPriceLock);  pickupInput.addEventListener('change', () => triggerAutoTransferPrice('pickup change')); }
        if (dropoffInput) { dropoffInput.addEventListener('input', resetAutoPriceLock); dropoffInput.addEventListener('change', () => triggerAutoTransferPrice('dropoff change')); }
        if (dateInput)    { dateInput.addEventListener('input', resetAutoPriceLock);    dateInput.addEventListener('change', () => { triggerAutoTransferPrice('date change'); if (ctx.currentMode === 'hourly' && !ctx.isPriceChecker) ctx.recalculateHourlyFleet(); }); }
        if (timeInput)    { timeInput.addEventListener('change', () => { triggerAutoTransferPrice('time change'); if (ctx.currentMode === 'hourly' && !ctx.isPriceChecker) ctx.recalculateHourlyFleet(); }); }
    });
})(window.etbApp);
