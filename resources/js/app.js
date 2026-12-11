/**
 * Echo exposes an expressive API for subscribing to channels and listening
 * for events that are broadcast by Laravel. Echo and event broadcasting
 * allow your team to quickly build robust real-time web applications.
 */

import './echo';

if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js'));
}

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
