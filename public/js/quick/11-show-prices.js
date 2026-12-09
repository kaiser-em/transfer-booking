/**
 * Elite Transfer Booking — Widget de réservation rapide : mode devis et bouton « Show Prices »
 *
 * Mode devis sur mesure, requête de tarification au clic sur « Show Prices » et affichage des erreurs.
 *
 * Extrait de booking-widget.js (initQuickWidget, lignes 1868-2246 de la version monolithique).
 * Contexte partagé : voir quick/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.quick.register('show-prices', function (ctx) {
        const { etbT, renderKymarkPrice, ajaxPost } = etbApp.utils;
        const {
            quickRoot, pickupInput, dropoffInput, dateInput, timeInput, getPriceBtn, errorNotice,
            carCards, quoteNoticeEl, whatsappBtn, updateFleetHeading, isDateTimeInPast, currency,
            pickupLatEl, pickupLngEl, dropoffLatEl, dropoffLngEl, showFleetSection,
            recalculateHourlyFleet
        } = ctx;

        // Fonction d'activation du mode Devis Sur Mesure (Custom Quote)
        const triggerCustomQuoteMode = () => {
            ctx.isQuoteMode = true;
            if (errorNotice) errorNotice.style.display = 'none';

            // 1. Afficher le bandeau d'information VIP
            if (quoteNoticeEl) {
                quoteNoticeEl.innerHTML = '<span class="dashicons dashicons-info-outline"></span> <div><strong>' + etbT('Custom Itinerary / Long Distance:') + '</strong> ' + etbT('This specific route requires a personalized quotation from our dispatch team. Please select your preferred vehicle below to submit a quote request.') + '</div>';
                quoteNoticeEl.classList.add('is-visible');
            }

            // 2. Afficher toutes les cartes avec le badge Custom Quote et bouton Request Quote
            carCards.forEach(function(c) {
                c.dataset.calculatedPrice = 'Custom Quote';
                c.dataset.isQuote = '1';

                var priceBox = c.querySelector('.etb-quick-price-display');
                if (priceBox) {
                    priceBox.innerHTML = '<span class="etb-quick-quote-badge">' + etbT('Upon Request') + '</span>';
                }

                var detailBox = c.querySelector('.etb-quick-price-detail');
                if (detailBox) {
                    detailBox.innerHTML = etbT('Select to ask a custom quote');
                    detailBox.style.display = 'block';
                }

                // Masquage de la mention "All inclusive" pour les véhicules sur devis
                var allIncl = c.querySelector('.etb-quick-all-inclusive');
                if (allIncl) {
                    allIncl.style.display = 'none';
                }


                var selBtn = c.querySelector('.etb-quick-select-btn');
                if (selBtn) {
                    selBtn.textContent = etbT('Request Quote');
                }

                c.style.display = 'flex';
                c.classList.remove('selected', 'etb-hidden');
            });

            showFleetSection();
        };
        ctx.triggerCustomQuoteMode = triggerCustomQuoteMode;


        // 3. Clic sur "Show Prices"
        if (getPriceBtn) {
            getPriceBtn.addEventListener('click', function (e) {
                e.preventDefault();
                if (ctx.autoPriceBlocked) return;
                if (errorNotice) errorNotice.style.display = 'none';

                // Disparition progressive de la bordure animée de l'état initial
                const glassBar = quickRoot.querySelector('.etb-quick-glass-bar');
                if (glassBar) {
                    glassBar.classList.remove('etb-initial-border');
                }

                const pickupVal  = pickupInput ? pickupInput.value.trim() : '';
                const dropoffVal = dropoffInput ? dropoffInput.value.trim() : '';
                const dateVal    = dateInput ? dateInput.value.trim() : '';
                const timeVal    = timeInput ? timeInput.value.trim() : '';

                if (!pickupVal) return showError(etbT('Please enter a pickup location.'));
                if (ctx.currentMode === 'transfer' && !dropoffVal) return showError(etbT('Please enter a drop-off location.'));
                if (!dateVal) return showError(etbT('Please select a date.'));

                // Bloquer si le sélecteur d'heure est ouvert mais incomplet : l'heure ET la minute sont requises
                const timePopupEl = quickRoot.querySelector('#etb-quick-time-popup');
                if (timePopupEl && timePopupEl.classList.contains('is-open')) {
                    const hasAmpm   = !!timePopupEl.querySelector('.etb-ampm-btn.active');
                    const hasHour   = !!timePopupEl.querySelector('.etb-hour-opt.active');
                    const hasMinute = !!timePopupEl.querySelector('.etb-minute-opt.active');
                    if (!hasAmpm || !hasHour || !hasMinute) {
                        return showError(etbT('Please select both hour and minute.'));
                    }
                }

                if (!timeVal || timeVal === '-- : --') {
                    if (ctx.timeDismissedIncomplete) {
                        ctx.timeDismissedIncomplete = false;
                        return showError(etbT('Please select both hour and minute.'));
                    }
                    return showError(etbT('Please select a pickup time.'));
                }
                if (isDateTimeInPast(dateVal, timeVal)) {
                    return showError(etbT('The pickup time cannot be in the past. Please select a future time.'));
                }

                // ─────────────────────────────────────────────────────────────
                // MODE 1 : LOCATION À L'HEURE (By the hour)
                // Calcul local direct et instantané (Toute la France couverte)
                // ─────────────────────────────────────────────────────────────
                if (ctx.currentMode === 'hourly') {
                    ctx.isQuoteMode = false;
                    if (quoteNoticeEl) quoteNoticeEl.classList.remove('is-visible');

                    const count = recalculateHourlyFleet();
                    updateFleetHeading();
                    if (count > 0) {
                        showFleetSection();
                    } else {
                        showError(etbT('No vehicles available for this duration (minimum hours not met).'));
                    }
                    return;
                }

                // ─────────────────────────────────────────────────────────────
                // MODE 2 : TRANSFERT POINT A -> B (One way) - API LimoExpress
                // ─────────────────────────────────────────────────────────────
                const fromLat = pickupLatEl ? pickupLatEl.value : '';
                const fromLng = pickupLngEl ? pickupLngEl.value : '';
                const toLat   = dropoffLatEl ? dropoffLatEl.value : '';
                const toLng   = dropoffLngEl ? dropoffLngEl.value : '';

                if (!fromLat || !fromLng || !toLat || !toLng) {
                    return showError(etbT('Please select exact addresses from the suggested list to calculate the route.'));
                }

                const originalBtnText = getPriceBtn.innerHTML;
                getPriceBtn.disabled = true;
                getPriceBtn.classList.add('etb-loading-glow'); // Active le faisceau lumineux tournant
                getPriceBtn.innerHTML = '<span>' + etbT('Calculating...') + '</span>';

                const buildPricingFormData = function (nonce) {
                    const formData = new FormData();
                    formData.append('action', 'etb_quick_pricing');
                    formData.append('nonce', nonce);
                    formData.append('from_lat', fromLat);
                    formData.append('from_lng', fromLng);
                    formData.append('to_lat', toLat);
                    formData.append('to_lng', toLng);
                    // Date/heure de prise en charge : nécessaire pour appliquer les
                    // règles de majoration Kymark (surge) au bon moment.
                    formData.append('pickup_date', (dateInput && dateInput.value) || '');
                    formData.append('pickup_time', (timeInput && timeInput.value) || '');
                    return formData;
                };

                ajaxPost('etb_quick_pricing', buildPricingFormData, { timeoutMs: 20000 })
                .then(res => {
                    getPriceBtn.disabled = false;
                    getPriceBtn.classList.remove('etb-loading-glow'); // Éteint le faisceau
                    getPriceBtn.innerHTML = originalBtnText;

                    // ═══ BRANCHE KYMARK : tarifs depuis les zones/routes de l'API Kymark ═══
                    if (!res || !res.success) {
                        const errMsg = (res && res.data && res.data.message) ? res.data.message : etbT('Unable to calculate price. Please try again.');
                        showError(errMsg);
                        updateFleetHeading();
                        return;
                    }

                    if (res.success && res.data.dispatcher === 'kymark') {
                        if (!res.data.zone_found) { triggerCustomQuoteMode(); updateFleetHeading(); return; }
                        var kymarkCount = 0;

                        // 1. On cache toutes les cartes et on nettoie
                        carCards.forEach(c => {
                            c.style.display = 'none';
                            c.classList.remove('selected');
                            var kmInfo = c.querySelector('.etb-quick-km-info');
                            if (kmInfo) {
                                kmInfo.textContent = '';
                                kmInfo.classList.remove('is-visible');
                            }
                        });

                        // 2. Boucle sur les véhicules Kymark tarifés
                        (res.data.vehicles || []).forEach(item => {
                            if (!item || !item.kymark_vehicle_id) return;
                            var targetCard = quickRoot.querySelector('[data-kymark-vehicle-id="' + String(item.kymark_vehicle_id) + '"]');
                            if (!targetCard) return;
                            var kymarkPrice = Math.round((Number(item.price) || 0) * 100) / 100;
                            var selBtn    = targetCard.querySelector('.etb-quick-select-btn');
                            var isTransferQuoteOnly = targetCard.getAttribute('data-transfer-quote-only') === '1'
                                || targetCard.getAttribute('data-upon-request') === '1';

                            if (isTransferQuoteOnly) {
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
                                // Pas de tarif Kymark et non marqué « Upon Request »
                                // → on masque la carte (elle est déjà cachée plus haut),
                                // sans basculer tout le widget en mode devis.
                                return;
                            }
                            targetCard.style.display = 'flex';
                            targetCard.classList.remove('selected', 'etb-hidden');
                            kymarkCount++;
                        });

                        // Bug fix : tout véhicule non tarifé par l'API reste visible en Custom Quote
                        carCards.forEach(function(c) {
                            if (c.style.display === 'none') {
                                c.dataset.calculatedPrice = 'Custom Quote';
                                c.dataset.isQuote = '1';
                                c.dataset.isUponRequest = '0';
                                var pb = c.querySelector('.etb-quick-price-display');
                                if (pb) {
                                    pb.classList.add('is-upon-request');
                                    pb.innerHTML = '<span class="etb-quick-quote-badge">' + etbT('Upon Request') + '</span>';
                                }
                                var db = c.querySelector('.etb-quick-price-detail');
                                if (db) {
                                    db.innerHTML = etbT('Select to ask a custom quote');
                                    db.style.display = 'block';
                                }
                                var ai = c.querySelector('.etb-quick-all-inclusive');
                                if (ai) ai.style.display = 'none';
                                var sb = c.querySelector('.etb-quick-select-btn');
                                if (sb) sb.textContent = etbT('Request Quote');
                                c.style.display = 'flex';
                                c.classList.remove('selected', 'etb-hidden');
                            }
                        });

                        if (kymarkCount > 0) {
                            ctx.isQuoteMode = false;
                            if (quoteNoticeEl) quoteNoticeEl.classList.remove('is-visible');
                            if (whatsappBtn) whatsappBtn.classList.remove('is-visible');
                            showFleetSection();
                        } else {
                            triggerCustomQuoteMode();
                        }
                        // Restaurer la sélection du véhicule si sa carte est toujours affichée
                        if (ctx.selectedCar && ctx.selectedCar.id) {
                            const activeCard = quickRoot.querySelector(`.etb-quick-car-item[data-id="${ctx.selectedCar.id}"]`);
                            if (activeCard && activeCard.style.display !== 'none') {
                                activeCard.classList.add('selected');
                                const activeBtn = activeCard.querySelector('.etb-quick-select-btn');
                                if (activeBtn) activeBtn.textContent = etbT('Selected');
                            } else {
                                ctx.selectedCar = null;
                            }
                        }
                        if (ctx.syncUponRequestNotice) ctx.syncUponRequestNotice();
                        updateFleetHeading();
                        return;
                    }

                    if (res.success && res.data.pricing_data && res.data.pricing_data.length > 0) {
                        var pricingData = res.data.pricing_data;
                        var availableCarsCount = 0;

                        // 1. On cache toutes les cartes et on nettoie
                        carCards.forEach(c => {
                            c.style.display = 'none';
                            c.classList.remove('selected');
                            var km = c.querySelector('.etb-quick-km-info');
                            if (km) {
                                km.textContent = '';
                                km.classList.remove('is-visible');
                            }
                        });

                        // 2. On boucle sur les résultats de LimoExpress (LA BOUCLE MANQUANTE)
                        pricingData.forEach(item => {
                            if (!item || !item.vehicle_class || !item.vehicle_class.id || !item.prices || item.prices.length === 0) return;

                            // 💡 REPÈRE B : Détection sécurisée de la carte
                            var limoUuid = String(item.vehicle_class.id).trim().toLowerCase();
                            var targetCard = document.getElementById('limo-car-' + limoUuid)
                                          || document.getElementById('limo-car-' + item.vehicle_class.id)
                                          || quickRoot.querySelector('[data-limo-class-id="' + limoUuid + '"]');

                            // Sécurité si l'ID est introuvable par les sélecteurs classiques
                            if (!targetCard) {
                                var allCards = quickRoot.querySelectorAll('.etb-quick-car-item');
                                for (var c of allCards) {
                                    if (c.getAttribute('data-limo-class-id') === limoUuid || c.id === 'limo-car-' + limoUuid) {
                                        targetCard = c;
                                        break;
                                    }
                                }
                            }

                            if (targetCard) {
                                var limoPrice = parseFloat(item.prices[0].price).toFixed(2);
                                var allInclEl = targetCard.querySelector('.etb-quick-all-inclusive');
                                var selBtn    = targetCard.querySelector('.etb-quick-select-btn');

                                // Vérification du forçage Upon Request
                                var isTransferQuoteOnly = targetCard.getAttribute('data-transfer-quote-only') === '1'
                                || targetCard.getAttribute('data-upon-request') === '1';

                                if (isTransferQuoteOnly) {
                                    // --- MODE UPON REQUEST ---
                                    targetCard.dataset.calculatedPrice = limoPrice > 0 ? limoPrice : 'Custom Quote';
                                    targetCard.dataset.isQuote = '0';
                                    targetCard.dataset.isUponRequest = '1';

                                    var priceBox = targetCard.querySelector('.etb-quick-price-display');
                                    if (priceBox) {
                                        priceBox.classList.add('is-upon-request');
                                        var priceHtml = '';
                                        if (limoPrice > 0) {
                                            priceHtml = '<span class="etb-quick-price-value"><span class="etb-quick-amount">' + limoPrice + '</span><span class="etb-quick-currency">' + currency + '</span></span>';
                                        }
                                        priceHtml += ' <span class="etb-quick-quote-badge" style="vertical-align: middle; margin-left: 6px;">' + etbT('Upon Request') + '</span>';
                                        priceBox.innerHTML = priceHtml;
                                    }

                                    var priceDetailEl = targetCard.querySelector('.etb-quick-price-detail');
                                    if (priceDetailEl) {
                                        priceDetailEl.innerHTML = etbT('Indicative info. Select to confirm availability and pricing.');
                                        priceDetailEl.style.display = 'block';
                                    }

                                    if (allInclEl) allInclEl.style.display = 'none';
                                    if (selBtn) selBtn.textContent = etbT('Request Quote');

                                } else if (limoPrice <= 0) {
                                    // --- CUSTOM QUOTE (Hors zone) ---
                                    targetCard.dataset.calculatedPrice = 'Custom Quote';
                                    targetCard.dataset.isQuote = '1';
                                    targetCard.dataset.isUponRequest = '0';

                                    var priceBox = targetCard.querySelector('.etb-quick-price-display');
                                    if (priceBox) {
                                        priceBox.classList.add('is-upon-request');
                                        priceBox.innerHTML = '<span class="etb-quick-quote-badge">' + etbT('Upon Request') + '</span>';
                                    }
                                    var priceDetailEl = targetCard.querySelector('.etb-quick-price-detail');
                                    if (priceDetailEl) {
                                        priceDetailEl.innerHTML = etbT('Select to ask a custom quote');
                                        priceDetailEl.style.display = 'block';
                                    }
                                    if (allInclEl) allInclEl.style.display = 'none';
                                    if (selBtn) selBtn.textContent = etbT('Request Quote');

                                } else {
                                    // --- NORMAL PRICE ---
                                    targetCard.dataset.calculatedPrice = limoPrice;
                                    targetCard.dataset.isQuote = '0';
                                    targetCard.dataset.isUponRequest = '0';

                                    var priceBox = targetCard.querySelector('.etb-quick-price-display');
                                    if (priceBox) {
                                        priceBox.classList.remove('is-upon-request');
                                        priceBox.innerHTML = '<span class="etb-quick-price-value"><span class="etb-quick-amount">' + limoPrice + '</span><span class="etb-quick-currency">' + currency + '</span></span> <span class="etb-quick-all-inclusive">' + etbT('All inclusive') + '</span>';
                                    }
                                    var priceDetailEl = targetCard.querySelector('.etb-quick-price-detail');
                                    if (priceDetailEl) {
                                        priceDetailEl.style.display = 'none';
                                        priceDetailEl.innerHTML = '';
                                    }
                                    if (selBtn) selBtn.textContent = etbT('Select');
                                    if (allInclEl) allInclEl.style.display = 'flex';
                                }

                                targetCard.style.display = 'flex';
                                targetCard.classList.remove('selected', 'etb-hidden');
                                availableCarsCount++;
                            }
                        });

                        // Bug fix : tout véhicule non tarifé par l'API reste visible en Custom Quote
                        carCards.forEach(function(c) {
                            if (c.style.display === 'none') {
                                c.dataset.calculatedPrice = 'Custom Quote';
                                c.dataset.isQuote = '1';
                                c.dataset.isUponRequest = '0';
                                var pb = c.querySelector('.etb-quick-price-display');
                                if (pb) {
                                    pb.classList.add('is-upon-request');
                                    pb.innerHTML = '<span class="etb-quick-quote-badge">' + etbT('Upon Request') + '</span>';
                                }
                                var db = c.querySelector('.etb-quick-price-detail');
                                if (db) {
                                    db.innerHTML = etbT('Select to ask a custom quote');
                                    db.style.display = 'block';
                                }
                                var ai = c.querySelector('.etb-quick-all-inclusive');
                                if (ai) ai.style.display = 'none';
                                var sb = c.querySelector('.etb-quick-select-btn');
                                if (sb) sb.textContent = etbT('Request Quote');
                                c.style.display = 'flex';
                                c.classList.remove('selected', 'etb-hidden');
                            }
                        });

                        if (availableCarsCount > 0) {
                            ctx.isQuoteMode = false;
                            if (quoteNoticeEl) quoteNoticeEl.classList.remove('is-visible');
                            if (whatsappBtn) whatsappBtn.classList.remove('is-visible');
                            showFleetSection();
                        } else {
                            triggerCustomQuoteMode();
                        }
                    } else {
                        // Trajet simple hors zone -> Custom Quote
                        triggerCustomQuoteMode();
                    }
                    // Restaurer la sélection du véhicule si sa carte est toujours affichée
                    if (!ctx.isQuoteMode && ctx.selectedCar && ctx.selectedCar.id) {
                        const activeCard = quickRoot.querySelector(`.etb-quick-car-item[data-id="${ctx.selectedCar.id}"]`);
                        if (activeCard && activeCard.style.display !== 'none') {
                            activeCard.classList.add('selected');
                            const activeBtn = activeCard.querySelector('.etb-quick-select-btn');
                            if (activeBtn) activeBtn.textContent = etbT('Selected');
                        } else {
                            ctx.selectedCar = null;
                        }
                    }
                    if (ctx.syncUponRequestNotice) ctx.syncUponRequestNotice();
                    updateFleetHeading();
                })
                .catch(err => {
                    console.error('Pricing error:', err);
                    getPriceBtn.disabled = false;
                    getPriceBtn.classList.remove('etb-loading-glow'); // Éteint le faisceau
                    getPriceBtn.innerHTML = originalBtnText;
                    const msgKey = (err && err.messageKey) ? err.messageKey : 'Unable to calculate price. Please try again.';
                    showError(etbT(msgKey), { reload: !!(err && err.suggestReload) });
                    updateFleetHeading();
                });
            });
        }

        const clearError = () => {
            if (errorNotice) {
                errorNotice.style.display = 'none';
                errorNotice.innerHTML = '';
            }
        };
        ctx.clearError = clearError;

        const showError = (msg, opts) => {
            if (!errorNotice) return;
            errorNotice.innerHTML = '';

            const textSpan = document.createElement('span');
            textSpan.className = 'etb-quick-error-text';
            textSpan.textContent = '⚠ ' + msg;
            errorNotice.appendChild(textSpan);

            if (opts && opts.reload) {
                const reloadBtn = document.createElement('button');
                reloadBtn.type = 'button';
                reloadBtn.className = 'etb-quick-error-action';
                reloadBtn.textContent = etbT('Reload page');
                reloadBtn.addEventListener('click', function () {
                    if (!ctx.isPriceChecker && typeof ctx.saveFormState === 'function') {
                        ctx.saveFormState();
                    }
                    window.location.reload();
                });
                errorNotice.appendChild(reloadBtn);
            }

            errorNotice.style.display = 'flex';
            // Remonte automatiquement et en douceur la fenêtre vers le message d'erreur
            errorNotice.scrollIntoView({ behavior: 'smooth', block: 'center' });
        };
        ctx.showError = showError;
    });
})(window.etbApp);
