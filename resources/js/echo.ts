import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

declare global {
    interface Window {
        Pusher: typeof Pusher;
        Echo?: Echo<'reverb'>;
    }
}

let echoInstance: Echo<'reverb'> | null = null;

/**
 * The key comes from the page (app.blade.php), not from the build: it is public anyway,
 * and the server's .env stays its only source, so one image runs anywhere.
 */
const readReverbKey = (): string | undefined =>
    document.querySelector<HTMLMetaElement>('meta[name="reverb-key"]')
        ?.content || undefined;

/**
 * In production the socket goes through the page's own origin (the reverse proxy routes
 * /app/ to Reverb), so nothing about it is baked into the build. The VITE_ variables only
 * point local development at `reverb:start`.
 */
const socketOptions = () => {
    const scheme =
        import.meta.env.VITE_REVERB_SCHEME ||
        window.location.protocol.replace(':', '');
    const forceTLS = scheme === 'https';
    const port = Number(
        import.meta.env.VITE_REVERB_PORT ||
            window.location.port ||
            (forceTLS ? 443 : 80),
    );

    return {
        wsHost: import.meta.env.VITE_REVERB_HOST || window.location.hostname,
        wsPort: port,
        wssPort: port,
        forceTLS,
    };
};

if (typeof window !== 'undefined') {
    const key = readReverbKey();

    if (key) {
        window.Pusher = Pusher;

        window.Echo = new Echo({
            broadcaster: 'reverb',
            key,
            ...socketOptions(),
            enabledTransports: ['ws', 'wss'],
        });

        echoInstance = window.Echo;
    }
}

export default echoInstance;
