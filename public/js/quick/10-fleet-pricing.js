/**
 * Elite Transfer Booking — Widget de réservation rapide : affichage de la flotte et tarification
 *
 * showFleetSection, recalcul des tarifs horaires et rafraîchissement en direct du prix transfert.
 *
 * Extrait de booking-widget.js (initQuickWidget, lignes 1473-1864 de la version monolithique).
 * Contexte partagé : voir quick/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.quick.register('fleet-pricing', function (ctx) {
        const { escapeHtml, etbT, etbMoney, renderKymarkPrice, ajaxPost } = etbApp.utils;
        const {
            quickRoot, durationSelect, getPriceBtn, fleetSection, hourlyFormComplete, carCards,
            bookingBar, selectedTotEl, quoteNoticeEl, bookBtnLabel, urgentNoticeEl,
            uponRequestNoticeEl, updateFleetHeading, checkIsUrgent, currency, pickupLatEl,
            pickupLngEl, dropoffLatEl, dropoffLngEl
        } = ctx;

        const round2 = (n) => Math.round((Number(n) + 1e-9) * 100) / 100;
        const round4 = (n) => Math.round((Number(n) + 1e-9) * 10000) / 10000;
        const fmtHours = (h) => Number((Number(h) || 0).toFixed(2));
        const fmtMoney = (v) => (typeof etbMoney === 'function')
            ? etbMoney(round2(v))
            : round2(v).toFixed(2);

        /**
         * Calcul horaire pur (parité stricte avec ETB_Pricing_Engine::calculate_hourly_price_details_from_config).
         */
        const calculateHourlyPrice = (config, durationHours) => {
            const requested = Number(durationHours);
            let effective = Math.max(0.25, isFinite(requested) && requested > 0 ? requested : 0.25);

            const minHours = Math.max(0, Number(config.minimum_hours) || 0);
            if (minHours > 0 && effective < minHours) {
                effective = minHours;
            }

            const hourIncrement = Math.max(0, Number(config.hour_increment) || 0);
            if (hourIncrement > 0) {
                const steps = Math.ceil((effective / hourIncrement) - 1e-9);
                effective = round4(steps * hourIncrement);
            }

            const hourlyRate = Math.max(0, Number(config.hourly_rate) || 0);
            const packages = Array.isArray(config.packages)
                ? config.packages
                    .map(p => ({
                        id: String(p.id || ''),
                        package_name: String(p.package_name || ''),
                        package_hours: Number(p.package_hours) || 0,
                        rate_value: Number(p.rate_value) || 0,
                        additional_hour_rate: Math.max(0, Number(p.additional_hour_rate) || 0)
                    }))
                    .filter(p => p.package_hours > 0 && p.rate_value > 0)
                    .sort((a, b) => (Math.abs(a.package_hours - b.package_hours) > 1e-9)
                        ? (a.package_hours - b.package_hours)
                        : (a.rate_value - b.rate_value))
                : [];

            let matchedPackage = null;
            let extraHours = 0;
            let extraRate = 0;
            let price = 0;

            if (packages.length > 0) {
                for (let i = 0; i < packages.length; i++) {
                    if (packages[i].package_hours <= effective + 1e-9) {
                        matchedPackage = packages[i];
                    } else {
                        break;
                    }
                }

                if (matchedPackage) {
                    extraHours = Math.max(0, round4(effective - matchedPackage.package_hours));
                    extraRate = matchedPackage.additional_hour_rate > 0
                        ? matchedPackage.additional_hour_rate
                        : hourlyRate;
                    price = round2(matchedPackage.rate_value + (extraHours * extraRate));
                } else if (hourlyRate > 0) {
                    price = round2(effective * hourlyRate);
                } else {
                    matchedPackage = packages[0];
                    price = round2(packages[0].rate_value);
                }
            } else {
                price = round2(effective * hourlyRate);
            }

            return {
                price,
                effectiveDuration: effective,
                matchedPackage,
                extraHours,
                extraRate,
                hourlyRate,
                minHours,
                hourIncrement
            };
        };
        etbApp.utils.calculateHourlyPrice = calculateHourlyPrice;

        const readCardHourlyConfig = (card) => {
            const pricingSource = card.getAttribute('data-pricing-source') || 'wordpress';

            const rawMinAttr = card.getAttribute('data-min-hours');
            const parsedMin  = (rawMinAttr !== null && rawMinAttr !== '') ? parseFloat(rawMinAttr) : NaN;
            const minimumHours = isFinite(parsedMin)
                ? Math.max(0, parsedMin)
                : (pricingSource === 'kymark' ? 0 : 4);

            const rawIncAttr = card.getAttribute('data-hour-increment');
            const parsedInc  = (rawIncAttr !== null && rawIncAttr !== '') ? parseFloat(rawIncAttr) : NaN;
            const hourIncrement = (isFinite(parsedInc) && parsedInc > 0) ? parsedInc : 0;

            const hourlyRate = Math.max(0, parseFloat(card.getAttribute('data-hourly-rate')) || 0);

            const rawPackagesAttr = card.getAttribute('data-hourly-packages');
            let packages = [];
            if (rawPackagesAttr !== null) {
                if (rawPackagesAttr !== '') {
                    try {
                        const parsed = JSON.parse(rawPackagesAttr);
                        if (Array.isArray(parsed)) {
                            packages = parsed;
                        }
                    } catch (e) {
                        packages = [];
                    }
                }
            } else {
                // Compatibilité ancien cache HTML : lecture des anciens attributs 10h
                const legacyPack10h = parseFloat(card.getAttribute('data-pack-10h')) || 0;
                const legacySupHour = parseFloat(card.getAttribute('data-sup-hour-rate')) || 0;
                if (legacyPack10h > 0) {
                    packages = [{
                        id: 'legacy_10h',
                        package_name: '10h Package',
                        package_hours: 10,
                        rate_value: legacyPack10h,
                        additional_hour_rate: legacySupHour
                    }];
                }
            }

            return {
                source: pricingSource,
                hourly_rate: hourlyRate,
                minimum_hours: minimumHours,
                hour_increment: hourIncrement,
                packages
            };
        };

        // Le bandeau « Limited Availability » doit rester visible tant que le
        // véhicule concerné (Upon Request) reste sélectionné. Il ne doit donc
        // pas être masqué par un simple rafraîchissement (date, heure, adresse…).
        const syncUponRequestNotice = () => {
            if (!uponRequestNoticeEl) return;

            const selectedCard = quickRoot.querySelector('.etb-quick-car-item.selected')
                || (ctx.selectedCar && ctx.selectedCar.id
                    ? quickRoot.querySelector('.etb-quick-car-item[data-id="' + ctx.selectedCar.id + '"]')
                    : null);

            const isUpon = (selectedCard && selectedCard.style.display !== 'none')
                ? selectedCard.dataset.isUponRequest === '1'
                : !!(ctx.selectedCar && ctx.selectedCar.isUponRequest);

            uponRequestNoticeEl.style.display = isUpon ? 'block' : 'none';
        };
        ctx.syncUponRequestNotice = syncUponRequestNotice;

       // Fonction utilitaire pour dévoiler la flotte et évaluer le bandeau urgent
        const showFleetSection = () => {
            if (fleetSection) {
                fleetSection.style.display = 'block';
                if (ctx.isPriceChecker && ctx.onFleetShown) ctx.onFleetShown(fleetSection);
                // Le scroll vers le haut de la flotte est retiré :
                // quand un véhicule est sélectionné, l'écran doit scroller vers le bas
                // (barre de confirmation), pas vers la flotte.
            }

            // Évaluation immédiate dès l'affichage des prix
            if (urgentNoticeEl) {
                urgentNoticeEl.style.display = checkIsUrgent() ? 'block' : 'none';
            }
            // Le bandeau Upon Request suit le véhicule sélectionné : il reste
            // affiché tant que ce véhicule est sélectionné, et se masque sinon.
            syncUponRequestNotice();
        };
        ctx.showFleetSection = showFleetSection;


        // Fonction de recalcul instantané des tarifs horaires
        const recalculateHourlyFleet = () => {
            // Désactivation formelle du mode devis pour le mode horaire
            ctx.isQuoteMode = false;
            if (quoteNoticeEl) quoteNoticeEl.classList.remove('is-visible');

            const rawDur = parseFloat(durationSelect ? durationSelect.value : 4);
            const durationHours = (isFinite(rawDur) && rawDur > 0) ? rawDur : 4;
            let availableCarsCount = 0;

            carCards.forEach(card => {
                const hourlyConfig = readCardHourlyConfig(card);
                const kmPerHour    = parseFloat(card.getAttribute('data-km-ph')) || 35;
                const kmSupRate    = parseFloat(card.getAttribute('data-km-sup-rate')) || 0;

                // Détection du mode "Upon Request"
                const isQuoteOnly         = card.getAttribute('data-hourly-quote-only') === '1';
                const isForcedUponRequest = card.getAttribute('data-upon-request') === '1';

                // On affiche TOUJOURS le véhicule
                card.style.display = 'flex';
                card.classList.remove('etb-hidden');

                // 1. Calcul du prix (parité exacte avec le moteur PHP)
                const calc = calculateHourlyPrice(hourlyConfig, durationHours);
                const calculatedPrice   = calc.price;
                const effectiveDuration = calc.effectiveDuration;
                const minHours          = calc.minHours;
                const hourlyRate        = calc.hourlyRate;
                const matchedPackage    = calc.matchedPackage;
                const extraHours        = calc.extraHours;
                const extraRate         = calc.extraRate;

                let minimumNoticeHtml = '';
                if (minHours > 0 && durationHours < minHours) {
                    minimumNoticeHtml = `<div style="font-size: 11px; color: var(--etb-brand-ink, #fbac18); font-weight: 700; margin-bottom: 4px;">${etbT('Minimum package %s hours').replace('%s', fmtHours(minHours))}</div>`;
                }

                let priceDetailHtml = minimumNoticeHtml;
                if (matchedPackage && extraHours > 0) {
                    const pkgTitle = matchedPackage.package_name
                        ? escapeHtml(matchedPackage.package_name)
                        : `${fmtHours(matchedPackage.package_hours)}h ${etbT('Package')}`;
                    priceDetailHtml += `${pkgTitle} + ${fmtHours(extraHours)} ${etbT('extra hour(s)')} <br> <span style="white-space: nowrap"><strong>${fmtMoney(extraRate)} ${currency}</strong> ${etbT('per extra hour')}</span>`;
                } else if (matchedPackage) {
                    if (effectiveDuration < matchedPackage.package_hours - 1e-9) {
                        const pkgTitle = matchedPackage.package_name
                            ? escapeHtml(matchedPackage.package_name)
                            : `${fmtHours(matchedPackage.package_hours)}h ${etbT('Package')}`;
                        priceDetailHtml += `${pkgTitle} (${fmtHours(matchedPackage.package_hours)}h)`;
                    } else {
                        const hourlyEquivalent = round2(matchedPackage.rate_value / matchedPackage.package_hours);
                        priceDetailHtml += `${etbT('Price for %s hours').replace('%s', fmtHours(effectiveDuration))} <br> <span style="white-space: nowrap"><strong>${fmtMoney(hourlyEquivalent)} ${currency}</strong> ${etbT('per hour')}</span>`;
                    }
                } else if (hourlyRate > 0) {
                    priceDetailHtml += `${etbT('Price for %s hours').replace('%s', fmtHours(effectiveDuration))} </br> <strong>${fmtMoney(hourlyRate)} ${currency}</strong> ${etbT('per hour')}`;
                }

                // 2. Quota kilométrique
                const totalKm = Math.round(effectiveDuration * kmPerHour);
                const kmInfoEl = card.querySelector('.etb-quick-km-info');
                if (kmInfoEl) {
                    const isPriceChecker = !!quickRoot.closest('.etb-price-checker');
                    let kmText = etbT('%s km included | %s km per H').replace('%s', totalKm).replace('%s', kmPerHour);
                    if (kmSupRate > 0 && !isPriceChecker) {
                        kmText += ` (${kmSupRate.toFixed(2)} ${etbT('€/km sup.')})`;
                    }
                    kmInfoEl.textContent = kmText;
                    kmInfoEl.classList.add('is-visible');
                }

                // 3. Affichage conditionnel (Normal vs Upon Request)
                const priceBox   = card.querySelector('.etb-quick-price-display');
                const detailEl   = card.querySelector('.etb-quick-price-detail');
                const selBtn     = card.querySelector('.etb-quick-select-btn');
                const allIncl    = card.querySelector('.etb-quick-all-inclusive');
                const footer     = card.querySelector('.etb-quick-card-footer');
                const breakdown  = card.querySelector('.etb-quick-price-breakdown');

                // Nettoie un éventuel détail surge résiduel du mode transfert
                if (breakdown) {
                    breakdown.style.display = 'none';
                    breakdown.innerHTML = '';
                }
                if (footer) {
                    footer.classList.remove('etb-quick-card-footer--kymark', 'etb-quick-card-footer--simple', 'etb-quick-card-footer--surged');
                }

                // Détermine si le formulaire horaire est complet (date + heure renseignées)
                // Seul un formulaire complet autorise l'affichage du prix et la sélection de véhicule.
                const hourlyReady = hourlyFormComplete();
                const datasetPrice = calculatedPrice > 0 ? calculatedPrice.toFixed(2) : 'Custom Quote';
                const displayPrice = calculatedPrice > 0 ? fmtMoney(calculatedPrice) : '';

                if (isQuoteOnly || isForcedUponRequest) {
                    // --- MODE UPON REQUEST (Prix visible + Demande de validation) ---
                    if (hourlyReady) card.dataset.calculatedPrice = datasetPrice;
                    else delete card.dataset.calculatedPrice; // pas de sélection tant que les champs ne sont pas remplis
                    card.dataset.isQuote = '0';       // On n'est PAS un Custom Quote
                    card.dataset.isUponRequest = '1';

                    if (priceBox) {
                        let priceHtml = '';
                        if (calculatedPrice > 0) {
                            priceHtml = `<span class="etb-quick-price-value"><span class="etb-quick-amount">${displayPrice}</span><span class="etb-quick-currency">${currency}</span></span>`;
                        }
                        priceHtml += ` <span class="etb-quick-quote-badge" style="vertical-align: middle;">${etbT('Upon Request')}</span>`;
                        priceBox.innerHTML = priceHtml;
                    }

                    if (detailEl) {
                        // On garde le message "Minimum package" et on ajoute l'info Upon Request
                        detailEl.innerHTML = minimumNoticeHtml + etbT('Indicative info. Select to confirm availability and pricing.');
                        detailEl.style.display = 'block';
                    }

                    if (selBtn) selBtn.textContent = etbT('Request Quote');
                    if (allIncl) allIncl.style.display = 'none';
                } else if (calculatedPrice <= 0) {
                    // --- AUCUN TARIF EXPLOITABLE -> CUSTOM QUOTE ---
                    if (hourlyReady) card.dataset.calculatedPrice = 'Custom Quote';
                    else delete card.dataset.calculatedPrice;
                    card.dataset.isQuote = '1';
                    card.dataset.isUponRequest = isForcedUponRequest ? '1' : '0';

                    if (priceBox) {
                        priceBox.classList.add('is-upon-request');
                        priceBox.innerHTML = `<span class="etb-quick-quote-badge">${etbT('Upon Request')}</span>`;
                    }
                    if (detailEl) {
                        detailEl.innerHTML = etbT('Select to ask a custom quote');
                        detailEl.style.display = 'block';
                    }
                    if (selBtn) selBtn.textContent = etbT('Request Quote');
                    if (allIncl) allIncl.style.display = 'none';
                } else {
                    // --- MODE NORMAL ---
                    if (hourlyReady) card.dataset.calculatedPrice = datasetPrice;
                    else delete card.dataset.calculatedPrice; // pas de sélection tant que les champs ne sont pas remplis
                    card.dataset.isQuote = '0';

                    if (priceBox) {
                        priceBox.classList.remove('is-upon-request');
                        // Le montant est suivi des informations de tarification
                        // (durée + prix par heure) à la place de « All inclusive ».
                        let priceHtml = '<span class="etb-quick-price-value"><span class="etb-quick-amount">' + displayPrice + '</span><span class="etb-quick-currency">' + currency + '</span></span>';
                        if (priceDetailHtml) {
                            priceHtml += '<div class="etb-quick-hourly-detail">' + priceDetailHtml + '</div>';
                        }
                        priceBox.innerHTML = priceHtml;
                    }

                    // Le détail est désormais intégré sous le prix : la colonne
                    // séparée n'est plus utilisée en mode horaire.
                    if (detailEl) {
                        detailEl.innerHTML = '';
                        detailEl.style.display = 'none';
                    }

                    if (selBtn) selBtn.textContent = etbT('Select');
                    if (allIncl) allIncl.style.display = 'none';

                    if (footer) footer.classList.add('etb-quick-card-footer--hourly');
                }

                // Cache le pied de carte (prix + info + Select) tant que la date et l'heure ne sont pas renseignées (mode horaire)
                // S'applique aux véhicules Normal ET Upon Request.
                const hide = !hourlyReady;
                if (footer) {
                    if (hide) footer.classList.add('etb-quick-footer-hidden');
                    else footer.classList.remove('etb-quick-footer-hidden');
                }

                // Applique le flag upon request (forçage admin ou quote-only)
                card.dataset.isUponRequest = (isQuoteOnly || isForcedUponRequest) ? '1' : '0';

                availableCarsCount++;
            });

            // Si un véhicule est déjà sélectionné, on actualise la barre du bas
            if (ctx.selectedCar && ctx.selectedCar.id) {
                const activeCard = quickRoot.querySelector(`.etb-quick-car-item[data-id="${ctx.selectedCar.id}"]`);
                if (activeCard && activeCard.style.display !== 'none' && activeCard.dataset.calculatedPrice) {
                    const updatedPrice   = activeCard.dataset.calculatedPrice || '0';
                    const isActiveQuote  = activeCard.dataset.isQuote === '1';
                    const isActiveUpon   = activeCard.dataset.isUponRequest === '1';
                    ctx.selectedCar.price         = updatedPrice;
                    ctx.selectedCar.isQuote       = isActiveQuote;
                    ctx.selectedCar.isUponRequest = isActiveUpon;

                    if (selectedTotEl) selectedTotEl.textContent = updatedPrice + ' ' + currency;
                    const barPriceEl = quickRoot.querySelector('#etb-quick-dynamic-bar-content .etb-bar-price');
                    if (barPriceEl && !isActiveQuote && !isActiveUpon) {
                        barPriceEl.innerHTML = `<span style="color: var(--etb-text-primary); font-size: 26px; font-weight: 900;">${updatedPrice} <span style="font-size: 18px; color: var(--etb-text-primary);">${currency}</span></span>`;
                    }
                    const barRouteDur = quickRoot.querySelector('#etb-quick-dynamic-bar-content .etb-route-line strong');
                    if (barRouteDur) {
                        barRouteDur.textContent = `${etbT('By the hour')} (${fmtHours(durationHours)}h)`;
                    }
                    if (bookBtnLabel) {
                        if (isActiveQuote) {
                            bookBtnLabel.textContent = etbT('Request Quote');
                        } else if (isActiveUpon || checkIsUrgent()) {
                            bookBtnLabel.textContent = etbT('Request Availability');
                        } else {
                            bookBtnLabel.textContent = etbT('Book Trip');
                        }
                    }
                    const activeBtn = activeCard.querySelector('.etb-quick-select-btn');
                    if (activeBtn) activeBtn.textContent = etbT('Selected');
                } else {
                    ctx.selectedCar = null;
                    if (bookingBar) bookingBar.classList.remove('is-visible');
                }
            }

            // Maintient le bandeau Upon Request aligné sur la sélection courante.
            syncUponRequestNotice();

            if (typeof updateFleetHeading === 'function') {
                updateFleetHeading();
            }

            return availableCarsCount;
        };
        ctx.recalculateHourlyFleet = recalculateHourlyFleet;


        // ── RAFRAÎCHISSEMENT EN DIRECT DU PRIX TRANSFERT (BASCULE FLUIDE PRIX ⇄ DEVIS) ──
        const refreshLiveTransferPricing = () => {
            // Uniquement si la flotte est affichée et en mode transfert
            if (ctx.isPriceChecker || ctx.currentMode !== 'transfer' || !fleetSection || fleetSection.style.display === 'none') {
                return;
            }

            // Les prix sont toujours visibles : le pied de carte (prix + info +
            // Select) reste affiché quels que soient l'état du formulaire et
            // les coordonnées GPS. Aucun masquage conditionnel ici.
            carCards.forEach(c => {
                const footer = c.querySelector('.etb-quick-card-footer');
                if (!footer) return;
                footer.classList.remove('etb-quick-footer-hidden');
            });

            const fromLat = pickupLatEl ? pickupLatEl.value : '';
            const fromLng = pickupLngEl ? pickupLngEl.value : '';
            const toLat   = dropoffLatEl ? dropoffLatEl.value : '';
            const toLng   = dropoffLngEl ? dropoffLngEl.value : '';

            // Sans coordonnées GPS le calcul serveur n'est pas possible : le
            // pied reste affiché mais aucun calcul n'est lancé.
            if (!fromLat || !fromLng || !toLat || !toLng) {
                return;
            }

            // 1. État de chargement satiné VIP sur les cartes
            carCards.forEach(c => {
                c.style.pointerEvents = 'none';
                const priceBox = c.querySelector('.etb-quick-price-display');
                if (priceBox) {
                    priceBox.style.transition = 'opacity 0.2s ease, filter 0.2s ease';
                    priceBox.style.opacity = '0.35';
                    priceBox.style.filter = 'blur(1px)';
                }
            });

            if (getPriceBtn) {
                getPriceBtn.classList.add('etb-loading-glow');
            }

            const buildLivePricingFormData = (nonce) => {
                const formData = new FormData();
                formData.append('action', 'etb_quick_pricing');
                formData.append('nonce', nonce);
                formData.append('from_lat', fromLat);
                formData.append('from_lng', fromLng);
                formData.append('to_lat', toLat);
                formData.append('to_lng', toLng);
                // Date/heure de prise en charge : nécessaire pour appliquer les
                // règles de majoration Kymark (surge) au bon moment.
                formData.append('pickup_date', quickRoot.querySelector('#etb-quick-date')?.value || '');
                formData.append('pickup_time', quickRoot.querySelector('#etb-quick-time')?.value || '');
                return formData;
            };

            if (typeof ctx.clearError === 'function') ctx.clearError();

            ajaxPost('etb_quick_pricing', buildLivePricingFormData, { timeoutMs: 20000 })
            .then(res => {
                if (getPriceBtn) getPriceBtn.classList.remove('etb-loading-glow');

                // 2. Réactivation des cartes
                carCards.forEach(c => {
                    c.style.pointerEvents = 'auto';
                    const priceBox = c.querySelector('.etb-quick-price-display');
                    if (priceBox) {
                        priceBox.style.opacity = '1';
                        priceBox.style.filter = 'none';
                    }
                });

                if (res && !res.success && res.data && res.data.code === 'rate_limited') {
                    if (typeof ctx.showError === 'function') {
                        ctx.showError(etbT(res.data.message || 'Too many requests. Please wait a moment.'));
                    }
                    updateFleetHeading();
                    return;
                }

                // ═══ BRANCHE KYMARK : tarifs depuis les zones/routes de l'API Kymark ═══
                if (res.success && res.data.dispatcher === 'kymark') {
                    if (!res.data.zone_found) { ctx.triggerCustomQuoteMode(); updateFleetHeading(); return; }
                    // 🔧 Remise en mode tarif normal + masquage du bandeau Long Distance
                    ctx.isQuoteMode = false;
                    if (quoteNoticeEl) quoteNoticeEl.classList.remove('is-visible');
                    let kymarkCount = 0;
                    (res.data.vehicles || []).forEach(item => {
                        if (!item || !item.kymark_vehicle_id) return;
                        const targetCard = quickRoot.querySelector('[data-kymark-vehicle-id="' + String(item.kymark_vehicle_id) + '"]');
                        if (!targetCard) return;
                        const kymarkPrice = Math.round((Number(item.price) || 0) * 100) / 100;
                        const selBtn    = targetCard.querySelector('.etb-quick-select-btn');
                        const isTransferQuoteOnly = targetCard.getAttribute('data-transfer-quote-only') === '1'
                            || targetCard.getAttribute('data-upon-request') === '1';

                        if (isTransferQuoteOnly) {
                            // Véhicule marqué « Upon Request » : le prix Kymark reste indicatif
                            targetCard.dataset.calculatedPrice = kymarkPrice > 0 ? kymarkPrice : 'Custom Quote';
                            targetCard.dataset.isQuote = '0';
                            targetCard.dataset.isUponRequest = '1';
                            renderKymarkPrice(targetCard, item, currency, {
                                uponRequest: true,
                                note: etbT('Indicative info. Select to confirm availability and pricing.')
                            });
                            if (selBtn) selBtn.textContent = etbT('Request Quote');
                        } else if (kymarkPrice > 0) {
                            targetCard.dataset.calculatedPrice = kymarkPrice;
                            targetCard.dataset.isQuote = '0';
                            targetCard.dataset.isUponRequest = '0';
                            // Détail base + majoration, puis total en bas de carte.
                            renderKymarkPrice(targetCard, item, currency);
                            if (selBtn) selBtn.textContent = etbT('Select');
                        } else {
                            // Pas de tarif Kymark pour cette route et non marqué
                            // « Upon Request » → on masque simplement la carte
                            // (triggerCustomQuoteMode() ferait basculer TOUT le widget en devis).
                            return;
                        }
                        targetCard.style.display = 'flex';
                        targetCard.classList.remove('etb-hidden');
                        kymarkCount++;
                    });

                    // Bug fix : tout véhicule non tarifé par l'API reste visible en Custom Quote
                    carCards.forEach(c => {
                        if (c.style.display === 'none') {
                            c.dataset.calculatedPrice = 'Custom Quote';
                            c.dataset.isQuote = '1';
                            c.dataset.isUponRequest = '0';
                            const pb = c.querySelector('.etb-quick-price-display');
                            if (pb) {
                                pb.classList.add('is-upon-request');
                                pb.innerHTML = '<span class="etb-quick-quote-badge">' + etbT('Upon Request') + '</span>';
                            }
                            const db = c.querySelector('.etb-quick-price-detail');
                            if (db) {
                                db.innerHTML = etbT('Select to ask a custom quote');
                                db.style.display = 'block';
                            }
                            const ai = c.querySelector('.etb-quick-all-inclusive');
                            if (ai) ai.style.display = 'none';
                            const sb = c.querySelector('.etb-quick-select-btn');
                            if (sb) sb.textContent = etbT('Request Quote');
                            c.style.display = 'flex';
                            c.classList.remove('selected', 'etb-hidden');
                        }
                    });
                    if (kymarkCount === 0) ctx.triggerCustomQuoteMode();
                    updateFleetHeading();
                    return;
                }

                if (res.success && res.data.pricing_data && res.data.pricing_data.length > 0) {
                    const pricingData = res.data.pricing_data;
                    let availableCarsCount = 0;

                    // A. RÉINITIALISATION DU MODE DEVIS -> RETOUR EN MODE TARIF NORMAL
                    ctx.isQuoteMode = false;
                    if (quoteNoticeEl) quoteNoticeEl.classList.remove('is-visible');

                    pricingData.forEach(item => {
                        if (!item || !item.vehicle_class || !item.vehicle_class.id || !item.prices || item.prices.length === 0) return;
                        const limoUuid = String(item.vehicle_class.id).trim().toLowerCase();
                        let targetCard = document.getElementById('limo-car-' + limoUuid)
                                      || document.getElementById('limo-car-' + item.vehicle_class.id)
                                      || quickRoot.querySelector('[data-limo-class-id="' + limoUuid + '"]');

                        // 💡 SÉCURITÉ : Si on ne trouve pas, on cherche manuellement parmi toutes les cartes
                        if (!targetCard) {
                            const allCards = quickRoot.querySelectorAll('.etb-quick-car-item');
                            for (let c of allCards) {
                                if (c.getAttribute('data-limo-class-id') === limoUuid || c.id === 'limo-car-' + limoUuid) {
                                    targetCard = c;
                                    break;
                                }
                            }
                        }

                        if (targetCard) {
                            const limoPrice = parseFloat(item.prices[0].price).toFixed(2);
                            const priceBox  = targetCard.querySelector('.etb-quick-price-display');
                            const detailBox = targetCard.querySelector('.etb-quick-price-detail');
                            const selBtn    = targetCard.querySelector('.etb-quick-select-btn');
                            const allInclEl = targetCard.querySelector('.etb-quick-all-inclusive');
                            const isTransferQuoteOnly = targetCard.getAttribute('data-transfer-quote-only') === '1'
                                || targetCard.getAttribute('data-upon-request') === '1';

                            if (isTransferQuoteOnly) {
                                targetCard.dataset.calculatedPrice = limoPrice > 0 ? limoPrice : 'Custom Quote';
                                targetCard.dataset.isQuote = '0';
                                targetCard.dataset.isUponRequest = '1';

                                if (priceBox) {
                                    priceBox.classList.add('is-upon-request');
                                    let priceHtml = limoPrice > 0
                                        ? `<span class="etb-quick-price-value"><span class="etb-quick-amount">${limoPrice}</span><span class="etb-quick-currency">${currency}</span></span>`
                                        : '';
                                    priceHtml += ` <span class="etb-quick-quote-badge" style="vertical-align: middle; margin-left: 6px;">${etbT('Upon Request')}</span>`;
                                    priceBox.innerHTML = priceHtml;
                                }
                                if (detailBox) {
                                    detailBox.innerHTML = etbT('Indicative info. Select to confirm availability and pricing.');
                                    detailBox.style.display = 'block';
                                }
                                if (allInclEl) allInclEl.style.display = 'none';
                                if (selBtn) selBtn.textContent = etbT('Request Quote');

                                targetCard.style.display = 'flex';
                                targetCard.classList.remove('etb-hidden');
                                availableCarsCount++;
                            } else if (limoPrice > 0) {
                                targetCard.dataset.calculatedPrice = limoPrice;
                                targetCard.dataset.isQuote = '0';
                                targetCard.dataset.isUponRequest = '0';

                                if (priceBox) {
                                    priceBox.classList.remove('is-upon-request');
                                    priceBox.innerHTML = `<span class="etb-quick-price-value"><span class="etb-quick-amount">${limoPrice}</span><span class="etb-quick-currency">${currency}</span></span> <span class="etb-quick-all-inclusive">${etbT('All inclusive')}</span>`;
                                }
                                if (detailBox) {
                                    detailBox.style.display = 'none';
                                    detailBox.innerHTML = '';
                                }
                                if (selBtn) selBtn.textContent = etbT('Select');
                                if (allInclEl) allInclEl.style.display = 'flex';

                                targetCard.style.display = 'flex';
                                targetCard.classList.remove('etb-hidden');
                                availableCarsCount++;
                            }
                        }
                    });

                    if (availableCarsCount === 0) {
                        // Trajet non chiffrable ➔ Bascule automatique en Devis
                        ctx.triggerCustomQuoteMode();
                    }
                    updateFleetHeading();
                } else {
                    // Hors zone (ex: Nice ➔ Paris) ➔ Bascule automatique en Devis en direct !
                    ctx.triggerCustomQuoteMode();
                    updateFleetHeading();
                }
            })
            .catch(err => {
                console.error('Live pricing error:', err);
                if (getPriceBtn) getPriceBtn.classList.remove('etb-loading-glow');
                carCards.forEach(c => {
                    c.style.pointerEvents = 'auto';
                    const priceBox = c.querySelector('.etb-quick-price-display');
                    if (priceBox) {
                        priceBox.style.opacity = '1';
                        priceBox.style.filter = 'none';
                    }
                });
                if (typeof ctx.showError === 'function') {
                    const msgKey = (err && err.messageKey) ? err.messageKey : 'Unable to calculate price. Please try again.';
                    ctx.showError(etbT(msgKey), { reload: !!(err && err.suggestReload) });
                }
                updateFleetHeading();
            });
        };
        ctx.refreshLiveTransferPricing = refreshLiveTransferPricing;
    });
})(window.etbApp);
