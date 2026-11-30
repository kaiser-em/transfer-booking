/**
 * Elite Transfer Booking — Socle : espace de noms et chargeur de modules
 *
 * Ce fichier est chargé EN PREMIER (handle WordPress « etb-booking-script », celui qui reçoit
 * etbAjax / etbI18n via wp_localize_script).
 *
 * Il crée l'unique objet global `window.etbApp` :
 *   etbApp.utils      helpers purs partagés (escapeHtml, etbT, etbMoney, renderKymarkPrice)
 *   etbApp.quick      modules du widget rapide   [etb_transfer]
 *   etbApp.checkout   modules de la page checkout [etb_checkout]
 *   etbApp.payment    modules de la page paiement [etb_payment]
 *   etbApp.runParts   exécute les modules d'un widget dans l'ordre déclaré par son init.js
 *
 * Un « module » (part) est une fonction enregistrée par `etbApp.<widget>.register(nom, fn)`.
 * Elle reçoit le contexte partagé du widget (`ctx`) et s'exécute une seule fois à l'initialisation.
 */
(function () {
    'use strict';

    const etbApp = window.etbApp = window.etbApp || {};
    etbApp.utils = etbApp.utils || {};

    const defineWidget = function (widget) {
        const parts = {};
        return {
            parts: parts,
            register: function (name, fn) {
                if (parts[name]) {
                    console.warn('ETB: module "' + widget + '/' + name + '" enregistré deux fois (le dernier est conservé).');
                }
                parts[name] = fn;
            }
        };
    };

    etbApp.quick    = defineWidget('quick');
    etbApp.checkout = defineWidget('checkout');
    etbApp.payment  = defineWidget('payment');

    /**
     * Exécute les modules d'un widget dans l'ordre exact de `order`.
     * - Vérifie d'abord que TOUS les modules sont présents (un fichier JS manquant ne doit pas
     *   laisser un widget à moitié initialisé).
     * - Un module qui retourne `false` interrompt la chaîne (équivalent du `return` d'origine).
     */
    etbApp.runParts = function (widget, order, ctx) {
        const parts = etbApp[widget].parts;
        const missing = order.filter(function (name) { return typeof parts[name] !== 'function'; });
        if (missing.length) {
            throw new Error('ETB: module(s) JS manquant(s) pour "' + widget + '" : ' + missing.join(', '));
        }
        for (let i = 0; i < order.length; i++) {
            if (parts[order[i]](ctx) === false) {
                return false;
            }
        }
        return true;
    };
})();
