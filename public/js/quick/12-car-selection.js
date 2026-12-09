/**
 * Elite Transfer Booking — Widget de réservation rapide : sélection d'un véhicule
 *
 * Liens WhatsApp / e-mail dynamiques et sélection d'une carte véhicule (mise à jour de la barre de réservation).
 *
 * Extrait de booking-widget.js (initQuickWidget, lignes 2251-2561 de la version monolithique).
 * Contexte partagé : voir quick/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.quick.register('car-selection', function (ctx) {
        const { escapeHtml, etbT } = etbApp.utils;
        const {
            quickRoot, pickupInput, dropoffInput, durationSelect, dateInput, timeInput, carCards,
            bookingBar, whatsappBtn, bookBtnLabel, urgentNoticeEl, uponRequestNoticeEl,
            bridgeTripWrap, bridgeTripLabel, checkIsUrgent, currency
        } = ctx;

        // ── GÉNÉRATION DYNAMIQUE DES LIENS WHATSAPP ET EMAIL ──
                // ── GÉNÉRATION DYNAMIQUE DES LIENS WHATSAPP ET EMAIL ──
        const updateInquiryLinks = () => {
            const waPhone   = (typeof etbAjax !== 'undefined' && etbAjax.company_whatsapp) ? etbAjax.company_whatsapp : '';
            const adminMail = (typeof etbAjax !== 'undefined' && etbAjax.admin_email) ? etbAjax.admin_email : '';
            const emailInquiryBtn = quickRoot.querySelector('#etb-quick-email-btn');

            let message = '';
            let emailMessage = ''; // <-- AJOUT INDISPENSABLE ICI
                        // Fonction de formatage de date (ex: 2026-10-23 -> 23 Oct 2026)
            const formatDateToText = (dateStr) => {
                if (!dateStr) return '—';
                const parts = dateStr.split('-');
                if (parts.length !== 3) return dateStr;
                const months = (typeof etbI18n !== 'undefined' && etbI18n.lang === 'fr')
                    ? ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc']
                    : ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                const mIdx = parseInt(parts[1], 10) - 1;
                return `${parseInt(parts[2], 10)} ${months[mIdx]} ${parts[0]}`;
            };
            const waveEmoji = String.fromCodePoint(0x1F44B);

            if (ctx.selectedCar) {
                // Message pour le véhicule actuellement sélectionné
                const pVal      = pickupInput ? pickupInput.value.trim() : '—';
                const isHourly  = (ctx.currentMode === 'hourly');
                const dVal      = isHourly ? `${etbT('By the hour')} (${durationSelect ? durationSelect.value : 4}h)` : (dropoffInput ? dropoffInput.value.trim() : '—');
                const rawDate   = dateInput ? dateInput.value.trim() : '';
                const tmVal     = timeInput ? timeInput.value.trim() : '';
                const rateText  = ctx.selectedCar.isQuote ? etbT('Custom Quote') : `${ctx.selectedCar.price} ${currency}`;

                // --- DÉTECTION DE L'URGENCE POUR LE MESSAGE ---
                const isUrgent     = checkIsUrgent();
                const paxText      = ctx.selectedCar.maxPax ? ` ${ctx.selectedCar.maxPax} pax` : '';

                // 1. Préfixe WhatsApp (Gras natif avec astérisques)
                const urgentPrefixWa = isUrgent ? '*' + etbT('🔴 Urgent Booking 🔴') + '*\n\n' : '';
                // 2. Préfixe Email (Caractères Unicode Gras car mailto ne gère pas le HTML)
                const urgentPrefixMail = isUrgent
                    ? ((typeof etbI18n !== 'undefined' && etbI18n.lang === 'fr') ? '🔴 RÉSERVATION URGENTE 🔴\n\n' : '🔴 𝗨𝗥𝗚𝗘𝗡𝗧 𝗕𝗢𝗢𝗞𝗜𝗡𝗚 🔴\n\n')
                    : '';

                // On prépare le corps du message commun
                const formattedDate = formatDateToText(rawDate);

                // 💡 NOUVEAU : Calcul du tarif horaire pour le mode By the hour
                let perHourHtml = '';
                if (isHourly && !ctx.selectedCar.isQuote && parseFloat(ctx.selectedCar.price) > 0) {
                    const durationNum = parseFloat(durationSelect ? durationSelect.value : 4);
                    if (durationNum > 0) {
                        const perHourRate = (parseFloat(ctx.selectedCar.price) / durationNum).toFixed(2);
                        perHourHtml = `• ${etbT('Per Hour')}: ${perHourRate} ${currency}\n`;
                    }
                }

                const baseMessage = etbT('Hello team %s,').replace('%s', waveEmoji) + '\n\n'
                    + etbT('I would like to inquire about booking a transfer:') + '\n\n'
                    + `*${ctx.selectedCar.name}${paxText}*\n` // <-- Gras actif pour WhatsApp
                    + `\n`
                    + `• ${etbT('Pickup')}: ${pVal}\n`
                    + `• ${etbT('Destination')}: ${dVal}\n`
                    + `\n`
                    + `• ${etbT('Date')}: ${formattedDate}\n`
                    + `• ${etbT('Time')}: ${tmVal}\n`
                    + `\n`
                    + `• ${etbT('Rate')}: ${rateText}\n`
                    + `${perHourHtml}`                   // <-- Ajout de la ligne Per Hour
                    + '\n' + etbT('Thank you!');

                // On génère les deux versions
                message      = urgentPrefixWa + baseMessage;
                emailMessage = urgentPrefixMail + baseMessage;

            } else if (ctx.cartTrips.length > 0) {
                // Message groupé pour l'ensemble du panier
                const cartBaseMessage = etbT('Hello team %s,').replace('%s', waveEmoji) + '\n\n'
                    + etbT('I would like to inquire about my scheduled itinerary (%s transfers):').replace('%s', ctx.cartTrips.length) + '\n\n';

                let cartBody = '';
                let totalSum = 0;
                let hasQuote = false;

                ctx.cartTrips.forEach((t, i) => {
                    const rText = t.isQuote ? etbT('Quote') : `${t.price} ${currency}`;
                    if (t.isQuote) hasQuote = true; else totalSum += parseFloat(t.price) || 0;
                                        cartBody += `*${etbT('Transfer #%s').replace('%s', i + 1)} (${t.vehicle_name})*\n`
                        + `  • ${etbT('Route')}: ${t.pickup} ➔ ${t.dropoff}\n`
                        + `  • ${etbT('Date')}: ${formatDateToText(t.date)}\n`
                        + `  • ${etbT('Time')}: ${t.time}\n`
                        + `  • ${etbT('Rate')}: ${rText}\n\n`;
                });

                const finalSumText = hasQuote ? etbT('Custom Quote') : `${totalSum.toFixed(2)} ${currency}`;
                cartBody += `*${etbT('Estimated Total')}: ${finalSumText}*\n\n` + etbT('Thank you!');

                message      = cartBaseMessage + cartBody;
                emailMessage = cartBaseMessage + cartBody; // Pas d'urgence pour le panier
            }

            // Si aucun message n'a pu être généré, on s'arrête
            if (!message || !emailMessage) return;

            // 1. Mise à jour du lien WhatsApp
            if (whatsappBtn) {
                const waText = encodeURIComponent(message);
                whatsappBtn.href = waPhone
                    ? `https://api.whatsapp.com/send?phone=${waPhone}&text=${waText}`
                    : `https://api.whatsapp.com/send?text=${waText}`;
            }

            // 2. Mise à jour du lien Email (mailto)
            if (emailInquiryBtn) {
                const isUrgentSubject = checkIsUrgent();
                const subjectPrefix = isUrgentSubject ? etbT('🚨 URGENT (< 24H) - Transfer Inquiry') : etbT('[Inquiry] Transfer Booking');

                const emailSubject = encodeURIComponent(subjectPrefix);
                const emailBody    = encodeURIComponent(emailMessage.replace(/\*/g, ''));
                emailInquiryBtn.href = `mailto:${adminMail}?subject=${emailSubject}&body=${emailBody}`;
            }

        };
        ctx.updateInquiryLinks = updateInquiryLinks;

        // 4. Sélection d'une voiture : Illumination, mise à jour des détails et affichage du bouton doré
        carCards.forEach(card => {
            card.addEventListener('click', function () {
                // Empêcher la sélection si aucun prix n'a encore été calculé
                if (!this.dataset.calculatedPrice) return;
                if (typeof ctx.clearError === 'function') ctx.clearError();

                const isCarQuote = (this.dataset.isQuote === '1' || ctx.isQuoteMode);
                const isUponRequestCar = this.dataset.isUponRequest === '1'; // <-- NOUVEAU

                // Désélection si on reclique sur la même carte
                if (this.classList.contains('selected')) {
                    this.classList.remove('selected');
                    ctx.selectedCar = null;

                    // On cache le bandeau Upon Request si on désélectionne
                    if (uponRequestNoticeEl) uponRequestNoticeEl.style.display = 'none';
                    // On réévalue le bandeau urgent
                    if (urgentNoticeEl) urgentNoticeEl.style.display = checkIsUrgent() ? 'block' : 'none';

                    const btn = this.querySelector('.etb-quick-select-btn');
                    if (btn) btn.textContent = isCarQuote ? etbT('Request Quote') : etbT('Select');

                    if (ctx.cartTrips.length > 0) {
                        ctx.renderTripsCart();
                    } else {
                        if (bookingBar) bookingBar.classList.remove('is-visible');
                        if (bridgeTripWrap) bridgeTripWrap.style.display = 'none';
                    }
                    return;
                }

                // Désélectionne toutes les autres cartes
                carCards.forEach(c => {
                    c.classList.remove('selected');
                    const b = c.querySelector('.etb-quick-select-btn');
                    if (b) b.textContent = (c.dataset.isQuote === '1' || ctx.isQuoteMode) ? etbT('Request Quote') : etbT('Select');
                });


                 // 💡 GESTION DES BANDEAUX AU CLIC
                if (isUponRequestCar) {
                    if (uponRequestNoticeEl) uponRequestNoticeEl.style.display = 'block';
                    if (urgentNoticeEl) urgentNoticeEl.style.display = 'none'; // On cache l'urgent pour ne pas surcharger
                } else {
                    if (uponRequestNoticeEl) uponRequestNoticeEl.style.display = 'none';
                    if (urgentNoticeEl) urgentNoticeEl.style.display = checkIsUrgent() ? 'block' : 'none';
                }

                // Illumine la carte cliquée
                this.classList.add('selected');
                const activeBtn = this.querySelector('.etb-quick-select-btn');
                if (activeBtn) activeBtn.textContent = etbT('Selected');

                // Bloque le recalcul automatique pendant 2s pour éviter qu'un
                // fetch intempestif ne vienne désélectionner cette carte.
                ctx.autoPriceBlocked = true;
                setTimeout(() => { ctx.autoPriceBlocked = false; }, 2000);

                const carName    = this.querySelector('h4')?.textContent.trim() || etbT('Vehicle');
                const carPrice   = this.dataset.calculatedPrice || '0';
                const carImgSrc  = this.querySelector('.etb-img-static')?.src || '';
                const maxPax     = this.dataset.maxPax || '1';
                const maxBag     = this.dataset.maxBag || '0';
                const amenitiesEl= this.querySelector('.etb-quick-amenities');
                const amenitiesHtml = amenitiesEl ? amenitiesEl.innerHTML : '';

                ctx.selectedCar = {
                    id: this.dataset.id,
                    name: carName,
                    price: carPrice,
                    isQuote: isCarQuote,
                    isUponRequest: this.dataset.isUponRequest === '1', // <-- AJOUTER CETTE LIGNE
                    img: carImgSrc,
                    maxPax: maxPax,
                    maxBag: maxBag
                };

                // 1. Mise à jour de la barre du bas avec ce véhicule précis ET les détails de l'itinéraire
                const dynamicContentEl = quickRoot.querySelector('#etb-quick-dynamic-bar-content');
                if (dynamicContentEl) {
                    let priceHtml;
                    let subHtml = '';
                    if (isCarQuote) {
                        priceHtml = '<span style="color: var(--etb-accent-gold, #fbac18); font-size: 20px; font-weight: 800;">' + etbT('Custom Quote') + '</span>';
                    } else if (isUponRequestCar) {
                        priceHtml = '<span style="color: var(--etb-accent-gold, #fbac18); font-size: 20px; font-weight: 800;">' + etbT('Upon Request') + '</span>';
                    } else {
                        priceHtml = `<span style="color: var(--etb-text-primary); font-size: 26px; font-weight: 900;">${carPrice} <span style="font-size: 18px; color: var(--etb-text-primary);">${currency}</span></span>`;
                        subHtml = `<div class="etb-bar-sub" style="color: var(--etb-text-secondary, #5d5d5d); font-size: 11px; text-transform: uppercase;">
                                ${ctx.currentMode === 'hourly' ? etbT('Hourly Charter') : etbT('All Inclusive (Fixed rate)')}
                            </div>`;
                    }

                    // Récupération des informations de trajet en direct
                    const pInputEl   = quickRoot.querySelector('#etb-quick-pickup');
                    const dInputEl   = quickRoot.querySelector('#etb-quick-dropoff');
                    const pickupVal  = pInputEl ? pInputEl.value.trim() : '';
                    const dropoffVal = (ctx.currentMode === 'transfer' && dInputEl) ? dInputEl.value.trim() : '';
                    const dateVal    = dateInput ? dateInput.value.trim() : '';
                    const timeVal    = timeInput ? timeInput.value.trim() : '';
                    const durVal     = (ctx.currentMode === 'hourly' && durationSelect) ? durationSelect.value : '4';

                    const formattedDateTime = (typeof ctx.formatLuxuryDateText === 'function') ? ctx.formatLuxuryDateText(dateVal, timeVal) : `${dateVal} • ${timeVal}`;

                    // Construction de la colonne itinéraire
                    const routeHtml = (ctx.currentMode === 'hourly')
                        ? `<div class="etb-route-line">
                               <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="var(--etb-accent-gold, #fbac18)" stroke-width="2" style="flex-shrink:0;"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                               <strong style="color: var(--etb-text-primary); font-weight: 600;">${etbT('By the hour')} (${durVal}h)</strong>
                           </div>
                           <div class="etb-route-line">
                              <span class="etb-bar-bullet etb-bar-bullet-pickup"></span>
                               <span>${escapeHtml(pickupVal) || '—'}</span>
                           </div>`
                        : `<div class="etb-route-line">
                               <span class="etb-bar-bullet etb-bar-bullet-pickup"></span>
                               <span style="color: var(--etb-text-primary);">${escapeHtml(pickupVal) || '—'}</span>
                           </div>
                           <div class="etb-route-line">
                               <span class="etb-bar-bullet etb-bar-bullet-dropoff"></span>
                               <span style="color: var(--etb-text-primary);">${escapeHtml(dropoffVal) || '—'}</span>
                           </div>`;

                    dynamicContentEl.innerHTML = `
                        <div class="etb-bar-col1" style="display: flex; flex-direction: column; justify-content: center; min-width: 0;">
                            <div class="etb-bar-v-title" style="white-space: normal; overflow: hidden; text-overflow: ellipsis;">
                                <strong style="color: var(--etb-text-primary); font-size: 15px;">${escapeHtml(carName)}</strong>
                            </div>
                            <div class="etb-bar-pax-bag" style="color: var(--etb-text-secondary); font-size: 11.5px; margin-top: 3px;">
                                <span>${escapeHtml(maxPax)} ${etbT('Pax')} • ${escapeHtml(maxBag)} ${etbT('Luggage')}</span>
                            </div>
                        </div>

                        <!-- DÉTAILS ITINÉRAIRE (DATE EN 1ER / PICKUP / DROPOFF) -->
                        <div class="etb-bar-route-info">
                            <div class="etb-route-line etb-route-date" style="margin-bottom: 2px;">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="var(--etb-accent-gold, #fbac18)" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                                <span style="color: var(--etb-text-primary);">${formattedDateTime}</span>
                            </div>
                            ${routeHtml}
                        </div>

                        <div class="etb-bar-col2" style="display: flex; flex-direction: column; justify-content: center;">
                            <div class="etb-bar-price">${priceHtml}</div>
                            ${subHtml}
                        </div>
                    `;
                }

                // 2. Gestion des boutons selon l'activation du Multi-Booking
                if (bridgeTripWrap && bridgeTripLabel) {
                    if (ctx.isMultiBookingEnabled) {
                        bridgeTripWrap.style.display = 'flex';
                        bridgeTripLabel.textContent = (ctx.cartTrips.length === 0) ? etbT('Add another trip') : etbT('Add this trip');
                    } else {
                        bridgeTripWrap.style.display = 'none';
                    }
                }

                // Libellé du bouton principal : indépendant du bouton « Add another trip »
                // (absent du Price Checker, qui n'a pas de Multi-Trips).
                if (bookBtnLabel) {
                    if (!ctx.isMultiBookingEnabled || ctx.cartTrips.length === 0) {
                        // Mono-trajet pur : le bouton principal engage ce véhicule unique
                        // 💡 NOUVEAU : On vérifie aussi isUponRequest
                        if (isCarQuote) {
                            bookBtnLabel.textContent = etbT('Request Quote');
                        } else if (isUponRequestCar) {
                            bookBtnLabel.textContent = etbT('Request Availability');
                        } else if (checkIsUrgent()) {
                            bookBtnLabel.textContent = etbT('Request Availability');
                        } else {
                            bookBtnLabel.textContent = etbT('Book Trip');
                        }
                    } else {
                        // Panier rempli : le bouton principal ne concerne QUE le panier existant
                        const hasQuoteInCart = ctx.cartTrips.some(t => t.isQuote || t.isUponRequest);
                        bookBtnLabel.textContent = hasQuoteInCart ? etbT('Request (%s Transfers)').replace('%s', ctx.cartTrips.length) : etbT('Checkout (%s Transfers)').replace('%s', ctx.cartTrips.length);
                    }
                }

               // 3. Affichage et scroll fluide vers le bas
                if (bookingBar) {
                    bookingBar.classList.add('is-visible');
                    // Sur le Price Checker la barre vit dans le panneau ouvert, juste à la
                    // place des cartes : inutile de faire défiler la page, le panneau est
                    // déjà à l'écran et le saut vertical serait désagréable.
                    if (!ctx.isPriceChecker) {
                        setTimeout(() => {
                            bookingBar.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }, 180);
                    }
                }

                // Active les liens WhatsApp et Email pour cette voiture
                updateInquiryLinks();
            });
        });
    });
})(window.etbApp);
