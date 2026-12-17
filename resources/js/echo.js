import Echo from 'laravel-echo';

import Pusher from 'pusher-js';
window.Pusher = Pusher;

window.Echo = new Echo({
    broadcaster: 'reverb',
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost: import.meta.env.VITE_REVERB_HOST,
    wsPort: import.meta.env.VITE_REVERB_PORT ?? 80,
    wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,
    forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',
    enabledTransports: ['ws', 'wss'],
});

/**
 * Een telefoon die op slot ging of even geen verbinding had, mist berichten.
 * Daarom laden we alle Livewire-onderdelen opnieuw zodra de verbinding terug is
 * of de app weer in beeld komt.
 */
let refreshAllComponents = () => {
    window.Livewire?.all().forEach((component) => component.$wire.$refresh());
};

let hasBeenConnected = false;

window.Echo.connector.pusher.connection.bind('state_change', ({ current }) => {
    if (current !== 'connected') {
        return;
    }

    if (hasBeenConnected) {
        refreshAllComponents();
    }

    hasBeenConnected = true;
});

document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') {
        refreshAllComponents();
    }
});

/**
 * Wie de app open heeft. Elke ingelogde pagina meldt zich aan; de chat laat het aantal en de namen zien.
 */
window.onlinePeople = [];

const announceOnline = (people) => {
    window.onlinePeople = people;
    window.dispatchEvent(new CustomEvent('online-changed', { detail: people }));
};

if (document.body?.hasAttribute('data-online-channel')) {
    window.Echo.join('online')
        .here((people) => announceOnline(people))
        .joining((person) => announceOnline([...window.onlinePeople.filter((other) => other.id !== person.id), person]))
        .leaving((person) => announceOnline(window.onlinePeople.filter((other) => other.id !== person.id)));
}
