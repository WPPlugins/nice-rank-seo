<?php
/**
 * Plugin Name:       Nice Rank SEO
 * Description:       Search titles, structured data, redirects, local business details, a page-by-page task list and form leads. Works alone or with Nice Rank.
 * Version:           1.2.10
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Nice Rank
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nice-rank-seo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NRSEO_VERSION', '1.2.10' );
define( 'NRSEO_DB_VERSION', '2' );
define( 'NRSEO_FILE', __FILE__ );
define( 'NRSEO_DIR', plugin_dir_path( __FILE__ ) );
define( 'NRSEO_URL', plugin_dir_url( __FILE__ ) );

require_once NRSEO_DIR . 'includes/class-nrseo-api.php';
require_once NRSEO_DIR . 'includes/class-nrseo-connect.php';
require_once NRSEO_DIR . 'includes/class-nrseo-leads.php';
require_once NRSEO_DIR . 'includes/class-nrseo-capture.php';
require_once NRSEO_DIR . 'includes/class-nrseo-seo.php';
require_once NRSEO_DIR . 'includes/class-nrseo-heartbeat.php';
require_once NRSEO_DIR . 'includes/class-nrseo-frontend.php';
require_once NRSEO_DIR . 'includes/class-nrseo-drafts.php';
require_once NRSEO_DIR . 'includes/class-nrseo-social.php';
require_once NRSEO_DIR . 'includes/class-nrseo-robots.php';
require_once NRSEO_DIR . 'includes/class-nrseo-redirects.php';
require_once NRSEO_DIR . 'includes/class-nrseo-local.php';
require_once NRSEO_DIR . 'includes/class-nrseo-import.php';
require_once NRSEO_DIR . 'includes/class-nrseo-integrations.php';
require_once NRSEO_DIR . 'includes/class-nrseo-welcome.php';
if ( is_admin() ) {
	require_once NRSEO_DIR . 'includes/class-nrseo-ui.php';
	require_once NRSEO_DIR . 'includes/class-nrseo-admin.php';
}

/** Plugin settings with defaults filled in. */
function nrseo_settings() {
	$defaults = array(
		'capture'        => array(
			'cf7'         => 1,
			'wpforms'     => 1,
			'gravity'     => 1,
			'elementor'   => 1,
			'fluent'      => 1,
			'woocommerce' => 0,
		),
		'retention_days' => 0,
		'attribution'    => 1,
		'standalone'     => 0,
		'notify_email'   => '',
	);
	$saved    = get_option( 'nrseo_settings', array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	$out            = array_merge( $defaults, $saved );
	$out['capture'] = array_merge( $defaults['capture'], isset( $saved['capture'] ) && is_array( $saved['capture'] ) ? $saved['capture'] : array() );
	return $out;
}

/**
 * True when the site owner chose to use the plugin without Nice Rank and the site is not connected.
 * Connecting always wins: a connected site is never treated as standalone.
 */
function nrseo_standalone() {
	return ! empty( nrseo_settings()['standalone'] ) && ! NRSEO_Connect::is_connected() && ! NRSEO_Connect::needs_reconnect();
}

/** Creates or updates the plugin's two tables. */
/**
 * The HTML the plugin's own screens are allowed to print. Markup built from several escaped parts is passed
 * through wp_kses() with this list as it is printed, so nothing outside the list can reach the page.
 */
function nrseo_allowed_html() {
	static $allowed = null;
	if ( null !== $allowed ) {
		return $allowed;
	}
	$any = array(
		'class'            => true,
		'id'               => true,
		'style'            => true,
		'title'            => true,
		'hidden'           => true,
		'role'             => true,
		'tabindex'         => true,
		'data-*'           => true,
		'aria-label'       => true,
		'aria-hidden'      => true,
		'aria-current'     => true,
		'aria-selected'    => true,
		'aria-controls'    => true,
		'aria-pressed'     => true,
		'aria-expanded'    => true,
		'aria-describedby' => true,
		'aria-labelledby'  => true,
		'aria-live'        => true,
	);
	$tags = array(
		'div'      => array(),
		'span'     => array(),
		'p'        => array(),
		'strong'   => array(),
		'b'        => array(),
		'em'       => array(),
		'i'        => array(),
		'small'    => array(),
		'br'       => array(),
		'code'     => array(),
		'pre'      => array(),
		'h1'       => array(),
		'h2'       => array(),
		'h3'       => array(),
		'h4'       => array(),
		'ul'       => array(),
		'ol'       => array(),
		'li'       => array(),
		'header'   => array(),
		'footer'   => array(),
		'section'  => array(),
		'nav'      => array(),
		'aside'    => array(),
		'main'     => array(),
		'template' => array(),
		'summary'  => array(),
		'fieldset' => array(),
		'legend'   => array(),
		'tbody'    => array(),
		'thead'    => array(),
		'tr'       => array(),
		'table'    => array(),
		'details'  => array( 'open' => true ),
		'time'     => array( 'datetime' => true ),
		'th'       => array(
			'scope'   => true,
			'colspan' => true,
		),
		'td'       => array( 'colspan' => true ),
		'a'        => array(
			'href'   => true,
			'target' => true,
			'rel'    => true,
		),
		'img'      => array(
			'src'    => true,
			'alt'    => true,
			'width'  => true,
			'height' => true,
		),
		'label'    => array( 'for' => true ),
		'form'     => array(
			'method'  => true,
			'action'  => true,
			'enctype' => true,
		),
		'button'   => array(
			'type'     => true,
			'name'     => true,
			'value'    => true,
			'disabled' => true,
		),
		'input'    => array(
			'type'         => true,
			'name'         => true,
			'value'        => true,
			'checked'      => true,
			'placeholder'  => true,
			'required'     => true,
			'autocomplete' => true,
			'accept'       => true,
			'min'          => true,
			'max'          => true,
			'step'         => true,
			'disabled'     => true,
			'readonly'     => true,
		),
		'select'   => array(
			'name'     => true,
			'required' => true,
		),
		'option'   => array(
			'value'    => true,
			'selected' => true,
		),
		'textarea' => array(
			'name'        => true,
			'rows'        => true,
			'cols'        => true,
			'placeholder' => true,
		),
		'svg'      => array(
			'width'           => true,
			'height'          => true,
			'viewbox'         => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'focusable'       => true,
			'xmlns'           => true,
		),
		'path'     => array(
			'd'    => true,
			'fill' => true,
		),
		'rect'     => array(
			'x'      => true,
			'y'      => true,
			'width'  => true,
			'height' => true,
			'rx'     => true,
		),
		'circle'   => array(
			'cx' => true,
			'cy' => true,
			'r'  => true,
		),
		'line'     => array(
			'x1' => true,
			'y1' => true,
			'x2' => true,
			'y2' => true,
		),
		'polyline' => array( 'points' => true ),
		'polygon'  => array( 'points' => true ),
		// The label a chart point shows on hover.
		'title'    => array(),
		'text'     => array(
			'x'           => true,
			'y'           => true,
			'text-anchor' => true,
		),
	);
	$allowed = array();
	foreach ( $tags as $tag => $own ) {
		$allowed[ $tag ] = $own + $any;
	}
	return $allowed;
}

function nrseo_install_tables() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset = $wpdb->get_charset_collate();
	dbDelta(
		"CREATE TABLE {$wpdb->prefix}nrseo_leads (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uid char(32) NOT NULL,
  created_gmt datetime NOT NULL,
  source varchar(40) NOT NULL DEFAULT '',
  form_id varchar(60) NOT NULL DEFAULT '',
  form_name varchar(190) NOT NULL DEFAULT '',
  name varchar(200) NOT NULL DEFAULT '',
  email varchar(190) NOT NULL DEFAULT '',
  phone varchar(40) NOT NULL DEFAULT '',
  message text NULL,
  fields longtext NULL,
  page_url varchar(500) NOT NULL DEFAULT '',
  landing_url varchar(500) NOT NULL DEFAULT '',
  referrer varchar(500) NOT NULL DEFAULT '',
  utm text NULL,
  email_opt_in tinyint(1) NOT NULL DEFAULT 0,
  consent_text text NULL,
  status varchar(20) NOT NULL DEFAULT 'pending',
  attempts smallint(5) unsigned NOT NULL DEFAULT 0,
  last_error varchar(255) NOT NULL DEFAULT '',
  next_attempt_gmt datetime NULL,
  sent_gmt datetime NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uid (uid),
  KEY status_next (status,next_attempt_gmt),
  KEY email (email),
  KEY created_gmt (created_gmt)
) $charset;"
	);
	dbDelta(
		"CREATE TABLE {$wpdb->prefix}nrseo_links (
  source_id bigint(20) unsigned NOT NULL,
  target_id bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (source_id,target_id),
  KEY target_id (target_id)
) $charset;"
	);
	dbDelta(
		"CREATE TABLE {$wpdb->prefix}nrseo_redirects (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  source varchar(500) NOT NULL DEFAULT '',
  source_key char(32) NOT NULL,
  target varchar(1000) NOT NULL DEFAULT '',
  type smallint(5) unsigned NOT NULL DEFAULT 301,
  enabled tinyint(1) NOT NULL DEFAULT 1,
  auto tinyint(1) NOT NULL DEFAULT 0,
  hits bigint(20) unsigned NOT NULL DEFAULT 0,
  last_hit_gmt datetime NULL,
  created_gmt datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY source_key (source_key)
) $charset;"
	);
	dbDelta(
		"CREATE TABLE {$wpdb->prefix}nrseo_404 (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  path varchar(500) NOT NULL DEFAULT '',
  path_key char(32) NOT NULL,
  hits bigint(20) unsigned NOT NULL DEFAULT 1,
  last_seen_gmt datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY path_key (path_key),
  KEY last_seen_gmt (last_seen_gmt)
) $charset;"
	);
	update_option( 'nrseo_db_version', NRSEO_DB_VERSION, false );
}

