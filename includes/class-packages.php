<?php
namespace CompiledRogue\VibecodeCast;

defined( 'ABSPATH' ) || exit;

/** Readable content handoff. Destination WordPress revisions remain entirely local. */
final class Packages {
	public const SCHEMA = 'vibecast-package/v1';

	public static function boot(): void {
		add_action( 'cast_vibecoded_content_saved', array( self::class, 'ensure_uuid' ) );
	}

	/** Identity is intentionally not revisioned: restoring content keeps the same Cast UUID. */
	public static function ensure_uuid( int $id ): string {
		$uuid = (string) get_post_meta( $id, '_vibecode_cast_uuid', true );
		if ( ! $uuid && Plugin::TYPE === get_post_type( $id ) ) {
			add_post_meta( $id, '_vibecode_cast_uuid', wp_generate_uuid4(), true );
			$uuid = (string) get_post_meta( $id, '_vibecode_cast_uuid', true );
		}
		return $uuid;
	}

	public static function export( $id ) {
		$cast = Authoring::get( $id );
		if ( is_wp_error( $cast ) ) { return $cast; }
		return array(
			'schema' => self::SCHEMA,
			'uuid' => Repository::is_reference( $id ) ? $cast['uuid'] : self::ensure_uuid( $id ),
			'cast' => array_intersect_key( $cast, array_flip( array( 'title', 'mode', 'source', 'heights', 'features' ) ) ),
			// Informational only: never transfer post IDs, users, status, credentials or history.
			'site' => array(
				'features' => array_keys( Features::all( $cast['mode'] ) ),
				'breakpoints' => array_map( static function ( $entry ) { return $entry['minWidth']; }, Breakpoints::get() ),
			),
		);
	}

	public static function decode( string $json ) {
		if ( strlen( $json ) > 6 * Authoring::MAX_SOURCE_BYTES ) { return new \WP_Error( 'cast_package', 'Package is too large.' ); }
		$object = json_decode( $json );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_object( $object ) || ! is_object( $object->cast ?? null ) ) { return new \WP_Error( 'cast_package', 'Expected a JSON Cast package.' ); }
		return json_decode( $json, true );
	}

	/** Inspection is read-only and is also used by the admin replacement confirmation. */
	public static function inspect( array $package ) {
		if ( ! current_user_can( 'cast_author' ) ) { return new \WP_Error( 'cast_permission', 'Author permission required.' ); }
		if ( array_diff( array_keys( $package ), array( 'schema', 'uuid', 'cast', 'site' ) ) || self::SCHEMA !== ( $package['schema'] ?? null ) || ! is_string( $package['uuid'] ?? null ) || ! wp_is_uuid( $package['uuid'], 4 ) || ! is_array( $package['cast'] ?? null ) ) { return new \WP_Error( 'cast_package', 'Unsupported package schema or invalid UUID.' ); }
		$cast = $package['cast'];
		if ( array_diff( array( 'title', 'mode', 'source', 'heights', 'features' ), array_keys( $cast ) ) || ! is_string( $cast['mode'] ) ) { return new \WP_Error( 'cast_package', 'Package content is incomplete.' ); }
		$valid = Authoring::validate( $cast, $cast['mode'] );
		if ( is_wp_error( $valid ) ) { return $valid; }
		$warnings = Authoring::warnings( $cast, $cast['mode'] );
		$site = $package['site'] ?? array();
		if ( ! is_array( $site ) || ! is_array( $site['features'] ?? array() ) || ! is_array( $site['breakpoints'] ?? array() ) ) { return new \WP_Error( 'cast_package', 'Invalid site information.' ); }
		foreach ( $site['features'] ?? array() as $feature ) {
			if ( ! is_string( $feature ) || strlen( $feature ) > 64 ) { return new \WP_Error( 'cast_package', 'Invalid feature information.' ); }
			if ( ! isset( Features::all( $cast['mode'] )[ $feature ] ) ) { $warnings[] = 'Source site integration is unavailable: ' . $feature; }
		}
		foreach ( $site['breakpoints'] ?? array() as $key => $width ) {
			if ( ! is_int( $width ) || ! is_string( $key ) ) { return new \WP_Error( 'cast_package', 'Invalid breakpoint information.' ); }
			if ( ( Breakpoints::get()[ $key ]['minWidth'] ?? null ) !== $width ) { $warnings[] = 'Destination breakpoint differs: ' . $key; }
		}
		// UUID uniqueness spans languages and visibility; filtering could hide a collision.
		// Authorization is checked below through Authoring::get before replacement.
		// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters
		$ids = get_posts( array( 'post_type' => Plugin::TYPE, 'post_status' => array_keys( get_post_stati() ), 'numberposts' => 2, 'fields' => 'ids', 'meta_key' => '_vibecode_cast_uuid', 'meta_value' => strtolower( $package['uuid'] ), 'suppress_filters' => true ) );
		if ( count( $ids ) > 1 ) { return new \WP_Error( 'cast_identity', 'More than one Cast has this UUID. Resolve the duplicate before importing.' ); }
		$existing = $ids ? Authoring::get( (int) $ids[0] ) : null;
		if ( is_wp_error( $existing ) ) { return $existing; }
		return array( 'uuid' => strtolower( $package['uuid'] ), 'existing' => $existing ? array_intersect_key( $existing, array_flip( array( 'id', 'title', 'status' ) ) ) : null, 'warnings' => array_values( array_unique( $warnings ) ) );
	}

	public static function import( array $package, bool $update = false ) {
		$report = self::inspect( $package );
		if ( is_wp_error( $report ) ) { return $report; }
		if ( $report['existing'] && ! $update ) { return new \WP_Error( 'cast_exists', 'This UUID already exists. Confirm replacement or use --update.' ); }
		$result = $report['existing'] ? Authoring::update( $report['existing']['id'], $package['cast'] ) : Authoring::create( $package['cast'] );
		if ( is_wp_error( $result ) ) { return $result; }
		update_post_meta( $result['id'], '_vibecode_cast_uuid', $report['uuid'] );
		$result['uuid'] = $report['uuid'];
		$result['warnings'] = $report['warnings'];
		return $result;
	}
}
