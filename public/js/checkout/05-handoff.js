/**
 * Elite Transfer Booking — Checkout : hydratation depuis le serveur / la session
 *
 * Reprise des données (Quote Token, paramètres, sessionStorage) pour pré-remplir le checkout.
 *
 * Extrait de booking-widget.js (initCheckoutApp, lignes 3666-4098 de la version monolithique).
 * Contexte partagé : voir checkout/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.checkout.register('handoff', function (ctx) {
        const { etbT } = etbApp.utils;
        const {
            checkoutRoot, submitText, modeInput, pickupInput, dropoffInput, durationInput,
            dateInput, timeInput, vehicleIdInput, priceInput, airportCard, occasionCard,
            paxInputEl, paxHint, bagInputEl, cabinBagInputEl, payTipRowEl, sumPax, sumBag,
            sumPickup, sumDropoff, sumDropoffRow, sumDuration, sumDurationRow, sumDatetime,
            sumBasePrice, sumTotalPrice, tipAmountInput, tipRow, currency, recalculateTotalWithTip
        } = ctx;

        // 3. Hydratation automatique depuis le serveur (Quote Token) ou les paramètres
        const hydrateFromHandoff = () => {
            const urlParams = new URLSearchParams(window.location.search);
            let sessionData = {};

            try {
                const rawSession = sessionStorage.getItem('etb_checkout_data');
                if (rawSession) sessionData = JSON.parse(rawSession);
            } catch (e) {}

            // Lecture prioritaire des champs scellés par le serveur dans le template HTML
            const tripMode    = (modeInput && modeInput.value) ? modeInput.value : (urlParams.get('mode') || sessionData.mode || 'transfer');
            const pickupAddr  = (pickupInput && pickupInput.value) ? pickupInput.value : (urlParams.get('pickup') || sessionData.pickup || '');
            const dropoffAddr = (dropoffInput && dropoffInput.value) ? dropoffInput.value : (urlParams.get('dropoff') || sessionData.dropoff || '');
            const durVal      = (durationInput && durationInput.value) ? durationInput.value : (urlParams.get('duration') || sessionData.duration || '4');
            const dateVal     = (dateInput && dateInput.value) ? dateInput.value : (urlParams.get('date') || sessionData.date || '');
            const timeVal     = (timeInput && timeInput.value) ? timeInput.value : (urlParams.get('time') || sessionData.time || '');
            const vehicleId   = (vehicleIdInput && vehicleIdInput.value) ? vehicleIdInput.value : (urlParams.get('vehicle_id') || sessionData.vehicle_id || '');

            // Récupération du prix : input scellé PHP > session > défaut
            let rawPrice = (priceInput && priceInput.value && priceInput.value !== '0') ? priceInput.value : (urlParams.get('price') || sessionData.price || '');
            if (!rawPrice) rawPrice = 'Custom Quote';

            // Synchronisation dans les champs cachés
            if (modeInput) modeInput.value = tripMode;
            if (pickupInput) pickupInput.value = pickupAddr;
            if (dropoffInput) dropoffInput.value = dropoffAddr;
            if (durationInput) durationInput.value = durVal;
            if (dateInput) dateInput.value = dateVal;
            if (timeInput) timeInput.value = timeVal;
            if (vehicleIdInput) vehicleIdInput.value = vehicleId;
            if (priceInput) priceInput.value = rawPrice;

            const isMultiTripEl = checkoutRoot.querySelector('#etb-chk-is-multi-trip');
            const isMultiTrip   = isMultiTripEl && isMultiTripEl.value === '1';

            // Affichage de l'itinéraire dans le récapitulatif (UNIQUEMENT si mono-trajet)
            if (!isMultiTrip) {
                if (sumPickup && pickupAddr) sumPickup.textContent = pickupAddr;

                if (tripMode === 'hourly') {
                    if (sumDropoffRow) {
                        sumDropoffRow.classList.add('is-hidden');
                        sumDropoffRow.style.setProperty('display', 'none', 'important');
                    }
                    if (sumDurationRow) {
                        sumDurationRow.classList.remove('is-hidden');
                        sumDurationRow.style.setProperty('display', 'flex', 'important');
                        if (sumDuration) sumDuration.textContent = `${durVal} ${etbT('Hours rental')}`;
                    }
                } else {
                    if (sumDurationRow) {
                        sumDurationRow.classList.add('is-hidden');
                        sumDurationRow.style.setProperty('display', 'none', 'important');
                    }
                    if (sumDropoffRow) {
                        sumDropoffRow.classList.remove('is-hidden');
                        sumDropoffRow.style.setProperty('display', 'flex', 'important');
                        if (sumDropoff && dropoffAddr) sumDropoff.textContent = dropoffAddr;
                    }
                }
            }

            // Formatage raffiné de la date (ex: 03 Oct. 2026 at 09:00 AM)
            const formatSummaryDateTime = (dStr, tStr) => {
                if (!dStr) return '—';
                const parts = dStr.split('-');
                let dateFormatted = dStr;
                if (parts.length === 3) {
                    const isFr = (typeof etbI18n !== 'undefined' && etbI18n.lang === 'fr');
                    const monthsEn = isFr
                        ? ['Jan.', 'Fév.', 'Mar.', 'Avr.', 'Mai', 'Juin', 'Juil.', 'Août', 'Sep.', 'Oct.', 'Nov.', 'Déc.']
                        : ['Jan.', 'Feb.', 'Mar.', 'Apr.', 'May', 'Jun.', 'Jul.', 'Aug.', 'Sep.', 'Oct.', 'Nov.', 'Dec.'];
                    const mIdx = parseInt(parts[1], 10) - 1;
                    const day = String(parts[2]).padStart(2, '0');
                    const month = monthsEn[mIdx] || parts[1];
                    dateFormatted = `${day} ${month} ${parts[0]}`;
                }
                return tStr ? `${dateFormatted} ${etbT('at')} ${tStr}` : dateFormatted;
            };

            if (sumDatetime && dateVal) {
                sumDatetime.textContent = formatSummaryDateTime(dateVal, timeVal);
            }

             // Calcul financier de base (précision centimes)
            ctx.baseNumericPrice = parseFloat(rawPrice) || 0;
            ctx.isQuoteRide      = (rawPrice === 'Custom Quote' || ctx.baseNumericPrice <= 0);

            const formattedPrice = ctx.isQuoteRide ? etbT('Custom Quote') : `${ctx.baseNumericPrice.toFixed(2)} ${currency}`;
            if (sumBasePrice) sumBasePrice.textContent = formattedPrice;
            if (sumTotalPrice) sumTotalPrice.textContent = formattedPrice;

            // ADAPTATION SUR-MESURE DE LA COLONNE RÉCAPITULATIF POUR CUSTOM QUOTE
            const tipSectionEl    = checkoutRoot.querySelector('.etb-chk-tip-section');
            const baseFareRowEl   = checkoutRoot.querySelector('.etb-chk-price-row:not(.total-row)');
            const totalLabelEl    = checkoutRoot.querySelector('.etb-chk-price-row.total-row span:first-child');
            const guaranteesBoxEl = checkoutRoot.querySelector('.etb-chk-guarantees');

            // Seuil d'urgence identique au serveur (réglage min_delay, 24 h par défaut)
            const minDelayHours = (typeof etbAjax !== 'undefined' && etbAjax.min_delay_hours)
                ? (parseInt(etbAjax.min_delay_hours, 10) || 24)
                : 24;

            // Détection dynamique de l'urgence (seuil min_delay) sur TOUS les trajets du panier
            const checkIsUrgentCheckout = () => {
                const evaluateHoursDiff = (dateStr, timeStr) => {
                    if (!dateStr || !timeStr || timeStr === '-- : --') return 999;
                    let h = 9, m = 0;
                    const cleanTime = timeStr.toUpperCase();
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
                    if (dParts.length !== 3) return 999;

                    const pickupDate = new Date(parseInt(dParts[0], 10), parseInt(dParts[1], 10) - 1, parseInt(dParts[2], 10), h, m, 0);
                    const now = new Date();
                    return (pickupDate.getTime() - now.getTime()) / (1000 * 60 * 60);
                };

                // 1. Multi-trajet : analyse de chaque trajet du panier mémorisé en session
                // (uniquement en multi-trajets, pour éviter qu'un ancien panier ne fausse
                // la détection d'un checkout mono-trajet).
                const isMultiTripOrder = checkoutRoot.querySelector('#etb-chk-is-multi-trip')?.value === '1';
                if (isMultiTripOrder) {
                    try {
                        const storedCart = sessionStorage.getItem('etb_cart_trips');
                        if (storedCart) {
                            const trips = JSON.parse(storedCart);
                            if (Array.isArray(trips) && trips.length > 0) {
                                for (let i = 0; i < trips.length; i++) {
                                    const diffH = evaluateHoursDiff(trips[i].date, trips[i].time);
                                    if (diffH >= 0 && diffH < minDelayHours) {
                                        return true; // AU MOINS UN trajet a lieu dans moins de min_delay -> Urgent !
                                    }
                                }
                            }
                        }
                    } catch (e) {}
                }

                // 2. Repli classique si mono-trajet
                const rawDate = dateInput ? dateInput.value.trim() : '';
                const rawTime = timeInput ? timeInput.value.trim() : '';
                const singleDiff = evaluateHoursDiff(rawDate, rawTime);
                return singleDiff >= 0 && singleDiff < minDelayHours;
            };

            const isUrgentInput  = checkoutRoot.querySelector('#etb-chk-is-urgent');
            const urgentNoticeEl = checkoutRoot.querySelector('#etb-chk-urgent-notice-box');
            const payLaterWrap   = checkoutRoot.querySelector('#etb-chk-pay-later-wrap');
            const uponRequestInput = checkoutRoot.querySelector('#etb-chk-is-upon-request'); // <-- NOUVEAU

            const isUrgentRide = checkIsUrgentCheckout() || (isUrgentInput && isUrgentInput.value === '1');
            const isUponRequestRide = (uponRequestInput && uponRequestInput.value === '1'); // <-- NOUVEAU

            if (isUrgentInput) isUrgentInput.value = isUrgentRide ? '1' : '0';
            if (urgentNoticeEl) urgentNoticeEl.style.display = isUrgentRide ? 'block' : 'none';
            if (payLaterWrap && (isUrgentRide || isUponRequestRide)) payLaterWrap.style.display = 'none';

            // 💡 SÉCURITÉ : Masquage des pourboires pour Devis, Urgent et Upon Request
            if (ctx.isQuoteRide || isUrgentRide || isUponRequestRide) {
                if (tipSectionEl) tipSectionEl.style.setProperty('display', 'none', 'important');
                if (tipAmountInput) tipAmountInput.value = '0'; // On remet à 0 par sécurité

                // On s'assure que la ligne de pourboire dans le résumé est masquée
                if (tipRow) {
                    tipRow.classList.remove('is-visible');
                    tipRow.style.setProperty('display', 'none', 'important');
                }
                if (payTipRowEl) {
                    payTipRowEl.classList.add('is-hidden');
                    payTipRowEl.style.setProperty('display', 'none', 'important');
                }

                // Cohérence UI : Urgent / Upon Request / Devis n'affichent que le bouton
                // principal + WhatsApp. Si la page a été rendue en mode standard (3 boutons)
                // mais que l'état réel est spécial, on retire l'action secondaire et on
                // aligne l'icône/sous-titre du bouton principal.
                const specialQuoteBtn = checkoutRoot.querySelector('#etb-chk-submit-quote-btn');
                if (specialQuoteBtn) specialQuoteBtn.remove();
                const specialMainBtn = checkoutRoot.querySelector('#etb-chk-submit-btn');
                if (specialMainBtn) {
                    const specialSubtitle = specialMainBtn.querySelector('.etb-chk-subtitle');
                    if (specialSubtitle) {
                        // Urgent / Upon Request / Devis : sous-titre "Reply within 1h"
                        // (comme "Instant confirmation" sous Book & Pay).
                        specialSubtitle.textContent = etbT('Reply within 1h');
                        specialSubtitle.style.display = '';
                    }
                    const specialIcon = specialMainBtn.querySelector('.dashicons');
                    if (specialIcon) {
                        specialIcon.classList.remove('dashicons-lock');
                        specialIcon.classList.add('dashicons-arrow-right-alt2');
                    }
                }
            }

            if (ctx.isQuoteRide) {
                if (submitText) submitText.textContent = etbT('Submit Request');
            } else if (isUponRequestRide) {
                if (submitText) submitText.textContent = etbT('Submit Request');
            } else if (isUrgentRide) {
                if (submitText) submitText.textContent = etbT('Request Availability');

                // 3. Masquage de la ligne Base Fare redondante
                if (baseFareRowEl) baseFareRowEl.style.setProperty('display', 'none', 'important');

                // 4. Libellé propre : "Estimated Rate" au lieu de "Total (All Inclusive)"
                if (totalLabelEl) totalLabelEl.textContent = etbT('Estimated Rate');

                // 5. Engagements adaptés au devis
                if (guaranteesBoxEl) {
                    guaranteesBoxEl.innerHTML = `
                        <div class="etb-chk-guarantee-line">
                            <span class="dashicons dashicons-clock"></span>
                            <span>${etbT('Availability or Quote sent within 1 hour')}</span>
                        </div>
                        <div class="etb-chk-guarantee-line">
                            <span class="dashicons dashicons-shield"></span>
                            <span>${etbT('Licensed professional chauffeur & premium vehicle')}</span>
                        </div>
                        <div class="etb-chk-guarantee-line">
                            <span class="dashicons dashicons-yes"></span>
                            <span>${etbT('No payment required')}</span>
                        </div>
                    `;
                }
            } else {
                // Course standard à tarif fixe : affichage normal
                if (tipSectionEl) tipSectionEl.style.display = '';
                if (baseFareRowEl) baseFareRowEl.style.display = 'flex';
                if (totalLabelEl) totalLabelEl.textContent = etbT('Total (All Inclusive)');
            }

            // Détection aéroport contextuelle
            const checkAirportKeywords = (str) => {
                if (!str) return false;
                return /\b(airport|aeroport|aéroport|terminal|aeropuerto|flughafen|nce|cdg|ory|heathrow|gatwick|jfk)\b/i.test(str);
            };

            if (airportCard) {
                const isMultiTripOrder = checkoutRoot.querySelector('#etb-chk-is-multi-trip')?.value === '1';

                // Si Multi-Trajets : on ne touche à rien ici ! Les onglets (switchLegTab) gèrent l'affichage.
                // Si Mono-Trajet : on applique la logique classique.
                if (!isMultiTripOrder) {
                    const normalizeAddress = (str) => {
                        if (!str) return '';
                        const s = str.trim();
                        if (s === '—' || s === '---') return '';
                        return s;
                    };

                    const pickupNorm  = normalizeAddress(pickupAddr);
                    const dropoffNorm = normalizeAddress(dropoffAddr);

                    const isPickupAirport  = checkAirportKeywords(pickupNorm);
                    const isDropoffAirport = checkAirportKeywords(dropoffNorm);

                    const airportTitle = checkoutRoot.querySelector('#etb-chk-airport-title');
                    const airportDesc  = checkoutRoot.querySelector('#etb-chk-airport-desc');
                    const flightLabel  = checkoutRoot.querySelector('#etb-chk-flight-label');
                    const flightHint   = checkoutRoot.querySelector('#etb-chk-flight-hint');
                    const flightLabelDropoff = checkoutRoot.querySelector('#etb-chk-flight-label-dropoff');
                    const flightHintDropoff  = checkoutRoot.querySelector('#etb-chk-flight-hint-dropoff');
                    const flightFieldPickup  = checkoutRoot.querySelector('#etb-chk-flight-field-pickup');
                    const flightFieldDropoff = checkoutRoot.querySelector('#etb-chk-flight-field-dropoff');
                    const signField    = checkoutRoot.querySelector('#etb-chk-sign-field');
                    const airportGrid  = checkoutRoot.querySelector('#etb-chk-airport-grid');
                    const waitTimeText = checkoutRoot.querySelector('#etb-chk-wait-time-text');

                    const showFlightField = (el) => { if (el) el.style.display = ''; };
                    const hideFlightField = (el) => { if (el) el.style.display = 'none'; };

                    // Avion qui atterrit (arrival) ou qui décolle (drop-off)
                    const setAirportIcon = (mode) => {
                        if (!airportCard) return;
                        airportCard.classList.toggle('etb-chk-airport--departure', mode === 'departure');
                    };

                    if (isPickupAirport && isDropoffAirport) {
                        // Aéroport vers Aéroport (transfert) : 2 champs de vol
                        airportCard.style.display = 'block';
                        if (occasionCard) occasionCard.style.display = 'none';
                        if (airportTitle) airportTitle.textContent = etbT('Airport to Airport Transfer');
                        if (airportDesc)  airportDesc.textContent  = etbT('Real-time flight tracking on both legs.');
                        setAirportIcon('arrival');
                        if (flightLabel)  flightLabel.textContent  = etbT('Flight Number (Pickup)');
                        if (flightHint)   flightHint.textContent   = etbT('1 hour free waiting time after landing.');
                        if (flightLabelDropoff) flightLabelDropoff.textContent = etbT('Flight Number (Drop-off)');
                        if (flightHintDropoff)  flightHintDropoff.textContent  = etbT('1 hour free waiting time after landing.');
                        showFlightField(flightFieldPickup);
                        showFlightField(flightFieldDropoff);
                        if (signField)    signField.style.display  = 'block';
                        if (airportGrid)  airportGrid.style.gridTemplateColumns = '';
                        if (waitTimeText) waitTimeText.textContent = etbT('Flight tracking + 1 hour free wait (airport to airport)');
                    } else if (isPickupAirport) {
                        airportCard.style.display = 'block';
                        if (occasionCard) occasionCard.style.display = 'none';
                        if (airportTitle) airportTitle.textContent = etbT('Airport Arrival');
                        if (airportDesc)  airportDesc.textContent  = etbT('Real-time flight tracking included.');
                        setAirportIcon('arrival');
                        if (flightLabel)  flightLabel.textContent  = etbT('Flight Number');
                        if (flightHint)   flightHint.textContent   = etbT('1 hour free waiting time after landing.');
                        showFlightField(flightFieldPickup);
                        hideFlightField(flightFieldDropoff);
                        if (signField)    signField.style.display  = 'block';
                        if (airportGrid)  airportGrid.style.gridTemplateColumns = '1fr';
                        if (waitTimeText) waitTimeText.textContent = etbT('Flight tracking + 1 hour free wait');
                    } else if (isDropoffAirport) {
                        airportCard.style.display = 'block';
                        if (occasionCard) occasionCard.style.display = 'none';
                        if (airportTitle) airportTitle.textContent = etbT('Airport Drop-off');
                        if (airportDesc)  airportDesc.textContent  = etbT('We will drop you at the right terminal');
                        setAirportIcon('departure');
                        if (flightLabelDropoff) flightLabelDropoff.textContent = etbT('Flight or Terminal (optional)');
                        if (flightHintDropoff)  flightHintDropoff.textContent  = etbT('e.g. DL0024 or Terminal 2');
                        hideFlightField(flightFieldPickup);
                        showFlightField(flightFieldDropoff);
                        if (signField) {
                            signField.style.display = 'none';
                            const signInput = signField.querySelector('input');
                            if (signInput) signInput.value = '';
                        }
                        if (airportGrid)  airportGrid.style.gridTemplateColumns = '1fr';
                        if (waitTimeText) waitTimeText.textContent = etbT('15 min free wait time included');
                    } else {
                        airportCard.style.display = 'none';
                        if (occasionCard) occasionCard.style.display = 'block';
                        if (waitTimeText) waitTimeText.textContent = etbT('15 min free wait time included');
                        if (signField) {
                            const signInput = signField.querySelector('input');
                            if (signInput) signInput.value = '';
                        }
                    }
                }
            }

            // Initialisation des compteurs de passagers/bagages avec plafond fixe
            const maxPaxAllowed = parseInt(paxInputEl && paxInputEl.dataset && paxInputEl.dataset.max, 10) || parseInt(sumPax ? sumPax.textContent : 3, 10) || 3;

            if (typeof ctx.rebuildPaxOptions === 'function') {
                ctx.rebuildPaxOptions(maxPaxAllowed, 1);
            } else if (paxHint) {
                paxHint.textContent = `${etbT('Max:')} ${maxPaxAllowed}`;
            }

            // Le récapitulatif affiche le nombre de passagers sélectionné (pas la capacité)
            if (ctx.sumPax && paxInputEl) {
                ctx.sumPax.textContent = String(parseInt(paxInputEl.value, 10) || 1);
            }

            // Les bagages démarrent vides : le bouton affiche "Add Bags"
            // (la sélection se fait via le popup Small / Medium / Large).
            if (bagInputEl)       bagInputEl.value       = '0';
            if (ctx.mediumBagInputEl) ctx.mediumBagInputEl.value = '0';
            if (cabinBagInputEl)  cabinBagInputEl.value  = '0';

            // Calcul initial du pourboire à 0%
            recalculateTotalWithTip(0);

            // Restauration des informations du checkout depuis la session
            // (retour Transfert → Checkout) : prénom, email, téléphone, pourboire,
            // passagers, bagages, sièges enfants, notes, etc.
            try {
                var rawCd = sessionStorage.getItem('etb_checkout_data');
                if (rawCd) {
                    var cd = JSON.parse(rawCd);
                    var setField = function (selector, val) {
                        var el = checkoutRoot.querySelector(selector);
                        if (el && val !== undefined && val !== null && val !== '') el.value = val;
                    };
                    setField('#etb-passenger-first-name', cd.first_name);
                    setField('#etb-passenger-last-name', cd.last_name);
                    setField('#etb-passenger-email', cd.email);
                    setField('#etb-passenger-phone', cd.phone);
                    setField('#etb-booker-first-name', cd.booker_first_name);
                    setField('#etb-booker-last-name', cd.booker_last_name);
                    setField('#etb-booker-name', cd.booker_name);
                    setField('#etb-booker-email', cd.booker_email);
                    setField('#etb-booker-phone', cd.booker_phone);
                    setField('#etb-billing-company', cd.billing_company);
                    setField('#etb-billing-address', cd.billing_address);
                    setField('#etb-flight-number', cd.flight);
                    setField('#etb-pickup-sign', cd.sign);
                    setField('#etb-chauffeur-notes', cd.notes);
                    setField('#etb-chk-pax-input', cd.pax);
                    setField('#etb-chk-bag-input', cd.bag);
                    setField('#etb-chk-medium-bag-input', cd.medium);
                    setField('#etb-chk-cabin-bag-input', cd.cabin);
                    setField('#etb-chk-baby-seats', cd.baby);
                    setField('#etb-chk-booster-seats', cd.booster);

                    // Le select Passagers doit contenir l'option restaurée (plafond véhicule)
                    if (cd.pax && typeof ctx.rebuildPaxOptions === 'function') {
                        var restoredMax = parseInt(paxInputEl ? paxInputEl.dataset.max : 0, 10) || parseInt(sumPax ? sumPax.textContent : 3, 10) || 3;
                        ctx.rebuildPaxOptions(restoredMax, cd.pax);
                    }

                    // Rafaîchit l'aperçu du bouton Bags ("9S, 3M, 4L") après restauration
                    if (typeof ctx.refreshBagsPreview === 'function') ctx.refreshBagsPreview();

                    // Bascule Moi / Invité
                    if (cd.booker_type) {
                        var rb = checkoutRoot.querySelector('input[name="etb_booker_type"][value="' + String(cd.booker_type).replace(/"/g, '\\"') + '"]');
                        if (rb) rb.checked = true;
                        var isGuest = String(cd.booker_type) === 'guest';
                        if (typeof ctx.applyBookerMode === 'function') {
                            ctx.applyBookerMode(isGuest);
                        }
                    }

                    // Pourboire : cocher la pilule sauvegardée et recalculer le total
                    if (cd.tip !== undefined) {
                        var tipPill = checkoutRoot.querySelector('.etb-tip-pill[data-tip="' + String(cd.tip) + '"]');
                        if (tipPill) {
                            checkoutRoot.querySelectorAll('.etb-tip-pill').forEach(function (p) { p.classList.remove('active'); });
                            tipPill.classList.add('active');
                            var tr = tipPill.querySelector('input[type="radio"]');
                            if (tr) tr.checked = true;
                            if (typeof recalculateTotalWithTip === 'function') {
                                recalculateTotalWithTip(parseInt(cd.tip, 10) || 0);
                            }
                        }
                    }

                    // Restauration du code pays téléphone (intl-tel-input)
                    if (checkoutRoot.phoneIti && typeof checkoutRoot.phoneIti.setCountry === 'function' && cd.phone_country) {
                        checkoutRoot.phoneIti.setCountry(cd.phone_country);
                    }
                    if (checkoutRoot.bookerPhoneIti && typeof checkoutRoot.bookerPhoneIti.setCountry === 'function' && cd.booker_phone_country) {
                        checkoutRoot.bookerPhoneIti.setCountry(cd.booker_phone_country);
                    }
                }
            } catch (e) {}

            // 💡 GESTION DE L'UPON REQUEST AU CHARGEMENT
            const isUponRequestEl = checkoutRoot.querySelector('#etb-chk-is-upon-request');
            const isUponRequest = isUponRequestEl && isUponRequestEl.value === '1';

            if (isUponRequest) {
                if (submitText) submitText.textContent = etbT('Request Availability');
                if (payLaterWrap) payLaterWrap.style.display = 'none';
                // On masque la section "tip" si on veut (optionnel)
                // const tipSectionEl = checkoutRoot.querySelector('.etb-chk-tip-section');
                // if (tipSectionEl) tipSectionEl.style.display = 'none';
            }

            // Sécurité : forcer l'application du pourboire au chargement
            // (retour Payment/Transfert → Checkout) au cas où le recalcul
            // précédent n'aurait pas pris effet (pilule cochée mais montant absent)
            // On lit tip directement depuis sessionStorage plutôt que le DOM,
            // car la pilule "None" porte déjà la classe .active par défaut dans le HTML.
            try {
                var rawCdTip = sessionStorage.getItem('etb_checkout_data');
                if (rawCdTip) {
                    var cdTip = JSON.parse(rawCdTip);
                    var savedTip = cdTip && cdTip.tip !== undefined ? parseInt(cdTip.tip, 10) || 0 : 0;
                    if (savedTip > 0 && typeof recalculateTotalWithTip === 'function') {
                        recalculateTotalWithTip(savedTip);
                        // Cocher explicitement la pilule ET le radio correspondant,
                        // car le HTML PHP met "None" checked par défaut et le radio
                        // n'est pas mis à jour par recalculateTotalWithTip seul.
                        var savedTipPill = checkoutRoot.querySelector('.etb-tip-pill[data-tip="' + savedTip + '"]');
                        if (savedTipPill) {
                            checkoutRoot.querySelectorAll('.etb-tip-pill').forEach(function (p) { p.classList.remove('active'); });
                            savedTipPill.classList.add('active');
                            var savedTipRadio = savedTipPill.querySelector('input[type="radio"]');
                            if (savedTipRadio) savedTipRadio.checked = true;
                        }
                    }
                }
            } catch (e) {}
        };

        hydrateFromHandoff();
    });
})(window.etbApp);
