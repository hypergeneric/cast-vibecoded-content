<?php
namespace CompiledRogue\VibecodeCast;

defined('ABSPATH') || exit();

/** Native WordPress table presentation for the shared, source-authorized library. */
final class LibraryTable extends \WP_List_Table {
	private $counts = ['all' => 0, 'theme' => 0, 'wordpress' => 0];
	private $storage = '';
	private $has_search = false;

	public function __construct() {
		parent::__construct(['singular' => 'cast', 'plural' => 'casts', 'ajax' => false]);
	}

	public function get_columns() {
		$columns = [
			'cb' => '<input type="checkbox" />',
			'title' => __('Title', 'cast-vibecoded-content'),
			'shortcode' => __('Shortcode', 'cast-vibecoded-content'),
			'author' => __('Author', 'cast-vibecoded-content'),
			'storage' => __('Type', 'cast-vibecoded-content'),
			'modified' => __('Date', 'cast-vibecoded-content')
		];
		if (!$this->counts['theme']) {
			unset($columns['storage']);
		}
		return $columns;
	}

	protected function get_bulk_actions() {
		return EMPTY_TRASH_DAYS ? ['trash' => __('Move to Trash', 'cast-vibecoded-content')] : [];
	}

	protected function column_cb($item) {
		if (!EMPTY_TRASH_DAYS || $item['readOnly'] || !current_user_can('delete_post', $item['id'])) {
			return '';
		}
		return '<input type="checkbox" name="cast_ids[]" value="' .
			absint($item['id']) .
			'" aria-label="' .
			esc_attr(
				sprintf(
					/* translators: %s: Cast title. */
					__('Select %s', 'cast-vibecoded-content'),
					$item['title'] ?: __('(no title)', 'cast-vibecoded-content')
				)
			) .
			'">';
	}

	protected function get_sortable_columns() {
		return array_intersect_key(
			[
				'title' => ['title', false],
				'storage' => ['storage', false],
				'modified' => ['modified', true]
			],
			$this->get_columns()
		);
	}

	public function prepare_items() {
		$search =
			isset($_GET['s']) && is_string($_GET['s'])
				? sanitize_text_field(wp_unslash($_GET['s']))
				: '';
		$this->has_search = '' !== $search;
		$this->storage = in_array($_GET['storage'] ?? '', ['theme', 'wordpress'], true)
			? $_GET['storage']
			: '';
		$orderby = in_array($_GET['orderby'] ?? '', ['title', 'storage', 'modified'], true)
			? $_GET['orderby']
			: 'modified';
		$order = 'asc' === ($_GET['order'] ?? '') ? 1 : -1;
		// Summary records only, never source HTML. This gives accurate authorized counts
		// and common sorting across both storage sources without manufacturing WP_Posts.
		$items = [];
		$page = 1;
		do {
			$result = Authoring::listing($page, 100, 'any', $search);
			if (is_wp_error($result)) {
				break;
			}
			foreach ($result['items'] as $item) {
				++$this->counts['all'];
				++$this->counts[$item['storage']];
				if (!$this->storage || $this->storage === $item['storage']) {
					$items[] = $item;
				}
			}
			$page = $result['nextPage'];
		} while ($page);
		usort($items, static function ($a, $b) use ($orderby, $order) {
			$result = strnatcasecmp($a[$orderby], $b[$orderby]);
			return $order * ($result ?: strcmp((string) $a['id'], (string) $b['id']));
		});
		$this->_column_headers = [$this->get_columns(), [], $this->get_sortable_columns(), 'title'];
		$this->set_pagination_args(['total_items' => count($items), 'per_page' => 20]);
		$this->items = array_slice($items, ($this->get_pagenum() - 1) * 20, 20);
	}

