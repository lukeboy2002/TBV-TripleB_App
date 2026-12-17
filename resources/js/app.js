/**
 * Echo exposes an expressive API for subscribing to channels and listening
 * for events that are broadcast by Laravel. Echo and event broadcasting
 * allow your team to quickly build robust real-time web applications.
 */

import './echo';

if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js'));
}

/**
 * Meldingen op je telefoon bij een nieuw chatbericht (Web Push).
 * Werkt in Chrome/Android en op de iPhone alleen als de app op het beginscherm staat.
 */
const urlBase64ToUint8Array = (base64) => {
    const padded = (base64 + '='.repeat((4 - (base64.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');

    return Uint8Array.from(atob(padded), (character) => character.charCodeAt(0));
};

/** Op dit toestel zelf uitgezet (of "Niet nu" gekozen): dan niet automatisch aanzetten en niet opnieuw vragen. */
const PUSH_OFF_KEY = 'tripleb-push-off';

window.pushToggle = (publicKey, wire) => ({
    notNow() {
        localStorage.setItem(PUSH_OFF_KEY, '1');
        this.canAsk = false;
    },

    supported: Boolean(publicKey) && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window,
    enabled: false,
    busy: false,
    blocked: false,
    canAsk: false,

    async init() {
        if (! this.supported) {
            return;
        }

        this.blocked = Notification.permission === 'denied';
        const registration = await navigator.serviceWorker.ready;
        let subscription = await registration.pushManager.getSubscription();

        // Standaard aan: had je al toestemming gegeven en heb je het op dit toestel niet zelf uitgezet, dan meteen aanmelden.
        if (! subscription && Notification.permission === 'granted' && localStorage.getItem(PUSH_OFF_KEY) === null) {
            subscription = await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlBase64ToUint8Array(publicKey) });
        }

        this.enabled = Boolean(subscription) && Notification.permission === 'granted';
        this.canAsk = ! this.enabled && Notification.permission === 'default' && localStorage.getItem(PUSH_OFF_KEY) === null;

        // Na een nieuwe sleutel of een andere login: de server weer bijwerken.
        if (this.enabled) {
            await wire.savePushSubscription(subscription.toJSON());
        }
    },

    async toggle() {
        if (this.busy || ! this.supported) {
            return;
        }

        this.busy = true;

        try {
            const registration = await navigator.serviceWorker.ready;
            const current = await registration.pushManager.getSubscription();

            if (this.enabled && current) {
                await wire.removePushSubscription(current.endpoint);
                await current.unsubscribe();
                localStorage.setItem(PUSH_OFF_KEY, '1');
                this.enabled = false;

                return;
            }

            const permission = await Notification.requestPermission();
            this.blocked = permission === 'denied';

            if (permission !== 'granted') {
                this.canAsk = false;

                return;
            }

            const subscription = current ?? await registration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: urlBase64ToUint8Array(publicKey),
            });

            await wire.savePushSubscription(subscription.toJSON());
            localStorage.removeItem(PUSH_OFF_KEY);
            this.enabled = true;
            this.canAsk = false;
        } finally {
            this.busy = false;
        }
    },
});

import { browserSupportsWebAuthn, startAuthentication, startRegistration } from '@simplewebauthn/browser';

window.browserSupportsWebAuthn = browserSupportsWebAuthn;
window.startAuthentication = startAuthentication;
window.startRegistration = startRegistration;

/**
 * Vraagt de browser om een passkey en verstuurt die naar de server.
 * Geeft een foutmelding terug, of null als het formulier verstuurd is.
 */
window.loginWithPasskey = async (form, responseInput, optionsUrl) => {
    if (! browserSupportsWebAuthn()) {
        return 'Deze browser ondersteunt geen passkeys.';
    }

    try {
        const response = await fetch(optionsUrl, { headers: { Accept: 'application/json' } });
        const credential = await startAuthentication({ optionsJSON: await response.json() });

        responseInput.value = JSON.stringify(credential);
        form.submit();

        return null;
    } catch (exception) {
        return passkeyErrorMessage(exception, 'Inloggen met passkey');
    }
};

/**
 * Begrijpelijke melding bij een mislukte passkey-actie.
 */
window.passkeyErrorMessage = (exception, action) => {
    console.error(exception);

    switch (exception?.name) {
        case 'NotAllowedError':
            return `${action} is afgebroken.`;
        case 'InvalidStateError':
            return 'Op dit apparaat staat al een passkey voor jou.';
        case 'SecurityError':
            return `${action} kan niet op dit adres (${window.location.hostname}). Open de app via het juiste adres.`;
        default:
            return `${action} is niet gelukt (${exception?.message ?? 'onbekende fout'}).`;
    }
};
