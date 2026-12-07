(() => {
    const config = window.CastLibraryPreview;
    if (!config) return;
    const open = href => {
        const url = new URL(href, location.href);
        url.searchParams.set('TB_iframe', 'true');
        url.searchParams.set('width', Math.max(240, Math.min(1200, innerWidth - 80)));
        url.searchParams.set('height', Math.max(180, innerHeight - 140));
        window.tb_show(config.title, url.toString());
        document.getElementById('TB_window')?.classList.add('cast-library-modal');
    };
    document.addEventListener('click', event => {
        const link = event.target.closest('a.cast-library-preview');
        if (!link || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        open(link.href);
    });
    document.addEventListener('click', async event => {
        const button = event.target.closest('.cast-copy-shortcode');
        if (!button || button.disabled) return;
        const code = button.previousElementSibling;
        const status = button.nextElementSibling;
        const icon = button.querySelector('.dashicons');
        button.disabled = true;
        status.textContent = '';
        try {
            await navigator.clipboard.writeText(code.textContent);
            icon.classList.replace('dashicons-admin-page', 'dashicons-yes');
            status.textContent = config.copied;
        } catch {
            status.textContent = config.copyFailed;
            const range = document.createRange();
            range.selectNodeContents(code);
            const selection = window.getSelection();
            selection.removeAllRanges();
            selection.addRange(range);
        }
        window.setTimeout(() => {
            icon.classList.replace('dashicons-yes', 'dashicons-admin-page');
            button.disabled = false;
        }, 1500);
    });
    if (config.initialUrl) open(config.initialUrl);
})();
