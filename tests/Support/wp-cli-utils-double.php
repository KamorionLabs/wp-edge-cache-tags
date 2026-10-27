<?php
/**
 * WP_CLI\Utils\format_items() double.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace WP_CLI\Utils;

/**
 * Records items as JSON.
 *
 * @param string                           $format Format.
 * @param array<int, array<string, mixed>> $items  Items.
 * @param string[]                         $fields Fields.
 */
function format_items( $format, $items, $fields ): void {
	\WP_CLI::$output[] = array(
		'items:' . $format,
		(string) json_encode(
			array(
				'fields' => $fields,
				'items'  => $items,
			)
		),
	);
}
