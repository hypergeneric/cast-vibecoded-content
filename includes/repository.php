<?php
namespace CompiledRogue\VibecodeCast;

defined('ABSPATH') || exit();

/** File-backed, read-only Casts. No posts, options or generated IDs are persisted. */
final class Repository {
	/** Trusted PHP registers collection directories; request parameters never select paths. */
	public static function all(): array {
		$casts = [];
		$duplicates = [];
		foreach ((array) apply_filters('cast_vibecoded_content_collections', []) as $key => $directory) {
			if (!is_string($directory) || !is_string($key)) {
				continue;
			}
			$root = realpath($directory);
			$file = $root ? self::file($root, 'casts.json') : false;
			if (!$file || filesize($file) > 1048576) {
				continue;
			}
			$manifest = json_decode((string) file_get_contents($file), true);
			if (
				!is_array($manifest) ||
				'vibecast-collection/v1' !== ($manifest['schema'] ?? '') ||
				!is_array($manifest['casts'] ?? null)
			) {
				continue;
			}
			foreach ($manifest['casts'] as $cast) {
				if (
					!is_array($cast) ||
					!is_string($cast['uuid'] ?? null) ||
					!wp_is_uuid($cast['uuid'], 4) ||
					!is_string($cast['title'] ?? null) ||
					'' === trim($cast['title']) ||
					!in_array($cast['mode'] ?? '', ['static', 'extended'], true)
				) {
					continue;
				}
				if (
					strlen($cast['title']) > 1000 ||
					!is_array($cast['heights'] ?? []) ||
					!is_array($cast['features'] ?? [])
				) {
					continue;
				}
				$valid = true;
				foreach ($cast['heights'] ?? [] as $name => $height) {
					if (
						!is_string($name) ||
						!preg_match('/^[a-z][a-z0-9-]{0,31}$/D', $name) ||
						!is_int($height) ||
						$height < 100 ||
						$height > 10000
					) {
						$valid = false;
					}
				}
				foreach ($cast['features'] ?? [] as $name => $value) {
					if (
						!is_string($name) ||
						!preg_match('/^[a-z][a-z0-9-]{0,63}$/D', $name) ||
						!is_string($value) ||
						strlen($value) > 1000
					) {
						$valid = false;
					}
				}
				if (
					!$valid ||
					count($cast['heights'] ?? []) > 32 ||
					count($cast['features'] ?? []) > 100
				) {
					continue;
				}
				$path = self::file($root, $cast['source'] ?? '');
				if (!$path || filesize($path) > Authoring::MAX_SOURCE_BYTES) {
					continue;
				}
				clearstatcache(true, $path);
				$mtime = filemtime($path);
				$uuid = strtolower($cast['uuid']);
				if (isset($casts[$uuid]) || isset($duplicates[$uuid])) {
					unset($casts[$uuid]);
					$duplicates[$uuid] = true; // Ambiguous identities fail closed, regardless of registration order.
					continue;
				}
				$casts[$uuid] = [
					'uuid' => $uuid,
					'reference' => 'theme:' . $uuid,
					'title' => $cast['title'],
					'mode' => $cast['mode'],
					'heights' => ($cast['heights'] ?? []) + [
						'base' => Breakpoints::resolved([])['base']
					],
					'features' => $cast['features'] ?? [],
					'path' => $path,
					'collection' => $key,
					'modified' => false === $mtime ? '' : gmdate('Y-m-d H:i:s', $mtime)
				];
			}
		}
		return $casts;
	}

	private static function file(string $root, $relative) {
		if (!is_string($relative) || '' === $relative || strpos($relative, "\0") !== false) {
			return false;
		}
		$path = realpath($root . '/' . $relative);
		return $path &&
			strpos($path, $root . DIRECTORY_SEPARATOR) === 0 &&
			is_file($path) &&
			is_readable($path)
			? $path
			: false;
	}

	public static function get(string $reference): ?array {
		if (!self::is_reference($reference)) {
			return null;
		}
		return self::all()[substr(self::canonical($reference), 6)] ?? null;
	}
	/** A single bounded read supplies both source and its change identifier. */
	public static function snapshot(string $reference): ?array {
		$cast = self::get($reference);
		if (!$cast) {
			return null;
		}
		$source = @file_get_contents($cast['path'], false, null, 0, Authoring::MAX_SOURCE_BYTES + 1);
		if (
			false === $source ||
			strlen($source) > Authoring::MAX_SOURCE_BYTES ||
			false !== strpos($source, "\0") ||
			wp_check_invalid_utf8($source) !== $source
		) {
			return null;
		}
		unset($cast['path']);
		$cast['source'] = $source;
		$cast['changeIdentifier'] = hash(
			'sha256',
			wp_json_encode(array_diff_key($cast, ['modified' => true]))
		);
		return $cast;
	}

	public static function is_reference($value): bool {
		return is_string($value) &&
			(bool) preg_match('/^(?:theme|builtin):[a-f0-9-]{36}$/iD', $value) &&
			wp_is_uuid(substr($value, strpos($value, ':') + 1), 4);
	}

	public static function canonical(string $reference): string {
		return self::is_reference($reference)
			? 'theme:' . strtolower(substr($reference, strpos($reference, ':') + 1))
			: $reference;
	}
}
