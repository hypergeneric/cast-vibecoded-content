<?php
namespace CompiledRogue\VibecodeCast;

defined( 'ABSPATH' ) || exit;
final class Breakpoints {
	public static function defaults(): array {
		return array(
			'base' => array(
				'label'    => __( 'Base', 'cast-vibecoded-content' ),
				'minWidth' => 0,
			),
			'sm'   => array(
				'label'    => __( 'Small', 'cast-vibecoded-content' ),
				'minWidth' => 640,
			),
			'md'   => array(
				'label'    => __( 'Medium', 'cast-vibecoded-content' ),
				'minWidth' => 768,
			),
			'lg'   => array(
				'label'    => __( 'Large', 'cast-vibecoded-content' ),
				'minWidth' => 1024,
			),
		);
	}
	public static function validate( $registry ) {
		if ( ! is_array( $registry ) || ! isset( $registry['base'] ) || ( $registry['base']['minWidth'] ?? null ) !== 0 || count( $registry ) > 32 ) {
			return new \WP_Error( 'cast_breakpoints', __( 'Breakpoints require Base at zero and at most 32 entries.', 'cast-vibecoded-content' ) );
		}
		$widths = array();
		foreach ( $registry as $key => $entry ) {
			if ( ! is_string( $key ) || ! preg_match( '/^[a-z][a-z0-9-]{0,31}$/D', $key ) || ! is_array( $entry ) || ! is_string( $entry['label'] ?? null ) || ! is_int( $entry['minWidth'] ?? null ) || $entry['minWidth'] < 0 || $entry['minWidth'] > 10000 || in_array( $entry['minWidth'], $widths, true ) ) {
				return new \WP_Error( 'cast_breakpoints', __( 'Invalid or duplicate breakpoint threshold. Defaults are in use.', 'cast-vibecoded-content' ) );
			}
			$widths[]         = $entry['minWidth'];
			$registry[ $key ] = array(
				'label'    => sanitize_text_field( $entry['label'] ),
				'minWidth' => $entry['minWidth'],
			);
		}
		uasort(
			$registry,
			static function ( $a, $b ) {
				return $a['minWidth'] <=> $b['minWidth'];
			}
		);
		return $registry;
	}
	public static function get(): array {
		$registry = self::validate( apply_filters( 'cast_vibecoded_content_breakpoints', self::defaults() ) );
		return is_wp_error( $registry ) ? self::defaults() : $registry;
	}
	/** Keep unknown keys so changing a theme does not destroy its saved heights. */
	public static function sanitize( $input ): array {
		$result = array( 'base' => 600 );
		foreach ( is_array( $input ) ? $input : array() as $key => $height ) {
			if ( is_string( $key ) && preg_match( '/^[a-z][a-z0-9-]{0,31}$/D', $key ) && is_scalar( $height ) && is_numeric( $height ) ) {
				$result[ $key ] = min( 10000, max( 100, (int) $height ) );
			}
		}
		return $result;
	}
	public static function resolved( array $heights ): array {
		$heights  = self::sanitize( $heights );
		$last     = $heights['base'];
		$resolved = array();
		foreach ( self::get() as $key => $entry ) {
			$last             = $heights[ $key ] ?? $last;
			$resolved[ $key ] = $last;
		}
		return $resolved;
	}
	public static function css(): string {
		$css = '';
		foreach ( self::get() as $key => $entry ) {
			if ( 'base' !== $key ) {
				$css .= '@container cast-content (min-width:' . $entry['minWidth'] . 'px){.cast-frame{height:var(--cast-height-' . $key . ',var(--cast-height-base,600px))}}';
			}
		}
		return $css;
	}
}
