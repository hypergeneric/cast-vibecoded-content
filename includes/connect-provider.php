<?php
namespace CompiledRogue\VibecodeCast;

use CompiledRogue\RogueConnect\{Config, Store};

use CompiledRogue\VibecodeCast\{Authoring, Packages, Skills, Modes, Breakpoints, Features};
use CompiledRogue\VibecodeCast\Extended\Security;
defined('ABSPATH') || exit();

final class ConnectProvider {
	public static function definitions(): array {
		$id = [
			'oneOf' => [
				['type' => 'integer', 'minimum' => 1],
				['type' => 'string', 'pattern' => '^(theme|builtin):[a-fA-F0-9-]{36}$']
			],
			'description' => 'Editable Cast numeric ID or Theme Cast theme:UUID reference.'
		];
		$fields = [
			'title' => [
				'type' => 'string',
				'minLength' => 1,
				'maxLength' => 1000
			],
			'source' => [
				'type' => 'string',
				'maxLength' => Authoring::MAX_SOURCE_BYTES
			],
			'mode' => [
				'type' => 'string',
				'enum' => array_keys(Modes::all())
			],
			'heights' => [
				'type' => 'object',
				'required' => ['base'],
				'additionalProperties' => [
					'type' => 'integer',
					'minimum' => 100,
					'maximum' => 10000
				]
			],
			'features' => [
				'type' => 'object',
				'additionalProperties' => [
					'type' => 'string',
					'maxLength' => 1000
				]
			]
		];
		$defs = [
			'get_site_profile' => [
				'read_profile',
				'vibecast:read',
				'Read the current site design, features, breakpoints and runtime limits.',
				[],
				[]
			],
			'get_authoring_instructions' => [
				'read_profile',
				'vibecast:read',
				'Read the same installation-specific instructions as the downloadable Skill.',
				[],
				[]
			],
			'list_casts' => [
				'read_profile',
				'vibecast:read',
				'List authorized Casts. Follow nextPage even when a page has few results.',
				[
					'page' => [
						'type' => 'integer',
						'minimum' => 1
					],
					'limit' => [
						'type' => 'integer',
						'minimum' => 1,
						'maximum' => 100
					],
					'status' => [
						'type' => 'string',
						'enum' => ['any', 'draft', 'pending', 'publish', 'private', 'future']
					]
				],
				[]
			],
			'get_cast' => [
				'read_profile',
				'vibecast:read',
				'Retrieve the current source and configuration before editing.',
				['id' => $id],
				['id']
			],
			'export_cast' => [
				'read_profile',
				'vibecast:read',
				'Export portable JSON content and UUID. Revision histories remain local.',
				['id' => $id],
				['id']
			],
			'get_cast_preview' => [
				'read_profile',
				'vibecast:read',
				'Get an authenticated WordPress saved-preview reference.',
				['id' => $id],
				['id']
			],
			'get_cast_placement' => [
				'read_profile',
				'vibecast:read',
				'Get native block/shortcode placement and a change identifier without private metadata.',
				['id' => $id],
				['id']
			],
			'duplicate_cast' => [
				'create',
				'vibecast:create',
				'Create an independent Editable Cast from a Theme or Editable Cast. New identity; existing placements unchanged.',
				['id' => $id],
				['id']
			],
			'delete_cast' => [
				'edit',
				'vibecast:delete',
				'Move a Cast to trash. Every placement becomes unavailable; source and revisions are retained.',
				['id' => $id],
				['id']
			],
			'create_cast' => [
				'create',
				'vibecast:create',
				'Create a reusable Cast, immediately available for placement.',
				$fields,
				['title', 'source']
			],
			'update_cast' => [
				'edit',
				'vibecast:edit',
				'Edit a reusable Cast with native revisions. Changes affect every placement; retrieve current content first.',
				array_merge(['id' => $id], $fields),
				['id']
			]
		];
		$out = [];
		foreach ($defs as $name => $d) {
			$out[$name] = [
				'capabilities' => ['cast_author'],
				'handler' => [self::class, 'call'],
				'permission' => [self::class, 'permitted'],
				'policy' => $d[0],
				'scope' => $d[1],
				'name' => $name,
				'activityRead' => self::activityReads($name),
				'activityEvidence' => [self::class, 'activityEvidence'],
				'description' => $d[2],
				'inputSchema' => [
					'type' => 'object',
					'properties' => (object) $d[3],
					'required' => $d[4],
					'additionalProperties' => false
				],
				'annotations' => [
					'readOnlyHint' => 'read_profile' === $d[0],
					'destructiveHint' => in_array($name, ['update_cast', 'delete_cast'], true),
					'openWorldHint' => false
				]
			];
		}
		return $out;
	}

