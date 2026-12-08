/**
 * Echo exposes an expressive API for subscribing to channels and listening
 * for events that are broadcast by Laravel. Echo and event broadcasting
 * allow your team to quickly build robust real-time web applications.
 */

import './echo';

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
        return exception?.name === 'NotAllowedError'
            ? 'Inloggen met passkey is afgebroken.'
            : 'Inloggen met passkey is niet gelukt.';
    }
};
