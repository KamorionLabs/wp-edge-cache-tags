<?php
/**
 * EC2 instance metadata (IMDSv2) credentials.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Aws\Source;

use KamorionLabs\EdgeCacheTags\Aws\Credentials;
use KamorionLabs\EdgeCacheTags\Aws\CredentialsException;
use KamorionLabs\EdgeCacheTags\Aws\CredentialSource;
use KamorionLabs\EdgeCacheTags\Http\HttpClient;
use KamorionLabs\EdgeCacheTags\Http\HttpException;
use KamorionLabs\EdgeCacheTags\Support\Environment;

/**
 * IMDSv2 only (session token required).
 */
final class ImdsSource implements CredentialSource {

	private const DEFAULT_ENDPOINT = 'http://169.254.169.254';

	/**
	 * Constructor.
	 *
	 * @param Environment $env  Environment.
	 * @param HttpClient  $http HTTP client.
	 */
	public function __construct( private Environment $env, private HttpClient $http ) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'imds';
	}

	/**
	 * Last resort: enabled unless AWS_EC2_METADATA_DISABLED=true.
	 */
	public function is_configured(): bool {
		return 'true' !== strtolower( (string) $this->env->env( 'AWS_EC2_METADATA_DISABLED' ) );
	}

	/**
	 * Metadata endpoint.
	 */
	private function endpoint(): string {
		return rtrim( $this->env->env( 'AWS_EC2_METADATA_SERVICE_ENDPOINT' ) ?? self::DEFAULT_ENDPOINT, '/' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @throws CredentialsException On failure.
	 */
	public function resolve(): Credentials {
		$base = $this->endpoint();
		try {
			$token_response = $this->http->request( 'PUT', $base . '/latest/api/token', array( 'X-aws-ec2-metadata-token-ttl-seconds' => '21600' ), '', 1.0 );
			if ( ! $token_response->is_success() ) {
				throw new CredentialsException( sprintf( 'IMDSv2 token request returned HTTP %d.', $token_response->status ) );
			}
			$headers = array( 'X-aws-ec2-metadata-token' => trim( $token_response->body ) );

			$roles = $this->http->request( 'GET', $base . '/latest/meta-data/iam/security-credentials/', $headers, '', 1.0 );
			if ( ! $roles->is_success() ) {
				throw new CredentialsException( 'No IAM role attached to this instance.' );
			}
			$role = trim( (string) strtok( $roles->body, "\n" ) );
			if ( '' === $role ) {
				throw new CredentialsException( 'No IAM role attached to this instance.' );
			}

			$document = $this->http->request( 'GET', $base . '/latest/meta-data/iam/security-credentials/' . rawurlencode( $role ), $headers, '', 1.0 );
		} catch ( HttpException $e ) {
			throw new CredentialsException( 'Instance metadata service unreachable: ' . $e->getMessage(), 0, $e );
		}
		if ( ! $document->is_success() ) {
			throw new CredentialsException( sprintf( 'IMDS credentials request returned HTTP %d.', $document->status ) );
		}
		return JsonCredentials::parse( $document->body, $this->name() );
	}
}