	// The export path may initialize identity on an older Editable Cast.
	private static function activityReads(string $name) {
		if ('export_cast' === $name) {
			return static function (array $args): bool {
				$id = $args['id'] ?? null;
				return Repository::is_reference($id) ||
					(rest_is_integer($id) && (int) $id > 0 &&
						'' !== (string) get_post_meta((int) $id, '_vibecode_cast_uuid', true));
			};
		}
		return in_array($name, [
			'get_site_profile', 'get_authoring_instructions', 'list_casts', 'get_cast',
			'get_cast_preview', 'get_cast_placement'
		], true);
	}

	private static function snapshot(int $id): array {
		$post = get_post($id);
		if (!$post || Plugin::TYPE !== $post->post_type || !Permissions::edit($id)) {
			return [];
		}
		$revisions = wp_get_post_revisions($id, [
			'fields' => 'ids', 'posts_per_page' => 1, 'orderby' => 'ID', 'check_enabled' => false
		]);
		return [
			'state' => array_filter([
				'mode' => Modes::name($id),
				'status' => $post->post_status,
				'fingerprint' => Authoring::change_identifier($id),
				'revision' => (int) reset($revisions)
			]),
			'compare' => [
				'title' => hash('sha256', $post->post_title),
				'source' => hash('sha256', Storage::editable_source($id)),
				'heights' => get_post_meta($id, '_vibecode_cast_heights', true),
				'features' => get_post_meta($id, '_vibecode_cast_feature_settings', true)
			]
		];
	}

	public static function activityEvidence(string $name, array $args): callable {
		$id = $args['id'] ?? null;
		// WordPress also validates integer-valued strings as numeric object IDs.
		if (rest_is_integer($id)) {
			$id = (int) $id;
		}
		$shared = in_array($name, ['update_cast', 'delete_cast'], true);
		$before = $shared && is_int($id) ? self::snapshot($id) : [];
		$missing = 'export_cast' === $name && is_int($id) &&
			'' === (string) get_post_meta($id, '_vibecode_cast_uuid', true);
		return static function ($result) use ($id, $name, $before, $missing) {
			$failed = is_wp_error($result);
			$data = $failed ? (array) $result->get_error_data() : $result;
			$resource = $data['id'] ?? ($failed ? null : $id);
			$details = [];
			$partial = false;
			if ($failed) {
				if (is_int($id)) {
					$details['requestedId'] = $id;
				}
				if ($resource) {
					$details['unverified'] = true;
				}
			}
			if ('list_casts' === $name && !$failed) {
				$details['count'] = count($data['items']);
			}
			if ($missing && !$failed) {
				$details['uuidInitialized'] = '' !== (string) get_post_meta($id, '_vibecode_cast_uuid', true);
			}
			if ('duplicate_cast' === $name && !$failed) {
				$details['sourceId'] = $id;
				$details['related'] = [$id];
			}
			if ($before) {
				$after = self::snapshot($id);
				if (!$failed || ($after && $after !== $before)) {
					$resource = $id;
					$details['before'] = $before['state'];
					$details['sharedPlacementsMayChange'] = true;
					$partial = $failed;
					if ($after) {
						$details['after'] = $after['state'];
						$details['changed'] = [];
						foreach ($before['compare'] as $field => $value) {
							if ($value !== $after['compare'][$field]) {
								$details['changed'][] = $field;
							}
						}
					} else {
						$details['evidenceUnavailable'] = true;
					}
					if ('delete_cast' === $name && 'trash' !== ($after['state']['status'] ?? null)) {
						$partial = true;
					}
				}
			} elseif (!$failed && in_array($name, ['create_cast', 'duplicate_cast'], true)) {
				$details['created'] = true;
				$details['after'] = self::snapshot($resource)['state'] ?? [];
			}
			return compact('resource', 'details', 'partial');
		};
	}

	public static function permitted(array $tool, array $auth): bool {
		if (
			empty(Config::get()[$tool['policy']]) ||
			!in_array($tool['scope'], explode(' ', $auth['scope']), true) ||
			!current_user_can('cast_author')
		) {
			return false;
		}
		return true;
	}

