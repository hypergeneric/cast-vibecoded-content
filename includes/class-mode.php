<?php
namespace CompiledRogue\VibecodeCast;

defined( 'ABSPATH' ) || exit;
/** Implementations are supplied by trusted installed PHP plugins. */
interface Mode {
	public function label(): string;
	public function source_key(): string;
	public function sanitize( string $source ): string;
	public function can_edit( int $id ): bool;
	/** Return a complete isolated document, or WP_Error; never host-page markup. */
	public function document( string $source, int $id, array $context );
	public function sandbox( bool $preview ): string;
}
