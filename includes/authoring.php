<?php
namespace CompiledRogue\VibecodeCast;

defined('ABSPATH') || exit();

/** Application operations shared by local tools and future remote transports. */
final class Authoring {
	public const MAX_SOURCE_BYTES = 2097152;

	/** Source access is deliberately stronger than permission to view a published placement. */
	public static function access($id) {
		if (Repository::is_reference($id)) {
			return new \WP_Error(
				'cast_read_only',
				'Theme Casts are read-only. Duplicate to an Editable Cast before editing or deleting.'
			);
		}
		$post = get_post($id);
		$mode = $post ? Modes::get(Modes::name($id)) : null;
		if (
			!$post ||
			Plugin::TYPE !== $post->post_type ||
			!$mode ||
			!Permissions::edit($id) ||
			!$mode->can_edit($id)
		) {
			return new \WP_Error('cast_permission', 'Cast unavailable or source access denied.');
		}
		return $post;
	}

	public static function get($id) {
		if (Repository::is_reference($id)) {
			$cast = Repository::snapshot($id);
			$mode = $cast ? Modes::get($cast['mode']) : null;
			if (!$cast || !$mode || !Permissions::create() || !$mode->can_edit(0)) {
				return new \WP_Error(
					'cast_permission',
					'Theme Cast unavailable or source access denied.'
				);
			}
			return $cast + [
				'id' => $cast['reference'],
				'storage' => 'theme',
				'readOnly' => true,
				'status' => 'publish',
				'available' => true,
				'modified' => '',
				'editUrl' => null,
				'previewUrl' => add_query_arg(
					[
						'post_type' => Plugin::TYPE,
						'page' => 'cast-library',
						'cast' => $cast['reference']
					],
					admin_url('edit.php')
				),
				'shortcode' => '[cast-vibecoded-content ref="' . $cast['reference'] . '"]'
			];
		}
		$post = self::access($id);
		if (is_wp_error($post)) {
			return $post;
		}
		$data = [
			'id' => $id,
			'storage' => 'wordpress',
			'readOnly' => false,
			'title' => $post->post_title,
			'status' => $post->post_status,
			'available' => 'publish' === $post->post_status && '' === $post->post_password,
			'changeIdentifier' => self::change_identifier($id),
			'mode' => Modes::name($id),
			'source' => Storage::editable_source($id),
			'heights' => Breakpoints::sanitize(get_post_meta($id, '_vibecode_cast_heights', true)),
			'features' => (array) (get_post_meta($id, '_vibecode_cast_feature_settings', true) ?: []),
			'modified' => $post->post_modified_gmt
		];
		$data['uuid'] = (string) get_post_meta($id, '_vibecode_cast_uuid', true);
		$data['editUrl'] = get_edit_post_link($id, 'raw');
		$data['previewUrl'] = $data['editUrl'] . '#cast-panel-preview';
		$data['shortcode'] = '[cast-vibecoded-content id="' . $id . '"]';
		return $data;
	}

	/** Bounded database pages; unauthorized records are omitted, never counted as accessible. */
	public static function listing(
		int $page = 1,
		int $limit = 20,
		string $status = 'any',
		string $search = ''
	) {
		if (!current_user_can('cast_author')) {
			return new \WP_Error('cast_permission', 'Source access denied.');
		}
		if (
			$page < 1 ||
			$limit < 1 ||
			$limit > 100 ||
			!in_array($status, ['any', 'draft', 'pending', 'publish', 'private', 'future'], true)
		) {
			return new \WP_Error(
				'cast_input',
				'Use a positive page, limit 1–100, and a supported status.'
			);
		}
		$themes = [];
		if (in_array($status, ['any', 'publish'], true)) {
			foreach (Repository::all() as $cast) {
				$mode = Modes::get($cast['mode']);
				if (
					!$mode ||
					!$mode->can_edit(0) ||
					($search && false === stripos($cast['title'], $search))
				) {
					continue;
				}
				$themes[] = [
					'id' => $cast['reference'],
					'reference' => $cast['reference'],
					'uuid' => $cast['uuid'],
					'title' => $cast['title'],
					'status' => 'publish',
					'mode' => $cast['mode'],
					'modified' => $cast['modified'],
					'storage' => 'theme',
					'readOnly' => true
				];
			}
		}
		usort($themes, static function ($a, $b) {
			return strcmp($a['reference'], $b['reference']);
		});
		$offset = ($page - 1) * $limit;
		$items = array_slice($themes, $offset, $limit);
		$remaining = $limit - count($items);
		$next = $offset + $limit < count($themes);
		if ($remaining || !$next) {
			$query = new \WP_Query([
				'post_type' => Plugin::TYPE,
				'post_status' => $status,
				'posts_per_page' => max(1, $remaining),
				'offset' => max(0, $offset - count($themes)),
				'orderby' => 'ID',
				'order' => 'ASC',
				'fields' => 'ids',
				'no_found_rows' => true,
				's' => $search
			]);
			foreach ($remaining ? $query->posts : [] as $id) {
				$post = self::access((int) $id);
				if (is_wp_error($post)) {
					continue;
				}
				$items[] = [
					'id' => (int) $id,
					'uuid' => (string) get_post_meta($id, '_vibecode_cast_uuid', true),
					'title' => $post->post_title,
					'status' => $post->post_status,
					'mode' => Modes::name($id),
					'modified' => $post->post_modified_gmt,
					'storage' => 'wordpress',
					'readOnly' => false
				];
			}
			$next = count($query->posts) === max(1, $remaining);
		}
		return ['items' => $items, 'page' => $page, 'nextPage' => $next ? $page + 1 : null];
	}

