<?php
namespace CompiledRogue\VibecodeCast;

defined( 'ABSPATH' ) || exit;
final class Permissions {
	/** Asset authoring is one grant; WordPress status remains an implementation detail. */
	public static function create(): bool {
		return current_user_can( 'cast_author' );
	}
	/** Role grants do not modify WordPress roles; developer permission filters remain authoritative. */
	public static function granted( string $permission, \WP_User $user ): bool {
		if ( ! $user->exists() ) {
			return false; }
		if ( user_can( $user, 'manage_options' ) ) {
			return true; }
		$settings = (array) get_option( 'cast_content_permissions', array() );
		foreach ( $user->roles as $role ) {
			if ( isset( $settings[ $role ] ) ) {
				if ( ! empty( $settings[ $role ][ $permission ] ) ) {
					return true; }
			} elseif ( 'place' === $permission && ! empty( wp_roles()->roles[ $role ]['capabilities']['publish_posts'] ) ) {
				return true;
			}
		}
		return false;
	}
	public static function save(): void {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'Forbidden', 'cast-vibecoded-content' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'cast_permissions' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Role and permission keys are explicitly allowlisted below.
		$input    = isset( $_POST['cast_roles'] ) && is_array( $_POST['cast_roles'] ) ? wp_unslash( $_POST['cast_roles'] ) : array();
		$settings = array();
		foreach ( wp_roles()->roles as $role => $definition ) {
			foreach ( array( 'author', 'place' ) as $permission ) {
				$settings[ $role ][ $permission ] = ! empty( $definition['capabilities']['manage_options'] ) || ! empty( $input[ $role ][ $permission ] );
			}
		}
		update_option( 'cast_content_permissions', $settings, false );
		do_action( 'cast_vibecoded_content_save_authoring_settings' );
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . Plugin::TYPE . '&page=cast-settings&updated=1' ) );
		exit;
	}
	public static function page(): void {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$tabs = (array) apply_filters( 'cast_vibecoded_content_settings_tabs', array(
			'general' => array( 'label' => __( 'General', 'cast-vibecoded-content' ), 'render' => array( self::class, 'general' ) ),
		) );
		$active = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
		if ( ! isset( $tabs[ $active ] ) ) { $active = 'general'; }
		echo '<div class="wrap"><h1>' . esc_html__( 'Cast settings', 'cast-vibecoded-content' ) . '</h1><nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Cast settings', 'cast-vibecoded-content' ) . '">';
		foreach ( $tabs as $key => $tab ) {
			$url = add_query_arg( array( 'post_type' => Plugin::TYPE, 'page' => 'cast-settings', 'tab' => $key ), admin_url( 'edit.php' ) );
			echo '<a class="nav-tab' . ( $active === $key ? ' nav-tab-active' : '' ) . '" href="' . esc_url( $url ) . '"' . ( $active === $key ? ' aria-current="page"' : '' ) . '>' . esc_html( $tab['label'] ) . '</a>';
		}
		echo '</nav>';
		if ( is_callable( $tabs[ $active ]['render'] ?? null ) ) { call_user_func( $tabs[ $active ]['render'] ); }
		echo '</div>';
	}
	public static function general(): void {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$settings = (array) get_option( 'cast_content_permissions', array() );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="cast_permissions">';
		wp_nonce_field( 'cast_permissions' );
		echo '<h2>' . esc_html__( 'User permissions', 'cast-vibecoded-content' ) . '</h2><p>' . esc_html__( 'Asset authors can create reusable Casts and edit their shared source. Saving a Cast makes it available for placement; changes affect every embed. Administrators retain access. Placement is independent and does not make public embeds confidential. Developer permission filters remain authoritative.', 'cast-vibecoded-content' ) . '</p><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Role', 'cast-vibecoded-content' ) . '</th>';
		$columns = array(
			'author' => __( 'Create and edit reusable Casts', 'cast-vibecoded-content' ),
			'place'   => __( 'Place Casts', 'cast-vibecoded-content' ),
		);
		foreach ( $columns as $label ) {
			echo '<th>' . esc_html( $label ) . '</th>'; }
		echo '</tr></thead><tbody>';
		foreach ( wp_roles()->roles as $role => $definition ) {
			$admin = ! empty( $definition['capabilities']['manage_options'] );
			echo '<tr><th scope="row">' . esc_html( translate_user_role( $definition['name'] ) ) . '</th>';
			foreach ( $columns as $permission => $label ) {
				$enabled = $admin || ( isset( $settings[ $role ] ) ? ! empty( $settings[ $role ][ $permission ] ) : ( 'place' === $permission && ! empty( $definition['capabilities']['publish_posts'] ) ) );
				echo '<td><input type="checkbox" name="cast_roles[' . esc_attr( $role ) . '][' . esc_attr( $permission ) . ']" value="1" aria-label="' . esc_attr( $definition['name'] . ': ' . $label ) . '"' . checked( $enabled, true, false ) . disabled( $admin, true, false ) . '></td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
		do_action( 'cast_vibecoded_content_authoring_settings' );
		submit_button();
		echo '</form>';
	}
	public static function map( array $caps, string $cap, int $user_id ): array {
		$keys = array(
			'cast_author'         => 'author',
			'cast_publish'        => 'author',
			'cast_edit_published' => 'author',
		);
		if ( ! array_intersect( array_keys( $keys ), $caps ) ) {
			return $caps; }
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return array( 'do_not_allow' ); }
		$admin  = user_can( $user, 'manage_options' );
		$policy = apply_filters(
			'cast_vibecoded_content_permissions',
			array(
				'author'         => self::granted( 'author', $user ),
			),
			$user
		);
		foreach ( $caps as &$required ) {
			if ( isset( $keys[ $required ] ) ) {
				if ( empty( $policy[ $keys[ $required ] ] ) ) {
					return array( 'do_not_allow' ); }
				$required = 'exist';
			}
		}
		return array_values( array_unique( $caps ) );
	}
	public static function edit( int $id ): bool {
		return current_user_can( 'edit_post', $id );
	}
	public static function place(): bool {
		return (bool) apply_filters( 'cast_vibecoded_content_place_permission', self::granted( 'place', wp_get_current_user() ), wp_get_current_user() );
	}
}
