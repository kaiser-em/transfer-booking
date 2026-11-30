/**
 * Elite Transfer Booking — Checkout : références DOM du formulaire
 *
 * Champs de la course, passager, réservant, compteurs (passagers, bagages, sièges) et champs carte.
 *
 * Extrait de booking-widget.js (initCheckoutApp, lignes 3252-3320 de la version monolithique).
 * Contexte partagé : voir checkout/init.js.
 */
(function (etbApp) {
    'use strict';

    etbApp.checkout.register('dom', function (ctx) {
        const { checkoutRoot } = ctx;

        // 1. Éléments du formulaire et panneaux
        const formEl          = checkoutRoot.querySelector('#etb-checkout-form');
        ctx.formEl = formEl;
        const submitBtn       = checkoutRoot.querySelector('#etb-chk-submit-btn');
        ctx.submitBtn = submitBtn;
        const submitText      = checkoutRoot.querySelector('#etb-chk-submit-text');
        ctx.submitText = submitText;
        const submitQuoteBtn  = checkoutRoot.querySelector('#etb-chk-submit-quote-btn');
        ctx.submitQuoteBtn = submitQuoteBtn;
        const whatsappBtn     = checkoutRoot.querySelector('#etb-chk-whatsapp-btn');
        ctx.whatsappBtn = whatsappBtn;
        const submitQuoteText = submitQuoteBtn ? submitQuoteBtn.querySelector('span') : null;
        ctx.submitQuoteText = submitQuoteText;
        const feedbackEl      = checkoutRoot.querySelector('#etb-chk-feedback');
        ctx.feedbackEl = feedbackEl;

        const step1Panel      = checkoutRoot.querySelector('#etb-chk-step-1');
        ctx.step1Panel = step1Panel;
        const step2Panel      = checkoutRoot.querySelector('#etb-chk-step-2');
        ctx.step2Panel = step2Panel;
        const backToStep1Btn  = checkoutRoot.querySelector('#etb-chk-back-to-step1');
        ctx.backToStep1Btn = backToStep1Btn;

        // Champs cachés de la course
        const modeInput       = checkoutRoot.querySelector('#etb-chk-mode');
        ctx.modeInput = modeInput;
        const pickupInput     = checkoutRoot.querySelector('#etb-chk-pickup');
        ctx.pickupInput = pickupInput;
        const dropoffInput    = checkoutRoot.querySelector('#etb-chk-dropoff');
        ctx.dropoffInput = dropoffInput;
        const durationInput   = checkoutRoot.querySelector('#etb-chk-duration');
        ctx.durationInput = durationInput;
        const dateInput       = checkoutRoot.querySelector('#etb-chk-date');
        ctx.dateInput = dateInput;
        const timeInput       = checkoutRoot.querySelector('#etb-chk-time');
        ctx.timeInput = timeInput;
        const vehicleIdInput  = checkoutRoot.querySelector('#etb-chk-vehicle-id');
        ctx.vehicleIdInput = vehicleIdInput;
        const priceInput      = checkoutRoot.querySelector('#etb-chk-price');
        ctx.priceInput = priceInput;

        // Champs passager
        const firstNameInput  = checkoutRoot.querySelector('#etb-passenger-first-name');
        ctx.firstNameInput = firstNameInput;
        const lastNameInput   = checkoutRoot.querySelector('#etb-passenger-last-name');
        ctx.lastNameInput = lastNameInput;
        const pickupSignInput = checkoutRoot.querySelector('#etb-pickup-sign');
        ctx.pickupSignInput = pickupSignInput;
        const airportCard     = checkoutRoot.querySelector('#etb-chk-airport-card');
        ctx.airportCard = airportCard;
        const occasionCard    = checkoutRoot.querySelector('#etb-chk-occasion-card');
        ctx.occasionCard = occasionCard;
        const occasionSelect     = checkoutRoot.querySelector('#etb-chk-occasion-select');
        ctx.occasionSelect = occasionSelect;
        const phoneInputEl    = checkoutRoot.querySelector('#etb-passenger-phone');
        ctx.phoneInputEl = phoneInputEl;
        const bookerPhoneInputEl = checkoutRoot.querySelector('#etb-booker-phone');
        ctx.bookerPhoneInputEl = bookerPhoneInputEl;

        // Bascule Myself vs Guest
        const toggleMyself    = checkoutRoot.querySelector('#etb-toggle-myself');
        ctx.toggleMyself = toggleMyself;
        const toggleGuest     = checkoutRoot.querySelector('#etb-toggle-guest');
        ctx.toggleGuest = toggleGuest;
        const guestFields     = checkoutRoot.querySelector('#etb-guest-booker-fields');
        ctx.guestFields = guestFields;

        // Compteurs passagers, bagages et sièges enfants
        const paxMinusBtn     = checkoutRoot.querySelector('.etb-pax-minus');
        ctx.paxMinusBtn = paxMinusBtn;
        const paxPlusBtn      = checkoutRoot.querySelector('.etb-pax-plus');
        ctx.paxPlusBtn = paxPlusBtn;
        const paxInputEl      = checkoutRoot.querySelector('#etb-chk-pax-input');
        ctx.paxInputEl = paxInputEl;
        const paxHint         = checkoutRoot.querySelector('#etb-chk-max-pax-hint');
        ctx.paxHint = paxHint;

        const bagMinusBtn     = checkoutRoot.querySelector('.etb-bag-minus');
        ctx.bagMinusBtn = bagMinusBtn;
        const bagPlusBtn      = checkoutRoot.querySelector('.etb-bag-plus');
        ctx.bagPlusBtn = bagPlusBtn;
        const bagInputEl      = checkoutRoot.querySelector('#etb-chk-bag-input');
        ctx.bagInputEl = bagInputEl;
        const bagHint         = checkoutRoot.querySelector('#etb-chk-max-bag-hint');
        ctx.bagHint = bagHint;

        const cabinBagMinusBtn = checkoutRoot.querySelector('.etb-cabin-bag-minus');
        ctx.cabinBagMinusBtn = cabinBagMinusBtn;
        const cabinBagPlusBtn  = checkoutRoot.querySelector('.etb-cabin-bag-plus');
        ctx.cabinBagPlusBtn = cabinBagPlusBtn;
        const cabinBagInputEl  = checkoutRoot.querySelector('#etb-chk-cabin-bag-input');
        ctx.cabinBagInputEl = cabinBagInputEl;

        const seatMinusBtn    = checkoutRoot.querySelector('.etb-seat-minus');
        ctx.seatMinusBtn = seatMinusBtn;
        const seatPlusBtn     = checkoutRoot.querySelector('.etb-seat-plus');
        ctx.seatPlusBtn = seatPlusBtn;
        const seatInput       = checkoutRoot.querySelector('#etb-chk-baby-seats');
        ctx.seatInput = seatInput;

        const boosterMinusBtn = checkoutRoot.querySelector('.etb-booster-minus');
        ctx.boosterMinusBtn = boosterMinusBtn;
        const boosterPlusBtn  = checkoutRoot.querySelector('.etb-booster-plus');
        ctx.boosterPlusBtn = boosterPlusBtn;
        const boosterInput    = checkoutRoot.querySelector('#etb-chk-booster-seats');
        ctx.boosterInput = boosterInput;
   // Champs de carte bancaire & Initialisation Stripe
        // Note (#17 revert) : ces 3 variables ciblent des sélecteurs qui n'existent
        // pas dans le template (Stripe Elements est utilisé). Les querySelector
        // retournent null → les blocs `if (cardNumInput)` plus bas sont inertes.
        // MAIS leur suppression totale (déclaration + tous les if) est trop risquée
        // pour un gain cosmétique → on les laisse en place.
        const cardNumInput    = checkoutRoot.querySelector('#etb-card-number');
        ctx.cardNumInput = cardNumInput;
        const cardExpInput    = checkoutRoot.querySelector('#etb-card-expiry');
        ctx.cardExpInput = cardExpInput;
        const cardCvcInput    = checkoutRoot.querySelector('#etb-card-cvc');
        ctx.cardCvcInput = cardCvcInput;
        const cardBrandBadges = checkoutRoot.querySelectorAll('.etb-brand-badge');
        ctx.cardBrandBadges = cardBrandBadges;
    });
})(window.etbApp);
