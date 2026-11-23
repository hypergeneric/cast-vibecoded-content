(() => {
    const button = document.getElementById('vibecode-cast-copy-skill');
    const text = document.getElementById('vibecode-cast-skill');
    const status = document.getElementById('vibecode-cast-copy-status');
    if (!button || !text || !status) return;
    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(text.value);
            status.textContent = wp.i18n.__('Instructions copied.', 'cast-vibecoded-content');
        } catch (_) {
            text.focus();
            text.select();
            status.textContent = wp.i18n.__('Instructions selected. Copy them with your keyboard.', 'cast-vibecoded-content');
        }
    });
})();
