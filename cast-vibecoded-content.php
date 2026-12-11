<?php
/**
 * Plugin Name: Cast Vibecoded Content
 * Description: Save, preview, and reuse AI-generated HTML with a block or shortcode.
 * Version: 1.1.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Compiled Rogue
 * Author URI: https://compiledrogue.com/
 * License: GPL-2.0-or-later
 * Text Domain: cast-vibecoded-content
 */
namespace CompiledRogue\VibecodeCast;

defined('ABSPATH') || exit();
define('CAST_CONTENT_FILE', __FILE__);
define('CAST_CONTENT_VERSION', '1.1.0');
foreach (
	[
		'mode',
		'sanitizer',
		'breakpoints',
		'permissions',
		'modes',
		'static-mode',
		'features',
		'storage',
		'authoring',
		'connect-provider',
		'packages',
		'admin/package-admin',
		'repository',
		'renderer',
		'admin/library',
		'skills',
		'admin/editor',
		'plugin'
	]
	as $cast_module
) {
	require_once __DIR__ . '/includes/' . $cast_module . '.php';
}
add_action('plugins_loaded', [Plugin::class, 'boot']);
if (defined('WP_CLI') && WP_CLI) {
	require_once __DIR__ . '/includes/cli.php';
	CLI::register();
}
