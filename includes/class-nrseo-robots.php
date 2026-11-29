<?php
/**
 * Robots.txt: your own rules, blocking AI crawlers, and keeping internal search addresses out of crawling.
 * WordPress serves robots.txt itself when no such file exists on the server; this adds to that answer.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NRSEO_Robots {

	const OPTION    = 'nrseo_robots';
	const MAX_RULES = 50;

	public static function init() {
		add_filter( 'robots_txt', array( __CLASS__, 'filter' ), 20, 2 );
		add_action( 'admin_post_nrseo_save_robots', array( __CLASS__, 'save' ) );
	}

	/** AI crawlers that can be blocked: key => [ label, user agents ]. */
	public static function crawlers() {
		return array(
			'openai'     => array( 'OpenAI (GPTBot)', array( 'GPTBot' ) ),
			'google'     => array( 'Google Gemini and Vertex AI', array( 'Google-Extended' ) ),
			'anthropic'  => array( 'Anthropic (ClaudeBot)', array( 'ClaudeBot', 'anthropic-ai' ) ),
			'ccbot'      => array( 'Common Crawl (CCBot)', array( 'CCBot' ) ),
			'perplexity' => array( 'Perplexity', array( 'PerplexityBot' ) ),
			'meta'       => array( 'Meta AI', array( 'meta-externalagent' ) ),
			'apple'      => array( 'Apple AI training', array( 'Applebot-Extended' ) ),
			'amazon'     => array( 'Amazon', array( 'Amazonbot' ) ),
			'bytedance'  => array( 'ByteDance (Bytespider)', array( 'Bytespider' ) ),
		);
	}

	/** The path of the admin area on this site, as WordPress reports it. */
	private static function admin_path() {
		return (string) wp_parse_url( admin_url(), PHP_URL_PATH );
	}

	/** The path of the Ajax endpoint on this site, as WordPress reports it. */
	private static function ajax_path() {
		return (string) wp_parse_url( admin_url( 'admin-ajax.php' ), PHP_URL_PATH );
	}

	public static function options() {
		$o = get_option( self::OPTION, array() );
		$o = is_array( $o ) ? $o : array();
		return array(
			'custom' => empty( $o['custom'] ) ? 0 : 1,
			'rules'  => isset( $o['rules'] ) && is_array( $o['rules'] ) ? $o['rules'] : array(
				array( '*', 'disallow', self::admin_path() ),
				array( '*', 'allow', self::ajax_path() ),
			),
			'ai'     => isset( $o['ai'] ) && is_array( $o['ai'] ) ? array_values( array_intersect( $o['ai'], array_keys( self::crawlers() ) ) ) : array(),
			'search' => empty( $o['search'] ) ? 0 : 1,
		);
	}

	/** True when a robots.txt file sits on the server, in which case WordPress (and these rules) are never asked. */
	public static function has_file() {
		return file_exists( ABSPATH . 'robots.txt' );
	}

	public static function filter( $output, $public ) {
		if ( ! $public || ! NRSEO_Frontend::on( 'robots' ) ) {
			return $output;
		}
		$o        = self::options();
		$sitemaps = array();
		$body     = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $output ) as $line ) {
			if ( preg_match( '/^\s*sitemap\s*:/i', $line ) ) {
				$sitemaps[] = trim( $line );
			} else {
				$body[] = $line;
			}
		}
		$text = trim( implode( "\n", $body ) );
		if ( $o['custom'] ) {
			$groups = array();
			foreach ( $o['rules'] as $rule ) {
				$groups[ $rule[0] ][] = ( 'allow' === $rule[1] ? 'Allow: ' : 'Disallow: ' ) . $rule[2];
			}
			$parts = array();
			foreach ( $groups as $agent => $lines ) {
				$parts[] = 'User-agent: ' . $agent . "\n" . implode( "\n", $lines );
			}
			$text = implode( "\n\n", $parts );
		}
		if ( $o['search'] ) {
			$text .= "\n\nUser-agent: *\nDisallow: /?s=\nDisallow: /search/";
		}
		$agents   = array();
		$crawlers = self::crawlers();
		foreach ( $o['ai'] as $key ) {
			$agents = array_merge( $agents, $crawlers[ $key ][1] );
		}
		if ( $agents ) {
			$text .= "\n\nUser-agent: " . implode( "\nUser-agent: ", $agents ) . "\nDisallow: /";
		}
		$text = trim( $text );
		if ( $sitemaps ) {
			$text .= "\n\n" . implode( "\n", $sitemaps );
		}
		return $text . "\n";
	}

	/** What WordPress answers for /robots.txt right now, built the way WordPress builds it. */
	public static function preview() {
		$public = '0' !== (string) get_option( 'blog_public' );
		$output = "User-agent: *\n";
		$output .= $public ? 'Disallow: ' . self::admin_path() . "\nAllow: " . self::ajax_path() . "\n" : "Disallow: /\n";
		return (string) apply_filters( 'robots_txt', $output, $public ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter, run here to show the file exactly as WordPress serves it.
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You don’t have permission to do that.', 'nice-rank-seo' ) );
		}
		check_admin_referer( 'nrseo_save_robots' );
		$agents     = isset( $_POST['rule_agent'] ) ? (array) wp_unslash( $_POST['rule_agent'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cleaned below.
		$directives = isset( $_POST['rule_directive'] ) ? (array) wp_unslash( $_POST['rule_directive'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$values     = isset( $_POST['rule_value'] ) ? (array) wp_unslash( $_POST['rule_value'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$rules      = array();
		foreach ( $agents as $i => $agent ) {
			// One line each, no line breaks, so a rule can never add a second line to the file.
			$agent = preg_replace( '/[^A-Za-z0-9*_.\- ]/', '', (string) $agent );
			$value = preg_replace( '/[\s#]+/', '', sanitize_text_field( (string) ( $values[ $i ] ?? '' ) ) );
			if ( '' === trim( $agent ) || ( '' !== $value && '/' !== $value[0] && '*' !== $value[0] ) ) {
				continue;
			}
			$rules[] = array( trim( $agent ), 'allow' === ( $directives[ $i ] ?? '' ) ? 'allow' : 'disallow', substr( $value, 0, 200 ) );
			if ( count( $rules ) >= self::MAX_RULES ) {
				break;
			}
		}
		$ai = isset( $_POST['ai'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['ai'] ) ) : array();
		update_option(
			self::OPTION,
			array(
				'custom' => empty( $_POST['custom'] ) || ! $rules ? 0 : 1,
				'rules'  => $rules,
				'ai'     => array_values( array_intersect( $ai, array_keys( self::crawlers() ) ) ),
				'search' => empty( $_POST['search'] ) ? 0 : 1,
			),
			false
		);
		set_transient( 'nrseo_notice_' . get_current_user_id(), array( 'success', __( 'Robots.txt rules saved.', 'nice-rank-seo' ) ), 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=nice-rank-robots' ) );
		exit;
	}

	private static function rule_row( $rule ) {
		return '<tr><td><input class="nrseo-input" type="text" name="rule_agent[]" value="' . esc_attr( $rule[0] ) . '" aria-label="' . esc_attr__( 'Crawler', 'nice-rank-seo' ) . '"></td><td><select class="nrseo-input" name="rule_directive[]" aria-label="' . esc_attr__( 'Rule', 'nice-rank-seo' ) . '"><option value="disallow"' . selected( $rule[1], 'disallow', false ) . '>' . esc_html__( 'Disallow', 'nice-rank-seo' ) . '</option><option value="allow"' . selected( $rule[1], 'allow', false ) . '>' . esc_html__( 'Allow', 'nice-rank-seo' ) . '</option></select></td><td><input class="nrseo-input" type="text" name="rule_value[]" value="' . esc_attr( $rule[2] ) . '" placeholder="/example/" aria-label="' . esc_attr__( 'Address', 'nice-rank-seo' ) . '"></td><td class="is-num"><button type="button" class="nrseo-btn-link nrseo-row-remove">' . esc_html__( 'Remove', 'nice-rank-seo' ) . '</button></td></tr>';
	}

	public static function page() {
		$o = self::options();
		NRSEO_UI::open( 'nice-rank-robots' );
		if ( self::has_file() ) {
			NRSEO_UI::banner( 'warn', __( 'This site has a robots.txt file on its server. Crawlers read that file, so the rules on this screen are not used until it is removed.', 'nice-rank-seo' ) );
		}
		if ( ! NRSEO_Frontend::on( 'robots' ) ) {
			NRSEO_UI::banner( 'warn', __( 'Robots.txt rules are switched off, so nothing on this screen is in use.', 'nice-rank-seo' ), admin_url( 'admin.php?page=nice-rank-settings' ), __( 'Switch them on in Settings', 'nice-rank-seo' ) );
		}
		echo '<section class="nrseo-card">';
		NRSEO_UI::head( __( 'Robots.txt', 'nice-rank-seo' ), __( 'Tells search engines and other crawlers which parts of the site they may read.', 'nice-rank-seo' ), NRSEO_Admin::button( __( 'Open robots.txt', 'nice-rank-seo' ), home_url( '/robots.txt' ), 'external', false, ' target="_blank" rel="noopener"' ) );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nrseo_save_robots">';
		wp_nonce_field( 'nrseo_save_robots' );
		echo '<div class="nrseo-card-pad">';

		NRSEO_Admin::set_row_open( __( 'Your own rules', 'nice-rank-seo' ), __( 'Replace the rules WordPress writes with your own. Use * as the crawler to mean every crawler.', 'nice-rank-seo' ) );
		echo '<label class="nrseo-check-row"><span class="nrseo-switch"><input type="checkbox" role="switch" name="custom" value="1"' . checked( (bool) $o['custom'], true, false ) . '><span aria-hidden="true"></span></span><span>' . esc_html__( 'Use my own rules', 'nice-rank-seo' ) . '</span></label>';
		echo '<div class="nrseo-table-wrap"><table class="nrseo-table nrseo-rules"><thead><tr><th>' . esc_html__( 'Crawler', 'nice-rank-seo' ) . '</th><th>' . esc_html__( 'Rule', 'nice-rank-seo' ) . '</th><th>' . esc_html__( 'Address', 'nice-rank-seo' ) . '</th><th></th></tr></thead><tbody id="nrseo-rules">';
		foreach ( $o['rules'] as $rule ) {
			echo wp_kses( self::rule_row( $rule ), nrseo_allowed_html() );
		}
		echo wp_kses( '</tbody></table></div><template id="nrseo-rule-template">' . self::rule_row( array( '*', 'disallow', '' ) ) . '</template>', nrseo_allowed_html() );
		echo '<p><button type="button" class="nrseo-btn" data-nrseo-add="nrseo-rule-template" data-nrseo-into="nrseo-rules">' . esc_html__( 'Add rule', 'nice-rank-seo' ) . '</button></p></div></div>';

		NRSEO_Admin::set_row_open( __( 'AI crawlers', 'nice-rank-seo' ), __( 'Ask AI companies not to read the site. Leave these unticked if you want to be found in AI assistants; crawlers choose whether to obey.', 'nice-rank-seo' ) );
		echo '<div class="nrseo-checks">';
		foreach ( self::crawlers() as $key => $crawler ) {
			echo '<label><input type="checkbox" name="ai[]" value="' . esc_attr( $key ) . '"' . checked( in_array( $key, $o['ai'], true ), true, false ) . '> ' . esc_html( $crawler[0] ) . '</label>';
		}
		echo '</div></div></div>';

		NRSEO_Admin::set_row_open( __( 'Internal search', 'nice-rank-seo' ), __( 'Search result pages on your own site add nothing for search engines and can waste their visits.', 'nice-rank-seo' ) );
		echo '<label class="nrseo-check-row"><span class="nrseo-switch"><input type="checkbox" role="switch" name="search" value="1"' . checked( (bool) $o['search'], true, false ) . '><span aria-hidden="true"></span></span><span>' . esc_html__( 'Stop crawlers reading search result pages', 'nice-rank-seo' ) . '</span></label></div></div>';

		echo '</div><footer class="nrseo-card-foot"><button type="submit" class="nrseo-btn nrseo-btn-primary">' . esc_html__( 'Save changes', 'nice-rank-seo' ) . '</button></footer></form></section>';

		echo '<section class="nrseo-card">';
		NRSEO_UI::head( __( 'What crawlers see', 'nice-rank-seo' ), __( 'The file as it is served now, with the saved rules.', 'nice-rank-seo' ), '', 2 );
		echo '<div class="nrseo-card-pad"><pre class="nrseo-pre">' . esc_html( self::preview() ) . '</pre></div></section>';
		NRSEO_UI::close();
	}
}
