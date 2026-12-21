// The settings come from the page's <meta name="broadcast-config">, never from a VITE_ variable: public/build is
// committed, so anything baked in here would ship one environment's settings to every other. Without the tag,
// window.Echo stays unset and the bell keeps itself right by polling. Reverb's socket goes to the page's own host and
// port, over TLS when the page is.
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

const raw = document.querySelector('meta[name="broadcast-config"]')?.content;
const config = raw ? JSON.parse(raw) : null;

if (config?.broadcaster === 'pusher') {
    window.Pusher = Pusher;
    window.Echo = new Echo({
        broadcaster: 'pusher',
        key: config.key,
        cluster: config.cluster,
        forceTLS: true,
        authEndpoint: '/broadcasting/auth',
    });
} else if (config?.broadcaster === 'reverb') {
    window.Pusher = Pusher;
    window.Echo = new Echo({
        broadcaster: 'reverb',
        key: config.key,
        wsHost: config.host,
        wsPort: config.port,
        wssPort: config.port,
        forceTLS: window.location.protocol === 'https:',
        enabledTransports: ['ws', 'wss'],
        authEndpoint: '/broadcasting/auth',
    });
}