function nrseo_schedule_events() {
	if ( ! wp_next_scheduled( 'nrseo_sync_leads' ) ) {
		wp_schedule_event( time() + 60, 'nrseo_15min', 'nrseo_sync_leads' );
	}
	if ( ! wp_next_scheduled( 'nrseo_daily' ) ) {
		wp_schedule_event( time() + 300, 'daily', 'nrseo_daily' );
	}
}

add_filter(
	'cron_schedules',
	function ( $schedules ) {
		$schedules['nrseo_15min'] = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 15 minutes (Nice Rank)', 'nice-rank-seo' ),
		);
		return $schedules;
	}
);

register_activation_hook(
	__FILE__,
	function () {
		nrseo_install_tables();
		nrseo_schedule_events();
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		foreach ( array( 'nrseo_sync_leads', 'nrseo_daily', 'nrseo_scan_batch', 'nrseo_social_send' ) as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( get_option( 'nrseo_db_version' ) !== NRSEO_DB_VERSION ) {
			nrseo_install_tables();
		}
		NRSEO_Connect::init();
		NRSEO_Leads::init();
		NRSEO_Capture::init();
		NRSEO_Seo::init();
		NRSEO_Heartbeat::init();
		NRSEO_Frontend::init();
		NRSEO_Drafts::init();
		NRSEO_Social::init();
		NRSEO_Robots::init();
		NRSEO_Redirects::init();
		NRSEO_Local::init();
		NRSEO_Import::init();
		NRSEO_Integrations::init();
		if ( is_admin() ) {
			NRSEO_Admin::init();
			NRSEO_Welcome::init();
		}
	}
);

add_action(
	'init',
	function () {
		nrseo_schedule_events();
	}
);
