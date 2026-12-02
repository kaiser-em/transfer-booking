/**
 * Elite Transfer Booking — Checkout : onglets de trajets (aller / retour)
 *
 * Capacités indépendantes par trajet, informations aéroport et synchronisation des onglets.
 *
 * Extrait de booking-widget.js (initCheckoutApp, lignes 4297-4550 de la version monolithique).
 * Contexte partagé : voir checkout/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.checkout.register('legs', function (ctx) {
        const { escapeHtml, etbT } = etbApp.utils;
        const {
            checkoutRoot, airportCard, occasionCard, occasionSelect,
            paxInputEl, paxHint, bagInputEl, mediumBagInputEl, cabinBagInputEl,
            updateGreetingSign
        } = ctx;

        // ── GESTION DES ONGLETS DE TRAJETS ET CAPACITÉS INDÉPENDANTES (VIP PER-LEG) ──
        const legTabBtns     = checkoutRoot.querySelectorAll('.etb-chk-leg-tab-btn');
        const legInfoVehicle = checkoutRoot.querySelector('#etb-chk-leg-info-vehicle');
        const legInfoRoute   = checkoutRoot.querySelector('#etb-chk-leg-info-route');
        const legInfoDate    = checkoutRoot.querySelector('#etb-chk-leg-info-date');
        const legsDataInput  = checkoutRoot.querySelector('#etb-chk-legs-data');

        // Sécurité : Déclaration des éléments de l'Aéroport pour éviter les crashs (ReferenceError)
        const flightInputEl  = checkoutRoot.querySelector('#etb-flight-number');
        const signInputEl    = checkoutRoot.querySelector('#etb-pickup-sign');
        const airportTitle   = checkoutRoot.querySelector('#etb-chk-airport-title');
        const airportDesc    = checkoutRoot.querySelector('#etb-chk-airport-desc');
        const flightLabel    = checkoutRoot.querySelector('#etb-chk-flight-label');
        const flightHint     = checkoutRoot.querySelector('#etb-chk-flight-hint');
        const signField      = checkoutRoot.querySelector('#etb-chk-sign-field');

        let currentActiveLeg = 0;
        let perLegState      = [];

        // Initialisation de l'état pour chaque onglet
        if (legTabBtns.length > 0) {
            legTabBtns.forEach((btn, idx) => {
                const maxPax = parseInt(btn.dataset.maxPax, 10) || 3;
                const maxBag = parseInt(btn.dataset.maxBag, 10) || 2;
                perLegState.push({
                    pax: 1,
                    small: 0,
                    medium: 0,
                    large: 0,
                    maxPax: maxPax,
                    maxBag: maxBag
                });
            });

            const syncLegsDataInput = () => {
                if (legsDataInput) {
                    legsDataInput.value = JSON.stringify(perLegState);
                }
            };

            // Lit les 3 champs cachés de bagages (Small / Medium / Large)
            const readBagInputs = () => ({
                small:  cabinBagInputEl   ? parseInt(cabinBagInputEl.value, 10) || 0 : 0,
                medium: mediumBagInputEl  ? parseInt(mediumBagInputEl.value, 10) || 0 : 0,
                large:  bagInputEl        ? parseInt(bagInputEl.value, 10) || 0 : 0
            });

            // Écrit les 3 champs cachés + rafraîchit l'aperçu du bouton Bags
            const writeBagInputs = (legData) => {
                if (cabinBagInputEl)  cabinBagInputEl.value  = legData.small || 0;
                if (mediumBagInputEl) mediumBagInputEl.value = legData.medium || 0;
                if (bagInputEl)       bagInputEl.value       = legData.large || 0;
                if (typeof ctx.refreshBagsPreview === 'function') ctx.refreshBagsPreview();
            };

            const switchLegTab = (targetIdx) => {
                if (targetIdx < 0 || targetIdx >= perLegState.length) return;

                // 1. Sauvegarde des valeurs du trajet qui était ouvert (Capacités + Vol + Pancarte)
                if (paxInputEl) perLegState[currentActiveLeg].pax = parseInt(paxInputEl.value, 10) || 1;
                Object.assign(perLegState[currentActiveLeg], readBagInputs());
                if (flightInputEl)   perLegState[currentActiveLeg].flightNumber = flightInputEl.value;
                if (signInputEl)     perLegState[currentActiveLeg].greetingSign = signInputEl.value;

                currentActiveLeg = targetIdx;
                const targetBtn  = legTabBtns[targetIdx];
                const legData    = perLegState[targetIdx];

                // 2. Mise à jour visuelle des pilules d'onglets (pilotée par CSS thématisé)
                legTabBtns.forEach((b, i) => {
                    b.classList.toggle('active', i === targetIdx);
                });

                // 3. Mise à jour du bandeau contextuel (Véhicule, 2 lignes d'adresses, Date)
                if (legInfoVehicle && targetBtn.dataset.vehicle) legInfoVehicle.textContent = targetBtn.dataset.vehicle;

                if (legInfoRoute) {
                    const p   = targetBtn.dataset.pickup || '';
                    const d   = targetBtn.dataset.dropoff || '';
                    const m   = targetBtn.dataset.mode || 'transfer';
                    const dur = targetBtn.dataset.duration || '4';

                    if (m === 'hourly') {
                        legInfoRoute.innerHTML = `
                            <div style="display: flex; align-items: center; gap: 6px; font-size: 11.5px; color: var(--etb-accent-gold, #fbac18);">
                                <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0;"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                                <strong>${etbT('By the hour')} (${escapeHtml(dur)} ${etbT('Hours Charter')})</strong>
                            </div>
                            <div style="display: flex; align-items: center; gap: 6px; font-size: 12px; color: var(--etb-text-secondary, #64748b); overflow: hidden;">
                                <span style="display: inline-block; width: 6px; height: 6px; border-radius: 50%; background: #22c55e; flex-shrink: 0;" title="${etbT('Pickup')}"></span>
                                <span style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(p)}</span>
                            </div>
                        `;
                    } else {
                        legInfoRoute.innerHTML = `
                            <div style="display: flex; align-items: center; gap: 6px; font-size: 12px; color: var(--etb-text-secondary, #64748b); overflow: hidden;">
                                <span style="display: inline-block; width: 6px; height: 6px; border-radius: 50%; background: #22c55e; flex-shrink: 0;" title="${etbT('Pickup')}"></span>
                                <span style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(p)}</span>
                            </div>
                            <div style="display: flex; align-items: center; gap: 6px; font-size: 12px; color: var(--etb-text-secondary, #64748b); overflow: hidden;">
                                <span style="display: inline-block; width: 6px; height: 6px; border-radius: 50%; background: var(--etb-accent-gold, #fbac18); flex-shrink: 0;" title="${etbT('Drop-off')}"></span>
                                <span style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(d)}</span>
                            </div>
                        `;
                    }
                }

                if (legInfoDate && targetBtn.dataset.date) {
                    legInfoDate.innerHTML = `<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg> <span>${escapeHtml(targetBtn.dataset.date)}</span>`;
                }

                // 4. Adaptation dynamique des capacités MAX du véhicule actif
                if (paxInputEl && typeof ctx.rebuildPaxOptions === 'function') {
                    ctx.rebuildPaxOptions(legData.maxPax, legData.pax);
                } else if (paxHint) {
                    paxHint.textContent = etbT('Max:') + ' ' + legData.maxPax;
                }

                writeBagInputs(legData);
                if (flightInputEl)   flightInputEl.value   = legData.flightNumber || '';
                if (signInputEl)     signInputEl.value     = legData.greetingSign || '';

                // Restaurer l'occasion sélectionnée pour ce trajet
                if (occasionSelect) {
                    occasionSelect.value = legData.occasions || '';
                    occasionSelect.dispatchEvent(new Event('etb:occasion-sync', { bubbles: true }));
                }

                // 5. Bascule dynamique et intelligente de la boîte Aéroport pour CE trajet
                if (airportCard) {
                    const normalizeAddress = (str) => {
                        if (!str) return '';
                        const s = str.trim();
                        if (s === '—' || s === '---') return '';
                        return s;
                    };

                    const checkApt = (str) => {
                        if (!str) return false;
                        return /\b(airport|aeroport|aéroport|terminal|aeropuerto|flughafen|nce|cdg|ory|heathrow|gatwick|jfk)\b/i.test(str);
                    };

                    const pickupStr  = normalizeAddress(targetBtn.dataset.pickup || '');
                    const dropoffStr = normalizeAddress(targetBtn.dataset.dropoff || '');
                    const routeStr   = targetBtn.dataset.route || '';

                    // Détection arrivée ou départ aéroport
                    const isPickupApt  = checkApt(pickupStr) || (checkApt(routeStr) && !checkApt(dropoffStr));
                    const isDropoffApt = checkApt(dropoffStr);

                    const airportTitle = checkoutRoot.querySelector('#etb-chk-airport-title');
                    const airportDesc  = checkoutRoot.querySelector('#etb-chk-airport-desc');
                    const flightLabel  = checkoutRoot.querySelector('#etb-chk-flight-label');
                    const flightHint   = checkoutRoot.querySelector('#etb-chk-flight-hint');
                    const flightLabelDropoff = checkoutRoot.querySelector('#etb-chk-flight-label-dropoff');
                    const flightHintDropoff  = checkoutRoot.querySelector('#etb-chk-flight-hint-dropoff');
                    const flightFieldPickup  = checkoutRoot.querySelector('#etb-chk-flight-field-pickup');
                    const flightFieldDropoff = checkoutRoot.querySelector('#etb-chk-flight-field-dropoff');
                    const airportGrid        = checkoutRoot.querySelector('#etb-chk-airport-grid');
                    const signField    = checkoutRoot.querySelector('#etb-chk-sign-field');

                    const showFlightField = (el) => { if (el) el.style.display = ''; };
                    const hideFlightField = (el) => { if (el) el.style.display = 'none'; };

                    // Avion qui atterrit (arrival) ou qui décolle (drop-off)
                    const setAirportIcon = (mode) => {
                        if (!airportCard) return;
                        airportCard.classList.toggle('etb-chk-airport--departure', mode === 'departure');
                    };

                    if (isPickupApt && isDropoffApt) {
                        // Aéroport vers Aéroport (transfert) : 2 champs de vol
                        airportCard.style.display = 'block';
                        if (occasionCard) occasionCard.style.display = 'none';
                        if (airportTitle) airportTitle.textContent = `${etbT('Airport to Airport Transfer')} (${etbT('Trip #')}${targetIdx + 1})`;
                        if (airportDesc)  airportDesc.textContent  = etbT('Real-time flight tracking on both legs.');
                        setAirportIcon('arrival');
                        if (flightLabel)  flightLabel.textContent  = etbT('Flight Number (Pickup)');
                        if (flightHint)   flightHint.textContent   = etbT('1 hour free waiting time after landing.');
                        if (flightLabelDropoff) flightLabelDropoff.textContent = etbT('Flight Number (Drop-off)');
                        if (flightHintDropoff)  flightHintDropoff.textContent  = etbT('1 hour free waiting time after landing.');
                        showFlightField(flightFieldPickup);
                        showFlightField(flightFieldDropoff);
                        if (airportGrid)  airportGrid.style.gridTemplateColumns = '';
                        if (signField)    signField.style.display  = 'block';

                        // Remplissage automatique de la pancarte si encore vide
                        if (!legData.greetingSign && typeof updateGreetingSign === 'function') {
                            updateGreetingSign();
                        }
                    } else if (isPickupApt) {
                        airportCard.style.display = 'block';
                        if (occasionCard) occasionCard.style.display = 'none';
                        if (airportTitle) airportTitle.textContent = `${etbT('Airport Arrival')} (${etbT('Trip #')}${targetIdx + 1})`;
                        if (airportDesc)  airportDesc.textContent  = etbT('Real-time flight tracking included.');
                        setAirportIcon('arrival');
                        if (flightLabel)  flightLabel.textContent  = etbT('Flight Number');
                        if (flightHint)   flightHint.textContent   = etbT('1 hour free waiting time after landing.');
                        showFlightField(flightFieldPickup);
                        hideFlightField(flightFieldDropoff);
                        if (airportGrid)  airportGrid.style.gridTemplateColumns = '1fr';
                        if (signField)    signField.style.display  = 'block';

                        // Remplissage automatique de la pancarte si encore vide
                        if (!legData.greetingSign && typeof updateGreetingSign === 'function') {
                            updateGreetingSign();
                        }
                    } else if (isDropoffApt) {
                        airportCard.style.display = 'block';
                        if (occasionCard) occasionCard.style.display = 'none';
                        if (airportTitle) airportTitle.textContent = `${etbT('Airport Departure Terminal')} (${etbT('Trip #')}${targetIdx + 1})`;
                        if (airportDesc)  airportDesc.textContent  = etbT('Helps your chauffeur drop you off directly at the correct terminal gate.');
                        setAirportIcon('departure');
                        if (flightLabelDropoff) flightLabelDropoff.textContent = etbT('Flight Number or Departure Terminal (Optional)');
                        if (flightHintDropoff)  flightHintDropoff.textContent  = etbT('e.g. Terminal 2E, AF 7704');
                        hideFlightField(flightFieldPickup);
                        showFlightField(flightFieldDropoff);
                        if (airportGrid)  airportGrid.style.gridTemplateColumns = '1fr';
                        if (signField)    signField.style.display  = 'none';
                    } else {
                        // Trajet 100% ville : on affiche la carte Occasions à la place
                        airportCard.style.display = 'none';
                        if (occasionCard) occasionCard.style.display = 'block';
                    }
                }

                syncLegsDataInput();
            };

            // Écouteur de clic sur chaque onglet
            legTabBtns.forEach((btn, idx) => {
                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    switchLegTab(idx);
                });
            });

            // Initialisation avec le premier onglet actif
            switchLegTab(0);

            // Synchronisation continue dès que l'utilisateur change le select Passagers
            if (paxInputEl) {
                paxInputEl.addEventListener('change', () => {
                    perLegState[currentActiveLeg].pax = parseInt(paxInputEl.value, 10) || 1;
                    syncLegsDataInput();
                });
            }

            // Synchronisation en TEMPS RÉEL du vol et de la pancarte
            if (flightInputEl) {
                flightInputEl.addEventListener('input', () => {
                    perLegState[currentActiveLeg].flightNumber = flightInputEl.value;
                    syncLegsDataInput();
                });
            }
            if (signInputEl) {
                signInputEl.addEventListener('input', () => {
                    perLegState[currentActiveLeg].greetingSign = signInputEl.value;
                    syncLegsDataInput();
                });
            }

            // Sélection occasion (dropdown simple)
            const getSelectedOccasions = () => occasionSelect ? occasionSelect.value : '';

            occasionSelect.addEventListener('change', () => {
                perLegState[currentActiveLeg].occasions = getSelectedOccasions();
                syncLegsDataInput();
            });

            // Mémorise la fonction pour forcer la synchronisation au moment du clic final
            window.etbForceSyncActiveLeg = () => {
                if (paxInputEl) perLegState[currentActiveLeg].pax = parseInt(paxInputEl.value, 10) || 1;
                Object.assign(perLegState[currentActiveLeg], readBagInputs());
                if (flightInputEl)   perLegState[currentActiveLeg].flightNumber = flightInputEl.value;
                if (signInputEl)     perLegState[currentActiveLeg].greetingSign = signInputEl.value;
                if (occasionSelect) perLegState[currentActiveLeg].occasions = getSelectedOccasions();
                syncLegsDataInput();
            };
        }
    });
})(window.etbApp);
