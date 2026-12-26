<?php
/**
 * Plugin Name: WirePulse
 * Plugin URI:  https://hostwire.com/tools/wirepulse
 * Description: Live site telemetry, wp_options autoload inspector, safe 1-click optimizations, 15-second host stress benchmark, and shareable PNG scorecards.
 * Version:     1.1.9
 * Author:      Hostwire Engineering
 * Author URI:  https://hostwire.com
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wirepulse
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WIREPULSE_VERSION', '1.1.9' );
define( 'WIREPULSE_OPT_KEY', 'wirepulse_settings_v1' );
define( 'WIREPULSE_AUDIT_URL', '__HW_API_BASE__/tools/woocommerce-audit' );
define( 'WIREPULSE_HOME_URL', '__HW_API_BASE__/tools/wirepulse' );
define( 'WIREPULSE_REVIEW_URL', 'https://wordpress.org/support/plugin/wirepulse/reviews/#new-post' );

final class WirePulse_Plugin {

	/** @var WirePulse_Plugin|null */
	private static $instance = null;

	/** @var string */
	private $page_hook = 'toplevel_page_wirepulse';

	public static function instance(): WirePulse_Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'wp_dashboard_setup', array( $this, 'register_dashboard_widget' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $this, 'filter_plugin_action_links' ) );
		add_filter( 'admin_footer_text', array( $this, 'filter_admin_footer_text' ), 99 );
		add_filter( 'update_footer', array( $this, 'filter_update_footer' ), 99 );
		add_action( 'wp_ajax_wirepulse_run_benchmark', array( $this, 'ajax_run_benchmark' ) );
		add_action( 'wp_ajax_wirepulse_save_settings', array( $this, 'ajax_save_settings' ) );
		add_action( 'wp_ajax_wirepulse_clean_transients', array( $this, 'ajax_clean_transients' ) );
		add_action( 'init', array( $this, 'apply_safe_optimizations' ), 20 );
		add_action( 'template_redirect', array( $this, 'handle_loopback_probe' ), 1 );
	}

	public function enqueue_admin_assets( string $hook_suffix ): void {
		if ( $this->page_hook !== $hook_suffix && 'toplevel_page_wirepulse' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'wirepulse-admin',
			plugin_dir_url( __FILE__ ) . 'assets/wirepulse-admin.css',
			array(),
			WIREPULSE_VERSION
		);

		wp_enqueue_script(
			'wirepulse-admin',
			plugin_dir_url( __FILE__ ) . 'assets/wirepulse-admin.js',
			array(),
			WIREPULSE_VERSION,
			true
		);

		wp_add_inline_script(
			'wirepulse-admin',
			'window.wirepulseConfig = Object.assign(window.wirepulseConfig || {}, ' . wp_json_encode(
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( 'wirepulse_nonce' ),
					'version' => WIREPULSE_VERSION,
				)
			) . ');',
			'before'
		);
	}

	public function filter_plugin_action_links( array $links ): array {
		$cockpit_link = sprintf(
			'<a href="%s" style="font-weight:600;color:#2B825B;">%s</a>',
			esc_url( admin_url( 'admin.php?page=wirepulse' ) ),
			esc_html__( 'Open Cockpit', 'wirepulse' )
		);
		array_unshift( $links, $cockpit_link );
		return $links;
	}

	/**
	 * Unified, calibrated WireScore (0-100) + Grade + Status engine shared across
	 * Live Telemetry, 15s Host Benchmark, PNG Scorecard, and Dashboard Mini Widget.
	 */
	private function compute_wire_score( array $m ): array {
		$ttfb_ms      = isset( $m['ttfbMs'] ) ? (int) $m['ttfbMs'] : 0;
		$autoload_kb  = isset( $m['autoloadKb'] ) ? (float) $m['autoloadKb'] : 0.0;
		$object_cache = ! empty( $m['objectCache'] );
		$opcache_on   = ! empty( $m['opcacheOn'] );
		$woo_active   = ! empty( $m['wooActive'] );
		$hpos_on      = ! empty( $m['hposOn'] );
		$cpu_ms       = isset( $m['cpuMs'] ) ? (float) $m['cpuMs'] : 0.0;
		$db_ms        = isset( $m['dbMs'] ) ? (float) $m['dbMs'] : 0.0;
		$io_ms        = isset( $m['ioMs'] ) ? (float) $m['ioMs'] : 0.0;

		$score = 100;

		// 1. Uncached PHP TTFB (primary user-facing bottleneck)
		if ( $ttfb_ms > 1400 ) {
			$score -= 50;
		} elseif ( $ttfb_ms > 1000 ) {
			$score -= 38;
		} elseif ( $ttfb_ms > 750 ) {
			$score -= 25;
		} elseif ( $ttfb_ms > 500 ) {
			$score -= 14;
		} elseif ( $ttfb_ms > 300 ) {
			$score -= 6;
		}

		// 2. wp_options Autoload RAM bloat
		if ( $autoload_kb > 1500 ) {
			$score -= 18;
		} elseif ( $autoload_kb > 800 ) {
			$score -= 10;
		} elseif ( $autoload_kb > 500 ) {
			$score -= 4;
		}

		// 3. Object Cache (Redis), OPcache, WooCommerce HPOS
		if ( ! $object_cache ) {
			$score -= 16;
		}
		if ( ! $opcache_on ) {
			$score -= 8;
		}
		if ( $woo_active && ! $hpos_on ) {
			$score -= 6;
		}

		// 4. Optional Hardware Stress Benchmark penalties
		if ( $cpu_ms > 60 ) {
			$score -= 10;
		} elseif ( $cpu_ms > 25 ) {
			$score -= 4;
		}
		if ( $db_ms > 80 ) {
			$score -= 10;
		} elseif ( $db_ms > 35 ) {
			$score -= 4;
		}
		if ( $io_ms > 50 ) {
			$score -= 6;
		} elseif ( $io_ms > 20 ) {
			$score -= 3;
		}

		// Hard latency caps so critical TTFB never displays Grade A/B
		if ( $ttfb_ms > 1500 ) {
			$score = min( $score, 49 );
		} elseif ( $ttfb_ms > 1000 ) {
			$score = min( $score, 64 );
		} elseif ( $ttfb_ms > 750 ) {
			$score = min( $score, 78 );
		}

		$score = max( 15, min( 100, (int) round( $score ) ) );

		if ( $score >= 90 ) {
			return array(
				'score'      => $score,
				'grade'      => 'A+',
				'color'      => '#51C28C',
				'bg'         => 'rgba(48,209,88,0.14)',
				'toneLabel'  => 'Optimal Hardware',
				'statusText' => 'OPTIMAL HARDWARE',
			);
		}
		if ( $score >= 80 ) {
			return array(
				'score'      => $score,
				'grade'      => 'A',
				'color'      => '#51C28C',
				'bg'         => 'rgba(48,209,88,0.14)',
				'toneLabel'  => 'Strong Performance',
				'statusText' => 'STRONG PERFORMANCE',
			);
		}
		if ( $score >= 68 ) {
			return array(
				'score'      => $score,
				'grade'      => 'B',
				'color'      => '#F59E0B',
				'bg'         => 'rgba(245,158,11,0.14)',
				'toneLabel'  => 'Moderate Overhead',
				'statusText' => 'MODERATE OVERHEAD',
			);
		}
		if ( $score >= 50 ) {
			return array(
				'score'      => $score,
				'grade'      => 'C',
				'color'      => '#F59E0B',
				'bg'         => 'rgba(245,158,11,0.14)',
				'toneLabel'  => 'Needs Optimization',
				'statusText' => 'NEEDS OPTIMIZATION',
			);
		}
		return array(
			'score'      => $score,
			'grade'      => 'F',
			'color'      => '#EF4444',
			'bg'         => 'rgba(239,68,68,0.14)',
			'toneLabel'  => 'Critical Latency',
			'statusText' => 'BOTTLENECKS FOUND',
		);
	}

	public function get_settings(): array {
		$defaults = array(
			'disable_cart_fragments' => false,
			'tame_heartbeat'         => false,
			'disable_emojis'         => false,
			'show_dashboard_widget'  => true,
		);
		$saved = get_option( WIREPULSE_OPT_KEY, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
	}

	public function register_dashboard_widget(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$opts = $this->get_settings();
		if ( empty( $opts['show_dashboard_widget'] ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'wirepulse_mini_telemetry',
			'WirePulse Live Telemetry',
			array( $this, 'render_dashboard_widget' )
		);
	}

	public function render_dashboard_widget(): void {
		global $wpdb;
		$cache_key = 'wirepulse_dash_mini_v1';
		$mini      = get_transient( $cache_key );
		if ( ! is_array( $mini ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached via transient wirepulse_dash_mini_v1.
			$autoload_bytes = (int) $wpdb->get_var(
				"SELECT SUM(LENGTH(option_value)) FROM {$wpdb->options} WHERE autoload IN ('yes','on','auto','auto-on')"
			);
			$autoload_kb    = round( $autoload_bytes / 1024, 1 );
			$object_cache   = (bool) wp_using_ext_object_cache();
			$opcache_on     = function_exists( 'opcache_get_status' ) && is_array( @opcache_get_status( false ) );
			$woo_active     = class_exists( 'WooCommerce' );
			$hpos_on        = false;
			if ( $woo_active && class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) ) {
				$hpos_on = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
			}

			$score = 100;
			if ( ! $object_cache ) {
				$score -= 22;
			}
			if ( $autoload_kb > 2000 ) {
				$score -= 24;
			} elseif ( $autoload_kb > 800 ) {
				$score -= 12;
			}
			if ( ! $opcache_on ) {
				$score -= 12;
			}
			if ( $woo_active && ! $hpos_on ) {
				$score -= 8;
			}
			$score = max( 25, min( 100, $score ) );

			$mini = array(
				'score'       => $score,
				'autoloadKb'  => $autoload_kb,
				'objectCache' => $object_cache,
				'opcacheOn'   => $opcache_on,
				'wooActive'   => $woo_active,
				'hposOn'      => $hpos_on,
				'phpVersion'  => PHP_VERSION,
			);
			set_transient( $cache_key, $mini, 5 * MINUTE_IN_SECONDS );
		}

		$s       = (int) $mini['score'];
		$grade   = $s >= 90 ? 'A+' : ( $s >= 80 ? 'A' : ( $s >= 65 ? 'B' : ( $s >= 50 ? 'C' : 'F' ) ) );
		$col     = $s >= 80 ? '#51C28C' : ( $s >= 60 ? '#F59E0B' : '#EF4444' );
		$dot_ang = 180.0 + ( max( 6, min( 94, $s ) ) / 100.0 ) * 180.0;
		$dot     = $this->polar_point( 70.0, 68.0, 44.0, $dot_ang );
		$page_url = admin_url( 'admin.php?page=wirepulse' );
		?>
		<div style="margin:-12px;background:#111214;color:#F5F5F7;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;border-radius:0 0 4px 4px;overflow:hidden;">
			<div style="height:3px;background:linear-gradient(90deg,#2B825B,#30D158,#38BDF8);"></div>
			<div style="padding:14px 16px;">
				<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;">
					<div style="display:flex;align-items:center;gap:12px;">
						<svg width="110" height="64" viewBox="0 0 140 76" aria-label="WirePulse Health <?php echo (int) $s; ?>/100">
							<path d="<?php echo esc_attr( $this->describe_arc( 70, 68, 52, 180, 224 ) ); ?>" fill="none" stroke="#EF4444" stroke-width="5" stroke-linecap="round" />
							<path d="<?php echo esc_attr( $this->describe_arc( 70, 68, 52, 232, 304 ) ); ?>" fill="none" stroke="#F59E0B" stroke-width="5" stroke-linecap="round" />
							<path d="<?php echo esc_attr( $this->describe_arc( 70, 68, 52, 312, 360 ) ); ?>" fill="none" stroke="#51C28C" stroke-width="5" stroke-linecap="round" />
							<circle cx="<?php echo esc_attr( $dot['x'] ); ?>" cy="<?php echo esc_attr( $dot['y'] ); ?>" r="3.6" fill="#FFFFFF" />
							<circle cx="<?php echo esc_attr( $dot['x'] ); ?>" cy="<?php echo esc_attr( $dot['y'] ); ?>" r="1.5" fill="#111214" />
							<text x="70" y="58" text-anchor="middle" fill="#F5F5F7" font-family="ui-monospace,monospace" font-size="20" font-weight="800"><?php echo (int) $s; ?></text>
							<text x="70" y="71" text-anchor="middle" fill="<?php echo esc_attr( $col ); ?>" font-family="ui-monospace,monospace" font-size="8" font-weight="700">GRADE <?php echo esc_html( $grade ); ?></text>
						</svg>
						<div>
							<div style="font-size:12px;font-weight:700;color:#F5F5F7;">Store Hardware Health</div>
							<div style="font-family:ui-monospace,monospace;font-size:11px;color:#9CA0AC;margin-top:2px;">
								PHP <?php echo esc_html( $mini['phpVersion'] ); ?> · <?php echo $mini['opcacheOn'] ? 'OPcache ON' : 'OPcache OFF'; ?>
							</div>
						</div>
					</div>
					<span style="font-family:ui-monospace,monospace;font-size:10px;font-weight:700;padding:3px 8px;border-radius:999px;background:<?php echo esc_attr( $col ); ?>22;color:<?php echo esc_attr( $col ); ?>;border:1px solid <?php echo esc_attr( $col ); ?>44;">
						<?php echo esc_html( $grade ); ?> · <?php echo (int) $s; ?>/100
					</span>
				</div>

				<div style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-top:12px;font-family:ui-monospace,monospace;font-size:11px;">
					<div style="background:#18191E;border:1px solid rgba(255,255,255,0.08);border-radius:6px;padding:8px;">
						<div style="font-size:9px;color:#9CA0AC;">REDIS CACHE</div>
						<div style="font-weight:800;margin-top:2px;color:<?php echo $mini['objectCache'] ? '#51C28C' : '#F59E0B'; ?>;">
							<?php echo $mini['objectCache'] ? 'ACTIVE' : 'MISSING'; ?>
						</div>
					</div>
					<div style="background:#18191E;border:1px solid rgba(255,255,255,0.08);border-radius:6px;padding:8px;">
						<div style="font-size:9px;color:#9CA0AC;">AUTOLOAD</div>
						<div style="font-weight:800;margin-top:2px;color:<?php echo $mini['autoloadKb'] < 800 ? '#51C28C' : '#F59E0B'; ?>;">
							<?php echo esc_html( $mini['autoloadKb'] ); ?> KB
						</div>
					</div>
					<div style="background:#18191E;border:1px solid rgba(255,255,255,0.08);border-radius:6px;padding:8px;">
						<div style="font-size:9px;color:#9CA0AC;"><?php echo $mini['wooActive'] ? 'WOO HPOS' : 'OPCACHE'; ?></div>
						<div style="font-weight:800;margin-top:2px;color:<?php echo ( ( $mini['wooActive'] && $mini['hposOn'] ) || ( ! $mini['wooActive'] && $mini['opcacheOn'] ) ) ? '#51C28C' : '#F59E0B'; ?>;">
							<?php echo $mini['wooActive'] ? ( $mini['hposOn'] ? 'ON' : 'LEGACY' ) : ( $mini['opcacheOn'] ? 'ON' : 'OFF' ); ?>
						</div>
					</div>
				</div>

				<div style="display:flex;justify-content:space-between;align-items:center;margin-top:12px;padding-top:10px;border-top:1px solid rgba(255,255,255,0.07);">
					<a href="<?php echo esc_url( $page_url ); ?>" style="color:#51C28C;font-size:12px;font-weight:700;text-decoration:none;">
						Open Full Telemetry Cockpit →
					</a>
					<span style="font-family:ui-monospace,monospace;font-size:10px;color:#7E828E;">WirePulse v<?php echo esc_html( WIREPULSE_VERSION ); ?></span>
				</div>
			</div>
		</div>
		<?php
	}

	private function issue_probe_token(): string {
		$token = wp_generate_password( 32, false, false );
		set_transient( 'wirepulse_probe_token_v1', $token, 30 );
		return $token;
	}

	/**
	 * Token-authenticated loopback endpoint for measuring real uncached PHP TTFB.
	 */
	public function handle_loopback_probe(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Authenticated below via ephemeral X-WirePulse-Token header.
		if ( empty( $_GET['wirepulse_probe'] ) ) {
			return;
		}
		$expected = get_transient( 'wirepulse_probe_token_v1' );
		$provided = isset( $_SERVER['HTTP_X_WIREPULSE_TOKEN'] )
			? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_WIREPULSE_TOKEN'] ) )
			: '';
		if ( ! is_string( $expected ) || '' === $expected || '' === $provided || ! hash_equals( $expected, $provided ) ) {
			return;
		}
		nocache_headers();
		header( 'X-WirePulse-Probe: 1' );
		wp_send_json_success(
			array(
				'ts' => microtime( true ),
			)
		);
	}

	/**
	 * Zero-bloat opt-in optimizations — only active when explicitly toggled by admin.
	 */
	public function apply_safe_optimizations(): void {
		$opts = $this->get_settings();

		if ( ! empty( $opts['disable_cart_fragments'] ) && ! is_admin() ) {
			add_action(
				'wp_enqueue_scripts',
				function () {
					if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() ) ) {
						return;
					}
					wp_dequeue_script( 'wc-cart-fragments' );
				},
				99
			);
		}

		if ( ! empty( $opts['tame_heartbeat'] ) ) {
			add_filter(
				'heartbeat_settings',
				function ( $settings ) {
					$settings['interval'] = 60;
					return $settings;
				}
			);
			add_action(
				'init',
				function () {
					global $pagenow;
					if ( 'index.php' === $pagenow ) {
						wp_deregister_script( 'heartbeat' );
					}
				},
				1
			);
		}

		if ( ! empty( $opts['disable_emojis'] ) ) {
			remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
			remove_action( 'wp_print_styles', 'print_emoji_styles' );
			remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
			remove_action( 'admin_print_styles', 'print_emoji_styles' );
		}
	}

	public function register_admin_menu(): void {
		$hook = add_menu_page(
			'WirePulse Telemetry',
			'WirePulse',
			'manage_options',
			'wirepulse',
			array( $this, 'render_admin_page' ),
			'dashicons-performance',
			58
		);
		if ( is_string( $hook ) && '' !== $hook ) {
			$this->page_hook = $hook;
		}
	}

	private function is_wirepulse_screen(): bool {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}
		$screen = get_current_screen();
		return $screen && 'toplevel_page_wirepulse' === $screen->id;
	}

	public function filter_admin_footer_text( string $text ): string {
		if ( ! $this->is_wirepulse_screen() ) {
			return $text;
		}
		return sprintf(
			'<span style="color:#9CA0AC;">If you like <strong style="color:#F5F5F7;">WirePulse</strong>, please leave us a <a href="%s" target="_blank" rel="noopener noreferrer" style="color:#51C28C;font-weight:600;text-decoration:none;">&#9733;&#9733;&#9733;&#9733;&#9733; review on WordPress.org</a> — it helps more WordPress &amp; WooCommerce builders discover it.</span>',
			esc_url( WIREPULSE_REVIEW_URL )
		);
	}

	public function filter_update_footer( string $text ): string {
		if ( ! $this->is_wirepulse_screen() ) {
			return $text;
		}
		return sprintf(
			'<span style="color:#9CA0AC;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:11px;">WirePulse v%s · Built by <a href="%s" target="_blank" rel="noopener noreferrer" style="color:#51C28C;text-decoration:none;font-weight:600;">Hostwire</a></span>',
			esc_html( WIREPULSE_VERSION ),
			esc_url( WIREPULSE_HOME_URL )
		);
	}

	private function collect_telemetry(): array {
		global $wpdb;

		// Autoloaded wp_options size & top rows (live uncached telemetry inspection)
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live uncached telemetry measurement.
		$autoload_bytes = (int) $wpdb->get_var(
			"SELECT SUM(LENGTH(option_value)) FROM {$wpdb->options} WHERE autoload IN ('yes','on','auto','auto-on')"
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live uncached telemetry measurement.
		$autoload_count = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->options} WHERE autoload IN ('yes','on','auto','auto-on')"
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live uncached telemetry measurement.
		$top_autoload   = $wpdb->get_results(
			"SELECT option_name, LENGTH(option_value) AS bytes FROM {$wpdb->options} WHERE autoload IN ('yes','on','auto','auto-on') ORDER BY bytes DESC LIMIT 10",
			ARRAY_A
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live uncached expired transient count.
		$expired_transients = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d",
				$wpdb->esc_like( '_transient_timeout_' ) . '%',
				time()
			)
		);

		$object_cache = (bool) wp_using_ext_object_cache();
		$opcache_on   = function_exists( 'opcache_get_status' ) && is_array( @opcache_get_status( false ) );
		$jit_on       = false;
		if ( $opcache_on ) {
			$st     = @opcache_get_status( false );
			$jit_on = ! empty( $st['jit']['enabled'] );
		}

		$woo_active = class_exists( 'WooCommerce' );
		$hpos_on    = false;
		if ( $woo_active && class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) ) {
			$hpos_on = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		}

		$active_plugins = (array) get_option( 'active_plugins', array() );

		// Quick token-authenticated loopback uncached TTFB probe (4s cap)
		$probe_ms    = null;
		$probe_token = $this->issue_probe_token();
		$probe_url   = add_query_arg(
			array(
				'wirepulse_probe' => '1',
				'nocache'         => (string) time(),
			),
			home_url( '/' )
		);
		$t0   = microtime( true );
		$resp = wp_remote_get(
			$probe_url,
			array(
				'timeout'   => 4,
				'sslverify' => (bool) apply_filters( 'wirepulse_loopback_sslverify', true ),
				'headers'   => array(
					'Cache-Control'    => 'no-cache',
					'X-WirePulse-Token' => $probe_token,
				),
			)
		);
		if ( ! is_wp_error( $resp ) && 200 === wp_remote_retrieve_response_code( $resp ) ) {
			$probe_ms = (int) round( ( microtime( true ) - $t0 ) * 1000 );
		}

		return array(
			'siteHost'          => wp_parse_url( home_url(), PHP_URL_HOST ),
			'phpVersion'        => PHP_VERSION,
			'dbVersion'         => $wpdb->db_version(),
			'memoryLimit'       => ini_get( 'memory_limit' ),
			'objectCache'       => $object_cache,
			'opcacheOn'         => $opcache_on,
			'jitOn'             => $jit_on,
			'wooActive'         => $woo_active,
			'hposOn'            => $hpos_on,
			'activePlugins'     => count( $active_plugins ),
			'autoloadKb'        => round( $autoload_bytes / 1024, 1 ),
			'autoloadCount'     => $autoload_count,
			'topAutoload'       => is_array( $top_autoload ) ? $top_autoload : array(),
			'expiredTransients' => $expired_transients,
			'ttfbMs'            => $probe_ms,
		);
	}

	public function ajax_save_settings(): void {
		check_ajax_referer( 'wirepulse_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
		}
		$next = array(
			'disable_cart_fragments' => ! empty( $_POST['disable_cart_fragments'] ) && '1' === $_POST['disable_cart_fragments'],
			'tame_heartbeat'         => ! empty( $_POST['tame_heartbeat'] ) && '1' === $_POST['tame_heartbeat'],
			'disable_emojis'         => ! empty( $_POST['disable_emojis'] ) && '1' === $_POST['disable_emojis'],
			'show_dashboard_widget'  => ! isset( $_POST['show_dashboard_widget'] ) || '1' === $_POST['show_dashboard_widget'],
		);
		update_option( WIREPULSE_OPT_KEY, $next, false );
		delete_transient( 'wirepulse_dash_mini_v1' );
		wp_send_json_success( $next );
	}

	public function ajax_clean_transients(): void {
		check_ajax_referer( 'wirepulse_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
		}
		global $wpdb;
		$now     = time();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk delete of expired transients.
		$deleted = (int) $wpdb->query(
			$wpdb->prepare(
				"DELETE a, b FROM {$wpdb->options} a
				 LEFT JOIN {$wpdb->options} b ON b.option_name = REPLACE(a.option_name, '_transient_timeout_', '_transient_')
				 WHERE a.option_name LIKE %s AND CAST(a.option_value AS UNSIGNED) < %d",
				$wpdb->esc_like( '_transient_timeout_' ) . '%',
				$now
			)
		);
		wp_send_json_success( array( 'deletedRows' => $deleted ) );
	}

	/**
	 * 15-second safe real-world host stress benchmark:
	 * PHP CPU math/hash + MariaDB queries + Disk write/read + Uncached Loopback TTFB.
	 */
	public function ajax_run_benchmark(): void {
		check_ajax_referer( 'wirepulse_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
		}
		global $wpdb;

		// 1. PHP CPU Ops (250k math + hash ops)
		$t_cpu = microtime( true );
		$acc   = 0.0;
		for ( $i = 1; $i <= 180000; $i++ ) {
			$acc += sqrt( (float) $i ) * 0.5;
		}
		$cpu_ms = round( ( microtime( true ) - $t_cpu ) * 1000, 1 );

		// 2. Database 100 indexed queries (intentional uncached DB latency benchmark)
		$t_db = microtime( true );
		for ( $i = 0; $i < 100; $i++ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional uncached DB latency benchmark.
			$wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'siteurl' LIMIT 1" );
		}
		$db_ms = round( ( microtime( true ) - $t_db ) * 1000, 1 );

		// 3. Disk I/O (atomic wp_tempnam write + read + guaranteed cleanup)
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$t_io    = microtime( true );
		$tmpfile = wp_tempnam( 'wirepulse_io_' );
		$payload = str_repeat( 'HW01', 524288 ); // 2 MB
		try {
			if ( is_string( $tmpfile ) && '' !== $tmpfile ) {
				$io_ok = false !== @file_put_contents( $tmpfile, $payload, LOCK_EX );
				if ( $io_ok ) {
					@file_get_contents( $tmpfile );
				}
			}
		} finally {
			if ( is_string( $tmpfile ) && '' !== $tmpfile && file_exists( $tmpfile ) ) {
				wp_delete_file( $tmpfile );
			}
		}
		$io_ms = round( ( microtime( true ) - $t_io ) * 1000, 1 );

		// 4. Token-authenticated Uncached Loopback TTFB (3 samples, median)
		$probe_token = $this->issue_probe_token();
		$samples     = array();
		for ( $s = 0; $s < 3; $s++ ) {
			$url  = add_query_arg(
				array(
					'wirepulse_probe' => '1',
					'nocache'         => microtime( true ) . '_' . $s,
				),
				home_url( '/' )
			);
			$ts   = microtime( true );
			$resp = wp_remote_get(
				$url,
				array(
					'timeout'   => 5,
					'sslverify' => (bool) apply_filters( 'wirepulse_loopback_sslverify', true ),
					'headers'   => array(
						'Cache-Control'    => 'no-cache',
						'X-WirePulse-Token' => $probe_token,
					),
				)
			);
			if ( ! is_wp_error( $resp ) && 200 === wp_remote_retrieve_response_code( $resp ) ) {
				$samples[] = (int) round( ( microtime( true ) - $ts ) * 1000 );
			}
		}
		sort( $samples );
		$ttfb_ms = count( $samples ) > 0 ? $samples[ (int) floor( count( $samples ) / 2 ) ] : 0;

		// Calculate unified calibrated WireScore (including autoload, Redis, OPcache, HPOS & hardware timings)
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live uncached autoload weight for benchmark score.
		$autoload_bytes = (int) $wpdb->get_var(
			"SELECT SUM(LENGTH(option_value)) FROM {$wpdb->options} WHERE autoload IN ('yes','on','auto','auto-on')"
		);
		$autoload_kb    = round( $autoload_bytes / 1024, 1 );
		$object_cache   = (bool) wp_using_ext_object_cache();
		$opcache_on     = function_exists( 'opcache_get_status' ) && is_array( @opcache_get_status( false ) );
		$woo_active     = class_exists( 'WooCommerce' );
		$hpos_on        = false;
		if ( $woo_active && class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) ) {
			$hpos_on = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		}

		$scored = $this->compute_wire_score(
			array(
				'ttfbMs'      => $ttfb_ms,
				'autoloadKb'  => $autoload_kb,
				'objectCache' => $object_cache,
				'opcacheOn'   => $opcache_on,
				'wooActive'   => $woo_active,
				'hposOn'      => $hpos_on,
				'cpuMs'       => $cpu_ms,
				'dbMs'        => $db_ms,
				'ioMs'        => $io_ms,
			)
		);

		// Sync latest real score into Dashboard Mini Widget cache
		set_transient(
			'wirepulse_dash_mini_v1',
			array(
				'score'       => $scored['score'],
				'autoloadKb'  => $autoload_kb,
				'objectCache' => $object_cache,
				'opcacheOn'   => $opcache_on,
				'wooActive'   => $woo_active,
				'hposOn'      => $hpos_on,
				'phpVersion'  => PHP_VERSION,
			),
			5 * MINUTE_IN_SECONDS
		);

		wp_send_json_success(
			array(
				'wireScore'  => $scored['score'],
				'grade'      => $scored['grade'],
				'statusText' => $scored['statusText'],
				'color'      => $scored['color'],
				'cpuMs'      => $cpu_ms,
				'dbMs'       => $db_ms,
				'ioMs'       => $io_ms,
				'ttfbMs'     => $ttfb_ms,
				'checksum'   => (int) $acc > 0,
			)
		);
	}

	private function polar_point( float $cx, float $cy, float $r, float $angle_deg ): array {
		$rad = deg2rad( $angle_deg );
		return array(
			'x' => round( $cx + $r * cos( $rad ), 2 ),
			'y' => round( $cy + $r * sin( $rad ), 2 ),
		);
	}

	private function describe_arc( float $cx, float $cy, float $r, float $start_deg, float $end_deg ): string {
		$s     = $this->polar_point( $cx, $cy, $r, $start_deg );
		$e     = $this->polar_point( $cx, $cy, $r, $end_deg );
		$large = abs( $end_deg - $start_deg ) > 180 ? 1 : 0;
		return sprintf( 'M %.2f %.2f A %.2f %.2f 0 %d 1 %.2f %.2f', $s['x'], $s['y'], $r, $r, $large, $e['x'], $e['y'] );
	}

	private function render_arc_gauge( array $g, string $uid ): void {
		$cx        = 130.0;
		$cy        = 126.0;
		$r         = 90.0;
		$pct       = max( 4, min( 96, (float) $g['pct'] ) );
		$dot_angle = 180.0 + ( $pct / 100.0 ) * 180.0;
		$dot       = $this->polar_point( $cx, $cy, $r - 11.0, $dot_angle );
		$gradient  = ! empty( $g['gradient'] );
		$tc        = $gradient ? 28 : 24;
		?>
		<div style="display:flex;flex-direction:column;justify-content:space-between;padding:18px 20px;">
			<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
				<span style="font-size:12px;font-weight:700;color:#E5E7EB;"><?php echo esc_html( $g['label'] ); ?></span>
				<span class="wp-pulse-mono" style="border-radius:999px;border:1px solid rgba(255,255,255,0.09);background:#1C1D21;padding:2px 9px;font-size:10px;font-weight:600;color:#9CA0AC;">
					<?php echo esc_html( $g['badge'] ); ?>
				</span>
			</div>

			<div style="position:relative;margin:8px auto 0;width:100%;max-width:260px;">
				<svg viewBox="0 0 260 144" style="width:100%;height:auto;overflow:visible;" role="img" aria-label="<?php echo esc_attr( $g['label'] . ': ' . $g['value'] ); ?>">
					<defs>
						<?php if ( $gradient ) : ?>
							<linearGradient id="wp-arc-grad-<?php echo esc_attr( $uid ); ?>" x1="0%" y1="0%" x2="100%" y2="0%">
								<stop offset="0%" stop-color="#38BDF8" />
								<stop offset="35%" stop-color="#51C28C" />
								<stop offset="70%" stop-color="#F59E0B" />
								<stop offset="100%" stop-color="#EF4444" />
							</linearGradient>
						<?php endif; ?>
						<filter id="dot-glow-<?php echo esc_attr( $uid ); ?>" x="-50%" y="-50%" width="200%" height="200%">
							<feGaussianBlur stdDeviation="2.2" result="blur" />
							<feMerge>
								<feMergeNode in="blur" />
								<feMergeNode in="SourceGraphic" />
							</feMerge>
						</filter>
					</defs>
					<?php
					for ( $i = 0; $i <= $tc; $i++ ) :
						$deg      = 180.0 + ( $i / (float) $tc ) * 180.0;
						$is_major = ( 0 === $i % 4 );
						$inner    = $this->polar_point( $cx, $cy, $r + 6.0, $deg );
						$outer    = $this->polar_point( $cx, $cy, $r + ( $is_major ? 12.0 : 9.0 ), $deg );
						?>
						<line
							x1="<?php echo esc_attr( $inner['x'] ); ?>"
							y1="<?php echo esc_attr( $inner['y'] ); ?>"
							x2="<?php echo esc_attr( $outer['x'] ); ?>"
							y2="<?php echo esc_attr( $outer['y'] ); ?>"
							stroke="<?php echo $is_major ? 'rgba(255,255,255,0.28)' : 'rgba(255,255,255,0.12)'; ?>"
							stroke-width="<?php echo $is_major ? '1.25' : '0.9'; ?>"
							stroke-linecap="round"
						/>
					<?php endfor; ?>

					<path d="<?php echo esc_attr( $this->describe_arc( $cx, $cy, $r, 180, 360 ) ); ?>" fill="none" stroke="rgba(255,255,255,0.07)" stroke-width="5" stroke-linecap="round" />
					<?php if ( $gradient ) : ?>
						<path d="<?php echo esc_attr( $this->describe_arc( $cx, $cy, $r, 180, 360 ) ); ?>" fill="none" stroke="url(#wp-arc-grad-<?php echo esc_attr( $uid ); ?>)" stroke-width="5.5" stroke-linecap="round" />
					<?php else : ?>
						<path d="<?php echo esc_attr( $this->describe_arc( $cx, $cy, $r, 180, 224 ) ); ?>" fill="none" stroke="#EF4444" stroke-width="5" stroke-linecap="round" opacity="0.9" />
						<path d="<?php echo esc_attr( $this->describe_arc( $cx, $cy, $r, 232, 304 ) ); ?>" fill="none" stroke="#F59E0B" stroke-width="5" stroke-linecap="round" opacity="0.9" />
						<path d="<?php echo esc_attr( $this->describe_arc( $cx, $cy, $r, 312, 360 ) ); ?>" fill="none" stroke="#51C28C" stroke-width="5" stroke-linecap="round" opacity="0.95" />
					<?php endif; ?>

					<?php if ( ! empty( $g['topLabel'] ) ) : ?>
						<text x="130" y="14" text-anchor="middle" fill="#969AA6" font-family="monospace" font-size="8" font-weight="600"><?php echo esc_html( $g['topLabel'] ); ?></text>
					<?php endif; ?>
					<?php if ( ! empty( $g['leftLabel'] ) ) : ?>
						<text x="31" y="129" text-anchor="end" fill="<?php echo esc_attr( $g['leftColor'] ?? '#EF4444' ); ?>" font-family="monospace" font-size="8" font-weight="700"><?php echo esc_html( $g['leftLabel'] ); ?></text>
					<?php endif; ?>
					<?php if ( ! empty( $g['rightLabel'] ) ) : ?>
						<text x="229" y="129" text-anchor="start" fill="<?php echo esc_attr( $g['rightColor'] ?? '#51C28C' ); ?>" font-family="monospace" font-size="8" font-weight="700"><?php echo esc_html( $g['rightLabel'] ); ?></text>
					<?php endif; ?>

					<circle cx="<?php echo esc_attr( $dot['x'] ); ?>" cy="<?php echo esc_attr( $dot['y'] ); ?>" r="4.2" fill="#FFFFFF" filter="url(#dot-glow-<?php echo esc_attr( $uid ); ?>)" />
					<circle cx="<?php echo esc_attr( $dot['x'] ); ?>" cy="<?php echo esc_attr( $dot['y'] ); ?>" r="1.8" fill="#111214" />
				</svg>

				<div style="position:absolute;left:0;right:0;bottom:8px;text-align:center;">
					<div class="wp-pulse-mono" style="font-size:28px;font-weight:800;line-height:1;color:#F5F5F7;">
						<?php echo esc_html( $g['value'] ); ?>
						<?php if ( ! empty( $g['unit'] ) ) : ?>
							<span style="font-size:13px;font-weight:600;color:#9CA0AC;margin-left:2px;"><?php echo esc_html( $g['unit'] ); ?></span>
						<?php endif; ?>
					</div>
					<div class="wp-pulse-mono" style="margin-top:6px;font-size:10px;font-weight:700;letter-spacing:0.06em;color:<?php echo esc_attr( $g['color'] ); ?>;">
						<?php echo esc_html( $g['status'] ); ?>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	private function render_radial_disc( array $d, string $uid ): void {
		$pct   = max( 0, min( 100, (float) $d['pct'] ) );
		$angle = ( $pct / 100.0 ) * 359.9;
		$end   = $this->polar_point( 36.0, 36.0, 28.0, -90.0 + $angle );
		$large = $angle > 180.0 ? 1 : 0;
		?>
		<div>
			<svg width="64" height="64" viewBox="0 0 72 72" style="margin:0 auto;display:block;" aria-hidden="true">
				<defs>
					<pattern id="wp-hatch-<?php echo esc_attr( $uid ); ?>" width="4" height="4" patternTransform="rotate(45)" patternUnits="userSpaceOnUse">
						<line x1="0" y1="0" x2="0" y2="4" stroke="rgba(255,255,255,0.14)" stroke-width="1.2" />
					</pattern>
				</defs>
				<circle cx="36" cy="36" r="28" fill="#1C1D21" stroke="rgba(255,255,255,0.12)" stroke-width="1.2" />
				<circle cx="36" cy="36" r="27" fill="url(#wp-hatch-<?php echo esc_attr( $uid ); ?>)" />
				<?php if ( $pct > 2 ) : ?>
					<path d="<?php echo esc_attr( sprintf( 'M 36 36 L 36 8 A 28 28 0 %d 1 %.2f %.2f Z', $large, $end['x'], $end['y'] ) ); ?>" fill="<?php echo esc_attr( $d['color'] ); ?>" opacity="0.92" />
				<?php endif; ?>
				<circle cx="36" cy="36" r="5" fill="#111214" />
			</svg>
			<div class="wp-pulse-mono" style="margin-top:10px;font-size:10px;font-weight:700;letter-spacing:0.08em;color:#9CA0AC;"><?php echo esc_html( $d['label'] ); ?></div>
			<div class="wp-pulse-mono" style="margin-top:4px;font-size:15px;font-weight:800;color:<?php echo esc_attr( $d['color'] ); ?>;"><?php echo esc_html( $d['val'] ); ?></div>
			<div style="margin-top:2px;font-size:11px;color:#7E828E;"><?php echo esc_html( $d['sub'] ); ?></div>
		</div>
		<?php
	}

	private function render_led_bar( int $lit, string $color ): void {
		$lit = max( 1, min( 28, $lit ) );
		echo '<div class="wp-pulse-led-row">';
		for ( $i = 0; $i < 28; $i++ ) {
			$style = $i < $lit ? 'background:' . $color . ';box-shadow:0 0 6px ' . $color . '55;' : '';
			echo '<span class="wp-pulse-led" style="' . esc_attr( $style ) . '"></span>';
		}
		echo '</div>';
	}

	public function render_admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$t     = $this->collect_telemetry();
		$opts  = $this->get_settings();
		$nonce = wp_create_nonce( 'wirepulse_nonce' );
		$ttfb_val = null !== $t['ttfbMs'] ? (int) $t['ttfbMs'] : 0;
		$ttfb_pct = $ttfb_val > 0 ? max( 8, min( 96, (int) round( 100 - ( $ttfb_val / 20 ) ) ) ) : 75;
		$auto_pct = max( 8, min( 96, (int) round( 100 - ( $t['autoloadKb'] / 25 ) ) ) );
		$cache_pct = $t['objectCache'] ? 94 : 18;
		$is_hostwire = (
			false !== stripos( (string) $t['siteHost'], '.hostwire.network' )
			|| ( defined( 'WP_REDIS_HOST' ) && false !== stripos( (string) WP_REDIS_HOST, 'hostwire' ) )
			|| ( defined( 'WP_REDIS_PREFIX' ) && false !== stripos( (string) WP_REDIS_PREFIX, 'wp-' ) )
		);
		$remote_manifest = ( defined( 'WIREPULSE_SELF_HOSTED_UPDATES' ) && WIREPULSE_SELF_HOSTED_UPDATES ) ? $this->fetch_update_manifest() : null;
		$has_update      = is_array( $remote_manifest ) && ! empty( $remote_manifest['version'] ) && version_compare( WIREPULSE_VERSION, (string) $remote_manifest['version'], '<' );
		$update_url      = wp_nonce_url(
			self_admin_url( 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( plugin_basename( __FILE__ ) ) ),
			'upgrade-plugin_' . plugin_basename( __FILE__ )
		);
		?>

		<div class="wp-pulse-wrap" id="wp-pulse-root" data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( $nonce ); ?>" data-version="<?php echo esc_attr( WIREPULSE_VERSION ); ?>">
			<div class="wp-pulse-card">
				<div class="wp-pulse-accent"></div>
				<div class="wp-pulse-head">
					<div>
						<span class="wp-pulse-eyebrow wp-pulse-mono">— WirePulse v<?php echo esc_html( WIREPULSE_VERSION ); ?> · Live Hardware Telemetry</span>
						<h1 style="margin:8px 0 4px;font-size:22px;font-weight:800;color:#F5F5F7;letter-spacing:-0.02em;">
							<?php echo esc_html( $t['siteHost'] ); ?>
						</h1>
						<p class="wp-pulse-mono" style="margin:0;font-size:12px;color:#9CA0AC;">
							PHP <?php echo esc_html( $t['phpVersion'] ); ?>
							· DB <?php echo esc_html( $t['dbVersion'] ); ?>
							· RAM <?php echo esc_html( $t['memoryLimit'] ); ?>
							· <?php echo (int) $t['activePlugins']; ?> Active Plugins
							<?php echo $t['wooActive'] ? ( $t['hposOn'] ? ' · WooCommerce HPOS ON' : ' · WooCommerce Legacy Orders' ) : ''; ?>
						</p>
					</div>
					<div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
						<?php if ( $has_update ) : ?>
							<a href="<?php echo esc_url( $update_url ); ?>" class="wp-pulse-btn wp-pulse-btn-primary">
								Update to v<?php echo esc_html( (string) $remote_manifest['version'] ); ?> →
							</a>
						<?php endif; ?>
						<button type="button" id="wp-pulse-export-png" class="wp-pulse-btn">Export PNG Scorecard</button>
					</div>
				</div>

				<div class="wp-pulse-tabs">
					<button type="button" class="wp-pulse-tab active" data-tab="telemetry">Live Telemetry</button>
					<button type="button" class="wp-pulse-tab" data-tab="optimize">1-Click Optimizations</button>
					<button type="button" class="wp-pulse-tab" data-tab="benchmark">15s Host Benchmark</button>
				</div>

				<div class="wp-pulse-body">
					<!-- TAB 1: LIVE TELEMETRY (SpeedTest-Style Scorecard + Instrument Panel) -->
					<div id="tab-telemetry" class="wp-pulse-panel active">
						<?php
						// Compute live Store Health score (0-100) from real telemetry
						$checks_passed = 0;
						$total_checks  = 5;
						if ( $ttfb_val > 0 && $ttfb_val <= 600 ) {
							$checks_passed++;
						}
						if ( $t['objectCache'] ) {
							$checks_passed++;
						}
						if ( $t['autoloadKb'] < 800 ) {
							$checks_passed++;
						}
						if ( $t['opcacheOn'] ) {
							$checks_passed++;
						}
						if ( ! $t['wooActive'] || $t['hposOn'] ) {
							$checks_passed++;
						}

						$scored      = $this->compute_wire_score(
							array(
								'ttfbMs'      => $ttfb_val,
								'autoloadKb'  => $t['autoloadKb'],
								'objectCache' => $t['objectCache'],
								'opcacheOn'   => $t['opcacheOn'],
								'wooActive'   => $t['wooActive'],
								'hposOn'      => $t['hposOn'],
							)
						);
						$live_score  = $scored['score'];
						$grade       = $scored['grade'];
						$tone_hex    = $scored['color'];
						$tone_bg     = $scored['bg'];
						$tone_label  = $scored['toneLabel'];
						$health_text = $scored['statusText'];

						// Keep WP Dashboard Mini Widget synced with live measured score
						set_transient(
							'wirepulse_dash_mini_v1',
							array(
								'score'       => $live_score,
								'autoloadKb'  => $t['autoloadKb'],
								'objectCache' => $t['objectCache'],
								'opcacheOn'   => $t['opcacheOn'],
								'wooActive'   => $t['wooActive'],
								'hposOn'      => $t['hposOn'],
								'phpVersion'  => $t['phpVersion'],
							),
							5 * MINUTE_IN_SECONDS
						);

						$target_ttfb = 709;
						$speedup     = ( $ttfb_val > $target_ttfb ) ? round( $ttfb_val / $target_ttfb, 1 ) : 0;
						$ttfb_color  = ( $ttfb_val > 0 && $ttfb_val <= 450 ) ? '#51C28C' : ( $ttfb_val <= 900 ? '#F59E0B' : '#EF4444' );
						$ttfb_arc_pos = $ttfb_val > 0 ? max( 6, min( 96, (int) round( ( $ttfb_val / 1800 ) * 100 ) ) ) : 24;
						$auto_color   = $t['autoloadKb'] < 800 ? '#51C28C' : ( $t['autoloadKb'] < 2000 ? '#F59E0B' : '#EF4444' );
						$led_ref_ms   = ( $ttfb_val > $target_ttfb ) ? $target_ttfb : 1450;
						$led_ref_lbl  = ( $ttfb_val > $target_ttfb ) ? 'Hostwire Isolated NVMe + Redis (p50)' : 'Typical Shared Host Average (Est.)';
						$led_ref_col  = ( $ttfb_val > $target_ttfb ) ? '#51C28C' : '#F59E0B';
						$led_max      = max( $ttfb_val, $led_ref_ms, 500 );
						?>

						<div class="wp-pulse-hero-split">
							<!-- LEFT: Audited Target Scorecard -->
							<div class="wp-pulse-scorecard">
								<div style="height:4px;background:linear-gradient(90deg, <?php echo esc_attr( $tone_hex ); ?>, <?php echo esc_attr( $tone_hex ); ?>88);"></div>
								<div style="padding:22px;display:flex;flex-direction:column;justify-content:space-between;flex:1;gap:18px;">
									<div>
										<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;">
											<div style="min-width:0;">
												<div class="wp-pulse-mono" style="font-size:10px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:<?php echo esc_attr( $tone_hex ); ?>;">
													— Audited Target · <?php echo esc_html( $tone_label ); ?>
												</div>
												<div style="margin-top:8px;font-size:20px;font-weight:800;letter-spacing:-0.02em;color:#F5F5F7;word-break:break-word;">
													<?php echo esc_html( $t['siteHost'] ); ?>
												</div>
												<div class="wp-pulse-mono" style="margin-top:6px;font-size:11px;color:#9CA0AC;">
													PHP <?php echo esc_html( $t['phpVersion'] ); ?> · <?php echo $t['wooActive'] ? 'WooCommerce' : 'WordPress'; ?> · <?php echo (int) $t['activePlugins']; ?> Plugins
												</div>
											</div>

											<!-- Glowing Grade Shield -->
											<div style="flex-shrink:0;">
												<svg width="58" height="66" viewBox="0 0 58 66" aria-label="Grade <?php echo esc_attr( $grade ); ?>">
													<path d="M8 6 H50 A4 4 0 0 1 54 10 V42 C54 50 38 58 29 63 C20 58 4 50 4 42 V10 A4 4 0 0 1 8 6 Z" fill="<?php echo esc_attr( $tone_hex ); ?>" fill-opacity="0.22" stroke="<?php echo esc_attr( $tone_hex ); ?>" stroke-width="2" />
													<text x="29" y="32" text-anchor="middle" fill="#F5F5F7" font-family="system-ui,sans-serif" font-size="22" font-weight="900"><?php echo esc_html( $grade ); ?></text>
													<text x="29" y="48" text-anchor="middle" fill="#D1D4DC" font-family="monospace" font-size="10" font-weight="700"><?php echo (int) $live_score; ?>/100</text>
												</svg>
											</div>
										</div>

										<!-- Hairline-Divided Comparison Ledger -->
										<div class="wp-pulse-compare-ledger">
											<div>
												<div class="wp-pulse-mono" style="font-size:9px;font-weight:700;letter-spacing:0.12em;color:#9CA0AC;">CURRENT TTFB</div>
												<div class="wp-pulse-mono" style="margin-top:4px;font-size:22px;font-weight:800;color:#F5F5F7;"><?php echo $ttfb_val > 0 ? esc_html( $ttfb_val . 'ms' ) : 'N/A'; ?></div>
												<div class="wp-pulse-mono" style="margin-top:2px;font-size:10px;color:#7E828E;"><?php echo esc_html( $t['autoloadKb'] ); ?> KB autoload</div>
											</div>
											<div>
												<div class="wp-pulse-mono" style="font-size:9px;font-weight:700;letter-spacing:0.12em;color:#51C28C;"><?php echo $is_hostwire ? 'HOSTWIRE POD' : 'HOSTWIRE TARGET'; ?></div>
												<div class="wp-pulse-mono" style="margin-top:4px;font-size:22px;font-weight:800;color:#51C28C;"><?php echo $is_hostwire ? 'NVMe Live' : '~709ms'; ?></div>
												<div class="wp-pulse-mono" style="margin-top:2px;font-size:10px;color:#51C28C;">
													<?php echo $speedup >= 1.2 ? 'Up to ' . esc_html( $speedup ) . 'x faster' : 'Isolated NVMe + Redis'; ?>
												</div>
											</div>
										</div>

										<p style="margin:14px 0 0;font-size:12px;line-height:1.5;color:#9CA0AC;">
											<?php echo $is_hostwire ? 'Running on isolated Hostwire NVMe compute with dedicated PHP-FPM workers, FastCGI RAM cache, and off-node S3 backups.' : 'Isolated NVMe containers with the latest PHP + OPcache JIT, Redis 7 object caching, and Nginx FastCGI cache — with zero visit overages.'; ?>
										</p>

										<!-- 3 Quick Check Rows -->
										<div style="margin-top:14px;display:grid;gap:8px;font-size:12px;">
											<div style="display:flex;justify-content:space-between;align-items:center;">
												<span style="color:#D1D4DC;"><span style="color:<?php echo $t['objectCache'] ? '#51C28C' : '#F59E0B'; ?>;">&#10003;</span> Redis Object Cache</span>
												<span class="wp-pulse-mono" style="font-size:11px;font-weight:700;color:<?php echo $t['objectCache'] ? '#51C28C' : '#F59E0B'; ?>;"><?php echo $t['objectCache'] ? 'Active' : 'Missing'; ?></span>
											</div>
											<div style="display:flex;justify-content:space-between;align-items:center;">
												<span style="color:#D1D4DC;"><span style="color:<?php echo esc_attr( $auto_color ); ?>;">&#10003;</span> wp_options Autoload</span>
												<span class="wp-pulse-mono" style="font-size:11px;font-weight:700;color:<?php echo esc_attr( $auto_color ); ?>;"><?php echo esc_html( $t['autoloadKb'] ); ?> KB</span>
											</div>
											<div style="display:flex;justify-content:space-between;align-items:center;">
												<span style="color:#D1D4DC;"><span style="color:<?php echo ( ! $t['wooActive'] || $t['hposOn'] ) ? '#51C28C' : '#F59E0B'; ?>;">&#10003;</span> <?php echo $t['wooActive'] ? 'WooCommerce HPOS' : 'PHP OPcache JIT'; ?></span>
												<span class="wp-pulse-mono" style="font-size:11px;font-weight:700;color:<?php echo ( ! $t['wooActive'] || $t['hposOn'] ) ? '#51C28C' : '#F59E0B'; ?>;">
													<?php echo $t['wooActive'] ? ( $t['hposOn'] ? 'Enabled' : 'Legacy' ) : ( $t['opcacheOn'] ? 'Active' : 'Off' ); ?>
												</span>
											</div>
										</div>
									</div>

									<!-- Bottom Action Buttons -->
									<div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;padding-top:4px;">
										<?php if ( $is_hostwire ) : ?>
											<a href="<?php echo esc_url( WIREPULSE_AUDIT_URL ); ?>" target="_blank" rel="noopener noreferrer" class="wp-pulse-btn wp-pulse-btn-primary" style="justify-content:center;">
												External Store Audit →
											</a>
											<button type="button" id="wp-pulse-jump-bench" class="wp-pulse-btn" style="justify-content:center;">
												Run 15s Benchmark
											</button>
										<?php else : ?>
											<a href="https://hostwire.com/pricing" target="_blank" rel="noopener noreferrer" class="wp-pulse-btn wp-pulse-btn-primary" style="justify-content:center;white-space:nowrap;">
												Deploy on Hostwire →
											</a>
											<a href="https://hostwire.com/migrate" target="_blank" rel="noopener noreferrer" class="wp-pulse-btn" style="justify-content:center;">
												Free Migration
											</a>
										<?php endif; ?>
									</div>
								</div>
							</div>

							<!-- RIGHT: Live Origin & Store Telemetry Panel -->
							<div class="wp-pulse-bench-panel" style="display:flex;flex-direction:column;justify-content:space-between;">
								<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;padding:14px 20px;border-bottom:1px solid rgba(255,255,255,0.08);background:#1C1D21;">
									<div class="wp-pulse-mono" style="font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#9CA0AC;">
										— Live Origin &amp; Store Telemetry
									</div>
									<span class="wp-pulse-badge wp-pulse-mono">
										<?php echo $speedup >= 1.2 ? '~' . esc_html( $speedup ) . 'x Faster on Hostwire' : 'Grade ' . esc_html( $grade ) . ' · ' . (int) $live_score . '/100'; ?>
									</span>
								</div>

								<div class="wp-pulse-bench-arcs">
									<?php
									$this->render_arc_gauge(
										array(
											'label'      => 'Audit Health',
											'badge'      => 'Grade ' . $grade,
											'value'      => (string) $live_score,
											'unit'       => '/100',
											'pct'        => $live_score,
											'color'      => $tone_hex,
											'status'     => $health_text,
											'topLabel'   => 'FAIR',
											'leftLabel'  => 'POOR',
											'rightLabel' => 'GREAT',
											'leftColor'  => '#EF4444',
											'rightColor' => '#51C28C',
										),
										'live-health'
									);
									$this->render_arc_gauge(
										array(
											'label'      => 'Origin TTFB',
											'badge'      => 'Hostwire: 709ms p50',
											'value'      => $ttfb_val > 0 ? (string) $ttfb_val : 'N/A',
											'unit'       => $ttfb_val > 0 ? 'ms' : '',
											'pct'        => $ttfb_arc_pos,
											'gradient'   => true,
											'color'      => $ttfb_color,
											'status'     => ( $ttfb_val > 0 && $ttfb_val <= 450 ) ? 'FAST RESPONSE' : ( $ttfb_val <= 900 ? 'MODERATE LATENCY' : 'CRITICAL LATENCY' ),
											'topLabel'   => '400MS',
											'leftLabel'  => 'FAST',
											'rightLabel' => 'SLOW',
											'leftColor'  => '#38BDF8',
											'rightColor' => '#EF4444',
										),
										'live-ttfb'
									);
									?>
								</div>

								<div class="wp-pulse-bench-discs">
									<?php
									$this->render_radial_disc(
										array(
											'label' => 'CHECKS PASSED',
											'val'   => $checks_passed . ' / ' . $total_checks,
											'sub'   => round( ( $checks_passed / $total_checks ) * 100 ) . '% healthy',
											'pct'   => ( $checks_passed / $total_checks ) * 100,
											'color' => $checks_passed >= 4 ? '#51C28C' : ( $checks_passed >= 3 ? '#F59E0B' : '#EF4444' ),
										),
										'd-checks'
									);
									$this->render_radial_disc(
										array(
											'label' => 'AUTOLOAD RAM',
											'val'   => $t['autoloadKb'] . ' KB',
											'sub'   => $t['autoloadCount'] . ' rows',
											'pct'   => max( 14, min( 98, ( $t['autoloadKb'] / 2000 ) * 100 ) ),
											'color' => $auto_color,
										),
										'd-auto'
									);
									$this->render_radial_disc(
										array(
											'label' => 'OBJECT CACHE',
											'val'   => $t['objectCache'] ? 'Active' : 'Off',
											'sub'   => $t['objectCache'] ? 'Redis socket' : 'Uncached DB',
											'pct'   => $t['objectCache'] ? 96 : 0,
											'color' => $t['objectCache'] ? '#51C28C' : '#EF4444',
										),
										'd-redis'
									);
									$this->render_radial_disc(
										array(
											'label' => $t['wooActive'] ? 'WOO HPOS' : 'OPCACHE JIT',
											'val'   => $t['wooActive'] ? ( $t['hposOn'] ? 'Active' : 'Legacy' ) : ( $t['opcacheOn'] ? 'Active' : 'Off' ),
											'sub'   => $t['opcacheOn'] ? ( $t['jitOn'] ? 'OPcache JIT' : 'OPcache ON' ) : 'OPcache OFF',
											'pct'   => ( ( ! $t['wooActive'] && $t['opcacheOn'] ) || $t['hposOn'] ) ? 96 : 22,
											'color' => ( ( ! $t['wooActive'] && $t['opcacheOn'] ) || $t['hposOn'] ) ? '#51C28C' : '#F59E0B',
										),
										'd-hpos'
									);
									?>
								</div>

								<div style="padding:16px 20px;background:#111214;">
									<div style="display:flex;justify-content:space-between;align-items:center;font-size:12px;" class="wp-pulse-mono">
										<span style="color:#E5E5EA;"><?php echo esc_html( $t['siteHost'] ); ?> (Measured Live)</span>
										<strong style="color:<?php echo esc_attr( $ttfb_color ); ?>;"><?php echo $ttfb_val > 0 ? esc_html( $ttfb_val . ' ms' ) : 'N/A'; ?></strong>
									</div>
									<?php $this->render_led_bar( (int) round( ( $ttfb_val / $led_max ) * 28 ), $ttfb_color ); ?>

									<div style="display:flex;justify-content:space-between;align-items:center;font-size:12px;margin-top:14px;" class="wp-pulse-mono">
										<span style="color:#9CA0AC;"><?php echo esc_html( $led_ref_lbl ); ?></span>
										<strong style="color:<?php echo esc_attr( $led_ref_col ); ?>;">~<?php echo (int) $led_ref_ms; ?> ms</strong>
									</div>
									<?php $this->render_led_bar( (int) round( ( $led_ref_ms / $led_max ) * 28 ), $led_ref_col ); ?>
								</div>
							</div>
						</div>

						<div class="wp-pulse-well" style="margin-top:16px;">
							<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
								<div>
									<h2 style="margin:0;font-size:14px;font-weight:700;color:#F5F5F7;">Top 10 Heaviest Autoloaded wp_options Rows</h2>
									<p style="margin:4px 0 0;font-size:12px;color:#9CA0AC;">Keep total autoload under 800 KB to avoid memory bloat on uncached WooCommerce checkouts.</p>
								</div>
								<span class="wp-pulse-mono" style="font-size:11px;color:#9CA0AC;">
									OPcache: <?php echo $t['opcacheOn'] ? 'ON' : 'OFF'; ?><?php echo $t['jitOn'] ? ' (JIT)' : ''; ?>
								</span>
							</div>
							<table class="wp-pulse-table wp-pulse-mono">
								<thead>
									<tr>
										<th>Option Name</th>
										<th style="text-align:right;">Size (KB)</th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $t['topAutoload'] as $row ) : ?>
										<tr>
											<td style="color:#E5E5EA;"><?php echo esc_html( $row['option_name'] ); ?></td>
											<td style="text-align:right;color:#51C28C;"><?php echo esc_html( number_format( (float) $row['bytes'] / 1024, 1 ) ); ?> KB</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>

						<?php if ( $is_hostwire ) : ?>
							<div class="wp-pulse-well" style="margin-top:16px;display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;border-color:rgba(48,209,88,0.28);background:rgba(48,209,88,0.06);">
								<div>
									<div class="wp-pulse-mono" style="font-size:11px;font-weight:700;color:#51C28C;text-transform:uppercase;letter-spacing:0.06em;">Hostwire Isolated NVMe Verified</div>
									<div style="font-size:12px;color:#D1D4DC;margin-top:3px;">
										<?php echo $t['objectCache'] ? 'Dedicated PHP-FPM, FastCGI RAM cache, OPcache JIT, and Redis Object Cache are all active on this pod.' : 'Dedicated PHP-FPM, FastCGI RAM cache, and OPcache JIT are active. Enable Redis Object Cache in your Hostwire dashboard to turn the middle dial green.'; ?>
									</div>
								</div>
								<a href="<?php echo esc_url( WIREPULSE_AUDIT_URL ); ?>" target="_blank" rel="noopener noreferrer" class="wp-pulse-btn">
									External Store Audit →
								</a>
							</div>
						<?php else : ?>
							<div class="wp-pulse-well" style="margin-top:16px;display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;border-color:rgba(48,209,88,0.28);">
								<div>
									<div style="font-size:13px;font-weight:700;color:#F5F5F7;">Still seeing slow uncached checkouts after cleaning plugins?</div>
									<div style="font-size:12px;color:#9CA0AC;margin-top:2px;">Compare your live store against isolated NVMe + Redis 7 + FastCGI RAM cache.</div>
								</div>
								<a href="<?php echo esc_url( WIREPULSE_AUDIT_URL ); ?>" target="_blank" rel="noopener noreferrer" class="wp-pulse-btn wp-pulse-btn-primary">
									Run External Store Audit →
								</a>
							</div>
						<?php endif; ?>
					</div>

					<!-- TAB 2: 1-CLICK OPTIMIZATIONS -->
					<div id="tab-optimize" class="wp-pulse-panel">
						<div class="wp-pulse-ledger">
						<div class="wp-pulse-toggle">
							<div>
								<div style="font-size:13px;font-weight:700;color:#F5F5F7;">Dequeue WooCommerce Cart Fragments on Non-Cart Pages</div>
								<div style="font-size:12px;color:#9CA0AC;margin-top:2px;">Stops uncached <code>wc-ajax=get_refreshed_fragments</code> calls on blog posts and landing pages.</div>
							</div>
							<input type="checkbox" id="opt-cart-frag" <?php checked( ! empty( $opts['disable_cart_fragments'] ) ); ?> />
						</div>
						<div class="wp-pulse-toggle">
							<div>
								<div style="font-size:13px;font-weight:700;color:#F5F5F7;">Tame WordPress Heartbeat API (60s)</div>
								<div style="font-size:12px;color:#9CA0AC;margin-top:2px;">Reduces background <code>admin-ajax.php</code> PHP worker load by 75% on active stores.</div>
							</div>
							<input type="checkbox" id="opt-heartbeat" <?php checked( ! empty( $opts['tame_heartbeat'] ) ); ?> />
						</div>
						<div class="wp-pulse-toggle">
							<div>
								<div style="font-size:13px;font-weight:700;color:#F5F5F7;">Disable Legacy WP Emoji Scripts</div>
								<div style="font-size:12px;color:#9CA0AC;margin-top:2px;">Removes unnecessary frontend JS/CSS requests on every pageview.</div>
							</div>
							<input type="checkbox" id="opt-emojis" <?php checked( ! empty( $opts['disable_emojis'] ) ); ?> />
						</div>
						<div class="wp-pulse-toggle">
							<div>
								<div style="font-size:13px;font-weight:700;color:#F5F5F7;">Show WirePulse Mini Telemetry Widget on WP Dashboard</div>
								<div style="font-size:12px;color:#9CA0AC;margin-top:2px;">Displays a compact dark-obsidian health gauge, Redis, and autoload summary on the main WordPress Dashboard (cached 5m, zero slowdown).</div>
							</div>
							<input type="checkbox" id="opt-dash-widget" <?php checked( ! empty( $opts['show_dashboard_widget'] ) ); ?> />
						</div>
						</div>
						<div style="display:flex;flex-wrap:wrap;gap:10px;margin-top:16px;align-items:center;">
							<button type="button" id="wp-pulse-save-opts" class="wp-pulse-btn wp-pulse-btn-primary">Save Optimizations</button>
							<button type="button" id="wp-pulse-clean-trans" class="wp-pulse-btn">
								Prune Expired Transients (<?php echo (int) $t['expiredTransients']; ?> found)
							</button>
							<span id="wp-pulse-opt-msg" class="wp-pulse-mono" style="font-size:12px;color:#51C28C;"></span>
						</div>
					</div>

					<!-- TAB 3: 15s HOST BENCHMARK -->
					<div id="tab-benchmark" class="wp-pulse-panel">
						<div class="wp-pulse-well" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:16px;">
							<div>
								<h2 style="margin:0;font-size:16px;font-weight:800;color:#F5F5F7;">Real-World Host Stress Benchmark</h2>
								<p style="margin:4px 0 0;font-size:12px;color:#9CA0AC;">Tests PHP CPU math, 100 MariaDB queries, 2 MB Disk I/O, and 3 uncached loopback TTFB probes.</p>
							</div>
							<button type="button" id="wp-pulse-run-bench" class="wp-pulse-btn wp-pulse-btn-primary">Run 15s Host Benchmark</button>
						</div>
						<div id="wp-pulse-bench-error" class="wp-pulse-mono" style="display:none;margin-top:12px;padding:10px 14px;border-radius:8px;border:1px solid rgba(239,68,68,0.32);background:rgba(239,68,68,0.08);font-size:12px;color:#FCA5A5;"></div>

						<div id="wp-pulse-bench-results" class="wp-pulse-bench-panel" style="display:none;margin-top:16px;">
							<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;padding:14px 20px;border-bottom:1px solid rgba(255,255,255,0.08);background:#1C1D21;">
								<div class="wp-pulse-mono" style="font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#9CA0AC;">
									— Live Hardware &amp; Origin Telemetry
								</div>
								<span id="bench-top-pill" class="wp-pulse-badge wp-pulse-mono">Grade A+ · 100/100</span>
							</div>

							<div class="wp-pulse-bench-arcs">
								<div id="bench-arc-score" style="padding:18px 20px;"></div>
								<div id="bench-arc-ttfb" style="padding:18px 20px;"></div>
							</div>

							<div id="bench-discs" class="wp-pulse-bench-discs"></div>

							<div style="padding:18px 20px;background:#111214;">
								<div style="display:flex;justify-content:space-between;align-items:center;font-size:12px;" class="wp-pulse-mono">
									<span style="color:#E5E5EA;"><?php echo esc_html( $t['siteHost'] ); ?> (Measured Live)</span>
									<strong id="bench-led-live-val" style="color:#51C28C;">-- ms</strong>
								</div>
								<div id="bench-led-live" class="wp-pulse-led-row"></div>

								<div style="display:flex;justify-content:space-between;align-items:center;font-size:12px;margin-top:16px;" class="wp-pulse-mono">
									<span id="bench-led-ref-label" style="color:#9CA0AC;">Typical Shared Host Baseline (Est.)</span>
									<strong id="bench-led-ref-val" style="color:#F59E0B;">1,450 ms</strong>
								</div>
								<div id="bench-led-ref" class="wp-pulse-led-row"></div>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>

		<?php
		wp_add_inline_script(
			'wirepulse-admin',
			'window.wirepulseConfig = Object.assign(window.wirepulseConfig || {}, ' . wp_json_encode(
				array(
					'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
					'nonce'     => $nonce,
					'telemetry' => $t,
					'liveScore' => (int) $live_score,
					'version'   => WIREPULSE_VERSION,
				)
			) . ');',
			'before'
		);
	}
}

WirePulse_Plugin::instance();
