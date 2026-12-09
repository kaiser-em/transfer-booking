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
        const { etbT } = etbApp.utils;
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
            timeInput.setAttribute('aria-expanded', 'false');

            // Dernière valeur complète validée avant l'ouverture en cours
            let committedTimeValue = timeInput.value ? timeInput.value.trim() : '';
            // Valeur au moment de l'ouverture : sert à ne notifier qu'un vrai changement
            let openedCommittedValue = committedTimeValue;

            // true dès que l'utilisateur clique AM/PM, une heure ou une minute pendant l'ouverture.
            // Tant que false, la sélection affichée provient uniquement de la restauration de la
            // valeur existante : la fermeture ne doit alors rien réécrire (ni bascule AM→PM
            // automatique, ni effacement d'une heure passée restaurée).
            let userInteracted = false;

            // Convertit une heure ("02:30 PM" ou "14:30") en { ampm, hour, minute } sur crans de 5 min
            const parseTime12h = (raw) => {
                if (!raw) return null;
                const clean = raw.toUpperCase().trim();
                const match = clean.match(/^(\d{1,2}):(\d{1,2})(?:\s*(AM|PM))?$/);
                if (!match) return null;

                let h = parseInt(match[1], 10);
                let m = parseInt(match[2], 10);
                const explicitAmpm = match[3] || '';
                if (isNaN(h) || isNaN(m)) return null;

                m = Math.ceil(m / 5) * 5;
                if (m >= 60) {
                    m = 0;
                    if (explicitAmpm) {
                        h = (h % 12) + 1;
                    } else {
                        h = (h + 1) % 24;
                    }
                }

                let ampm = explicitAmpm;
                let h12 = h;
                if (ampm) {
                    if (h12 <= 0 || h12 > 12) {
                        h12 = ((h12 - 1 + 12) % 12) + 1;
                    }
                } else {
                    if (h >= 12) {
                        ampm = 'PM';
                        h12 = h === 12 ? 12 : h - 12;
                    } else {
                        ampm = 'AM';
                        h12 = h === 0 ? 12 : h;
                    }
                }

                return {
                    ampm,
                    hour: String(h12).padStart(2, '0'),
                    minute: String(m).padStart(2, '0')
                };
            };

            const syncPopupFromValue = (raw) => {
                timePopup.querySelectorAll('.etb-ampm-btn, .etb-hour-opt, .etb-minute-opt').forEach(el => {
                    el.classList.remove('active');
                });
                const parsed = parseTime12h(raw);
                if (!parsed) return;

                const ampmBtn = timePopup.querySelector(`.etb-ampm-btn[data-val="${parsed.ampm}"]`);
                const hourOpt = timePopup.querySelector(`.etb-hour-opt[data-val="${parsed.hour}"]`);
                const minOpt  = timePopup.querySelector(`.etb-minute-opt[data-val="${parsed.minute}"]`);
                if (ampmBtn) ampmBtn.classList.add('active');
                if (hourOpt) hourOpt.classList.add('active');
                if (minOpt)  minOpt.classList.add('active');
            };

            const hasAmpm = () => !!timePopup.querySelector('.etb-ampm-btn.active');
            const hasHour = () => !!timePopup.querySelector('.etb-hour-opt.active');
            const hasMinute = () => !!timePopup.querySelector('.etb-minute-opt.active');

            // Vérifie que AM/PM, l'heure ET la minute sont sélectionnés (obligatoire avant validation)
            const isTimeFullySelected = () => hasAmpm() && hasHour() && hasMinute();
            const hasPartialSelection = () => (hasAmpm() || hasHour() || hasMinute()) && !isTimeFullySelected();

            // Popup ouvert avec une sélection incomplète : partagé par tous les boutons de soumission
            // (Show Prices, Book Trip, Add trip) pour un message d'erreur cohérent.
            ctx.timePickerHasIncompleteSelection = () => timePopup.classList.contains('is-open') && !isTimeFullySelected();

            // Fonction de grisement des heures et minutes passées si la date est Aujourd'hui
            const refreshPastHoursRestrictions = () => {
                const selectedDateStr = dateInput ? dateInput.value.trim() : '';
                const now = new Date();
                const todayFormatted = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
                const isToday = (selectedDateStr === todayFormatted);

                const currentHour24 = now.getHours();
                const currentMinute = now.getMinutes();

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
                const ampmSelected = hasAmpm();
                timePopup.querySelectorAll('.etb-hour-opt').forEach(opt => {
                    if (!ampmSelected) {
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
                    if (!ampmSelected) {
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

            // Fait défiler chaque colonne pour que l'option active (ou la première disponible) soit visible
            const scrollToFirstActive = () => {
                const hourScroll = timePopup.querySelector('.etb-time-hours .etb-time-scroll');
                const activeOrFirstHour = hourScroll
                    ? (hourScroll.querySelector('.etb-hour-opt.active') || hourScroll.querySelector('.etb-hour-opt:not(.etb-time-opt--past)'))
                    : null;
                if (activeOrFirstHour) activeOrFirstHour.scrollIntoView({ block: 'nearest' });

                const minuteScroll = timePopup.querySelector('.etb-time-minutes .etb-time-scroll');
                const activeOrFirstMinute = minuteScroll
                    ? (minuteScroll.querySelector('.etb-minute-opt.active') || minuteScroll.querySelector('.etb-minute-opt:not(.etb-time-opt--past)'))
                    : null;
                if (activeOrFirstMinute) activeOrFirstMinute.scrollIntoView({ block: 'nearest' });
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

            const showAmpmAlert = () => {
                const alertEl = timePopup.querySelector('.etb-time-alert');
                if (alertEl) {
                    alertEl.textContent = etbT('Choose AM or PM');
                    alertEl.classList.add('is-visible');
                }
                timePopup.classList.add('etb-time-popup--alert-visible');
                flashAmpmCapsule();
            };

            const hideTimeAlert = () => {
                const alertEl = timePopup.querySelector('.etb-time-alert');
                if (alertEl) alertEl.classList.remove('is-visible');
                timePopup.classList.remove('etb-time-popup--alert-visible');
                const capsule = timePopup.querySelector('.etb-quick-ampm-capsule');
                if (capsule) capsule.classList.remove('bg-red');
                if (ampmFlashTimer) { clearTimeout(ampmFlashTimer); ampmFlashTimer = null; }
            };

            const notifyTimeCommitted = (reason) => {
                triggerAutoTransferPrice(reason);
                if (ctx.currentMode === 'hourly' && !ctx.isPriceChecker) {
                    ctx.recalculateHourlyFleet();
                    updateFleetHeading();
                }
                if (typeof ctx.saveFormState === 'function') {
                    ctx.saveFormState();
                }
            };

            // Met à jour timeInput UNIQUEMENT lorsque AM/PM, heure et minute sont tous sélectionnés
            const commit12hTime = (shouldClose, reason) => {
                if (!isTimeFullySelected()) return false;

                const activeH    = timePopup.querySelector('.etb-hour-opt.active').dataset.val;
                const activeM    = timePopup.querySelector('.etb-minute-opt.active').dataset.val;
                const activeAmpm = timePopup.querySelector('.etb-ampm-btn.active').dataset.val;
                const formatted  = `${activeH}:${activeM} ${activeAmpm}`;
                const changed    = formatted !== openedCommittedValue;

                timeInput.value = formatted;
                committedTimeValue = formatted;
                updateUrgentNoticeLive();

                if (shouldClose) {
                    timePopup.classList.remove('is-open');
                    timePopup.style.setProperty('display', 'none', 'important');
                    timeInput.setAttribute('aria-expanded', 'false');
                    hideTimeAlert();
                    if (changed) notifyTimeCommitted(reason || 'time selected');
                }
                return true;
            };

            const openTimePopup = () => {
                ctx.timeDismissedIncomplete = false;
                committedTimeValue = timeInput ? timeInput.value.trim() : '';
                openedCommittedValue = committedTimeValue;
                userInteracted = false;

                syncPopupFromValue(committedTimeValue);
                refreshPastHoursRestrictions();

                hideTimeAlert();
                timePopup.classList.add('is-open');
                timePopup.style.setProperty('display', 'flex', 'important');
                timeInput.setAttribute('aria-expanded', 'true');
                window.requestAnimationFrame(scrollToFirstActive);
            };

            // Ferme proprement : si la sélection est complète, valide ; sinon, annule la saisie partielle
            const closeTimePopup = (reason) => {
                if (!timePopup.classList.contains('is-open')) return;

                // Aucune interaction depuis l'ouverture : la sélection affichée vient de la
                // restauration de la valeur existante. On ferme sans jamais réécrire cette
                // valeur (évite la bascule AM→PM automatique et l'effacement d'une heure passée).
                if (!userInteracted) {
                    timePopup.classList.remove('is-open');
                    timePopup.style.setProperty('display', 'none', 'important');
                    timeInput.setAttribute('aria-expanded', 'false');
                    hideTimeAlert();
                    return;
                }

                // Validation centralisée (fermeture + notification si la valeur a changé)
                if (commit12hTime(true, reason || 'time updated')) return;

                // Sélection vide ou incomplète : fermer sans jamais écrire d'heure partielle / fictive
                const wasPartial = hasPartialSelection();
                timePopup.classList.remove('is-open');
                timePopup.style.setProperty('display', 'none', 'important');
                timeInput.setAttribute('aria-expanded', 'false');
                hideTimeAlert();

                timeInput.value = committedTimeValue;
                syncPopupFromValue(committedTimeValue);

                if (wasPartial) {
                    ctx.timeDismissedIncomplete = true;
                    window.setTimeout(() => { ctx.timeDismissedIncomplete = false; }, 500);
                }
            };
            ctx.closeTimePopup = closeTimePopup;

            // Ouvrir / Fermer le sélecteur au clic sur la colonne heure
            timeCol.addEventListener('click', function (e) {
                if (e.target.closest('#etb-quick-time-popup')) return;

                if (timePopup.classList.contains('is-open')) {
                    closeTimePopup('toggle time column');
                } else {
                    openTimePopup();
                }
            });

            // Accessibilité clavier : ouvrir/fermer le sélecteur depuis le champ (readonly) au clavier
            timeInput.addEventListener('keydown', function (e) {
                if (e.key === 'Tab') {
                    if (timePopup.classList.contains('is-open')) {
                        const amBtn = timePopup.querySelector('.etb-ampm-btn[data-val="AM"]');
                        if (amBtn) { e.preventDefault(); amBtn.focus(); }
                    }
                } else if (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown' || e.key === 'ArrowRight') {
                    e.preventDefault();
                    if (!timePopup.classList.contains('is-open')) {
                        openTimePopup();
                    }
                    const amBtn = timePopup.querySelector('.etb-ampm-btn[data-val="AM"]');
                    if (amBtn) amBtn.focus();
                } else if (e.key === 'Escape') {
                    closeTimePopup('escape key');
                }
            });

            // 1. Bascule AM / PM avec rafraîchissement immédiat des heures disponibles
            const selectAmpm = (val) => {
                userInteracted = true;
                timePopup.querySelectorAll('.etb-ampm-btn').forEach(b => b.classList.remove('active'));
                const target = timePopup.querySelector('.etb-ampm-btn[data-val="' + val + '"]');
                if (target) target.classList.add('active');

                hideTimeAlert();
                refreshPastHoursRestrictions();

                // Si heure + minute étaient déjà sélectionnées (ex: édition), met à jour la valeur
                // sans fermer tant que l'utilisateur n'a pas fini d'ajuster. Sinon, ne écrit rien.
                commit12hTime(false);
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
                    } else if (e.key === 'Escape') {
                        e.preventDefault();
                        closeTimePopup('escape key');
                        timeInput.focus();
                    }
                });
            });

            // 2. Clic sur une Heure (01 à 12)
            const hourOpts = timePopup.querySelectorAll('.etb-hour-opt');
            hourOpts.forEach(opt => {
                opt.addEventListener('click', function (e) {
                    e.stopPropagation();
                    if (this.classList.contains('etb-time-opt--past')) return;
                    userInteracted = true;
                    if (!hasAmpm()) {
                        showAmpmAlert();
                        return;
                    }
                    hourOpts.forEach(o => o.classList.remove('active'));
                    this.classList.add('active');
                    refreshPastHoursRestrictions();

                    // Fermer et valider uniquement si l'heure ET la minute sont toutes deux choisies
                    commit12hTime(true, 'hour option selected');
                });
                opt.addEventListener('keydown', function (e) {
                    if (this.classList.contains('etb-time-opt--past')) return;
                    const opts = Array.from(hourOpts);
                    const idx  = opts.indexOf(this);
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        this.click();
                        if (isTimeFullySelected()) {
                            timeInput.focus();
                        } else if (hasAmpm() && !hasMinute()) {
                            const firstMinute = timePopup.querySelector('.etb-minute-opt:not(.etb-time-opt--past)');
                            if (firstMinute) firstMinute.focus();
                        }
                    }
                    else if (e.key === 'ArrowDown') { e.preventDefault(); const next = nextActiveOpt(opts, idx, 1); if (next) next.focus(); }
                    else if (e.key === 'ArrowUp') { e.preventDefault(); const next = nextActiveOpt(opts, idx, -1); if (next) next.focus(); }
                    else if (e.key === 'ArrowRight') { e.preventDefault(); const firstMinute = timePopup.querySelector('.etb-minute-opt:not(.etb-time-opt--past)'); if (firstMinute) firstMinute.focus(); }
                    else if (e.key === 'ArrowLeft') { e.preventDefault(); const lastHour = hourOpts[hourOpts.length - 1]; if (!lastHour.classList.contains('etb-time-opt--past')) lastHour.focus(); }
                    else if (e.key === 'Escape') {
                        e.preventDefault();
                        closeTimePopup('escape key');
                        timeInput.focus();
                    }
                });
            });

            // 3. Clic sur une Minute (00 à 55) : met à jour et ferme la boîte si heure choisie
            const minuteOpts = timePopup.querySelectorAll('.etb-minute-opt');
            minuteOpts.forEach(opt => {
                opt.addEventListener('click', function (e) {
                    e.stopPropagation();
                    if (this.classList.contains('etb-time-opt--past')) return;
                    userInteracted = true;
                    if (!hasAmpm()) {
                        showAmpmAlert();
                        return;
                    }
                    minuteOpts.forEach(o => o.classList.remove('active'));
                    this.classList.add('active');

                    // Fermer et valider uniquement quand l'heure ET la minute sont toutes deux choisies
                    commit12hTime(true, 'minute option click');
                });
                opt.addEventListener('keydown', function (e) {
                    if (this.classList.contains('etb-time-opt--past')) return;
                    const opts = Array.from(minuteOpts);
                    const idx  = opts.indexOf(this);
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        this.click();
                        if (isTimeFullySelected()) {
                            timeInput.focus();
                        } else if (hasAmpm() && !hasHour()) {
                            const firstHour = timePopup.querySelector('.etb-hour-opt:not(.etb-time-opt--past)');
                            if (firstHour) firstHour.focus();
                        }
                    }
                    else if (e.key === 'ArrowDown') { e.preventDefault(); const next = nextActiveOpt(opts, idx, 1); if (next) next.focus(); }
                    else if (e.key === 'ArrowUp') { e.preventDefault(); const next = nextActiveOpt(opts, idx, -1); if (next) next.focus(); }
                    else if (e.key === 'ArrowLeft') { e.preventDefault(); const firstHour = timePopup.querySelector('.etb-hour-opt:not(.etb-time-opt--past)'); if (firstHour) firstHour.focus(); }
                    else if (e.key === 'ArrowRight') { e.preventDefault(); const lastMinute = minuteOpts[minuteOpts.length - 1]; if (!lastMinute.classList.contains('etb-time-opt--past')) lastMinute.focus(); }
                    else if (e.key === 'Escape') {
                        e.preventDefault();
                        closeTimePopup('escape key');
                        timeInput.focus();
                    }
                });
            });

            // Fermer si clic n'importe où en dehors (seulement quand le popup est ouvert)
            document.addEventListener('pointerdown', function (e) {
                if (!timePopup.classList.contains('is-open')) return;
                if (!timeCol.contains(e.target)) {
                    closeTimePopup('click outside time popup');
                }
            });
        }



        // Arrondi des minutes par crans de 5 min au chargement (ex: 14:31 -> 14:35 ou 02:31 PM -> 02:35 PM)
        if (timeInput && timeInput.value) {
            const rawInit = timeInput.value.trim();
            const matchInit = rawInit.toUpperCase().match(/^(\d{1,2}):(\d{1,2})(?:\s*(AM|PM))?$/);
            if (matchInit) {
                let h = parseInt(matchInit[1], 10);
                let m = parseInt(matchInit[2], 10);
                const ampmInit = matchInit[3] || '';
                let roundedM = Math.ceil(m / 5) * 5;
                if (roundedM >= 60) {
                    roundedM = 0;
                    h = ampmInit ? ((h % 12) + 1) : ((h + 1) % 24);
                }
                const formattedInit = String(h).padStart(2, '0') + ':' + String(roundedM).padStart(2, '0');
                timeInput.value = ampmInit ? `${formattedInit} ${ampmInit}` : formattedInit;
            }
        }
    });
})(window.etbApp);
