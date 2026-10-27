<?php
/**
 * Parser for the JSON credential documents of IMDS and container endpoints.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Aws\Source;

use KamorionLabs\EdgeCacheTags\Aws\Credentials;
use KamorionLabs\EdgeCacheTags\Aws\CredentialsException;

/**
 * Parses {"AccessKeyId", "SecretAccessKey", "Token", "Expiration"}.
 */
final class JsonCredentials {

	/**
	 * Parses a credential document.
	 *
	 * @param string $json   JSON body.
	 * @param string $source Source name.
	 * @throws CredentialsException When invalid.
	 */
	public static function parse( string $json, string $source ): Credentials {
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) || empty( $data['AccessKeyId'] ) || empty( $data['SecretAccessKey'] ) ) {
			throw new CredentialsException( 'Invalid credentials document from ' . $source . '.' );
		}
		if ( isset( $data['Code'] ) && 'Success' !== $data['Code'] ) {
			throw new CredentialsException( 'Credentials endpoint returned code ' . (string) $data['Code'] . '.' );
		}
		$expires = null;
		if ( ! empty( $data['Expiration'] ) ) {
			$timestamp = strtotime( (string) $data['Expiration'] );
			$expires   = false === $timestamp ? null : $timestamp;
		}
		return new Credentials(
			(string) $data['AccessKeyId'],
			(string) $data['SecretAccessKey'],
			empty( $data['Token'] ) ? null : (string) $data['Token'],
			$expires,
			$source
		);
	}
}
