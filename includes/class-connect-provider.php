<?php
namespace CompiledRogue\VibecodeCast;

use CompiledRogue\RogueConnect\{Config, Store};

use CompiledRogue\VibecodeCast\{Authoring, Packages, Skills, Modes, Breakpoints, Features};
use CompiledRogue\VibecodeCast\Extended\Security;
defined( 'ABSPATH' ) || exit;
final class ConnectProvider {
	public static function definitions(): array {
		$id = [ 'oneOf' => [ [ 'type' => 'integer', 'minimum' => 1 ], [ 'type' => 'string', 'pattern' => '^(theme|builtin):[a-fA-F0-9-]{36}$' ] ], 'description' => 'Editable Cast numeric ID or Theme Cast theme:UUID reference.' ];
		$fields = array(
			'title'    => array(
				'type'      => 'string',
				'minLength' => 1,
				'maxLength' => 1000,
			),
			'source'   => array(
				'type'      => 'string',
				'maxLength' => Authoring::MAX_SOURCE_BYTES,
			),
			'mode'     => array(
				'type' => 'string',
				'enum' => array_keys( Modes::all() ),
			),
			'heights'  => array(
				'type'                 => 'object',
				'required'             => array( 'base' ),
				'additionalProperties' => array(
					'type'    => 'integer',
					'minimum' => 100,
					'maximum' => 10000,
				),
			),
			'features' => array(
				'type'                 => 'object',
				'additionalProperties' => array(
					'type'      => 'string',
					'maxLength' => 1000,
				),
			),
		);
		$defs   = array(
			'get_site_profile'           => array( 'read_profile', 'vibecast:read', 'Read the current site design, features, breakpoints and runtime limits.', array(), array() ),
			'get_authoring_instructions' => array( 'read_profile', 'vibecast:read', 'Read the same installation-specific instructions as the downloadable Skill.', array(), array() ),
			'list_casts'                 => array(
				'read_profile',
				'vibecast:read',
				'List authorized Casts. Follow nextPage even when a page has few results.',
				array(
					'page'   => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'limit'  => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
					),
					'status' => array(
						'type' => 'string',
						'enum' => array( 'any', 'draft', 'pending', 'publish', 'private', 'future' ),
					),
				),
				array(),
			),
			'get_cast'                   => array( 'read_profile', 'vibecast:read', 'Retrieve the current source and configuration before editing.', array( 'id' => $id ), array( 'id' ) ),
			'export_cast'                => array( 'read_profile', 'vibecast:read', 'Export portable JSON content and UUID. Revision histories remain local.', array( 'id' => $id ), array( 'id' ) ),
			'get_cast_preview'           => array( 'read_profile', 'vibecast:read', 'Get an authenticated WordPress saved-preview reference.', array( 'id' => $id ), array( 'id' ) ),
			'get_cast_placement' => [ 'read_profile', 'vibecast:read', 'Get native block/shortcode placement and a change identifier without private metadata.', [ 'id' => $id ], [ 'id' ] ],
			'duplicate_cast' => [ 'create', 'vibecast:create', 'Create an independent Editable Cast from a Theme or Editable Cast. New identity; existing placements unchanged.', [ 'id' => $id ], [ 'id' ] ],
			'delete_cast' => [ 'edit', 'vibecast:delete', 'Move a Cast to trash. Every placement becomes unavailable; source and revisions are retained.', [ 'id' => $id ], [ 'id' ] ],
			'create_cast'          => array( 'create', 'vibecast:create', 'Create a reusable Cast, immediately available for placement.', $fields, array( 'title', 'source' ) ),
			'update_cast'          => array( 'edit', 'vibecast:edit', 'Edit a reusable Cast with native revisions. Changes affect every placement; retrieve current content first.', array_merge( array( 'id' => $id ), $fields ), array( 'id' ) ),
		);
		$out    = array();
		foreach ( $defs as $name => $d ) {
			$out[ $name ] = array(
				'capabilities' => [ 'cast_author' ],
				'handler' => [ self::class, 'call' ],
				'permission' => [ self::class, 'permitted' ],
				'policy'      => $d[0],
				'scope'       => $d[1],
				'name'        => $name,
				'description' => $d[2],
				'inputSchema' => array(
					'type'                 => 'object',
					'properties'           => (object) $d[3],
					'required'             => $d[4],
					'additionalProperties' => false,
				),
				'annotations' => array(
					'readOnlyHint'    => 'read_profile' === $d[0],
					'destructiveHint' => in_array( $name, [ 'update_cast', 'delete_cast' ], true ),
					'openWorldHint'   => false,
				),
			);
		}
		return $out;
	}
	public static function permitted( array $tool, array $auth ): bool {
		if ( empty( Config::get()[ $tool['policy'] ] ) || ! in_array( $tool['scope'], explode( ' ', $auth['scope'] ), true ) || ! current_user_can( 'cast_author' ) ) {
			return false;
		}
		return true;
	}
	public static function call( string $name, array $args, array $auth ) {
		$tool = self::definitions()[ $name ] ?? null;
		if ( ! $tool || ! self::permitted( $tool, $auth ) ) {
			return new \WP_Error( 'cast_permission', 'This operation is not authorized by the site, account and connection.' );
		}
		$schema               = $tool['inputSchema'];
		$schema['properties'] = (array) $schema['properties'];
		$valid                = rest_validate_value_from_schema( $args, $schema, 'arguments' );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		if ( 'get_authoring_instructions' === $name ) {
			return array( 'instructions' => Skills::text( Modes::editing_name( 0 ) ) );
		}
		if ( 'get_site_profile' === $name ) {
			$features = array();
			foreach ( Features::all( Modes::editing_name( 0 ) ) as $key => $f ) {
				$features[ $key ] = array_intersect_key( $f, array_flip( array( 'label', 'options', 'default', 'persist', 'description', 'instructions' ) ) );
			}
			return array(
				'name'             => get_bloginfo( 'name' ),
				'url'              => home_url(),
				'modes'            => array_keys( Modes::all() ),
				'breakpoints'      => Breakpoints::get(),
				'features'         => (object) $features,
				'instructions'     => Skills::text( Modes::editing_name( 0 ) ),
				'sandbox'          => class_exists( Security::class ) ? Security::sandbox() : '',
				'csp'              => class_exists( Security::class ) ? Security::policy() : '',
				'sourceLimitBytes' => Authoring::MAX_SOURCE_BYTES,
			);
		}
		if ( 'list_casts' === $name ) {
			return Authoring::listing( $args['page'] ?? 1, $args['limit'] ?? 20, $args['status'] ?? 'any' );
		}
		if ( 'get_cast_placement' === $name ) { return Authoring::placement( $args['id'] ); }
		if ( 'duplicate_cast' === $name ) {
			$result = Authoring::duplicate( $args['id'] );
		} elseif ( 'delete_cast' === $name ) {
			$result = Authoring::delete( $args['id'] );
		} elseif ( 'create_cast' === $name ) {
			$result = Authoring::create( $args );
		} else {
			$id      = $args['id'];
			$current = Authoring::get( $id );
			if ( is_wp_error( $current ) ) {
				return $current;
			}
			if ( 'get_cast' === $name ) {
				return $current;
			}
			if ( 'export_cast' === $name ) {
				return Packages::export( $id );
			}
			if ( 'get_cast_preview' === $name ) {
				return array_intersect_key( $current, array_flip( array( 'id', 'reference', 'readOnly', 'status', 'editUrl', 'previewUrl' ) ) );
			}
			unset( $args['id'] );
			$result = Authoring::update( $id, $args );
		}
		if ( ! is_wp_error( $result ) ) {
			$result = Store::audit_result( $result, $name, $auth['grant'], get_current_user_id() );
		}
			return $result;
	}
}

// Filter registration is safe regardless of plugin loading order or Connect's presence.
add_filter( 'rogue_connect_providers', static function ( array $providers ): array {
	$providers['vibecast'] = [
		'title' => 'VibeCast',
		'version' => CAST_CONTENT_VERSION,
		'instructionsTool' => 'get_authoring_instructions',
		'capabilities' => [ 'castAuthoring' => true, 'interactiveCasts' => class_exists( Security::class ) ],
		'themeIntegration' => apply_filters( 'cast_vibecoded_content_client_profile', [ 'name' => '' ] )['name'] ?? '',
		'scopes' => [ 'vibecast:read' => 'Read authorized Cast source and instructions', 'vibecast:create' => 'Create reusable Cast assets available for placement', 'vibecast:edit' => 'Edit shared Casts across all placements', 'vibecast:delete' => 'Move Casts to trash, removing them from every placement' ],
		'tools' => ConnectProvider::definitions(),
	];
	return $providers;
} );
