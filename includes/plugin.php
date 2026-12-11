<?php
namespace CompiledRogue\VibecodeCast;

defined('ABSPATH') || exit();

final class Plugin {
	public const API_VERSION = 2;
	public const TYPE = 'cr-vibecode-cast';
	/** Display labels only; identifiers remain stable across optional editions. */
	public static function ui_label(string $key): string {
		$labels = apply_filters('cast_vibecoded_content_ui_labels', [
			'search' => __('Search Casts', 'cast-vibecoded-content'),
			'theme' => __('Theme Cast', 'cast-vibecoded-content'),
			'themes' => __('Theme Casts', 'cast-vibecoded-content'),
			'editable' => __('Editable Cast', 'cast-vibecoded-content'),
			'editables' => __('Editable Casts', 'cast-vibecoded-content'),
			'workspace' => __('Cast workspace', 'cast-vibecoded-content'),
			'saved' => __('Cast saved.', 'cast-vibecoded-content'),
			'singular' => __('Cast', 'cast-vibecoded-content'),
			'plural' => __('Casts', 'cast-vibecoded-content'),
			'library' => __('Cast Library', 'cast-vibecoded-content'),
			'add' => __('Add Cast', 'cast-vibecoded-content'),
			'settings' => __('Cast settings', 'cast-vibecoded-content'),
			'preview' => __('Cast preview', 'cast-vibecoded-content'),
			'block' => __('Cast Vibecoded Content', 'cast-vibecoded-content'),
			'description' => __(
				'Casts are reusable content and interactive experiences you can place throughout your website.',
				'cast-vibecoded-content'
			)
		]);
		return (string) ($labels[$key] ?? '');
	}

	public static function boot(): void {
		Packages::boot();
		Library::boot();
		add_filter(
			'wp_untrash_post_status',
			static function ($status, $id, $previous) {
				return self::TYPE === get_post_type($id) ? $previous : $status;
			},
			10,
			3
		);
		add_filter('views_edit-' . self::TYPE, static function ($views) {
			return array_intersect_key($views, array_flip(['all', 'trash']));
		});
		add_filter(
			'post_date_column_status',
			static function ($label, $post) {
				return self::TYPE === $post->post_type ? __('Saved', 'cast-vibecoded-content') : $label;
			},
			10,
			2
		);
		PackageAdmin::boot();
		add_filter('wp_insert_post_data', [Editor::class, 'guard_save'], 30, 2);
		add_filter('post_row_actions', [Editor::class, 'row_actions'], 10, 2);
		add_filter('bulk_actions-edit-' . self::TYPE, static function ($actions) {
			unset($actions['edit']);
			return $actions;
		});
		add_filter('post_updated_messages', [Editor::class, 'messages']);
		add_action('admin_notices', static function () {
			$key = 'cast_source_notice_' . get_current_user_id();
			$message = get_transient($key);
			if ($message) {
				delete_transient($key);
				echo '<div class="notice notice-error"><p>' . esc_html($message) . '</p></div>';
			}
		});
		add_action('admin_post_cast_permissions', [Permissions::class, 'save']);
		add_filter('map_meta_cap', [Permissions::class, 'map'], 10, 3);
		add_action('init', [self::class, 'register']);
		add_action('wp_enqueue_scripts', [Renderer::class, 'assets']);
		// Block canvas assets also cover shortcodes rendered by third-party blocks.
		add_action('enqueue_block_assets', static function () {
			if (is_admin()) {
				Renderer::assets();
			}
		});
		add_action('admin_enqueue_scripts', [Editor::class, 'assets']);
		add_action('add_meta_boxes_' . self::TYPE, [Editor::class, 'boxes']);
		add_action('save_post_' . self::TYPE, [Editor::class, 'save']);
		add_filter(
			'use_block_editor_for_post_type',
			static function ($use, $type) {
				return self::TYPE === $type ? false : $use;
			},
			10,
			2
		);
		add_action('admin_menu', static function () {
			add_submenu_page(
				'edit.php?post_type=' . self::TYPE,
				self::ui_label('settings'),
				__('Settings', 'cast-vibecoded-content'),
				'manage_options',
				'cast-settings',
				[Permissions::class, 'page']
			);
			add_submenu_page(
				'edit.php?post_type=' . self::TYPE,
				__('Agent skill', 'cast-vibecoded-content'),
				__('Agent skill', 'cast-vibecoded-content'),
				'cast_author',
				'cast-skill',
				[Skills::class, 'page']
			);
		});
		add_action('admin_post_cast_skill', [Skills::class, 'download']);
		add_action('admin_post_cast_convert', [Editor::class, 'convert']);
		add_action('admin_post_cast_create_sample', [Editor::class, 'sample']);
		add_action('admin_post_vibecode_cast_full', [Renderer::class, 'full']);
		add_action('admin_post_nopriv_vibecode_cast_full', [Renderer::class, 'full']);
		add_filter('wp_get_revision_ui_diff', [Storage::class, 'diff'], 10, 3);
		add_action(
			'wp_restore_post_revision',
			static function ($id, $revision) {
				do_action('cast_vibecoded_content_revision_restored', $id, $revision);
			},
			10,
			2
		);
		add_action('rest_api_init', [Library::class, 'register']);
		add_action('enqueue_block_editor_assets', [Library::class, 'assets']);
		add_filter('manage_' . self::TYPE . '_posts_columns', static function ($columns) {
			$columns['cast_shortcode'] = __('Shortcode', 'cast-vibecoded-content');
			return $columns;
		});
		add_action('manage_' . self::TYPE . '_posts_custom_column', [Library::class, 'column'], 10, 2);
	}

