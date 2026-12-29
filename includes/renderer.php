<?php
namespace CompiledRogue\VibecodeCast;

defined('ABSPATH') || exit();

final class Renderer {
	/** Read-only change signal for assets that can render publicly; no source metadata. */
	public static function public_change_identifier($id): string {
		if (Repository::is_reference($id)) {
			$cast = Repository::snapshot($id);
			return $cast && Modes::get($cast['mode']) ? $cast['changeIdentifier'] : 'unavailable';
		}
		return is_int($id) &&
			self::visible($id, false) &&
			'' === get_post_field('post_password', $id) &&
			Modes::get(Modes::name($id))
			? Authoring::change_identifier($id)
			: 'unavailable';
	}

	public static function visible(int $id, bool $preview): bool {
		$post = get_post($id);
		if (!$post || Plugin::TYPE !== $post->post_type || post_password_required($post)) {
			return false;
		}
		return 'publish' === $post->post_status || ($preview && Permissions::edit($id));
	}
	/** Numeric IDs retain their existing meaning; Theme Casts use an explicit portable reference. */
	public static function reference($reference, int $fixed = 0, bool $preview = false): string {
		if (is_int($reference) || (is_string($reference) && ctype_digit($reference))) {
			return self::render(absint($reference), $fixed, $preview);
		}
		if (!Repository::is_reference($reference)) {
			return '';
		}
		$cast = Repository::snapshot($reference);
		if (!$cast || ($preview && !Permissions::place() && is_wp_error(Authoring::get($reference)))) {
			return self::unavailable();
		}
		return self::frame(
			0,
			$cast['title'],
			$cast['mode'],
			$cast['source'],
			$cast['heights'],
			Features::resolve($cast['features'], $cast['mode']),
			$fixed,
			$preview,
			true,
			$cast['reference']
		);
	}

	public static function render(
		int $id,
		int $fixed = 0,
		bool $preview = false,
		bool $placement_preview = false
	): string {
		if (
			$placement_preview &&
			(!Permissions::place() ||
				'publish' !== get_post_status($id) ||
				'' !== get_post_field('post_password', $id))
		) {
			return '';
		}
		if (!self::visible($id, $preview)) {
			return '';
		}
		$modeName = Modes::name($id);
		$mode = Modes::get($modeName);
		if (!$mode) {
			return self::unavailable();
		}
		return self::frame(
			$id,
			get_the_title($id),
			$modeName,
			(string) get_post_meta($id, $mode->source_key(), true),
			(array) get_post_meta($id, '_vibecode_cast_heights', true),
			Features::state($id),
			$fixed,
			$preview,
			$placement_preview
		);
	}