	protected function get_views() {
		$base = admin_url('edit.php?post_type=' . Plugin::TYPE . '&page=cast-library');
		$views = [];
		foreach (
			[
				'all' => __('All', 'cast-vibecoded-content'),
				'theme' => Plugin::ui_label('themes'),
				'wordpress' => Plugin::ui_label('editables')
			]
			as $key => $label
		) {
			if ('theme' === $key && 0 === (int) $this->counts[$key]) {
				continue;
			}
			$current = ($this->storage ?: 'all') === $key;
			$views[$key] =
				'<a href="' .
				esc_url(add_query_arg('storage', 'all' === $key ? '' : $key, $base)) .
				'"' .
				($current ? ' class="current" aria-current="page"' : '') .
				'>' .
				esc_html($label) .
				' <span class="count">(' .
				(int) $this->counts[$key] .
				')</span></a>';
		}
		$views['trash'] =
			'<a href="' .
			esc_url(admin_url('edit.php?post_type=' . Plugin::TYPE . '&post_status=trash')) .
			'">' .
			esc_html__('Trash', 'cast-vibecoded-content') .
			'</a>';
		return $views;
	}
	/** A search with no matches is not an empty library. */
	public function is_empty_library(): bool {
		return !$this->has_search && 0 === $this->counts['all'];
	}

	public function no_items() {
		esc_html_e('No Casts found.', 'cast-vibecoded-content');
	}

	protected function column_title($item) {
		$id = $item['id'];
		$preview = Library::preview_url($id);
		$edit = $item['readOnly'] ? $preview : get_edit_post_link($id, 'raw');
		$actions = [];
		if (!$item['readOnly']) {
			$actions['edit'] =
				'<a href="' .
				esc_url($edit) .
				'">' .
				esc_html__('Edit', 'cast-vibecoded-content') .
				'</a>';
		}
		$actions['cast_preview'] =
			'<a class="cast-library-preview" href="' .
			esc_url($preview) .
			'">' .
			esc_html__('Preview', 'cast-vibecoded-content') .
			'</a>';
		$export = wp_nonce_url(
			add_query_arg(['action' => 'cast_package_export', 'id' => $id], admin_url('admin-post.php')),
			'cast_package_export_' . $id
		);
		$actions['export'] =
			'<a href="' .
			esc_url($export) .
			'">' .
			esc_html__('Export', 'cast-vibecoded-content') .
			'</a>';
		$actions['duplicate'] =
			'<button type="submit" class="button-link" form="cast-duplicate-form" name="id" value="' .
			esc_attr($id) .
			'">' .
			esc_html__('Duplicate', 'cast-vibecoded-content') .
			'</button>';
		if (!$item['readOnly'] && current_user_can('delete_post', $id)) {
			$actions['trash'] =
				'<a class="submitdelete" href="' .
				esc_url(get_delete_post_link($id)) .
				'">' .
				esc_html__('Trash', 'cast-vibecoded-content') .
				'</a>';
		}
		return '<strong><a class="row-title' .
			($item['readOnly'] ? ' cast-library-preview' : '') .
			'" href="' .
			esc_url($edit) .
			'">' .
			esc_html($item['title'] ?: __('(no title)', 'cast-vibecoded-content')) .
			'</a></strong>' .
			$this->row_actions($actions);
	}

	protected function column_default($item, $column_name) {
		if ('shortcode' === $column_name) {
			$shortcode = $item['readOnly']
				? '[cast-vibecoded-content ref="' . $item['reference'] . '"]'
				: '[cast-vibecoded-content id="' . $item['id'] . '"]';
			return '<span class="cast-shortcode-copy"><code>' .
				esc_html($shortcode) .
				'</code><button type="button" class="button-link cast-copy-shortcode" aria-label="' .
				esc_attr__('Copy shortcode', 'cast-vibecoded-content') .
				'" title="' .
				esc_attr__('Copy shortcode', 'cast-vibecoded-content') .
				'"><span class="dashicons dashicons-admin-page" aria-hidden="true"></span></button><span class="screen-reader-text" role="status"></span></span>';
		}
		if ('author' === $column_name) {
			if ($item['readOnly']) {
				return '—';
			}
			$author = get_userdata((int) get_post_field('post_author', $item['id']));
			return $author ? esc_html($author->display_name) : '—';
		}
		if ('storage' === $column_name) {
			return esc_html(
				$item['readOnly'] ? Plugin::ui_label('theme') : Plugin::ui_label('editable')
			);
		}
		if ('modified' === $column_name) {
			return $item['modified']
				? esc_html(
					get_date_from_gmt(
						$item['modified'],
						get_option('date_format') . ' ' . get_option('time_format')
					)
				)
				: '—';
		}
		return '';
	}
}
