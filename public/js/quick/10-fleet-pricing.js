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
        const { etbT, renderKymarkPrice } = etbApp.utils;
        const {
            quickRoot, durationSelect, getPriceBtn, fleetSection, hourlyFormComplete, carCards,
            bookingBar, selectedTotEl, quoteNoticeEl, bookBtnLabel, urgentNoticeEl,
            uponRequestNoticeEl, updateFleetHeading, checkIsUrgent, currency, pickupLatEl,
            pickupLngEl, dropoffLatEl, dropoffLngEl
        } = ctx;

       // Fonction utilitaire pour dévoiler la flotte et évaluer le bandeau urgent
        const showFleetSection = () => {
            if (fleetSection) {
                fleetSection.style.display = 'block';
                // Le scroll vers le haut de la flotte est retiré :
                // quand un véhicule est sélectionné, l'écran doit scroller vers le bas
                // (barre de confirmation), pas vers la flotte.
            }

            // Évaluation immédiate dès l'affichage des prix
            if (urgentNoticeEl) {
                urgentNoticeEl.style.display = checkIsUrgent() ? 'block' : 'none';
            }
            // On s'assure que le bandeau Upon Request est masqué au départ
            if (uponRequestNoticeEl) {
                uponRequestNoticeEl.style.display = 'none';
            }
        };
        ctx.showFleetSection = showFleetSection;


        // Fonction de recalcul instantané des tarifs horaires
        const recalculateHourlyFleet = () => {
            // Désactivation formelle du mode devis pour le mode horaire
            ctx.isQuoteMode = false;
            if (quoteNoticeEl) quoteNoticeEl.classList.remove('is-visible');

            const durationHours = parseFloat(durationSelect ? durationSelect.value : 4);
            let availableCarsCount = 0;

            carCards.forEach(card => {
                const minHours    = parseFloat(card.getAttribute('data-min-hours')) || 4;
                const hourlyRate  = parseFloat(card.getAttribute('data-hourly-rate')) || 0;
                const pack10h     = parseFloat(card.getAttribute('data-pack-10h')) || 0;
                const supHourRate = parseFloat(card.getAttribute('data-sup-hour-rate')) || 0;
                const kmPerHour   = parseFloat(card.getAttribute('data-km-ph')) || 35;
                const kmSupRate   = parseFloat(card.getAttribute('data-km-sup-rate')) || 0;

                // Détection du mode "Upon Request"
                const isQuoteOnly          = card.getAttribute('data-hourly-quote-only') === '1';
                const isForcedUponRequest  = card.getAttribute('data-upon-request') === '1';

                // On affiche TOUJOURS le véhicule
                card.style.display = 'flex';
                card.classList.remove('etb-hidden');

                // Calcul de la durée effective (minimum package)
                const effectiveDuration = Math.max(durationHours, minHours);
                let minimumNoticeHtml = '';

                if (durationHours < minHours) {
                    minimumNoticeHtml = `<div style="font-size: 11px; color: var(--etb-brand-ink, #fbac18); font-weight: 700; margin-bottom: 4px;">${etbT('Minimum package %s hours').replace('%s', minHours)}</div>`;
                }

                let calculatedPrice = 0;
                let priceDetailHtml = minimumNoticeHtml;

                // 1. Calcul du prix
                if (effectiveDuration < 10) {
                    calculatedPrice = hourlyRate > 0 ? Math.round(effectiveDuration * hourlyRate) : pack10h;
                    if (hourlyRate > 0) {
                        priceDetailHtml += `${etbT('Price for %s hours').replace('%s', effectiveDuration)} </br> <strong>${hourlyRate} ${currency}</strong> ${etbT('per hour')}`;
                    }
                } else if (effectiveDuration === 10) {
                    calculatedPrice = pack10h > 0 ? pack10h : Math.round(effectiveDuration * hourlyRate);
                    const hourlyEquivalent = pack10h > 0 ? Math.round(pack10h / 10) : hourlyRate;
                    priceDetailHtml += `${etbT('Price for %s hours').replace('%s', 10)} <br> <span style="white-space: nowrap"><strong>${hourlyEquivalent} ${currency}</strong> ${etbT('per hour')}</span>`;
                } else {
                    const extraHours = effectiveDuration - 10;
                    const basePack   = pack10h > 0 ? pack10h : Math.round(10 * hourlyRate);
                    calculatedPrice  = Math.round(basePack + (extraHours * supHourRate));
                    if (pack10h > 0 && supHourRate > 0) {
                        priceDetailHtml += `${etbT('10h Package')} + ${extraHours} ${etbT('extra hour(s)')} <br> <span style="white-space: nowrap"><strong>${supHourRate} ${currency}</strong> ${etbT('per extra hour')}</span>`;
                    }
                }

                // 2. Quota kilométrique
                const totalKm = Math.round(effectiveDuration * kmPerHour);
                const kmInfoEl = card.querySelector('.etb-quick-km-info');
                if (kmInfoEl) {
                    let kmText = etbT('%s km included | %s km per H').replace('%s', totalKm).replace('%s', kmPerHour);
                    if (kmSupRate > 0) {
                        kmText += ` (${kmSupRate.toFixed(2)} ${etbT('€/km sup.')})`;
                    }
                    kmInfoEl.textContent = kmText;
                    kmInfoEl.classList.add('is-visible');
                }

                // 3. Affichage conditionnel (Normal vs Upon Request)
                const priceBox = card.querySelector('.etb-quick-price-display');
                const detailEl = card.querySelector('.etb-quick-price-detail');
                const selBtn = card.querySelector('.etb-quick-select-btn');
                const allIncl = card.querySelector('.etb-quick-all-inclusive');

                // Pied de carte "by the hour" : 3 colonnes | Prix € | All inclusive + détails | Select |
                const footer      = card.querySelector('.etb-quick-card-footer');
                const priceBoxEl  = card.querySelector('.etb-quick-price-box');

                // Détermine si le formulaire horaire est complet (date + heure renseignées)
                // Seul un formulaire complet autorise l'affichage du prix et la sélection de véhicule.
                const hourlyReady = hourlyFormComplete();

                if (isQuoteOnly) {
                    // --- MODE UPON REQUEST (Prix visible + Demande de validation) ---
                    if (hourlyReady) card.dataset.calculatedPrice = calculatedPrice > 0 ? calculatedPrice : 'Custom Quote';
                    else delete card.dataset.calculatedPrice; // pas de sélection tant que les champs ne sont pas remplis
                    card.dataset.isQuote = '0';       // On n'est PAS un Custom Quote
                    card.dataset.isUponRequest = '1'; // NOUVEAU FLAG

                    if (priceBox) {
                        let priceHtml = '';
                        if (calculatedPrice > 0) {
                            priceHtml = `<span class="etb-quick-price-value"><span class="etb-quick-amount">${calculatedPrice}</span><span class="etb-quick-currency">${currency}</span></span>`;
                        }
                        priceHtml += ` <span class="etb-quick-quote-badge" style="vertical-align: middle;">${etbT('Upon Request')}</span>`;
                        priceBox.innerHTML = priceHtml;
                    }

                    if (detailEl) {
                        // 💡 CORRECTION : On garde le message "Minimum package" et on ajoute l'info Upon Request
                        detailEl.innerHTML = minimumNoticeHtml + etbT('Indicative info. Select to confirm availability and pricing.');
                        detailEl.style.display = 'block';
                    }

                    if (selBtn) selBtn.textContent = etbT('Request Quote');
                    if (allIncl) allIncl.style.display = 'none';
                } else {
                    // --- MODE NORMAL ---
                    if (hourlyReady) card.dataset.calculatedPrice = calculatedPrice;
                    else delete card.dataset.calculatedPrice; // pas de sélection tant que les champs ne sont pas remplis
                    card.dataset.isQuote = '0';

                    if (priceBox) {
                        priceBox.classList.remove('is-upon-request');
                        priceBox.innerHTML = '<span class="etb-quick-price-value"><span class="etb-quick-amount">' + calculatedPrice + '</span><span class="etb-quick-currency">' + currency + '</span></span><span class="etb-quick-hourly-allinclusive">' + etbT('All inclusive') + '</span>';
                    }

                    if (detailEl) {
                        if (priceDetailHtml) {
                            detailEl.innerHTML = priceDetailHtml;
                            detailEl.style.display = 'block';
                            detailEl.style.width = '100%';
                        } else {
                            detailEl.style.display = 'none';
                        }
                    }

                    if (selBtn) selBtn.textContent = etbT('Select');
                    if (allIncl) allIncl.style.display = 'none';

                    if (footer) footer.classList.add('etb-quick-card-footer--hourly');
                    // En mode horaire, il n'y a pas de majoration surge : on retire la classe
                    // pour éviter qu'une carte ne la conserve d'un calcul précédent (mode transfer)
                    if (footer) footer.classList.remove('etb-quick-card-footer--surged');
                    // Sorte le bloc détail du price-box pour en faire une colonne indépendante
                    if (detailEl && priceBoxEl && detailEl.parentNode === priceBoxEl && selBtn) {
                        try { footer.insertBefore(detailEl, selBtn); } catch (e) {}
                    }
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
                if (activeCard && activeCard.style.display !== 'none') {
                    const updatedPrice = activeCard.dataset.calculatedPrice || '0';
                    ctx.selectedCar.price   = updatedPrice;
                    ctx.selectedCar.isQuote = false;
                    if (selectedTotEl) selectedTotEl.textContent = updatedPrice + ' ' + currency;
                    if (bookBtnLabel) bookBtnLabel.textContent = etbT('Book this Trip');
                    const activeBtn = activeCard.querySelector('.etb-quick-select-btn');
                    if (activeBtn) activeBtn.textContent = etbT('✓ Selected');
                } else {
                    ctx.selectedCar = null;
                    if (bookingBar) bookingBar.classList.remove('is-visible');
                }
            }

            return availableCarsCount;
        };
        ctx.recalculateHourlyFleet = recalculateHourlyFleet;


        // ── RAFRAÎCHISSEMENT EN DIRECT DU PRIX TRANSFERT (BASCULE FLUIDE PRIX ⇄ DEVIS) ──
        const refreshLiveTransferPricing = () => {
            // Uniquement si la flotte est affichée et en mode transfert
            if (ctx.currentMode !== 'transfer' || !fleetSection || fleetSection.style.display === 'none') {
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

            const formData = new FormData();
            formData.append('action', 'etb_quick_pricing');
            formData.append('nonce', etbAjax.nonce);
            formData.append('from_lat', fromLat);
            formData.append('from_lng', fromLng);
            formData.append('to_lat', toLat);
            formData.append('to_lng', toLng);
            // Date/heure de prise en charge : nécessaire pour appliquer les
            // règles de majoration Kymark (surge) au bon moment.
            formData.append('pickup_date', document.querySelector('#etb-quick-date')?.value || '');
            formData.append('pickup_time', document.querySelector('#etb-quick-time')?.value || '');

            fetch(etbAjax.ajax_url, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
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
                        const isTransferQuoteOnly = targetCard.getAttribute('data-transfer-quote-only') === '1';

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

                            if (limoPrice > 0) {
                                targetCard.dataset.calculatedPrice = limoPrice;
                                targetCard.dataset.isQuote = '0';

                                if (priceBox) {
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
            .catch(() => {
                if (getPriceBtn) getPriceBtn.classList.remove('etb-loading-glow');
                carCards.forEach(c => {
                    c.style.pointerEvents = 'auto';
                    const priceBox = c.querySelector('.etb-quick-price-display');
                    if (priceBox) {
                        priceBox.classList.add('is-upon-request');
                        priceBox.style.opacity = '1';
                        priceBox.style.filter = 'none';
                    }
                });
                ctx.triggerCustomQuoteMode();
                updateFleetHeading();
            });
        };
        ctx.refreshLiveTransferPricing = refreshLiveTransferPricing;
    });
})(window.etbApp);
