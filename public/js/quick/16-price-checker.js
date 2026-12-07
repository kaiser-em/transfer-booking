/**
 * Elite Transfer Booking — Widget de réservation rapide : variante « Price Checker »
 *
 * Spécifique au shortcode [etb_price_checker] (racine #etb-quick-widget-app[data-etb-variant="price-checker"]).
 * Sur [etb_transfer] ce module ne fait rien (ctx.isPriceChecker === false).
 *
 * Différences avec le widget Transfer :
 *   - La flotte (cartes + prix) est MASQUÉE au chargement (style="display:none" dans le template).
 *   - Elle n'apparaît qu'au clic sur « Show Prices » (module 11 → showFleetSection → ctx.onFleetShown).
 *   - Tant que la flotte est masquée, aucun calcul automatique n'est lancé (voir les gardes
 *     `ctx.isPriceChecker` dans 02, 08, 09, 10, 15).
 *   - Si le client modifie ensuite un champ (adresse, date, heure, durée, mode), la flotte est
 *     re-masquée pour ne jamais afficher un prix périmé : il doit recliquer sur « Show Prices ».
 *   - À la première interaction avec un champ, un panneau s'ouvre sous la barre : le widget
 *     s'étend vers le bas avec une instruction contextuelle (voir #etb-pc-hint), puis reste ouvert.
 *
 * Tout le reste (sélection d'un véhicule, barre de confirmation, « Book this Trip », checkout)
 * est strictement identique à Transfer.
 *
 * Contexte partagé : voir quick/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.quick.register('price-checker', function (ctx) {
        if (!ctx.isPriceChecker) return;

        const { etbT } = etbApp.utils;
        const {
            quickRoot, fleetSection, carCards, bookingBar, quoteNoticeEl, urgentNoticeEl,
            uponRequestNoticeEl, pickupInput, dropoffInput, dateInput, timeInput, durationSelect,
            pickupLatEl, pickupLngEl, dropoffLatEl, dropoffLngEl, modeBtns, getPriceBtn,
            updateFleetHeading
        } = ctx;

        if (!fleetSection) return;

        /* La flotte s'affiche DANS la zone dépliée du widget, à la place des instructions.
           On déplace la section dans le panneau une seule fois : tous les ID, sélecteurs et
           écouteurs posés par les autres modules restent valides (les nœuds sont conservés). */
        const hintPanel = quickRoot.querySelector('#etb-pc-hint');
        const hintInner = hintPanel ? hintPanel.querySelector('.etb-pc-hint-inner') : null;

        if (hintPanel && hintInner && fleetSection.parentNode !== hintInner) {
            hintInner.appendChild(fleetSection);
        }

        /* Le récapitulatif de réservation (notices + barre de confirmation) remonte lui aussi
           dans le panneau : les cartes sont remplacées sur place par le véhicule choisi.
           Les nœuds sont conservés (IDs, écouteurs et libellés injectés par 12-car-selection
           restent valides). */
        const noticeWrapper = quickRoot.querySelector('.etb-notice-wrapper');
        let selectionEl     = hintInner ? hintInner.querySelector('.etb-pc-selection') : null;

        if (hintInner && (noticeWrapper || bookingBar) && !selectionEl) {
            selectionEl = document.createElement('div');
            selectionEl.className = 'etb-pc-selection';

            // Les cartes disparaissent une fois le véhicule choisi : ce retour permet de
            // revenir à leur grille sans avoir à modifier un champ.
            const head = document.createElement('div');
            head.className = 'etb-pc-selection-head';
            const back = document.createElement('button');
            back.type = 'button';
            back.className = 'etb-pc-change-vehicle';
            back.innerHTML = '<span aria-hidden="true">&larr;</span> ' + etbT('Change vehicle');
            back.addEventListener('click', function () {
                const current = quickRoot.querySelector('.etb-quick-car-item.selected');
                if (current) current.click(); // réutilise la désélection de 12-car-selection.js
            });
            head.appendChild(back);
            selectionEl.appendChild(head);

            if (noticeWrapper) selectionEl.appendChild(noticeWrapper);
            if (bookingBar) selectionEl.appendChild(bookingBar);
            hintInner.appendChild(selectionEl);
        }

        // Empreinte des champs qui influencent le prix. Sert à savoir si le client a réellement
        // modifié quelque chose depuis le dernier « Show Prices » (ouvrir puis fermer le sélecteur
        // d'heure sans rien changer ne doit pas re-masquer la flotte).
        const snapshot = () => [
            ctx.currentMode,
            pickupInput ? pickupInput.value.trim() : '',
            dropoffInput ? dropoffInput.value.trim() : '',
            pickupLatEl ? pickupLatEl.value : '',
            pickupLngEl ? pickupLngEl.value : '',
            dropoffLatEl ? dropoffLatEl.value : '',
            dropoffLngEl ? dropoffLngEl.value : '',
            dateInput ? dateInput.value.trim() : '',
            timeInput ? timeInput.value.trim() : '',
            durationSelect ? durationSelect.value : ''
        ].join('|');

        let shownSnapshot = null;   // empreinte au moment où les prix affichés ont été demandés
        let pendingSnapshot = null; // empreinte prise au clic sur « Show Prices »

        const isFleetVisible = () => fleetSection.style.display !== 'none';

        // Appelé par showFleetSection() (10-fleet-pricing.js) à chaque affichage de la flotte.
        ctx.onFleetShown = function (el) {
            shownSnapshot = pendingSnapshot || snapshot();
            pendingSnapshot = null;

            // La zone étendue bascule en mode « véhicules » : les instructions disparaissent,
            // et le panneau s'ouvre même si aucun champ n'a encore reçu le focus.
            if (hintPanel) hintPanel.classList.add('is-fleet-open');
            if (hintPanel) hintPanel.classList.remove('is-car-selected');
            if (typeof ctx.pcRevealPanel === 'function') ctx.pcRevealPanel();

            if (el.classList.contains('etb-pc-revealed')) return; // déjà visible : simple actualisation
            el.classList.add('etb-pc-revealed');                  // déclenche l'animation d'apparition (CSS)

            // Sur une page d'accueil les cartes sont sous la ligne de flottaison : on les amène
            // doucement dans la vue (seulement si leur haut est dans le bas de l'écran).
            requestAnimationFrame(function () {
                const top = el.getBoundingClientRect().top;
                if (top > window.innerHeight * 0.6) {
                    const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                    el.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
                }
            });
        };

        // Re-masque la flotte et remet les cartes dans leur état initial (aucune sélection, aucun prix).
        const hideFleet = function () {
            if (!isFleetVisible()) return;

            fleetSection.style.display = 'none';
            fleetSection.classList.remove('etb-pc-revealed');
            if (hintPanel) hintPanel.classList.remove('is-fleet-open');
            if (hintPanel) hintPanel.classList.remove('is-car-selected');
            shownSnapshot = null;

            ctx.selectedCar = null;
            ctx.isQuoteMode = false;
            // Le verrou de 2 s posé à la sélection d'un véhicule ne doit pas avaler le prochain « Show Prices »
            ctx.autoPriceBlocked = false;

            carCards.forEach(function (c) {
                c.classList.remove('selected');
                delete c.dataset.calculatedPrice;
                delete c.dataset.isQuote;
                delete c.dataset.isUponRequest;
                const btn = c.querySelector('.etb-quick-select-btn');
                if (btn) btn.textContent = etbT('Select');
            });

            if (bookingBar) bookingBar.classList.remove('is-visible');
            if (quoteNoticeEl) quoteNoticeEl.classList.remove('is-visible');
            if (urgentNoticeEl) urgentNoticeEl.style.display = 'none';
            if (uponRequestNoticeEl) uponRequestNoticeEl.style.display = 'none';

            if (typeof updateFleetHeading === 'function') updateFleetHeading();
        };
        ctx.hideFleetSection = hideFleet;

        // Re-masque seulement si les champs ont réellement changé depuis le dernier « Show Prices ».
        // Lecture différée (setTimeout 0) : les autres modules (date, durée, mode…) ont alors fini
        // de mettre à jour leurs valeurs.
        const onFormEdited = function () {
            setTimeout(function () {
                if (isFleetVisible() && shownSnapshot !== null && snapshot() !== shownSnapshot) {
                    hideFleet();
                }
            }, 0);
        };
        ctx.onFormEdited = onFormEdited;

        // Prend l'empreinte à l'instant du clic (phase de capture : avant le module 11, qui peut
        // afficher la flotte de façon synchrone en mode horaire).
        if (getPriceBtn) {
            getPriceBtn.addEventListener('click', function () { pendingSnapshot = snapshot(); }, true);
        }

        /* ==================================================================
         * RÉCAPITULATIF DU VÉHICULE CHOISI
         * Dès qu'une carte est sélectionnée, la grille disparaît et le panneau
         * affiche les notices + le détail de la réservation. Les cartes
         * reviennent dès que le client désélectionne ou modifie un champ.
         * ================================================================== */

        // Photo du véhicule dans la barre de confirmation : 12-car-selection.js reconstruit
        // son contenu HTML, on ajoute donc la vignette juste après (lecture différée).
        const insertSelectedPhoto = function () {
            const dynamic = quickRoot.querySelector('#etb-quick-dynamic-bar-content');
            if (!dynamic || dynamic.querySelector('.etb-bar-col-img')) return;

            const info = ctx.selectedCar;
            if (!info) return;

            // Le type de véhicule (pastille de la carte) devient un sur-titre au-dessus
            // du nom dans la carte de confirmation.
            const selectedCard = quickRoot.querySelector('.etb-quick-car-item.selected');
            const typeEl = selectedCard ? selectedCard.querySelector('.etb-quick-car-type') : null;
            const typeText = typeEl ? typeEl.textContent.trim() : '';
            const col1 = dynamic.querySelector('.etb-bar-col1');
            if (typeText && col1 && !col1.querySelector('.etb-bar-type')) {
                const eyebrow = document.createElement('span');
                eyebrow.className = 'etb-bar-type';
                eyebrow.textContent = typeText;
                col1.insertBefore(eyebrow, col1.firstChild);
            }

            if (!info.img) return;

            const box = document.createElement('div');
            box.className = 'etb-bar-col-img';
            const img = document.createElement('img');
            img.src = info.img;
            img.alt = info.name || '';
            box.appendChild(img);
            dynamic.insertBefore(box, dynamic.firstChild);
        };

        /* Le récapitulatif n'a pas toujours le même contenu : aucune notice, la seule
           urgence ou la seule disponibilité limitée, photo présente ou non. Sa hauteur
           est donc mesurée puis publiée dans --etb-pc-panel-h-confirm : le panneau
           s'ajuste au contenu sans perdre sa transition de hauteur. */
        const fitSelectionHeight = function () {
            if (!hintPanel || !selectionEl || !hintPanel.classList.contains('is-car-selected')) return;

            const cs = window.getComputedStyle(selectionEl);
            const gap = parseFloat(cs.rowGap) || parseFloat(cs.gap) || 0;
            const padding = (parseFloat(cs.paddingTop) || 0) + (parseFloat(cs.paddingBottom) || 0);

            let total = padding;
            let count = 0;
            Array.prototype.forEach.call(selectionEl.children, function (child) {
                const h = child.getBoundingClientRect().height;
                if (h < 1) return; // notice masquée : elle ne prend aucune place
                total += h;
                count += 1;
            });
            if (count > 1) total += gap * (count - 1);

            // La carte de confirmation doit avoir été rendue pour que la mesure soit juste.
            if (total < 200) return;

            const max = window.matchMedia('(max-width: 768px)').matches ? 560 : 540;
            const height = Math.max(320, Math.min(max, Math.ceil(total) + 2));
            hintPanel.style.setProperty('--etb-pc-panel-h-confirm', height + 'px');
        };

        const syncSelection = function () {
            if (!hintPanel) return;

            // carCards est une NodeList (pas de .some) : on interroge directement le DOM.
            const hasSelection = !!quickRoot.querySelector('.etb-quick-car-item.selected');
            hintPanel.classList.toggle('is-car-selected', hasSelection);

            if (!hasSelection) return;

            window.setTimeout(insertSelectedPhoto, 0);
            window.requestAnimationFrame(fitSelectionHeight);
            window.setTimeout(fitSelectionHeight, 40);
            window.setTimeout(fitSelectionHeight, 260); // après la bascule des notices
        };
        ctx.pcSyncSelection = syncSelection;
        ctx.pcFitSelectionHeight = fitSelectionHeight;

        // Le contenu du récapitulatif évolue (notice affichée/masquée, photo chargée) :
        // on remesure à chaque changement plutôt qu'à une hauteur figée.
        if (window.ResizeObserver) {
            const fitObserver = new ResizeObserver(function () { fitSelectionHeight(); });
            [noticeWrapper, bookingBar].forEach(function (el) {
                if (el) fitObserver.observe(el);
            });
        }

        window.addEventListener('resize', fitSelectionHeight);

        carCards.forEach(function (card) {
            // 12-car-selection.js pose son propre écouteur sur la carte : le nôtre (sur la
            // carte aussi, enregistré après) s'exécute une fois l'état « selected » posé.
            card.addEventListener('click', function () { window.setTimeout(syncSelection, 0); });
        });

        // Écoute de toutes les modifications possibles du formulaire
        [pickupInput, dropoffInput, dateInput, timeInput].forEach(function (el) {
            if (!el) return;
            el.addEventListener('input', onFormEdited);
            el.addEventListener('change', onFormEdited);
        });
        // Le sélecteur d'heure n'émet pas d'événement « change » : il passe par triggerAutoTransferPrice(),
        // qui rappelle ctx.onFormEdited sur le Price Checker (voir 02-auto-price.js).
        // Durée (liste personnalisée), croix d'effacement et bascule Aller simple / À l'heure :
        quickRoot.querySelectorAll('.etb-custom-option, .etb-quick-clear-btn').forEach(function (el) {
            el.addEventListener('click', onFormEdited);
        });
        if (modeBtns) {
            modeBtns.forEach(function (btn) { btn.addEventListener('click', onFormEdited); });
        }

        /* ==================================================================
         * PANNEAU D'AIDE CONTEXTUELLE (#etb-pc-hint)
         * Le widget s'étend vers le bas avec une instruction propre au champ
         * qui vient d'être activé. 100 % côté variante : le template Transfer
         * n'a ni ce panneau ni ces écouteurs.
         * ================================================================== */
        const glassBar = quickRoot.querySelector('.etb-quick-glass-bar');

        if (glassBar && hintPanel) {
            const HINT_BY_COL = {
                'etb-quick-pickup-col':   'pickup',
                'etb-quick-dropoff-col':  'dropoff',
                'etb-quick-date-col':     'date',
                'etb-quick-time-col':     'time',
                'etb-quick-duration-col': 'duration'
            };

            const isDesktop = () => window.matchMedia && window.matchMedia('(min-width: 992px)').matches;
            const wantsReducedMotion = () => window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            // Le widget démarre replié. Il se déploie à la première interaction avec un champ,
            // puis reste ouvert (il accueillera les véhicules) : seule l'instruction change
            // quand on passe d'un champ à l'autre.
            let activeKey = hintPanel.getAttribute('data-active') || 'pickup';
            let revealed  = false;

            // Desktop uniquement : le WIDGET ENTIER (barre de champs + zone d'information)
            // est amené au centre de l'écran. scrollIntoView gère aussi les pages dont le
            // défilement se fait dans un conteneur plutôt que sur window.
            const centerWidget = function () {
                if (!isDesktop()) return;
                quickRoot.scrollIntoView({
                    behavior: wantsReducedMotion() ? 'auto' : 'smooth',
                    block: 'center',
                    inline: 'nearest'
                });
            };

            const reveal = function () {
                if (revealed) return;
                revealed = true;
                hintPanel.classList.add('is-open');
                glassBar.classList.add('etb-pc-bar-open');

                if (wantsReducedMotion()) {
                    window.requestAnimationFrame(centerWidget);
                    return;
                }

                // On recentre à la FIN de l'ouverture : la hauteur finale du widget est alors
                // connue, le centrage n'est donc pas décalé par l'animation.
                let done = false;
                const once = function () {
                    if (done) return;
                    done = true;
                    centerWidget();
                };

                hintPanel.addEventListener('transitionend', function (e) {
                    if (e.target === hintPanel && (e.propertyName === 'height' || e.propertyName === 'grid-template-rows')) once();
                });

                // Filet de sécurité si aucun transitionend n'est émis.
                window.setTimeout(once, 450);
            };

            // Exposé à onFleetShown / hideFleet : le panneau doit s'ouvrir aussi au clic sur
            // « Show Prices » quand le client n'a jamais focalisé un champ.
            ctx.pcRevealPanel = reveal;

            const setHint = function (key) {
                if (!key) return;
                reveal();
                if (key === activeKey) return;
                activeKey = key;
                hintPanel.setAttribute('data-active', key);
            };

            const keyFromEvent = function (target) {
                const col = target && target.closest ? target.closest('.etb-quick-col') : null;
                if (!col || !col.id) return null;
                return HINT_BY_COL[col.id] || null;
            };

            // focusin couvre la saisie clavier et le clic dans un champ ; click couvre les zones
            // qui ouvrent un sélecteur sans prendre le focus (date, heure, durée).
            glassBar.addEventListener('focusin', function (e) { setHint(keyFromEvent(e.target)); });
            glassBar.addEventListener('click', function (e) { setHint(keyFromEvent(e.target)); });
        }
    });
})(window.etbApp);
