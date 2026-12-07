/**
 * Elite Transfer Booking — Widget de réservation rapide : champs : durée, boutons d'effacement, date
 *
 * Select personnalisé de la durée, croix d'effacement des adresses, formatage de la date et bandeau d'urgence en direct.
 *
 * Extrait de booking-widget.js (initQuickWidget, lignes 486-663 de la version monolithique).
 * Contexte partagé : voir quick/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.quick.register('form-inputs', function (ctx) {
        const { etbT } = etbApp.utils;
        const {
            quickRoot, durationSelect, dateInput, dateTextEl, timeInput, fleetSection,
            bookBtnLabel, urgentNoticeEl, updateFleetHeading, checkIsUrgent
        } = ctx;

         // 1ter. Custom Select de la Durée (À l'heure)
        const customDurationWrapper = quickRoot.querySelector('#etb-duration-custom-select');
        if (customDurationWrapper) {
            const durationTrigger = customDurationWrapper.querySelector('.etb-custom-select-trigger');
            const durationLabel   = durationTrigger.querySelector('span');
            const durationOptions = customDurationWrapper.querySelectorAll('.etb-custom-option');

            // Ouvrir / Fermer au clic
            durationTrigger.addEventListener('click', function(e) {
                e.stopPropagation();
                customDurationWrapper.classList.toggle('is-open');
            });

            // Sélection d'une option
            durationOptions.forEach(opt => {
                opt.addEventListener('click', function(e) {
                    e.stopPropagation();
                    // Retirer la classe 'selected' partout
                    durationOptions.forEach(o => o.classList.remove('selected'));

                    // Activer l'option cliquée
                    this.classList.add('selected');
                    const val = this.dataset.val;
                    const text = this.textContent;

                    // Mettre à jour l'affichage et l'input caché
                    durationLabel.textContent = text;
                    if (durationSelect) durationSelect.value = val;

                    // Fermer la liste
                    customDurationWrapper.classList.remove('is-open');

                    // MISE À JOUR AUTOMATIQUE EN DIRECT si la flotte est déjà affichée
                    if (!ctx.isPriceChecker && ctx.currentMode === 'hourly' && fleetSection && fleetSection.style.display !== 'none') {
                        ctx.recalculateHourlyFleet();
                        updateFleetHeading();
                    }
                });

                // Navigation clavier (Entrée/Espace = choisir, Flèches = parcourir, Échap = fermer)
                opt.addEventListener('keydown', function(e) {
                    const opts = Array.from(durationOptions);
                    const idx  = opts.indexOf(this);
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        this.click();
                    } else if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        (opts[idx + 1] || opts[0]).focus();
                    } else if (e.key === 'ArrowUp') {
                        e.preventDefault();
                        (opts[idx - 1] || opts[opts.length - 1]).focus();
                    } else if (e.key === 'Escape') {
                        customDurationWrapper.classList.remove('is-open');
                        durationTrigger.focus();
                    }
                });
            });

            // Fermer si on clique ailleurs sur la page
            document.addEventListener('click', function(e) {
                if (!customDurationWrapper.contains(e.target)) {
                    customDurationWrapper.classList.remove('is-open');
                }
            });
        }




        // Gestion de l'affichage de la croix : UNIQUEMENT si une adresse a été réellement sélectionnée
        const setupClearButton = (inputEl, clearBtn, latEl, lngEl, suggestionsBox) => {
            if (!inputEl || !clearBtn) return;

            // La croix n'apparaît QUE si les coordonnées GPS sont présentes ET le champ non vide
            const updateClearBtnState = () => {
                const isAddressSelected = !!(latEl && latEl.value && lngEl && lngEl.value && inputEl.value.trim().length > 0);
                if (isAddressSelected) {
                    clearBtn.classList.add('is-visible');
                } else {
                    clearBtn.classList.remove('is-visible');
                }
            };

            // Si l'utilisateur retape du texte manuellement, on masque la croix et on réinitialise le GPS
            inputEl.addEventListener('input', function () {
                if (latEl) latEl.value = '';
                if (lngEl) lngEl.value = '';
                updateClearBtnState();
            });

            inputEl.addEventListener('change', updateClearBtnState);

            // Clic sur le bouton rond 'X'
            clearBtn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();

                inputEl.value = '';
                if (latEl) latEl.value = '';
                if (lngEl) lngEl.value = '';
                if (suggestionsBox) suggestionsBox.style.display = 'none';

                clearBtn.classList.remove('is-visible');
                inputEl.focus();
            });

            // Masqué d'office au chargement
            updateClearBtnState();
        };
        ctx.setupClearButton = setupClearButton;




        // 1bis. Formatage de la date (ex: 2026-09-15 -> 15 Sep 2026)
        const formatCustomDate = (dateVal) => {
            if (!dateVal) return etbT('Select a date');
            const parts = dateVal.split('-');
            if (parts.length !== 3) return dateVal;
            const months = (typeof etbI18n !== 'undefined' && etbI18n.lang === 'fr')
                ? ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin', 'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc']
                : ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
            const monthIdx = parseInt(parts[1], 10) - 1;
            return `${parts[2]} ${months[monthIdx] || parts[1]} ${parts[0]}`;
        };
        ctx.formatCustomDate = formatCustomDate;

        // ── ACTUALISATION EN DIRECT DU BANDEAU D'URGENCE (< 24H) ──
        const updateUrgentNoticeLive = () => {
            if (urgentNoticeEl && fleetSection && fleetSection.style.display !== 'none') {
                const hideForUponRequest = ctx.selectedCar && ctx.selectedCar.isUponRequest;
                urgentNoticeEl.style.display = ( ! hideForUponRequest && checkIsUrgent() ) ? 'block' : 'none';
            }

            // Le libellé du bouton doit suivre l'urgence (même logique qu'à la sélection)
            if (bookBtnLabel && ctx.selectedCar && ctx.cartTrips.length === 0) {
                if (ctx.selectedCar.isQuote) {
                    bookBtnLabel.textContent = etbT('Request Quote');
                } else if (ctx.selectedCar.isUponRequest) {
                    bookBtnLabel.textContent = etbT('Request Availability');
                } else if (checkIsUrgent()) {
                    bookBtnLabel.textContent = etbT('Request Availability');
                } else {
                    bookBtnLabel.textContent = etbT('Book Trip');
                }
            }

            // La barre du bas doit refléter la date/heure courantes
            const barDateEl = quickRoot.querySelector('#etb-quick-dynamic-bar-content .etb-route-date span');
            if (barDateEl && ctx.selectedCar) {
                const dVal = dateInput ? dateInput.value.trim() : '';
                const tVal = timeInput ? timeInput.value.trim() : '';
                barDateEl.textContent = (typeof ctx.formatLuxuryDateText === 'function') ? ctx.formatLuxuryDateText(dVal, tVal) : `${dVal} • ${tVal}`;
            }

            if (ctx.selectedCar) ctx.updateInquiryLinks();
        };
        ctx.updateUrgentNoticeLive = updateUrgentNoticeLive;

        /// Mise à jour du texte de date et réévaluation instantanée de l'urgence (< 24h)
        if (dateInput && dateTextEl) {
            dateTextEl.textContent = formatCustomDate(dateInput.value);
        }

        // ── Flatpickr sur #etb-quick-date : apparence par defaut, garde minDate = aujourd'hui ──
        let fpDateInstance = null;
        if (dateInput && dateTextEl && typeof flatpickr !== 'undefined') {
            const minDate = dateInput.getAttribute('min') || '';
            fpDateInstance = flatpickr(dateInput, {
                minDate: minDate,
                dateFormat: 'Y-m-d',
                allowInput: false,
                clickOpens: true,
                disableMobile: true,
                onChange: function (selectedDates, dateStr, instance) {
                    dateInput.value = dateStr || '';
                    dateTextEl.textContent = formatCustomDate(dateStr || '');
                    updateUrgentNoticeLive();
                }
            });
            ctx.flatpickrDate = fpDateInstance;
        }

        // Déclenchement du calendrier au clic N'IMPORTE OÙ sur la colonne Date
        const dateCol = quickRoot.querySelector('#etb-quick-date-col');
        if (dateCol && dateInput) {
            dateCol.addEventListener('click', function (e) {
                e.stopPropagation();
                if (fpDateInstance) {
                    fpDateInstance.open();
                } else if (typeof dateInput.showPicker === 'function') {
                    try { dateInput.showPicker(); } catch (err) {}
                }
            });
        }
    });
})(window.etbApp);
