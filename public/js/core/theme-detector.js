/**
 * Elite Transfer Booking — Socle : détecteur de thème sombre / clair
 *
 * Extrait de booking-widget.js (lignes 165-235 de la version monolithique).
 * Exposé sous etbApp.initThemeDetector, appelé par bootstrap/start.js.
 */
(function (etbApp) {
    'use strict';

    // ==========================================================================
    // MOTEUR UNIVERSEL DE GESTION DARK / LIGHT MODE (INFAILLIBLE)
    // ==========================================================================
    etbApp.initThemeDetector = function () {

        const PRICE_CHECKER_SELECTOR = '#etb-quick-widget-app.etb-price-checker, [data-etb-variant="price-checker"]';
        const OTHER_WIDGET_SELECTOR  = '#etb-checkout-app, #etb-payment-page-app, .co-circuit-wrapper, #etb-quick-widget-app:not(.etb-price-checker):not([data-etb-variant="price-checker"])';

        const isPriceCheckerEl = (el) => !!(el && (el.classList.contains('etb-price-checker') || el.getAttribute('data-etb-variant') === 'price-checker'));
        const isPriceCheckerOnlyPage = () => !!document.querySelector(PRICE_CHECKER_SELECTOR) && !document.querySelector(OTHER_WIDGET_SELECTOR);

        const enforcePriceCheckerDark = () => {
            document.querySelectorAll(PRICE_CHECKER_SELECTOR).forEach(el => {
                if (el.getAttribute('data-etb-theme') !== 'dark') {
                    el.setAttribute('data-etb-theme', 'dark');
                }
                el.querySelectorAll('.etb-theme-toggle-btn').forEach(btn => btn.remove());
            });
            document.querySelectorAll('.flatpickr-calendar.etb-pc-calendar').forEach(cal => {
                if (cal.getAttribute('data-etb-theme') !== 'dark') {
                    cal.setAttribute('data-etb-theme', 'dark');
                }
            });
        };

        // 1. Détection intelligente du mode à appliquer (Price Checker verrouillé -> Manuel -> Système OS)
        const detectOptimalTheme = () => {
            if (isPriceCheckerOnlyPage()) return 'dark';

            const saved = localStorage.getItem('etb_theme_mode');
            if (saved === 'dark' || saved === 'light') return saved;

            // Le fond du widget est indépendant de la page hôte : on ne lit PLUS les
            // classes du thème WordPress. Défaut = préférence système, sinon VIP Dark.
            if (window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches) {
                return 'light';
            }

            return 'dark'; // Repli par défaut : VIP Dark Mode
        };

        // 2. Application de l'attribut au DOM (sur <html> et sur chaque conteneur ETB)
        const applyTheme = (themeName) => {
            const pcOnly = isPriceCheckerOnlyPage();
            const rootTheme = pcOnly ? 'dark' : themeName;

            // Applique au conteneur racine <html> pour que les popups globales comme .pac-container en profitent
            if (document.documentElement.getAttribute('data-etb-theme') !== rootTheme) {
                document.documentElement.setAttribute('data-etb-theme', rootTheme);
            }

            const targets = document.querySelectorAll('#etb-quick-widget-app, #etb-checkout-app, #etb-payment-page-app, .co-circuit-wrapper');
            targets.forEach(el => {
                const targetTheme = isPriceCheckerEl(el) ? 'dark' : themeName;
                if (el.getAttribute('data-etb-theme') !== targetTheme) {
                    el.setAttribute('data-etb-theme', targetTheme);
                }
            });

            enforcePriceCheckerDark();

            // Déclenche un événement global pour avertir tous les modules (y compris Stripe) du changement de thème
            document.dispatchEvent(new CustomEvent('etb_theme_changed', { detail: { theme: rootTheme } }));
        };

        // 3. Lancement immédiat
        applyTheme(detectOptimalTheme());

        // 4. Fonction d'attachement direct du clic sur les boutons
        const bindToggleButtons = () => {
            const buttons = document.querySelectorAll('.etb-theme-toggle-btn');
            buttons.forEach(btn => {
                if (btn.closest(PRICE_CHECKER_SELECTOR)) {
                    btn.remove();
                    return;
                }
                if (btn.dataset.bound) return; // Évite les doubles clics
                btn.dataset.bound = 'true';

                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();

                    if (isPriceCheckerOnlyPage()) {
                        applyTheme('dark');
                        return;
                    }

                    // Lecture du thème réellement appliqué (et non du seul stockage) puis inversion
                    const currentTheme = document.documentElement.getAttribute('data-etb-theme')
                        || localStorage.getItem('etb_theme_mode') || 'dark';
                    const nextTheme    = (currentTheme === 'dark') ? 'light' : 'dark';

                    localStorage.setItem('etb_theme_mode', nextTheme);
                    applyTheme(nextTheme);
                });
            });
        };

        bindToggleButtons();

        // 5. RADAR (MutationObserver) si le thème charge le widget en décalé ou tente de modifier data-etb-theme
        const themeObserver = new MutationObserver(() => {
            bindToggleButtons();
            enforcePriceCheckerDark();

            if (isPriceCheckerOnlyPage() && document.documentElement.getAttribute('data-etb-theme') !== 'dark') {
                applyTheme('dark');
                return;
            }

            const unstyledWidgets = document.querySelectorAll('#etb-quick-widget-app:not([data-etb-theme]), #etb-checkout-app:not([data-etb-theme]), #etb-payment-page-app:not([data-etb-theme])');
            if (unstyledWidgets.length > 0) {
                applyTheme(detectOptimalTheme());
            }
        });
        themeObserver.observe(document.documentElement, {
            childList: true,
            subtree: true,
            attributes: true,
            attributeFilter: ['data-etb-theme']
        });
    };
})(window.etbApp);
