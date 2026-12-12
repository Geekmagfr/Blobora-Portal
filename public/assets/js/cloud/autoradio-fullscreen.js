(() => {
    'use strict';
    const screen = document.querySelector('[data-launcher-screen]');
    const open = document.querySelector('[data-launcher-fullscreen]');
    const close = document.querySelector('[data-launcher-fullscreen-close]');
    const frame = screen?.querySelector('iframe');
    if (!(screen instanceof HTMLElement) || !(open instanceof HTMLButtonElement) || !(close instanceof HTMLButtonElement)) return;

    const channel = 'BroadcastChannel' in window ? new BroadcastChannel('blobora-cloud-simulator-v1') : null;
    const transmettre = packet => {
        if (packet?.type === 'blobora.simulator.snapshot.v1' && packet.protocolVersion === 1 && packet.state?.origin === 'SIMULATED') {
            frame?.contentWindow?.postMessage(packet, window.location.origin);
        }
    };
    channel?.addEventListener('message', event => transmettre(event.data));
    window.addEventListener('storage', event => {
        if (event.key === 'blobora.cloud.simulator.snapshot' && event.newValue) {
            try { transmettre(JSON.parse(event.newValue)); } catch { /* État local invalide ignoré. */ }
        }
    });
    frame?.addEventListener('load', () => {
        const stored = localStorage.getItem('blobora.cloud.simulator.snapshot');
        if (stored) { try { transmettre(JSON.parse(stored)); } catch { /* État local invalide ignoré. */ } }
    });

    const actualiser = () => { close.hidden = document.fullscreenElement !== screen; };
    open.addEventListener('click', async () => {
        if (typeof screen.requestFullscreen !== 'function') return;
        try { await screen.requestFullscreen(); } catch { /* Le navigateur refuse parfois le plein écran. */ }
        actualiser();
    });
    close.addEventListener('click', async () => {
        if (document.fullscreenElement === screen && document.exitFullscreen) await document.exitFullscreen();
    });
    document.addEventListener('fullscreenchange', actualiser);
})();