	public static function register(): void {
		register_post_type(self::TYPE, [
			'labels' => [
				'name' => __('Vibecode Casts', 'cast-vibecoded-content'),
				'singular_name' => __('Cast', 'cast-vibecoded-content'),
				'add_new_item' => __('Add Cast', 'cast-vibecoded-content'),
				'edit_item' => __('Edit Cast', 'cast-vibecoded-content')
			],
			'public' => false,
			'show_ui' => true,
			'show_in_rest' => false,
			'rewrite' => false,
			'query_var' => false,
			'menu_icon' => 'dashicons-editor-code',
			'supports' => ['title', 'revisions'],
			'map_meta_cap' => true,
			'capability_type' => ['cr-vibecode-cast', 'cr-vibecode-casts'],
			'capabilities' => [
				'edit_posts' => 'cast_author',
				'edit_others_posts' => 'cast_author',
				'create_posts' => 'cast_author',
				'publish_posts' => 'cast_author',
				'edit_published_posts' => 'cast_author',
				'edit_private_posts' => 'cast_author',
				'delete_posts' => 'cast_author',
				'delete_others_posts' => 'cast_author',
				'delete_published_posts' => 'cast_author',
				'delete_private_posts' => 'cast_author',
				'read_private_posts' => 'cast_author'
			]
		]);
		Storage::register();
		wp_register_script(
			'cast-editor-block',
			plugins_url('assets/editor.js', CAST_CONTENT_FILE),
			['wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n', 'wp-api-fetch'],
			substr(md5_file(dirname(CAST_CONTENT_FILE) . '/assets/editor.js'), 0, 12),
			true
		);
		wp_set_script_translations('cast-editor-block', 'cast-vibecoded-content');
		register_block_type('cr-vibecode-cast/cast', [
			'api_version' => 3,
			'editor_script' => 'cast-editor-block',
			'attributes' => [
				'id' => [
					'type' => 'integer',
					'default' => 0
				],
				'reference' => ['type' => 'string', 'default' => ''],
				'height' => [
					'type' => 'integer',
					'default' => 0
				]
			],
			'render_callback' => static function ($attrs) {
				return Renderer::reference(
					$attrs['reference'] ?? '' ?: $attrs['id'] ?? 0,
					absint($attrs['height'] ?? 0)
				);
			}
		]);
		add_shortcode('cast-vibecoded-content', static function ($attrs) {
			$attrs = shortcode_atts(
				[
					'id' => 0,
					'slug' => '',
					'ref' => '',
					'height' => 0
				],
				$attrs,
				'cast-vibecoded-content'
			);
			$id = absint($attrs['id']);
			if (!$id && $attrs['slug']) {
				$post = get_page_by_path(sanitize_title($attrs['slug']), OBJECT, self::TYPE);
				$id = $post ? $post->ID : 0;
			}
			return Renderer::reference($attrs['ref'] ?: $id, absint($attrs['height']));
		});
	}
}
