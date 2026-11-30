/**
 * Elite Transfer Booking — Socle : utilitaires purs
 *
 * escapeHtml (échappement HTML), etbT (traduction EN→FR via etbI18n), etbMoney (montants).
 * Extrait de booking-widget.js (lignes 25-47 de la version monolithique).
 */
(function (etbApp) {
    'use strict';

    // Neutralise toute valeur interpolée dans du HTML (adresses, noms, données sessionStorage…)
    const escapeHtml = function (value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (ch) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
        });
    };

    // Traduction légère : dictionnaire EN→FR injecté via wp_localize_script (etbI18n).
    // Hors français, ou clé absente, le texte anglais source est retourné tel quel.
    const etbT = function (text) {
        if (typeof etbI18n !== 'undefined' && etbI18n.lang === 'fr' && etbI18n.fr && etbI18n.fr[text]) {
            return etbI18n.fr[text];
        }
        return text;
    };

    // Montant à 2 décimales, séparateur local (virgule en FR).
    const etbMoney = function (value) {
        const n = Number(value);
        const safe = isFinite(n) ? n : 0;
        const str = (Math.round(safe * 100) / 100).toFixed(2);
        return (typeof etbI18n !== 'undefined' && etbI18n.lang === 'fr') ? str.replace('.', ',') : str;
    };

    etbApp.utils.escapeHtml = escapeHtml;
    etbApp.utils.etbT = etbT;
    etbApp.utils.etbMoney = etbMoney;
})(window.etbApp);
