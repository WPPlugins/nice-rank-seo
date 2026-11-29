<?php
/**
 * Integrations: Google Analytics, Google Tag Manager and the search engine verification codes.
 *
 * Nothing is added to the site until an id or a code is saved in Settings › Integrations. When Site Kit by
 * Google is active and already places the same Analytics or Tag Manager tag, this plugin leaves that tag to it,
 * so a visit is never counted twice.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NRSEO_Integrations {

	const OPTION = 'nrseo_integrations';

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_head', array( __CLASS__, 'verification_tags' ), 1 );
		add_action( 'wp_body_open', array( __CLASS__, 'tag_manager_noscript' ), 1 );
		add_action( 'admin_post_nrseo_save_integrations', array( __CLASS__, 'save' ) );
	}

	public static function options() {
		$o = get_option( self::OPTION, array() );
		$o = is_array( $o ) ? $o : array();
		return array(
			'ga4'         => isset( $o['ga4'] ) ? (string) $o['ga4'] : '',
			'gtm'         => isset( $o['gtm'] ) ? (string) $o['gtm'] : '',
			'google'      => isset( $o['google'] ) ? (string) $o['google'] : '',
			'bing'        => isset( $o['bing'] ) ? (string) $o['bing'] : '',
			'skip_admins' => isset( $o['skip_admins'] ) ? (int) (bool) $o['skip_admins'] : 1,
		);
	}

	// ---- Site Kit by Google ----

	public static function site_kit_active() {
		return defined( 'GOOGLESITEKIT_VERSION' );
	}

	/**
	 * What Site Kit has connected on this site, read from its own settings.
	 *
	 * @return array { analytics: string, analytics_tag: bool, tag_manager: string, tag_manager_tag: bool, search_console: string }
	 */
	public static function site_kit() {
		$out = array(
			'analytics'       => '',
			'analytics_tag'   => false,
			'tag_manager'     => '',
			'tag_manager_tag' => false,
			'search_console'  => '',
		);
		if ( ! self::site_kit_active() ) {
			return $out;
		}
		$ga  = get_option( 'googlesitekit_analytics-4_settings' );
		$gtm = get_option( 'googlesitekit_tagmanager_settings' );
		$sc  = get_option( 'googlesitekit_search-console_settings' );
		if ( is_array( $ga ) && ! empty( $ga['measurementID'] ) ) {
			$out['analytics']     = sanitize_text_field( (string) $ga['measurementID'] );
			$out['analytics_tag'] = ! isset( $ga['useSnippet'] ) || ! empty( $ga['useSnippet'] );
		}
		if ( is_array( $gtm ) && ! empty( $gtm['containerID'] ) ) {
			$out['tag_manager']     = sanitize_text_field( (string) $gtm['containerID'] );
			$out['tag_manager_tag'] = ! isset( $gtm['useSnippet'] ) || ! empty( $gtm['useSnippet'] );
		}
		if ( is_array( $sc ) && ! empty( $sc['propertyID'] ) ) {
			$out['search_console'] = sanitize_text_field( (string) $sc['propertyID'] );
		}
		return $out;
	}

	// ---- What is added to the site ----

	/** True for a visit that should not be measured: a signed-in editor or administrator, when that is switched on. */
	private static function skip_visit() {
		return self::options()['skip_admins'] && is_user_logged_in() && current_user_can( 'edit_posts' );
	}

	/** The Analytics id this plugin should place, or '' when there is none or Site Kit already places one. */
	public static function analytics_id() {
		$id = self::options()['ga4'];
		return '' !== $id && ! self::site_kit()['analytics_tag'] ? $id : '';
	}

	/** The Tag Manager id this plugin should place, or '' when there is none or Site Kit already places one. */
	public static function tag_manager_id() {
		$id = self::options()['gtm'];
		return '' !== $id && ! self::site_kit()['tag_manager_tag'] ? $id : '';
	}

	public static function enqueue() {
		if ( self::skip_visit() ) {
			return;
		}
		$ga = self::analytics_id();
		if ( '' !== $ga ) {
			// Google's own tag, loaded from Google as Analytics requires. See "External services" in readme.txt.
			wp_enqueue_script( 'nrseo-gtag', 'https://www.googletagmanager.com/gtag/js?id=' . rawurlencode( $ga ), array(), NRSEO_VERSION, array( 'strategy' => 'async' ) );
			wp_add_inline_script( 'nrseo-gtag', 'window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag("js",new Date());gtag("config",' . wp_json_encode( $ga ) . ');', 'before' );
		}
		$gtm = self::tag_manager_id();
		if ( '' !== $gtm ) {
			// Tag Manager's standard loader. The handle has no file of its own; the loader fetches gtm.js from Google.
			wp_register_script( 'nrseo-gtm', false, array(), NRSEO_VERSION, false );
			wp_enqueue_script( 'nrseo-gtm' );
			wp_add_inline_script( 'nrseo-gtm', '(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({"gtm.start":new Date().getTime(),event:"gtm.js"});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!="dataLayer"?"&l="+l:"";j.async=true;j.src="https://www.googletagmanager.com/gtm.js?id="+i+dl;f.parentNode.insertBefore(j,f);})(window,document,"script","dataLayer",' . wp_json_encode( $gtm ) . ');' );
		}
	}

	/** Tag Manager's fallback for browsers with scripts switched off, right after the page body opens. */
	public static function tag_manager_noscript() {
		$gtm = self::tag_manager_id();
		if ( '' === $gtm || self::skip_visit() ) {
			return;
		}
		echo '<noscript><iframe src="' . esc_url( 'https://www.googletagmanager.com/ns.html?id=' . rawurlencode( $gtm ) ) . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>' . "\n";
	}

	/** The meta tags search engines look for to confirm who owns the site. */
	public static function verification_tags() {
		$o = self::options();
		if ( '' !== $o['google'] ) {
			echo '<meta name="google-site-verification" content="' . esc_attr( $o['google'] ) . '">' . "\n";
		}
		if ( '' !== $o['bing'] ) {
			echo '<meta name="msvalidate.01" content="' . esc_attr( $o['bing'] ) . '">' . "\n";
		}
	}

	// ---- The screen ----

	/** Takes a code, or the whole meta tag it came in, and returns just the code. */
	private static function code( $raw ) {
		$raw = trim( (string) $raw );
		if ( preg_match( '/content\s*=\s*["\']([^"\']+)["\']/i', $raw, $m ) ) {
			$raw = $m[1];
		}
		$raw = sanitize_text_field( $raw );
		return preg_match( '/^[A-Za-z0-9_\-]{8,100}$/', $raw ) ? $raw : '';
	}

	/**
	 * Checks the ids and codes. Returns [ values, messages ]: a value that fails its check comes back empty with a message.
	 *
	 * @param string $ga     Google Analytics measurement ID.
	 * @param string $gtm    Tag Manager container ID.
	 * @param string $google Google verification code, or the whole meta tag.
	 * @param string $bing   Bing verification code, or the whole meta tag.
	 */
	public static function clean( $ga, $gtm, $google, $bing ) {
		$ga     = strtoupper( trim( sanitize_text_field( (string) $ga ) ) );
		$gtm    = strtoupper( trim( sanitize_text_field( (string) $gtm ) ) );
		$errors = array();
		if ( '' !== $ga && ! preg_match( '/^G-[A-Z0-9]{4,20}$/', $ga ) ) {
			$errors[] = __( 'The Google Analytics id should look like G-XXXXXXXXXX.', 'nice-rank-seo' );
			$ga       = '';
		}
		if ( '' !== $gtm && ! preg_match( '/^GTM-[A-Z0-9]{4,12}$/', $gtm ) ) {
			$errors[] = __( 'The Tag Manager id should look like GTM-XXXXXXX.', 'nice-rank-seo' );
			$gtm      = '';
		}
		$google_code = self::code( $google );
		$bing_code   = self::code( $bing );
		if ( '' !== trim( (string) $google ) && '' === $google_code ) {
			$errors[] = __( 'The Google verification code was not recognised. Paste the code, or the whole meta tag Google gave you.', 'nice-rank-seo' );
		}
		if ( '' !== trim( (string) $bing ) && '' === $bing_code ) {
			$errors[] = __( 'The Bing verification code was not recognised. Paste the code, or the whole meta tag Bing gave you.', 'nice-rank-seo' );
		}
		return array(
			array(
				'ga4'    => $ga,
				'gtm'    => $gtm,
				'google' => $google_code,
				'bing'   => $bing_code,
			),
			$errors,
		);
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You don’t have permission to do that.', 'nice-rank-seo' ) );
		}
		check_admin_referer( 'nrseo_save_integrations' );
		$post = static function ( $key ) {
			return isset( $_POST[ $key ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
		};
		// The two verification codes may arrive as a whole meta tag, so the raw text goes to clean(), which keeps only the code inside it.
		$google = isset( $_POST['google'] ) ? wp_unslash( $_POST['google'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean() reduces it to letters, digits, dashes and underscores.
		$bing   = isset( $_POST['bing'] ) ? wp_unslash( $_POST['bing'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean() reduces it to letters, digits, dashes and underscores.
		list( $values, $errors ) = self::clean( $post( 'ga4' ), $post( 'gtm' ), $google, $bing );
		update_option( self::OPTION, array_merge( $values, array( 'skip_admins' => empty( $_POST['skip_admins'] ) ? 0 : 1 ) ) );
		set_transient( 'nrseo_notice_' . get_current_user_id(), $errors ? array( 'error', implode( ' ', $errors ) ) : array( 'success', __( 'Integrations saved.', 'nice-rank-seo' ) ), 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=nice-rank-settings&tab=integrations' ) );
		exit;
	}

	/** One line saying what Site Kit already looks after, or '' when it does not. */
	private static function kit_note( $value, $placing ) {
		if ( '' === $value ) {
			return '';
		}
		/* translators: %s: an id such as G-XXXXXXX */
		return $placing ? sprintf( __( 'Site Kit already adds %s to this site, so an id entered here is not added a second time.', 'nice-rank-seo' ), $value ) : sprintf( /* translators: %s: an id such as G-XXXXXXX */ __( 'Site Kit is connected to %s but is not adding its tag.', 'nice-rank-seo' ), $value );
	}

	/** The Integrations tab in Settings. */
	public static function panel() {
		$o   = self::options();
		$kit = self::site_kit();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nrseo_save_integrations">';
		wp_nonce_field( 'nrseo_save_integrations' );
		echo '<div class="nrseo-card-pad">';

		NRSEO_Admin::set_row_open( __( 'Site Kit by Google', 'nice-rank-seo' ), __( 'Google’s own plugin for Analytics, Search Console and Tag Manager. Nice Rank SEO works alongside it.', 'nice-rank-seo' ) );
		if ( self::site_kit_active() ) {
			echo '<p class="nrseo-status is-good">' . esc_html__( 'Site Kit is active on this site.', 'nice-rank-seo' ) . '</p><ul class="nrseo-codes">';
			$rows = array(
				__( 'Analytics', 'nice-rank-seo' )      => $kit['analytics'],
				__( 'Tag Manager', 'nice-rank-seo' )    => $kit['tag_manager'],
				__( 'Search Console', 'nice-rank-seo' ) => $kit['search_console'],
			);
			foreach ( $rows as $label => $value ) {
				echo '<li><strong>' . esc_html( $label ) . ':</strong> ' . ( '' !== $value ? '<code>' . esc_html( $value ) . '</code>' : esc_html__( 'not connected', 'nice-rank-seo' ) ) . '</li>';
			}
			echo '</ul><p class="nrseo-help">' . esc_html__( 'Where Site Kit adds a tag, Nice Rank SEO leaves that tag to it.', 'nice-rank-seo' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=googlesitekit-dashboard' ) ) . '">' . esc_html__( 'Open Site Kit', 'nice-rank-seo' ) . '</a></p>';
		} else {
			echo '<p class="nrseo-muted">' . esc_html__( 'Site Kit is not active. You don’t need it: enter your ids below. If you prefer to sign in with Google and see reports inside WordPress, install Site Kit and Nice Rank SEO will step aside for the tags it adds.', 'nice-rank-seo' ) . '</p>';
			if ( current_user_can( 'install_plugins' ) ) {
				echo '<p><a class="nrseo-btn" href="' . esc_url( admin_url( 'plugin-install.php?s=google-site-kit&tab=search&type=term' ) ) . '">' . esc_html__( 'Find Site Kit', 'nice-rank-seo' ) . '</a></p>';
			}
		}
		echo '</div></div>';

		NRSEO_Admin::set_row_open( __( 'Google Analytics', 'nice-rank-seo' ), __( 'Measures visits to the site. Adds Google’s tag to every public page.', 'nice-rank-seo' ) );
		NRSEO_Admin::field( 'ga4', __( 'Measurement ID', 'nice-rank-seo' ), $o['ga4'], __( 'From Google Analytics › Admin › Data streams. It starts with <code>G-</code>.', 'nice-rank-seo' ), 'G-XXXXXXXXXX' );
		$note = self::kit_note( $kit['analytics'], $kit['analytics_tag'] );
		if ( '' !== $note ) {
			echo '<p class="nrseo-inline-notice">' . esc_html( $note ) . '</p>';
		}
		echo '</div></div>';

		NRSEO_Admin::set_row_open( __( 'Google Tag Manager', 'nice-rank-seo' ), __( 'Loads the tags you manage in Tag Manager. Use this or the Analytics id above, not both for the same property.', 'nice-rank-seo' ) );
		NRSEO_Admin::field( 'gtm', __( 'Container ID', 'nice-rank-seo' ), $o['gtm'], __( 'It starts with <code>GTM-</code>.', 'nice-rank-seo' ), 'GTM-XXXXXXX' );
		$note = self::kit_note( $kit['tag_manager'], $kit['tag_manager_tag'] );
		if ( '' !== $note ) {
			echo '<p class="nrseo-inline-notice">' . esc_html( $note ) . '</p>';
		}
		echo '</div></div>';

		NRSEO_Admin::set_row_open( __( 'Search engine verification', 'nice-rank-seo' ), __( 'Proves to Google and Bing that the site is yours. Paste the code or the whole meta tag they give you.', 'nice-rank-seo' ) );
		NRSEO_Admin::field( 'google', __( 'Google Search Console code', 'nice-rank-seo' ), $o['google'], '' !== $kit['search_console'] ? __( 'Site Kit has already verified this site with Google, so this can stay empty.', 'nice-rank-seo' ) : '' );
		NRSEO_Admin::field( 'bing', __( 'Bing Webmaster Tools code', 'nice-rank-seo' ), $o['bing'] );
		echo '</div></div>';

		NRSEO_Admin::set_row_open( __( 'Your own visits', 'nice-rank-seo' ), __( 'Keeps your team’s visits out of the numbers.', 'nice-rank-seo' ) );
		echo '<label class="nrseo-check-row"><span class="nrseo-switch"><input type="checkbox" role="switch" name="skip_admins" value="1"' . checked( (bool) $o['skip_admins'], true, false ) . '><span aria-hidden="true"></span></span><span>' . esc_html__( 'Don’t measure signed-in editors and administrators', 'nice-rank-seo' ) . '</span></label>';
		echo '<p class="nrseo-help">' . esc_html__( 'Analytics and Tag Manager set cookies in visitors’ browsers. If your visitors must agree to that first, use a consent tool that controls these tags.', 'nice-rank-seo' ) . '</p>';
		echo '</div></div>';

		echo '</div><footer class="nrseo-card-foot"><button type="submit" class="nrseo-btn nrseo-btn-primary">' . esc_html__( 'Save changes', 'nice-rank-seo' ) . '</button></footer></form>';
	}
}
