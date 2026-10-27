<?php
/**
 * Read-only status screen under Tools.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

namespace KamorionLabs\EdgeCacheTags\Admin;

use KamorionLabs\EdgeCacheTags\Plugin;

/**
 * Shows configuration, credentials source, pending purges and the purge log.
 * Configuration itself lives in wp-config.php constants or environment variables.
 */
final class StatusPage {

	public const SLUG = 'edge-cache-tags';

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( private Plugin $plugin ) {
	}

	/**
	 * Registers hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
	}

	/**
	 * Adds the Tools submenu.
	 */
	public function menu(): void {
		add_management_page(
			__( 'Edge Cache Tags', 'edge-cache-tags' ),
			__( 'Edge Cache Tags', 'edge-cache-tags' ),
			AdminBar::capability(),
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Renders a two-column table.
	 *
	 * @param array<string, scalar|null> $rows Rows.
	 */
	private function table( array $rows ): void {
		echo '<table class="widefat striped" style="max-width:900px"><tbody>';
		foreach ( $rows as $label => $value ) {
			printf( '<tr><th style="width:240px">%s</th><td><code>%s</code></td></tr>', esc_html( (string) $label ), esc_html( null === $value ? '-' : (string) $value ) );
		}
		echo '</tbody></table>';
	}

	/**
	 * Renders the page.
	 */
	public function render(): void {
		if ( ! current_user_can( AdminBar::capability() ) ) {
			return;
		}
		$plugin  = $this->plugin;
		$warning = $plugin->warning();
		echo '<div class="wrap"><h1>' . esc_html__( 'Edge Cache Tags', 'edge-cache-tags' ) . '</h1>';
		if ( null !== $warning ) {
			echo '<div class="notice notice-warning"><p>' . esc_html( $warning ) . '</p></div>';
		}

		echo '<h2>' . esc_html__( 'Configuration', 'edge-cache-tags' ) . '</h2>';
		$this->table( array_merge( $plugin->config()->to_array(), $plugin->provider()->describe(), array( 'site tag' => $plugin->formatter()->site_tag() ) ) );

		printf(
			'<p><a class="button" href="%s">%s</a></p>',
			esc_url( AdminBar::purge_url( array( 'scope' => 'site' ) ) ),
			esc_html__( 'Purge this site', 'edge-cache-tags' )
		);

		$pending = $plugin->pending()->state();
		echo '<h2>' . esc_html__( 'Pending purges', 'edge-cache-tags' ) . '</h2>';
		$this->table(
			array(
				'keys'    => array() === $pending['keys'] ? null : implode( ', ', $pending['keys'] ),
				'attempt' => $pending['attempt'],
				'run at'  => $pending['run_at'] > 0 ? gmdate( 'Y-m-d H:i:s', $pending['run_at'] ) . ' UTC' : null,
			)
		);

		echo '<h2>' . esc_html__( 'Recent purges', 'edge-cache-tags' ) . '</h2>';
		echo '<table class="widefat striped"><thead><tr><th>Time (UTC)</th><th>Source</th><th>Result</th><th>Tags</th></tr></thead><tbody>';
		foreach ( $plugin->log()->entries() as $entry ) {
			printf(
				'<tr><td>%s</td><td>%s</td><td>%s</td><td><code>%s</code></td></tr>',
				esc_html( gmdate( 'Y-m-d H:i:s', $entry['time'] ) ),
				esc_html( $entry['source'] . ' / ' . $entry['provider'] ),
				esc_html( $entry['ok'] ? 'OK ' . (string) $entry['id'] : 'ERROR ' . (string) $entry['error'] ),
				esc_html( implode( ', ', $entry['tags'] ) . ( $entry['count'] > count( $entry['tags'] ) ? ' ...' : '' ) )
			);
		}
		echo '</tbody></table></div>';
	}
}
