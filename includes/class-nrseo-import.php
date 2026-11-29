<?php
/**
 * Copies what another SEO plugin stored on a site into Nice Rank SEO: each page's search title, description,
 * focus keyphrase and "hide from search engines" choice, and the site-wide basics.
 *
 * Works from the data Yoast SEO, Rank Math, All in One SEO and SEOPress leave in the database, so the other
 * plugin does not need to be active. Its own data is never changed.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NRSEO_Import {

	const BATCH   = 200;
	const SECONDS = 20;
	const USUAL   = '%title% %sep% %sitename%';

	public static function init() {
		add_action( 'admin_post_nrseo_import', array( __CLASS__, 'handle' ) );
	}

	/**
	 * The plugins that can be copied from. Three keep each page's fields as post meta; All in One SEO has its own table.
	 * title, description, keyword and noindex are the field names in that plugin's storage.
	 */
	public static function sources() {
		return array(
			'yoast'    => array(
				'name'        => 'Yoast SEO',
				'title'       => '_yoast_wpseo_title',
				'description' => '_yoast_wpseo_metadesc',
				'keyword'     => '_yoast_wpseo_focuskw',
				'noindex'     => '_yoast_wpseo_meta-robots-noindex',
			),
			'rankmath' => array(
				'name'        => 'Rank Math',
				'title'       => 'rank_math_title',
				'description' => 'rank_math_description',
				'keyword'     => 'rank_math_focus_keyword',
				'noindex'     => 'rank_math_robots',
			),
			'aioseo'   => array(
				'name'  => 'All in One SEO',
				'table' => 'aioseo_posts',
			),
			'seopress' => array(
				'name'        => 'SEOPress',
				'title'       => '_seopress_titles_title',
				'description' => '_seopress_titles_desc',
				'keyword'     => '_seopress_analysis_target_kw',
				'noindex'     => '_seopress_robots_index',
			),
		);
	}

	// ---- Placeholders ----

	/** Our placeholder for another plugin's placeholder name, or '' when there is no match. */
	private static function ours( $name ) {
		$map = array(
			'title'        => '%title%',
			'post_title'   => '%title%',
			'page_title'   => '%title%',
			'sitename'     => '%sitename%',
			'sitetitle'    => '%sitename%',
			'site_title'   => '%sitename%',
			'sitedesc'     => '%tagline%',
			'tagline'      => '%tagline%',
			'sep'          => '%sep%',
			'separator_sa' => '%sep%',
			'excerpt'      => '%excerpt%',
			'post_excerpt' => '%excerpt%',
		);
		return $map[ strtolower( $name ) ] ?? '';
	}

	/** Turns the other plugin's placeholders into ours. Ones this plugin has no match for are dropped. */
	public static function convert( $text, $source = 'yoast' ) {
		$text = (string) $text;
		$swap = static function ( $m ) {
			return self::ours( $m[1] );
		};
		if ( 'aioseo' === $source ) {
			// All in One SEO writes #post_title, #site_title and so on. Only its own tags are touched, so "#1 dentist" stays.
			$text = (string) preg_replace_callback( '/#(post_title|page_title|site_title|tagline|separator_sa|post_excerpt)\b/', $swap, $text );
			$text = (string) preg_replace( '/#(post_content|post_date|post_day|post_month|post_year|current_date|current_day|current_month|current_year|permalink|author_first_name|author_last_name|author_name|author_bio|categories|category_title|category_description|taxonomy_title|taxonomy_description|parent_title|archive_title|archive_date|search_term|page_number|custom_field-[A-Za-z0-9_\-]+|tax_name-[A-Za-z0-9_\-]+)\b/', '', $text );
		} elseif ( 'rankmath' === $source ) {
			// Rank Math writes %title%, %sep% and so on, some with an argument such as %date(Y)%.
			$text = (string) preg_replace_callback( '/%([a-z_]+)(?:\([^)%]*\))?%/i', $swap, $text );
		} else {
			// Yoast SEO and SEOPress write %%title%%, %%sep%% and so on.
			$text = (string) preg_replace_callback( '/%%([a-z0-9_\-]+)%%/i', $swap, $text );
		}
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	// ---- Reading the other plugin's data ----

	private static function type_list() {
		global $wpdb;
		$types = NRSEO_Seo::post_types();
		return $wpdb->prepare( implode( ',', array_fill( 0, count( $types ), '%s' ) ), $types ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- only %s placeholders, one per type.
	}

	private static function aioseo_table() {
		global $wpdb;
		$table = $wpdb->prefix . 'aioseo_posts';
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table ? $table : ''; // phpcs:ignore WordPress.DB -- Checks whether another plugin's table exists; WordPress has no function for it.
	}

	/** Ids of the next pages that hold data from this plugin. */
	private static function ids( $source, $after ) {
		global $wpdb;
		$def = self::sources()[ $source ];
		if ( isset( $def['table'] ) ) {
			$table = self::aioseo_table();
			if ( '' === $table ) {
				return array();
			}
			return $wpdb->get_col( $wpdb->prepare( "SELECT a.post_id FROM {$table} a JOIN {$wpdb->posts} p ON p.ID = a.post_id WHERE ( ( a.title IS NOT NULL AND a.title <> '' ) OR ( a.description IS NOT NULL AND a.description <> '' ) OR a.keyphrases LIKE %s OR a.robots_noindex = 1 ) AND p.post_status NOT IN ('auto-draft','trash','inherit') AND p.post_type IN (" . self::type_list() . ') AND a.post_id > %d ORDER BY a.post_id ASC LIMIT %d', '%"keyphrase":"%', (int) $after, self::BATCH ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Reads another plugin's table; the table name comes from $wpdb->prefix and the type list is prepared above.
		}
		return $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key IN (%s, %s, %s, %s) AND pm.meta_value <> '' AND p.post_status NOT IN ('auto-draft','trash','inherit') AND p.post_type IN (" . self::type_list() . ') AND pm.post_id > %d ORDER BY pm.post_id ASC LIMIT %d', $def['title'], $def['description'], $def['keyword'], $def['noindex'], (int) $after, self::BATCH ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A list WordPress has no function for; the type list is prepared above.
	}

	/**
	 * One page's fields as this plugin stored them, already converted.
	 *
	 * @return array { title: string, description: string, keyword: string, noindex: bool }
	 */
	private static function read( $source, $id ) {
		global $wpdb;
		$def = self::sources()[ $source ];
		$raw = array(
			'title'       => '',
			'description' => '',
			'keyword'     => '',
			'noindex'     => false,
		);
		if ( isset( $def['table'] ) ) {
			$table = self::aioseo_table();
			$row   = '' !== $table ? $wpdb->get_row( $wpdb->prepare( "SELECT title, description, keyphrases, robots_default, robots_noindex FROM {$table} WHERE post_id = %d", $id ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Reads another plugin's table; the table name comes from $wpdb->prefix.
			if ( $row ) {
				$phrases            = json_decode( (string) $row['keyphrases'], true );
				$raw['title']       = (string) $row['title'];
				$raw['description'] = (string) $row['description'];
				$raw['keyword']     = is_array( $phrases ) ? (string) ( $phrases['focus']['keyphrase'] ?? '' ) : '';
				// Hidden only when the page was taken off its defaults and marked "no index".
				$raw['noindex'] = ! (int) $row['robots_default'] && (int) $row['robots_noindex'];
			}
		} else {
			$raw['title']       = (string) get_post_meta( $id, $def['title'], true );
			$raw['description'] = (string) get_post_meta( $id, $def['description'], true );
			$raw['keyword']     = (string) get_post_meta( $id, $def['keyword'], true );
			$flag               = get_post_meta( $id, $def['noindex'], true );
			if ( 'yoast' === $source ) {
				$raw['noindex'] = '1' === (string) $flag;
			} elseif ( 'rankmath' === $source ) {
				$raw['noindex'] = is_array( $flag ) && in_array( 'noindex', $flag, true );
			} else {
				$raw['noindex'] = 'yes' === (string) $flag;
			}
		}
		// Rank Math and SEOPress can hold several keyphrases, separated by commas; the first is the main one.
		if ( in_array( $source, array( 'rankmath', 'seopress' ), true ) ) {
			$raw['keyword'] = trim( (string) strtok( $raw['keyword'], ',' ) );
		}
		$title = sanitize_text_field( self::convert( $raw['title'], $source ) );
		return array(
			// A title that is just the usual pattern adds nothing: that is what this plugin writes anyway.
			'title'       => self::USUAL === $title ? '' : $title,
			'description' => sanitize_text_field( self::convert( $raw['description'], $source ) ),
			'keyword'     => sanitize_text_field( $raw['keyword'] ),
			'noindex'     => (bool) $raw['noindex'],
		);
	}

	/** How many pages hold each kind of data from this plugin. */
	public static function counts( $source ) {
		$out   = array(
			'title'       => 0,
			'description' => 0,
			'keyword'     => 0,
			'noindex'     => 0,
		);
		$after = 0;
		$guard = 0;
		do {
			$ids = self::ids( $source, $after );
			foreach ( $ids as $id ) {
				$after = (int) $id;
				$page  = self::read( $source, $after );
				foreach ( array( 'title', 'description', 'keyword' ) as $field ) {
					$out[ $field ] += '' !== $page[ $field ] ? 1 : 0;
				}
				$out['noindex'] += $page['noindex'] ? 1 : 0;
			}
			// Counting stops at 2,000 pages so this screen stays quick on very large sites; the copy itself has no limit.
		} while ( count( $ids ) === self::BATCH && ++$guard < 10 );
		return $out;
	}

	/** Source key => counts, for every plugin that left data on this site. */
	public static function found() {
		$out = array();
		foreach ( array_keys( self::sources() ) as $source ) {
			$counts = self::counts( $source );
			if ( array_sum( $counts ) > 0 || self::settings_from( $source ) ) {
				$out[ $source ] = $counts;
			}
		}
		return $out;
	}

	// ---- Copying pages ----

	/**
	 * Copies one batch of pages.
	 *
	 * @return array { last: int, done: bool, pages: int, fields: int, kept: int }
	 */
	public static function copy_batch( $source, $after, $overwrite ) {
		$ids = self::ids( $source, $after );
		$out = array(
			'last'   => (int) $after,
			'done'   => count( $ids ) < self::BATCH,
			'pages'  => 0,
			'fields' => 0,
			'kept'   => 0,
		);
		$map = array(
			'title'       => '_nrseo_title',
			'description' => '_nrseo_description',
			'keyword'     => '_nrseo_keyword',
		);
		foreach ( $ids as $id ) {
			$id          = (int) $id;
			$out['last'] = $id;
			$page        = self::read( $source, $id );
			$changed     = false;
			foreach ( $map as $field => $key ) {
				if ( '' === $page[ $field ] ) {
					continue;
				}
				$current = (string) get_post_meta( $id, $key, true );
				if ( $current === $page[ $field ] ) {
					continue;
				}
				if ( ! $overwrite && '' !== $current ) {
					++$out['kept'];
					continue;
				}
				update_post_meta( $id, $key, $page[ $field ] );
				++$out['fields'];
				$changed = true;
			}
			if ( $page['noindex'] && ! get_post_meta( $id, '_nrseo_noindex', true ) ) {
				update_post_meta( $id, '_nrseo_noindex', '1' );
				++$out['fields'];
				$changed = true;
			}
			if ( $changed ) {
				++$out['pages'];
			}
		}
		return $out;
	}

	// ---- Site basics ----

	private static function image_id( $value ) {
		$id = is_numeric( $value ) ? (int) $value : ( is_string( $value ) && '' !== $value ? (int) attachment_url_to_postid( $value ) : 0 );
		return $id && wp_attachment_is_image( $id ) ? $id : 0;
	}

	/** Sorts a list of profile addresses into the five this plugin knows. Facebook and X may be given directly. */
	private static function profiles( $facebook, $x, $others ) {
		$x   = trim( (string) $x );
		$out = array(
			'facebook'  => esc_url_raw( (string) $facebook ),
			'x'         => '' === $x ? '' : ( preg_match( '#^https?://#i', $x ) ? esc_url_raw( $x ) : 'https://x.com/' . ltrim( sanitize_text_field( $x ), '@' ) ),
			'instagram' => '',
			'linkedin'  => '',
			'youtube'   => '',
		);
		foreach ( (array) $others as $url ) {
			$url  = esc_url_raw( trim( (string) $url ) );
			$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			foreach ( array( 'facebook' => 'facebook.com', 'x' => 'x.com', 'instagram' => 'instagram.com', 'linkedin' => 'linkedin.com', 'youtube' => 'youtube.com' ) as $key => $domain ) {
				if ( '' !== $host && substr( $host, -strlen( $domain ) ) === $domain && '' === $out[ $key ] ) {
					$out[ $key ] = $url;
				}
			}
		}
		return $out;
	}

	/**
	 * The other plugin's site-wide settings in this plugin's shape, or an empty array when it left none.
	 *
	 * @return array { separator, home_title, home_desc, org_name, org_logo, alt_name, site_image, profiles, templates }
	 */
	private static function settings_from( $source ) {
		$types = NRSEO_Seo::post_types();
		$out   = array();
		if ( 'yoast' === $source ) {
			$t = get_option( 'wpseo_titles' );
			$s = get_option( 'wpseo_social' );
			if ( ! is_array( $t ) && ! is_array( $s ) ) {
				return array();
			}
			$t    = (array) $t;
			$s    = (array) $s;
			$seps = array(
				'sc-dash'   => '-',
				'sc-ndash'  => '–',
				'sc-mdash'  => '—',
				'sc-colon'  => ':',
				'sc-middot' => '·',
				'sc-bull'   => '•',
				'sc-star'   => '*',
				'sc-pipe'   => '|',
				'sc-tilde'  => '~',
				'sc-laquo'  => '«',
				'sc-raquo'  => '»',
				'sc-gt'     => '>',
				'sc-lt'     => '<',
			);
			$out  = array(
				'separator'  => $seps[ $t['separator'] ?? '' ] ?? '',
				'home_title' => $t['title-home-wpseo'] ?? '',
				'home_desc'  => $t['metadesc-home-wpseo'] ?? '',
				'org_name'   => $t['company_name'] ?? '',
				'org_logo'   => self::image_id( $t['company_logo_id'] ?? 0 ),
				'alt_name'   => $t['alternate_website_name'] ?? '',
				'site_image' => self::image_id( $s['og_default_image_id'] ?? 0 ),
				'profiles'   => self::profiles( $s['facebook_site'] ?? '', $s['twitter_site'] ?? '', $s['other_social_urls'] ?? array() ),
			);
			foreach ( $types as $type ) {
				$out['templates'][ $type ] = $t[ 'title-' . $type ] ?? '';
			}
		} elseif ( 'rankmath' === $source ) {
			$t = get_option( 'rank-math-options-titles' );
			if ( ! is_array( $t ) ) {
				return array();
			}
			$out = array(
				'separator'  => html_entity_decode( (string) ( $t['title_separator'] ?? '' ), ENT_QUOTES, 'UTF-8' ),
				'home_title' => $t['homepage_title'] ?? '',
				'home_desc'  => $t['homepage_description'] ?? '',
				'org_name'   => $t['knowledgegraph_name'] ?? '',
				'org_logo'   => self::image_id( $t['knowledgegraph_logo_id'] ?? ( $t['knowledgegraph_logo'] ?? 0 ) ),
				'alt_name'   => $t['website_alternate_name'] ?? '',
				'site_image' => self::image_id( $t['open_graph_image_id'] ?? ( $t['open_graph_image'] ?? 0 ) ),
				'profiles'   => self::profiles( $t['social_url_facebook'] ?? '', $t['twitter_author_names'] ?? '', preg_split( '/\s+/', (string) ( $t['social_additional_profiles'] ?? '' ) ) ),
			);
			foreach ( $types as $type ) {
				$out['templates'][ $type ] = $t[ 'pt_' . $type . '_title' ] ?? '';
			}
		} elseif ( 'seopress' === $source ) {
			$t = get_option( 'seopress_titles_option_name' );
			$s = get_option( 'seopress_social_option_name' );
			if ( ! is_array( $t ) && ! is_array( $s ) ) {
				return array();
			}
			$t   = (array) $t;
			$s   = (array) $s;
			$out = array(
				'separator'  => (string) ( $t['seopress_titles_sep'] ?? '' ),
				'home_title' => $t['seopress_titles_home_site_title'] ?? '',
				'home_desc'  => $t['seopress_titles_home_site_desc'] ?? '',
				'org_name'   => $s['seopress_social_knowledge_name'] ?? '',
				'org_logo'   => self::image_id( $s['seopress_social_knowledge_img'] ?? '' ),
				'alt_name'   => $t['seopress_titles_home_site_title_alt'] ?? '',
				'site_image' => self::image_id( $s['seopress_social_facebook_img'] ?? '' ),
				'profiles'   => self::profiles( $s['seopress_social_accounts_facebook'] ?? '', $s['seopress_social_accounts_twitter'] ?? '', array( $s['seopress_social_accounts_instagram'] ?? '', $s['seopress_social_accounts_linkedin'] ?? '', $s['seopress_social_accounts_youtube'] ?? '' ) ),
			);
			foreach ( $types as $type ) {
				$out['templates'][ $type ] = $t['seopress_titles_single_titles'][ $type ]['title'] ?? '';
			}
		} elseif ( 'aioseo' === $source ) {
			$o = json_decode( (string) get_option( 'aioseo_options' ), true );
			if ( ! is_array( $o ) ) {
				return array();
			}
			$g    = (array) ( $o['searchAppearance']['global'] ?? array() );
			$urls = (array) ( $o['social']['profiles']['urls'] ?? array() );
			$out  = array(
				'separator'  => html_entity_decode( (string) ( $g['separator'] ?? '' ), ENT_QUOTES, 'UTF-8' ),
				'home_title' => $g['siteTitle'] ?? '',
				'home_desc'  => $g['metaDescription'] ?? '',
				'org_name'   => $g['schema']['organizationName'] ?? '',
				'org_logo'   => self::image_id( $g['schema']['organizationLogo'] ?? '' ),
				'alt_name'   => $g['schema']['websiteAlternateName'] ?? '',
				'site_image' => self::image_id( $o['social']['facebook']['general']['defaultImagePosts'] ?? '' ),
				'profiles'   => self::profiles( $urls['facebookPageUrl'] ?? '', $urls['twitterUrl'] ?? '', array( $urls['instagramUrl'] ?? '', $urls['linkedinUrl'] ?? '', $urls['youtubeUrl'] ?? '' ) ),
			);
			$d    = json_decode( (string) get_option( 'aioseo_options_dynamic' ), true );
			foreach ( $types as $type ) {
				$out['templates'][ $type ] = is_array( $d ) ? ( $d['searchAppearance']['postTypes'][ $type ]['title'] ?? '' ) : '';
			}
		}
		foreach ( array( 'home_title', 'home_desc' ) as $key ) {
			$out[ $key ] = sanitize_text_field( self::convert( $out[ $key ], $source ) );
		}
		foreach ( array( 'org_name', 'alt_name' ) as $key ) {
			$out[ $key ] = sanitize_text_field( self::convert( $out[ $key ], $source ) );
		}
		foreach ( (array) ( $out['templates'] ?? array() ) as $type => $template ) {
			$out['templates'][ $type ] = sanitize_text_field( self::convert( $template, $source ) );
		}
		if ( ! in_array( $out['separator'], NRSEO_Frontend::SEPARATORS, true ) ) {
			$out['separator'] = '';
		}
		return $out;
	}

	/**
	 * Copies the site-wide basics. Only fills what is still at its starting value here, unless told to replace.
	 *
	 * @return string[] Names of the settings that were copied.
	 */
	public static function copy_settings( $source, $overwrite ) {
		$from = self::settings_from( $source );
		if ( ! $from ) {
			return array();
		}
		$defaults = NRSEO_Frontend::defaults();
		$stored   = get_option( 'nrseo_seo', array() );
		$stored   = is_array( $stored ) ? $stored : array();
		$o        = NRSEO_Frontend::options();
		$copied   = array();
		$labels   = array(
			'separator'  => __( 'Title separator', 'nice-rank-seo' ),
			'home_title' => __( 'Home page title', 'nice-rank-seo' ),
			'home_desc'  => __( 'Home page description', 'nice-rank-seo' ),
			'org_name'   => __( 'Organisation name', 'nice-rank-seo' ),
			'org_logo'   => __( 'Organisation logo', 'nice-rank-seo' ),
			'alt_name'   => __( 'Alternate site name', 'nice-rank-seo' ),
			'site_image' => __( 'Site image', 'nice-rank-seo' ),
		);
		foreach ( $labels as $key => $label ) {
			$value = $from[ $key ] ?? '';
			if ( '' === $value || 0 === $value || $value === $o[ $key ] || ( ! $overwrite && $o[ $key ] !== $defaults[ $key ] ) ) {
				continue;
			}
			$o[ $key ] = $value;
			$copied[]  = $label;
		}
		$added = false;
		foreach ( (array) ( $from['profiles'] ?? array() ) as $key => $url ) {
			if ( '' !== $url && isset( $o['profiles'][ $key ] ) && $url !== $o['profiles'][ $key ] && ( $overwrite || '' === $o['profiles'][ $key ] ) ) {
				$o['profiles'][ $key ] = $url;
				$added                 = true;
			}
		}
		if ( $added ) {
			$copied[] = __( 'Social profiles', 'nice-rank-seo' );
		}
		$added = false;
		foreach ( (array) ( $from['templates'] ?? array() ) as $type => $template ) {
			$current = (string) ( $o['templates'][ $type ] ?? '' );
			if ( '' !== $template && self::USUAL !== $template && $template !== $current && ( $overwrite || '' === $current ) ) {
				$o['templates'][ $type ] = $template;
				$added                   = true;
			}
		}
		if ( $added ) {
			$copied[] = __( 'Title templates', 'nice-rank-seo' );
		}
		if ( $copied ) {
			// Only these settings are rewritten; the feature switches and anything else stay as they are.
			update_option( 'nrseo_seo', array_merge( $stored, array_intersect_key( $o, array_flip( array( 'separator', 'home_title', 'home_desc', 'org_name', 'org_logo', 'alt_name', 'site_image', 'profiles', 'templates' ) ) ) ) );
		}
		return $copied;
	}

	// ---- The screen ----

	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You don’t have permission to do that.', 'nice-rank-seo' ) );
		}
		check_admin_referer( 'nrseo_import' );
		$source = isset( $_REQUEST['source'] ) ? sanitize_key( wp_unslash( $_REQUEST['source'] ) ) : '';
		if ( ! isset( self::sources()[ $source ] ) ) {
			wp_die( esc_html__( 'Choose which plugin to copy from.', 'nice-rank-seo' ) );
		}
		$name      = self::sources()[ $source ]['name'];
		$overwrite = ! empty( $_REQUEST['overwrite'] );
		$settings  = ! empty( $_REQUEST['settings'] );
		$after     = isset( $_REQUEST['after'] ) ? absint( $_REQUEST['after'] ) : 0;
		$state     = get_transient( 'nrseo_import_run' );
		$state     = $after && is_array( $state ) ? $state : array(
			'pages'    => 0,
			'fields'   => 0,
			'kept'     => 0,
			'settings' => array(),
		);
		if ( ! $after && $settings ) {
			$state['settings'] = self::copy_settings( $source, $overwrite );
		}
		$start = time();
		do {
			$batch            = self::copy_batch( $source, $after, $overwrite );
			$after            = $batch['last'];
			$state['pages']  += $batch['pages'];
			$state['fields'] += $batch['fields'];
			$state['kept']   += $batch['kept'];
		} while ( ! $batch['done'] && time() - $start < self::SECONDS );

		if ( ! $batch['done'] ) {
			// A large site carries on in the next request, so no single one runs for long.
			set_transient( 'nrseo_import_run', $state, HOUR_IN_SECONDS );
			wp_safe_redirect( wp_nonce_url( admin_url( 'admin-post.php?action=nrseo_import&source=' . $source . '&after=' . (int) $after . ( $overwrite ? '&overwrite=1' : '' ) ), 'nrseo_import' ) );
			exit;
		}
		delete_transient( 'nrseo_import_run' );
		$last            = get_option( 'nrseo_import_last' );
		$last            = is_array( $last ) && ! isset( $last['when'] ) ? $last : array();
		$state['when']   = time();
		$last[ $source ] = $state;
		update_option( 'nrseo_import_last', $last, false );
		/* translators: 1: plugin name, 2: number of pages, 3: number of fields */
		$text = sprintf( __( 'Copied from %1$s: %2$d pages, %3$d fields.', 'nice-rank-seo' ), $name, $state['pages'], $state['fields'] );
		if ( $state['kept'] ) {
			/* translators: %d: number of fields */
			$text .= ' ' . sprintf( __( '%d fields already had a different value here and were left alone.', 'nice-rank-seo' ), $state['kept'] );
		}
		if ( $state['settings'] ) {
			/* translators: %s: list of setting names */
			$text .= ' ' . sprintf( __( 'Site settings copied: %s.', 'nice-rank-seo' ), implode( ', ', $state['settings'] ) );
		}
		set_transient( 'nrseo_notice_' . get_current_user_id(), array( 'success', $text ), 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=nice-rank-settings&tab=import' ) );
		exit;
	}

	/** The Import tab in Settings: one block for each plugin that left data on this site. */
	public static function panel() {
		$found = self::found();
		$last  = get_option( 'nrseo_import_last' );
		$last  = is_array( $last ) ? $last : array();
		echo '<div class="nrseo-card-pad">';
		if ( ! $found ) {
			echo '<p class="nrseo-empty">' . esc_html__( 'No data from Yoast SEO, Rank Math, All in One SEO or SEOPress was found on this site.', 'nice-rank-seo' ) . '</p></div>';
			return;
		}
		echo '<p class="nrseo-help nrseo-import-note">' . esc_html__( 'The other plugin’s own data is never changed, and it does not need to be active. Only empty fields are filled unless you tick Replace. If two plugins left data, copy from the one you used most recently first.', 'nice-rank-seo' ) . '</p>';
		$rows = array(
			/* translators: %s: number of pages */
			'title'       => __( 'Pages with a search title: %s', 'nice-rank-seo' ),
			/* translators: %s: number of pages */
			'description' => __( 'Pages with a description: %s', 'nice-rank-seo' ),
			/* translators: %s: number of pages */
			'keyword'     => __( 'Pages with a focus keyphrase: %s', 'nice-rank-seo' ),
			/* translators: %s: number of pages */
			'noindex'     => __( 'Pages hidden from search engines: %s', 'nice-rank-seo' ),
		);
		foreach ( $found as $source => $counts ) {
			$name = self::sources()[ $source ]['name'];
			/* translators: %s: plugin name */
			NRSEO_Admin::set_row_open( $name, sprintf( __( 'What %s saved for each page, and its site basics.', 'nice-rank-seo' ), $name ) );
			echo '<ul class="nrseo-codes">';
			foreach ( $rows as $key => $label ) {
				echo '<li>' . esc_html( sprintf( $label, number_format_i18n( $counts[ $key ] ) ) ) . '</li>';
			}
			echo '</ul>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nrseo-import-form"><input type="hidden" name="action" value="nrseo_import"><input type="hidden" name="source" value="' . esc_attr( $source ) . '">';
			wp_nonce_field( 'nrseo_import', '_wpnonce', true, true );
			echo '<label class="nrseo-check-row"><input type="checkbox" name="settings" value="1" checked> <span>' . esc_html__( 'Also copy the site basics: separator, home page title and description, organisation, social profiles', 'nice-rank-seo' ) . '</span></label>';
			echo '<label class="nrseo-check-row"><input type="checkbox" name="overwrite" value="1"> <span>' . esc_html__( 'Replace values Nice Rank SEO already has', 'nice-rank-seo' ) . '</span></label>';
			/* translators: %s: plugin name */
			echo '<p><button type="submit" class="nrseo-btn nrseo-btn-primary">' . esc_html( sprintf( __( 'Copy from %s', 'nice-rank-seo' ), $name ) ) . '</button></p></form>';
			if ( isset( $last[ $source ]['when'] ) ) {
				/* translators: 1: time span such as "5 mins", 2: number of pages, 3: number of fields */
				echo '<p class="nrseo-muted">' . esc_html( sprintf( __( 'Last copied %1$s ago: %2$d pages, %3$d fields.', 'nice-rank-seo' ), human_time_diff( (int) $last[ $source ]['when'] ), (int) $last[ $source ]['pages'], (int) $last[ $source ]['fields'] ) ) . '</p>';
			}
			echo '</div></div>';
		}
		echo '<p class="nrseo-help">' . esc_html__( 'Not copied, because Nice Rank SEO has no matching setting: custom canonical addresses, separate titles and images for Facebook and X, and placeholders other than title, site name, tagline, separator and excerpt.', 'nice-rank-seo' ) . '</p>';
		echo '</div>';
	}
}
