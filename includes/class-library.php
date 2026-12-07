<?php
namespace CompiledRogue\VibecodeCast;

defined( 'ABSPATH' ) || exit;

/** Authenticated, read-only placement picker. Never exposes drafts or editable source. */
final class Library {
	public static function boot(): void {
		add_action( 'admin_menu', static function () {
			$parent = 'edit.php?post_type=' . Plugin::TYPE;
			remove_submenu_page( $parent, $parent );
			$hook = add_submenu_page( $parent, 'Cast Library', 'Cast Library', 'cast_author', 'cast-library', [ self::class, 'page' ], 0 );
			add_action( 'load-' . $hook, static function () { if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { self::bulk_action(); } } );
		}, 99 );
		add_action( 'load-edit.php', static function () {
			// Retain WordPress's native trash and bulk-action handlers, not a second normal library.
			if ( Plugin::TYPE === ( $_GET['post_type'] ?? '' ) && empty( $_GET['page'] ) && empty( $_GET['post_status'] ) && empty( $_REQUEST['action'] ) && 'GET' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
				wp_safe_redirect( admin_url( 'edit.php?post_type=' . Plugin::TYPE . '&page=cast-library' ) ); exit;
			}
		} );
		add_action( 'admin_post_cast_library_preview', [ self::class, 'preview_document' ] );
		add_action( 'admin_enqueue_scripts', [ self::class, 'admin_assets' ] );
		add_action( 'admin_post_cast_duplicate', [ self::class, 'duplicate' ] );
	}
	public static function preview_url( $id ): string {
		return add_query_arg( [ 'action' => 'cast_library_preview', 'id' => $id ], admin_url( 'admin-post.php' ) );
	}
	public static function admin_assets(): void {
		if ( 'cast-library' !== ( $_GET['page'] ?? '' ) || ! Permissions::create() ) { return; }
		add_thickbox();
		wp_enqueue_style( 'cast-library-preview', plugins_url( 'assets/library-preview.css', CAST_CONTENT_FILE ), [ 'thickbox' ], substr( md5_file( dirname( CAST_CONTENT_FILE ) . '/assets/library-preview.css' ), 0, 12 ) );
		wp_enqueue_script( 'cast-library-preview', plugins_url( 'assets/library-preview.js', CAST_CONTENT_FILE ), [ 'thickbox' ], substr( md5_file( dirname( CAST_CONTENT_FILE ) . '/assets/library-preview.js' ), 0, 12 ), true );
		$selected = isset( $_GET['cast'] ) && is_string( $_GET['cast'] ) ? wp_unslash( $_GET['cast'] ) : '';
		$id = Repository::is_reference( $selected ) ? $selected : absint( $selected );
		wp_localize_script( 'cast-library-preview', 'CastLibraryPreview', [ 'copied' => __( 'Copied!', 'cast-vibecoded-content' ), 'copyFailed' => __( 'Copy failed. Select and copy the shortcode manually.', 'cast-vibecoded-content' ), 'title' => __( 'Cast preview', 'cast-vibecoded-content' ), 'initialUrl' => $id ? self::preview_url( $id ) : '' ] );
	}
	/** Read-only, authenticated preview document; source and configuration are not returned. */
	public static function preview_document(): void {
		$input = isset( $_GET['id'] ) && is_string( $_GET['id'] ) ? wp_unslash( $_GET['id'] ) : '';
		$id = Repository::is_reference( $input ) ? $input : absint( $input );
		$cast = Authoring::get( $id );
		if ( is_wp_error( $cast ) ) { wp_die( esc_html( $cast->get_error_message() ), '', [ 'response' => 403 ] ); }
		nocache_headers();
		header( 'Content-Type: text/html; charset=UTF-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Frame-Options: SAMEORIGIN' );
		Renderer::assets();
		Editor::preview_assets();
		// Resolve before printing assets so the mode and theme enqueue their normal runtime.
		$html = Renderer::reference( $id, 0, true );
		echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html( $cast['title'] ) . '</title>';
		wp_print_styles(); wp_print_head_scripts();
		echo '<style>html,body{margin:0;background:#fff}body{padding:20px;box-sizing:border-box} .cast-preview-scroll{max-height:calc(100vh - 110px)}</style></head><body>';
		Editor::preview_view( $html );
		wp_print_footer_scripts();
		echo '</body></html>';
		exit;
	}
	public static function duplicate(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! Permissions::create() ) { wp_die( 'Forbidden', '', [ 'response' => 403 ] ); }
		check_admin_referer( 'cast_duplicate' );
		$input = isset( $_POST['id'] ) && is_string( $_POST['id'] ) ? wp_unslash( $_POST['id'] ) : '';
		$id = Repository::is_reference( $input ) ? $input : absint( $input );
		$result = Authoring::duplicate( $id );
		if ( is_wp_error( $result ) ) { wp_die( esc_html( $result->get_error_message() ) ); }
		wp_safe_redirect( get_edit_post_link( $result['id'], 'raw' ) ); exit;
	}
	public static function bulk_action(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! Permissions::create() ) { wp_die( 'Forbidden', '', [ 'response' => 403 ] ); }
		check_admin_referer( 'bulk-casts' );
		$action = ( $_POST['action'] ?? '-1' ) !== '-1' ? $_POST['action'] : ( $_POST['action2'] ?? '-1' );
		if ( 'trash' !== $action ) { wp_die( esc_html__( 'Choose Move to Trash.', 'cast-vibecoded-content' ), '', [ 'response' => 400 ] ); }
		$ids = $_POST['cast_ids'] ?? [];
		if ( ! is_array( $ids ) || count( $ids ) > 100 ) { wp_die( 'Invalid selection.', '', [ 'response' => 400 ] ); }
		foreach ( $ids as $id ) { if ( ! is_string( $id ) || ! ctype_digit( $id ) || (int) $id < 1 || (string) (int) $id !== $id ) { wp_die( 'Invalid selection.', '', [ 'response' => 400 ] ); } }
		$result = Authoring::bulk_trash( array_map( 'intval', $ids ) );
		if ( is_wp_error( $result ) ) { wp_die( esc_html( $result->get_error_message() ), '', [ 'response' => 400 ] ); }
		$url = admin_url( 'edit.php?post_type=' . Plugin::TYPE . '&page=cast-library' );
		wp_safe_redirect( add_query_arg( [ 'cast_trashed' => count( $result['trashed'] ), 'cast_failed' => implode( ',', $result['failed'] ) ], $url ) ); exit;
	}
	public static function page(): void {
		if ( ! Permissions::create() ) { return; }
		if ( ! class_exists( 'WP_List_Table' ) ) { require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php'; }
		require_once __DIR__ . '/class-library-table.php';
		$table = new LibraryTable();
		$table->prepare_items();
		echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Cast Library', 'cast-vibecoded-content' ) . '</h1> <a class="page-title-action" href="' . esc_url( admin_url( 'post-new.php?post_type=' . Plugin::TYPE ) ) . '">' . esc_html__( 'Add Cast', 'cast-vibecoded-content' ) . '</a><hr class="wp-header-end"><p>' . esc_html__( 'Casts are reusable content and interactive experiences you can place throughout your website.', 'cast-vibecoded-content' ) . '</p>';
		if ( isset( $_GET['cast_trashed'] ) && is_scalar( $_GET['cast_trashed'] ) ) {
			/* translators: %d: Number of Casts moved to Trash. */
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( __( '%d Casts moved to Trash. Their placements are now unavailable.', 'cast-vibecoded-content' ), absint( $_GET['cast_trashed'] ) ) ) . '</p></div>';
		}
		if ( ! empty( $_GET['cast_failed'] ) && is_string( $_GET['cast_failed'] ) ) {
			/* translators: %s: Comma-separated Cast IDs. */
			echo '<div class="notice notice-error"><p>' . esc_html( sprintf( __( 'Could not verify trashing these Cast IDs: %s. Inspect them before retrying.', 'cast-vibecoded-content' ), sanitize_text_field( wp_unslash( $_GET['cast_failed'] ) ) ) ) . '</p></div>';
		}
		if ( $table->is_empty_library() ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="cast_create_sample">';
			wp_nonce_field( 'cast_sample' );
			submit_button( __( 'Install sample Cast', 'cast-vibecoded-content' ), 'primary' );
			echo '</form>';
		}
		$table->views();
		echo '<form id="cast-duplicate-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="cast_duplicate">';
		wp_nonce_field( 'cast_duplicate' );
		echo '</form><form method="get"><input type="hidden" name="post_type" value="' . esc_attr( Plugin::TYPE ) . '"><input type="hidden" name="page" value="cast-library">';
		if ( in_array( $_GET['storage'] ?? '', [ 'theme', 'wordpress' ], true ) ) { echo '<input type="hidden" name="storage" value="' . esc_attr( $_GET['storage'] ) . '">'; }
		$table->search_box( __( 'Search Casts', 'cast-vibecoded-content' ), 'cast-search' );
		echo '</form><form method="post" action="' . esc_url( admin_url( 'edit.php?post_type=' . Plugin::TYPE . '&page=cast-library' ) ) . '">';
		$table->display();
		echo '</form></div>';
	}

	public static function register(): void {
		register_rest_route(
			'cast-vibecoded-content/v1',
			'/casts',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'search' ),
				'permission_callback' => array( Permissions::class, 'place' ),
				'args'                => array(
					'search' => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
		register_rest_route( 'cast-vibecoded-content/v1', '/theme/(?P<uuid>[a-fA-F0-9-]{36})', [ 'methods' => 'GET', 'callback' => [ self::class, 'builtin_preview' ], 'permission_callback' => [ Permissions::class, 'place' ] ] );
		register_rest_route( 'cast-vibecoded-content/v1', '/builtins/(?P<uuid>[a-fA-F0-9-]{36})', array(
			'methods' => 'GET', 'callback' => array( self::class, 'builtin_preview' ), 'permission_callback' => array( Permissions::class, 'place' ),
		) );
		register_rest_route(
			'cast-vibecoded-content/v1',
			'/casts/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'preview' ),
				'permission_callback' => array( Permissions::class, 'place' ),
			)
		);
	}
	public static function search( \WP_REST_Request $request ): array {
		$posts = get_posts(
			array(
				'post_type'    => Plugin::TYPE,
				'post_status'  => 'publish',
				'has_password' => false,
				'numberposts'  => 50,
				'orderby'      => 'title',
				'order'        => 'ASC',
				's'            => $request->get_param( 'search' ) ?: '',
			)
		);
		$result = array_map(
			static function ( $post ) {
				return array(
					'id'    => $post->ID,
					'title' => $post->post_title,
				);
			},
			$posts
		);
		$search = (string) ( $request->get_param( 'search' ) ?: '' );
		foreach ( Repository::all() as $cast ) {
			if ( $search && stripos( $cast['title'], $search ) === false ) { continue; }
			$result[] = array( 'id' => 0, 'reference' => $cast['reference'], 'title' => $cast['title'] . ' — Theme Cast', 'storage' => 'theme', 'readOnly' => true );
		}
		return $result;
	}
	public static function builtin_preview( \WP_REST_Request $request ) {
		$cast = Repository::get( 'builtin:' . $request['uuid'] );
		if ( ! $cast ) { return new \WP_Error( 'cast_unavailable', 'Cast unavailable.', array( 'status' => 404 ) ); }
		$response = new \WP_REST_Response( array( 'id' => 0, 'reference' => $cast['reference'], 'title' => $cast['title'] . ' — Theme Cast', 'html' => '<style>' . file_get_contents( dirname( CAST_CONTENT_FILE ) . '/assets/frames.css' ) . Breakpoints::css() . '</style>' . Renderer::reference( $cast['reference'], 0, true ) ) );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
	public static function preview( \WP_REST_Request $request ) {
		$id   = absint( $request['id'] );
		$post = get_post( $id );
		if ( ! $post || Plugin::TYPE !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return new \WP_Error( 'cast_unavailable', __( 'This Cast is unavailable.', 'cast-vibecoded-content' ), array( 'status' => 404 ) );
		}
		$html     = '<style>' . file_get_contents( dirname( CAST_CONTENT_FILE ) . '/assets/frames.css' ) . Breakpoints::css() . '</style>' . Renderer::render( $id, 0, true, true );
		$response = new \WP_REST_Response(
			array(
				'id'    => $id,
				'title' => $post->post_title,
				'html'  => $html,
			)
		);
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
	public static function assets(): void {
		wp_localize_script(
			'cast-editor-block',
			'vibecodeCastLibrary',
			array(
				'canPlace'   => Permissions::place(),
				'libraryUrl' => current_user_can( 'cast_author' ) ? admin_url( 'edit.php?post_type=' . Plugin::TYPE ) : '',
			)
		);
	}
	public static function column( string $column, int $id ): void {
		if ( 'cast_shortcode' === $column && 'publish' === get_post_status( $id ) ) {
			echo '<code>' . esc_html( '[cast-vibecoded-content id="' . $id . '"]' ) . '</code>';
		}
	}
}
