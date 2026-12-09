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

        // Price Checker : verrouillé exclusivement en Dark Mode (aucun basculement possible).
        quickRoot.setAttribute('data-etb-theme', 'dark');
        quickRoot.querySelectorAll('.etb-theme-toggle-btn').forEach(function (btn) { btn.remove(); });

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

            // Mobile : le panneau s'ouvre pour les véhicules, la barre de champs se replie.
            if (typeof ctx.pcEnterFleetMode === 'function') ctx.pcEnterFleetMode();

            if (typeof ctx.pcRevealPanel === 'function') ctx.pcRevealPanel();

            // La grille n'a pas la même hauteur que les instructions : on remesure une
            // fois les cartes rendues (puis après l'injection des prix).
            const fitSoon = function () {
                if (typeof ctx.pcFitPanelHeight === 'function') ctx.pcFitPanelHeight();
            };
            window.requestAnimationFrame(fitSoon);
            window.setTimeout(fitSoon, 60);
            window.setTimeout(fitSoon, 320);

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

            // Mobile : la zone étendue se referme avec la flotte.
            if (typeof ctx.pcCollapsePanel === 'function') ctx.pcCollapsePanel();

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

        /* Les étapes du panneau n'ont pas le même volume : la grille des véhicules tient
           sur plusieurs lignes, et le récapitulatif dépend de la photo, des notices et de
           l'itinéraire. On mesure donc le contenu réel de l'étape affichée, puis on publie
           sa hauteur : le panneau s'ajuste au contenu au lieu de faire défiler un cadre
           trop court. Seule limite : la place disponible dans la fenêtre, pour que le
           panneau ne descende jamais sous le bas de l'écran. */
        const PANEL_MIN_H = 320;

        // Marge de sécurité : les 2px de bordure du verre (haut + bas) plus 2px
        // d'arrondi. Sans elle, le contenu dépassait de quelques pixels et une
        // barre de défilement apparaissait dans le panneau.
        const panelChrome = 6;

        // Plafond : la fenêtre elle-même (le panneau peut ainsi occuper tout l'écran,
        // le défilement se fait alors par la page, jamais dans un cadre trop court).
        const panelRoom = function () {
            return Math.max(PANEL_MIN_H, Math.round(window.innerHeight - 32));
        };

        // Pendant la lecture, les conteneurs reprennent leur hauteur naturelle
        // (voir .is-measuring dans la feuille de style) : on lit le contenu, pas le cadre.
        const measure = function (read) {
            hintPanel.classList.add('is-measuring');
            const value = read();
            hintPanel.classList.remove('is-measuring');
            return value;
        };

        const fitPanelHeight = function () {
            if (!hintPanel || !hintPanel.classList.contains('is-open')) return;

            const isSelection = hintPanel.classList.contains('is-car-selected');

            // Étape 3 — récapitulatif du véhicule choisi.
            if (isSelection) {
                if (!selectionEl) return;
                const content = measure(function () { return selectionEl.offsetHeight; });

                // La carte de confirmation doit avoir été rendue pour que la mesure soit juste.
                if (content < 200) return;

                const height = Math.max(PANEL_MIN_H, Math.min(panelRoom(), Math.ceil(content) + panelChrome));
                hintPanel.style.setProperty('--etb-pc-panel-h-confirm', height + 'px');
                return;
            }

            // Étape 2 — grille des véhicules.
            if (!fleetSection || fleetSection.style.display === 'none') return;

            const content = measure(function () {
                const cs = window.getComputedStyle(hintInner);
                const pad = (parseFloat(cs.paddingTop) || 0) + (parseFloat(cs.paddingBottom) || 0);
                return fleetSection.scrollHeight + pad;
            });
            if (content < 100) return;

            const height = Math.max(PANEL_MIN_H, Math.min(panelRoom(), Math.ceil(content) + panelChrome));
            hintPanel.style.setProperty('--etb-pc-panel-h', height + 'px');
        };
        ctx.pcFitPanelHeight = fitPanelHeight;
        ctx.pcFitSelectionHeight = fitPanelHeight; // compat

        const syncSelection = function () {
            if (!hintPanel) return;

            // carCards est une NodeList (pas de .some) : on interroge directement le DOM.
            const hasSelection = !!quickRoot.querySelector('.etb-quick-car-item.selected');
            hintPanel.classList.toggle('is-car-selected', hasSelection);

            if (!hasSelection) {
                // Retour à la grille : la hauteur de l'étape 2 est reprise en compte.
                window.requestAnimationFrame(fitPanelHeight);
                return;
            }

            window.setTimeout(insertSelectedPhoto, 0);
            window.requestAnimationFrame(fitPanelHeight);
            window.setTimeout(fitPanelHeight, 40);
            window.setTimeout(fitPanelHeight, 260); // après la bascule des notices
        };
        ctx.pcSyncSelection = syncSelection;

        // Le contenu évolue (notice affichée/masquée, photo chargée, titre de la grille
        // sur plusieurs lignes) : on remesure à chaque changement plutôt qu'à une hauteur figée.
        if (window.ResizeObserver) {
            const fitObserver = new ResizeObserver(function () { fitPanelHeight(); });
            [noticeWrapper, bookingBar, fleetSection].forEach(function (el) {
                if (el) fitObserver.observe(el);
            });
        }

        window.addEventListener('resize', fitPanelHeight);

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

            const isDesktop = () => window.matchMedia && window.matchMedia('(min-width: 991px)').matches;
            const isMobileView = () => window.matchMedia && window.matchMedia('(max-width: 990px)').matches;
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
                // Sur mobile, les champs vivent dans l'accordéon : le panneau ne se déplie
                // que pour accueillir la flotte ou le récapitulatif, jamais les instructions.
                if (isMobileView() && !hintPanel.classList.contains('is-fleet-open') && !hintPanel.classList.contains('is-car-selected')) return;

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

            // Ferme la zone étendue sur mobile (flotte masquée après édition d'un champ).
            ctx.pcCollapsePanel = function () {
                if (!isMobileView()) return;
                if (!hintPanel.classList.contains('is-open')) return;
                hintPanel.classList.remove('is-open');
                glassBar.classList.remove('etb-pc-bar-open');
                revealed = false;
            };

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
        /* ==================================================================
         * BARRE MINIMALE « EDIT TRIP DETAILS » — MOBILE UNIQUEMENT (≤ 990 px)
         *
         * Dès que les véhicules s'affichent, la barre de champs se replie en
         * une seule ligne : icône, « Edit trip details » et chevron. Un tap
         * déplie tous les champs pour les modifier (grid-template-rows
         * 0fr → 1fr), un second tap les replie. Le desktop garde sa barre
         * horizontale : tout est scopé au Price Checker et à ce breakpoint.
         * ================================================================== */
        const detailsToggle = quickRoot.querySelector('.etb-pc-details-toggle');
        const detailsPanel  = quickRoot.querySelector('#etb-pc-details');
        const detailsInner  = detailsPanel ? detailsPanel.querySelector('.etb-pc-details-inner') : null;
        const detailsMedia  = window.matchMedia ? window.matchMedia('(max-width: 990px)') : null;
        const isDetailsMobile = function () { return !detailsMedia || detailsMedia.matches; };
        const detailsReduced = function () {
            return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
        };

        if (glassBar && detailsToggle && detailsPanel && detailsInner) {
            let detailsTimer = null;

            const detailsIsOpen = function () {
                return glassBar.classList.contains('is-details-open');
            };

            // Replier la barre rend les champs invisibles : on retire le focus (clavier
            // mobile) et on ferme le calendrier, le sélecteur d'heure, la durée et les suggestions.
            const closeDetailsPickers = function () {
                if (document.activeElement && detailsPanel.contains(document.activeElement)) {
                    document.activeElement.blur();
                }
                if (ctx.flatpickrDate && typeof ctx.flatpickrDate.close === 'function') {
                    ctx.flatpickrDate.close();
                }
                if (typeof ctx.closeTimePopup === 'function') {
                    ctx.closeTimePopup('accordion collapsed');
                } else {
                    const popup = quickRoot.querySelector('#etb-quick-time-popup');
                    if (popup) {
                        popup.classList.remove('is-open');
                        popup.style.setProperty('display', 'none', 'important');
                        const timeField = quickRoot.querySelector('#etb-quick-time');
                        if (timeField) timeField.setAttribute('aria-expanded', 'false');
                    }
                }
                const durationSelectWrap = quickRoot.querySelector('#etb-duration-custom-select');
                if (durationSelectWrap) {
                    durationSelectWrap.classList.remove('is-open');
                }
                quickRoot.querySelectorAll('.etb-quick-suggestions-box').forEach(function (box) {
                    box.style.display = 'none';
                });
            };

            const stopDetailsTimer = function () {
                if (detailsTimer) {
                    window.clearTimeout(detailsTimer);
                    detailsTimer = null;
                }
            };

            const setDetailsOpen = function (open) {
                if (!isDetailsMobile()) return;
                if (detailsIsOpen() === open) return;

                detailsToggle.setAttribute('aria-expanded', open ? 'true' : 'false');

                if (!open) closeDetailsPickers();

                if (detailsReduced()) {
                    stopDetailsTimer();
                    glassBar.classList.remove('is-details-animating');
                    glassBar.classList.toggle('is-details-open', open);
                    return;
                }

                // Pendant l'animation le contenu est rogné ; une fois déplié il peut
                // déborder (suggestions d'adresses, calendrier, sélecteur d'heure).
                glassBar.classList.add('is-details-animating');
                glassBar.classList.toggle('is-details-open', open);

                stopDetailsTimer();
                detailsTimer = window.setTimeout(function () {
                    detailsTimer = null;
                    glassBar.classList.remove('is-details-animating');
                }, 520); // durée de la transition (0,45 s) + marge
            };

            // Appelé quand les véhicules s'affichent : la barre passe en mode minimal.
            // L'état est conservé ensuite : modifier un champ masque les prix, la barre
            // reste compacte (aucun saut de mise en page pendant la saisie).
            ctx.pcEnterFleetMode = function () {
                if (!isDetailsMobile()) return;
                glassBar.classList.add('is-fleet-mode');
                closeDetailsPickers();
                setDetailsOpen(false);
                detailsToggle.setAttribute('aria-expanded', detailsIsOpen() ? 'true' : 'false');
            };

            // Changement de breakpoint (rotation, redimensionnement) : on remet la barre
            // dans l'état attendu pour la largeur réelle.
            const syncDetailsForViewport = function () {
                if (!isDetailsMobile()) {
                    stopDetailsTimer();
                    glassBar.classList.remove('is-details-animating');
                    detailsToggle.setAttribute('aria-expanded', 'false');
                    return;
                }

                if (fleetSection && fleetSection.style.display !== 'none') {
                    ctx.pcEnterFleetMode();
                    return;
                }

                // Flotte masquée : la barre redevient éditable d'emblée et l'aide se referme sur mobile.
                stopDetailsTimer();
                glassBar.classList.remove('is-fleet-mode', 'is-details-animating', 'is-details-open');
                detailsToggle.setAttribute('aria-expanded', 'false');
                if (typeof ctx.pcCollapsePanel === 'function') ctx.pcCollapsePanel();
            };

            detailsToggle.addEventListener('click', function (e) {
                if (!isDetailsMobile()) return;
                e.preventDefault();
                e.stopPropagation();
                setDetailsOpen(!detailsIsOpen());
            });

            if (detailsMedia) {
                if (typeof detailsMedia.addEventListener === 'function') {
                    detailsMedia.addEventListener('change', syncDetailsForViewport);
                } else if (typeof detailsMedia.addListener === 'function') {
                    detailsMedia.addListener(syncDetailsForViewport);
                }
            }
        }

        /* ==================================================================
         * CALENDRIER FLATPICKR — EFFET GLASS & POSITIONNEMENT COHÉRENT
         * Balise le calendrier du Price Checker (.etb-pc-calendar) sans
         * toucher celui du widget [etb_transfer], et recale sa position sur
         * petits écrans (écrase les coordonnées figées héritées de transfer).
         * ================================================================== */
        const fpCal = ctx.flatpickrDate;
        const pcDateCol = quickRoot.querySelector('#etb-quick-date-col');
        if (fpCal && fpCal.calendarContainer) {
            const calEl = fpCal.calendarContainer;
            calEl.classList.add('etb-pc-calendar');
            calEl.setAttribute('data-etb-theme', 'dark');
            fpCal.config.position = 'below';

            const positionPcCalendar = function () {
                if (!fpCal.isOpen) return;
                const anchor = pcDateCol || dateInput;
                if (!anchor) return;

                const rect    = anchor.getBoundingClientRect();
                const calW    = calEl.offsetWidth || 316;
                const scrollX = window.scrollX || window.pageXOffset || 0;
                const scrollY = window.scrollY || window.pageYOffset || 0;
                const vw      = document.documentElement.clientWidth || window.innerWidth;
                const margin  = 12;
                const gap     = 10;

                // Mobile / tablette : centré sous le champ Date ; desktop : aligné à gauche.
                let leftVp = (vw <= 990)
                    ? (rect.left + (rect.width - calW) / 2)
                    : rect.left;
                leftVp = Math.max(margin, Math.min(leftVp, vw - calW - margin));

                // Toujours sous le champ Date, jamais au-dessus (cohérent avec le Time Picker).
                const topVp = rect.bottom + gap;

                calEl.style.setProperty('top', Math.round(topVp + scrollY) + 'px', 'important');
                calEl.style.setProperty('left', Math.round(leftVp + scrollX) + 'px', 'important');
                calEl.style.setProperty('right', 'auto', 'important');
            };

            const schedulePosition = function () {
                window.requestAnimationFrame(positionPcCalendar);
            };

            fpCal.config.onOpen = Array.isArray(fpCal.config.onOpen) ? fpCal.config.onOpen : [];
            fpCal.config.onOpen.push(schedulePosition);

            fpCal.config.onMonthChange = Array.isArray(fpCal.config.onMonthChange) ? fpCal.config.onMonthChange : [];
            fpCal.config.onMonthChange.push(schedulePosition);

            fpCal.config.onYearChange = Array.isArray(fpCal.config.onYearChange) ? fpCal.config.onYearChange : [];
            fpCal.config.onYearChange.push(schedulePosition);

            window.addEventListener('resize', positionPcCalendar);
        }
    });
})(window.etbApp);
