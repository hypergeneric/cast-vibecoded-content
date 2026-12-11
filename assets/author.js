(() => {
	const { __ } = wp.i18n;
	const registry = window.castAuthor?.breakpoints || {};
	document.querySelectorAll('.cast-copy').forEach((button) =>
		button.addEventListener('click', async () => {
			const source = button.parentElement.previousElementSibling;
			try {
				await navigator.clipboard.writeText(source.value);
				document.getElementById('cast-copy-status').textContent = __(
					'Instructions copied.',
					'cast-vibecoded-content'
				);
			} catch {
				source.focus();
				source.select();
				document.getElementById('cast-copy-status').textContent = __(
					'Instructions selected. Copy them with your keyboard.',
					'cast-vibecoded-content'
				);
			}
		})
	);
	const workspace = document.querySelector('.cast-workspace');
	if (!workspace) return;
	const tabs = [...workspace.querySelectorAll('[role=tab]')];
	const activate = (tab) => {
		tabs.forEach((item) => {
			item.setAttribute('aria-selected', String(item === tab));
			item.tabIndex = item === tab ? 0 : -1;
			document.getElementById(item.getAttribute('aria-controls')).hidden = item !== tab;
		});
		tab.focus();
		workspace.dispatchEvent(new CustomEvent('cast:tab', { detail: tab.id }));
	};
	tabs.forEach((tab, index) => {
		tab.addEventListener('click', () => activate(tab));
		tab.addEventListener('keydown', (event) => {
			let next;
			if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
			if (event.key === 'ArrowLeft') next = (index + tabs.length - 1) % tabs.length;
			if (event.key === 'Home') next = 0;
			if (event.key === 'End') next = tabs.length - 1;
			if (next !== undefined) {
				event.preventDefault();
				activate(tabs[next]);
			}
		});
	});
	const status = document.getElementById('cast-preview-status');
	const dirty = () => {
		if (status) {
			status.hidden = false;
			status.textContent = __(
				'Unsaved changes. Source preview still shows saved HTML; feature controls may show unsaved settings.',
				'cast-vibecoded-content'
			);
			status.classList.add('cast-dirty');
		}
	};
	workspace.addEventListener('input', (event) => {
		if (event.target.name) dirty();
	});
	workspace.addEventListener('change', (event) => {
		if (event.target.name) dirty();
	});
	const preview = document.getElementById('cast-preview');
	const rows = document.getElementById('cast-height-rows');
	const select = document.getElementById('cast-add-breakpoint');
	const add = document.getElementById('cast-add-height');
	const available = () => {
		if (!select) return;
		select.replaceChildren();
		Object.entries(registry).forEach(([key, entry]) => {
			if (![...rows.children].some((row) => row.dataset.key === key))
				select.add(new Option(`${entry.label} ≥ ${entry.minWidth}px`, key));
		});
		add.disabled = !select.options.length;
		select.disabled = add.disabled;
	};
	const sort = () =>
		[...rows.children]
			.sort(
				(a, b) =>
					(registry[a.dataset.key]?.minWidth ?? 99999) -
					(registry[b.dataset.key]?.minWidth ?? 99999)
			)
			.forEach((row) => rows.append(row));
	const insert = (key, height) => {
		if ([...rows.children].some((row) => row.dataset.key === key)) return;
		const row = document.createElement('div');
		row.className = 'cast-height-row';
		row.dataset.key = key;
		const label = document.createElement('label');
		label.textContent = registry[key]
			? `${registry[key].label} ≥ ${registry[key].minWidth}px `
			: `${key} — ${__('Unregistered — retained but not used', 'cast-vibecoded-content')} `;
		const input = document.createElement('input');
		Object.assign(input, {
			type: 'number',
			name: `cast_heights[${key}]`,
			min: '100',
			max: '10000',
			required: true,
			value: String(height),
		});
		label.append(input, ' px');
		row.append(label);
		if (key !== 'base') {
			const remove = document.createElement('button');
			Object.assign(remove, {
				type: 'button',
				className: 'button cast-remove-height',
				textContent: __('Remove', 'cast-vibecoded-content'),
			});
			row.append(remove);
		}
		rows.append(row);
		sort();
		available();
		dirty();
	};
	add?.addEventListener('click', () => insert(select.value, 600));
	rows?.addEventListener('click', (event) => {
		if (event.target.closest('.cast-remove-height')) {
			event.target.closest('.cast-height-row').remove();
			available();
			dirty();
		}
	});
	workspace.addEventListener('cast:apply-heights', (event) => {
		for (const [key, height] of Object.entries(event.detail || {})) {
			if (!registry[key] || !Number.isFinite(height)) continue;
			const value = Math.min(10000, Math.max(100, Math.ceil(height)));
			const row = [...rows.children].find((item) => item.dataset.key === key);
			if (row) row.querySelector('input').value = value;
			else insert(key, value);
		}
		dirty();
	});
	workspace.addEventListener('cast:replace-heights', (event) => {
		rows.replaceChildren();
		for (const [key, height] of Object.entries(event.detail)) insert(key, height);
		available();
		dirty();
	});
	document.querySelectorAll('#cast-features [data-cast-feature]').forEach((control) =>
		control.addEventListener('change', () => {
			document.querySelectorAll('#cast-features [data-cast-feature]').forEach((peer) => {
				if (peer.dataset.castFeature === control.dataset.castFeature) {
					peer.value = control.value;
					if (peer.name) dirty();
				}
			});
			if (control.dataset.castPreviewControl !== '1') return;
			preview
				?.querySelector('iframe')
				?.dispatchEvent(
					new CustomEvent('cast:set-state', {
						detail: { [control.dataset.castFeature]: control.value },
					})
				);
		})
	);
	available();
})();
