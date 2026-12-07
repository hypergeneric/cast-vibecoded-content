<?php
namespace CompiledRogue\VibecodeCast;

defined( 'ABSPATH' ) || exit;
/** Shared editorial schema. Feature execution is owned by the providing integration. */
final class Features {
	public static function all( ?string $mode = null ): array {
		$result = array();
		foreach ( (array) apply_filters( 'cast_vibecoded_content_features', array() ) as $key => $feature ) {
			if ( ! is_string( $key ) || ! preg_match( '/^[a-z][a-z0-9-]{0,63}$/D', $key ) || ! is_array( $feature ) || ( isset( $feature['options'] ) && ! is_array( $feature['options'] ) ) ) {
				continue; }
			$feature = wp_parse_args(
				$feature,
				array(
					'label'           => $key,
					'options'         => array(),
					'description'     => '',
					'default'         => '',
					'persist'         => false,
					'preview_control' => false,
					'instructions'    => '',
				)
			);
			if ( $feature['options'] && ! array_key_exists( $feature['default'], $feature['options'] ) ) {
				continue; }
			if ( $mode !== null && isset( $feature['modes'] ) && ! in_array( $mode, (array) $feature['modes'], true ) ) {
				continue; }
			$result[ $key ] = $feature;
		}
		return $result;
	}
	public static function sanitize( $input, ?string $mode = null ): array {
		$result = array();
		foreach ( self::all( $mode ) as $key => $feature ) {
			if ( $feature['persist'] && isset( $input[ $key ] ) && is_string( $input[ $key ] ) && array_key_exists( $input[ $key ], $feature['options'] ) ) {
				$result[ $key ] = $input[ $key ]; }
		}
		return $result;
	}
	public static function state( int $id, ?string $mode = null ): array {
		$saved  = get_post_meta( $id, '_vibecode_cast_feature_settings', true );
		$saved  = is_array( $saved ) ? $saved : array();
		return self::resolve( $saved, $mode ?? Modes::name( $id ) );
	}
	public static function resolve( array $saved, string $mode ): array {
		$result = array();
		foreach ( self::all( $mode ) as $key => $feature ) {
			if ( ! $feature['options'] ) {
				continue; }
			$result[ $key ] = $feature['persist'] && isset( $saved[ $key ] ) && array_key_exists( $saved[ $key ], $feature['options'] ) ? $saved[ $key ] : $feature['default'];
		}
		return $result;
	}
}
