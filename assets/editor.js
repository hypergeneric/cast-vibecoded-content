(() => {
	const { createElement: el, useEffect, useState, useRef } = wp.element;
	const { __ } = wp.i18n;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, SelectControl, TextControl, Notice, Spinner, Placeholder } = wp.components;
	wp.blocks.registerBlockType('cr-vibecode-cast/cast', {
		apiVersion: 3,
		title:
			window.vibecodeCastLibrary?.blockTitle ||
			__('Cast Vibecoded Content', 'cast-vibecoded-content'),
		description: __('Place a reusable experience from your Cast library.', 'cast-vibecoded-content'),
		icon: 'editor-code',
		category: 'widgets',
		attributes: {
			reference: { type: 'string', default: '' },
			id: { type: 'integer', default: 0 },
			height: { type: 'integer', default: 0 },
		},
		supports: { html: false },
		edit: ({ attributes, setAttributes }) => {
			const reference =
				attributes.reference?.replace(/^builtin:/, 'theme:') || String(attributes.id || '');
			const [search, setSearch] = useState('');
			const [casts, setCasts] = useState([]);
			const [selected, setSelected] = useState(null);
			const [html, setHtml] = useState('');
			const [error, setError] = useState('');
			const [loading, setLoading] = useState(false);
			const preview = useRef(null);
			const canPlace = window.vibecodeCastLibrary?.canPlace;
			useEffect(() => {
				if (!canPlace) return;
				const controller = new AbortController();
				const timer = setTimeout(() => {
					wp.apiFetch({
						path: `/cast-vibecoded-content/v1/casts?search=${encodeURIComponent(search)}`,
						signal: controller.signal,
					})
						.then(setCasts)
						.catch((err) => {
							if (err.name !== 'AbortError') setError(err.message);
						});
				}, 250);
				return () => {
					clearTimeout(timer);
					controller.abort();
				};
			}, [search, canPlace]);
			useEffect(() => {
				setHtml('');
				setSelected(null);
				setError('');
				setLoading(false);
				if (!reference || !canPlace) return;
				const controller = new AbortController();
				setLoading(true);
				wp.apiFetch({
					path: reference.startsWith('theme:')
						? `/cast-vibecoded-content/v1/theme/${reference.slice(6)}`
						: `/cast-vibecoded-content/v1/casts/${attributes.id}`,
					signal: controller.signal,
				})
					.then((cast) => {
						setSelected(cast);
						setHtml(cast.html);
						setLoading(false);
					})
					.catch((err) => {
						if (err.name !== 'AbortError') {
							setError(err.message);
							setLoading(false);
						}
					});
				return () => controller.abort();
			}, [reference, canPlace]);
			useEffect(() => {
				const frame = preview.current?.querySelector('iframe');
				if (!frame) return;
				const host = frame.ownerDocument.defaultView;
				frame.style.pointerEvents = 'none';
				frame.setAttribute('tabindex', '-1');
				frame.setAttribute('inert', '');
				frame.setAttribute('aria-hidden', 'true');
				if (attributes.height) frame.style.height = `${attributes.height}px`;
				const resize = (event) => {
					if (
						event.source !== frame.contentWindow ||
						event.data?.channel !== frame.dataset.castChannel ||
						event.data?.type !== 'cast:resize' ||
						attributes.height
					)
						return;
					if (
						typeof event.data.height === 'number' &&
						Number.isFinite(event.data.height) &&
						event.data.height > 0
					)
						frame.style.height = `${Math.min(100000, Math.ceil(event.data.height))}px`;
				};
				host.addEventListener('message', resize);
				return () => host.removeEventListener('message', resize);
			}, [html, attributes.height]);
			const key = (cast) => cast.reference || String(cast.id);
			const options = [
				{ label: __('Select a Cast', 'cast-vibecoded-content'), value: '' },
				...casts.map((cast) => ({ label: cast.title || `#${cast.id}`, value: key(cast) })),
			];
			if (selected && !options.some((option) => option.value === key(selected)))
				options.push({ label: selected.title, value: key(selected) });
			if (reference && !options.some((option) => option.value === reference))
				options.push({ label: reference, value: reference });
			const controls = canPlace
				? el(
						'div',
						{},
						el(TextControl, {
							label: __('Search Casts', 'cast-vibecoded-content'),
							value: search,
							onChange: setSearch,
						}),
						el(SelectControl, {
							label: __('Cast', 'cast-vibecoded-content'),
							value: reference,
							options,
							onChange: (value) =>
								setAttributes({
									reference: value.startsWith('theme:') ? value : '',
									id: value.startsWith('theme:') ? 0 : Number(value),
									height: 0,
								}),
						}),
						window.vibecodeCastLibrary?.libraryUrl
							? el(
									'a',
									{
										href: vibecodeCastLibrary.libraryUrl,
										target: '_blank',
										rel: 'noopener',
									},
									__('Manage Casts', 'cast-vibecoded-content')
								)
							: null
					)
				: el(
						'p',
						{},
						__(
							'You do not have permission to add or change Cast placements.',
							'cast-vibecoded-content'
						)
					);
			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					{},
					el(
						PanelBody,
						{
							title:
								window.vibecodeCastLibrary?.label ||
								__('Cast', 'cast-vibecoded-content'),
						},
						controls
					)
				),
				attributes.height > 0
					? el(
							Notice,
							{ status: 'info', isDismissible: false },
							__('This placement has a fixed height.', 'cast-vibecoded-content'),
							el(
								wp.components.Button,
								{ variant: 'secondary', onClick: () => setAttributes({ height: 0 }) },
								__('Use saved responsive heights', 'cast-vibecoded-content')
							)
						)
					: null,
				error ? el(Notice, { status: 'error', isDismissible: false }, error) : null,
				loading ? el(Spinner) : null,
				html
					? el('div', { ref: preview, dangerouslySetInnerHTML: { __html: html } })
					: el(
							Placeholder,
							{ label: __('Cast', 'cast-vibecoded-content'), icon: 'editor-code' },
							controls
						)
			);
		},
		save: () => null,
	});
})();