	/** Validate before mutation; never silently drop incompatible imported settings. */
	public static function validate(array $input, string $mode, int $id = 0) {
		if (array_diff(array_keys($input), ['title', 'source', 'heights', 'features', 'mode'])) {
			return new \WP_Error('cast_input', 'Unknown authoring field.');
		}
		if (!Modes::get($mode) || (isset($input['mode']) && $input['mode'] !== $mode)) {
			return new \WP_Error(
				'cast_mode',
				'The artifact mode does not match this installation’s authoring mode.'
			);
		}
		if (!Modes::get($mode)->can_edit($id)) {
			return new \WP_Error('cast_permission', 'This account cannot author the requested mode on this site. For Extended, check the site execution acknowledgment and execution permission.');
		}
		foreach (['title', 'source'] as $key) {
			if (
				array_key_exists($key, $input) &&
				(!is_string($input[$key]) ||
					strlen($input[$key]) > ('source' === $key ? self::MAX_SOURCE_BYTES : 1000) ||
					false !== strpos($input[$key], "\0") ||
					wp_check_invalid_utf8($input[$key]) !== $input[$key])
			) {
				return new \WP_Error('cast_input', 'Invalid UTF-8 text or size limit exceeded: ' . $key);
			}
		}
		if (isset($input['title']) && '' === trim($input['title'])) {
			return new \WP_Error('cast_input', 'A title is required.');
		}
		if (array_key_exists('heights', $input)) {
			if (
				!is_array($input['heights']) ||
				count($input['heights']) > 32 ||
				!isset($input['heights']['base'])
			) {
				return new \WP_Error('cast_input', 'Heights require base and at most 32 entries.');
			}
			foreach ($input['heights'] as $key => $height) {
				if (
					!is_string($key) ||
					!preg_match('/^[a-z][a-z0-9-]{0,31}$/D', $key) ||
					!is_int($height) ||
					$height < 100 ||
					$height > 10000
				) {
					return new \WP_Error('cast_input', 'Invalid or unavailable breakpoint: ' . $key);
				}
			}
		}
		if (array_key_exists('features', $input)) {
			if (!is_array($input['features']) || count($input['features']) > 100) {
				return new \WP_Error('cast_input', 'Features must be a bounded object.');
			}
			foreach ($input['features'] as $key => $value) {
				if (
					!is_string($key) ||
					!preg_match('/^[a-z][a-z0-9-]{0,63}$/D', $key) ||
					!is_string($value) ||
					strlen($value) > 1000 ||
					wp_check_invalid_utf8($value) !== $value
				) {
					return new \WP_Error('cast_input', 'Invalid or unavailable feature: ' . $key);
				}
			}
		}
		return true;
	}

	/** Advisory checks; missing integrations never grant capabilities or install code. */
	public static function warnings(array $input, string $mode): array {
		$warnings = [];
		if (isset($input['source']) && Modes::get($mode)->sanitize($input['source']) !== $input['source']) {
			$warnings[] = 'Sanitization changed the submitted source. Read the saved Cast before placing it.';
		}
		$features = Features::all($mode);
		foreach ($input['features'] ?? [] as $key => $value) {
			if (!isset($features[$key])) {
				$warnings[] = 'Feature unavailable; selection retained but inactive: ' . $key;
			} elseif (
				!$features[$key]['persist'] ||
				!array_key_exists($value, $features[$key]['options'])
			) {
				$warnings[] = 'Unsupported feature selection; destination default will be used: ' . $key;
			}
		}
		foreach ($input['heights'] ?? [] as $key => $value) {
			if (!isset(Breakpoints::get()[$key])) {
				$warnings[] = 'Breakpoint unavailable; height retained but inactive: ' . $key;
			}
		}
		return $warnings;
	}

