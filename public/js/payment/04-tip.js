/**
 * Elite Transfer Booking — Page de paiement : pourboire chauffeur
 *
 * Pilules, recalcul du total, badge animé et initialisation.
 *
 * Extrait de booking-widget.js (initStandalonePaymentPage, lignes 5229-5449 de la version monolithique).
 * Contexte partagé : voir payment/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.payment.register('tip', function (ctx) {
        const { etbT } = etbApp.utils;
        const { payRoot, payText } = ctx;

        // ── Gestion dynamique du Pourboire Chauffeur sur la page de paiement ──
        const tipPills       = payRoot.querySelectorAll('.etb-tip-pill');
        const baseFareInput  = payRoot.querySelector('#etb-pay-base-fare');
        const tipPctInput    = payRoot.querySelector('#etb-pay-tip-percent');
        const tipAmtInput    = payRoot.querySelector('#etb-pay-tip-amount');
        const amountInput    = payRoot.querySelector('#etb-pay-amount');
        ctx.amountInput = amountInput;
        const displayTotalEl = payRoot.querySelector('#etb-pay-display-total');
        const tipLineEl      = payRoot.querySelector('#etb-pay-display-tip-line');
        const tipTextEl      = payRoot.querySelector('#etb-pay-display-tip-text');
        const tipPctEl       = payRoot.querySelector('#etb-pay-display-tip-pct');
        const currencySym    = (typeof etbAjax !== 'undefined' && etbAjax.currency) ? etbAjax.currency : '€';
        ctx.currencySym = currencySym;

        // Parseur sécurisé de prix (gère virgules, espaces et devises)
        const parseMoneyValue = function (val) {
            if (!val) return 0;
            const clean = String(val).replace(',', '.').replace(/[^-0-9.]/g, '');
            return parseFloat(clean) || 0;
        };
        ctx.parseMoneyValue = parseMoneyValue;

        const updateStandaloneTip = function (pct) {
            const seatsFeeEl = payRoot.querySelector('#etb-pay-child-seat-fee');
            const seatsFee   = parseMoneyValue(seatsFeeEl ? seatsFeeEl.value : 0);

            let baseFare = parseMoneyValue(baseFareInput ? baseFareInput.value : 0);
            if (baseFare <= 0) {
                const currentTotal = parseMoneyValue(amountInput ? amountInput.value : 0)
                                  || parseMoneyValue(displayTotalEl ? displayTotalEl.textContent : 0);
                const currentTip   = parseMoneyValue(tipAmtInput ? tipAmtInput.value : 0);
                baseFare = (currentTotal > (currentTip + seatsFee)) ? (currentTotal - currentTip - seatsFee) : currentTotal;

                if (baseFare > 0 && baseFareInput) {
                    baseFareInput.value = baseFare.toFixed(2);
                }
            }

            const tipVal   = Math.round((baseFare * (pct / 100)) * 100) / 100;
            const newTotal = baseFare + seatsFee + tipVal;

            // Synchronisation des inputs
            if (tipPctInput) tipPctInput.value = pct;
            if (tipAmtInput) tipAmtInput.value = tipVal.toFixed(2);
            if (amountInput) amountInput.value = newTotal.toFixed(2);

           const formattedTotal = newTotal.toFixed(2) + ' ' + currencySym;
            const formattedTip   = tipVal.toFixed(2) + ' ' + currencySym;

            // Micro-transition fluide des montants (fondu doux)
            const smoothFadeUpdate = function (element, text) {
                if (!element || element.textContent === text) return;
                element.style.transition = 'opacity 0.16s ease, transform 0.16s ease';
                element.style.opacity   = '0.35';
                element.style.transform = 'translateY(-2px)';
                setTimeout(() => {
                    element.textContent     = text;
                    element.style.opacity   = '1';
                    element.style.transform = 'translateY(0)';
                }, 85);
            };

            // Application de la transition fluide
            smoothFadeUpdate(displayTotalEl, formattedTotal);
            if (payText) smoothFadeUpdate(payText, etbT('Pay %s').replace('%s', formattedTotal));

            payRoot.querySelectorAll('.etb-wallet-display-amount').forEach(el => {
                smoothFadeUpdate(el, formattedTotal);
            });

            // Synchronisation en temps réel du montant dans Google Pay & Apple Pay avec pourboire
            if (ctx.walletPaymentRequest) {
                const limoRefVal        = payRoot.querySelector('#etb-pay-limo-id')?.value;
                const bookingIdVal      = payRoot.querySelector('#etb-pay-booking-id')?.value || '0';
                const missionDisplayRef = (limoRefVal && limoRefVal !== 'OK') ? ('#' + limoRefVal) : ('#' + bookingIdVal);

                ctx.walletPaymentRequest.update({
                    total: {
                        label: etbT('Mission %s').replace('%s', missionDisplayRef),
                        amount: Math.round(newTotal * 100), // Montant en centimes incluant le pourboire
                    }
                });
            }

            if (tipLineEl) {
                if (pct > 0) {
                    tipLineEl.style.setProperty('display', 'flex', 'important');
                    if (tipTextEl) tipTextEl.textContent = '+' + formattedTip;
                    if (tipPctEl) tipPctEl.textContent = pct + '%';
                } else {
                    tipLineEl.style.setProperty('display', 'none', 'important');
                }
            }

            // Mise à jour instantanée du micro-récapitulatif dans les volets Apple Pay et Google Pay
            payRoot.querySelectorAll('.etb-wallet-display-amount').forEach(el => {
                el.textContent = formattedTotal;
            });
            payRoot.querySelectorAll('.etb-wallet-tip-detail').forEach(el => {
                el.style.display = (pct > 0) ? 'block' : 'none';
            });
            payRoot.querySelectorAll('.etb-wallet-tip-text').forEach(el => {
                el.textContent = '+' + formattedTip;
            });
            payRoot.querySelectorAll('.etb-wallet-tip-pct').forEach(el => {
                el.textContent = pct + '%';
            });
// ── Émoji persistant : s'anime 2.5s, se fige, et se réveille au survol ──
            const notoMap = {
                10: '1f64f', // 🙏 Merci
                15: '1f929', // 🤩 Étoiles
                20: '1f60d'  // 😍 Cœurs
            };

            payRoot.querySelectorAll('.etb-tip-persistent-badge').forEach(badge => {
                if (pct > 0 && notoMap[pct]) {
                    const code       = notoMap[pct];
                    const img        = badge.querySelector('.etb-tip-badge-img');
                    const animUrl    = `https://fonts.gstatic.com/s/e/notoemoji/latest/${code}/512.webp`;
                    const staticUrl  = `https://fonts.gstatic.com/s/e/notoemoji/latest/${code}/512.png`;

                    badge.dataset.animUrl   = animUrl;
                    badge.dataset.staticUrl = staticUrl;

                    if (img) {
                        // 1. Lance l'animation en WebP
                        img.src = animUrl;
                        badge.style.display = 'flex';

                        // 2. Fige l'animation en PNG statique après 2.5 secondes
                        clearTimeout(badge._stopTimer);
                        badge._stopTimer = setTimeout(() => {
                            if (badge.dataset.staticUrl) {
                                img.src = badge.dataset.staticUrl;
                            }
                        }, 2500);
                    }
                } else {
                    clearTimeout(badge._stopTimer);
                    badge.style.display = 'none';
                }
            });
        };

        // Écouteur de clic synchronisé sur TOUTES les pilules de pourboire (Carte, Apple Pay, Google Pay)
        payRoot.querySelectorAll('.etb-tip-pill').forEach(pill => {
            pill.addEventListener('click', function (e) {
                if (e.target.tagName && e.target.tagName.toLowerCase() === 'input') {
                    return;
                }

                const pct = parseInt(this.dataset.tip, 10) || 0;

                // ── Émoji Animé Google Noto unique (Jaillit, s'anime et s'évapore) ──
                if (pct > 0) {
                    const notoCodeMap = {
                        10: '1f64f', // 🙏 Folded Hands (Merci)
                        15: '1f929', // 🤩 Star-Struck
                        20: '1f60d'  // 😍 Heart Eyes (Votre exemple)
                    };

                    const emojiCode = notoCodeMap[pct];
                    if (emojiCode) {
                        const rect   = this.getBoundingClientRect();
                        const startX = rect.left + rect.width / 2;
                        const startY = rect.top; // Part du haut de la pilule

                        // Création du conteneur picture / webp animé haute performance
                        const burstContainer = document.createElement('div');
                        burstContainer.className = 'etb-animated-burst-emoji';
                        burstContainer.style.left = startX + 'px';
                        burstContainer.style.top  = startY + 'px';

                        burstContainer.innerHTML = `
                            <picture>
                                <source srcset="https://fonts.gstatic.com/s/e/notoemoji/latest/${emojiCode}/512.webp" type="image/webp">
                                <img src="https://fonts.gstatic.com/s/e/notoemoji/latest/${emojiCode}/512.gif" alt="tip-reaction">
                            </picture>
                        `;

                        document.body.appendChild(burstContainer);

                        // Nettoyage automatique du DOM après 1.3 seconde
                        setTimeout(() => burstContainer.remove(), 1300);
                    }
                }

                // Synchronisation visuelle de toutes les pilules du formulaire avec le même pourcentage
                payRoot.querySelectorAll('.etb-tip-pill').forEach(p => {
                    const isSameTip = (parseInt(p.dataset.tip, 10) || 0) === pct;
                    p.classList.toggle('active', isSameTip);
                    const radio = p.querySelector('input[type="radio"]');
                    if (radio) radio.checked = isSameTip;
                });

                updateStandaloneTip(pct);
            });
        });

        // ── Écouteur de survol pour réveiller l'animation de l'émoji au passage de la souris ──
        payRoot.querySelectorAll('.etb-tip-persistent-badge').forEach(badge => {
            badge.addEventListener('mouseenter', function () {
                const img     = this.querySelector('.etb-tip-badge-img');
                const animUrl = this.dataset.animUrl;
                if (img && animUrl) {
                    img.src = animUrl; // Relance l'animation

                    clearTimeout(this._stopTimer);
                    this._stopTimer = setTimeout(() => {
                        if (this.dataset.staticUrl) {
                            img.src = this.dataset.staticUrl; // Se fige à nouveau
                        }
                    }, 2200);
                }
            });
        });

        // ── Initialisation sécurisée au chargement initial si un pourboire est pré-sélectionné ──
        const activeInitialPill = payRoot.querySelector('.etb-tip-pill.active');
        if (activeInitialPill) {
            const initialPct = parseInt(activeInitialPill.dataset.tip, 10) || 0;
            if (initialPct > 0) {
                updateStandaloneTip(initialPct);
            }
        }
    });
})(window.etbApp);
