(() => {
    document.querySelectorAll('.cast-preview-ui').forEach(surface => {
        const registry = JSON.parse(surface.dataset.breakpoints || '{}');
        const preview = surface.querySelector('#cast-preview');
        const devices = [...surface.querySelectorAll('[data-cast-device]')];
        const widths = Object.values(registry).map(entry => Number(entry.minWidth)).filter(Number.isFinite).sort((a, b) => a - b);
        // Base starts at zero: choose a usable mobile viewport inside that range.
        const firstPositive = widths.find(value => value > 0);
        const mobileWidth = widths[0] > 0 ? widths[0] : Math.max(1, Math.min(375, firstPositive ? firstPositive - 1 : 375));
        const tabletWidth = widths[Math.floor(widths.length / 2)] || 768;
        const activateDevice = device => {
            if (!preview) return;
            preview.style.width = device === 'desktop' ? '100%' : `${device === 'tablet' ? tabletWidth : mobileWidth}px`;
            devices.forEach(button => {
                const selected = button.dataset.castDevice === device;
                button.setAttribute('aria-pressed', String(selected));
            });
        };
        devices.forEach(button => button.addEventListener('click', () => activateDevice(button.dataset.castDevice)));
        activateDevice('desktop');
    });
})();