	public static function create(array $input) {
		if (!Permissions::create()) {
			return new \WP_Error('cast_permission', 'Cast authoring permission required.');
		}
		$mode = is_string($input['mode'] ?? null) ? $input['mode'] : Modes::editing_name(0);
		if (!isset($input['mode']) && !Modes::get($mode)->can_edit(0)) {
			$mode = 'static';
		}
		$valid = self::validate($input, $mode);
		if (is_wp_error($valid)) {
			return $valid;
		}
		if (!isset($input['title'], $input['source'])) {
			return new \WP_Error('cast_input', 'Title and source are required.');
		}
		$id = wp_insert_post(
			wp_slash([
				'post_type' => Plugin::TYPE,
				'post_status' => 'draft',
				'post_title' => sanitize_text_field($input['title']),
				'post_author' => get_current_user_id()
			]),
			true
		);
		if (is_wp_error($id)) {
			return $id;
		}
		$result = Storage::save($id, $input, $mode);
		if (is_wp_error($result)) {
			// Retain the record and its ID: partial source persistence is recovery evidence.
			return $result;
		}
		$available = wp_update_post(['ID' => $id, 'post_status' => 'publish'], true);
		if (is_wp_error($available)) {
			return new \WP_Error(
				'cast_persistence',
				'Cast ' .
					$id .
					' exists but asset availability could not be saved. Inspect it before retrying.',
				['id' => $id]
			);
		}
		$verified = self::verifyPost($id, [
			'post_status' => 'publish',
			'post_title' => sanitize_text_field($input['title']),
			'post_type' => Plugin::TYPE
		]);
		if (is_wp_error($verified)) {
			return $verified;
		}
		Packages::ensure_uuid($id);
		wp_save_post_revision($id);
		$result = self::get($id);
		$result['warnings'] = self::warnings($input, $mode);
		return $result;
	}

	public static function update($id, array $input) {
		if (Repository::is_reference($id)) {
			return self::access($id);
		}
		$current = self::get($id);
		if (is_wp_error($current)) {
			return $current;
		}
		if (!in_array($current['status'], ['draft', 'pending', 'publish', 'private', 'future'], true)) {
			return new \WP_Error('cast_status', 'Restore this Cast from trash before updating it.');
		}
		$mode = is_string($input['mode'] ?? null) ? $input['mode'] : Modes::name($id);
		$valid = self::validate($input, $mode, $id);
		if (is_wp_error($valid)) {
			return $valid;
		}
		if (!$input) {
			return new \WP_Error('cast_input', 'No changes supplied.');
		}
		wp_save_post_revision($id);
		$result = Storage::save($id, $input, $mode);
		if (is_wp_error($result)) {
			return $result;
		}
		$post = ['ID' => $id];
		if (in_array($current['status'], ['draft', 'pending'], true)) {
			$post['post_status'] = 'publish';
		}
		if (isset($input['title'])) {
			$post['post_title'] = sanitize_text_field($input['title']);
		}
		$result = wp_update_post(wp_slash($post), true);
		if (is_wp_error($result)) {
			return new \WP_Error(
				'cast_persistence',
				'Cast ' .
					$id .
					' may have saved source but could not complete its post update. Inspect it before retrying.',
				['id' => $id]
			);
		}
		$verified = self::verifyPost($id, array_diff_key($post, ['ID' => true]));
		if (is_wp_error($verified)) {
			return $verified;
		}
		Packages::ensure_uuid($id);
		wp_save_post_revision($id);
		$result = self::get($id);
		$result['warnings'] = self::warnings($input, $mode);
		return $result;
	}

	private static function verifyPost(int $id, array $expected) {
		clean_post_cache($id);
		$post = get_post($id);
		foreach ($expected as $key => $value) {
			if (!$post || (string) $post->$key !== (string) $value) {
				return new \WP_Error(
					'cast_persistence',
					'Cast ' .
						$id .
						' did not retain ' .
						$key .
						'. Inspect before retrying; changes may have persisted.',
					['id' => $id]
				);
			}
		}
		return true;
	}
	/** Content-based identifier catches ordinary saves and revision restoration, without clocks. */
	public static function change_identifier($id): string {
		if (Repository::is_reference($id)) {
			return Repository::snapshot($id)['changeIdentifier'] ?? 'unavailable';
		}
		$post = get_post($id);
		return hash(
			'sha256',
			wp_json_encode([
				$post ? [$post->post_title, $post->post_status, $post->post_password] : [],
				Modes::name($id),
				Storage::editable_source($id),
				get_post_meta($id, '_vibecode_cast_heights', true),
				get_post_meta($id, '_vibecode_cast_feature_settings', true)
			])
		);
	}

