<?php
namespace CompiledRogue\VibecodeCast;

defined('ABSPATH') || exit();

final class Sanitizer {
	/** Return the structural/content tags accepted by the Static sanitizer. */
	public static function tags(): array {
		return [
			'section',
			'article',
			'aside',
			'main',
			'header',
			'footer',
			'p',
			'div',
			'span',
			'h1',
			'h2',
			'h3',
			'h4',
			'h5',
			'h6',
			'ul',
			'ol',
			'li',
			'dl',
			'dt',
			'dd',
			'blockquote',
			'pre',
			'code',
			'strong',
			'em',
			'b',
			'i',
			'u',
			's',
			'small',
			'sub',
			'sup',
			'br',
			'hr',
			'figure',
			'figcaption',
			'table',
			'thead',
			'tbody',
			'tfoot',
			'tr',
			'th',
			'td',
			'caption',
			'details',
			'summary'
		];
	}

	public static function sanitize($html): string {
		$allowed = [];
		foreach (self::tags() as $tag) {
			$allowed[$tag] = [
				'style' => true,
				'class' => true,
				'id' => true,
				'title' => true,
				'lang' => true,
				'dir' => true
			];
		}
		$allowed['a'] = [
			'href' => true,
			'title' => true,
			'style' => true
		];
		$allowed['img'] = [
			'src' => true,
			'alt' => true,
			'width' => true,
			'height' => true,
			'style' => true
		];
		// Remove script/stylesheet text for readable output. KSES is the security boundary.
		$html = preg_replace('#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', (string) $html);
		// Authored inline CSS must not re-enable nested scrolling.
		$no_scrolling = static function ($properties) {
			return array_values(
				array_diff($properties, [
					'overflow',
					'overflow-x',
					'overflow-y',
					'scrollbar-width',
					'scrollbar-color'
				])
			);
		};
		add_filter('safe_style_css', $no_scrolling, PHP_INT_MAX);
		try {
			return wp_kses($html, $allowed, ['http', 'https', 'mailto', 'tel']);
		} finally {
			remove_filter('safe_style_css', $no_scrolling, PHP_INT_MAX);
		}
	}
}
