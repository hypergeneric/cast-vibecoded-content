(() => {
    const { __ } = wp.i18n;
    const upload = document.getElementById('cast-import');
    const workspace = document.querySelector('.cast-workspace');
    const source = document.getElementById('cast-source');
    const status = document.getElementById('cast-import-status');
    const fields = document.getElementById('cast-import-fields');
    if (!upload || !workspace || !source || !window.castImport) return;
    const hidden = (name, value) => {
        const input = document.createElement('input');
        input.type = 'hidden'; input.name = name; input.value = value; fields.append(input);
    };
    const changeSource = value => {
        source.value = value;
        source.dispatchEvent(new Event('cast:source-loaded'));
        source.dispatchEvent(new Event('input', { bubbles: true }));
    };
    let sequence = 0;
    let controller;
    const form = upload.closest('form');
    let loading = false;
    form?.addEventListener('submit', event => {
        if (loading) { event.preventDefault(); status.textContent = __('Wait for the import check to finish before saving.', 'cast-vibecoded-content'); }
    });
    upload.addEventListener('change', async () => {
        const request = ++sequence;
        controller?.abort(); controller = new AbortController();
        const file = upload.files[0]; if (!file) { loading = false; return; }
        loading = true; status.replaceChildren();
        try {
            if (file.size > 12 * 1024 * 1024) throw Error(__('Choose an HTML file up to 2 MiB or a Cast JSON package up to 12 MiB.', 'cast-vibecoded-content'));
            const text = await file.text();
            if (request !== sequence) return;
            const json = /\.json$/i.test(file.name) || /^[\s\uFEFF]*[\[{]/.test(text);
            if (!json && !/\.html?$/i.test(file.name) && !/^\s*</.test(text)) throw Error(__('Choose an HTML document or a Cast JSON package.', 'cast-vibecoded-content'));
            if (!json && file.size > 2 * 1024 * 1024) throw Error(__('HTML source is limited to 2 MiB.', 'cast-vibecoded-content'));
            status.textContent = __('Checking file…', 'cast-vibecoded-content');
            const response = await fetch(window.castImport.url, {
                method: 'POST', credentials: 'same-origin', signal: controller.signal,
                body: new URLSearchParams({ action: 'cast_import_inspect', nonce: window.castImport.nonce, post_id: workspace.dataset.castId, format: json ? 'json' : 'html', contents: text })
            });
            let result;
            try { result = await response.json(); } catch { throw Error(__('WordPress could not accept the file. Check your session and server request-size limits.', 'cast-vibecoded-content')); }
            if (request !== sequence) return;
            if (!response.ok || !result.success) throw Error(result.data?.message || __('The file could not be validated. Reload the editor and try again.', 'cast-vibecoded-content'));
            const data = result.data;
            if (data.openUrl) {
                status.textContent = data.message + ' ';
                const link = document.createElement('a'); link.href = data.openUrl;
                link.target = '_blank'; link.rel = 'noopener'; link.textContent = __('Open matching Cast', 'cast-vibecoded-content'); status.append(link);
                return;
            }
            if (json) {
                if (!window.confirm(__('Load this package into the editor? It will replace the current unsaved title, HTML, heights and feature selections. Nothing is saved until you click Save or Update.', 'cast-vibecoded-content'))) {
                    status.textContent = __('Import cancelled. Editor fields are unchanged.', 'cast-vibecoded-content'); return;
                }
                const cast = data.cast;
                fields.replaceChildren();
                hidden('cast_import_uuid', data.uuid); hidden('cast_import_mode', cast.mode);
                const title = document.getElementById('title');
                if (title) { title.value = cast.title; title.dispatchEvent(new Event('input', { bubbles: true })); }
                workspace.dispatchEvent(new CustomEvent('cast:replace-heights', { detail: cast.heights }));
                const controls = [...document.querySelectorAll('#cast-features select[name]')];
                for (const control of controls) {
                    const key = control.dataset.castFeature;
                    const value = cast.features[key] ?? data.defaults[key];
                    const options = [...control.options].map(option => option.value);
                    control.value = options.includes(value) ? value : data.defaults[key];
                    control.dispatchEvent(new Event('change', { bubbles: true }));
                }
                for (const [key, value] of Object.entries(cast.features)) {
                    if (!controls.some(control => control.dataset.castFeature === key)) hidden(`cast_features[${key}]`, value);
                }
            }
            changeSource(data.cast.source);
            status.textContent = [__('Loaded into the editor. Review the fields and save to refresh the saved preview.', 'cast-vibecoded-content'), ...(data.warnings || [])].join(' ');
        } catch (error) {
            if (request === sequence && error.name !== 'AbortError') status.textContent = error.message;
        } finally {
            if (request === sequence) { loading = false; upload.value = ''; }
        }
    });
})();
