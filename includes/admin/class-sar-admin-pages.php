<?php
/**
 * Admin page renderer.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders every tab of the Sar-Zar admin page.
 */
class Sar_Admin_Pages {

	/**
	 * Plugin.
	 *
	 * @var Sar_Plugin
	 */
	private $plugin;

	/**
	 * Constructor.
	 *
	 * @param Sar_Plugin $plugin Plugin.
	 */
	public function __construct( Sar_Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Query parameter helper (navigation only, no state change).
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private function query( $key ) {
		return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation parameters.
	}

	/**
	 * Renders the page.
	 *
	 * @param string $tab Tab.
	 * @return void
	 */
	public function render( $tab ) {
		echo '<div class="wrap sar-admin">';
		echo '<h1 class="sar-title">' . esc_html__( 'Sar-Zar', 'sar-zar' ) . ' <span class="sar-subtitle">' . esc_html__( 'Live gold prices via MCP', 'sar-zar' ) . '</span></h1>';
		echo '<nav class="nav-tab-wrapper sar-tabs" aria-label="' . esc_attr__( 'Sar-Zar sections', 'sar-zar' ) . '">';
		foreach ( Sar_Admin::tabs() as $key => $label ) {
			printf(
				'<a href="%s" class="nav-tab%s"%s>%s</a>',
				esc_url( Sar_Admin::url( $key ) ),
				$key === $tab ? ' nav-tab-active' : '',
				$key === $tab ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';
		$this->notice();
		echo '<div class="sar-tab sar-tab-' . esc_attr( $tab ) . '">';
		call_user_func( array( $this, 'tab_' . $tab ) );
		echo '</div></div>';
	}

	/**
	 * Notice after a form action.
	 *
	 * @return void
	 */
	private function notice() {
		$code     = sanitize_key( $this->query( 'sar_notice' ) );
		$messages = array(
			'connection_saved'   => array( 'success', __( 'Connection saved.', 'sar-zar' ) ),
			'connection_deleted' => array( 'success', __( 'Connection deleted.', 'sar-zar' ) ),
			'feed_saved'         => array( 'success', __( 'Price feed saved.', 'sar-zar' ) ),
			'feed_deleted'       => array( 'success', __( 'Price feed deleted.', 'sar-zar' ) ),
			'feeds_reset'        => array( 'success', __( 'Default price feeds restored.', 'sar-zar' ) ),
			'settings_saved'     => array( 'success', __( 'Settings saved.', 'sar-zar' ) ),
			'fetch_started'      => array( 'success', __( 'Fetching is on. Prices update automatically.', 'sar-zar' ) ),
			'fetch_paused'       => array( 'warning', __( 'Fetching is paused. The last values stay visible on the site.', 'sar-zar' ) ),
			'import_done'        => array( 'success', __( 'Settings imported. Tokens are not part of exports, so enter them again on the Connections tab.', 'sar-zar' ) ),
			'import_invalid'     => array( 'error', __( 'The file is not a valid Sar-Zar export.', 'sar-zar' ) ),
			'log_cleared'        => array( 'success', __( 'Log cleared.', 'sar-zar' ) ),
		);
		if ( 'error' === $code ) {
			$key     = 'sar_zar_form_error_' . get_current_user_id();
			$message = (string) get_transient( $key );
			delete_transient( $key );
			if ( '' !== $message ) {
				echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
			}
			return;
		}
		if ( isset( $messages[ $code ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $code ][0] ), esc_html( $messages[ $code ][1] ) );
		}
	}

	/**
	 * Opens an admin-post form.
	 *
	 * @param string $action    Action.
	 * @param string $extra     Extra attributes (already escaped).
	 * @return void
	 */
	private function form_open( $action, $extra = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" ' . $extra . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $extra is built from escaped literals.
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '" />';
		wp_nonce_field( $action );
	}

	/**
	 * Table row for a settings field.
	 *
	 * @param string $id    Field id.
	 * @param string $label Label.
	 * @param string $html  Control HTML (escaped).
	 * @param string $help  Help text.
	 * @return void
	 */
	private function row( $id, $label, $html, $help = '' ) {
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- controls are escaped when built.
		if ( '' !== $help ) {
			echo '<p class="description" id="' . esc_attr( $id ) . '-help">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Select control.
	 *
	 * @param string                   $id      Id.
	 * @param string                   $name    Name.
	 * @param array<int|string,string> $options Options.
	 * @param string                   $value   Selected.
	 * @return string
	 */
	private function select( $id, $name, array $options, $value ) {
		$html = '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
		foreach ( $options as $key => $label ) {
			$html .= '<option value="' . esc_attr( (string) $key ) . '"' . selected( (string) $value, (string) $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $html . '</select>';
	}

	/**
	 * Text/number input.
	 *
	 * @param string $id    Id.
	 * @param string $name  Name.
	 * @param mixed  $value Value.
	 * @param string $type  Type.
	 * @param string $extra Extra attributes (already escaped).
	 * @return string
	 */
	private function input( $id, $name, $value, $type = 'text', $extra = '' ) {
		return '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" ' . $extra . ' />';
	}

	/**
	 * Checkbox.
	 *
	 * @param string $id      Id.
	 * @param string $name    Name.
	 * @param bool   $checked Checked.
	 * @param string $label   Label.
	 * @return string
	 */
	private function checkbox( $id, $name, $checked, $label ) {
		return '<label for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( $checked, true, false ) . ' /> ' . esc_html( $label ) . '</label>';
	}

	/**
	 * Status chip.
	 *
	 * @param string $type  ok|warn|error|off|manual.
	 * @param string $label Label.
	 * @return string
	 */
	private function chip( $type, $label ) {
		return '<span class="sar-chip sar-chip-' . esc_attr( $type ) . '">' . esc_html( $label ) . '</span>';
	}

	// -------------------------------------------------------------------------
	// Dashboard.
	// -------------------------------------------------------------------------

	/**
	 * Dashboard tab.
	 *
	 * @return void
	 */
	public function tab_dashboard() {
		if ( ! Sar_Fetcher::is_active() ) {
			$this->onboarding();
		} else {
			echo '<div class="sar-toolbar">';
			echo '<button type="button" class="button button-primary" data-sar-refresh="">' . esc_html__( 'Refresh all prices now', 'sar-zar' ) . '</button> ';
			$this->form_open( 'sar_zar_set_active', 'class="sar-inline-form"' );
			echo '<input type="hidden" name="active" value="0" /><button type="submit" class="button">' . esc_html__( 'Pause fetching', 'sar-zar' ) . '</button></form>';
			echo '<span class="sar-refresh-result" role="status" aria-live="polite"></span>';
			echo '</div>';
		}

		$feeds = $this->plugin->feeds()->all();
		echo '<h2>' . esc_html__( 'Current prices', 'sar-zar' ) . '</h2>';
		if ( empty( $feeds ) ) {
			echo '<p>' . esc_html__( 'No price feed is defined yet.', 'sar-zar' ) . ' <a href="' . esc_url( Sar_Admin::url( 'feeds' ) ) . '">' . esc_html__( 'Add a price feed', 'sar-zar' ) . '</a></p>';
		}
		echo '<div class="sar-cards">';
		foreach ( $feeds as $key => $feed ) {
			$this->feed_card( $key, $feed );
		}
		echo '</div>';

		echo '<div class="sar-columns">';
		$this->cron_box();
		$this->about_box();
		echo '</div>';
	}

	/**
	 * First-run onboarding box.
	 *
	 * @return void
	 */
	private function onboarding() {
		$conn = $this->plugin->connections()->get( 'cafebazaar' );
		echo '<div class="sar-card sar-onboarding">';
		echo '<h2>' . esc_html__( 'Welcome to Sar-Zar', 'sar-zar' ) . '</h2>';
		echo '<p>' . esc_html__( 'Sar-Zar reads live gold, coin and currency prices from MCP servers. Two sources are ready: Cafe Bazaar MCP Hub (TGJU data, needs a free token) as the main source and Arzbin (no token) as the fallback.', 'sar-zar' ) . '</p>';
		echo '<p>' . esc_html__( 'Nothing is sent to any server until you start fetching.', 'sar-zar' ) . '</p>';
		$this->form_open( 'sar_zar_quick_start' );
		echo '<p><label for="sar-quick-token"><strong>' . esc_html__( 'Cafe Bazaar MCP Hub token (optional)', 'sar-zar' ) . '</strong></label><br />';
		$placeholder = $conn ? $this->plugin->connections()->masked_secret( $conn ) : '';
		echo '<input type="password" class="regular-text" id="sar-quick-token" name="token" autocomplete="off" spellcheck="false" placeholder="' . esc_attr( $placeholder ) . '" aria-describedby="sar-quick-token-help" /></p>';
		echo '<p class="description" id="sar-quick-token-help">' . esc_html__( 'Get a token from mcp.cafebazaar.ir. Leave empty to start with Arzbin only; you can add the token later.', 'sar-zar' ) . ' <a href="https://mcp.cafebazaar.ir/servers/tgju" target="_blank" rel="noopener">' . esc_html__( 'Get a token', 'sar-zar' ) . '</a></p>';
		echo '<p><button type="submit" class="button button-primary button-hero">' . esc_html__( 'Start fetching prices', 'sar-zar' ) . '</button></p>';
		echo '</form></div>';
	}

	/**
	 * One feed card.
	 *
	 * @param string              $key  Feed key.
	 * @param array<string,mixed> $feed Feed.
	 * @return void
	 */
	private function feed_card( $key, array $feed ) {
		$state   = $this->plugin->store()->state( $key );
		$reading = $this->plugin->store()->reading( $key );
		$label   = $this->plugin->feeds()->label( $key );

		if ( empty( $feed['enabled'] ) ) {
			$chip = $this->chip( 'off', __( 'Disabled', 'sar-zar' ) );
		} elseif ( ! empty( $feed['manual_override'] ) ) {
			$chip = $this->chip( 'manual', __( 'Manual', 'sar-zar' ) );
		} elseif ( null === $state['value'] ) {
			$chip = empty( $state['errors'] ) ? $this->chip( 'off', __( 'Waiting', 'sar-zar' ) ) : $this->chip( 'error', __( 'Error', 'sar-zar' ) );
		} elseif ( ! empty( $state['stale'] ) ) {
			$chip = $this->chip( 'warn', __( 'Delayed', 'sar-zar' ) );
		} else {
			$chip = $this->chip( 'ok', __( 'Live', 'sar-zar' ) );
		}

		echo '<section class="sar-card sar-feed-card" data-sar-feed-card="' . esc_attr( $key ) . '" aria-labelledby="sar-card-' . esc_attr( $key ) . '">';
		echo '<header><h3 id="sar-card-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</h3>' . $chip . '</header>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- chip() escapes.
		echo '<p class="sar-card-value">' . ( $reading ? esc_html(
			Sar_Format::price(
				$reading['value'],
				array(
					'label'    => true,
					'unit'     => 'number' === $feed['kind'] ? 'none' : '',
					'decimals' => (int) $feed['decimals'],
				)
			)
		) : '—' ) . '</p>';
		if ( $reading ) {
			$change = Sar_Render::change(
				array(
					'feed' => $key,
					'live' => '0',
					'show' => 'both',
				)
			);
			echo '<p class="sar-card-change">' . $change . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sar_Render escapes.
		}
		echo '<dl class="sar-meta">';
		$source = (string) $state['source'];
		if ( '' !== $source ) {
			$conn = $this->plugin->connections()->get( $source );
			echo '<dt>' . esc_html__( 'Source', 'sar-zar' ) . '</dt><dd>' . esc_html( 'manual' === $source ? __( 'Manual value', 'sar-zar' ) : ( $conn ? $conn['name'] : $source ) ) . ( $state['source_index'] > 0 ? ' ' . $this->chip( 'warn', __( 'fallback', 'sar-zar' ) ) : '' ) . '</dd>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- chip() escapes.
		}
		if ( ! empty( $state['updated_at'] ) ) {
			echo '<dt>' . esc_html__( 'Market time', 'sar-zar' ) . '</dt><dd>' . esc_html( Sar_Format::date( (int) $state['updated_at'], 'datetime' ) ) . '</dd>';
		}
		if ( ! empty( $state['fetched_at'] ) ) {
			echo '<dt>' . esc_html__( 'Fetched', 'sar-zar' ) . '</dt><dd>' . esc_html( Sar_Format::date( (int) $state['fetched_at'], 'relative' ) ) . '</dd>';
		}
		echo '<dt>' . esc_html__( 'Interval', 'sar-zar' ) . '</dt><dd>' . esc_html( Sar_Format::duration( (int) $feed['interval'] ) ) . '</dd>';
		echo '</dl>';
		if ( ! empty( $state['errors'] ) ) {
			echo '<details class="sar-errors"><summary>' . esc_html__( 'Last errors', 'sar-zar' ) . '</summary><ul>';
			foreach ( (array) $state['errors'] as $error ) {
				echo '<li>' . esc_html( (string) $error ) . '</li>';
			}
			echo '</ul></details>';
		}
		$points = Sar_Store::downsample( $this->plugin->store()->history( $key, 1 ), 60 );
		if ( count( $points ) >= 2 ) {
			echo '<div class="sar-sparkline">' . Sar_Render::svg_chart( $points, $label, 48 ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sar_Render escapes.
		}
		echo '<p class="sar-card-actions"><button type="button" class="button button-small" data-sar-refresh="' . esc_attr( $key ) . '">' . esc_html__( 'Refresh', 'sar-zar' ) . '</button> <a class="button button-small" href="' . esc_url(
			Sar_Admin::url(
				'feeds',
				array(
					'action' => 'edit',
					'feed'   => $key,
				)
			)
		) . '">' . esc_html__( 'Edit', 'sar-zar' ) . '</a></p>';
		echo '</section>';
	}

	/**
	 * Cron info box.
	 *
	 * @return void
	 */
	private function cron_box() {
		$next = wp_next_scheduled( Sar_Cron::TICK );
		$last = (int) get_option( 'sar_zar_last_tick', 0 );
		echo '<section class="sar-card sar-cron"><h2>' . esc_html__( 'Scheduling', 'sar-zar' ) . '</h2>';
		echo '<p>' . esc_html(
			sprintf(
				/* translators: %s: duration, e.g. "60 seconds". */
				__( 'Prices are checked every %s (the shortest feed interval).', 'sar-zar' ),
				Sar_Format::duration( Sar_Cron::interval() )
			)
		) . '</p>';
		echo '<ul>';
		echo '<li>' . esc_html__( 'Next run:', 'sar-zar' ) . ' ' . esc_html( $next ? Sar_Format::date( (int) $next, 'datetime' ) : __( 'not scheduled', 'sar-zar' ) ) . '</li>';
		echo '<li>' . esc_html__( 'Last run:', 'sar-zar' ) . ' ' . esc_html( $last ? Sar_Format::date( $last, 'relative' ) : __( 'never', 'sar-zar' ) ) . '</li>';
		if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
			echo '<li>' . $this->chip( 'warn', __( 'WP-Cron is disabled; a real cron job is required.', 'sar-zar' ) ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- chip() escapes.
		}
		echo '</ul>';
		echo '<p>' . esc_html__( 'WP-Cron only runs when the site has visitors. For exact intervals, add a real cron job that runs every minute:', 'sar-zar' ) . '</p>';
		echo '<pre class="sar-code" dir="ltr">* * * * * wp cron event run --due-now --path=' . esc_html( untrailingslashit( ABSPATH ) ) . "\n"
			. '* * * * * curl -s ' . esc_html( site_url( 'wp-cron.php?doing_wp_cron' ) ) . ' &gt; /dev/null</pre>';
		echo '<p class="description">' . esc_html__( 'With a real cron job you can add define( \'DISABLE_WP_CRON\', true ); to wp-config.php and turn off on-demand refresh on the Prices tab.', 'sar-zar' ) . '</p>';
		if ( Sar_Snapshot::has_failed() ) {
			echo '<p>' . $this->chip( 'warn', __( 'The static price file cannot be written; live prices use the REST API (slower). Make wp-content/uploads writable.', 'sar-zar' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- chip() escapes.
		} elseif ( Sar_Snapshot::url() ) {
			echo '<p class="description">' . esc_html__( 'Live prices are served from:', 'sar-zar' ) . ' <code dir="ltr">' . esc_html( Sar_Snapshot::url() ) . '</code></p>';
		}
		echo '</section>';
	}

	/**
	 * About box.
	 *
	 * @return void
	 */
	private function about_box() {
		echo '<section class="sar-card sar-about"><h2>' . esc_html__( 'About', 'sar-zar' ) . '</h2>';
		/* translators: %s: plugin version. */
		echo '<p>' . esc_html( sprintf( __( 'Sar-Zar version %s', 'sar-zar' ), SAR_ZAR_VERSION ) ) . '</p>';
		echo '<p>' . esc_html__( 'Built by sardinaweb.', 'sar-zar' ) . ' <a href="https://sardinaweb.com/" target="_blank" rel="noopener">sardinaweb.com</a></p>';
		echo '<p>' . esc_html__( 'Free and open source (GPL-2.0-or-later). Sar-Zar is not affiliated with Cafe Bazaar, mcpfarsi.ir, Arzbin, iran-mcp or TGJU.', 'sar-zar' ) . '</p>';
		echo '<p><a href="https://github.com/amirmohagheghiyan/sar-zar" target="_blank" rel="noopener">' . esc_html__( 'Source code and issues on GitHub', 'sar-zar' ) . '</a></p>';
		echo '</section>';
	}

	// -------------------------------------------------------------------------
	// Connections.
	// -------------------------------------------------------------------------

	/**
	 * Connections tab.
	 *
	 * @return void
	 */
	public function tab_connections() {
		$action = $this->query( 'action' );
		if ( 'edit' === $action ) {
			$this->connection_form();
			return;
		}

		$conns = $this->plugin->connections();
		echo '<p>' . esc_html__( 'A connection is an MCP server that Sar-Zar can call. Add as many as you like and use them as primary or fallback sources of your price feeds.', 'sar-zar' ) . '</p>';

		echo '<h2>' . esc_html__( 'Add a connection', 'sar-zar' ) . '</h2><div class="sar-presets">';
		foreach ( Sar_Connections::presets() as $key => $preset ) {
			echo '<div class="sar-card sar-preset"><h3>' . esc_html( $preset['name'] ) . '</h3><p>' . esc_html( $preset['help'] ) . '</p>';
			if ( 'cafebazaar' === $key ) {
				echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="sar-hub-form">';
				echo '<input type="hidden" name="page" value="sar-zar" /><input type="hidden" name="tab" value="connections" /><input type="hidden" name="action" value="edit" /><input type="hidden" name="preset" value="cafebazaar" />';
				echo '<label for="sar-hub-id">' . esc_html__( 'Hub server id', 'sar-zar' ) . '</label> <input type="text" id="sar-hub-id" name="server" value="tgju" class="small-text" dir="ltr" /> ';
				echo '<button type="submit" class="button button-primary">' . esc_html__( 'Add', 'sar-zar' ) . '</button></form>';
			} else {
				echo '<p><a class="button' . ( 'custom' === $key ? '' : ' button-primary' ) . '" href="' . esc_url(
					Sar_Admin::url(
						'connections',
						array(
							'action' => 'edit',
							'preset' => $key,
						)
					)
				) . '">' . esc_html__( 'Add', 'sar-zar' ) . '</a></p>';
			}
			if ( '' !== $preset['link'] ) {
				echo '<p><a href="' . esc_url( $preset['link'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Website', 'sar-zar' ) . '</a></p>';
			}
			echo '</div>';
		}
		echo '</div>';

		echo '<h2>' . esc_html__( 'Your connections', 'sar-zar' ) . '</h2>';
		$all = $conns->all();
		if ( empty( $all ) ) {
			echo '<p>' . esc_html__( 'No connection yet.', 'sar-zar' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped sar-connections"><thead><tr><th scope="col">' . esc_html__( 'Name', 'sar-zar' ) . '</th><th scope="col">' . esc_html__( 'Endpoint', 'sar-zar' ) . '</th><th scope="col">' . esc_html__( 'Authentication', 'sar-zar' ) . '</th><th scope="col">' . esc_html__( 'Status', 'sar-zar' ) . '</th><th scope="col">' . esc_html__( 'Actions', 'sar-zar' ) . '</th></tr></thead><tbody>';
		$auth_labels = $this->auth_labels();
		foreach ( $all as $id => $conn ) {
			$status  = $conns->status( $id );
			$backoff = $conns->backoff_remaining( $id );
			if ( empty( $conn['enabled'] ) ) {
				$chip = $this->chip( 'off', __( 'Disabled', 'sar-zar' ) );
			} elseif ( $backoff > 0 ) {
				/* translators: %s: remaining time. */
				$chip = $this->chip( 'warn', sprintf( __( 'Quota – retry in %s', 'sar-zar' ), Sar_Format::duration( $backoff ) ) );
			} elseif ( 'none' !== $conn['auth_type'] && ! $conns->has_secret( $conn ) ) {
				$chip = $this->chip( 'warn', __( 'Token needed', 'sar-zar' ) );
			} elseif ( empty( $status ) ) {
				$chip = $this->chip( 'off', __( 'Not tested', 'sar-zar' ) );
			} elseif ( ! empty( $status['ok'] ) ) {
				$chip = $this->chip( 'ok', __( 'OK', 'sar-zar' ) );
			} else {
				$chip = $this->chip( 'error', __( 'Error', 'sar-zar' ) );
			}
			echo '<tr id="sar-conn-' . esc_attr( $id ) . '"><td><strong>' . esc_html( $conn['name'] ) . '</strong><br /><code>' . esc_html( $id ) . '</code></td>';
			echo '<td><code dir="ltr">' . esc_html( $conn['url'] ) . '</code></td>';
			echo '<td>' . esc_html( $auth_labels[ $conn['auth_type'] ] ) . ( $conns->has_secret( $conn ) ? '<br /><code dir="ltr">' . esc_html( $conns->masked_secret( $conn ) ) . '</code>' : '' ) . '</td>';
			echo '<td>' . $chip; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- chip() escapes.
			if ( ! empty( $status['error'] ) && empty( $status['ok'] ) ) {
				echo '<br /><small>' . esc_html( (string) $status['error'] ) . '</small>';
				$help = Sar_Mcp_Exception::AUTH === $status['kind'] ? $conns->auth_help_url( $id ) : '';
				if ( '' !== $help ) {
					echo '<br /><a href="' . esc_url( $help ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open the mcpfarsi.ir dashboard', 'sar-zar' ) . '</a>';
				}
			}
			if ( ! empty( $status['time'] ) ) {
				echo '<br /><small>' . esc_html( Sar_Format::date( (int) $status['time'], 'relative' ) ) . '</small>';
			}
			echo '</td><td class="sar-actions">';
			echo '<a class="button button-small" href="' . esc_url(
				Sar_Admin::url(
					'connections',
					array(
						'action' => 'edit',
						'id'     => $id,
					)
				)
			) . '">' . esc_html__( 'Edit', 'sar-zar' ) . '</a> ';
			echo '<button type="button" class="button button-small" data-sar-test="' . esc_attr( $id ) . '">' . esc_html__( 'Test connection', 'sar-zar' ) . '</button> ';
			echo '<button type="button" class="button button-small" data-sar-tools="' . esc_attr( $id ) . '" aria-expanded="false" aria-controls="sar-explorer-' . esc_attr( $id ) . '">' . esc_html__( 'Browse tools', 'sar-zar' ) . '</button> ';
			$this->form_open( 'sar_zar_toggle_connection', 'class="sar-inline-form"' );
			echo '<input type="hidden" name="id" value="' . esc_attr( $id ) . '" /><input type="hidden" name="enabled" value="' . ( empty( $conn['enabled'] ) ? '1' : '0' ) . '" />';
			echo '<button type="submit" class="button button-small">' . esc_html( empty( $conn['enabled'] ) ? __( 'Enable', 'sar-zar' ) : __( 'Disable', 'sar-zar' ) ) . '</button></form> ';
			$this->form_open( 'sar_zar_delete_connection', 'class="sar-inline-form" data-sar-confirm="' . esc_attr__( 'Delete this connection? Feeds that use it will skip to their next source.', 'sar-zar' ) . '"' );
			echo '<input type="hidden" name="id" value="' . esc_attr( $id ) . '" /><button type="submit" class="button button-small button-link-delete">' . esc_html__( 'Delete', 'sar-zar' ) . '</button></form>';
			echo '</td></tr>';
			echo '<tr class="sar-explorer-row" hidden><td colspan="5"><div class="sar-explorer" id="sar-explorer-' . esc_attr( $id ) . '" data-sar-explorer="' . esc_attr( $id ) . '" role="region" aria-live="polite" aria-label="' . esc_attr__( 'Tool explorer', 'sar-zar' ) . '"></div></td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Auth type labels.
	 *
	 * @return array<string,string>
	 */
	private function auth_labels() {
		return array(
			'none'   => __( 'None', 'sar-zar' ),
			'bearer' => __( 'Bearer token', 'sar-zar' ),
			'header' => __( 'Custom header', 'sar-zar' ),
		);
	}

	/**
	 * Connection edit form.
	 *
	 * @return void
	 */
	private function connection_form() {
		$conns   = $this->plugin->connections();
		$id      = sanitize_key( $this->query( 'id' ) );
		$conn    = '' !== $id ? $conns->get( $id ) : null;
		$preset  = sanitize_key( $this->query( 'preset' ) );
		$presets = Sar_Connections::presets();
		$is_new  = null === $conn;

		if ( $is_new ) {
			$p      = isset( $presets[ $preset ] ) ? $presets[ $preset ] : $presets['custom'];
			$server = sanitize_key( $this->query( 'server' ) );
			$url    = $p['url'];
			$name   = $p['name'];
			if ( 'cafebazaar' === $preset && '' !== $server && 'tgju' !== $server ) {
				$url = str_replace( '{id}', rawurlencode( $server ), $p['url_template'] );
				/* translators: %s: Cafe Bazaar MCP Hub server id. */
				$name = sprintf( __( 'Cafe Bazaar MCP Hub – %s', 'sar-zar' ), $server );
			}
			$conn = array(
				'id'          => '',
				'name'        => $name,
				'preset'      => isset( $presets[ $preset ] ) ? $preset : 'custom',
				'url'         => $url,
				'auth_type'   => $p['auth_type'],
				'secret'      => '',
				'header_name' => '',
				'headers_enc' => '',
				'timeout'     => $p['timeout'],
				'batch_limit' => 25,
				'enabled'     => 1,
				'notes'       => '',
			);
		}

		echo '<h2>' . esc_html( $is_new ? __( 'Add connection', 'sar-zar' ) : __( 'Edit connection', 'sar-zar' ) ) . '</h2>';
		echo '<p><a href="' . esc_url( Sar_Admin::url( 'connections' ) ) . '">&larr; ' . esc_html__( 'Back to connections', 'sar-zar' ) . '</a></p>';
		if ( isset( $presets[ $conn['preset'] ] ) && '' !== $presets[ $conn['preset'] ]['help'] ) {
			echo '<p class="description">' . esc_html( $presets[ $conn['preset'] ]['help'] ) . '</p>';
		}
		$this->form_open( 'sar_zar_save_connection', 'class="sar-form" autocomplete="off"' );
		echo '<input type="hidden" name="connection[id]" value="' . esc_attr( $is_new ? ( 'custom' === $conn['preset'] ? '' : $conn['preset'] . ( isset( $server ) && '' !== $server && 'tgju' !== $server ? '-' . $server : '' ) ) : $conn['id'] ) . '" />';
		echo '<input type="hidden" name="connection[preset]" value="' . esc_attr( $conn['preset'] ) . '" />';
		echo '<table class="form-table" role="presentation"><tbody>';
		$this->row( 'sar-c-name', __( 'Name', 'sar-zar' ), $this->input( 'sar-c-name', 'connection[name]', $conn['name'], 'text', 'class="regular-text" required' ) );
		$this->row( 'sar-c-url', __( 'Endpoint URL', 'sar-zar' ), $this->input( 'sar-c-url', 'connection[url]', $conn['url'], 'url', 'class="large-text code" dir="ltr" required placeholder="https://example.com/mcp"' ), __( 'Streamable HTTP endpoint of the MCP server. stdio servers are not supported by WordPress; run them behind an HTTP bridge.', 'sar-zar' ) );
		$this->row( 'sar-c-auth', __( 'Authentication', 'sar-zar' ), $this->select( 'sar-c-auth', 'connection[auth_type]', $this->auth_labels(), $conn['auth_type'] ) );
		$masked = $conns->masked_secret( $conn );
		$secret = '<input type="password" id="sar-c-secret" name="connection[secret]" class="regular-text code" dir="ltr" autocomplete="new-password" spellcheck="false" placeholder="' . esc_attr( '' !== $masked ? $masked : __( 'Paste the token here', 'sar-zar' ) ) . '"' . ( $is_new && 'none' !== $conn['auth_type'] ? ' autofocus' : '' ) . ' />';
		if ( '' !== $masked ) {
			$secret .= '<br />' . $this->checkbox( 'sar-c-clear', 'connection[clear_secret]', false, __( 'Remove the stored token', 'sar-zar' ) );
		}
		$this->row( 'sar-c-secret', __( 'Token / API key', 'sar-zar' ), $secret, __( 'Stored encrypted. It is never shown again or sent to the browser. Leave empty to keep the current token.', 'sar-zar' ) );
		$this->row( 'sar-c-header', __( 'Header name', 'sar-zar' ), $this->input( 'sar-c-header', 'connection[header_name]', $conn['header_name'], 'text', 'class="regular-text code" dir="ltr" placeholder="X-API-Key"' ), __( 'Only for the custom header authentication type.', 'sar-zar' ) );
		$names = $conns->extra_header_names( $conn );
		$this->row(
			'sar-c-headers',
			__( 'Extra headers', 'sar-zar' ),
			'<textarea id="sar-c-headers" name="connection[extra_headers]" rows="3" class="large-text code" dir="ltr" placeholder="' . esc_attr( empty( $names ) ? 'X-Client: my-site' : implode( ', ', $names ) . ' (' . __( 'saved', 'sar-zar' ) . ')' ) . '"></textarea>'
			. ( empty( $names ) ? '' : '<br />' . $this->checkbox( 'sar-c-clear-h', 'connection[clear_headers]', false, __( 'Remove the stored extra headers', 'sar-zar' ) ) ),
			__( 'One "Name: value" per line. Stored encrypted; leave empty to keep the saved headers.', 'sar-zar' )
		);
		$this->row( 'sar-c-timeout', __( 'Timeout (seconds)', 'sar-zar' ), $this->input( 'sar-c-timeout', 'connection[timeout]', $conn['timeout'], 'number', 'min="2" max="60" class="small-text"' ) );
		$this->row( 'sar-c-batch', __( 'Max items per batch call', 'sar-zar' ), $this->input( 'sar-c-batch', 'connection[batch_limit]', $conn['batch_limit'], 'number', 'min="1" max="100" class="small-text"' ), __( 'Feeds that call the same tool are grouped into one call (for example 25 symbols for get_quotes).', 'sar-zar' ) );
		$this->row( 'sar-c-enabled', __( 'Enabled', 'sar-zar' ), $this->checkbox( 'sar-c-enabled', 'connection[enabled]', ! empty( $conn['enabled'] ), __( 'Use this connection', 'sar-zar' ) ) );
		$this->row( 'sar-c-notes', __( 'Notes', 'sar-zar' ), '<textarea id="sar-c-notes" name="connection[notes]" rows="2" class="large-text">' . esc_textarea( $conn['notes'] ) . '</textarea>' );
		echo '</tbody></table>';
		submit_button( __( 'Save connection', 'sar-zar' ) );
		echo '</form>';
	}

	// -------------------------------------------------------------------------
	// Feeds.
	// -------------------------------------------------------------------------

	/**
	 * Feeds tab.
	 *
	 * @return void
	 */
	public function tab_feeds() {
		if ( 'edit' === $this->query( 'action' ) ) {
			$this->feed_form();
			return;
		}
		$feeds = $this->plugin->feeds();
		echo '<p>' . esc_html__( 'A price feed is a named value used on your site (for example gold18). Each feed has an ordered list of sources: if the first one fails, is stale or looks wrong, the next one is used.', 'sar-zar' ) . '</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( Sar_Admin::url( 'feeds', array( 'action' => 'edit' ) ) ) . '">' . esc_html__( 'Add price feed', 'sar-zar' ) . '</a></p>';

		echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Feed', 'sar-zar' ) . '</th><th scope="col">' . esc_html__( 'Key', 'sar-zar' ) . '</th><th scope="col">' . esc_html__( 'Current value', 'sar-zar' ) . '</th><th scope="col">' . esc_html__( 'Sources', 'sar-zar' ) . '</th><th scope="col">' . esc_html__( 'Interval', 'sar-zar' ) . '</th><th scope="col">' . esc_html__( 'Actions', 'sar-zar' ) . '</th></tr></thead><tbody>';
		foreach ( $feeds->all() as $key => $feed ) {
			$reading = $this->plugin->store()->reading( $key );
			$names   = array();
			foreach ( $feed['sources'] as $source ) {
				if ( 'manual' === $source['type'] ) {
					$names[] = __( 'Manual value', 'sar-zar' );
				} else {
					$conn    = $this->plugin->connections()->get( $source['connection'] );
					$names[] = ( $conn ? $conn['name'] : $source['connection'] ) . ' → ' . $source['tool'];
				}
			}
			echo '<tr><td><strong>' . esc_html( $feeds->label( $key ) ) . '</strong>' . ( empty( $feed['enabled'] ) ? ' ' . $this->chip( 'off', __( 'Disabled', 'sar-zar' ) ) : '' ) . ( ! empty( $feed['manual_override'] ) ? ' ' . $this->chip( 'manual', __( 'Manual', 'sar-zar' ) ) : '' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- chip() escapes.
			echo '<td><code>' . esc_html( $key ) . '</code></td>';
			echo '<td>' . ( $reading ? esc_html(
				Sar_Format::price(
					$reading['value'],
					array(
						'label'    => 'number' !== $feed['kind'],
						'unit'     => 'number' === $feed['kind'] ? 'none' : '',
						'decimals' => (int) $feed['decimals'],
					)
				)
			) : '—' ) . '</td>';
			echo '<td><ol class="sar-source-list">';
			foreach ( $names as $name ) {
				echo '<li>' . esc_html( $name ) . '</li>';
			}
			echo '</ol></td><td>' . esc_html( Sar_Format::duration( (int) $feed['interval'] ) ) . '</td>';
			echo '<td class="sar-actions"><a class="button button-small" href="' . esc_url(
				Sar_Admin::url(
					'feeds',
					array(
						'action' => 'edit',
						'feed'   => $key,
					)
				)
			) . '">' . esc_html__( 'Edit', 'sar-zar' ) . '</a> ';
			$this->form_open( 'sar_zar_delete_feed', 'class="sar-inline-form" data-sar-confirm="' . esc_attr__( 'Delete this price feed? Shortcodes that use it will show a dash.', 'sar-zar' ) . '"' );
			echo '<input type="hidden" name="feed" value="' . esc_attr( $key ) . '" /><button type="submit" class="button button-small button-link-delete">' . esc_html__( 'Delete', 'sar-zar' ) . '</button></form></td></tr>';
		}
		echo '</tbody></table>';

		$this->form_open( 'sar_zar_reset_feeds', 'class="sar-inline-form" data-sar-confirm="' . esc_attr__( 'Restore the six default feeds? Your custom feeds are kept, but changes to default feeds are lost.', 'sar-zar' ) . '"' );
		echo '<p><button type="submit" class="button">' . esc_html__( 'Restore default feeds', 'sar-zar' ) . '</button></p></form>';

		$this->fetch_settings_form();
	}

	/**
	 * Fetching/freshness settings.
	 *
	 * @return void
	 */
	private function fetch_settings_form() {
		$s = Sar_Settings::all();
		echo '<h2>' . esc_html__( 'Fetching and freshness', 'sar-zar' ) . '</h2>';
		$this->form_open( 'sar_zar_save_settings', 'class="sar-form"' );
		echo '<input type="hidden" name="section" value="fetching" /><table class="form-table" role="presentation"><tbody>';
		$this->row( 'sar-s-maxage', __( 'Maximum age (seconds)', 'sar-zar' ), $this->input( 'sar-s-maxage', 'settings[max_age]', $s['max_age'], 'number', 'min="60" class="small-text"' ), __( 'A source whose market time is older than this is skipped (default 1800 = 30 minutes).', 'sar-zar' ) );
		$this->row( 'sar-s-wmaxage', __( 'Maximum age on market holidays (seconds)', 'sar-zar' ), $this->input( 'sar-s-wmaxage', 'settings[weekend_max_age]', $s['weekend_max_age'], 'number', 'min="60" class="small-text"' ), __( 'Iranian markets close on Fridays and holidays, so older prices are accepted then (default 259200 = 3 days).', 'sar-zar' ) );
		$days = array(
			6 => __( 'Saturday', 'sar-zar' ),
			0 => __( 'Sunday', 'sar-zar' ),
			1 => __( 'Monday', 'sar-zar' ),
			2 => __( 'Tuesday', 'sar-zar' ),
			3 => __( 'Wednesday', 'sar-zar' ),
			4 => __( 'Thursday', 'sar-zar' ),
			5 => __( 'Friday', 'sar-zar' ),
		);
		$html = '<fieldset id="sar-s-wdays"><legend class="screen-reader-text">' . esc_html__( 'Market closed days', 'sar-zar' ) . '</legend>';
		foreach ( $days as $num => $label ) {
			$html .= '<label for="sar-s-wd-' . (int) $num . '"><input type="checkbox" id="sar-s-wd-' . (int) $num . '" name="settings[weekend_days][]" value="' . (int) $num . '"' . checked( in_array( $num, array_map( 'intval', (array) $s['weekend_days'] ), true ), true, false ) . ' /> ' . esc_html( $label ) . '</label> ';
		}
		$this->row( 'sar-s-wdays', __( 'Market closed days', 'sar-zar' ), $html . '</fieldset>' );
		$this->row( 'sar-s-holidays', __( 'Holidays', 'sar-zar' ), '<textarea id="sar-s-holidays" name="settings[holidays]" rows="3" class="regular-text code" dir="ltr" placeholder="1405/01/01">' . esc_textarea( $s['holidays'] ) . '</textarea>', __( 'One date per line, Jalali (1405/01/13) or Gregorian (2026-04-02).', 'sar-zar' ) );
		$this->row( 'sar-s-sanity', __( 'Sanity check (%)', 'sar-zar' ), $this->input( 'sar-s-sanity', 'settings[sanity_pct]', $s['sanity_pct'], 'number', 'min="0" max="100" class="small-text"' ), __( 'A new value that differs more than this from the last good value is accepted only when it is confirmed twice in a row. 0 disables the check.', 'sar-zar' ) );
		$this->row( 'sar-s-notice', __( 'Warn after (seconds)', 'sar-zar' ), $this->input( 'sar-s-notice', 'settings[stale_notice_after]', $s['stale_notice_after'], 'number', 'min="60" class="small-text"' ), __( 'Show an admin notice and a Site Health warning when a feed has failed for this long.', 'sar-zar' ) );
		$this->row( 'sar-s-retention', __( 'Keep history (days)', 'sar-zar' ), $this->input( 'sar-s-retention', 'settings[retention_days]', $s['retention_days'], 'number', 'min="1" class="small-text"' ) );
		$this->row( 'sar-s-ondemand', __( 'On-demand refresh', 'sar-zar' ), $this->checkbox( 'sar-s-ondemand', 'settings[ondemand_refresh]', ! empty( $s['ondemand_refresh'] ), __( 'When a visitor sees an outdated price, start a background refresh (one request at a time)', 'sar-zar' ) ) );
		echo '</tbody></table>';
		submit_button( __( 'Save settings', 'sar-zar' ) );
		echo '</form>';
	}

	/**
	 * Feed edit form.
	 *
	 * @return void
	 */
	private function feed_form() {
		$key  = sanitize_key( $this->query( 'feed' ) );
		$feed = '' !== $key ? $this->plugin->feeds()->get( $key ) : null;
		$new  = null === $feed;
		if ( $new ) {
			$feed = Sar_Feeds::normalize(
				array(
					'key'     => '',
					'sources' => array(
						array(
							'type'       => 'mcp',
							'connection' => 'cafebazaar',
							'tool'       => 'get_quotes',
							'args'       => array( 'symbols' => array( 'geram18' ) ),
							'batch_arg'  => 'symbols',
							'unit'       => 'auto',
						),
					),
				)
			);
		}
		$minutes = 0 === (int) $feed['interval'] % 60 && (int) $feed['interval'] >= 120;

		echo '<h2>' . esc_html( $new ? __( 'Add price feed', 'sar-zar' ) : __( 'Edit price feed', 'sar-zar' ) ) . '</h2>';
		echo '<p><a href="' . esc_url( Sar_Admin::url( 'feeds' ) ) . '">&larr; ' . esc_html__( 'Back to price feeds', 'sar-zar' ) . '</a></p>';
		$this->form_open( 'sar_zar_save_feed', 'class="sar-form sar-feed-form" data-sar-feed-form="' . esc_attr( $feed['key'] ) . '"' );
		echo '<input type="hidden" name="original_key" value="' . esc_attr( $feed['key'] ) . '" />';
		echo '<table class="form-table" role="presentation"><tbody>';
		$this->row( 'sar-f-key', __( 'Key', 'sar-zar' ), $this->input( 'sar-f-key', 'feed[key]', $feed['key'], 'text', 'class="regular-text code" dir="ltr" required pattern="[a-z0-9_\-]+"' ), __( 'Used in shortcodes, e.g. [sar_zar_price feed="gold18"]. Lowercase letters, numbers, - and _.', 'sar-zar' ) );
		$defaults = Sar_Feeds::default_labels();
		$this->row( 'sar-f-label', __( 'Label', 'sar-zar' ), $this->input( 'sar-f-label', 'feed[label]', $feed['label'], 'text', 'class="regular-text" placeholder="' . esc_attr( isset( $defaults[ $feed['key'] ] ) ? $defaults[ $feed['key'] ] : '' ) . '"' ) );
		$this->row( 'sar-f-enabled', __( 'Enabled', 'sar-zar' ), $this->checkbox( 'sar-f-enabled', 'feed[enabled]', ! empty( $feed['enabled'] ), __( 'Fetch and show this feed', 'sar-zar' ) ) );
		$this->row(
			'sar-f-interval',
			__( 'Update interval', 'sar-zar' ),
			$this->input( 'sar-f-interval', 'feed[interval]', $minutes ? (int) $feed['interval'] / 60 : $feed['interval'], 'number', 'min="1" step="any" class="small-text"' ) . ' '
				. $this->select(
					'sar-f-interval-unit',
					'feed[interval_unit]',
					array(
						'seconds' => __( 'seconds', 'sar-zar' ),
						'minutes' => __( 'minutes', 'sar-zar' ),
					),
					$minutes ? 'minutes' : 'seconds'
				),
			__( 'Minimum 30 seconds. Use long intervals for limited free tiers.', 'sar-zar' )
		);
		$this->row(
			'sar-f-kind',
			__( 'Value type', 'sar-zar' ),
			$this->select(
				'sar-f-kind',
				'feed[kind]',
				array(
					'currency' => __( 'Price in Toman', 'sar-zar' ),
					'number'   => __( 'Plain number (e.g. ounce in USD)', 'sar-zar' ),
				),
				$feed['kind']
			)
		);
		$this->row( 'sar-f-decimals', __( 'Decimals', 'sar-zar' ), $this->input( 'sar-f-decimals', 'feed[decimals]', $feed['decimals'], 'number', 'min="0" max="6" class="small-text"' ) );
		$this->row(
			'sar-f-override',
			__( 'Manual override', 'sar-zar' ),
			$this->checkbox( 'sar-f-override', 'feed[manual_override]', ! empty( $feed['manual_override'] ), __( 'Ignore all sources and use this value', 'sar-zar' ) ) . '<br />'
				. $this->input( 'sar-f-manual', 'feed[manual_value]', $feed['manual_value'], 'text', 'class="regular-text" inputmode="decimal" dir="ltr" aria-label="' . esc_attr__( 'Manual value', 'sar-zar' ) . '"' ),
			__( 'Value in Toman (Persian digits and separators are accepted).', 'sar-zar' )
		);
		echo '</tbody></table>';

		echo '<h3>' . esc_html__( 'Sources (in order)', 'sar-zar' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'The first source that returns a fresh, valid value wins. Drag order with the arrow buttons.', 'sar-zar' ) . '</p>';
		echo '<div class="sar-sources" data-sar-sources="">';
		foreach ( $feed['sources'] as $i => $source ) {
			$this->source_fields( (string) $i, $source );
		}
		echo '</div>';
		echo '<template id="sar-source-template">';
		$this->source_fields( '__INDEX__', Sar_Feeds::normalize_source( array() ) );
		echo '</template>';
		echo '<template id="sar-manual-template">';
		$this->source_fields( '__INDEX__', Sar_Feeds::normalize_source( array( 'type' => 'manual' ) ) );
		echo '</template>';
		echo '<p><button type="button" class="button" data-sar-add-source="mcp">' . esc_html__( 'Add MCP source', 'sar-zar' ) . '</button> <button type="button" class="button" data-sar-add-source="manual">' . esc_html__( 'Add manual source', 'sar-zar' ) . '</button></p>';
		submit_button( __( 'Save price feed', 'sar-zar' ) );
		echo '</form>';

		$this->symbol_search();
	}

	/**
	 * One source block.
	 *
	 * @param string              $i      Index.
	 * @param array<string,mixed> $source Source.
	 * @return void
	 */
	private function source_fields( $i, array $source ) {
		$base  = 'feed[sources][' . $i . ']';
		$id    = 'sar-src-' . $i;
		$conns = array( '' => __( '— Select —', 'sar-zar' ) );
		foreach ( $this->plugin->connections()->all() as $cid => $conn ) {
			$conns[ $cid ] = $conn['name'] . ( empty( $conn['enabled'] ) ? ' (' . __( 'disabled', 'sar-zar' ) . ')' : '' );
		}
		$manual = 'manual' === $source['type'];
		echo '<fieldset class="sar-source sar-card" data-sar-source="" data-type="' . esc_attr( $source['type'] ) . '">';
		echo '<legend><span class="sar-source-number"></span> ' . esc_html( $manual ? __( 'Manual source', 'sar-zar' ) : __( 'MCP source', 'sar-zar' ) ) . '</legend>';
		echo '<input type="hidden" name="' . esc_attr( $base . '[type]' ) . '" value="' . esc_attr( $source['type'] ) . '" />';
		echo '<div class="sar-source-tools">' . $this->checkbox( $id . '-enabled', $base . '[enabled]', ! empty( $source['enabled'] ), __( 'Enabled', 'sar-zar' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- checkbox() escapes.
		echo ' <button type="button" class="button button-small" data-sar-move="up" aria-label="' . esc_attr__( 'Move up', 'sar-zar' ) . '">&uarr;</button>';
		echo ' <button type="button" class="button button-small" data-sar-move="down" aria-label="' . esc_attr__( 'Move down', 'sar-zar' ) . '">&darr;</button>';
		echo ' <button type="button" class="button button-small button-link-delete" data-sar-remove="">' . esc_html__( 'Remove', 'sar-zar' ) . '</button></div>';

		if ( $manual ) {
			echo '<p><label for="' . esc_attr( $id . '-value' ) . '">' . esc_html__( 'Value (Toman)', 'sar-zar' ) . '</label><br />' . $this->input( $id . '-value', $base . '[value]', $source['value'], 'text', 'class="regular-text" inputmode="decimal" dir="ltr"' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- input() escapes.
			echo '<input type="hidden" name="' . esc_attr( $base . '[time]' ) . '" value="' . esc_attr( (string) $source['time'] ) . '" />';
			if ( ! empty( $source['time'] ) ) {
				/* translators: %s: date. */
				echo '<p class="description">' . esc_html( sprintf( __( 'Entered: %s', 'sar-zar' ), Sar_Format::date( (int) $source['time'], 'datetime' ) ) ) . '</p>';
			}
			echo '</fieldset>';
			return;
		}

		echo '<div class="sar-grid">';
		echo '<p><label for="' . esc_attr( $id . '-conn' ) . '">' . esc_html__( 'Connection', 'sar-zar' ) . '</label><br />' . $this->select( $id . '-conn', $base . '[connection]', $conns, (string) $source['connection'] ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- select() escapes.
		echo '<p><label for="' . esc_attr( $id . '-tool' ) . '">' . esc_html__( 'Tool', 'sar-zar' ) . '</label><br />' . $this->input( $id . '-tool', $base . '[tool]', $source['tool'], 'text', 'class="regular-text code" dir="ltr" list="' . esc_attr( $id . '-tools' ) . '" data-sar-tool=""' ) . '<datalist id="' . esc_attr( $id . '-tools' ) . '"></datalist></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- input() escapes.
		echo '</div>';
		echo '<p><label for="' . esc_attr( $id . '-args' ) . '">' . esc_html__( 'Arguments (JSON)', 'sar-zar' ) . '</label><br /><textarea id="' . esc_attr( $id . '-args' ) . '" name="' . esc_attr( $base . '[args]' ) . '" rows="2" class="large-text code" dir="ltr" data-sar-args="">' . esc_textarea( empty( $source['args'] ) ? '{}' : (string) wp_json_encode( $source['args'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) . '</textarea></p>';
		echo '<p><label for="' . esc_attr( $id . '-batch' ) . '">' . esc_html__( 'Batch argument', 'sar-zar' ) . '</label><br />' . $this->input( $id . '-batch', $base . '[batch_arg]', $source['batch_arg'], 'text', 'class="regular-text code" dir="ltr" placeholder="symbols"' ) . '<br /><span class="description">' . esc_html__( 'Name of a list argument (like symbols). Feeds calling the same tool are merged into one call.', 'sar-zar' ) . '</span></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- input() escapes.

		$path_labels = array(
			'value'          => __( 'Value path', 'sar-zar' ),
			'high'           => __( 'High path', 'sar-zar' ),
			'low'            => __( 'Low path', 'sar-zar' ),
			'change'         => __( 'Change path', 'sar-zar' ),
			'change_percent' => __( 'Change % path', 'sar-zar' ),
			'updated_at'     => __( 'Updated-at path', 'sar-zar' ),
			'is_stale'       => __( 'Is-stale path', 'sar-zar' ),
		);
		echo '<div class="sar-paths sar-grid">';
		foreach ( $path_labels as $field => $label ) {
			echo '<p><label for="' . esc_attr( $id . '-p-' . $field ) . '">' . esc_html( $label ) . '</label><br />' . $this->input( $id . '-p-' . $field, $base . '[paths][' . $field . ']', isset( $source['paths'][ $field ] ) ? $source['paths'][ $field ] : '', 'text', 'class="regular-text code" dir="ltr" data-sar-path="' . esc_attr( $field ) . '"' . ( 'value' === $field ? ' placeholder="quotes[symbol=geram18].toman.price"' : '' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- input() escapes.
		}
		echo '</div>';
		echo '<div class="sar-grid">';
		$unit_select = $this->select(
			$id . '-unit',
			$base . '[unit]',
			array(
				'auto'  => __( 'Auto (use unit hints)', 'sar-zar' ),
				'toman' => __( 'Toman', 'sar-zar' ),
				'rial'  => __( 'Rial', 'sar-zar' ),
				'none'  => __( 'None (plain number)', 'sar-zar' ),
			),
			(string) $source['unit']
		);
		echo '<p><label for="' . esc_attr( $id . '-unit' ) . '">' . esc_html__( 'Unit of the number', 'sar-zar' ) . '</label><br />' . $unit_select . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- select() escapes.
		echo '<p><label for="' . esc_attr( $id . '-mult' ) . '">' . esc_html__( 'Multiplier', 'sar-zar' ) . '</label><br />' . $this->input( $id . '-mult', $base . '[multiplier]', (string) ( (float) $source['multiplier'] ), 'text', 'class="small-text code" dir="ltr"' ) . '<br /><span class="description">' . esc_html__( 'Optional, e.g. 1/4.608 to turn mesghal into gram.', 'sar-zar' ) . '</span></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- input() escapes.
		echo '</div>';
		echo '<p class="sar-source-buttons"><button type="button" class="button" data-sar-pick="">' . esc_html__( 'Run & pick from response', 'sar-zar' ) . '</button> <button type="button" class="button" data-sar-preview="">' . esc_html__( 'Preview mapping', 'sar-zar' ) . '</button></p>';
		echo '<div class="sar-source-result" aria-live="polite"></div>';
		echo '</fieldset>';
	}

	/**
	 * Symbol search box (calls a find/search tool).
	 *
	 * @return void
	 */
	private function symbol_search() {
		$conns = array();
		foreach ( $this->plugin->connections()->all() as $id => $conn ) {
			$conns[ $id ] = $conn['name'];
		}
		echo '<section class="sar-card sar-symbol-search" data-sar-symbol-search=""><h3>' . esc_html__( 'Search symbols', 'sar-zar' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'Find instrument codes with a search tool of a connection (for example find_instruments on Cafe Bazaar or tj_search_symbols on mcpfarsi).', 'sar-zar' ) . '</p>';
		echo '<p>' . $this->select( 'sar-ss-conn', 'sar_ss_conn', $conns, 'cafebazaar' ) . ' '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- select() escapes.
		echo '<label class="screen-reader-text" for="sar-ss-tool">' . esc_html__( 'Tool', 'sar-zar' ) . '</label><input type="text" id="sar-ss-tool" class="code" dir="ltr" value="find_instruments" /> ';
		echo '<label class="screen-reader-text" for="sar-ss-q">' . esc_html__( 'Search text', 'sar-zar' ) . '</label><input type="search" id="sar-ss-q" placeholder="' . esc_attr__( 'e.g. سکه امامی or dollar', 'sar-zar' ) . '" /> ';
		echo '<button type="button" class="button" data-sar-ss-run="">' . esc_html__( 'Search', 'sar-zar' ) . '</button></p>';
		echo '<div class="sar-ss-result" aria-live="polite"></div></section>';
		echo '<script type="application/json" id="sar-conns-json">' . wp_json_encode( array_keys( $conns ) ) . '</script>';
	}

	// -------------------------------------------------------------------------
	// WooCommerce.
	// -------------------------------------------------------------------------

	/**
	 * WooCommerce tab.
	 *
	 * @return void
	 */
	public function tab_woocommerce() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			echo '<p>' . esc_html__( 'Sorry, you are not allowed to manage WooCommerce pricing.', 'sar-zar' ) . '</p>';
			return;
		}
		if ( ! class_exists( 'WooCommerce' ) ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Install and activate WooCommerce to price products by weight and live gold rate. Everything else in Sar-Zar works without WooCommerce.', 'sar-zar' ) . '</p></div>';
			return;
		}
		Sar_Wc_Settings::render_admin( $this );
	}

	/**
	 * Public helpers for the WooCommerce settings renderer.
	 *
	 * @param string $action Action.
	 * @return void
	 */
	public function open_form( $action ) {
		$this->form_open( $action, 'class="sar-form"' );
	}

	/**
	 * Public row helper.
	 *
	 * @param string $id    Id.
	 * @param string $label Label.
	 * @param string $html  HTML.
	 * @param string $help  Help.
	 * @return void
	 */
	public function field_row( $id, $label, $html, $help = '' ) {
		$this->row( $id, $label, $html, $help );
	}

	/**
	 * Public select helper.
	 *
	 * @param string               $id      Id.
	 * @param string               $name    Name.
	 * @param array<string,string> $options Options.
	 * @param string               $value   Value.
	 * @return string
	 */
	public function field_select( $id, $name, array $options, $value ) {
		return $this->select( $id, $name, $options, $value );
	}

	/**
	 * Public input helper.
	 *
	 * @param string $id    Id.
	 * @param string $name  Name.
	 * @param mixed  $value Value.
	 * @param string $type  Type.
	 * @param string $extra Extra.
	 * @return string
	 */
	public function field_input( $id, $name, $value, $type = 'text', $extra = '' ) {
		return $this->input( $id, $name, $value, $type, $extra );
	}

	/**
	 * Public checkbox helper.
	 *
	 * @param string $id      Id.
	 * @param string $name    Name.
	 * @param bool   $checked Checked.
	 * @param string $label   Label.
	 * @return string
	 */
	public function field_checkbox( $id, $name, $checked, $label ) {
		return $this->checkbox( $id, $name, $checked, $label );
	}

	// -------------------------------------------------------------------------
	// Display.
	// -------------------------------------------------------------------------

	/**
	 * Display tab.
	 *
	 * @return void
	 */
	public function tab_display() {
		$s = Sar_Settings::all();
		$this->form_open( 'sar_zar_save_settings', 'class="sar-form"' );
		echo '<input type="hidden" name="section" value="display" /><table class="form-table" role="presentation"><tbody>';
		$this->row(
			'sar-d-digits',
			__( 'Digits', 'sar-zar' ),
			$this->select(
				'sar-d-digits',
				'settings[digits]',
				array(
					'auto' => __( 'Automatic (Persian on a Persian site)', 'sar-zar' ),
					'fa'   => __( 'Persian digits (۱۲۳)', 'sar-zar' ),
					'en'   => __( 'English digits (123)', 'sar-zar' ),
				),
				$s['digits']
			)
		);
		$this->row(
			'sar-d-sep',
			__( 'Thousands separator', 'sar-zar' ),
			$this->select(
				'sar-d-sep',
				'settings[separator]',
				array(
					'auto'   => __( 'Automatic (٬ for Persian, comma for English)', 'sar-zar' ),
					'arabic' => __( 'Persian separator (٬)', 'sar-zar' ),
					'comma'  => __( 'Comma (,)', 'sar-zar' ),
					'dot'    => __( 'Dot (.)', 'sar-zar' ),
					'space'  => __( 'Thin space', 'sar-zar' ),
					'none'   => __( 'None', 'sar-zar' ),
				),
				$s['separator']
			)
		);
		$this->row(
			'sar-d-unit',
			__( 'Default unit', 'sar-zar' ),
			$this->select(
				'sar-d-unit',
				'settings[unit]',
				array(
					'toman' => __( 'Toman', 'sar-zar' ),
					'rial'  => __( 'Rial', 'sar-zar' ),
				),
				$s['unit']
			),
			__( 'Prices are stored in Toman; Rial multiplies by 10.', 'sar-zar' )
		);
		$this->row(
			'sar-d-cal',
			__( 'Calendar', 'sar-zar' ),
			$this->select(
				'sar-d-cal',
				'settings[calendar]',
				array(
					'auto'      => __( 'Automatic (Jalali on a Persian site)', 'sar-zar' ),
					'jalali'    => __( 'Jalali', 'sar-zar' ),
					'gregorian' => __( 'Gregorian', 'sar-zar' ),
				),
				$s['calendar']
			)
		);
		$this->row( 'sar-d-live', __( 'Live updates', 'sar-zar' ), $this->checkbox( 'sar-d-live', 'settings[live_updates]', ! empty( $s['live_updates'] ), __( 'Refresh prices in the browser without reloading the page', 'sar-zar' ) ), __( 'Loads a tiny script (under 5 KB) only on pages that show prices. Can be changed per shortcode with live="0" or live="1".', 'sar-zar' ) );
		$this->row( 'sar-d-loader', __( 'Loading placeholder', 'sar-zar' ), $this->checkbox( 'sar-d-loader', 'settings[loader]', ! empty( $s['loader'] ), __( 'Show an animated placeholder until the live price arrives', 'sar-zar' ) ) );
		$this->row(
			'sar-d-source',
			__( 'Data source for live updates', 'sar-zar' ),
			$this->select(
				'sar-d-source',
				'settings[live_source]',
				array(
					'static' => __( 'Static file (recommended)', 'sar-zar' ),
					'rest'   => __( 'REST API', 'sar-zar' ),
				),
				$s['live_source']
			),
			__( 'The static file (uploads/sar-zar/prices.json) is rewritten after every fetch and is served without starting WordPress, so visitors cost almost nothing. The REST API is used automatically when the file is missing or outdated.', 'sar-zar' )
		);
		$browser = (int) $s['browser_interval'];
		$options = array(
			'0'   => __( 'Same as the feed interval', 'sar-zar' ),
			'60'  => __( 'Every minute', 'sar-zar' ),
			'120' => __( 'Every 2 minutes', 'sar-zar' ),
			'300' => __( 'Every 5 minutes', 'sar-zar' ),
		);
		if ( ! isset( $options[ (string) $browser ] ) ) {
			/* translators: %s: duration, e.g. "90 seconds". */
			$options[ (string) $browser ] = sprintf( __( 'Custom: %s', 'sar-zar' ), Sar_Format::duration( $browser ) );
		}
		$this->row( 'sar-d-poll', __( 'Refresh interval in the visitor\'s browser', 'sar-zar' ), $this->select( 'sar-d-poll', 'settings[browser_interval]', $options, (string) $browser ), __( 'Independent from how often the server fetches prices. Pages poll only while visible, back off after errors and stop after 30 minutes without activity.', 'sar-zar' ) );
		$this->row( 'sar-d-highlight', __( 'Highlight changes', 'sar-zar' ), $this->checkbox( 'sar-d-highlight', 'settings[highlight]', ! empty( $s['highlight'] ), __( 'Briefly highlight a price when it changes', 'sar-zar' ) ) );
		echo '</tbody></table>';
		submit_button( __( 'Save settings', 'sar-zar' ) );
		echo '</form>';

		echo '<h2>' . esc_html__( 'Preview', 'sar-zar' ) . '</h2><div class="sar-card sar-preview">';
		$preview = Sar_Render::table(
			array(
				'feeds' => '',
				'live'  => '0',
			)
		);
		echo $preview; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sar_Render escapes.
		echo '</div>';
	}

	// -------------------------------------------------------------------------
	// Logs.
	// -------------------------------------------------------------------------

	/**
	 * Reports tab.
	 *
	 * @return void
	 */
	public function tab_logs() {
		$entries = $this->plugin->log()->recent( 200 );
		echo '<h2>' . esc_html__( 'MCP call log', 'sar-zar' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'The last 200 calls. Tokens and headers are never logged.', 'sar-zar' ) . '</p>';
		echo '<table class="widefat striped sar-log"><thead><tr><th scope="col">' . esc_html__( 'Time', 'sar-zar' ) . '</th><th scope="col">' . esc_html__( 'Connection', 'sar-zar' ) . '</th><th scope="col">' . esc_html__( 'Tool / method', 'sar-zar' ) . '</th><th scope="col">' . esc_html__( 'Duration', 'sar-zar' ) . '</th><th scope="col">' . esc_html__( 'HTTP status', 'sar-zar' ) . '</th><th scope="col">' . esc_html__( 'Error', 'sar-zar' ) . '</th></tr></thead><tbody>';
		if ( empty( $entries ) ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No calls yet.', 'sar-zar' ) . '</td></tr>';
		}
		foreach ( $entries as $entry ) {
			$ok = '' === (string) $entry['error'];
			echo '<tr><td>' . esc_html( Sar_Format::date( (int) $entry['time'], 'datetime' ) ) . '</td><td><code>' . esc_html( (string) $entry['connection'] ) . '</code></td><td><code dir="ltr">' . esc_html( (string) $entry['tool'] ) . '</code></td>';
			/* translators: %d: milliseconds. */
			echo '<td>' . esc_html( Sar_Format::to_persian_digits_if( sprintf( __( '%d ms', 'sar-zar' ), (int) $entry['ms'] ) ) ) . '</td>';
			echo '<td>' . $this->chip( $ok ? 'ok' : 'error', (string) (int) $entry['status'] ) . '</td><td>' . esc_html( (string) $entry['error'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- chip() escapes.
		}
		echo '</tbody></table>';
		$this->form_open( 'sar_zar_clear_log', 'class="sar-inline-form"' );
		echo '<p><button type="submit" class="button">' . esc_html__( 'Clear log', 'sar-zar' ) . '</button></p></form>';

		echo '<h2>' . esc_html__( 'Fetch history', 'sar-zar' ) . '</h2>';
		$rows = $this->plugin->store()->recent_history( 100 );
		echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Time', 'sar-zar' ) . '</th><th scope="col">' . esc_html__( 'Feed', 'sar-zar' ) . '</th><th scope="col">' . esc_html__( 'Value', 'sar-zar' ) . '</th><th scope="col">' . esc_html__( 'Change %', 'sar-zar' ) . '</th><th scope="col">' . esc_html__( 'Source', 'sar-zar' ) . '</th></tr></thead><tbody>';
		if ( empty( $rows ) ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No history yet.', 'sar-zar' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			echo '<tr><td>' . esc_html( Sar_Format::date( (int) strtotime( $row['fetched_at'] . ' UTC' ), 'datetime' ) ) . '</td><td>' . esc_html( $this->plugin->feeds()->label( (string) $row['feed_key'] ) ) . '</td><td>' . esc_html( Sar_Format::price( (float) $row['value_toman'], array( 'unit' => 'toman' ) ) ) . '</td><td>' . esc_html( null === $row['change_pct'] ? '' : Sar_Format::percent( (float) $row['change_pct'] ) ) . '</td><td><code>' . esc_html( (string) $row['source_connection'] ) . '</code></td></tr>';
		}
		echo '</tbody></table>';
	}

	// -------------------------------------------------------------------------
	// Tools.
	// -------------------------------------------------------------------------

	/**
	 * Tools tab.
	 *
	 * @return void
	 */
	public function tab_tools() {
		$active = Sar_Fetcher::is_active();
		echo '<div class="sar-columns">';

		echo '<section class="sar-card"><h2>' . esc_html__( 'Fetching', 'sar-zar' ) . '</h2>';
		echo '<p>' . ( $active ? $this->chip( 'ok', __( 'Fetching is on', 'sar-zar' ) ) : $this->chip( 'off', __( 'Fetching is paused', 'sar-zar' ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- chip() escapes.
		echo '<p><button type="button" class="button button-primary" data-sar-refresh="">' . esc_html__( 'Force refresh all feeds', 'sar-zar' ) . '</button> <span class="sar-refresh-result" role="status" aria-live="polite"></span></p>';
		$this->form_open( 'sar_zar_set_active' );
		echo '<input type="hidden" name="return_tab" value="tools" /><input type="hidden" name="active" value="' . ( $active ? '0' : '1' ) . '" />';
		echo '<p><button type="submit" class="button">' . esc_html( $active ? __( 'Pause fetching', 'sar-zar' ) : __( 'Start fetching prices', 'sar-zar' ) ) . '</button></p></form>';
		if ( class_exists( 'WooCommerce' ) && current_user_can( 'manage_woocommerce' ) ) {
			echo '<p><button type="button" class="button" data-sar-recalc="">' . esc_html__( 'Recalculate product prices', 'sar-zar' ) . '</button> <span class="sar-recalc-result" role="status" aria-live="polite"></span></p>';
		}
		echo '</section>';

		echo '<section class="sar-card"><h2>' . esc_html__( 'Export / import', 'sar-zar' ) . '</h2>';
		echo '<p>' . esc_html__( 'Export connections, feeds and settings as JSON. Tokens are never exported.', 'sar-zar' ) . '</p>';
		$this->form_open( 'sar_zar_export' );
		echo '<p><button type="submit" class="button">' . esc_html__( 'Download export', 'sar-zar' ) . '</button></p></form>';
		$this->form_open( 'sar_zar_import', 'enctype="multipart/form-data"' );
		echo '<p><label for="sar-import-file">' . esc_html__( 'Import file', 'sar-zar' ) . '</label><br /><input type="file" id="sar-import-file" name="file" accept=".json,application/json" /></p>';
		echo '<p><label for="sar-import-json">' . esc_html__( 'or paste JSON', 'sar-zar' ) . '</label><br /><textarea id="sar-import-json" name="json" rows="4" class="large-text code" dir="ltr"></textarea></p>';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Import', 'sar-zar' ) . '</button></p></form></section>';

		$s = Sar_Settings::all();
		echo '<section class="sar-card"><h2>' . esc_html__( 'Uninstall', 'sar-zar' ) . '</h2>';
		$this->form_open( 'sar_zar_save_settings' );
		echo '<input type="hidden" name="section" value="tools" />';
		echo '<p>' . $this->checkbox( 'sar-t-remove', 'settings[remove_data]', ! empty( $s['remove_data'] ), __( 'Remove all Sar-Zar data (settings, tokens, history table) when the plugin is deleted', 'sar-zar' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- checkbox() escapes.
		echo '<p><button type="submit" class="button">' . esc_html__( 'Save', 'sar-zar' ) . '</button></p></form></section>';

		echo '</div>';
	}

	// -------------------------------------------------------------------------
	// Help.
	// -------------------------------------------------------------------------

	/**
	 * Help tab: shortcode reference.
	 *
	 * @return void
	 */
	public function tab_help() {
		$items = array(
			array( '[sar_zar_price feed="gold18"]', __( 'A price. Attributes: field (value, high, low, change, change_percent, updated), unit (toman, rial), digits (fa, en), decimals, prefix, suffix, live (1, 0), class.', 'sar-zar' ) ),
			array( '[sar_zar_price feed="coin_emami" unit="rial" digits="en" live="0"]', __( 'Emami coin in Rial with English digits, without live updates.', 'sar-zar' ) ),
			array( '[sar_zar_change feed="gold18" show="both" arrows="1"]', __( 'Change since the previous close, with a green up or red down arrow. show: both, value, percent.', 'sar-zar' ) ),
			array( '[sar_zar_updated feed="gold18" format="relative" calendar="jalali"]', __( 'Last update time. format: relative, time, date, datetime. calendar: jalali, gregorian.', 'sar-zar' ) ),
			array( '[sar_zar_table feeds="gold18,gold24,mesghal,coin_emami,usd" columns="name,value,change,updated" title=""]', __( 'A price table. columns: name, value, high, low, change, updated.', 'sar-zar' ) ),
			array( '[sar_zar_ticker feeds="gold18,coin_emami,usd" speed="40"]', __( 'A scrolling ticker that pauses on hover and respects reduced motion. speed is seconds per loop.', 'sar-zar' ) ),
			array( '[sar_zar_chart feed="gold18" days="7"]', __( 'A lightweight line chart from the stored history (7 or 30 days, any value up to the retention period).', 'sar-zar' ) ),
			array( '[sar_zar_calculator feed="gold18"]', __( 'A gold price calculator (weight × rate with wage, profit and tax) using the WooCommerce formula.', 'sar-zar' ) ),
			array( '[sar_zar_product_breakdown]', __( 'On a product page: weight, karat, gold value, wage, profit, tax and final price.', 'sar-zar' ) ),
			array( '[sar_zar_status]', __( 'A small "Live / Delayed" badge.', 'sar-zar' ) ),
			array( '<?php sar_zar_the_price( \'gold18\' ); ?>', __( 'Template tag. sar_zar_get_price( $feed, $field, $unit ) returns the raw number.', 'sar-zar' ) ),
			array( '/wp-json/sar-zar/v1/prices?feeds=gold18,usd', __( 'Public REST endpoint (JSON). /wp-json/sar-zar/v1/price/gold18 returns one feed.', 'sar-zar' ) ),
			array( 'wp sar-zar status', __( 'WP-CLI: status, fetch [--feed=gold18], test <connection>, tools <connection>, call <connection> <tool> --args=\'{}\', recalc [--dry-run].', 'sar-zar' ) ),
		);
		echo '<h2>' . esc_html__( 'Shortcode reference', 'sar-zar' ) . '</h2>';
		echo '<p>' . esc_html__( 'Prices can also be added with the "Sar-Zar Price" and "Sar-Zar Table" blocks, the Elementor widget and dynamic tag, or the classic widget.', 'sar-zar' ) . '</p>';
		echo '<table class="widefat striped sar-help"><thead><tr><th scope="col">' . esc_html__( 'Code', 'sar-zar' ) . '</th><th scope="col">' . esc_html__( 'Description', 'sar-zar' ) . '</th></tr></thead><tbody>';
		foreach ( $items as $i => $item ) {
			echo '<tr><td><code dir="ltr" id="sar-code-' . (int) $i . '">' . esc_html( $item[0] ) . '</code> <button type="button" class="button button-small" data-sar-copy="sar-code-' . (int) $i . '">' . esc_html__( 'Copy', 'sar-zar' ) . '</button></td><td>' . esc_html( $item[1] ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<h2>' . esc_html__( 'Performance and cache plugins', 'sar-zar' ) . '</h2>';
		echo '<p>' . esc_html__( 'Prices on the front end are always filled by JavaScript, so cached HTML pages stay correct. Live updates read a static file (uploads/sar-zar/prices.json) that is rewritten after every fetch and does not start WordPress.', 'sar-zar' ) . '</p><ul class="ul-disc">';
		echo '<li>' . esc_html__( 'Exclude /wp-json/sar-zar/ from page and REST caching, or give it a lifetime of 60 seconds or less.', 'sar-zar' ) . '</li>';
		echo '<li>' . esc_html__( 'If your cache plugin delays JavaScript until user interaction (WP Rocket, LiteSpeed, FlyingPress, Perfmatters …), exclude "sar-zar-live". Sar-Zar already marks its script with data-no-defer, data-no-optimize, data-cfasync="false" and nowprocket.', 'sar-zar' ) . '</li>';
		echo '<li>' . esc_html__( 'After a WooCommerce recalculation, Sar-Zar purges the cached product pages in LiteSpeed Cache, WP Rocket, W3 Total Cache and WP Super Cache.', 'sar-zar' ) . '</li>';
		echo '<li>' . esc_html__( 'Use a real cron job (see the Dashboard) so prices are fetched on time even without visitors.', 'sar-zar' ) . '</li></ul>';
		echo '<h2>' . esc_html__( 'Feed keys on this site', 'sar-zar' ) . '</h2><ul class="ul-disc">';
		foreach ( $this->plugin->feeds()->all() as $key => $feed ) {
			echo '<li><code>' . esc_html( $key ) . '</code> – ' . esc_html( $this->plugin->feeds()->label( $key ) ) . '</li>';
		}
		echo '</ul>';
		echo '<div class="sar-columns">';
		$this->about_box();
		echo '</div>';
	}
}
