<?php
namespace CompiledRogue\VibecodeCast;

defined( 'ABSPATH' ) || exit;
final class Modes {
	public static function all(): array {
		$modes = array( 'static' => new StaticMode() );
		foreach ( (array) apply_filters( 'cast_vibecoded_content_modes', array() ) as $name => $mode ) {
			if ( 'static' !== $name && is_string( $name ) && preg_match( '/^[a-z][a-z0-9-]*$/D', $name ) && $mode instanceof Mode ) {
				$modes[ $name ] = $mode; }
		}
		return $modes;
	}
	public static function name( int $id ): string {
		return get_post_meta( $id, '_vibecode_cast_render_mode', true ) ?: 'static';
	}
	public static function get( string $mode ): ?Mode {
		return self::all()[ $mode ] ?? null;
	}
    /** Resolve the authoring mode separately from the saved rendering mode. */
    public static function editing_name(int $id): string {
        $saved = self::name($id);
        $requested = apply_filters('cast_vibecoded_content_editor_mode', $saved, $id);
        return is_string($requested) && self::get($requested) ? $requested : $saved;
    }
}
