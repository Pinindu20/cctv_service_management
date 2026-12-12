import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

const scheme = (import.meta.env.VITE_REVERB_SCHEME ?? 'http').toLowerCase();
const forceTLS = scheme === 'https';
const configuredPort = import.meta.env.VITE_REVERB_PORT
    ? Number(import.meta.env.VITE_REVERB_PORT)
    : (forceTLS ? 443 : 80);

const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

window.Echo = new Echo({
    broadcaster: 'reverb',
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost: import.meta.env.VITE_REVERB_HOST || window.location.hostname,
    wsPort: configuredPort,
    wssPort: configuredPort,
    forceTLS,
    enabledTransports: ['ws', 'wss'],
    authEndpoint: '/broadcasting/auth',
    auth: {
        headers: {
            'X-CSRF-TOKEN': csrfToken,
            'X-Requested-With': 'XMLHttpRequest',
        },
    },
});

if (window.axios) {
    window.axios.interceptors.request.use((config) => {
        const socketId = window.Echo?.socketId?.();
        if (socketId) {
            config.headers = config.headers || {};
            config.headers['X-Socket-ID'] = socketId;
        }
        return config;
    });
}
