<?php
namespace CompiledRogue\VibecodeCast;

defined('ABSPATH') || exit();

final class StaticMode implements Mode {
	public function label(): string {
		return __('Static HTML', 'cast-vibecoded-content');
	}

	public function source_key(): string {
		return '_vibecode_cast_code';
	}

	public function sanitize(string $source): string {
		return Sanitizer::sanitize($source);
	}

	public function can_edit(int $id): bool {
		return 0 === $id ? Permissions::create() : Permissions::edit($id);
	}

	public function sandbox(bool $preview): string {
		return '';
	}

	public function document(string $source, int $id, array $context) {
		$styles = new \WP_Styles();
		$styles->add('cast-document', false);
		$css =
			'html,body{margin:0;background:transparent}body{overflow-wrap:anywhere}*,*::before,*::after{box-sizing:border-box}img{max-width:100%;height:auto}';
		if (empty($context['full'])) {
			$css .=
				'html,body{overflow:hidden!important}*,*::before,*::after{overflow:clip!important;scrollbar-width:none!important}*::-webkit-scrollbar{display:none!important}';
		}
		$styles->add_inline_style('cast-document', $css);
		$styles->enqueue('cast-document');
		ob_start();
		$styles->do_items();
		$head = ob_get_clean();
		return '<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src &#39;none&#39;; script-src &#39;none&#39;; style-src &#39;unsafe-inline&#39;; img-src https: http:; base-uri &#39;none&#39;; form-action &#39;none&#39;"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' .
			esc_html($context['title'] ?? get_the_title($id)) .
			'</title>' .
			$head .
			'</head><body>' .
			$this->sanitize($source) .
			'</body></html>';
	}
}
