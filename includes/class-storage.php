<?php
namespace CompiledRogue\VibecodeCast;

defined( 'ABSPATH' ) || exit;
final class Storage {
	public static function register(): void {
		$fields = array(
			'_vibecode_cast_code'             => array( 'string', array( Sanitizer::class, 'sanitize' ) ),
			'_vibecode_cast_heights'          => array( 'object', array( Breakpoints::class, 'sanitize' ) ),
			'_vibecode_cast_render_mode'      => array( 'string', 'sanitize_key' ),
			// Retain unavailable feature settings; the editor merges only registered controls.
			'_vibecode_cast_feature_settings' => array(
				'object',
				static function ( $value ) {
										return is_array( $value ) ? $value : array(); },
			),
		);
		foreach ( $fields as $key => $field ) {
			register_post_meta(
				Plugin::TYPE,
				$key,
				array(
					'type'              => $field[0],
					'single'            => true,
					'show_in_rest'      => false,
					'revisions_enabled' => true,
					'sanitize_callback' => $field[1],
					'auth_callback'     => static function ( $allowed, $key, $id ) {
						return Permissions::edit( (int) $id );
					},
				)
			);
		}
		do_action( 'cast_vibecoded_content_register_metadata' );
	}
	public static function save( int $id, array $input, ?string $requested_mode = null ) {
		if ( Plugin::TYPE !== get_post_type( $id ) || ! Permissions::edit( $id ) ) {
			return new \WP_Error( 'cast_permission', __( 'You cannot edit this Cast.', 'cast-vibecoded-content' ) ); }
		$saved_mode = Modes::name( $id );
        $mode_name = $requested_mode ?? Modes::editing_name( $id );
		$mode      = Modes::get( $mode_name );
		// Fail closed: preserve all fields of unavailable or unauthorized modes.
		if ( ! $mode || ! $mode->can_edit( $id ) ) {
			return new \WP_Error( 'cast_mode', __( 'This content mode is unavailable or requires additional permission.', 'cast-vibecoded-content' ) ); }
        if ($mode_name !== $saved_mode && 'static' !== $saved_mode) { return new \WP_Error('cast_mode', __('The saved mode cannot be changed through this editor.', 'cast-vibecoded-content')); }
		$expected = [];
		wp_save_post_revision( $id );
		if ( isset( $input['source'] ) && is_string( $input['source'] ) ) {
            if ($mode_name !== $saved_mode) { wp_save_post_revision($id); }
			$expected[ $mode->source_key() ] = $mode->sanitize( $input['source'] );
			update_post_meta( $id, $mode->source_key(), wp_slash( $expected[ $mode->source_key() ] ) );
            if ($mode_name !== $saved_mode) { $expected['_vibecode_cast_render_mode'] = $mode_name; update_post_meta($id, '_vibecode_cast_render_mode', $mode_name); }
		}
		if ( isset( $input['heights'] ) && is_array( $input['heights'] ) ) {
			$expected['_vibecode_cast_heights'] = Breakpoints::sanitize( $input['heights'] );
			update_post_meta( $id, '_vibecode_cast_heights', $expected['_vibecode_cast_heights'] ); }
		if ( isset( $input['features'] ) && is_array( $input['features'] ) ) {
			$old = get_post_meta( $id, '_vibecode_cast_feature_settings', true );
			$old = is_array( $old ) ? $old : array();
			$definitions = Features::all( $mode_name );
			foreach ( $definitions as $key => $definition ) {
				unset( $old[ $key ] ); }
			// Portable selections for absent integrations remain inert until that feature returns.
			foreach ( $input['features'] as $key => $value ) {
				if ( ! isset( $definitions[ $key ] ) && is_string( $key ) && preg_match( '/^[a-z][a-z0-9-]{0,63}$/D', $key ) && is_string( $value ) && strlen( $value ) <= 1000 ) { $old[ $key ] = $value; }
			}
			$expected['_vibecode_cast_feature_settings'] = array_merge( $old, Features::sanitize( $input['features'], $mode_name ) );
			update_post_meta( $id, '_vibecode_cast_feature_settings', wp_slash( $expected['_vibecode_cast_feature_settings'] ) );
		}
		do_action( 'cast_vibecoded_content_saved', $id, $mode_name );
		wp_save_post_revision( $id );
		return self::verify( $id, $expected );
	}
	public static function verify( int $id, array $expected ) {
		wp_cache_delete( $id, 'post_meta' );
		foreach ( $expected as $key => $value ) {
			if ( get_post_meta( $id, $key, true ) !== $value ) { return new \WP_Error( 'cast_persistence', 'Cast ' . $id . ' did not retain requested ' . $key . '. Earlier changes may have saved. Inspect this Cast before retrying; shared placements may already be affected.', [ 'id' => $id, 'outcome' => 'partial_or_uncertain' ] ); }
		}
		return true;
	}
    /** Existing source is shown until the first save establishes the editor's mode. */
    public static function editable_source(int $id): string {
        $mode = Modes::get(Modes::name($id));
        return $mode ? (string) get_post_meta($id, $mode->source_key(), true) : '';
    }
	public static function convert( int $id, string $target ) {
		$mode = Modes::get( $target );
		if ( 'static' !== Modes::name( $id ) || 'static' === $target || ! $mode || ! Permissions::edit( $id ) || ! $mode->can_edit( $id ) ) {
			return new \WP_Error( 'cast_conversion', __( 'This conversion is unavailable.', 'cast-vibecoded-content' ) ); }
		// Capture the old source, then snapshot the complete new state with native revisions.
		wp_save_post_revision( $id );
		$source = $mode->sanitize( (string) get_post_meta( $id, '_vibecode_cast_code', true ) );
		update_post_meta( $id, $mode->source_key(), wp_slash( $source ) );
		update_post_meta( $id, '_vibecode_cast_render_mode', $target );
		wp_save_post_revision( $id );
		return self::verify( $id, [ $mode->source_key() => $source, '_vibecode_cast_render_mode' => $target ] );
	}
	public static function diff( array $diffs, $from, $to ): array {
		$id = 'revision' === $to->post_type ? $to->post_parent : $to->ID;
		if ( Plugin::TYPE !== get_post_type( $id ) ) {
			return $diffs; }
		foreach ( wp_post_revision_meta_keys( Plugin::TYPE ) as $key ) {
			$before = $from ? get_post_meta( $from->ID, $key, true ) : '';
			$after  = get_post_meta( $to->ID, $key, true );
			$before = is_array( $before ) ? wp_json_encode( $before, JSON_PRETTY_PRINT ) : $before;
			$after  = is_array( $after ) ? wp_json_encode( $after, JSON_PRETTY_PRINT ) : $after;
			$html   = wp_text_diff( (string) $before, (string) $after, array( 'show_split_view' => true ) );
			if ( $html ) {
				$diffs[] = array(
					'id'   => $key,
					'name' => $key,
					'diff' => $html,
				); }
		}
		return $diffs;
	}
}
