/**
 * Elite Transfer Booking — Widget de réservation rapide : état du formulaire et détection d'urgence
 *
 * saveFormState, date dans le passé, détection de course urgente (délai minimum), état (mode, véhicule, devis) et configuration.
 *
 * Extrait de booking-widget.js (initQuickWidget, lignes 398-482 de la version monolithique).
 * Contexte partagé : voir quick/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.quick.register('state-urgency', function (ctx) {
        const { pickupInput, dropoffInput, durationSelect, dateInput, timeInput } = ctx;

        const saveFormState = () => {
            try {
                const formState = {
                    mode: ctx.currentMode,
                    pickup: pickupInput ? pickupInput.value : '',
                    pickupLat: ctx.pickupLatEl ? ctx.pickupLatEl.value : '',
                    pickupLng: ctx.pickupLngEl ? ctx.pickupLngEl.value : '',
                    dropoff: dropoffInput ? dropoffInput.value : '',
                    dropoffLat: ctx.dropoffLatEl ? ctx.dropoffLatEl.value : '',
                    dropoffLng: ctx.dropoffLngEl ? ctx.dropoffLngEl.value : '',
                    date: dateInput ? dateInput.value : '',
                    time: timeInput ? timeInput.value : '',
                    duration: durationSelect ? durationSelect.value : '4'
                };
                sessionStorage.setItem('etb_quick_form_state', JSON.stringify(formState));
            } catch (e) {}
        };
        ctx.saveFormState = saveFormState;

        // Vérifie si la date et l'heure sélectionnées sont dans le passé
        const isDateTimeInPast = (dateStr, timeStr) => {
            if (!dateStr || !timeStr || timeStr === '-- : --') return false;
            const cleanTime = timeStr.toUpperCase().trim();
            let h = 9, m = 0;
            if (cleanTime.includes('AM') || cleanTime.includes('PM')) {
                const parts = cleanTime.split(/\s+/);
                const hm = (parts[0] || '').split(':');
                h = parseInt(hm[0], 10) || 0;
                m = parseInt(hm[1], 10) || 0;
                if (cleanTime.includes('PM') && h < 12) h += 12;
                if (cleanTime.includes('AM') && h === 12) h = 0;
            } else {
                const hm = cleanTime.split(':');
                h = parseInt(hm[0], 10) || 0;
                m = parseInt(hm[1], 10) || 0;
            }

            const dParts = dateStr.split('-');
            if (dParts.length !== 3) return false;

            const selectedDate = new Date(parseInt(dParts[0], 10), parseInt(dParts[1], 10) - 1, parseInt(dParts[2], 10), h, m, 0);
            const now = new Date();
            // Marge de tolérance de 2 minutes
            return selectedDate.getTime() < (now.getTime() - 120000);
        };
        ctx.isDateTimeInPast = isDateTimeInPast;

        // Dynamic urgent ride detection (threshold from server config)
        const rawMinDelay = (typeof etbAjax !== 'undefined' && etbAjax.min_delay_hours !== undefined && etbAjax.min_delay_hours !== '')
            ? parseInt(etbAjax.min_delay_hours, 10)
            : 24;
        const minDelayHours = isNaN(rawMinDelay) ? 24 : rawMinDelay;

        const checkIsUrgent = () => {
            if (minDelayHours <= 0) return false;
            const rawDate = dateInput ? dateInput.value.trim() : '';
            const rawTime = timeInput ? timeInput.value.trim() : '';
            if (!rawDate || !rawTime || rawTime === '-- : --') return false;

            let h = 9, m = 0;
            const cleanTime = rawTime.toUpperCase();
            if (cleanTime.includes('AM') || cleanTime.includes('PM')) {
                const parts = cleanTime.split(/\s+/);
                const hm = (parts[0] || '').split(':');
                h = parseInt(hm[0], 10) || 0;
                m = parseInt(hm[1], 10) || 0;
                if (cleanTime.includes('PM') && h < 12) h += 12;
                if (cleanTime.includes('AM') && h === 12) h = 0;
            } else {
                const hm = cleanTime.split(':');
                h = parseInt(hm[0], 10) || 0;
                m = parseInt(hm[1], 10) || 0;
            }

            const dParts = rawDate.split('-');
            if (dParts.length !== 3) return false;

            const pickupDate = new Date(parseInt(dParts[0], 10), parseInt(dParts[1], 10) - 1, parseInt(dParts[2], 10), h, m, 0);
            const now = new Date();
            const diffHours = (pickupDate.getTime() - now.getTime()) / (1000 * 60 * 60);

            // Retourne true UNIQUEMENT si la course a lieu entre 0h et minDelayHours
            return diffHours >= -0.05 && diffHours < minDelayHours;
        };
        ctx.checkIsUrgent = checkIsUrgent;

        ctx.currentMode = 'transfer';
        ctx.selectedCar = null;
        ctx.isQuoteMode = false;
        const currency  = (typeof etbAjax !== 'undefined' && etbAjax.currency) ? etbAjax.currency : '€';
        ctx.currency = currency;
        const mapboxToken = (typeof etbAjax !== 'undefined' && etbAjax.mapbox_token) ? etbAjax.mapbox_token : '';
        ctx.mapboxToken = mapboxToken;
        const sessionToken = (typeof crypto !== 'undefined' && crypto.randomUUID) ? crypto.randomUUID() : ('st_' + Math.random().toString(36).substr(2, 9));
        ctx.sessionToken = sessionToken;
    });
})(window.etbApp);
