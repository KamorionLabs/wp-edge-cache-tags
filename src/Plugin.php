<?php
/**
 * Service container and hook wiring.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags;

use KamorionLabs\EdgeCacheTags\Admin\AdminBar;
use KamorionLabs\EdgeCacheTags\Admin\StatusPage;
use KamorionLabs\EdgeCacheTags\Aws\CredentialChain;
use KamorionLabs\EdgeCacheTags\Aws\Credentials;
use KamorionLabs\EdgeCacheTags\Aws\CredentialSource;
use KamorionLabs\EdgeCacheTags\Aws\Source\CallbackSource;
use KamorionLabs\EdgeCacheTags\Aws\Source\ContainerSource;
use KamorionLabs\EdgeCacheTags\Aws\Source\ImdsSource;
use KamorionLabs\EdgeCacheTags\Aws\Source\StaticSource;
use KamorionLabs\EdgeCacheTags\Aws\Source\WebIdentitySource;
use KamorionLabs\EdgeCacheTags\Aws\WpCredentialCache;
use KamorionLabs\EdgeCacheTags\Http\HttpClient;
use KamorionLabs\EdgeCacheTags\Http\WpHttpClient;
use KamorionLabs\EdgeCacheTags\Provider\CloudFrontProvider;
use KamorionLabs\EdgeCacheTags\Provider\NullProvider;
use KamorionLabs\EdgeCacheTags\Provider\Provider;
use KamorionLabs\EdgeCacheTags\Purge\PendingPurges;
use KamorionLabs\EdgeCacheTags\Purge\PurgeEvents;
use KamorionLabs\EdgeCacheTags\Purge\PurgeKeys;
use KamorionLabs\EdgeCacheTags\Purge\PurgeLog;
use KamorionLabs\EdgeCacheTags\Purge\PurgeQueue;
use KamorionLabs\EdgeCacheTags\Purge\Purger;
use KamorionLabs\EdgeCacheTags\Support\Clock;
use KamorionLabs\EdgeCacheTags\Support\Environment;
use KamorionLabs\EdgeCacheTags\Support\OptionStore;
use KamorionLabs\EdgeCacheTags\Support\SystemClock;
use KamorionLabs\EdgeCacheTags\Support\SystemEnvironment;
use KamorionLabs\EdgeCacheTags\Tags\Emitter;
use KamorionLabs\EdgeCacheTags\Tags\QueryTagGenerator;
use KamorionLabs\EdgeCacheTags\Tags\RequestPolicy;
use KamorionLabs\EdgeCacheTags\Tags\RestTagCollector;
use KamorionLabs\EdgeCacheTags\Tags\TagFormatter;
use KamorionLabs\EdgeCacheTags\Tags\UrlResolver;

/**
 * Lazily builds services so that filters registered by themes and other
 * plugins are honored, and nothing is computed on requests that need nothing.
 */
final class Plugin {

	/**
	 * Singleton.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Service instances by id.
	 *
	 * @var array<string, object>
	 */
	private array $services = array();

	/**
	 * Warning about the configuration (unknown provider...).
	 *
	 * @var string|null
	 */
	private ?string $warning = null;

	/**
	 * Constructor.
	 *
	 * @param Environment $env   Environment.
	 * @param Clock       $clock Clock.
	 * @param HttpClient  $http  HTTP client.
	 */
	public function __construct( private Environment $env, private Clock $clock, private HttpClient $http ) {
	}

	/**
	 * Shared instance.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self( new SystemEnvironment(), new SystemClock(), new WpHttpClient() );
		}
		return self::$instance;
	}

	/**
	 * Replaces the shared instance (tests).
	 *
	 * @param Plugin|null $instance Instance.
	 */
	public static function set_instance( ?self $instance ): void {
		self::$instance = $instance;
	}

	/**
	 * Registers every hook. Called once from the main plugin file.
	 *
	 * @param string $file Main plugin file.
	 */
	public static function boot( string $file ): void {
		$plugin = self::instance();

		add_action( 'wp', array( $plugin, 'on_wp' ), 1000 );
		add_filter( 'rest_post_dispatch', array( $plugin, 'on_rest_post_dispatch' ), 1000, 3 );
		add_action( 'rest_api_init', array( $plugin, 'on_rest_api_init' ), 1000 );
		add_action( 'init', array( $plugin, 'register_purge_events' ), 0 );
		add_action( 'shutdown', array( $plugin, 'on_shutdown' ), 100 );
		add_action( PendingPurges::HOOK, array( $plugin, 'process_pending' ) );

		( new AdminBar( $plugin ) )->register();
		( new StatusPage( $plugin ) )->register();

		if ( defined( 'WP_CLI' ) && constant( 'WP_CLI' ) && class_exists( '\WP_CLI' ) ) {
			\WP_CLI::add_command( 'edge-cache', new Cli\Command( $plugin ) );
		}

		register_deactivation_hook( $file, array( self::class, 'deactivate' ) );
	}

