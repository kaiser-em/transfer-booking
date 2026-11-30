/**
 * Elite Transfer Booking — Socle : rendu du prix d'une carte véhicule Kymark
 *
 * Extrait de booking-widget.js (lignes 49-162 de la version monolithique).
 * Utilisé par le widget rapide (quick/10-fleet-pricing.js, quick/11-show-prices.js).
 */
(function (etbApp) {
    'use strict';

    const { escapeHtml, etbT, etbMoney } = etbApp.utils;

    /**
     * Prix d'une carte véhicule Kymark — présentation type « reçu » :
     *
     *   Base fare                       217.00 €
     *   Cannes Lions | June 19-27, 2027 +81.38 €
     *   ────────────────────────────────────────
     *   TOTAL                          298.38 €  [ Select ]
     *
     * La légende (TOTAL / all inclusive) occupe la gauche, le montant et le
     * bouton la droite : aucune place perdue, aucun débordement possible.
     * Gère les véhicules « Upon Request » (badge à la place de la légende).
     *
     * @param {HTMLElement} card     Carte véhicule
     * @param {Object}      item     { price, base_price, surge: { applied: [...] } }
     * @param {string}      currency Symbole monétaire
     * @param {Object}      [opts]   { uponRequest: bool, note: string }
     */
    const renderKymarkPrice = function (card, item, currency, opts) {
        opts = opts || {};
        const uponRequest = !!opts.uponRequest;
        const footer    = card.querySelector('.etb-quick-card-footer');
        const priceBox  = card.querySelector('.etb-quick-price-display');
        const detailBox = card.querySelector('.etb-quick-price-detail');

        // Layout dédié aux cartes Kymark.
        if (footer) {
            footer.classList.add('etb-quick-card-footer--kymark');
            // La classe --hourly ne s'applique qu'au mode "by the hour" : on la retire
            // pour éviter qu'une carte affichée précédemment en hourly ne la garde en transfert.
            footer.classList.remove('etb-quick-card-footer--hourly');
        }

        const total     = Number(item.price) || 0;
        const base      = (item.base_price !== undefined && item.base_price !== null)
            ? Number(item.base_price) : total;
        const rules     = (item.surge && Array.isArray(item.surge.applied)) ? item.surge.applied : [];
        const hasSurge  = rules.length > 0 && base > 0 && total > base;

        // En période de majoration, le bouton Select est masqué : le détail du
        // prix (base + majoration + total) occupe toute la largeur de la carte.
        // La carte reste cliquable pour sélectionner le véhicule.
        // Sans majoration : prix à gauche, bouton à droite, centrés verticalement.
        if (footer) {
            footer.classList.toggle('etb-quick-card-footer--surged', hasSurge);
            footer.classList.toggle('etb-quick-card-footer--simple', !hasSurge && !uponRequest);
        }

        let breakdown = card.querySelector('.etb-quick-price-breakdown');

        if (hasSurge) {
            if (!breakdown && priceBox && priceBox.parentNode) {
                breakdown = document.createElement('div');
                breakdown.className = 'etb-quick-price-breakdown';
                priceBox.parentNode.insertBefore(breakdown, priceBox);
            }
            if (breakdown) {
                const ruleNames = rules.map(r => String(r.name || etbT('Surcharge')));
                const labels = ruleNames.map(n => escapeHtml(n)).join(' · ');
                breakdown.innerHTML =
                    '<div class="etb-quick-price-row">' +
                        '<span>' + etbT('Base fare') + '</span>' +
                        '<span>' + etbMoney(base) + ' ' + currency + '</span>' +
                    '</div>' +
                    '<div class="etb-quick-price-row etb-quick-price-row--surge">' +
                        '<span title="' + escapeHtml(ruleNames.join('\n')) + '">' + labels + '</span>' +
                        '<span>+' + etbMoney(total - base) + ' ' + currency + '</span>' +
                    '</div>';
                breakdown.style.display = 'flex';
            }
        } else if (breakdown) {
            breakdown.style.display = 'none';
            breakdown.innerHTML = '';
        }

        if (priceBox) {
            priceBox.classList.toggle('is-upon-request', uponRequest);

            // Légende : badge « Upon Request », ou « TOTAL / all inclusive » quand
            // une majoration s'applique. Sans majoration : « All inclusive » seul,
            // juste au-dessus du prix.
            let caption = '';
            if (uponRequest) {
                caption = '<span class="etb-quick-quote-badge">' + etbT('Upon Request') + '</span>';
            } else if (hasSurge) {
                caption = '<span class="etb-quick-total-caption">' +
                              '<span class="etb-quick-total-label">' + etbT('Total') + '</span>' +
                              (total > 0
                                  ? '<span class="etb-quick-all-inclusive">' + etbT('All inclusive') + '</span>'
                                  : '') +
                          '</span>';
            } else if (total > 0) {
                caption = '<span class="etb-quick-all-inclusive">' + etbT('All inclusive') + '</span>';
            }

            let amount = '';
            if (total > 0) {
                amount = '<span class="etb-quick-amount">' + etbMoney(total) + '</span>' +
                         '<span class="etb-quick-currency">' + currency + '</span>';
            }

            priceBox.innerHTML = caption +
                (amount ? '<span class="etb-quick-price-value">' + amount + '</span>' : '');
        }

        if (detailBox) {
            if (opts.note) {
                detailBox.innerHTML = opts.note;
                detailBox.style.display = 'block';
            } else {
                detailBox.style.display = 'none';
                detailBox.innerHTML = '';
            }
        }
    };

    etbApp.utils.renderKymarkPrice = renderKymarkPrice;
})(window.etbApp);
