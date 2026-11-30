/**
 * Elite Transfer Booking — Checkout : interface du pourboire
 *
 * Émoji persistant, pilules de pourboire animées et initialisation du badge.
 *
 * Extrait de booking-widget.js (initCheckoutApp, lignes 4101-4212 de la version monolithique).
 * Contexte partagé : voir checkout/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.checkout.register('tip-ui', function (ctx) {
        const { checkoutRoot, tipPills, recalculateTotalWithTip } = ctx;

        // ── Émoji persistant : s'anime 2.5s, se fige, et se réveille au survol (checkout) ──
        const notoMapChk = {
            10: '1f64f', // 🙏 Merci
            15: '1f929', // 🤩 Étoiles
            20: '1f60d'  // 😍 Cœurs
        };

        const tipBadge       = checkoutRoot.querySelector('.etb-tip-persistent-badge');
        const tipBadgeImg    = tipBadge ? tipBadge.querySelector('.etb-tip-badge-img') : null;

        const updateCheckoutTipBadge = (pct) => {
            if (!tipBadge || !tipBadgeImg) return;
            if (pct > 0 && notoMapChk[pct]) {
                const code       = notoMapChk[pct];
                const animUrl    = `https://fonts.gstatic.com/s/e/notoemoji/latest/${code}/512.webp`;
                const staticUrl  = `https://fonts.gstatic.com/s/e/notoemoji/latest/${code}/512.png`;

                tipBadge.dataset.animUrl   = animUrl;
                tipBadge.dataset.staticUrl = staticUrl;

                tipBadgeImg.src = animUrl;
                tipBadge.style.display = 'flex';

                clearTimeout(tipBadge._stopTimer);
                tipBadge._stopTimer = setTimeout(() => {
                    if (tipBadge.dataset.staticUrl) {
                        tipBadgeImg.src = tipBadge.dataset.staticUrl;
                    }
                }, 2500);
            } else {
                clearTimeout(tipBadge._stopTimer);
                tipBadge.style.display = 'none';
            }
        };

        // 4. Écouteurs des pilules de pourboire avec animation d'émoji jaillissant
        tipPills.forEach(pill => {
            pill.addEventListener('click', function (e) {
                if (e.target.tagName && e.target.tagName.toLowerCase() === 'input') {
                    return;
                }

                tipPills.forEach(p => p.classList.remove('active'));
                this.classList.add('active');

                const radio = this.querySelector('input[type="radio"]');
                if (radio) radio.checked = true;

                const percent = parseInt(this.dataset.tip, 10) || 0;

                // ── Émoji Animé Google Noto (Jaillit, s'élève et s'évapore) ──
                if (percent > 0) {
                    const notoCodeMap = {
                        10: '1f64f', // 🙏 Merci (Folded Hands)
                        15: '1f929', // 🤩 Star-Struck
                        20: '1f60d'  // 😍 Heart Eyes
                    };

                    const emojiCode = notoCodeMap[percent];
                    if (emojiCode) {
                        const rect   = this.getBoundingClientRect();
                        const startX = rect.left + rect.width / 2;
                        const startY = rect.top; // Part du sommet de la pilule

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

                recalculateTotalWithTip(percent);
                updateCheckoutTipBadge(percent);
            });
        });

        // Écouteur de survol pour réveiller l'animation de l'émoji au passage de la souris (checkout)
        if (tipBadge) {
            tipBadge.addEventListener('mouseenter', function () {
                const img     = this.querySelector('.etb-tip-badge-img');
                const animUrl = this.dataset.animUrl;
                if (img && animUrl) {
                    img.src = animUrl;
                    clearTimeout(this._stopTimer);
                    this._stopTimer = setTimeout(() => {
                        if (this.dataset.staticUrl) {
                            img.src = this.dataset.staticUrl;
                        }
                    }, 2200);
                }
            });
        }

        // Initialisation du badge persistant au chargement si un pourboire est déjà sélectionné
        const activeInitialPillChk = checkoutRoot.querySelector('.etb-tip-pill.active');
        if (activeInitialPillChk) {
            const initialPct = parseInt(activeInitialPillChk.dataset.tip, 10) || 0;
            if (initialPct > 0) {
                updateCheckoutTipBadge(initialPct);
            }
        }
    });
})(window.etbApp);