	/** Public application contract for composition; never returns source or private metadata. */
	public static function placement($id) {
		if (Repository::is_reference($id)) {
			$cast = Repository::snapshot($id);
			if (
				!$cast ||
				!Modes::get($cast['mode']) ||
				(!Permissions::place() && is_wp_error(self::get($id)))
			) {
				return new \WP_Error('cast_unavailable', 'Theme Cast unavailable for placement.');
			}
			$reference = $cast['reference'];
			return [
				'id' => $reference,
				'reference' => $reference,
				'readOnly' => true,
				'block' => serialize_block([
					'blockName' => 'cr-vibecode-cast/cast',
					'attrs' => ['reference' => $reference],
					'innerBlocks' => [],
					'innerHTML' => '',
					'innerContent' => []
				]),
				'shortcode' => '[cast-vibecoded-content ref="' . $reference . '"]',
				'changeIdentifier' => $cast['changeIdentifier']
			];
		}
		$post = get_post($id);
		if (
			!$post ||
			Plugin::TYPE !== $post->post_type ||
			'publish' !== $post->post_status ||
			'' !== $post->post_password ||
			!Modes::get(Modes::name($id)) ||
			(!Permissions::place() && is_wp_error(self::access($id)))
		) {
			return new \WP_Error('cast_unavailable', 'This Cast is unavailable for placement.');
		}
		return [
			'id' => $id,
			'block' => serialize_block([
				'blockName' => 'cr-vibecode-cast/cast',
				'attrs' => ['id' => $id],
				'innerBlocks' => [],
				'innerHTML' => '',
				'innerContent' => []
			]),
			'shortcode' => '[cast-vibecoded-content id="' . $id . '"]',
			'changeIdentifier' => self::change_identifier($id)
		];
	}

	/** Render an authorized placement without exposing management metadata. */
	public static function render_placement($id, int $height = 0) {
		$placement = self::placement($id);
		return is_wp_error($placement) ? $placement : Renderer::reference($id, $height);
	}

	/** Duplication always creates an independent WordPress asset and a fresh UUID. */
	public static function duplicate($id) {
		$cast = self::get($id);
		if (is_wp_error($cast)) {
			return $cast;
		}
		$input = array_intersect_key(
			$cast,
			array_flip(['title', 'mode', 'source', 'heights', 'features'])
		);
		$input['title'] .= ' (copy)';
		return self::create($input);
	}

	/** Trash is reversible and preserves source, revisions and identity. */
	/** Preflight an explicit editable selection, then verify each native trash operation. */
	public static function bulk_trash(array $ids) {
		if (!EMPTY_TRASH_DAYS) {
			return new \WP_Error(
				'cast_trash_disabled',
				'WordPress trash is disabled; permanent deletion is unavailable.'
			);
		}
		if (!$ids || count($ids) > 100) {
			return new \WP_Error('cast_input', 'Select between 1 and 100 Editable Casts.');
		}
		foreach ($ids as $id) {
			if (!is_int($id) || $id < 1) {
				return new \WP_Error('cast_input', 'Select numeric Editable Cast IDs only.');
			}
			$post = self::access($id);
			if (is_wp_error($post) || !current_user_can('delete_post', $id)) {
				return new \WP_Error(
					'cast_permission',
					'The selection includes an unavailable Cast or one you cannot trash. Nothing was changed.'
				);
			}
		}
		$result = ['trashed' => [], 'failed' => []];
		foreach (array_unique($ids) as $id) {
			if ('trash' === get_post_status($id)) {
				continue;
			}
			self::delete($id);
			clean_post_cache($id);
			$result['trash' === get_post_status($id) ? 'trashed' : 'failed'][] = $id;
		}
		return $result;
	}

	public static function delete($id) {
		$post = self::access($id);
		if (is_wp_error($post)) {
			return $post;
		}
		if (!current_user_can('delete_post', $id)) {
			return new \WP_Error('cast_permission', 'You cannot delete this Cast.');
		}
		if (!EMPTY_TRASH_DAYS) {
			return new \WP_Error(
				'cast_trash_disabled',
				'WordPress trash is disabled. Permanent deletion is not supported by this operation.'
			);
		}
		$result = wp_trash_post($id);
		return $result
			? ['id' => $id, 'deleted' => true]
			: new \WP_Error('cast_delete', 'The Cast could not be moved to trash.');
	}
}
