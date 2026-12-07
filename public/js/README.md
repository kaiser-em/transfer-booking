# JavaScript du front — architecture

Le moteur front (anciennement un seul `booking-widget.js` de ~6000 lignes) est découpé **par fonction**.
Le comportement est strictement identique : le code a été déplacé, pas réécrit.

```
public/js/
├── core/                 socle partagé (chargé en premier)
│   ├── namespace.js      crée window.etbApp + chargeur de modules (handle WP « etb-booking-script »)
│   ├── error-shield.js   bouclier d'erreurs de scripts tiers
│   ├── utils.js          escapeHtml, etbT (i18n), etbMoney
│   ├── kymark-price.js   rendu du prix d'une carte véhicule Kymark
│   └── theme-detector.js détection du thème sombre / clair
├── quick/                widget de réservation rapide  [etb_transfer] et [etb_price_checker]
├── checkout/             page checkout                 [etb_checkout]
├── payment/              page de paiement              [etb_payment]
└── bootstrap/            démarrage (chargé en dernier)
    ├── start.js               lance les widgets au chargement du DOM
    ├── return-to-booking.js   sauvegarde avant « Return to Booking »
    └── checkout-persist.js    sauvegarde continue du checkout
```

## Variante Price Checker

`[etb_price_checker]` réutilise tout le dossier `quick/`. `quick/init.js` pose `ctx.isPriceChecker`
(attribut `data-etb-variant="price-checker"` sur la racine). Sur Transfer il vaut `false` et rien ne change.
Sur le Price Checker : la flotte est masquée au départ, jamais calculée automatiquement, révélée par
`ctx.onFleetShown` au clic sur « Show Prices » et re-masquée par `quick/16-price-checker.js` si un champ change.
Les gardes `ctx.isPriceChecker` se trouvent dans `02`, `04`, `06`, `08`, `09`, `10` et `15`.

## Comment ça marche

Chaque widget (`quick`, `checkout`, `payment`) est composé de **modules** numérotés (`01-dom.js`,
`02-…`) et d'un `init.js` qui est la table des matières : il liste les modules **dans leur ordre
d'exécution** (`PARTS`) puis les exécute avec un contexte partagé `ctx`.

```js
etbApp.quick.register('mon-module', function (ctx) {
    const { quickRoot, pickupInput } = ctx;   // éléments/fonctions publiés par les modules précédents
    const { escapeHtml } = etbApp.utils;       // helpers purs
    ...
    const maFonction = () => { ... };
    ctx.maFonction = maFonction;               // publier ce qu'un AUTRE module utilise
});
```

Règles à respecter :

1. **L'ordre compte.** Les modules s'exécutent dans l'ordre de `PARTS` (ordre d'origine du code). Un module
   ne peut lire à l'initialisation que ce que les modules précédents ont publié.
2. **Partage = `ctx`.** Ce qui est utilisé par un autre module doit être publié (`ctx.nom = nom;`
   juste après sa définition). Les variables réassignées partagées (ex. `ctx.currentMode`,
   `ctx.selectedCar`) se lisent/écrivent **toujours** via `ctx.` — ne jamais en faire une copie locale.
3. **Dans un callback** (clic, timer…), préférer `ctx.nom` pour une fonction définie dans un module
   *postérieur* (liaison tardive) ; les noms définis dans un module antérieur peuvent être destructurés.
4. Un module peut interrompre la chaîne en retournant `false` (ex. Stripe non configuré dans `payment/05`).
5. **Ajouter un module** : créer le fichier, l'ajouter dans `PARTS` du `init.js` du widget **et** dans la
   liste `$js_modules` de `elite-transfer-booking.php` (ordre identique).

## Chargement WordPress

`elite-transfer-booking.php` enqueue les fichiers en **chaîne de dépendances** (chaque fichier dépend du
précédent) : l'ordre est garanti même avec un plugin de cache/minification. Le premier fichier garde le
handle historique `etb-booking-script`, qui porte `etbAjax` et `etbI18n` (`wp_localize_script`).
