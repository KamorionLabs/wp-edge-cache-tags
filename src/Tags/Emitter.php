<?php
/**
 * Sends the cache tag header on front-end and REST responses.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Tags;

use KamorionLabs\EdgeCacheTags\Provider\Provider;

/**
 * Emits `<header>: ns:key,ns:key,...`.
 */
final class Emitter {

	/**
	 * Last resolution computed for the main query.
	 *
	 * @var TagResolution|null
	 */
	private ?TagResolution $last = null;

	/**
	 * Header sender (header() in production).
	 *
	 * @var callable(string): void
	 */
	private $send;

	/**
	 * Constructor.
	 *
	 * @param Provider               $provider  Provider.
	 * @param TagFormatter           $formatter Formatter.
	 * @param QueryTagGenerator      $generator Generator.
	 * @param RestTagCollector       $rest      REST collector.
	 * @param RequestPolicy          $policy    Policy.
	 * @param int                    $max_bytes Header byte budget.
	 * @param callable(string): void $send      Header sender.
	 */
	public function __construct(
		private Provider $provider,
		private TagFormatter $formatter,
		private QueryTagGenerator $generator,
		private RestTagCollector $rest,
		private RequestPolicy $policy,
		private int $max_bytes,
		?callable $send = null
	) {
		$this->send = $send ?? static function ( string $line ): void {
			header( $line );
		};
	}

	/**
	 * Max tags per response after the `edge_cache_tags_max_tags` filter.
	 */
	private function max_tags(): int {
		$provider_max = $this->provider->max_tags_per_object();
		/**
		 * Filters the max number of tags per response (cannot exceed the provider limit).
		 *
		 * @param int $max Max tags.
		 */
		$max = (int) apply_filters( 'edge_cache_tags_max_tags', $provider_max );
		return max( 1, min( $provider_max, $max ) );
	}

	/**
	 * Resolves the tags of a query within provider limits.
	 *
	 * @param \WP_Query $query Query.
	 */
	public function resolve_query( \WP_Query $query ): TagResolution {
		return $this->resolve( $this->generator->generate( $query ) );
	}

	/**
	 * Resolves a builder.
	 *
	 * @param TagBuilder $builder Builder.
	 */
	public function resolve( TagBuilder $builder ): TagResolution {
		$resolution = $builder->resolve( $this->formatter, $this->max_tags(), $this->max_bytes, $this->provider->header_separator() );
		if ( $resolution->degraded ) {
			/**
			 * Fires when fine-grained keys were replaced by coarse ones to fit the limits.
			 *
			 * @param TagResolution $resolution Resolution.
			 */
			do_action( 'edge_cache_tags_degraded', $resolution );
		}
		return $resolution;
	}

	/**
	 * `wp` action: tags the main query response.
	 */
	public function on_wp(): void {
		global $wp_query;
		$query = $wp_query instanceof \WP_Query ? $wp_query : null;
		if ( null === $query ) {
			return;
		}
		$this->last = $this->resolve_query( $query );
		if ( headers_sent() || ! $this->policy->should_tag_page( $query ) ) {
			return;
		}
		$this->emit( $this->last );
	}

	/**
	 * Sends the header for a resolution.
	 *
	 * @param TagResolution $resolution Resolution.
	 */
	public function emit( TagResolution $resolution ): void {
		if ( array() === $resolution->tags ) {
			return;
		}
		call_user_func( $this->send, $this->provider->header_name() . ': ' . $resolution->header_value( $this->provider->header_separator() ) );
	}

	/**
	 * `rest_post_dispatch` filter: tags REST responses.
	 *
	 * @param mixed                                  $response Response.
	 * @param mixed                                  $server   Server.
	 * @param \WP_REST_Request<array<string, mixed>> $request  Request.
	 * @return mixed
	 */
	public function on_rest_post_dispatch( $response, $server, $request ) {
		unset( $server );
		if ( ! $response instanceof \WP_REST_Response || ! $request instanceof \WP_REST_Request ) {
			return $response;
		}
		$builder = $this->rest->build( $request->get_route() );
		if ( ! $this->policy->should_tag_rest( $request ) ) {
			return $response;
		}
		if ( $response->get_status() >= 400 ) {
			$builder = ( new TagBuilder() )->add( 'rest' );
		}
		/**
		 * Fires after keys have been derived for a REST response.
		 *
		 * @param TagBuilder        $builder  Builder.
		 * @param \WP_REST_Request  $request  Request.
		 * @param \WP_REST_Response $response Response.
		 */
		do_action( 'edge_cache_tags_rest_keys', $builder, $request, $response );
		$resolution = $this->resolve( $builder );
		if ( array() !== $resolution->tags ) {
			$response->header( $this->provider->header_name(), $resolution->header_value( $this->provider->header_separator() ) );
		}
		return $response;
	}

	/**
	 * Last main-query resolution (admin bar, debugging).
	 */
	public function last_resolution(): ?TagResolution {
		return $this->last;
	}
}
