// Laravel Echo (Reverb) dimuat hanya bila VITE_REVERB_APP_KEY diisi.
// Tanpa itu, chat tetap berjalan lewat polling sehingga aplikasi tidak butuh server WebSocket.
const key = import.meta.env.VITE_REVERB_APP_KEY;

if (key) {
    Promise.all([import('laravel-echo'), import('pusher-js')]).then(([{ default: Echo }, { default: Pusher }]) => {
        window.Pusher = Pusher;
        window.Echo = new Echo({
            broadcaster: 'reverb',
            key,
            wsHost: import.meta.env.VITE_REVERB_HOST || window.location.hostname,
            wsPort: import.meta.env.VITE_REVERB_PORT || 80,
            wssPort: import.meta.env.VITE_REVERB_PORT || 443,
            forceTLS: (import.meta.env.VITE_REVERB_SCHEME || 'https') === 'https',
            enabledTransports: ['ws', 'wss'],
            authEndpoint: '/broadcasting/auth',
            auth: { headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '' } },
        });
        window.dispatchEvent(new Event('echo:ready'));
    });
}