	public static function call(string $name, array $args, array $auth) {
		$tool = self::definitions()[$name] ?? null;
		if (!$tool || !self::permitted($tool, $auth)) {
			return new \WP_Error(
				'cast_permission',
				'This operation is not authorized by the site, account and connection.'
			);
		}
		$schema = $tool['inputSchema'];
		$schema['properties'] = (array) $schema['properties'];
		$valid = rest_validate_value_from_schema($args, $schema, 'arguments');
		if (is_wp_error($valid)) {
			return $valid;
		}
		if (in_array($name, ['get_authoring_instructions', 'get_site_profile'], true)) {
			$canCreate = self::permitted(self::definitions()['create_cast'], $auth);
			$allowed = array_keys(array_filter(Modes::all(), static fn($mode) => $canCreate && $mode->can_edit(0)));
			$preferred = Modes::editing_name(0);
			$guideMode = in_array($preferred, $allowed, true) ? $preferred : 'static';
			if ('get_authoring_instructions' === $name) {
				return ['modes' => $allowed, 'instructions' => Skills::text($guideMode)];
			}
			$features = [];
			foreach (Features::all($guideMode) as $key => $f) {
				$features[$key] = array_intersect_key(
					$f,
					array_flip(['label', 'options', 'default', 'persist', 'description', 'instructions'])
				);
			}
			return [
				'name' => get_bloginfo('name'),
				'url' => home_url(),
				'installedModes' => array_keys(Modes::all()),
				'modes' => $allowed,
				'extendedAuthoring' => [
					'available' => in_array('extended', $allowed, true),
					'requirements' => 'Install the Extended plugin, acknowledge execution in its site settings, and authorize Cast creation for the connection and WordPress user. The execution-permission filter also applies.'
				],
				'breakpoints' => Breakpoints::get(),
				'features' => (object) $features,
				'instructions' => Skills::text($guideMode),
				'sandbox' => class_exists(Security::class) ? Security::sandbox() : '',
				'csp' => class_exists(Security::class) ? Security::policy() : '',
				'sourceLimitBytes' => Authoring::MAX_SOURCE_BYTES
			];
		}
		if ('list_casts' === $name) {
			return Authoring::listing(
				$args['page'] ?? 1,
				$args['limit'] ?? 20,
				$args['status'] ?? 'any'
			);
		}
		if ('get_cast_placement' === $name) {
			return Authoring::placement($args['id']);
		}
		if ('duplicate_cast' === $name) {
			$result = Authoring::duplicate($args['id']);
		} elseif ('delete_cast' === $name) {
			$result = Authoring::delete($args['id']);
		} elseif ('create_cast' === $name) {
			$result = Authoring::create($args);
		} else {
			$id = $args['id'];
			$current = Authoring::get($id);
			if (is_wp_error($current)) {
				return $current;
			}
			if ('get_cast' === $name) {
				return $current;
			}
			if ('export_cast' === $name) {
				return Packages::export($id);
			}
			if ('get_cast_preview' === $name) {
				return array_intersect_key(
					$current,
					array_flip(['id', 'reference', 'readOnly', 'status', 'editUrl', 'previewUrl'])
				);
			}
			unset($args['id']);
			$result = Authoring::update($id, $args);
		}
		if (!is_wp_error($result)) {
			$result = Store::audit_result($result, $name, $auth['grant'], get_current_user_id());
		}
		return $result;
	}
}

// Filter registration is safe regardless of plugin loading order or Connect's presence.
add_filter('rogue_connect_providers', static function (array $providers): array {
	$providers['vibecast'] = [
		'title' => Plugin::ui_label('block'),
		'version' => CAST_CONTENT_VERSION,
		'instructionsTool' => 'get_authoring_instructions',
		'capabilities' => ['castAuthoring' => true, 'interactiveCasts' => class_exists(Security::class)],
		'themeIntegration' =>
			apply_filters('cast_vibecoded_content_client_profile', ['name' => ''])['name'] ?? '',
		'scopes' => [
			'vibecast:read' => 'Read authorized Cast source and instructions',
			'vibecast:create' => 'Create reusable Cast assets available for placement',
			'vibecast:edit' => 'Edit shared Casts across all placements',
			'vibecast:delete' => 'Move Casts to trash, removing them from every placement'
		],
		'tools' => ConnectProvider::definitions()
	];
	return $providers;
});
