(() => {
    'use strict';
    document.querySelectorAll('iframe[data-launcher-frame]').forEach(frame => {
        const container = frame.parentElement;
        if (!(container instanceof HTMLElement) || !('ResizeObserver' in window)) return;
        frame.style.position = 'absolute';
        frame.style.left = '50%';
        frame.style.top = '50%';
        frame.style.width = '800px';
        frame.style.height = '450px';
        frame.style.maxWidth = 'none';
        frame.style.transformOrigin = 'center';
        frame.style.border = '0';
        const scaleFrame = () => {
            const width = container.clientWidth;
            const height = container.clientHeight;
            if (!width || !height) return;
            const scale = Math.min(width / 800, height / 450);
            frame.style.transform = `translate(-50%, -50%) scale(${scale})`;
        };
        new ResizeObserver(scaleFrame).observe(container);
        scaleFrame();
    });
})();
