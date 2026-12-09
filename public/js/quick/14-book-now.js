/**
 * Elite Transfer Booking — Widget de réservation rapide : clic « Book this Trip »
 *
 * Génération du Quote Token sécurisé et redirection vers le checkout (anti double-clic).
 *
 * Extrait de booking-widget.js (initQuickWidget, lignes 2964-3102 de la version monolithique).
 * Contexte partagé : voir quick/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.quick.register('book-now', function (ctx) {
        const { etbT, ajaxPost } = etbApp.utils;
        const {
            quickRoot, durationSelect, dateInput, timeInput, bookNowBtn, saveCartToStorage,
            pickupLatEl, pickupLngEl, dropoffLatEl, dropoffLngEl, showError, clearError, renderTripsCart
        } = ctx;

       // 4bis. Clic sur "Add this Trip" / "Add another trip"
        /*
        if (addTripBtn) {
            addTripBtn.style.setProperty('background', 'rgba(251, 172, 24, 0.1)', 'important');
            addTripBtn.style.setProperty('border', '1.5px solid #fbac18', 'important');
            addTripBtn.style.setProperty('color', '#fbac18', 'important');

            addTripBtn.addEventListener('click', function(e) {
                e.preventDefault();

                // Si aucun nouveau véhicule n'est sélectionné et que le panier a déjà des trajets :
                // Le client veut enchaîner sur un autre trajet -> Auto-scroll fluide vers la barre du haut !
                if (!selectedCar && cartTrips.length > 0) {
                    const searchBar = quickRoot.querySelector('.etb-quick-glass-bar') || quickRoot;
                    searchBar.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    return;
                }

                if (!selectedCar) {
                    showError(etbT('Please select a vehicle above before adding this trip.'));
                    return;
                }

                const pInputEl = quickRoot.querySelector('#etb-quick-pickup');
                const dInputEl = quickRoot.querySelector('#etb-quick-dropoff');
                const pickupVal  = pInputEl ? pInputEl.value.trim() : '';
                const dropoffVal = (currentMode === 'transfer' && dInputEl) ? dInputEl.value.trim() : '';
                const durVal     = (currentMode === 'hourly' && durationSelect) ? durationSelect.value : '4';
                const dateVal    = dateInput ? dateInput.value.trim() : '';
                const timeVal    = timeInput ? timeInput.value.trim() : '';

                if (!pickupVal) return showError(etbT('Please enter a pickup location.'));
                if (currentMode === 'transfer' && !dropoffVal) return showError(etbT('Please enter a drop-off location.'));
                if (!dateVal) return showError(etbT('Please select a date.'));
                if (typeof ctx.timePickerHasIncompleteSelection === 'function' && ctx.timePickerHasIncompleteSelection()) {
                    return showError(etbT('Please select both hour and minute.'));
                }
                if (!timeVal || timeVal === '-- : --') {
                    if (ctx.timeDismissedIncomplete) {
                        ctx.timeDismissedIncomplete = false;
                        return showError(etbT('Please select both hour and minute.'));
                    }
                    return showError(etbT('Please select a pickup time.'));
                }

                const newTrip = {
                    id: 'trip_' + Date.now() + '_' + Math.random().toString(36).substr(2, 4),
                    mode: currentMode,
                    pickup: pickupVal,
                    dropoff: dropoffVal,
                    pickup_lat: pickupLatEl ? pickupLatEl.value : '',
                    pickup_lng: pickupLngEl ? pickupLngEl.value : '',
                    dropoff_lat: dropoffLatEl ? dropoffLatEl.value : '',
                    dropoff_lng: dropoffLngEl ? dropoffLngEl.value : '',
                    duration: durVal,
                    date: dateVal,
                    time: timeVal,
                    vehicle_id: selectedCar.id,
                    vehicle_name: selectedCar.name,
                    vehicle_img: selectedCar.img || '',
                    price: selectedCar.price,
                    isQuote: selectedCar.isQuote,
                    maxPax: selectedCar.maxPax || '1',
                    maxBag: selectedCar.maxBag || '0'
                };

                cartTrips.push(newTrip);
                saveCartToStorage();

                // 1. Désélectionne la carte véhicule dans la grille au-dessus
                carCards.forEach(c => {
                    c.classList.remove('selected');
                    const b = c.querySelector('.etb-quick-select-btn');
                    if (b) b.textContent = (c.dataset.isQuote === '1' || isQuoteMode) ? etbT('Request Quote') : etbT('Select');
                });

                // 2. Remet selectedCar à null AVANT d'actualiser le panier
                selectedCar = null;

                // 3. Bascule instantanément la barre en mode Récapitulatif officiel
                renderTripsCart();

                // 4. Défilement fluide automatique vers le haut pour configurer le trajet suivant
                setTimeout(() => {
                    const searchBar = quickRoot.querySelector('.etb-quick-glass-bar') || quickRoot;
                    searchBar.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }, 300);
            });
        }
        */

         // 🔒 Guard anti-double-submission (empêche la création de quotes en double
        //    si l'utilisateur reclique rapidement après un retour BFCache).
        ctx.isSubmittingQuote = false;



        // 5. Clic sur "Book this Trip" : Génération du Quote Token sécurisé et redirection
        if (bookNowBtn) {
            bookNowBtn.addEventListener('click', function (e) {
                e.preventDefault();

                // 🔒 Anti-double-submission : bloque tout reclic pendant l'envoi
                if (ctx.isSubmittingQuote) return;
                if (typeof clearError === 'function') clearError();

                // Si aucun trajet n'est au panier et aucune voiture n'est sélectionnée : erreur
                if (ctx.cartTrips.length === 0 && !ctx.selectedCar) {
                    showError(etbT('Please select a vehicle or add at least one trip to your booking.'));
                    return;
                }

                const prevCartLength = ctx.cartTrips.length;

                // Ajout automatique du véhicule sélectionné — Modification #13.
                //
                // AVANT : seul le cas "panier vide" était géré. Si le panier contenait
                // déjà des trajets et que l'utilisateur cliquait directement sur
                // "Checkout", le véhicule en cours de sélection était perdu silencieusement.
                //
                // MAINTENANT : tout véhicule sélectionné est systématiquement ajouté au
                // panier avant la soumission, quel que soit l'état du panier. L'utilisateur
                // retrouve donc l'intégralité de ses trajets sur la page de checkout, et
                // peut en supprimer un individuellement s'il le souhaite (bouton ×).
                if (ctx.selectedCar) {
                    const pInputEl   = quickRoot.querySelector('#etb-quick-pickup');
                    const dInputEl   = quickRoot.querySelector('#etb-quick-dropoff');
                    const pickupVal  = pInputEl ? pInputEl.value.trim() : '';
                    const dropoffVal = (ctx.currentMode === 'transfer' && dInputEl) ? dInputEl.value.trim() : '';
                    const durVal     = (ctx.currentMode === 'hourly' && durationSelect) ? durationSelect.value : '4';
                    const dateVal    = dateInput ? dateInput.value.trim() : '';
                    const timeVal    = timeInput ? timeInput.value.trim() : '';

                    if (!pickupVal) {
                        showError(etbT('Please enter a pickup location.'));
                        if (pInputEl) pInputEl.focus();
                        return;
                    }
                    if (ctx.currentMode === 'transfer' && !dropoffVal) {
                        showError(etbT('Please enter a drop-off location.'));
                        if (dInputEl) dInputEl.focus();
                        return;
                    }
                    if (!dateVal) {
                        showError(etbT('Please select a date.'));
                        return;
                    }
                    if (typeof ctx.timePickerHasIncompleteSelection === 'function' && ctx.timePickerHasIncompleteSelection()) {
                        showError(etbT('Please select both hour and minute.'));
                        return;
                    }
                    if (!timeVal || timeVal === '-- : --') {
                        if (ctx.timeDismissedIncomplete) {
                            ctx.timeDismissedIncomplete = false;
                            showError(etbT('Please select both hour and minute.'));
                            return;
                        }
                        showError(etbT('Please select a pickup time.'));
                        return;
                    }

                    ctx.cartTrips.push({
                        id: 'trip_' + Date.now() + '_' + Math.random().toString(36).substr(2, 4),
                        mode: ctx.currentMode,
                        pickup: pickupVal,
                        dropoff: dropoffVal,
                        pickup_lat: pickupLatEl ? pickupLatEl.value : '',
                        pickup_lng: pickupLngEl ? pickupLngEl.value : '',
                        dropoff_lat: dropoffLatEl ? dropoffLatEl.value : '',
                        dropoff_lng: dropoffLngEl ? dropoffLngEl.value : '',
                        duration: durVal,
                        date: dateVal,
                        time: timeVal,
                        vehicle_id: ctx.selectedCar.id,
                        vehicle_name: ctx.selectedCar.name,
                        vehicle_img: ctx.selectedCar.img || '',
                        price: ctx.selectedCar.price,
                        isQuote: ctx.selectedCar.isQuote,
                        isUponRequest: ctx.selectedCar.isUponRequest || false,
                        maxPax: ctx.selectedCar.maxPax || '1',
                        maxBag: ctx.selectedCar.maxBag || '0'
                    });

                    // Persiste le panier mis à jour avant l'envoi AJAX
                    saveCartToStorage();
                }

                // État de chargement discret sur le bouton (Sans détruire les balises internes)
                ctx.isSubmittingQuote = true;
                bookNowBtn.disabled = true;
                const activeLabelEl    = bookNowBtn.querySelector('#etb-quick-book-btn-label');
                const previousBtnLabel = activeLabelEl ? activeLabelEl.textContent : '';
                if (activeLabelEl) {
                    activeLabelEl.textContent = etbT('Checkout...');
                }

                // Données de secours du premier trajet pour rétrocompatibilité
                const firstTrip = ctx.cartTrips[0];
                // Charge utile allégée (sans URLs d'image) pour limiter les faux positifs WAF/ModSecurity
                const payloadTrips = ctx.cartTrips.map(function (t) {
                    return {
                        mode:          t.mode,
                        pickup:        t.pickup,
                        dropoff:       t.dropoff,
                        pickup_lat:    t.pickup_lat,
                        pickup_lng:    t.pickup_lng,
                        dropoff_lat:   t.dropoff_lat,
                        dropoff_lng:   t.dropoff_lng,
                        duration:      t.duration,
                        date:          t.date,
                        time:          t.time,
                        vehicle_id:    t.vehicle_id,
                        price:         t.price,
                        isQuote:       !!t.isQuote,
                        isUponRequest: !!t.isUponRequest
                    };
                });

                const buildQuoteFormData = function (nonce) {
                    const formData = new FormData();
                    formData.append('action', 'etb_create_quote');
                    formData.append('nonce', nonce);
                    // Contexte d'édition : permet de conserver la réservation à modifier
                    // quand le client revient du checkout vers la sélection du véhicule.
                    if (typeof etbAjax !== 'undefined' && etbAjax.edit_ref && etbAjax.edit_nonce) {
                        formData.append('edit_ref', etbAjax.edit_ref);
                        formData.append('edit_nonce', etbAjax.edit_nonce);
                    }

                    formData.append('trips', JSON.stringify(payloadTrips));
                    formData.append('mode', firstTrip.mode);
                    formData.append('pickup', firstTrip.pickup);
                    formData.append('dropoff', firstTrip.dropoff);
                    formData.append('pickup_lat', firstTrip.pickup_lat || '');
                    formData.append('pickup_lng', firstTrip.pickup_lng || '');
                    formData.append('dropoff_lat', firstTrip.dropoff_lat || '');
                    formData.append('dropoff_lng', firstTrip.dropoff_lng || '');
                    formData.append('duration', firstTrip.duration);
                    formData.append('date', firstTrip.date);
                    formData.append('time', firstTrip.time);
                    formData.append('vehicle_id', firstTrip.vehicle_id);
                    formData.append('price', firstTrip.price);
                    formData.append('isUponRequest', firstTrip.isUponRequest ? '1' : '0');
                    return formData;
                };

                const restoreButtonAndCart = function () {
                    ctx.isSubmittingQuote = false;
                    bookNowBtn.disabled = false;
                    // Annule l'ajout optimiste au panier en cas d'échec pour éviter les doublons au clic suivant
                    if (ctx.cartTrips.length > prevCartLength) {
                        ctx.cartTrips.length = prevCartLength;
                        saveCartToStorage();
                    }
                    if (ctx.isMultiBookingEnabled && ctx.cartTrips.length > 0 && typeof renderTripsCart === 'function') {
                        renderTripsCart();
                    } else if (activeLabelEl && previousBtnLabel) {
                        activeLabelEl.textContent = previousBtnLabel;
                    }
                };

                ajaxPost('etb_create_quote', buildQuoteFormData, { timeoutMs: 25000 })
                .then(function (res) {
                    if (res && res.success && res.data && res.data.redirect_url) {
                        // Sauvegarde du trajet de secours dans etb_checkout_data (si Quote Token expiré)
                        try {
                            const existingCd = JSON.parse(sessionStorage.getItem('etb_checkout_data') || '{}') || {};
                            const mergedCd = Object.assign({}, existingCd, {
                                mode:            firstTrip.mode,
                                pickup:          firstTrip.pickup,
                                dropoff:         firstTrip.dropoff,
                                duration:        firstTrip.duration,
                                date:            firstTrip.date,
                                time:            firstTrip.time,
                                vehicle_id:      firstTrip.vehicle_id,
                                price:           firstTrip.price,
                                is_upon_request: !!firstTrip.isUponRequest,
                                is_urgent:       typeof ctx.checkIsUrgent === 'function' ? !!ctx.checkIsUrgent() : false
                            });
                            sessionStorage.setItem('etb_checkout_data', JSON.stringify(mergedCd));
                        } catch (err) {}

                        // 🧹 Multi-Trip DÉSACTIVÉ : on vide le panier avant la redirection
                        // pour que le BFCache (retour arrière) ne restaure rien du tout.
                        ctx.cartTrips = [];
                        saveCartToStorage();

                        // Redirection immédiate vers le Checkout
                        window.location.href = res.data.redirect_url;
                    } else {
                        restoreButtonAndCart();
                        const serverMsg = (res && res.data && res.data.message) ? res.data.message : 'Could not initialize quote. Please try again.';
                        showError(etbT(serverMsg));
                    }
                })
                .catch(function (err) {
                    console.error('Quote generation error:', err);
                    restoreButtonAndCart();
                    const msgKey = (err && err.messageKey) ? err.messageKey : 'Could not initialize quote. Please try again.';
                    showError(etbT(msgKey), { reload: !!(err && err.suggestReload) });
                });
            });
        }
    });
})(window.etbApp);