	private static function frame(
		int $id,
		string $title,
		string $mode_name,
		string $source,
		array $saved_heights,
		array $state,
		int $fixed,
		bool $preview,
		bool $placement_preview,
		string $reference = ''
	): string {
		$mode = Modes::get($mode_name);
		if (!$mode) {
			return self::unavailable();
		}
		if ('' === trim($source)) {
			return '';
		}
		$channel = wp_generate_uuid4();
		$document = $mode->document($source, $id, [
			'preview' => $preview,
			'placement_preview' => $placement_preview,
			'channel' => $channel,
			'state' => $state,
			'title' => $title,
			'repository_reference' => $reference
		]);
		if (is_wp_error($document)) {
			return self::unavailable();
		}
		$heights = Breakpoints::resolved($saved_heights);
		$variables = '';
		foreach ($heights as $key => $height) {
			$variables .=
				'--cast-height-' .
				$key .
				':' .
				($fixed ? min(10000, max(100, $fixed)) : $height) .
				'px;';
		}
		// srcdoc inherits the embedding URL as its base, including share and preview parameters.
		// Public Post Preview can clear the query's preview flag before rendering a placement.
		$previewDocument =
			$preview ||
			is_preview() ||
			wp_doing_ajax() ||
			(defined('REST_REQUEST') && REST_REQUEST) ||
			isset($_GET['_ppp']) ||
			isset($_GET['preview_nonce']);
		$frameSource =
			'extended' === $mode_name && $previewDocument && apply_filters('cast_vibecoded_content_isolate_preview_url', true)
				? 'src="data:text/html;charset=utf-8;base64,' . base64_encode($document) . '"'
				: 'srcdoc="' .
					htmlspecialchars($document, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true) .
					'"';
		$html =
			'<div class="cast-content" style="' .
			esc_attr($variables) .
			'"><iframe class="cast-frame" data-cast-id="' .
			absint($id) .
			'" data-cast-reference="' .
			esc_attr($reference) .
			'" title="' .
			esc_attr($title ?: __('Cast', 'cast-vibecoded-content')) .
			'" sandbox="' .
			esc_attr($mode->sandbox($preview)) .
			'" referrerpolicy="no-referrer" scrolling="no" loading="lazy" data-cast-mode="' .
			esc_attr($mode_name) .
			'" data-cast-channel="' .
			esc_attr($channel) .
			'" data-cast-fixed="' .
			($fixed ? '1' : '0') .
			'" data-cast-actions="' .
			esc_attr(
				wp_json_encode(
					array_values(
						(array) apply_filters(
							'cast_vibecoded_content_frame_actions',
							[],
							$id,
							$preview,
							$mode_name
						)
					)
				)
			) .
			'" data-cast-state="' .
			esc_attr(wp_json_encode($state)) .
			'" ' .
			$frameSource .
			'></iframe></div>';
		if (
			!$preview &&
			'static' === $mode_name &&
			($reference || ($id && '' === get_post_field('post_password', $id)))
		) {
			$html .=
				'<p><a target="_blank" rel="noopener noreferrer" href="' .
				esc_url(
					add_query_arg(
						[
							'action' => 'vibecode_cast_full',
							'id' => $id,
							'reference' => $reference
						],
						admin_url('admin-post.php')
					)
				) .
				'">' .
				esc_html__('Open full content', 'cast-vibecoded-content') .
				'</a></p>';
		}
		return $html;
	}

	private static function unavailable(): string {
		return '<p class="cast-unavailable">' .
			esc_html__('This content is currently unavailable.', 'cast-vibecoded-content') .
			'</p>';
	}

	public static function assets(): void {
		wp_enqueue_style(
			'cast-frames',
			plugins_url('assets/frames.css', CAST_CONTENT_FILE),
			[],
			substr(md5_file(dirname(CAST_CONTENT_FILE) . '/assets/frames.css'), 0, 12)
		);
		wp_add_inline_style('cast-frames', Breakpoints::css());
	}

	public static function full(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only access; publication and password checks follow.
		$id = isset($_GET['id']) && is_scalar($_GET['id']) ? absint($_GET['id']) : 0;
		$reference =
			isset($_GET['reference']) && is_string($_GET['reference'])
				? wp_unslash($_GET['reference'])
				: '';
		$cast = $reference ? Repository::snapshot($reference) : null;
		if (
			$reference
				? !$cast || 'static' !== $cast['mode']
				: !self::visible($id, false) ||
					'' !== get_post_field('post_password', $id) ||
					'static' !== Modes::name($id)
		) {
			wp_die(esc_html__('This content is unavailable.', 'cast-vibecoded-content'), '', [
				'response' => 404
			]);
		}
		nocache_headers();
		header('Content-Type: text/html; charset=UTF-8');
		header(
			"Content-Security-Policy: sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src https: http:; base-uri 'none'; form-action 'none'"
		);
		header('X-Robots-Tag: noindex');
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- StaticMode sanitizes content and emits an isolated complete document.
		echo (new StaticMode())->document(
			$cast ? $cast['source'] : (string) get_post_meta($id, '_vibecode_cast_code', true),
			$id,
			['full' => true, 'title' => $cast['title'] ?? get_the_title($id)]
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		exit();
	}
}
