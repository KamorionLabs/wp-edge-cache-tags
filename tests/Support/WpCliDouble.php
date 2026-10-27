<?php
/**
 * WP_CLI class double recording output.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

/**
 * Records messages; error() throws instead of exiting.
 */
final class WP_CLI {

	/**
	 * @var array<int, array{0: string, 1: string}>
	 */
	public static array $output = array();

	public static function reset(): void {
		self::$output = array();
	}

	public static function log( string $message ): void {
		self::$output[] = array( 'log', $message );
	}

	public static function line( string $message = '' ): void {
		self::$output[] = array( 'line', $message );
	}

	public static function success( string $message ): void {
		self::$output[] = array( 'success', $message );
	}

	public static function warning( string $message ): void {
		self::$output[] = array( 'warning', $message );
	}

	public static function error( string $message ): void {
		self::$output[] = array( 'error', $message );
		throw new \RuntimeException( 'WP_CLI::error: ' . $message );
	}
}
