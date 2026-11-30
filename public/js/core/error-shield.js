/**
 * Elite Transfer Booking — Socle : bouclier d'erreurs tierces
 *
 * Extrait de booking-widget.js (lignes 8-23 de la version monolithique).
 */
(function () {
    'use strict';
    // Bouclier ciblé : ignore UNIQUEMENT l'erreur spécifique d'un script tiers
    // "Cannot set properties of null (setting 'href')" sur window.onload.
    // Ne masque PAS les autres erreurs pour ne pas cacher de vrais bugs.
    // Utilise addEventListener pour ne pas écraser d'autres handlers.
    window.addEventListener('error', function (e) {
        const msg = e.message || '';
        if (typeof msg === 'string' &&
            msg.includes("setting 'href'") &&
            (msg.includes("null") || msg.includes("Cannot set properties"))) {
            // Erreur tierce connue → on empêche le log console mais on ne stoppe pas le script
            e.preventDefault();
            // Optionnel : logger côté serveur pour traçabilité
            // console.warn('[ETB] Third-party error suppressed:', msg);
        }
        // Pour toutes les autres erreurs : on laisse passer (return false implicite)
    }, true); // capture phase pour intercepter avant les autres handlers
})();
