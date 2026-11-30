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

        // 1. Détection intelligente du mode à appliquer (Manuel -> Thème du site -> Système OS)
        const detectOptimalTheme = () => {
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
            // Applique au conteneur racine <html> pour que les popups globales comme .pac-container en profitent
            document.documentElement.setAttribute('data-etb-theme', themeName);


            const targets = document.querySelectorAll('#etb-quick-widget-app, #etb-checkout-app, #etb-payment-page-app, .co-circuit-wrapper');
            targets.forEach(el => {
                el.setAttribute('data-etb-theme', themeName);
            });

            // Déclenche un événement global pour avertir tous les modules (y compris Stripe) du changement de thème
            document.dispatchEvent(new CustomEvent('etb_theme_changed', { detail: { theme: themeName } }));
        };

        // 3. Lancement immédiat
        applyTheme(detectOptimalTheme());

        // 4. Fonction d'attachement direct du clic sur les boutons
        const bindToggleButtons = () => {
            const buttons = document.querySelectorAll('.etb-theme-toggle-btn');
            buttons.forEach(btn => {
                if (btn.dataset.bound) return; // Évite les doubles clics
                btn.dataset.bound = 'true';

                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();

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

        // 5. RADAR (MutationObserver) si le thème charge le widget en décalé
        const themeObserver = new MutationObserver(() => {
            bindToggleButtons();
            const unstyledWidgets = document.querySelectorAll('#etb-quick-widget-app:not([data-etb-theme]), #etb-checkout-app:not([data-etb-theme]), #etb-payment-page-app:not([data-etb-theme])');
            if (unstyledWidgets.length > 0) {
                applyTheme(detectOptimalTheme());
            }
        });
        themeObserver.observe(document.body, { childList: true, subtree: true });
    };
})(window.etbApp);
