/**
 * Elite Transfer Booking — Widget de réservation rapide : sélecteur d'heure sur mesure
 *
 * Popup d'heure personnalisée (clavier, molette, crans de 5 min) et arrondi initial.
 *
 * Extrait de booking-widget.js (initQuickWidget, lignes 666-1067 de la version monolithique).
 * Contexte partagé : voir quick/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.quick.register('time-picker', function (ctx) {
        const {
            quickRoot, dateInput, timeInput, triggerAutoTransferPrice, updateFleetHeading,
            updateUrgentNoticeLive
        } = ctx;

        // Gestion du sélecteur d'heures sur-mesure (Double sécurité JS + CSS)
        const timeCol   = quickRoot.querySelector('#etb-quick-time-col');
        const timePopup = quickRoot.querySelector('#etb-quick-time-popup');

        if (timeCol && timeInput && timePopup) {
            // Sécurité absolue au chargement : forcer l'extinction
            timePopup.classList.remove('is-open');
            timePopup.style.setProperty('display', 'none', 'important');

            // Fonction de grisement des heures et minutes passées si la date est Aujourd'hui
            const refreshPastHoursRestrictions = () => {
                const selectedDateStr = dateInput ? dateInput.value.trim() : '';
                const now = new Date();
                const todayFormatted = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
                const isToday = (selectedDateStr === todayFormatted);

                const currentHour24 = now.getHours();
                const currentMinute = now.getMinutes();
                const activeAmpmEl  = timePopup.querySelector('.etb-ampm-btn.active');
                const activeAmpm    = activeAmpmEl ? activeAmpmEl.dataset.val : 'AM';

                const currentAmpm = () => {
                    const el = timePopup.querySelector('.etb-ampm-btn.active');
                    return el ? el.dataset.val : 'AM';
                };
                const to24 = (h12) => {
                    let h = h12;
                    if (currentAmpm() === 'PM' && h12 < 12) h += 12;
                    if (currentAmpm() === 'AM' && h12 === 12) h = 0;
                    return h;
                };

                // 1. Bouton AM si on est déjà l'après-midi
                const amBtn = timePopup.querySelector('.etb-ampm-btn[data-val="AM"]');
                if (amBtn) {
                    if (isToday && currentHour24 >= 12) {
                        amBtn.style.opacity = '0.3';
                        amBtn.style.pointerEvents = 'none';
                        // Bascule auto sur PM si AM était actif
                        if (amBtn.classList.contains('active')) {
                            amBtn.classList.remove('active');
                            const pmBtn = timePopup.querySelector('.etb-ampm-btn[data-val="PM"]');
                            if (pmBtn) pmBtn.classList.add('active');
                        }
                    } else {
                        amBtn.style.opacity = '1';
                        amBtn.style.pointerEvents = 'auto';
                    }
                }

                // 2. Grisement des heures individuelles (uniquement après le choix AM/PM)
                const hasAmpm = !!timePopup.querySelector('.etb-ampm-btn.active');
                timePopup.querySelectorAll('.etb-hour-opt').forEach(opt => {
                    if (!hasAmpm) {
                        opt.style.opacity = '1';
                        opt.style.pointerEvents = 'auto';
                        opt.classList.remove('etb-time-opt--past');
                        opt.tabIndex = 0;
                        return;
                    }
                    const hVal12 = parseInt(opt.dataset.val, 10) || 0;
                    const hVal24 = to24(hVal12);

                    let past = false;
                    if (isToday) {
                        if (hVal24 < currentHour24) past = true;
                        // L'heure en cours n'a plus de minute disponible
                        if (hVal24 === currentHour24 && currentMinute >= 55) past = true;
                    }

                    if (past) {
                        opt.style.opacity = '0.25';
                        opt.style.pointerEvents = 'none';
                        opt.classList.remove('active');
                        opt.classList.add('etb-time-opt--past');
                        opt.tabIndex = -1;
                    } else {
                        opt.style.opacity = '1';
                        opt.style.pointerEvents = 'auto';
                        opt.classList.remove('etb-time-opt--past');
                        opt.tabIndex = 0;
                    }
                });

                // 3. Grisement des minutes passées quand l'heure courante est sélectionnée (uniquement après le choix AM/PM)
                const activeHourEl = timePopup.querySelector('.etb-hour-opt.active');
                timePopup.querySelectorAll('.etb-minute-opt').forEach(opt => {
                    if (!hasAmpm) {
                        opt.style.opacity = '1';
                        opt.style.pointerEvents = 'auto';
                        opt.classList.remove('etb-time-opt--past');
                        opt.tabIndex = 0;
                        return;
                    }
                    const mVal = parseInt(opt.dataset.val, 10) || 0;

                    let past = false;
                    if (isToday && activeHourEl) {
                        const hVal12 = parseInt(activeHourEl.dataset.val, 10) || 0;
                        if (to24(hVal12) === currentHour24 && mVal <= currentMinute) past = true;
                    }

                    if (past) {
                        opt.style.opacity = '0.25';
                        opt.style.pointerEvents = 'none';
                        opt.classList.remove('active');
                        opt.classList.add('etb-time-opt--past');
                        opt.tabIndex = -1;
                    } else {
                        opt.style.opacity = '1';
                        opt.style.pointerEvents = 'auto';
                        opt.classList.remove('etb-time-opt--past');
                        opt.tabIndex = 0;
                    }
                });
            };

            // Fait défiler chaque colonne pour que la première option active soit en première ligne
            const scrollToFirstActive = () => {
                const hourScroll = timePopup.querySelector('.etb-time-hours .etb-time-scroll');
                const firstHour = hourScroll ? hourScroll.querySelector('.etb-hour-opt:not(.etb-time-opt--past)') : null;
                if (firstHour) firstHour.scrollIntoView({ block: 'start' });
                const minuteScroll = timePopup.querySelector('.etb-time-minutes .etb-time-scroll');
                const firstMinute = minuteScroll ? minuteScroll.querySelector('.etb-minute-opt:not(.etb-time-opt--past)') : null;
                if (firstMinute) firstMinute.scrollIntoView({ block: 'start' });
            };

            // Retourne l'option suivante/précédente qui n'est pas désignée comme passée (navigation clavier)
            const nextActiveOpt = (opts, idx, step) => {
                const n = opts.length;
                let i = (idx + step + n) % n;
                while (i !== idx) {
                    if (!opts[i].classList.contains('etb-time-opt--past')) return opts[i];
                    i = (i + step + n) % n;
                }
                return null;
            };

            // Ouvrir / Fermer le sélecteur au clic sur la colonne heure
            timeCol.addEventListener('click', function (e) {
                if (e.target.closest('#etb-quick-time-popup')) return;

                const isCurrentlyOpen = timePopup.classList.contains('is-open');
                if (isCurrentlyOpen) {
                    // Ne fermer (valider) que si l'heure ET la minute sont toutes deux choisies
                    if (isTimeFullySelected()) {
                        timePopup.classList.remove('is-open');
                        timePopup.style.setProperty('display', 'none', 'important');
                    }
                } else {
                    refreshPastHoursRestrictions();
                    timePopup.classList.add('is-open');
                    timePopup.style.setProperty('display', 'flex', 'important');
                }
            });

            // Accessibilité clavier : ouvrir le sélecteur depuis le champ (readonly) au clavier
            if (timeInput) {
                timeInput.addEventListener('keydown', function (e) {
                    const amBtn = timePopup.querySelector('.etb-ampm-btn[data-val="AM"]');
                    if (e.key === 'Tab') {
                        e.preventDefault();
                        if (!timePopup.classList.contains('is-open')) {
                            refreshPastHoursRestrictions();
                            timePopup.classList.add('is-open');
                            timePopup.style.setProperty('display', 'flex', 'important');
                        }
                        if (amBtn) amBtn.focus();
                    } else if (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown' || e.key === 'ArrowRight') {
                        e.preventDefault();
                        if (!timePopup.classList.contains('is-open')) {
                            refreshPastHoursRestrictions();
                            timePopup.classList.add('is-open');
                            timePopup.style.setProperty('display', 'flex', 'important');
                        }
                        if (amBtn) amBtn.focus();
                    } else if (e.key === 'Escape') {
                        timePopup.classList.remove('is-open');
                        timePopup.style.setProperty('display', 'none', 'important');
                    }
                });
            }

            // Vérifie que l'heure ET la minute sont toutes deux sélectionnées (obligatoire avant validation)
            const isTimeFullySelected = () => {
                const hasHour   = !!timePopup.querySelector('.etb-hour-opt.active');
                const hasMinute = !!timePopup.querySelector('.etb-minute-opt.active');
                return hasHour && hasMinute;
            };

            /// Fonction interne de mise à jour de la valeur 12h formatée et réévaluation de l'urgence en direct
            const update12hTime = () => {
                const activeH     = timePopup.querySelector('.etb-hour-opt.active')?.dataset.val || '09';
                const activeM     = timePopup.querySelector('.etb-minute-opt.active')?.dataset.val || '00';
                const activeAmpmEl  = timePopup.querySelector('.etb-ampm-btn.active');
                const activeAmpm    = activeAmpmEl ? activeAmpmEl.dataset.val : '';
                timeInput.value   = activeAmpm ? `${activeH}:${activeM} ${activeAmpm}` : `${activeH}:${activeM}`;

                // Réévaluation immédiate du bandeau rouge (< 24h) en direct
                updateUrgentNoticeLive();

                // 🛑 Ne déclenche le calcul automatique que lorsque le popup est FERMÉ
                // (l'utilisateur a fini de choisir heure + minute). Tant qu'il est ouvert,
                // le clic programmatique sur "Show Prices" échouerait sur la validation
                // "Please select both hour and minute" car aucune minute n'est encore choisie.
                if (timePopup.classList.contains('is-open')) return;

                // Si le formulaire de transfert est complet, le prix apparaît automatiquement
                triggerAutoTransferPrice('AM/PM selected');

                // En mode Horaire, recalcul immédiat de la flotte dès que l'heure est choisie.
                // Les prix n'apparaissent que si date ET heure sont renseignées (hourlyFormComplete).
                if (ctx.currentMode === 'hourly') {
                    ctx.recalculateHourlyFleet();
                    updateFleetHeading();
                }
            };

            // Flash rouge temporaire (fond + contour) sur le bloc AM/PM quand l'alerte apparaît
            let ampmFlashTimer = null;
            const flashAmpmCapsule = () => {
                const capsule = timePopup.querySelector('.etb-quick-ampm-capsule');
                if (!capsule) return;
                capsule.classList.remove('bg-red');
                void capsule.offsetWidth; // force reflow pour rejouer le flash
                capsule.classList.add('bg-red');
                if (ampmFlashTimer) clearTimeout(ampmFlashTimer);
                ampmFlashTimer = setTimeout(() => {
                    capsule.classList.remove('bg-red');
                    ampmFlashTimer = null;
                }, 2000);
            };

            // 1. Bascule AM / PM avec rafraîchissement immédiat des heures disponibles
            const selectAmpm = (val) => {
                timePopup.querySelectorAll('.etb-ampm-btn').forEach(b => b.classList.remove('active'));
                const target = timePopup.querySelector('.etb-ampm-btn[data-val="' + val + '"]');
                if (target) target.classList.add('active');

                // Masque l'alerte et le flash dès qu'AM ou PM est choisi
                const alertEl = timePopup.querySelector('.etb-time-alert');
                if (alertEl) alertEl.classList.remove('is-visible');
                timePopup.classList.remove('etb-time-popup--alert-visible');
                const capsule = timePopup.querySelector('.etb-quick-ampm-capsule');
                if (capsule) capsule.classList.remove('bg-red');
                if (ampmFlashTimer) { clearTimeout(ampmFlashTimer); ampmFlashTimer = null; }

                // Rafraîchissement immédiat de l'état des heures (AM vs PM)
                if (typeof refreshPastHoursRestrictions === 'function') {
                    refreshPastHoursRestrictions();
                }

                update12hTime();
            };

            timePopup.querySelectorAll('.etb-ampm-btn').forEach(btn => {
                btn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    selectAmpm(this.dataset.val);
                });

                // Navigation clavier entre AM et PM (flèches)
                btn.addEventListener('keydown', function (e) {
                    const amBtn = timePopup.querySelector('.etb-ampm-btn[data-val="AM"]');
                    const pmBtn = timePopup.querySelector('.etb-ampm-btn[data-val="PM"]');
                    if (e.key === 'Tab') {
                        e.preventDefault();
                        const firstHour = timePopup.querySelector('.etb-hour-opt:not(.etb-time-opt--past)');
                        if (firstHour) firstHour.focus();
                    } else if (e.key === 'ArrowRight' || e.key === 'ArrowDown') {
                        e.preventDefault();
                        e.stopPropagation();
                        if (pmBtn) { selectAmpm('PM'); pmBtn.focus(); }
                    } else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') {
                        e.preventDefault();
                        e.stopPropagation();
                        if (amBtn) { selectAmpm('AM'); amBtn.focus(); }
                    }
                });
            });

            // 2. Clic sur une Heure (01 à 12)
            const hourOpts = timePopup.querySelectorAll('.etb-hour-opt');
            hourOpts.forEach(opt => {
                opt.addEventListener('click', function (e) {
                    e.stopPropagation();
                    const ampmActive = timePopup.querySelector('.etb-ampm-btn.active');
                    if (!ampmActive) {
                        const alertEl = timePopup.querySelector('.etb-time-alert');
                        if (alertEl) alertEl.classList.add('is-visible');
                        timePopup.classList.add('etb-time-popup--alert-visible');
                        flashAmpmCapsule();
                        return;
                    }
                    hourOpts.forEach(o => o.classList.remove('active'));
                    this.classList.add('active');
                    update12hTime();
                    refreshPastHoursRestrictions();

                    // Fermer le sélecteur si l'heure ET la minute sont déjà choisies
                    if (isTimeFullySelected()) {
                        timePopup.classList.remove('is-open');
                        timePopup.style.setProperty('display', 'none', 'important');
                        timePopup.classList.remove('etb-time-popup--alert-visible');
                        triggerAutoTransferPrice('minute option selected');
                        if (ctx.currentMode === 'hourly') {
                            ctx.recalculateHourlyFleet();
                            updateFleetHeading();
                        }
                    }
                });
                opt.addEventListener('keydown', function (e) {
                    if (this.classList.contains('etb-time-opt--past')) return;
                    const opts = Array.from(hourOpts);
                    const idx  = opts.indexOf(this);
                    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); this.click(); }
                    else if (e.key === 'ArrowDown') { e.preventDefault(); const next = nextActiveOpt(opts, idx, 1); if (next) next.focus(); }
                    else if (e.key === 'ArrowUp') { e.preventDefault(); const next = nextActiveOpt(opts, idx, -1); if (next) next.focus(); }
                    else if (e.key === 'ArrowRight') { e.preventDefault(); const firstMinute = timePopup.querySelector('.etb-minute-opt:not(.etb-time-opt--past)'); if (firstMinute) firstMinute.focus(); }
                    else if (e.key === 'ArrowLeft') { e.preventDefault(); const lastHour = hourOpts[hourOpts.length - 1]; if (!lastHour.classList.contains('etb-time-opt--past')) lastHour.focus(); }
                    else if (e.key === 'Escape') {
                        timePopup.classList.remove('is-open');
                        timePopup.style.setProperty('display', 'none', 'important');
                        if (timeInput) timeInput.focus();
                    }
                });
            });

            // 3. Clic sur une Minute (00 à 55) : met à jour et ferme la boîte
            const minuteOpts = timePopup.querySelectorAll('.etb-minute-opt');
            minuteOpts.forEach(opt => {
                opt.addEventListener('click', function (e) {
                    e.stopPropagation();
                    const ampmActive = timePopup.querySelector('.etb-ampm-btn.active');
                    if (!ampmActive) {
                        const alertEl = timePopup.querySelector('.etb-time-alert');
                        if (alertEl) alertEl.classList.add('is-visible');
                        timePopup.classList.add('etb-time-popup--alert-visible');
                        flashAmpmCapsule();
                        return;
                    }
                    minuteOpts.forEach(o => o.classList.remove('active'));
                    this.classList.add('active');
                    update12hTime();

                    // Fermer uniquement quand l'heure ET la minute sont toutes deux choisies
                    if (isTimeFullySelected()) {
                        timePopup.classList.remove('is-open');
                        timePopup.style.setProperty('display', 'none', 'important');
                        timePopup.classList.remove('etb-time-popup--alert-visible');
                        // Popup fermé : déclencher le calcul du prix maintenant que l'heure est complète
                        triggerAutoTransferPrice('minute option click');
                        if (ctx.currentMode === 'hourly') {
                            ctx.recalculateHourlyFleet();
                            updateFleetHeading();
                        }
                    }
                });
                opt.addEventListener('keydown', function (e) {
                    if (this.classList.contains('etb-time-opt--past')) return;
                    const opts = Array.from(minuteOpts);
                    const idx  = opts.indexOf(this);
                    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); this.click(); if (timeInput) timeInput.focus(); }
                    else if (e.key === 'ArrowDown') { e.preventDefault(); const next = nextActiveOpt(opts, idx, 1); if (next) next.focus(); }
                    else if (e.key === 'ArrowUp') { e.preventDefault(); const next = nextActiveOpt(opts, idx, -1); if (next) next.focus(); }
                    else if (e.key === 'ArrowLeft') { e.preventDefault(); const firstHour = timePopup.querySelector('.etb-hour-opt:not(.etb-time-opt--past)'); if (firstHour) firstHour.focus(); }
                    else if (e.key === 'ArrowRight') { e.preventDefault(); const lastMinute = minuteOpts[minuteOpts.length - 1]; if (!lastMinute.classList.contains('etb-time-opt--past')) lastMinute.focus(); }
                    else if (e.key === 'Escape') {
                        timePopup.classList.remove('is-open');
                        timePopup.style.setProperty('display', 'none', 'important');
                        if (timeInput) timeInput.focus();
                    }
                });
            });

            // Fermer si clic n'importe où en dehors (uniquement si l'heure et la minute sont toutes deux choisies)
            document.addEventListener('pointerdown', function (e) {
                if (!timeCol.contains(e.target)) {
                    if (isTimeFullySelected()) {
                        timePopup.classList.remove('is-open');
                        timePopup.style.setProperty('display', 'none', 'important');
                        // Popup fermé : déclencher le calcul du prix maintenant que l'heure est complète
                        triggerAutoTransferPrice('click outside time popup');
                        if (ctx.currentMode === 'hourly') {
                            ctx.recalculateHourlyFleet();
                            updateFleetHeading();
                        }
                    }
                }
            });
        }



        // Arrondi des minutes par crans de 5 min au chargement (ex: 14:31 -> 14:35)
        if (timeInput && timeInput.value) {
            const timeParts = timeInput.value.split(':');
            if (timeParts.length >= 2) {
                let m = parseInt(timeParts[1], 10);
                let roundedM = Math.ceil(m / 5) * 5;
                let h = parseInt(timeParts[0], 10);
                if (roundedM >= 60) {
                    roundedM = 0;
                    h = (h + 1) % 24;
                }
                timeInput.value = String(h).padStart(2, '0') + ':' + String(roundedM).padStart(2, '0');
            }
        }
    });
})(window.etbApp);
