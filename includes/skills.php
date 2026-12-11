<?php
namespace CompiledRogue\VibecodeCast;

defined('ABSPATH') || exit();

final class Skills {
	/** Bundled prose only; callers supply fixed identifiers, never request-supplied paths. */
	private static function sectionText(string $name): string {
		$path =
			dirname(CAST_CONTENT_FILE) .
			'/skills/' .
			('header' === $name ? 'header' : 'sections/' . $name) .
			'.md';
		$text = file_get_contents($path);
		if (false === $text) {
			throw new \RuntimeException('Missing bundled Cast Skill text: ' . esc_html($name));
		}
		return rtrim($text, "\r\n");
	}
	/** Trusted providers supply bytes; identical path/size rules for CLI and ZIP export. */
	public static function files(string $mode): array {
		$files = [];
		$total = 0;
		foreach (
			(array) apply_filters('cast_vibecoded_content_skill_files', [], $mode)
			as $path => $contents
		) {
			if (
				!is_string($path) ||
				!is_string($contents) ||
				!preg_match('#^(assets|references|examples)/[a-zA-Z0-9_./-]+$#D', $path) ||
				in_array('..', explode('/', $path), true) ||
				in_array('.', explode('/', $path), true) ||
				strpos($path, '//') !== false
			) {
				continue;
			}
			$total += strlen($contents);
			if ($total > 20 * 1024 * 1024 || count($files) >= 100) {
				break;
			}
			$files[$path] = $contents;
		}
		return $files;
	}
	/** Ordered sections: providers may append blocks or replace mode-specific blocks. */
	public static function sections(string $mode = 'static'): array {
		$sections = [
			'creation' => [
				'title' => 'Creation and deliverables',
				'blocks' => [
					'core' => self::sectionText('creation-core'),
					'format' => self::sectionText('creation-format')
				]
			],
			'runtime' => [
				'title' => 'Runtime contract',
				'blocks' => [
					'core' => self::sectionText('runtime-core'),
					'mode' => self::sectionText('runtime-mode')
				]
			],
			'responsive' => [
				'title' => 'Responsive layout and heights',
				'blocks' => [
					'core' => self::sectionText('responsive-core')
				]
			],
			'accessibility' => [
				'title' => 'Accessibility and interaction',
				'blocks' => [
					'core' => self::sectionText('accessibility-core')
				]
			],
			'security' => [
				'title' => 'Execution and security boundary',
				'blocks' => [
					'mode' => self::sectionText('security-mode'),
					'core' => self::sectionText('security-core')
				]
			],
			'features' => [
				'title' => 'Registered features',
				'blocks' => []
			],
			'client' => [
				'title' => 'Client guidance and design reference',
				'blocks' => []
			],
			'validation' => [
				'title' => 'Validation',
				'blocks' => [
					'core' => self::sectionText('validation-core')
				]
			],
			'publishing' => [
				'title' => 'Reusable asset workflow',
				'blocks' => [
					'core' => str_replace(
						'{{block_title}}',
						Plugin::ui_label('block'),
						self::sectionText('publishing-core')
					)
				]
			]
		];
		$sections['creation']['blocks']['format'] = str_replace(
			'{{supported_tags}}',
			implode(', ', array_unique(array_merge(Sanitizer::tags(), ['a', 'img']))),
			$sections['creation']['blocks']['format']
		);
		$registry = [];
		foreach (Breakpoints::get() as $key => $entry) {
			$registry[] =
				'- ' . $key . ': ' . $entry['label'] . ', minimum ' . $entry['minWidth'] . 'px';
		}
		$sections['responsive']['blocks']['registry'] = implode("\n", $registry);
		$sections['publishing']['blocks']['cli'] = self::sectionText('publishing-cli');
		return (array) apply_filters('cast_vibecoded_content_skill_sections', $sections, $mode);
	}

	public static function text(string $mode = 'static'): string {
		$text = self::sectionText('header') . "\n";
		foreach (self::sections($mode) as $section) {
			$blocks = array_filter((array) ($section['blocks'] ?? []), 'is_string');
			$blocks = array_filter($blocks, static function ($value) {
				return '' !== trim($value);
			});
			if (!$blocks) {
				continue;
			}
			$text .= "\n## " . $section['title'] . "\n\n" . implode("\n\n", $blocks) . "\n";
		}
		return (string) apply_filters('cast_vibecoded_content_skill', $text, $mode);
	}

	public static function page(): void {
		if (!current_user_can('cast_author')) {
			return;
		}
		echo '<div class="wrap"><h1>' .
			esc_html__('Authoring instructions', 'cast-vibecoded-content') .
			'</h1><p>' .
			esc_html__(
				'Use these installation-specific instructions with your preferred AI tool.',
				'cast-vibecoded-content'
			) .
			'</p>';
		echo '<form method="post" action="' .
			esc_url(admin_url('admin-post.php')) .
			'"><input type="hidden" name="action" value="cast_create_sample">';
		wp_nonce_field('cast_sample');
		submit_button(__('Open or create My First Cast', 'cast-vibecoded-content'), 'secondary');
		echo '</form>';
		foreach (
			(array) apply_filters('cast_vibecoded_content_authoring_modes', Modes::all())
			as $name => $mode
		) {
			echo '<h2>' .
				esc_html($mode->label()) .
				'</h2><textarea class="large-text code cast-skill" rows="18" readonly aria-label="' .
				esc_attr($mode->label()) .
				'">' .
				esc_textarea(self::text($name)) .
				'</textarea><p><button type="button" class="button cast-copy">' .
				esc_html__('Copy instructions', 'cast-vibecoded-content') .
				'</button> <a class="button" href="' .
				esc_url(
					wp_nonce_url(
						add_query_arg(
							[
								'action' => 'cast_skill',
								'mode' => $name
							],
							admin_url('admin-post.php')
						),
						'cast_skill'
					)
				) .
				'">' .
				esc_html__('Download SKILL.md', 'cast-vibecoded-content') .
				'</a></p>';
			do_action('cast_vibecoded_content_skill_downloads', $name);
		}
		echo '<p role="status" id="cast-copy-status"></p></div>';
	}

	public static function download(): void {
		if (!current_user_can('cast_author')) {
			wp_die('Forbidden', '', ['response' => 403]);
		}
		check_admin_referer('cast_skill');
		$mode =
			isset($_GET['mode']) && is_string($_GET['mode'])
				? sanitize_key(wp_unslash($_GET['mode']))
				: 'static';
		if (!Modes::get($mode)) {
			wp_die('Unavailable', '', ['response' => 404]);
		}
		// Keep Markdown frontmatter at byte zero despite buffered output from other code.
		while (ob_get_level() > 0) {
			if (!ob_end_clean()) {
				break;
			}
		}
		if (headers_sent()) {
			wp_die('The download could not start because output was already sent.');
		}
		nocache_headers();
		header('Content-Type: text/markdown; charset=UTF-8');
		header('Content-Disposition: attachment; filename="SKILL.md"');
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain-text Markdown attachment, not HTML.
		echo self::text($mode);
		exit();
	}
}
