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
    var PLANE_ICON = '<svg width="15" height="15" viewBox="0 0 100 100" fill="currentColor" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="m96.875 81.25c0 0.82812-0.32812 1.625-0.91406 2.2109-0.58594 0.58594-1.3828 0.91406-2.2109 0.91406h-56.25c-1.7266 0-3.125-1.3984-3.125-3.125s1.3984-3.125 3.125-3.125h56.25c0.82812 0 1.625 0.32812 2.2109 0.91406 0.58594 0.58594 0.91406 1.3828 0.91406 2.2109zm-13.578-9.4922-66.789-14.809v0.003906c-3.2344-0.70312-6.1484-2.4336-8.3125-4.9375-2.1641-2.5-3.4531-5.6367-3.6797-8.9375l-1.3711-18.668c-0.14453-1.9492 0.64062-3.8516 2.1211-5.1328 1.4805-1.2773 3.4766-1.7812 5.3867-1.3555l7.9297 1.7539-0.003906 0.003907c0.96094 0.21094 1.7656 0.86328 2.1719 1.7578l5.6641 12.508 8.7812 1.9453-2.582-13.672h-0.003906c-0.38281-2.043 0.28125-4.1406 1.7734-5.5898 1.4922-1.4453 3.6133-2.0469 5.6445-1.5977l7.4141 1.6445v0.003907c0.89062 0.19531 1.6523 0.77344 2.0781 1.5781l12.605 23.605 14.559 3.2266h-0.003906c3.9766 0.88281 7.4414 3.3086 9.6289 6.7461 2.1914 3.4336 2.9258 7.5977 2.043 11.578l-1.3242 5.9727c-0.31641 1.4258-1.5859 2.4453-3.0508 2.4453-0.22656 0-0.45703-0.023437-0.67969-0.074219zm-2.2578-16.566c-1.293-2.043-3.3477-3.4805-5.7109-4l-15.961-3.5352c-0.88672-0.19922-1.6484-0.77734-2.0781-1.582l-12.605-23.605-6.0117-1.332 3.543 18.254c0.19531 1.0312-0.14062 2.0898-0.89453 2.8203-0.75391 0.73437-1.8242 1.0352-2.8516 0.80859l-14.93-3.3086c-0.96094-0.21094-1.7656-0.86328-2.1719-1.7578l-5.6641-12.512-6.4102-1.418 1.4531 18.598c0.27734 4.0195 3.1758 7.3711 7.1133 8.2266l63.742 14.133 0.64844-2.9219h-0.003906c0.53125-2.3594 0.097656-4.832-1.207-6.8672z"></path></svg>';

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

        function renderError(panel, message) {
            panel.hidden = false;
            panel.innerHTML =
                '<div class="etb-fc-alert etb-fc-alert--error">' +
                    '<span class="etb-fc-alert-icon" aria-hidden="true">⚠</span>' +
                    '<span>' + escapeHtml(message) + '</span>' +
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
                    var msg = (resp && resp.data && resp.data.message) ? resp.data.message : 'Erreur inconnue';
                    renderError(panel, msg);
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
