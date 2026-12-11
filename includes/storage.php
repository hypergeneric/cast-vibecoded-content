<?php
namespace CompiledRogue\VibecodeCast;

defined('ABSPATH') || exit();

final class Storage {
	public static function register(): void {
		$fields = [
			'_vibecode_cast_code' => ['string', [Sanitizer::class, 'sanitize']],
			'_vibecode_cast_heights' => ['object', [Breakpoints::class, 'sanitize']],
			'_vibecode_cast_render_mode' => ['string', 'sanitize_key'],
			// Retain unavailable feature settings; the editor merges only registered controls.
			'_vibecode_cast_feature_settings' => [
				'object',
				static function ($value) {
					return is_array($value) ? $value : [];
				}
			]
		];
		foreach ($fields as $key => $field) {
			register_post_meta(Plugin::TYPE, $key, [
				'type' => $field[0],
				'single' => true,
				'show_in_rest' => false,
				'revisions_enabled' => true,
				'sanitize_callback' => $field[1],
				'auth_callback' => static function ($allowed, $key, $id) {
					return Permissions::edit((int) $id);
				}
			]);
		}
		do_action('cast_vibecoded_content_register_metadata');
	}

	public static function save(int $id, array $input, ?string $requested_mode = null) {
		if (Plugin::TYPE !== get_post_type($id) || !Permissions::edit($id)) {
			return new \WP_Error(
				'cast_permission',
				__('You cannot edit this Cast.', 'cast-vibecoded-content')
			);
		}
		$savedMode = Modes::name($id);
		$modeName = $requested_mode ?? Modes::editing_name($id);
		$mode = Modes::get($modeName);
		// Fail closed: preserve all fields of unavailable or unauthorized modes.
		if (!$mode || !$mode->can_edit($id)) {
			return new \WP_Error(
				'cast_mode',
				__(
					'This content mode is unavailable or requires additional permission.',
					'cast-vibecoded-content'
				)
			);
		}
		if ($modeName !== $savedMode && 'static' !== $savedMode) {
			return new \WP_Error(
				'cast_mode',
				__('The saved mode cannot be changed through this editor.', 'cast-vibecoded-content')
			);
		}
		$expected = [];
		wp_save_post_revision($id);
		if (isset($input['source']) && is_string($input['source'])) {
			if ($modeName !== $savedMode) {
				wp_save_post_revision($id);
			}
			$expected[$mode->source_key()] = $mode->sanitize($input['source']);
			update_post_meta($id, $mode->source_key(), wp_slash($expected[$mode->source_key()]));
			if ($modeName !== $savedMode) {
				$expected['_vibecode_cast_render_mode'] = $modeName;
				update_post_meta($id, '_vibecode_cast_render_mode', $modeName);
			}
		}
		if (isset($input['heights']) && is_array($input['heights'])) {
			$expected['_vibecode_cast_heights'] = Breakpoints::sanitize($input['heights']);
			update_post_meta($id, '_vibecode_cast_heights', $expected['_vibecode_cast_heights']);
		}
		if (isset($input['features']) && is_array($input['features'])) {
			$old = get_post_meta($id, '_vibecode_cast_feature_settings', true);
			$old = is_array($old) ? $old : [];
			$definitions = Features::all($modeName);
			foreach ($definitions as $key => $definition) {
				unset($old[$key]);
			}
			// Portable selections for absent integrations remain inert until that feature returns.
			foreach ($input['features'] as $key => $value) {
				if (
					!isset($definitions[$key]) &&
					is_string($key) &&
					preg_match('/^[a-z][a-z0-9-]{0,63}$/D', $key) &&
					is_string($value) &&
					strlen($value) <= 1000
				) {
					$old[$key] = $value;
				}
			}
			$expected['_vibecode_cast_feature_settings'] = array_merge(
				$old,
				Features::sanitize($input['features'], $modeName)
			);
			update_post_meta(
				$id,
				'_vibecode_cast_feature_settings',
				wp_slash($expected['_vibecode_cast_feature_settings'])
			);
		}
		do_action('cast_vibecoded_content_saved', $id, $modeName);
		wp_save_post_revision($id);
		return self::verify($id, $expected);
	}

	public static function verify(int $id, array $expected) {
		wp_cache_delete($id, 'post_meta');
		foreach ($expected as $key => $value) {
			if (get_post_meta($id, $key, true) !== $value) {
				return new \WP_Error(
					'cast_persistence',
					'Cast ' .
						$id .
						' did not retain requested ' .
						$key .
						'. Earlier changes may have saved. Inspect this Cast before retrying; shared placements may already be affected.',
					['id' => $id, 'outcome' => 'partial_or_uncertain']
				);
			}
		}
		return true;
	}
	/** Existing source is shown until the first save establishes the editor's mode. */
	public static function editable_source(int $id): string {
		$mode = Modes::get(Modes::name($id));
		return $mode ? (string) get_post_meta($id, $mode->source_key(), true) : '';
	}

	public static function convert(int $id, string $target) {
		$mode = Modes::get($target);
		if (
			'static' !== Modes::name($id) ||
			'static' === $target ||
			!$mode ||
			!Permissions::edit($id) ||
			!$mode->can_edit($id)
		) {
			return new \WP_Error(
				'cast_conversion',
				__('This conversion is unavailable.', 'cast-vibecoded-content')
			);
		}
		// Capture the old source, then snapshot the complete new state with native revisions.
		wp_save_post_revision($id);
		$source = $mode->sanitize((string) get_post_meta($id, '_vibecode_cast_code', true));
		update_post_meta($id, $mode->source_key(), wp_slash($source));
		update_post_meta($id, '_vibecode_cast_render_mode', $target);
		wp_save_post_revision($id);
		return self::verify($id, [
			$mode->source_key() => $source,
			'_vibecode_cast_render_mode' => $target
		]);
	}

	public static function diff(array $diffs, $from, $to): array {
		$id = 'revision' === $to->post_type ? $to->post_parent : $to->ID;
		if (Plugin::TYPE !== get_post_type($id)) {
			return $diffs;
		}
		foreach (wp_post_revision_meta_keys(Plugin::TYPE) as $key) {
			$before = $from ? get_post_meta($from->ID, $key, true) : '';
			$after = get_post_meta($to->ID, $key, true);
			$before = is_array($before) ? wp_json_encode($before, JSON_PRETTY_PRINT) : $before;
			$after = is_array($after) ? wp_json_encode($after, JSON_PRETTY_PRINT) : $after;
			$html = wp_text_diff((string) $before, (string) $after, ['show_split_view' => true]);
			if ($html) {
				$diffs[] = [
					'id' => $key,
					'name' => $key,
					'diff' => $html
				];
			}
		}
		return $diffs;
	}
}
