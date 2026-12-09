/**
 * Elite Transfer Booking — Widget de réservation rapide : panier multi-trajets
 *
 * Bouton « Add this trip », formatage de date VIP et rendu du panier multi-trajets.
 *
 * Extrait de booking-widget.js (initQuickWidget, lignes 2564-2878 de la version monolithique).
 * Contexte partagé : voir quick/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.quick.register('trips-cart', function (ctx) {
        const { escapeHtml, etbT } = etbApp.utils;
        const {
            quickRoot, pickupClearBtn, dropoffClearBtn, durationSelect, dateInput, timeInput,
            errorNotice, fleetSection, carCards, bookingBar, bookNowBtn, quoteNoticeEl,
            bookBtnLabel, bridgeTripWrap, bridgeTripBtn, bridgeTripLabel, tripsCartEl,
            tripsCountEl, tripsListEl, saveCartToStorage, saveFormState, checkIsUrgent, currency,
            pickupLatEl, pickupLngEl, dropoffLatEl, dropoffLngEl, showError, updateInquiryLinks
        } = ctx;

        // 4bis. Clic sur le bouton doré flottant ("Add this trip" ou "Add another trip")
        if (bridgeTripBtn) {
            bridgeTripBtn.addEventListener('click', function(e) {
                e.preventDefault();

                // Fonction magique pour vider l'ardoise avant le prochain trajet
                const resetFieldsForNewTrip = () => {
                    const pInputEl = quickRoot.querySelector('#etb-quick-pickup');
                    const dInputEl = quickRoot.querySelector('#etb-quick-dropoff');

                    if (pInputEl) pInputEl.value = '';
                    if (dInputEl) dInputEl.value = '';
                    if (pickupLatEl) pickupLatEl.value = '';
                    if (pickupLngEl) pickupLngEl.value = '';
                    if (dropoffLatEl) dropoffLatEl.value = '';
                    if (dropoffLngEl) dropoffLngEl.value = '';
                    if (timeInput) timeInput.value = '';

                    if (pickupClearBtn) pickupClearBtn.classList.remove('is-visible');
                    if (dropoffClearBtn) dropoffClearBtn.classList.remove('is-visible');

                    // Masquer les véhicules pour forcer un nouveau calcul
                    carCards.forEach(c => {
                        c.style.display = 'none';
                        c.classList.remove('selected');
                    });
                    if (quoteNoticeEl) quoteNoticeEl.classList.remove('is-visible');
                    if (errorNotice) errorNotice.style.display = 'none';

                    saveFormState();
                };

                // Si un véhicule est sélectionné : on l'enregistre d'abord dans le panier
                if (ctx.selectedCar) {
                    const pInputEl   = quickRoot.querySelector('#etb-quick-pickup');
                    const dInputEl   = quickRoot.querySelector('#etb-quick-dropoff');
                    const pickupVal  = pInputEl ? pInputEl.value.trim() : '';
                    const dropoffVal = (ctx.currentMode === 'transfer' && dInputEl) ? dInputEl.value.trim() : '';
                    const durVal     = (ctx.currentMode === 'hourly' && durationSelect) ? durationSelect.value : '4';
                    const dateVal    = dateInput ? dateInput.value.trim() : '';
                    const timeVal    = timeInput ? timeInput.value.trim() : '';

                    if (!pickupVal) return showError(etbT('Please enter a pickup location.'));
                    if (ctx.currentMode === 'transfer' && !dropoffVal) return showError(etbT('Please enter a drop-off location.'));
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
                        isUponRequest: ctx.selectedCar.isUponRequest || false, // <-- AJOUTER CETTE LIGNE

                        maxPax: ctx.selectedCar.maxPax || '1',
                        maxBag: ctx.selectedCar.maxBag || '0'
                    });

                    saveCartToStorage();

                    const wasAddingThisTrip = bridgeTripLabel && bridgeTripLabel.textContent.includes('this trip');

                    // Réinitialisation de la sélection
                    ctx.selectedCar = null;
                    carCards.forEach(c => c.classList.remove('selected'));
                    renderTripsCart();

                    // Si c'était "Add another trip" (1er trajet), on vide les champs et on remonte
                    if (!wasAddingThisTrip) {
                        resetFieldsForNewTrip();
                        const searchBar = quickRoot.querySelector('.etb-quick-glass-bar') || quickRoot;
                        searchBar.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }
                } else if (ctx.cartTrips.length > 0) {
                    // Clic direct sur "Add another trip" depuis le panier
                    resetFieldsForNewTrip();
                    const searchBar = quickRoot.querySelector('.etb-quick-glass-bar') || quickRoot;
                    searchBar.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            });
        }
        // ── FORMATAGE DE DATE HAUTE CONCIERGERIE VIP ──
        const formatLuxuryDateText = (dateStr, timeStr) => {
            if (!dateStr) return '—';
            const parts = dateStr.split('-');
            if (parts.length !== 3) return dateStr + (timeStr ? ` • ${timeStr}` : '');

            const dateObj = new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10));
            const isFr = (typeof etbI18n !== 'undefined' && etbI18n.lang === 'fr');
            const daysShort = isFr ? ['Dim', 'Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam'] : ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
            const monthsShort = isFr ? ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc'] : ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

            const dayName   = daysShort[dateObj.getDay()] || '';
            const monthName = monthsShort[dateObj.getMonth()] || parts[1];
            const dayNum    = String(parts[2]).padStart(2, '0');

            const cleanTime = (timeStr && timeStr !== '-- : --') ? ` • ${timeStr}` : '';
            return `${dayName}, ${dayNum} ${monthName} ${parts[0]}${cleanTime}`;
        };
        ctx.formatLuxuryDateText = formatLuxuryDateText;

        // ── GESTION DU PANIER MULTI-TRAJETS (VIP CART ENGINE) ──
        const renderTripsCart = () => {
            if (!tripsCartEl || !tripsListEl) return;

            // 1. SI LE PANIER EST VIDE
            if (ctx.cartTrips.length === 0) {
                tripsCartEl.style.display = 'none';
                tripsListEl.innerHTML = '';
                if (tripsCountEl) tripsCountEl.textContent = '0';
                if (bookBtnLabel) bookBtnLabel.textContent = etbT('Book this Trip');

                // Masque la barre du bas et le bouton doré uniquement si aucune voiture n'est en cours de sélection
                if (!ctx.selectedCar) {
                    if (bookingBar) bookingBar.classList.remove('is-visible');
                    if (bridgeTripWrap) bridgeTripWrap.style.display = 'none';
                }
                return;
            }

            // 2. SI LE PANIER CONTIENT DES TRAJETS
            // Le panneau "Planned Itineraries" est réservé au multi-booking.
            // En mono-trajet, le panier sert uniquement de transport vers le
            // checkout (données envoyées via l'API) et ne doit pas s'afficher visuellement.
            if (!ctx.isMultiBookingEnabled) {
                tripsCartEl.style.display = 'none';
                tripsListEl.innerHTML = '';
                if (tripsCountEl) tripsCountEl.textContent = '0';
                return;
            }

            // Dévoile immédiatement le conteneur parent et le panier (Planned Itineraries)
            if (fleetSection) fleetSection.style.display = 'block';
            tripsCartEl.style.display = 'block';

            // 🔒 UX Fix : la barre de confirmation n'apparaît QUE si :
            //    - une voiture est en cours de sélection (single-trip), OU
            //    - le mode multi-trajets est actif (actuellement masqué côté UI)
            // Cela empêche la barre fantôme de s'afficher au refresh / retour checkout,
            // quand un ancien panier est restauré depuis sessionStorage sans sélection active.
            if (bookingBar && (ctx.isMultiBookingEnabled || ctx.selectedCar)) {
                bookingBar.classList.add('is-visible');
            }

            if (tripsCountEl) tripsCountEl.textContent = ctx.cartTrips.length;

            let html = '';
            let cumulativeTotal = 0;
            let hasCustomQuoteInCart = false;

            ctx.cartTrips.forEach((trip, index) => {
                const isQuote = trip.isQuote;
                if (isQuote) {
                    hasCustomQuoteInCart = true;
                } else {
                    cumulativeTotal += parseFloat(trip.price) || 0;
                }

                const priceDisplay = isQuote
                    ? '<span style="color: var(--etb-accent-gold, #fbac18); font-weight: 800; font-size: 13px;">' + etbT('Quote Upon Request') + '</span>'
                    : `<strong style="color: var(--etb-text-primary, #ffffff); font-size: 15px; font-weight: 800;">${parseFloat(trip.price).toFixed(2)} <span style="font-size: 12px; color: var(--etb-accent-gold, #fbac18);">${currency}</span></strong>`;

                const formattedDateTime = formatLuxuryDateText(trip.date, trip.time);

                // Ligne d'itinéraire responsive VIP (2 lignes empilées)
                const routeHtml = (trip.mode === 'hourly')
                    ? `<div style="display: flex; flex-direction: column; gap: 4px; margin-top: 3px;">
                         <div style="display: flex; align-items: center; gap: 6px; font-size: 11.5px; color: var(--etb-accent-gold, #fbac18);">
                           <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0;"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                           <strong>${etbT('By the hour')} (${escapeHtml(trip.duration)} ${etbT('Hours Charter')})</strong>
                         </div>
                         <div style="display: flex; align-items: center; gap: 6px; font-size: 12px; color: var(--etb-text-secondary, #cbd5e1); overflow: hidden;">
                           <span class="etb-bar-bullet etb-bar-bullet-pickup"></span>
                           <span style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%;">${escapeHtml(trip.pickup)}</span>
                         </div>
                       </div>`
                    : `<div style="display: flex; flex-direction: column; gap: 4px; margin-top: 3px; width: 100%; overflow: hidden;">
                         <div style="display: flex; align-items: center; gap: 6px; font-size: 12px; color: var(--etb-text-secondary, #cbd5e1); overflow: hidden;">
                           <span style="display: inline-block; width: 6px; height: 6px; border-radius: 50%; background: #22c55e; flex-shrink: 0;" title="${etbT('Pickup')}"></span>
                           <span style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%;">${escapeHtml(trip.pickup)}</span>
                         </div>
                         <div style="display: flex; align-items: center; gap: 6px; font-size: 12px; color: var(--etb-text-secondary, #cbd5e1); overflow: hidden;">
                           <span style="display: inline-block; width: 6px; height: 6px; border-radius: 50%; background: var(--etb-accent-gold, #fbac18); flex-shrink: 0;" title="${etbT('Drop-off')}"></span>
                           <span style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%;">${escapeHtml(trip.dropoff)}</span>
                         </div>
                       </div>`;

                html += `
                    <div class="etb-cart-trip-item" style="display: flex; justify-content: space-between; align-items: center; background: rgba(255,255,255,0.03); border: 1px solid var(--etb-border-light, rgba(255,255,255,0.08)); border-radius: 9px; padding: 12px 16px; gap: 14px; transition: all 0.2s ease;">
                        <div style="display: flex; flex-direction: column; gap: 3px; overflow: hidden; flex: 1;">
                            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: nowrap; overflow: hidden; width: 100%;">
                                <span style="background: var(--etb-brand); color: var(--etb-on-brand); font-size: 10px; font-weight: 900; padding: 2px 7px; border-radius: 4px; text-transform: uppercase; letter-spacing: 0.05em; flex-shrink: 0;">${etbT('Leg #%s').replace('%s', index + 1)}</span>
                                <strong style="color: var(--etb-text-primary, #ffffff); font-size: 13.5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; flex-shrink: 1;">${escapeHtml(trip.vehicle_name)}</strong>
                            </div>
                            <div style="display: flex; align-items: center; gap: 7px; font-size: 11.5px; color: var(--etb-text-secondary, #94a3b8); flex-wrap: wrap;">
                                <span style="color: var(--etb-accent-gold, #fbac18); font-weight: 700;">${escapeHtml(trip.maxPax)} ${etbT('Pax')} • ${escapeHtml(trip.maxBag)} ${etbT('Bags')}</span>
                                <span>•</span>
                                <span>${formattedDateTime}</span>
                            </div>
                            ${routeHtml}
                        </div>
                        <div style="display: flex; align-items: center; gap: 14px; flex-shrink: 0;">
                            <div>${priceDisplay}</div>
                            <button type="button" class="etb-cart-remove-trip-btn" data-index="${index}" title="${etbT('Remove this transfer')}" style="background: rgba(239, 68, 68, 0.12) !important; border: 1px solid rgba(239, 68, 68, 0.4) !important; width: 30px !important; height: 30px !important; border-radius: 8px !important; display: inline-flex !important; align-items: center !important; justify-content: center !important; cursor: pointer !important; padding: 0 !important; transition: all 0.2s ease !important;">
                                <svg width="11" height="11" viewBox="0 0 12 12" fill="none" xmlns="http://www.w3.org/2000/svg" style="display: block; width: 11px; height: 11px; flex-shrink: 0;">
                                    <path d="M1.5 1.5L10.5 10.5M10.5 1.5L1.5 10.5" stroke="#f87171" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </button>
                        </div>
                    </div>
                `;
            });

            tripsListEl.innerHTML = html;

            // Écouteurs de suppression
            tripsListEl.querySelectorAll('.etb-cart-remove-trip-btn').forEach(btn => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    const idx = parseInt(this.dataset.index, 10);
                    if (!isNaN(idx) && idx >= 0 && idx < ctx.cartTrips.length) {
                        ctx.cartTrips.splice(idx, 1);
                        saveCartToStorage();
                        renderTripsCart();
                    }
                });
            });

            // Libellé intelligent du bouton d'action principal et déverrouillage systématique
            if (bookNowBtn) {
                bookNowBtn.disabled = false;
                const currentLabelEl = bookNowBtn.querySelector('#etb-quick-book-btn-label') || bookBtnLabel;

                if (currentLabelEl) {
                    if (ctx.cartTrips.length === 0) {
                        if (ctx.selectedCar) {
                            if (ctx.selectedCar.isQuote) {
                                currentLabelEl.textContent = etbT('Request this Quote');
                            } else if (ctx.selectedCar.isUponRequest || checkIsUrgent()) {
                                currentLabelEl.textContent = etbT('Request Availability');
                            } else {
                                currentLabelEl.textContent = etbT('Book this Trip');
                            }
                        } else {
                            currentLabelEl.textContent = etbT('Book this Trip');
                        }
                    } else {
                        currentLabelEl.textContent = hasCustomQuoteInCart ? etbT('Request Quote (%s Transfers)').replace('%s', ctx.cartTrips.length) : etbT('Checkout (%s Transfers)').replace('%s', ctx.cartTrips.length);
                    }
                }
            }

            const dynamicContentEl = quickRoot.querySelector('#etb-quick-dynamic-bar-content');
            if (dynamicContentEl && !ctx.selectedCar) {
                // Le bouton doré flottant au-dessus reste affiché SI multi-booking est actif
                if (bridgeTripWrap && bridgeTripLabel) {
                    if (ctx.isMultiBookingEnabled) {
                        bridgeTripWrap.style.display = 'flex';
                        bridgeTripLabel.textContent = etbT('Add another trip');
                    } else {
                        bridgeTripWrap.style.display = 'none';
                    }
                }

                dynamicContentEl.innerHTML = `
                    <div class="etb-bar-col1" style="display: flex; flex-direction: column; justify-content: center; flex-shrink: 0;">
                        <div class="etb-bar-v-title" style="white-space: nowrap;">
                            <strong style="color: var(--etb-text-primary); font-size: 15px; letter-spacing: 0.02em;">
                                ${etbT('%s Scheduled Transfers').replace('%s', ctx.cartTrips.length)}
                            </strong>
                        </div>
                    </div>
                    <div class="etb-bar-col2" style="display: flex; flex-direction: column; justify-content: center;">
                        <div class="etb-bar-price">
                            ${hasCustomQuoteInCart
                                ? '<span style="color: var(--etb-accent-gold, #fbac18); font-size: 22px; font-weight: 800;">' + etbT('Custom Quote') + '</span>'
                                : `<span style="color: var(--etb-accent-gold, #fbac18); font-size: 28px; font-weight: 900; letter-spacing: -0.5px;">${cumulativeTotal.toFixed(2)} <span style="font-size: 18px;">${currency}</span></span>`}
                        </div>
                        ${!hasCustomQuoteInCart ? `<div class="etb-bar-sub" style="color: var(--etb-text-secondary); font-size: 11px; text-transform: uppercase; letter-spacing: 0.05em;">
                            ${etbT('Fixed All-Inclusive Rate')}
                        </div>` : ''}
                    </div>
                `;
            } else if (dynamicContentEl && ctx.selectedCar) {
                const priceBox = dynamicContentEl.querySelector('.etb-bar-price');
                const subBox   = dynamicContentEl.querySelector('.etb-bar-sub');
                const kmBox    = dynamicContentEl.querySelector('.etb-bar-km');

                if (priceBox) {
                    priceBox.innerHTML = hasCustomQuoteInCart
                        ? '<span style="color: var(--etb-accent-gold, #fbac18); font-size: 22px; font-weight: 800;">' + etbT('Custom Quote') + '</span>'
                        : `<span style="color: var(--etb-accent-gold, #fbac18); font-size: 28px; font-weight: 900; letter-spacing: -0.5px;">${cumulativeTotal.toFixed(2)} <span style="font-size: 18px;">${currency}</span></span>`;
                }
                if (subBox) {
                    subBox.innerHTML = !hasCustomQuoteInCart
                        ? `<span style="color: var(--etb-text-secondary, #5d5d5d); font-size: 11px; text-transform: uppercase; letter-spacing: 0.05em;">${etbT('Fixed All-Inclusive Rate')}</span>`
                        : '';
                }
                if (kmBox) kmBox.style.display = 'none';
            }

            // Met à jour les liens WhatsApp et Email pour le récapitulatif du panier
            updateInquiryLinks();
        };
        ctx.renderTripsCart = renderTripsCart;
    });
})(window.etbApp);
