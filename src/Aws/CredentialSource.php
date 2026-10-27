<?php
/**
 * Credential source contract.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Aws;

/**
 * One link of the credential chain.
 */
interface CredentialSource {

	/**
	 * Stable identifier shown by `wp edge-cache status`.
	 */
	public function name(): string;

	/**
	 * Cheap detection without network access: is this source configured here?
	 */
	public function is_configured(): bool;

	/**
	 * Resolves credentials.
	 *
	 * @throws CredentialsException When configured but failing.
	 */
	public function resolve(): Credentials;
}
