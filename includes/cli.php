<?php
namespace CompiledRogue\VibecodeCast;

defined('ABSPATH') || exit();

/** Local authoring adapter. Authentication is WP-CLI's explicit global --user. */
final class CLI {
	public static function register(): void {
		$commands = [
			'create' => '<--title> <--file> [--mode] [--heights] [--features]',
			'update' => '<id> [--file] [--title] [--heights] [--features]',
			'get' => '<id> [--format]',
			'list' => '[--page] [--limit] [--status] [--format]',
			'delete' => '<id>',
			'duplicate' => '<id>',
			'placement' => '<id>',
			'export' => '<id> <--output>',
			'import' => '<--file> [--check] [--update]',
			'skill export' => '<--output> [--mode]'
		];
		foreach ($commands as $name => $signature) {
			$synopsis = [];
			preg_match_all('/([<\[])(--)?([a-z-]+)[>\]]/', $signature, $matches, PREG_SET_ORDER);
			foreach ($matches as $match) {
				$synopsis[] = [
					'type' => empty($match[2])
						? 'positional'
						: (in_array($match[3], ['check', 'update'], true)
							? 'flag'
							: 'assoc'),
					'name' => $match[3],
					'optional' => '[' === $match[1]
				];
			}
			\WP_CLI::add_command(
				'cast ' . $name,
				static function ($args, $options) use ($name) {
					self::dispatch($name, $args, $options);
				},
				['shortdesc' => 'Cast ' . $name . ' (requires global --user).', 'synopsis' => $synopsis]
			);
		}
	}

	private static function checked($result) {
		if (is_wp_error($result)) {
			\WP_CLI::error($result->get_error_code() . ': ' . $result->get_error_message());
		}
		return $result;
	}

	private static function readFile(string $path, int $limit): string {
		// Local files only: never allow PHP wrappers, URLs, devices or unbounded streams.
		if (false !== strpos($path, '://') || !is_file($path) || !is_readable($path)) {
			\WP_CLI::error('A readable local file is required.');
		}
		$bytes = file_get_contents($path, false, null, 0, $limit + 1);
		if (false === $bytes || strlen($bytes) > $limit) {
			\WP_CLI::error('File exceeds the size limit or cannot be read.');
		}
		return $bytes;
	}

	private static function object(string $json): array {
		$value = json_decode($json);
		if (JSON_ERROR_NONE !== json_last_error() || !is_object($value)) {
			\WP_CLI::error('Expected a JSON object.');
		}
		return json_decode($json, true);
	}

	private static function input(array $options): array {
		$input = array_intersect_key($options, array_flip(['title', 'mode']));
		if (isset($options['file'])) {
			$input['source'] = self::readFile($options['file'], Authoring::MAX_SOURCE_BYTES);
		}
		foreach (['heights', 'features'] as $key) {
			if (isset($options[$key])) {
				$input[$key] = self::object($options[$key]);
			}
		}
		return $input;
	}

	/** Exclusive creation avoids overwriting artifacts or following destination symlinks. */
	private static function writeFile(string $path, string $bytes): void {
		if (false !== strpos($path, '://')) {
			\WP_CLI::error('Output must be a local path.');
		}
		// Exclusive local creation is required: WP_Filesystem cannot guarantee no overwrite.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$handle = @fopen($path, 'x');
		if (!$handle) {
			\WP_CLI::error('Output already exists or is not writable: ' . $path);
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Private local CLI export.
		chmod($path, 0600);
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write to exclusively created handle.
		$written = fwrite($handle, $bytes);
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close exclusive handle.
		fclose($handle);
		if (strlen($bytes) !== $written) {
			\WP_CLI::error('Incomplete output: ' . $path);
		}
	}

	private static function exportSkill(array $options): void {
		$mode = $options['mode'] ?? Modes::editing_name(0);
		if (!Modes::get($mode)) {
			\WP_CLI::error('Unavailable mode.');
		}
		$path = $options['output'];
		if (
			false !== strpos($path, '://') ||
			file_exists($path) ||
			is_link($path) ||
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Local CLI output with explicit private permissions.
			!@mkdir($path, 0700, true)
		) {
			\WP_CLI::error('Choose a new writable local output directory.');
		}
		$files = array_merge(['SKILL.md' => Skills::text($mode)], Skills::files($mode));
		foreach ($files as $relative => $contents) {
			$target = $path . '/' . $relative;
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Private subdirectory of validated local CLI output.
			if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0700, true)) {
				\WP_CLI::error('Cannot create asset directory.');
			}
			self::writeFile($target, $contents);
		}
		\WP_CLI::success(
			'Exported current instructions and ' . (count($files) - 1) . ' supporting files to ' . $path
		);
	}

	public static function dispatch(string $command, array $args, array $options): void {
		$config = \WP_CLI::get_runner()->config;
		if (empty($config['user']) || !get_current_user_id() || !current_user_can('cast_author')) {
			\WP_CLI::error(
				'Supply --user=<login|id|email> with Cast author permission. No implicit administrator.'
			);
		}
		$id = 0;
		if (isset($args[0])) {
			if (
				!Repository::is_reference($args[0]) &&
				(!ctype_digit((string) $args[0]) || (int) $args[0] < 1)
			) {
				\WP_CLI::error('Use a positive Cast ID or theme:UUID reference.');
			}
			$id = Repository::is_reference($args[0]) ? $args[0] : (int) $args[0];
		}
		$format = $options['format'] ?? 'json';
		if (
			!in_array($format, ['json', 'html', 'table'], true) ||
			('html' === $format && 'get' !== $command) ||
			('table' === $format && 'list' !== $command)
		) {
			\WP_CLI::error('Use json, table for list, or html for get.');
		}
		switch ($command) {
			case 'skill export':
				self::exportSkill($options);
				return;
			case 'create':
				$result = Authoring::create(self::input($options));
				break;
			case 'update':
				$result = Authoring::update($id, self::input($options));
				break;
			case 'duplicate':
				$result = Authoring::duplicate($id);
				break;
			case 'delete':
				$result = Authoring::delete($id);
				break;
			case 'placement':
				$result = Authoring::placement($id);
				break;
			case 'get':
				$result = Authoring::get($id);
				break;
			case 'list':
				foreach (['page', 'limit'] as $key) {
					if (isset($options[$key]) && !ctype_digit((string) $options[$key])) {
						\WP_CLI::error('Page and limit must be integers.');
					}
				}
				$result = Authoring::listing(
					(int) ($options['page'] ?? 1),
					(int) ($options['limit'] ?? 20),
					$options['status'] ?? 'any'
				);
				break;
			case 'export':
				$artifact = self::checked(Packages::export($id));
				self::writeFile(
					$options['output'],
					wp_json_encode($artifact, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
				);
				\WP_CLI::success('Exported Cast package with UUID, source and settings.');
				return;
			case 'import':
				$artifact = self::checked(
					Packages::decode(self::readFile($options['file'], 6 * Authoring::MAX_SOURCE_BYTES))
				);
				$result = !empty($options['check'])
					? Packages::inspect($artifact)
					: Packages::import($artifact, !empty($options['update']));
				break;
			default:
				\WP_CLI::error('Unsupported command.');
				return;
		}
		$result = self::checked($result);
		if ('html' === $format) {
			\WP_CLI::print_value($result['source']);
			return;
		}
		if ('table' === $format) {
			\WP_CLI\Utils\format_items('table', $result['items'], [
				'id',
				'title',
				'status',
				'mode',
				'modified'
			]);
			return;
		}
		\WP_CLI::line(wp_json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
	}
}
