/**
 * Elite Transfer Booking — Checkout : Checker de vol OAG
 *
 * Ajoute un bouton « Check flight » à côté du champ numéro de vol.
 * Appelle l'endpoint AJAX serveur (wp_ajax_etb_check_flight) qui interroge
 * l'API OAG Flight Info avec la clé secrète (jamais exposée au front).
 * Affiche le résultat dans un panneau sous le champ.
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var root   = document.querySelector('#etb-checkout-app');
        if (!root) return;

        var flightInput  = root.querySelector('#etb-flight-number');
        var flightInputD = root.querySelector('#etb-flight-number-dropoff');
        if (!flightInput && !flightInputD) return;

        var dateInput = root.querySelector('#etb-chk-date') ||
                        root.querySelector('input[name="etb_date"]') ||
                        root.querySelector('#etb-booking-date');

        // Crée un wrapper flex autour de l'input + bouton, et un panel résultat en dessous
        function ensureChecker(inputEl, suffix) {
            var existing = root.querySelector('#etb-flight-checker-wrap-' + suffix);
            if (existing) return existing;

            var wrap = document.createElement('div');
            wrap.id = 'etb-flight-checker-wrap-' + suffix;
            wrap.style.display = 'flex';
            wrap.style.alignItems = 'center';
            wrap.style.gap = '8px';
            wrap.style.flexWrap = 'wrap';

            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'etb-chk-flight-check-btn';
            btn.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg> <span style="font-size:12px;">Check flight</span>';
            btn.style.padding = '6px 12px';
            btn.style.fontSize = '12px';
            btn.style.borderRadius = '6px';
            btn.style.border = '1px solid var(--etb-border-light, #cbd5e1)';
            btn.style.background = '#ffffff';
            btn.style.cursor = 'pointer';
            btn.style.display = 'inline-flex';
            btn.style.alignItems = 'center';
            btn.style.gap = '6px';
            btn.style.minWidth = 'auto';
            btn.style.flexShrink = '0';

            var panel = document.createElement('div');
            panel.id = 'etb-flight-checker-panel-' + suffix;
            panel.className = 'etb-flight-checker-panel';
            panel.style.display = 'none';
            panel.style.marginTop = '10px';
            panel.style.padding = '14px 16px';
            panel.style.borderRadius = '10px';
            panel.style.border = '1px solid var(--etb-border-light, #e2e8f0)';
            panel.style.background = '#f8fafc';
            panel.style.fontSize = '13px';
            panel.style.lineHeight = '1.6';
            panel.style.width = '100%';
            panel.style.boxSizing = 'border-box';

            // Déplacer l'input existant dans le wrap, puis ajouter le bouton
            inputEl.parentNode.insertBefore(wrap, inputEl);
            wrap.appendChild(inputEl);
            wrap.appendChild(btn);
            inputEl.parentNode.parentNode.insertBefore(panel, inputEl.parentNode.nextSibling);

            return { btn: btn, panel: panel };
        }

        var checkerP = flightInput  ? ensureChecker(flightInput, 'pickup')  : null;
        var checkerD = flightInputD ? ensureChecker(flightInputD, 'dropoff') : null;

        function runChecker(btn, panel, flightEl, dateEl) {
            var fn = flightEl ? flightEl.value.trim() : '';
            if (!fn) {
                panel.style.display = 'none';
                panel.innerHTML = '';
                return;
            }

            btn.disabled = true;
            btn.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><path d="M21 12a9 9 0 11-6.232-3.695 5.5 5.5 0 00-3.233 3.233 9 9 0 013.233-.537z"></path></svg> <span style="font-size:12px;">Recherche…</span>';
            panel.style.display = 'block';
            panel.innerHTML = '<div style="color:#64748b; font-size:13px;">Recherche du vol <strong>' + fn + '</strong>…</div>';

            var fd = dateEl ? dateEl.value.trim() : '';
            var fdFormatted = '';
            if (fd) {
                fdFormatted = fd;
            }

            fetch(etbAjax.ajax_url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({
                    action:      'etb_check_flight',
                    nonce:       etbAjax.nonce,
                    flight_number: fn,
                    flight_date: fdFormatted,
                }),
            })
            .then(function (r) { return r.json(); })
            .then(function (resp) {
                btn.disabled = false;
                btn.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg> <span style="font-size:12px;">Check flight</span>';

                if (!resp.success) {
                    panel.innerHTML = '<div style="color:#dc2626; font-size:13px;">⚠ ' + (resp.data && resp.data.message ? resp.data.message : 'Erreur inconnue') + '</div>';
                    return;
                }

                var f = resp.data.flight || {};
                var html = '';

                html += '<div style="display:flex; align-items:center; gap:8px; margin-bottom:8px;">';
                html += '<span style="background:#0f172a;color:#fbac18;font-size:11px;font-weight:800;padding:2px 6px;border-radius:4px;">FLIGHT</span>';
                html += '<strong style="font-size:14px;">' + (f.flight_number || fn) + '</strong>';
                if (f.status) {
                    var statusColor = f.status.toLowerCase().includes('delay') ? '#f59e0b' : (f.status.toLowerCase().includes('cancel') ? '#dc2626' : '#16a34a');
                    html += '<span style="margin-left:auto;font-size:11px;color:' + statusColor + ';">' + f.status + '</span>';
                }
                html += '</div>';

                if (f.origin_iata || f.dest_iata) {
                    html += '<div style="display:flex; align-items:center; justify-content:space-between; font-size:12px; margin-bottom:6px;">';
                    html += '<div>';
                    html += '<div style="font-size:11px;color:#64748b;">DEPARTS</div>';
                    html += '<div style="font-weight:700;color:#0f172a;">' + (f.origin_iata || '—') + '</div>';
                    html += '<div style="font-size:11px;color:#64748b; margin-top:2px;">' + (f.origin_name || '') + '</div>';
                    html += '</div>';
                    html += '<div style="font-size:22px;font-weight:800;color:#0f172a; line-height:1;">→</div>';
                    html += '<div>';
                    html += '<div style="font-size:11px;color:#64748b;">ARRIVES</div>';
                    html += '<div style="font-weight:700;color:#0f172a;">' + (f.dest_iata || '—') + '</div>';
                    html += '<div style="font-size:11px;color:#64748b; margin-top:2px;">' + (f.dest_name || '') + '</div>';
                    html += '</div>';
                    html += '</div>';
                }

                if (f.scheduled_departure || f.scheduled_arrival) {
                    html += '<div style="display:flex; gap:16px; font-size:12px; margin-bottom:6px;">';
                    html += '<div style="color:#64748b;">Scheduled</div>';
                    html += '<div style="font-weight:600;color:#0f172a;">' + (f.scheduled_departure ? f.scheduled_departure.replace('T', ' ') : '—') + '</div>';
                    html += '<div style="font-weight:600;color:#0f172a;">' + (f.scheduled_arrival ? f.scheduled_arrival.replace('T', ' ') : '—') + '</div>';
                    html += '</div>';
                }

                if (f.actual_departure || f.actual_arrival) {
                    html += '<div style="display:flex; gap:16px; font-size:12px; margin-bottom:6px;">';
                    html += '<div style="color:#64748b;">Estimated</div>';
                    html += '<div style="font-weight:600;color:#0f172a;">' + (f.actual_departure ? f.actual_departure.replace('T', ' ') : '—') + '</div>';
                    html += '<div style="font-weight:600;color:#0f172a;">' + (f.actual_arrival ? f.actual_arrival.replace('T', ' ') : '—') + '</div>';
                    html += '</div>';
                }

                if (f.origin_terminal || f.gate_departure || f.dest_terminal || f.gate_arrival) {
                    html += '<div style="font-size:11px;color:#64748b; margin-bottom:6px;">';
                    var bits = [];
                    if (f.origin_terminal) bits.push('Terminal départ: ' + f.origin_terminal);
                    if (f.gate_departure) bits.push('Porte départ: ' + f.gate_departure);
                    if (f.dest_terminal) bits.push('Terminal arrivée: ' + f.dest_terminal);
                    if (f.gate_arrival) bits.push('Porte arrivée: ' + f.gate_arrival);
                    html += bits.join('  |  ');
                    html += '</div>';
                }

                if (f.airline_name || f.aircraft_type) {
                    html += '<div style="font-size:11px;color:#64748b; margin-bottom:6px;">';
                    var airlineBits = [];
                    if (f.airline_name) airlineBits.push(f.airline_name);
                    if (f.aircraft_type) airlineBits.push(f.aircraft_type);
                    html += airlineBits.join(' · ');
                    html += '</div>';
                }

                panel.innerHTML = html;
            })
            .catch(function (err) {
                btn.disabled = false;
                btn.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg> <span style="font-size:12px;">Check flight</span>';
                panel.innerHTML = '<div style="color:#dc2626; font-size:13px;">⚠ Erreur de connexion.</div>';
            });
        }

        if (checkerP) {
            checkerP.btn.addEventListener('click', function () {
                runChecker(checkerP.btn, checkerP.panel, flightInput, dateInput);
            });
        }
        if (checkerD) {
            checkerD.btn.addEventListener('click', function () {
                runChecker(checkerD.btn, checkerD.panel, flightInputD, dateInput);
            });
        }
    });
})();