	/**
	 * Deactivation: remove the cron event.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( PendingPurges::HOOK );
	}

	/**
	 * Memoizes a service.
	 *
	 * @template T of object
	 * @param string        $id      Service id.
	 * @param callable(): T $factory Factory.
	 * @return T
	 */
	private function service( string $id, callable $factory ) {
		if ( ! isset( $this->services[ $id ] ) ) {
			$this->services[ $id ] = $factory();
		}
		/**
		 * Service built by the factory.
		 *
		 * @var T $service
		 */
		$service = $this->services[ $id ];
		return $service;
	}

	/**
	 * Drops built services (tests, after switch_to_blog in v0.2).
	 */
	public function reset(): void {
		$this->services = array();
		$this->warning  = null;
	}

	/**
	 * Configuration.
	 */
	public function config(): Config {
		return $this->service(
			'config',
			function (): Config {
				return Config::from_environment( $this->env, home_url( '/' ) );
			}
		);
	}

	/**
	 * Tag formatter for this site's namespace.
	 */
	public function formatter(): TagFormatter {
		return $this->service(
			'formatter',
			function (): TagFormatter {
				/**
				 * Filters the tag namespace.
				 *
				 * @param string $namespace Namespace.
				 */
				$namespace = TagFormatter::sanitize_namespace( (string) apply_filters( 'edge_cache_tags_namespace', $this->config()->tag_namespace ) );
				return new TagFormatter( '' === $namespace ? $this->config()->tag_namespace : $namespace );
			}
		);
	}

	/**
	 * Credentials chain.
	 */
	public function credentials(): CredentialChain {
		return $this->service(
			'credentials',
			function (): CredentialChain {
				$sources = array(
					new CallbackSource(
						static function (): ?Credentials {
							/**
							 * Supplies AWS credentials, bypassing the built-in chain.
							 *
							 * @param Credentials|array<string, mixed>|null $credentials Credentials object or
							 *        array with access_key_id, secret_access_key, session_token, expires_at.
							 */
							$value = apply_filters( 'edge_cache_tags_aws_credentials', null );
							if ( $value instanceof Credentials ) {
								return $value;
							}
							$credentials = Credentials::from_array( $value );
							return null === $credentials ? null : new Credentials( $credentials->access_key_id, $credentials->secret_access_key, $credentials->session_token, $credentials->expires_at, 'filter' );
						},
						'filter'
					),
					StaticSource::constants( $this->env ),
					StaticSource::environment( $this->env ),
					new ContainerSource( $this->env, $this->http ),
					new WebIdentitySource( $this->env, $this->http, $this->clock ),
					new ImdsSource( $this->env, $this->http ),
				);
				/**
				 * Filters the ordered credential sources.
				 *
				 * @param CredentialSource[] $sources Sources.
				 */
				$sources = array_values(
					array_filter(
						(array) apply_filters( 'edge_cache_tags_credential_sources', $sources ),
						static function ( $source ): bool {
							return $source instanceof CredentialSource;
						}
					)
				);
				return new CredentialChain( $sources, new WpCredentialCache(), $this->clock );
			}
		);
	}

	/**
	 * CDN provider.
	 */
	public function provider(): Provider {
		return $this->service(
			'provider',
			function (): Provider {
				$config    = $this->config();
				$formatter = $this->formatter();
				/**
				 * Supplies a custom provider (Fastly, Cloudflare, Varnish...).
				 *
				 * @param Provider|null $provider  Provider.
				 * @param Config        $config    Configuration.
				 * @param TagFormatter  $formatter Formatter.
				 */
				$custom = apply_filters( 'edge_cache_tags_provider', null, $config, $formatter );
				if ( $custom instanceof Provider ) {
					return $custom;
				}
				switch ( $config->provider ) {
					case 'cloudfront':
						return new CloudFrontProvider( $formatter, $config->header_name, $config->distribution_id, $this->credentials(), $this->http, $this->clock );
					case 'null':
					case 'log':
					case 'none':
						break;
					default:
						$this->warning = sprintf( 'Unknown provider "%s", falling back to the null provider.', $config->provider );
				}
				$logger = ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ? static function ( string $message ): void {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- opt-in debug logging.
					error_log( $message );
				} : null;
				return new NullProvider( $formatter, $config->header_name, $logger );
			}
		);
	}

