<?php
namespace CompiledRogue\VibecodeCast;

defined('ABSPATH') || exit();

final class Editor {
	public static function save_box(\WP_Post $post): void {
		echo '<p>' .
			esc_html__(
				'Saving changes updates every placement of this reusable Cast.',
				'cast-vibecoded-content'
			) .
			'</p>';
		echo '<input type="hidden" name="post_status" value="' . esc_attr($post->post_status) . '">';
		$mode = Modes::get(Modes::editing_name($post->ID));
		if (
			$mode &&
			$mode->can_edit($post->ID) &&
			('auto-draft' !== $post->post_status || Permissions::create())
		) {
			submit_button(__('Save Cast', 'cast-vibecoded-content'), 'primary', 'save', false);
		}
		if (
			current_user_can('delete_post', $post->ID) &&
			'auto-draft' !== $post->post_status &&
			EMPTY_TRASH_DAYS
		) {
			echo '<p><a class="submitdelete" href="' .
				esc_url(get_delete_post_link($post->ID)) .
				'">' .
				esc_html__('Move to Trash', 'cast-vibecoded-content') .
				'</a></p>';
		}
	}

	/** Validate normal editor saves before WordPress writes a title or changes visibility. */
	public static function guard_save(array $data, array $postarr): array {
		if (
			Plugin::TYPE !== $data['post_type'] ||
			!isset($_POST['cast_nonce']) ||
			(defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)
		) {
			return $data;
		}
		$id = (int) ($postarr['ID'] ?? 0);
		if (
			!is_string($_POST['cast_nonce']) ||
			!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['cast_nonce'])), 'cast_save') ||
			!Permissions::edit($id)
		) {
			wp_die('Invalid Cast save request.', '', ['response' => 403]);
		}
		$post = get_post($id);
		$import = PackageAdmin::approved($id);
		$name = $import['mode'] ?? Modes::editing_name($id);
		$mode = Modes::get($name);
		if (
			!$post ||
			!$mode ||
			!$mode->can_edit($id) ||
			('auto-draft' === $post->post_status && !Permissions::create())
		) {
			wp_die('Cast asset authoring permission required.', '', ['response' => 403]);
		}
		$source = wp_unslash($_POST['cast_source'] ?? null);
		if (!is_string($source)) {
			wp_die('Cast source must be text.', '', ['response' => 400]);
		}
		$valid = Authoring::validate(
			['source' => $source, 'title' => wp_unslash($data['post_title'])],
			$name,
			$id
		);
		if (is_wp_error($valid)) {
			wp_die(esc_html($valid->get_error_message()), '', ['response' => 400]);
		}
		// WordPress autosave may already have changed a new auto-draft to draft.
		$data['post_status'] = in_array($post->post_status, ['auto-draft', 'draft', 'pending'], true)
			? 'publish'
			: $post->post_status;
		return $data;
	}

	public static function row_actions(array $actions, \WP_Post $post): array {
		if (Plugin::TYPE === $post->post_type) {
			unset($actions['inline hide-if-no-js']);
		}
		return $actions;
	}

	public static function messages(array $messages): array {
		$messages[Plugin::TYPE] = array_fill(0, 11, Plugin::ui_label('saved'));
		return $messages;
	}

	public static function assets(): void {
		$screen = get_current_screen();
		if (!$screen || Plugin::TYPE !== $screen->post_type) {
			return;
		}
		Renderer::assets();
		self::preview_assets();
		wp_enqueue_style(
			'cast-author',
			plugins_url('assets/author.css', CAST_CONTENT_FILE),
			[],
			substr(md5_file(dirname(CAST_CONTENT_FILE) . '/assets/author.css'), 0, 12)
		);
		wp_enqueue_script(
			'cast-author',
			plugins_url('assets/author.js', CAST_CONTENT_FILE),
			['wp-i18n', 'cast-preview-ui'],
			substr(md5_file(dirname(CAST_CONTENT_FILE) . '/assets/author.js'), 0, 12),
			true
		);
		wp_set_script_translations('cast-author', 'cast-vibecoded-content');
		wp_localize_script('cast-author', 'castAuthor', ['breakpoints' => Breakpoints::get()]);
		wp_enqueue_script(
			'cast-import',
			plugins_url('assets/import.js', CAST_CONTENT_FILE),
			['cast-author'],
			substr(md5_file(dirname(CAST_CONTENT_FILE) . '/assets/import.js'), 0, 12),
			true
		);
		wp_localize_script('cast-import', 'castImport', [
			'url' => admin_url('admin-ajax.php'),
			'nonce' => wp_create_nonce('cast_import')
		]);
	}

	public static function boxes(): void {
		remove_meta_box('submitdiv', Plugin::TYPE, 'side');
		add_meta_box(
			'cast-save',
			__('Save Cast', 'cast-vibecoded-content'),
			[self::class, 'save_box'],
			Plugin::TYPE,
			'side',
			'high'
		);
		add_meta_box(
			'cast-workspace',
			Plugin::ui_label('workspace'),
			[self::class, 'workspace'],
			Plugin::TYPE,
			'normal',
			'high'
		);
		add_meta_box(
			'cast-placement',
			__('Placement', 'cast-vibecoded-content'),
			[self::class, 'placement'],
			Plugin::TYPE,
			'side',
			'default'
		);
		$post = get_post();
		if (
			$post &&
			array_filter(Features::all(Modes::editing_name($post->ID)), static function ($feature) {
				return !empty($feature['options']);
			})
		) {
			add_meta_box(
				'cast-features',
				__('Features', 'cast-vibecoded-content'),
				[self::class, 'features'],
				Plugin::TYPE,
				'side',
				'default'
			);
		}
	}

	public static function placement(\WP_Post $post): void {
		if (!is_wp_error(Authoring::access($post->ID)) && 'auto-draft' !== $post->post_status) {
			$url = wp_nonce_url(
				admin_url('admin-post.php?action=cast_package_export&id=' . $post->ID),
				'cast_package_export_' . $post->ID
			);
			echo '<p><a class="button" href="' .
				esc_url($url) .
				'">' .
				esc_html__('Export Cast package', 'cast-vibecoded-content') .
				'</a></p>';
		}
		if ('publish' !== $post->post_status) {
			echo '<p>' .
				esc_html(
					in_array($post->post_status, ['auto-draft', 'draft', 'pending'], true)
						? __(
							'Save this Cast to make it available for placement.',
							'cast-vibecoded-content'
						)
						: __(
							'This Cast is unavailable for placement. Saving preserves its existing visibility.',
							'cast-vibecoded-content'
						)
				) .
				'</p>';
		}
		echo '<p>' .
			esc_html(
				sprintf(
					/* translators: %s: Cast block label. */
					__(
						'Select this item in the %s block, or copy its shortcode:',
						'cast-vibecoded-content'
					),
					Plugin::ui_label('block')
				)
			) .
			'</p><input type="text" class="widefat code cast-shortcode" readonly aria-label="' .
			esc_attr__('Cast shortcode', 'cast-vibecoded-content') .
			'" value="' .
			esc_attr('[cast-vibecoded-content id="' . $post->ID . '"]') .
			'"><p>' .
			esc_html__(
				'This Cast is reusable. Changes to it will affect every location where it is embedded.',
				'cast-vibecoded-content'
			) .
			'</p>';
	}

	public static function workspace(\WP_Post $post): void {
		$name = Modes::editing_name($post->ID);
		$mode = Modes::get($name);
		wp_nonce_field('cast_save', 'cast_nonce');
		echo '<div class="cast-workspace" data-cast-id="' . absint($post->ID) . '">';
		if (!$mode || !$mode->can_edit($post->ID)) {
			echo '<div class="notice notice-warning inline"><p>' .
				esc_html__(
					'This mode is unavailable or needs additional permission. Its source is preserved. Enable the required extension and permissions to edit or preview it.',
					'cast-vibecoded-content'
				) .
				'</p></div></div>';
			return;
		}
		$tabs = [
			'preview' => [
				'label' => __('Preview', 'cast-vibecoded-content'),
				'render' => [self::class, 'preview']
			],
			'content' => [
				'label' => __('HTML Content', 'cast-vibecoded-content'),
				'render' => [self::class, 'content']
			],
			'breakpoints' => [
				'label' => __('Breakpoints', 'cast-vibecoded-content'),
				'render' => [self::class, 'heights']
			]
		];
		$tabs = (array) apply_filters('cast_vibecoded_content_editor_tabs', $tabs, $post);
		echo '<div class="cast-tabs" role="tablist" aria-label="' .
			esc_attr__('Cast editor', 'cast-vibecoded-content') .
			'">';
		$first = true;
		foreach ($tabs as $key => $tab) {
			echo '<button type="button" role="tab" id="cast-tab-' .
				esc_attr($key) .
				'" aria-controls="cast-panel-' .
				esc_attr($key) .
				'" aria-selected="' .
				($first ? 'true' : 'false') .
				'" tabindex="' .
				($first ? '0' : '-1') .
				'">' .
				esc_html($tab['label']) .
				'</button>';
			$first = false;
		}
		echo '</div>';
		$first = true;
		foreach ($tabs as $key => $tab) {
			echo '<section class="cast-panel" role="tabpanel" id="cast-panel-' .
				esc_attr($key) .
				'" aria-labelledby="cast-tab-' .
				esc_attr($key) .
				'"' .
				($first ? '' : ' hidden') .
				'>';
			if (is_callable($tab['render'] ?? null)) {
				call_user_func($tab['render'], $post);
			}
			echo '</section>';
			$first = false;
		}
		echo '</div>';
	}
	/** Shared read-only preview surface for the editor and library popup. */
	public static function preview_assets(): void {
		wp_enqueue_style(
			'cast-preview-ui',
			plugins_url('assets/preview-ui.css', CAST_CONTENT_FILE),
			['dashicons'],
			substr(md5_file(dirname(CAST_CONTENT_FILE) . '/assets/preview-ui.css'), 0, 12)
		);
		wp_enqueue_script(
			'cast-preview-ui',
			plugins_url('assets/preview-ui.js', CAST_CONTENT_FILE),
			[],
			substr(md5_file(dirname(CAST_CONTENT_FILE) . '/assets/preview-ui.js'), 0, 12),
			true
		);
	}

	public static function preview(\WP_Post $post): void {
		self::preview_view(Renderer::render($post->ID, 0, true), true);
	}
	/** $html must come from the authorized Cast renderer. */
	public static function preview_view(string $html, bool $editor = false): void {
		echo '<div class="cast-preview-ui" data-breakpoints="' .
			esc_attr(wp_json_encode(Breakpoints::get())) .
			'">';
		echo '<div class="cast-toolbar"><div class="cast-preview-devices" role="group" aria-label="' .
			esc_attr__('Preview device', 'cast-vibecoded-content') .
			'">';
		$devices = [
			'desktop' => __('Desktop', 'cast-vibecoded-content'),
			'tablet' => __('Tablet', 'cast-vibecoded-content'),
			'mobile' => __('Mobile', 'cast-vibecoded-content')
		];
		foreach ($devices as $device => $label) {
			$icon = 'mobile' === $device ? 'smartphone' : $device;
			echo '<button type="button" class="cast-device-button" data-cast-device="' .
				esc_attr($device) .
				'" aria-pressed="' .
				('desktop' === $device ? 'true' : 'false') .
				'" title="' .
				esc_attr($label) .
				'" aria-label="' .
				esc_attr($label) .
				'"><span class="dashicons dashicons-' .
				esc_attr($icon) .
				'" aria-hidden="true"></span></button>';
		}
		echo '</div></div>';
		if ($editor) {
			echo '<p id="cast-preview-status" role="status" hidden></p>';
		}
		echo '<div class="cast-preview-scroll"><div id="cast-preview" style="width:100%">';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer checks access, delegates mode containment, and escapes attributes.
		echo $html;
		echo '</div></div></div>';
	}

	public static function content(\WP_Post $post): void {
		echo '<p><a href="' .
			esc_url(admin_url('edit.php?post_type=' . Plugin::TYPE . '&page=cast-skill')) .
			'">' .
			esc_html__('Authoring instructions', 'cast-vibecoded-content') .
			'</a></p>';
		$mode = Modes::get(Modes::editing_name($post->ID));
		echo '<p><label for="cast-import">' .
			esc_html__('Import HTML or Cast package', 'cast-vibecoded-content') .
			' <input id="cast-import" type="file" accept=".html,.htm,.json,text/html,application/json"></label></p><p id="cast-import-status" role="status"></p><div id="cast-import-fields"></div>';
		echo '<label for="cast-source" class="screen-reader-text">' .
			esc_html__('HTML source', 'cast-vibecoded-content') .
			'</label><textarea id="cast-source" name="cast_source" class="large-text code" rows="22" spellcheck="false" data-mode="' .
			esc_attr(Modes::editing_name($post->ID)) .
			'">' .
			esc_textarea(Storage::editable_source($post->ID)) .
			'</textarea>';
		if ('static' === Modes::editing_name($post->ID)) {
			foreach (Modes::all() as $key => $other) {
				if ('static' === $key || !$other->can_edit($post->ID)) {
					continue;
				}
				$url = add_query_arg(
					[
						'action' => 'cast_convert',
						'id' => $post->ID,
						'mode' => $key,
						'cast_convert_nonce' => wp_create_nonce('cast_convert')
					],
					admin_url('admin-post.php')
				);
				echo '<p><button class="button" type="submit" formmethod="post" formaction="' .
					esc_url($url) .
					'">' .
					esc_html(
						sprintf(
							/* translators: %s: the destination content mode label. */
							__('Convert saved content to %s', 'cast-vibecoded-content'),
							$other->label()
						)
					) .
					'</button> ' .
					esc_html__(
						'Save edits first. Conversion copies the saved source and changes its active mode.',
						'cast-vibecoded-content'
					) .
					'</p>';
			}
		}
	}

	public static function heights(\WP_Post $post): void {
		$registry = Breakpoints::get();
		$heights = Breakpoints::sanitize(get_post_meta($post->ID, '_vibecode_cast_heights', true));
		echo '<p>' .
			esc_html__(
				'Initial frame heights based on available width. Unspecified widths inherit the preceding height.',
				'cast-vibecoded-content'
			) .
			'</p><div id="cast-height-rows">';
		$ordered = array_merge(
			array_intersect_key($registry, $heights),
			array_fill_keys(array_diff(array_keys($heights), array_keys($registry)), null)
		);
		foreach ($ordered as $key => $entry) {
			echo '<div class="cast-height-row" data-key="' .
				esc_attr($key) .
				'"><label>' .
				esc_html($entry['label'] ?? $key) .
				' <small>' .
				($entry
					? esc_html($entry['minWidth'] . 'px +')
					: esc_html__('Unregistered — retained but not used', 'cast-vibecoded-content')) .
				'</small><input type="number" name="cast_heights[' .
				esc_attr($key) .
				']" min="100" max="10000" required value="' .
				esc_attr($heights[$key]) .
				'"> px</label>';
			if ('base' !== $key) {
				echo '<button type="button" class="button cast-remove-height">' .
					esc_html__('Remove', 'cast-vibecoded-content') .
					'</button>';
			} else {
				echo '<span>' . esc_html__('Required', 'cast-vibecoded-content') . '</span>';
			}
			echo '</div>';
		}
		echo '</div><div class="cast-toolbar"><select id="cast-add-breakpoint" aria-label="' .
			esc_attr__('Available breakpoints', 'cast-vibecoded-content') .
			'"></select><button class="button" type="button" id="cast-add-height">' .
			esc_html__('Add breakpoint', 'cast-vibecoded-content') .
			'</button></div>';
		$validation = Breakpoints::validate(
			apply_filters('cast_vibecoded_content_breakpoints', Breakpoints::defaults())
		);
		if (is_wp_error($validation)) {
			echo '<p class="notice notice-warning">' .
				esc_html($validation->get_error_message()) .
				'</p>';
		}
	}

	public static function features(\WP_Post $post): void {
		$mode = Modes::get(Modes::editing_name($post->ID));
		if (!$mode || !$mode->can_edit($post->ID)) {
			return;
		}
		$state = Features::state($post->ID, Modes::editing_name($post->ID));
		foreach (Features::all(Modes::editing_name($post->ID)) as $key => $feature) {
			if (!$feature['options']) {
				continue;
			}
			$controlId = 'cast-feature-' . $key;
			echo '<div class="cast-feature"><label for="' .
				esc_attr($controlId) .
				'">' .
				esc_html($feature['label']) .
				'</label><select id="' .
				esc_attr($controlId) .
				'" data-cast-feature="' .
				esc_attr($key) .
				'" data-cast-preview-control="' .
				($feature['preview_control'] ? '1' : '0') .
				'"' .
				($feature['persist'] ? ' name="cast_features[' . esc_attr($key) . ']"' : '') .
				'>';
			foreach ($feature['options'] as $value => $label) {
				echo '<option value="' .
					esc_attr($value) .
					'"' .
					selected($state[$key], $value, false) .
					'>' .
					esc_html($label) .
					'</option>';
			}
			echo '</select><p>' .
				esc_html($feature['description']) .
				' ' .
				esc_html(
					$feature['persist']
						? __('Saved with this Cast.', 'cast-vibecoded-content')
						: __('Preview only.', 'cast-vibecoded-content')
				) .
				'</p></div>';
		}
	}

	public static function save(int $id): void {
		if (
			(defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) ||
			!isset($_POST['cast_nonce']) ||
			!is_string($_POST['cast_nonce']) ||
			!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['cast_nonce'])), 'cast_save')
		) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Storage validates each field and delegates source sanitization to its mode.
		$input = wp_unslash($_POST);
		$import = PackageAdmin::approved($id);
		if (!empty($input['cast_import_uuid']) && !$import) {
			return;
		}
		$result = Storage::save(
			$id,
			[
				'source' => $input['cast_source'] ?? null,
				'heights' => $input['cast_heights'] ?? null,
				'features' => $input['cast_features'] ?? []
			],
			$import['mode'] ?? Modes::editing_name($id)
		);
		if (!is_wp_error($result) && $import) {
			update_post_meta($id, '_vibecode_cast_uuid', $import['uuid']);
		}
		if (is_wp_error($result)) {
			set_transient(
				'cast_source_notice_' . get_current_user_id(),
				$result->get_error_message(),
				60
			);
		}
	}

	public static function convert(): void {
		check_admin_referer('cast_convert', 'cast_convert_nonce');
		if ('POST' !== sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'] ?? ''))) {
			wp_die('Method not allowed', '', ['response' => 405]);
		}
		$id = isset($_GET['id']) && is_scalar($_GET['id']) ? absint($_GET['id']) : 0;
		$mode =
			isset($_GET['mode']) && is_string($_GET['mode'])
				? sanitize_key(wp_unslash($_GET['mode']))
				: '';
		$result = Storage::convert($id, $mode);
		if (is_wp_error($result)) {
			wp_die(esc_html($result->get_error_message()), '', ['response' => 403]);
		}
		wp_safe_redirect(get_edit_post_link($id, 'raw'));
		exit();
	}

	public static function sample(): void {
		check_admin_referer('cast_sample');
		if (
			!current_user_can('cast_author') ||
			'POST' !== sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'] ?? ''))
		) {
			wp_die('Forbidden', '', ['response' => 403]);
		}
		$id = absint(get_option('vibecode_cast_first_cast_id'));
		if (Plugin::TYPE !== get_post_type($id) || 'trash' === get_post_status($id)) {
			$root = dirname(CAST_CONTENT_FILE);
			$result = Authoring::create([
				'title' => __('My First Cast', 'cast-vibecoded-content'),
				'source' => file_get_contents($root . '/examples/my-first-vibecode-cast.html'),
				'heights' => json_decode(
					file_get_contents($root . '/examples/my-first-vibecode-cast-heights.json'),
					true
				)
			]);
			if (is_wp_error($result)) {
				wp_die(esc_html($result->get_error_message()));
			}
			$id = $result['id'];
			update_option('vibecode_cast_first_cast_id', $id, false);
		}
		if (!Permissions::edit($id)) {
			wp_die('Forbidden', '', ['response' => 403]);
		}
		wp_safe_redirect(get_edit_post_link($id, 'raw'));
		exit();
	}
}
