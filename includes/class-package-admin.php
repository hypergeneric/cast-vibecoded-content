<?php
namespace CompiledRogue\VibecodeCast;

defined( 'ABSPATH' ) || exit;

/** Authenticated file inspection, editor identity checks and package download. */
final class PackageAdmin {
	private static $approved = array();

	public static function approved( int $id ): ?array {
		return self::$approved[ $id ] ?? null;
	}
	public static function boot(): void {
		add_action( 'wp_ajax_cast_import_inspect', array( self::class, 'inspect_upload' ) );
		add_filter( 'wp_insert_post_data', array( self::class, 'guard_save' ), 20, 2 );
		add_action( 'admin_post_cast_package_export', array( self::class, 'download' ) );
	}

	private static function checked( $result ) {
		if ( is_wp_error( $result ) ) { wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 400 ) ); }
		return $result;
	}

	/** Recheck identity and mode on Save, before WordPress writes even the title/status. */
	public static function target( int $id, string $uuid, string $mode ) {
		$post = get_post( $id );
		$handler = Modes::get( $mode );
		if ( ! $post || Plugin::TYPE !== $post->post_type || ! Permissions::edit( $id ) || ! $handler || ! $handler->can_edit( $id ) || ! wp_is_uuid( $uuid, 4 ) ) {
			return new \WP_Error( 'cast_permission', 'This Cast or content mode is unavailable to you.' );
		}
		$matches = get_posts( array( 'post_type' => Plugin::TYPE, 'post_status' => array_keys( get_post_stati() ), 'numberposts' => 2, 'fields' => 'ids', 'meta_key' => '_vibecode_cast_uuid', 'meta_value' => strtolower( $uuid ) ) );
		if ( $matches && ( count( $matches ) !== 1 || (int) $matches[0] !== $id ) ) {
			return new \WP_Error( 'cast_identity', 'This package belongs to another Cast. Open that Cast and select the file there.' );
		}
		$saved = (string) get_post_meta( $id, '_vibecode_cast_uuid', true );
		if ( strtolower( $uuid ) !== $saved && 'auto-draft' !== $post->post_status ) {
			return new \WP_Error( 'cast_identity', 'This is a different Cast. Use Add Cast to import it as a new Cast.' );
		}
		if ( 'static' !== Modes::name( $id ) && $mode !== Modes::name( $id ) ) {
			return new \WP_Error( 'cast_mode', 'The saved content mode cannot be changed by this import.' );
		}
		return true;
	}

	/** Validate file contents, never create a media attachment or save Cast content here. */
	public static function prepare( int $id, string $text, bool $json ) {
		$current = Modes::get( Modes::editing_name( $id ) );
		if ( Plugin::TYPE !== get_post_type( $id ) || ! current_user_can( 'cast_author' ) || ! $current || ! $current->can_edit( $id ) ) {
			return new \WP_Error( 'cast_permission', 'Source access denied.' );
		}
		if ( ! $json ) {
			$valid = Authoring::validate( array( 'source' => $text ), Modes::editing_name( $id ) );
			return is_wp_error( $valid ) ? $valid : array( 'cast' => array( 'source' => $text ), 'warnings' => array() );
		}
		$package = Packages::decode( $text );
		if ( is_wp_error( $package ) ) { return $package; }
		$report = Packages::inspect( $package );
		if ( is_wp_error( $report ) ) { return $report; }
		if ( $report['existing'] && $report['existing']['id'] !== $id ) {
			return array( 'openUrl' => get_edit_post_link( $report['existing']['id'], 'raw' ), 'message' => 'This package matches another Cast. Open it and select the file there; current edits have not changed.' );
		}
		$valid = self::target( $id, $report['uuid'], $package['cast']['mode'] );
		if ( is_wp_error( $valid ) ) { return $valid; }
		return array( 'cast' => $package['cast'], 'uuid' => $report['uuid'], 'warnings' => $report['warnings'], 'defaults' => array_map( static function ( $feature ) { return $feature['default']; }, Features::all( $package['cast']['mode'] ) ) );
	}

	public static function inspect_upload(): void {
		check_ajax_referer( 'cast_import', 'nonce' );
		nocache_headers();
		$id = isset( $_POST['post_id'] ) && is_scalar( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( ! is_string( $_POST['contents'] ?? null ) || ! in_array( $_POST['format'] ?? null, array( 'html', 'json' ), true ) ) { wp_send_json_error( array( 'message' => 'Invalid import request.' ), 400 ); }
		$result = self::prepare( $id, wp_unslash( $_POST['contents'] ), 'json' === $_POST['format'] );
		if ( is_wp_error( $result ) ) { wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 ); }
		wp_send_json_success( $result );
	}

	public static function guard_save( array $data, array $postarr ): array {
		if ( Plugin::TYPE !== $data['post_type'] || empty( $_POST['cast_import_uuid'] ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) { return $data; }
		if ( ! is_string( $_POST['cast_nonce'] ?? null ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cast_nonce'] ) ), 'cast_save' ) || ! is_string( $_POST['cast_import_uuid'] ) || ! is_string( $_POST['cast_import_mode'] ?? null ) ) { wp_die( 'Invalid Cast import request.', '', array( 'response' => 403 ) ); }
		self::checked( self::target( (int) ( $postarr['ID'] ?? 0 ), wp_unslash( $_POST['cast_import_uuid'] ), wp_unslash( $_POST['cast_import_mode'] ) ) );
		self::$approved[ (int) $postarr['ID'] ] = array( 'uuid' => strtolower( wp_unslash( $_POST['cast_import_uuid'] ) ), 'mode' => wp_unslash( $_POST['cast_import_mode'] ) );
		return $data;
	}

	public static function download(): void {
		if ( ! current_user_can( 'cast_author' ) ) { wp_die( 'Forbidden', '', array( 'response' => 403 ) ); }
		$input = isset( $_GET['id'] ) && is_string( $_GET['id'] ) ? wp_unslash( $_GET['id'] ) : '';
		$id = Repository::is_reference( $input ) ? $input : absint( $input );
		check_admin_referer( 'cast_package_export_' . $id );
		$package = self::checked( Packages::export( $id ) );
		while ( ob_get_level() > 0 ) { if ( ! ob_end_clean() ) { break; } }
		if ( headers_sent() ) { wp_die( 'Output was already sent; download cannot start.' ); }
		nocache_headers();
		header( 'Content-Type: application/json; charset=UTF-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="cast-' . $package['uuid'] . '.json"' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON attachment, not executable HTML.
		echo wp_json_encode( $package, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		exit;
	}
}