	/**
	 * Configuration warning, if any.
	 */
	public function warning(): ?string {
		$this->provider();
		return $this->warning;
	}

	/**
	 * Purge log.
	 */
	public function log(): PurgeLog {
		return $this->service(
			'log',
			function (): PurgeLog {
				return new PurgeLog( new OptionStore(), $this->clock, $this->config()->log_size );
			}
		);
	}

	/**
	 * Purger.
	 */
	public function purger(): Purger {
		return $this->service(
			'purger',
			function (): Purger {
				return new Purger( $this->provider(), $this->formatter(), $this->log(), $this->config()->max_purge_tags );
			}
		);
	}

	/**
	 * Pending (cron) purges.
	 */
	public function pending(): PendingPurges {
		return $this->service(
			'pending',
			function (): PendingPurges {
				return new PendingPurges(
					new OptionStore(),
					$this->clock,
					static function ( int $timestamp ): void {
						$next = wp_next_scheduled( PendingPurges::HOOK );
						if ( false !== $next && $next <= $timestamp ) {
							return;
						}
						if ( false !== $next ) {
							wp_unschedule_event( $next, PendingPurges::HOOK );
						}
						wp_schedule_single_event( $timestamp, PendingPurges::HOOK );
					}
				);
			}
		);
	}

	/**
	 * Request purge queue.
	 */
	public function queue(): PurgeQueue {
		return $this->service(
			'queue',
			function (): PurgeQueue {
				/**
				 * Filters the request duration (seconds) above which the shutdown
				 * flush is handed off to WP-Cron instead of calling the CDN inline.
				 *
				 * @param float $seconds Seconds.
				 */
				$max = (float) apply_filters( 'edge_cache_tags_max_sync_seconds', 20.0 );
				return new PurgeQueue(
					$this->purger(),
					$this->pending(),
					static function (): float {
						$start = isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : microtime( true );
						return microtime( true ) - $start;
					},
					$max
				);
			}
		);
	}

	/**
	 * Purge key mapper.
	 */
	public function keys(): PurgeKeys {
		return $this->service(
			'keys',
			static function (): PurgeKeys {
				return new PurgeKeys();
			}
		);
	}

	/**
	 * REST collector.
	 */
	public function rest_collector(): RestTagCollector {
		return $this->service(
			'rest',
			static function (): RestTagCollector {
				return new RestTagCollector();
			}
		);
	}

	/**
	 * Header emitter.
	 */
	public function emitter(): Emitter {
		return $this->service(
			'emitter',
			function (): Emitter {
				return new Emitter( $this->provider(), $this->formatter(), new QueryTagGenerator(), $this->rest_collector(), new RequestPolicy(), $this->config()->max_header_bytes );
			}
		);
	}

	/**
	 * URL resolver.
	 */
	public function url_resolver(): UrlResolver {
		return $this->service(
			'url_resolver',
			static function (): UrlResolver {
				return new UrlResolver();
			}
		);
	}

	/**
	 * Whether a service has been built.
	 *
	 * @param string $id Service id.
	 */
	public function has_service( string $id ): bool {
		return isset( $this->services[ $id ] );
	}

	/**
	 * Hook: `wp`.
	 */
	public function on_wp(): void {
		$this->emitter()->on_wp();
	}

	/**
	 * Hook: `rest_api_init`.
	 */
	public function on_rest_api_init(): void {
		$this->rest_collector()->register();
	}

	/**
	 * Hook: `rest_post_dispatch`.
	 *
	 * @param mixed                                  $response Response.
	 * @param mixed                                  $server   Server.
	 * @param \WP_REST_Request<array<string, mixed>> $request  Request.
	 * @return mixed
	 */
	public function on_rest_post_dispatch( $response, $server, $request ) {
		return $this->emitter()->on_rest_post_dispatch( $response, $server, $request );
	}

	/**
	 * Hook: `init` (priority 0).
	 */
	public function register_purge_events(): void {
		static $registered = false;
		if ( $registered ) {
			return;
		}
		$registered = true;
		( new PurgeEvents( array( $this, 'queue' ), $this->keys() ) )->register();
	}

	/**
	 * Hook: `shutdown`.
	 */
	public function on_shutdown(): void {
		if ( $this->has_service( 'queue' ) ) {
			$this->queue()->flush();
		}
	}

	/**
	 * Hook: cron event.
	 */
	public function process_pending(): void {
		$this->pending()->process( $this->purger() );
	}
}
