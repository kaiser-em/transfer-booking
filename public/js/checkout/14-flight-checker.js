/**
 * Elite Transfer Booking — Checkout : Checker de vol OAG
 *
 * Place le bouton « Check flight » à l'intérieur du champ numéro de vol
 * (visible uniquement lorsque le champ est rempli) et affiche le résultat
 * dans un panneau thématisé (Dark / Light) sous le champ.
 */
(function () {
    'use strict';

    var CLOCK_ICON = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>';
    var SPINNER_ICON = '<svg class="etb-fc-spin" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-6.219-8.56"></path></svg>';
    var PLANE_ICON = '<svg width="48" height="48" viewBox="-5.0 -20.0 110.0 135.0" fill="currentColor" aria-hidden="true"><path d="m57.898 37.699-11.5-7.1992c-0.60156-0.39844-1.3008-0.39844-1.8984-0.19922l-3.8008 1.5c-1.3984 0.60156-1.8008 2.3984-0.69922 3.3984l6.8984 6.5z" fill="currentColor"/><path d="m78 34.199c-1.3008-0.10156-2.6016 0.10156-3.8984 0.5l-40.5 13.5-9.5-8.1992c-0.89844-0.69922-2-1-3.1016-0.80078l-2.1992 0.39844c-1.8008 0.39844-2.6016 2.5-1.5 3.8984l11.602 15c0.89844 1.1992 2.5 1.8008 4 1.3984l21.5-5.8008-0.30078 0.10156-5 14.398c-0.70312 2.207 0.89844 4.4062 3.0977 4.4062h2.6992c1.1992 0 2.3984-0.69922 2.8984-1.8008l10.398-20.801 16.406-4.3984c2.3008-0.60156 3.5-3 2.8008-5.1992-1.7031-5.3008-6.5039-6.4023-9.4023-6.6016z" fill="currentColor"/></svg>';

    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function formatVariation(variation) {
        if (!variation) return '';
        var match = String(variation).trim().match(/^[+-]?(?:(\d+)\.)?(\d{1,2}):(\d{2})(?::(\d{2}))?$/);
        if (!match) return '';

        var days  = parseInt(match[1] || '0', 10);
        var hours = parseInt(match[2] || '0', 10);
        var mins  = parseInt(match[3] || '0', 10);
        if (days === 0 && hours === 0 && mins === 0) return '';

        var parts = [];
        if (days > 0) parts.push(days + 'd');
        if (hours > 0) parts.push(hours + 'h');
        if (mins > 0) parts.push((hours > 0 || days > 0) ? (mins + 'm') : (mins + ' min'));
        return parts.join(' ');
    }

    function formatFlightState(state) {
        var map = {
            scheduled: 'Scheduled',
            outgate:   'Out Gate',
            inair:     'In Air',
            landed:    'Landed',
            ingate:    'Arrived',
            canceled:  'Canceled',
            cancelled: 'Canceled'
        };
        var key = String(state || '').toLowerCase();
        return map[key] || state || '';
    }

    function buildStatusBadge(flight, direction) {
        var rawState  = flight.status || '';
        var stateKey  = rawState.toLowerCase();
        var stateText = formatFlightState(rawState);

        if (stateKey === 'canceled' || stateKey === 'cancelled') {
            return { text: 'Canceled', tone: 'danger' };
        }

        if (String(flight.irregular_operation || '').toLowerCase() === 'diversion') {
            var divText = flight.diversion_airport ? ('Diverted → ' + flight.diversion_airport) : 'Diverted';
            return { text: divText, tone: 'danger' };
        }

        // Privilégier l'arrivée pour une prise en charge aéroport, sinon le départ
        var timeliness = (direction === 'departure')
            ? (flight.timeliness_departure || flight.timeliness_arrival || '')
            : (flight.timeliness_arrival || flight.timeliness_departure || '');
        var variation = (direction === 'departure')
            ? (flight.variation_departure || flight.variation_arrival || '')
            : (flight.variation_arrival || flight.variation_departure || '');

        var tKey = String(timeliness).toLowerCase();
        var varLabel = formatVariation(variation);

        if (tKey === 'delayed') {
            var delayLabel = varLabel ? ('Delayed ' + varLabel) : 'Delayed';
            var text = (stateText && stateKey !== 'scheduled') ? (stateText + ' · ' + delayLabel) : delayLabel;
            return { text: text, tone: 'warning' };
        }

        if (tKey === 'early') {
            var earlyLabel = varLabel ? ('Early ' + varLabel) : 'Early';
            var earlyText = (stateText && stateKey !== 'scheduled') ? (stateText + ' · ' + earlyLabel) : earlyLabel;
            return { text: earlyText, tone: 'success' };
        }

        if (tKey === 'ontime') {
            var onTimeText = stateText ? (stateText + ' · On time') : 'On time';
            return { text: onTimeText, tone: 'success' };
        }

        return { text: stateText, tone: getStatusTone(rawState) };
    }

    function getStatusTone(status) {
        var s = String(status || '').toLowerCase();
        if (!s) return 'neutral';
        if (s.indexOf('cancel') !== -1) return 'danger';
        if (s.indexOf('delay') !== -1) return 'warning';
        if (s.indexOf('landed') !== -1 || s.indexOf('ingate') !== -1 || s.indexOf('ontime') !== -1 || s.indexOf('scheduled') !== -1 || s.indexOf('inair') !== -1 || s.indexOf('outgate') !== -1) {
            return 'success';
        }
        return 'info';
    }

    function formatLocalTime(val) {
        if (!val) return '—';
        return String(val).replace('T', ' ').replace(/:00$/, '');
    }

    document.addEventListener('DOMContentLoaded', function () {
        var root = document.querySelector('#etb-checkout-app');
        if (!root) return;

        var flightInput  = root.querySelector('#etb-flight-number');
        var flightInputD = root.querySelector('#etb-flight-number-dropoff');
        if (!flightInput && !flightInputD) return;

        var dateInput = root.querySelector('#etb-chk-date') ||
                        root.querySelector('input[name="etb_date"]') ||
                        root.querySelector('#etb-booking-date');

        function getActiveFlightDate() {
            var activeLegBtn = root.querySelector('.etb-chk-leg-tab-btn.active');
            if (activeLegBtn && activeLegBtn.dataset && activeLegBtn.dataset.rawDate) {
                return activeLegBtn.dataset.rawDate.trim();
            }
            return dateInput ? dateInput.value.trim() : '';
        }

        function ensureChecker(inputEl, suffix, direction) {
            var fieldBox = inputEl.closest('#etb-chk-flight-field-' + suffix) || inputEl.parentNode.parentNode;
            var floatingBox = inputEl.closest('.etb-floating-field') || inputEl.parentNode;
            if (!fieldBox || !floatingBox) return null;

            var existingBtn = floatingBox.querySelector('.etb-chk-flight-check-btn');
            if (existingBtn) {
                return {
                    btn: existingBtn,
                    panel: root.querySelector('#etb-flight-checker-panel-' + suffix),
                    input: inputEl,
                    direction: direction
                };
            }

            // Regroupe label + input à gauche dans .etb-flight-field-main, et place le bouton à droite dans .etb-floating-field
            floatingBox.classList.add('etb-has-flight-checker');

            var mainCol = document.createElement('div');
            mainCol.className = 'etb-flight-field-main';

            var labelEl = floatingBox.querySelector('label');
            if (labelEl) mainCol.appendChild(labelEl);
            mainCol.appendChild(inputEl);

            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'etb-chk-flight-check-btn';
            btn.innerHTML = CLOCK_ICON + '<span>Check flight</span>';
            btn.hidden = (inputEl.value.trim() === '');

            floatingBox.appendChild(mainCol);
            floatingBox.appendChild(btn);

            var panel = document.createElement('div');
            panel.id = 'etb-flight-checker-panel-' + suffix;
            panel.className = 'etb-flight-checker-panel';
            panel.hidden = true;
            fieldBox.appendChild(panel);

            return { btn: btn, panel: panel, input: inputEl, direction: direction };
        }

        var checkerP = flightInput  ? ensureChecker(flightInput, 'pickup', 'arrival')     : null;
        var checkerD = flightInputD ? ensureChecker(flightInputD, 'dropoff', 'departure') : null;

        function syncButtonVisibility(checker) {
            if (!checker || !checker.btn || !checker.input) return;
            var hasValue = checker.input.value.trim().length > 0;
            checker.btn.hidden = !hasValue;
            if (!hasValue && checker.panel) {
                checker.panel.hidden = true;
                checker.panel.innerHTML = '';
            }
        }

        function resetBtn(btn) {
            btn.disabled = false;
            btn.classList.remove('is-loading');
            btn.innerHTML = CLOCK_ICON + '<span>Check flight</span>';
        }

        function renderError(panel, message, subtitle) {
            panel.hidden = false;
            var subHtml = subtitle ? '<div class="etb-fc-subtitle">' + escapeHtml(subtitle) + '</div>' : '';
            panel.innerHTML =
                '<div class="etb-fc-alert etb-fc-alert--error">' +
                    '<span class="etb-fc-alert-icon" aria-hidden="true">⚠</span>' +
                    '<div>' +
                        '<strong>' + escapeHtml(message) + '</strong>' +
                        subHtml +
                    '</div>' +
                '</div>';
        }

        function runChecker(checker) {
            if (!checker || !checker.input) return;
            var btn = checker.btn;
            var panel = checker.panel;
            var fn = checker.input.value.trim();

            if (!fn) {
                syncButtonVisibility(checker);
                return;
            }

            if (typeof etbAjax === 'undefined' || !etbAjax.ajax_url) {
                renderError(panel, 'AJAX configuration unavailable.');
                return;
            }

            btn.disabled = true;
            btn.classList.add('is-loading');
            btn.innerHTML = SPINNER_ICON + '<span>Searching…</span>';

            panel.hidden = false;
            panel.innerHTML =
                '<div class="etb-fc-loading">' +
                    SPINNER_ICON +
                    '<span>Searching for flight <strong>' + escapeHtml(fn.toUpperCase()) + '</strong>…</span>' +
                '</div>';

            var fd = getActiveFlightDate();

            fetch(etbAjax.ajax_url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({
                    action:           'etb_check_flight',
                    nonce:            etbAjax.nonce,
                    flight_number:    fn,
                    flight_date:      fd,
                    flight_direction: checker.direction || '',
                }),
            })
            .then(function (r) { return r.json(); })
            .then(function (resp) {
                resetBtn(btn);

                if (!resp || !resp.success) {
                    var data = (resp && resp.data) ? resp.data : {};
                    var msg = data.message ? data.message : 'Unknown error';
                    renderError(panel, msg, data.subtitle || '');
                    return;
                }

                var f = (resp.data && resp.data.flight) ? resp.data.flight : {};
                var badge = buildStatusBadge(f, checker.direction);

                var html = '';

                // En-tête : badge FLIGHT + numéro + avion/compagnie + statut
                html += '<div class="etb-fc-head">';
                html += '<div class="etb-fc-flight-id">';
                html += '<span class="etb-fc-badge">FLIGHT</span>';
                html += '<span class="etb-fc-code">' + escapeHtml(f.flight_number || fn.toUpperCase()) + '</span>';
                if (f.aircraft_type) {
                    html += '<span class="etb-fc-aircraft">' + escapeHtml(f.aircraft_type) + '</span>';
                }
                html += '</div>';
                if (badge.text) {
                    html += '<span class="etb-fc-status etb-fc-status--' + badge.tone + '">' + escapeHtml(badge.text) + '</span>';
                }
                html += '</div>';

                // Itinéraire Départ -> Arrivée
                if (f.origin_iata || f.dest_iata) {
                    html += '<div class="etb-fc-route">';

                    html += '<div class="etb-fc-airport etb-fc-airport--dep">';
                    html += '<span class="etb-fc-dir-label">DEPARTS</span>';
                    html += '<span class="etb-fc-iata">' + escapeHtml(f.origin_iata || '—') + '</span>';
                    if (f.scheduled_departure) {
                        html += '<span class="etb-fc-time">' + escapeHtml(formatLocalTime(f.scheduled_departure)) + '</span>';
                    }
                    if (f.actual_departure && f.actual_departure !== f.scheduled_departure) {
                        html += '<span class="etb-fc-time-est">Est. ' + escapeHtml(formatLocalTime(f.actual_departure)) + '</span>';
                    }
                    html += '</div>';

                    html += '<div class="etb-fc-route-arrow" aria-hidden="true">' + PLANE_ICON + '</div>';

                    html += '<div class="etb-fc-airport etb-fc-airport--arr">';
                    html += '<span class="etb-fc-dir-label">ARRIVES</span>';
                    html += '<span class="etb-fc-iata">' + escapeHtml(f.dest_iata || '—') + '</span>';
                    if (f.scheduled_arrival) {
                        html += '<span class="etb-fc-time">' + escapeHtml(formatLocalTime(f.scheduled_arrival)) + '</span>';
                    }
                    if (f.actual_arrival && f.actual_arrival !== f.scheduled_arrival) {
                        html += '<span class="etb-fc-time-est">Est. ' + escapeHtml(formatLocalTime(f.actual_arrival)) + '</span>';
                    }
                    html += '</div>';

                    html += '</div>';
                }

                // Détails terminaux / portes / bagages
                var metaChips = [];
                if (f.origin_terminal) metaChips.push('Dep. Terminal ' + f.origin_terminal);
                if (f.gate_departure)  metaChips.push('Dep. Gate ' + f.gate_departure);
                if (f.dest_terminal)   metaChips.push('Arr. Terminal ' + f.dest_terminal);
                if (f.gate_arrival)    metaChips.push('Arr. Gate ' + f.gate_arrival);
                if (f.baggage)         metaChips.push('Baggage ' + f.baggage);

                if (metaChips.length > 0) {
                    html += '<div class="etb-fc-meta">';
                    metaChips.forEach(function (chip) {
                        html += '<span class="etb-fc-chip">' + escapeHtml(chip) + '</span>';
                    });
                    html += '</div>';
                }

                panel.innerHTML = html;
            })
            .catch(function () {
                resetBtn(btn);
                renderError(panel, 'Connection error.');
            });
        }

        function bindChecker(checker) {
            if (!checker) return;
            syncButtonVisibility(checker);

            checker.input.addEventListener('input', function () {
                syncButtonVisibility(checker);
            });
            checker.input.addEventListener('change', function () {
                syncButtonVisibility(checker);
            });
            checker.btn.addEventListener('click', function () {
                runChecker(checker);
            });
            checker.input.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    runChecker(checker);
                }
            });
        }

        bindChecker(checkerP);
        bindChecker(checkerD);

        // Réinitialiser les panneaux et synchroniser le bouton quand on change d'onglet en mode multi-trajet
        var legBtns = root.querySelectorAll('.etb-chk-leg-tab-btn');
        if (legBtns.length > 0) {
            legBtns.forEach(function (legBtn) {
                legBtn.addEventListener('click', function () {
                    setTimeout(function () {
                        if (checkerP && checkerP.panel) {
                            checkerP.panel.hidden = true;
                            checkerP.panel.innerHTML = '';
                        }
                        if (checkerD && checkerD.panel) {
                            checkerD.panel.hidden = true;
                            checkerD.panel.innerHTML = '';
                        }
                        syncButtonVisibility(checkerP);
                        syncButtonVisibility(checkerD);
                    }, 0);
                });
            });
        }
    });
})();
