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

    // Aligne ajax_url sur l'origine courante si seule la présence de www. ou le protocole (http/https) diffère
    // (évite les blocages CORS ou Mixed Content après mise en cache HTML).
    const resolveAjaxUrl = function () {
        const rawUrl = (typeof etbAjax !== 'undefined' && etbAjax.ajax_url) ? etbAjax.ajax_url : '/wp-admin/admin-ajax.php';
        if (typeof window === 'undefined' || !window.location) return rawUrl;
        try {
            const target = new URL(rawUrl, window.location.href);
            const loc = window.location;
            const stripWww = function (h) { return String(h || '').replace(/^www\./i, '').toLowerCase(); };
            if (target.origin !== loc.origin && stripWww(target.hostname) === stripWww(loc.hostname)) {
                return loc.origin + target.pathname + target.search;
            }
            return target.href;
        } catch (e) {
            return rawUrl;
        }
    };

    const createAjaxError = function (kind, messageKey, extra) {
        const err = new Error(messageKey);
        err.kind = kind;
        err.messageKey = messageKey;
        if (extra && typeof extra === 'object') {
            Object.keys(extra).forEach(function (k) { err[k] = extra[k]; });
        }
        return err;
    };

    // Extrait un JSON WordPress valide même si un plugin tiers a émis un avertissement PHP avant la réponse.
    const tryParseWpJson = function (trimmed) {
        if (!trimmed) return null;
        try {
            return JSON.parse(trimmed);
        } catch (e) {
            const firstBrace = trimmed.indexOf('{');
            if (firstBrace > 0) {
                const candidate = trimmed.slice(firstBrace);
                try {
                    const parsed = JSON.parse(candidate);
                    if (parsed && typeof parsed === 'object' && typeof parsed.success === 'boolean') {
                        return parsed;
                    }
                } catch (e2) {}
            }
            return null;
        }
    };

    const classifyAjaxResponse = function (response, rawText) {
        const status = response ? response.status : 0;
        const trimmed = String(rawText == null ? '' : rawText).trim();

        if (!trimmed) {
            if (status === 403) {
                return { kind: 'nonce', status: 403, retryable: true };
            }
            return {
                kind: 'empty',
                status: status,
                retryable: true,
                suggestReload: false,
                messageKey: 'The server returned an empty response. Please try again.'
            };
        }

        // Réponse standard de WordPress check_ajax_referer() en échec : « -1 »
        if (trimmed === '-1') {
            return { kind: 'nonce', status: status || 403, retryable: true };
        }

        // Réponse standard d'admin-ajax.php si l'action n'est pas enregistrée : « 0 »
        if (trimmed === '0') {
            return {
                kind: 'server',
                status: status,
                retryable: false,
                suggestReload: true,
                messageKey: 'The booking service is temporarily unavailable. Please reload the page and try again.'
            };
        }

        const parsed = tryParseWpJson(trimmed);
        if (parsed && typeof parsed === 'object' && typeof parsed.success === 'boolean') {
            if (parsed.success === false && parsed.data && parsed.data.code === 'invalid_nonce') {
                return { kind: 'nonce', status: status || 403, json: parsed, retryable: true };
            }
            return { kind: 'json', status: status, json: parsed };
        }

        const looksHtml = !!(response && response.redirected) || /^<|<!doctype|<html|wp-login\.php/i.test(trimmed);
        if (looksHtml) {
            return {
                kind: 'html_or_redirect',
                status: status,
                retryable: status >= 500,
                suggestReload: status < 500,
                messageKey: status >= 500
                    ? 'The server encountered a temporary error. Please try again in a few moments.'
                    : 'Your session was interrupted or blocked by security. Please reload the page and try again.'
            };
        }

        if (status === 403) {
            return { kind: 'nonce', status: 403, retryable: true };
        }

        if (status >= 500 || status === 408) {
            return {
                kind: 'server_5xx',
                status: status,
                retryable: true,
                suggestReload: false,
                messageKey: 'The server encountered a temporary error. Please try again in a few moments.'
            };
        }

        return {
            kind: 'non_json',
            status: status,
            retryable: false,
            suggestReload: true,
            messageKey: 'Unexpected server response. Please reload the page and try again.'
        };
    };

    const fetchWithTimeout = function (url, fetchOptions, timeoutMs) {
        const hasAbort = typeof AbortController !== 'undefined';
        const controller = hasAbort ? new AbortController() : null;
        const timerId = (controller && timeoutMs > 0)
            ? window.setTimeout(function () { controller.abort(); }, timeoutMs)
            : null;
        const opts = controller ? Object.assign({}, fetchOptions, { signal: controller.signal }) : fetchOptions;

        return fetch(url, opts).finally(function () {
            if (timerId !== null) window.clearTimeout(timerId);
        });
    };

    const delayMs = function (ms) {
        return new Promise(function (resolve) { window.setTimeout(resolve, ms); });
    };

    let activeNonceRefresh = null;

    /**
     * Récupère un nouveau nonce WordPress via admin-ajax.php (bypass cache page / expiration 24h)
     * et met à jour `etbAjax.nonce` en mémoire. Mutualise les appels simultanés.
     */
    const refreshNonce = function () {
        if (activeNonceRefresh) return activeNonceRefresh;

        const fd = new FormData();
        fd.append('action', 'etb_refresh_nonce');

        activeNonceRefresh = fetchWithTimeout(resolveAjaxUrl(), {
            method: 'POST',
            body: fd,
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        }, 10000)
        .then(function (response) {
            return response.text().then(function (rawText) {
                return classifyAjaxResponse(response, rawText);
            });
        })
        .then(function (classified) {
            if (classified.kind === 'json' && classified.json.success && classified.json.data && classified.json.data.nonce) {
                if (typeof etbAjax !== 'undefined') {
                    etbAjax.nonce = classified.json.data.nonce;
                }
                return classified.json.data.nonce;
            }
            throw createAjaxError('session', 'Your session has expired. Please reload the page and try again.', {
                suggestReload: true,
                status: classified.status
            });
        })
        .catch(function (err) {
            if (err && err.kind) throw err;
            if (typeof navigator !== 'undefined' && navigator.onLine === false) {
                throw createAjaxError('offline', 'Connection lost. Please check your internet connection and try again.', { suggestReload: false });
            }
            throw createAjaxError('session', 'Your session has expired. Please reload the page and try again.', { suggestReload: true });
        })
        .finally(function () {
            activeNonceRefresh = null;
        });

        return activeNonceRefresh;
    };

    /**
     * Envoie une requête POST AJAX WordPress avec détection des réponses non-JSON,
     * renouvellement automatique du nonce expiré et relance transparente sur erreur transitoire.
     *
     * @param {string} action Nom de l'action WordPress (ex: 'etb_create_quote')
     * @param {Function} buildFormData Callback recevant le nonce courant et retournant un FormData
     * @param {Object} [options] { timeoutMs?: number }
     * @returns {Promise<Object>} Réponse JSON WordPress ({ success, data })
     */
    const ajaxPost = function (action, buildFormData, options) {
        const timeoutMs = (options && options.timeoutMs) ? options.timeoutMs : 25000;
        let nonceRefreshed = false;
        let transientRetries = 0;

        const attempt = function () {
            const currentNonce = (typeof etbAjax !== 'undefined' && etbAjax.nonce) ? etbAjax.nonce : '';
            const body = buildFormData(currentNonce);
            if (typeof FormData !== 'undefined' && body instanceof FormData) {
                if (action && !body.has('action')) body.set('action', action);
                body.set('nonce', currentNonce);
            }

            return fetchWithTimeout(resolveAjaxUrl(), {
                method: 'POST',
                body: body,
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            }, timeoutMs)
            .then(function (response) {
                return response.text().then(function (rawText) {
                    return classifyAjaxResponse(response, rawText);
                });
            }, function (networkErr) {
                if (typeof navigator !== 'undefined' && navigator.onLine === false) {
                    throw createAjaxError('offline', 'Connection lost. Please check your internet connection and try again.', { suggestReload: false });
                }
                if (transientRetries < 1) {
                    transientRetries++;
                    return delayMs(600).then(attempt);
                }
                const isTimeout = networkErr && networkErr.name === 'AbortError';
                throw createAjaxError(
                    isTimeout ? 'timeout' : 'network',
                    isTimeout ? 'The server is taking too long to respond. Please try again.' : 'Connection error. Please check your internet connection and try again.',
                    { suggestReload: false }
                );
            })
            .then(function (classified) {
                if (classified.kind === 'json') {
                    return classified.json;
                }
                if (classified.kind === 'nonce') {
                    if (!nonceRefreshed) {
                        nonceRefreshed = true;
                        return refreshNonce().then(attempt);
                    }
                    throw createAjaxError('session', 'Your session has expired. Please reload the page and try again.', {
                        suggestReload: true,
                        status: classified.status
                    });
                }
                if (classified.retryable && transientRetries < 1) {
                    transientRetries++;
                    return delayMs(600).then(attempt);
                }
                throw createAjaxError(
                    classified.kind || 'error',
                    classified.messageKey || 'Unexpected server response. Please reload the page and try again.',
                    {
                        suggestReload: !!classified.suggestReload,
                        status: classified.status
                    }
                );
            });
        };

        return attempt();
    };

    etbApp.utils.escapeHtml = escapeHtml;
    etbApp.utils.etbT = etbT;
    etbApp.utils.etbMoney = etbMoney;
    etbApp.utils.refreshNonce = refreshNonce;
    etbApp.utils.ajaxPost = ajaxPost;
})(window.etbApp);
