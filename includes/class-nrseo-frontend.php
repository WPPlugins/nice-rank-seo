<?php
/**
 * What the plugin prints on the public site: search titles and descriptions, social sharing tags, structured data,
 * the sitemap switch and llms.txt. All of it stands down when another SEO plugin is active, so tags are never doubled.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NRSEO_Frontend {

	const SEPARATORS = array( '-', '–', '—', ':', '·', '•', '*', '|', '~', '«', '»', '>', '<' );

	public static function init() {
		add_filter( 'wp_sitemaps_enabled', array( __CLASS__, 'sitemaps_enabled' ) );
		add_action( 'admin_init', array( __CLASS__, 'repair_sitemap_address' ) );
		add_action( 'init', array( __CLASS__, 'maybe_serve_llms' ), 1 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save_meta_box' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'editor_assets' ) );
		if ( ! self::active() ) {
			return;
		}
		if ( self::on( 'titles' ) ) {
			add_filter( 'pre_get_document_title', array( __CLASS__, 'title' ), 20 );
			add_filter( 'document_title_separator', array( __CLASS__, 'separator' ) );
			add_action( 'wp_head', array( __CLASS__, 'description_tag' ), 1 );
			add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
		}
		add_action( 'wp_head', array( __CLASS__, 'social_tags' ), 2 );
		add_action( 'wp_head', array( __CLASS__, 'schema' ), 3 );
	}

	/** Nice Rank writes the SEO tags only when no other SEO plugin does. */
	public static function active() {
		return 'none' === NRSEO_Seo::provider();
	}

	public static function defaults() {
		return array(
			'site_name'  => '',
			'alt_name'   => '',
			'separator'  => '-',
			'site_image' => 0,
			'represent'  => 'organization',
			'org_name'   => '',
			'org_logo'   => 0,
			'person'     => 0,
			'profiles'   => array(
				'facebook'  => '',
				'x'         => '',
				'instagram' => '',
				'linkedin'  => '',
				'youtube'   => '',
			),
			'features'   => array(
				'titles'     => 1,
				'open_graph' => 1,
				'x_cards'    => 1,
				'schema'     => 1,
				'sitemap'    => 1,
				'llms'       => 0,
				'drafts'     => 1,
				'social'     => 1,
				'redirects'  => 1,
				'local'      => 1,
				'robots'     => 1,
			),
			'home_title' => '%sitename% %sep% %tagline%',
			'home_desc'  => '',
			'templates'  => array(),
		);
	}

	public static function options() {
		$d = self::defaults();
		$s = get_option( 'nrseo_seo', array() );
		$s = is_array( $s ) ? $s : array();
		$o = array_merge( $d, $s );
		foreach ( array( 'profiles', 'features' ) as $k ) {
			$o[ $k ] = array_merge( $d[ $k ], isset( $s[ $k ] ) && is_array( $s[ $k ] ) ? $s[ $k ] : array() );
		}
		$o['templates'] = is_array( $o['templates'] ) ? $o['templates'] : array();
		return $o;
	}

	public static function on( $feature ) {
		return ! empty( self::options()['features'][ $feature ] );
	}

	public static function site_name() {
		$name = self::options()['site_name'];
		return '' !== $name ? $name : get_bloginfo( 'name' );
	}

	public static function separator( $sep = '-' ) {
		$chosen = self::options()['separator'];
		return in_array( $chosen, self::SEPARATORS, true ) ? $chosen : $sep;
	}

	public static function template_for( $post_type ) {
		$t = self::options()['templates'][ $post_type ] ?? '';
		return '' !== $t ? $t : '%title% %sep% %sitename%';
	}

	/** Swaps %title%, %sitename%, %tagline%, %sep% and %excerpt% for their values. */
	public static function fill( $template, $post = null ) {
		$post = $post ? get_post( $post ) : null;
		$map  = array(
			'%title%'    => $post ? wp_strip_all_tags( get_the_title( $post ) ) : '',
			'%sitename%' => self::site_name(),
			'%tagline%'  => get_bloginfo( 'description' ),
			'%sep%'      => self::separator(),
			'%excerpt%'  => $post ? self::excerpt( $post ) : '',
		);
		$out  = strtr( (string) $template, $map );
		// Tidy a separator left dangling by an empty value, and doubled spaces.
		$sep = preg_quote( self::separator(), '/' );
		$out = preg_replace( '/^\s*' . $sep . '\s*|\s*' . $sep . '\s*$/u', '', (string) $out );
		return trim( (string) preg_replace( '/\s+/u', ' ', (string) $out ) );
	}

	private static function excerpt( $post ) {
		$text = '' !== trim( (string) $post->post_excerpt ) ? $post->post_excerpt : $post->post_content;
		$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( strip_shortcodes( (string) $text ) ) ) );
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $text ) > 155 ) {
			$text = rtrim( mb_substr( $text, 0, 152 ) ) . '…';
		}
		return $text;
	}

	private static function is_home() {
		return is_front_page() || ( is_home() && ! get_option( 'page_for_posts' ) );
	}

	public static function title( $title ) {
		if ( is_singular() && ! is_front_page() ) {
			$post   = get_queried_object();
			$custom = (string) get_post_meta( $post->ID, '_nrseo_title', true );
			return self::fill( '' !== $custom ? $custom : self::template_for( $post->post_type ), $post );
		}
		if ( self::is_home() ) {
			$custom = is_front_page() && is_singular() ? (string) get_post_meta( get_queried_object_id(), '_nrseo_title', true ) : '';
			return self::fill( '' !== $custom ? $custom : self::options()['home_title'], is_singular() ? get_queried_object() : null );
		}
		return $title;
	}

	public static function description() {
		if ( is_singular() ) {
			$post   = get_queried_object();
			$custom = (string) get_post_meta( $post->ID, '_nrseo_description', true );
			if ( '' !== $custom ) {
				return self::fill( $custom, $post );
			}
			if ( is_front_page() && '' !== self::options()['home_desc'] ) {
				return self::fill( self::options()['home_desc'], $post );
			}
			return self::excerpt( $post );
		}
		if ( self::is_home() ) {
			$d = self::options()['home_desc'];
			return '' !== $d ? self::fill( $d ) : get_bloginfo( 'description' );
		}
		if ( is_category() || is_tag() || is_tax() ) {
			return trim( wp_strip_all_tags( (string) term_description() ) );
		}
		return '';
	}

	public static function description_tag() {
		$d = self::description();
		if ( '' !== $d ) {
			echo '<meta name="description" content="' . esc_attr( $d ) . '">' . "\n";
		}
	}

	public static function robots( $robots ) {
		if ( is_singular() && get_post_meta( get_queried_object_id(), '_nrseo_noindex', true ) ) {
			$robots['noindex'] = true;
			unset( $robots['max-image-preview'] );
		}
		return $robots;
	}

	private static function image() {
		$o  = self::options();
		// A page's own picture first, then the sharing image, then the logo, so one upload is enough.
		$id = is_singular() && has_post_thumbnail() ? get_post_thumbnail_id() : (int) ( $o['site_image'] ? $o['site_image'] : $o['org_logo'] );
		$src = $id ? wp_get_attachment_image_src( $id, 'full' ) : false;
		return $src ? $src : null;
	}

	private static function current_url() {
		if ( is_singular() ) {
			return (string) get_permalink();
		}
		global $wp;
		return home_url( user_trailingslashit( $wp->request ) );
	}

	public static function social_tags() {
		$og = self::on( 'open_graph' );
		$x  = self::on( 'x_cards' );
		if ( ! $og && ! $x ) {
			return;
		}
		$title = wp_get_document_title();
		$desc  = self::description();
		$image = self::image();
		if ( $og ) {
			$tags = array(
				'og:locale'      => get_locale(),
				'og:type'        => is_singular( 'post' ) ? 'article' : 'website',
				'og:title'       => $title,
				'og:description' => $desc,
				'og:url'         => self::current_url(),
				'og:site_name'   => self::site_name(),
			);
			if ( $image ) {
				$tags['og:image']        = $image[0];
				$tags['og:image:width']  = $image[1];
				$tags['og:image:height'] = $image[2];
			}
			foreach ( $tags as $property => $content ) {
				if ( '' !== (string) $content ) {
					echo '<meta property="' . esc_attr( $property ) . '" content="' . esc_attr( $content ) . '">' . "\n";
				}
			}
		}
		if ( $x ) {
			echo '<meta name="twitter:card" content="' . ( $image ? 'summary_large_image' : 'summary' ) . '">' . "\n";
			if ( ! $og ) {
				echo '<meta name="twitter:title" content="' . esc_attr( $title ) . '">' . "\n";
				if ( '' !== $desc ) {
					echo '<meta name="twitter:description" content="' . esc_attr( $desc ) . '">' . "\n";
				}
				if ( $image ) {
					echo '<meta name="twitter:image" content="' . esc_url( $image[0] ) . '">' . "\n";
				}
			}
		}
	}

	/** One linked set of structured data: the site, who it represents, this page and, on posts, the article. */
	public static function schema() {
		if ( ! self::on( 'schema' ) ) {
			return;
		}
		$o       = self::options();
		$home    = home_url( '/' );
		$site_id = $home . '#website';
		$who_id  = $home . '#' . ( 'person' === $o['represent'] ? 'person' : 'organization' );
		$same_as = array_values( array_filter( array_map( 'esc_url_raw', (array) $o['profiles'] ) ) );
		if ( 'person' === $o['represent'] && $o['person'] && get_userdata( (int) $o['person'] ) ) {
			$who = array(
				'@type' => 'Person',
				'@id'   => $who_id,
				'name'  => get_userdata( (int) $o['person'] )->display_name,
				'url'   => $home,
			);
		} else {
			$who  = array(
				'@type' => 'Organization',
				'@id'   => $home . '#organization',
				'name'  => '' !== $o['org_name'] ? $o['org_name'] : self::site_name(),
				'url'   => $home,
			);
			$who_id = $who['@id'];
			$logo = $o['org_logo'] ? wp_get_attachment_image_src( (int) $o['org_logo'], 'full' ) : false;
			if ( $logo ) {
				$who['logo'] = array(
					'@type'  => 'ImageObject',
					'url'    => $logo[0],
					'width'  => $logo[1],
					'height' => $logo[2],
				);
			}
		}
		if ( $same_as ) {
			$who['sameAs'] = $same_as;
		}
		$site = array(
			'@type'      => 'WebSite',
			'@id'        => $site_id,
			'url'        => $home,
			'name'       => self::site_name(),
			'publisher'  => array( '@id' => $who_id ),
			'inLanguage' => get_bloginfo( 'language' ),
		);
		if ( '' !== $o['alt_name'] ) {
			$site['alternateName'] = $o['alt_name'];
		}
		$url   = self::current_url();
		$page  = array(
			'@type'      => 'WebPage',
			'@id'        => $url . '#webpage',
			'url'        => $url,
			'name'       => wp_get_document_title(),
			'isPartOf'   => array( '@id' => $site_id ),
			'inLanguage' => get_bloginfo( 'language' ),
		);
		$desc = self::description();
		if ( '' !== $desc ) {
			$page['description'] = $desc;
		}
		$graph = array( $site, $who, $page );
		if ( is_singular() ) {
			$post                  = get_queried_object();
			$page['datePublished'] = get_post_time( 'c', true, $post );
			$page['dateModified']  = get_post_modified_time( 'c', true, $post );
			$graph[2]              = $page;
			if ( 'post' === $post->post_type ) {
				$article = array(
					'@type'            => 'Article',
					'@id'              => $url . '#article',
					'headline'         => wp_strip_all_tags( get_the_title( $post ) ),
					'datePublished'    => $page['datePublished'],
					'dateModified'     => $page['dateModified'],
					'mainEntityOfPage' => array( '@id' => $page['@id'] ),
					'publisher'        => array( '@id' => $who_id ),
					'author'           => array(
						'@type' => 'Person',
						'name'  => get_the_author_meta( 'display_name', (int) $post->post_author ),
					),
				);
				$image   = self::image();
				if ( $image ) {
					$article['image'] = $image[0];
				}
				$graph[] = $article;
			}
		}
		// Structured data from Nice Rank's Schema Builder, only once someone on the site added it to this page (1.2.7).
		if ( is_singular() ) {
			$live = get_post_meta( get_queried_object_id(), '_nrseo_schema_live', true );
			$node = is_array( $live ) && ! empty( $live['json'] ) ? json_decode( (string) $live['json'], true ) : null;
			if ( is_array( $node ) && ! empty( $node['@type'] ) ) {
				unset( $node['@context'] );
				if ( empty( $node['@id'] ) ) {
					$node['@id'] = $url . '#nicerank-' . sanitize_key( (string) $node['@type'] );
				}
				$graph[] = $node;
			}
		}
		// Lets other parts of the plugin add to the structured data, such as the local business.
		$graph = (array) apply_filters( 'nrseo_schema_graph', $graph );
		wp_print_inline_script_tag(
			(string) wp_json_encode(
				array(
					'@context' => 'https://schema.org',
					'@graph'   => $graph,
				),
				JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
			),
			array( 'type' => 'application/ld+json' )
		);
	}

	/**
	 * Makes sure WordPress knows the sitemap's address.
	 *
	 * WordPress keeps a saved list of the addresses it answers. If that list was built while another SEO plugin had
	 * the WordPress sitemap switched off, /wp-sitemap.xml is missing from it and returns "not found" even though the
	 * sitemap is on. When that is the case the list is rebuilt, once, the next time an admin screen is opened.
	 */
	public static function repair_sitemap_address() {
		if ( ! self::active() || ! self::on( 'sitemap' ) || ! get_option( 'permalink_structure' ) || ! function_exists( 'wp_sitemaps_get_server' ) ) {
			return;
		}
		if ( ! wp_sitemaps_get_server()->sitemaps_enabled() ) {
			return;
		}
		$rules = get_option( 'rewrite_rules' );
		if ( ! is_array( $rules ) || isset( $rules['^wp-sitemap\.xml$'] ) ) {
			return;
		}
		// Tried at most once an hour, so a site where rebuilding does not help is not rebuilt on every screen.
		if ( get_transient( 'nrseo_sitemap_repair' ) ) {
			return;
		}
		set_transient( 'nrseo_sitemap_repair', 1, HOUR_IN_SECONDS );
		flush_rewrite_rules( false );
	}

	public static function sitemaps_enabled( $enabled ) {
		return self::active() ? ( $enabled && self::on( 'sitemap' ) ) : $enabled;
	}

	/** /llms.txt: a plain list of the site's main pages for AI assistants. */
	public static function maybe_serve_llms() {
		if ( ! self::on( 'llms' ) || empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$path = (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
		$base = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( rtrim( $base, '/' ) . '/llms.txt' !== $path ) {
			return;
		}
		$lines = array( '# ' . self::site_name(), '' );
		if ( '' !== get_bloginfo( 'description' ) ) {
			$lines[] = '> ' . get_bloginfo( 'description' );
			$lines[] = '';
		}
		foreach ( array(
			'page' => __( 'Pages', 'nice-rank-seo' ),
			'post' => __( 'Posts', 'nice-rank-seo' ),
		) as $type => $label ) {
			$posts = get_posts(
				array(
					'post_type'      => $type,
					'post_status'    => 'publish',
					'posts_per_page' => 'page' === $type ? 50 : 20,
					'orderby'        => 'page' === $type ? 'menu_order title' : 'date',
					'order'          => 'page' === $type ? 'ASC' : 'DESC',
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
						array(
							'key'     => '_nrseo_noindex',
							'compare' => 'NOT EXISTS',
						),
					),
				)
			);
			if ( ! $posts ) {
				continue;
			}
			$lines[] = '## ' . $label;
			foreach ( $posts as $p ) {
				$desc    = (string) get_post_meta( $p->ID, '_nrseo_description', true );
				$lines[] = '- [' . wp_strip_all_tags( get_the_title( $p ) ) . '](' . esc_url_raw( (string) get_permalink( $p ) ) . ')' . ( '' !== $desc ? ': ' . wp_strip_all_tags( $desc ) : '' );
			}
			$lines[] = '';
		}
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo wp_strip_all_tags( implode( "\n", $lines ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- Served as text/plain, where HTML escaping would corrupt the text. Tags are stripped here, and addresses pass through esc_url_raw() above.
		exit;
	}

	// ---- The box under the editor ----

	public static function add_meta_box() {
		if ( ! self::active() ) {
			return;
		}
		foreach ( NRSEO_Seo::post_types() as $type ) {
			add_meta_box( 'nrseo-seo', 'Nice Rank SEO', array( __CLASS__, 'render_meta_box' ), $type, 'normal', 'default' );
		}
	}

	public static function editor_assets( $hook ) {
		if ( ! self::active() || ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'nrseo-editor', NRSEO_URL . 'assets/editor.css', array(), NRSEO_VERSION );
		wp_enqueue_script( 'nrseo-editor', NRSEO_URL . 'assets/editor.js', array(), NRSEO_VERSION, true );
	}

	/** Checks against the saved page, shown as a list in the editor box. Each item is [ passed, text ]. */
	public static function checks( $post ) {
		$keyword = trim( (string) get_post_meta( $post->ID, '_nrseo_keyword', true ) );
		$custom  = (string) get_post_meta( $post->ID, '_nrseo_title', true );
		$title   = self::fill( '' !== $custom ? $custom : self::template_for( $post->post_type ), $post );
		$desc    = (string) get_post_meta( $post->ID, '_nrseo_description', true );
		$text    = wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ) );
		$words   = (int) preg_match_all( '/[\p{L}\p{N}][\p{L}\p{N}\'’-]*/u', $text );
		$len     = function ( $t ) {
			return function_exists( 'mb_strlen' ) ? mb_strlen( $t ) : strlen( $t );
		};
		$has     = function ( $haystack ) use ( $keyword ) {
			return '' !== $keyword && false !== ( function_exists( 'mb_stripos' ) ? mb_stripos( $haystack, $keyword ) : stripos( $haystack, $keyword ) );
		};
		$out     = array();
		if ( '' === $keyword ) {
			$out[] = array( false, __( 'Add a target keyword so the page can be checked against it.', 'nice-rank-seo' ) );
		} else {
			$out[] = array( $has( $title ), __( 'The target keyword is in the search title.', 'nice-rank-seo' ) );
			$out[] = array( $has( $desc ), __( 'The target keyword is in the description.', 'nice-rank-seo' ) );
			$out[] = array( $has( implode( ' ', array_slice( (array) preg_split( '/\s+/u', $text ), 0, 100 ) ) ), __( 'The target keyword is in the first 100 words.', 'nice-rank-seo' ) );
			$out[] = array( $has( str_replace( '-', ' ', (string) $post->post_name ) ), __( 'The target keyword is in the page address.', 'nice-rank-seo' ) );
		}
		/* translators: %d: number of characters */
		$out[] = array( $len( $title ) <= NRSEO_Seo::TITLE_MAX, sprintf( __( 'The search title is %d characters or fewer.', 'nice-rank-seo' ), NRSEO_Seo::TITLE_MAX ) );
		/* translators: 1: minimum characters, 2: maximum characters */
		$out[] = array( $len( $desc ) >= NRSEO_Seo::DESC_MIN && $len( $desc ) <= NRSEO_Seo::DESC_MAX, sprintf( __( 'The description is between %1$d and %2$d characters.', 'nice-rank-seo' ), NRSEO_Seo::DESC_MIN, NRSEO_Seo::DESC_MAX ) );
		/* translators: %d: number of words */
		$out[] = array( $words >= NRSEO_Seo::THIN, sprintf( __( 'The page has at least %d words.', 'nice-rank-seo' ), NRSEO_Seo::THIN ) );
		$out[] = array( ! get_post_meta( $post->ID, '_nrseo_noindex', true ), __( 'Search engines are allowed to show this page.', 'nice-rank-seo' ) );
		return $out;
	}

	public static function render_meta_box( $post ) {
		wp_nonce_field( 'nrseo_meta_box', 'nrseo_meta_box_nonce' );
		$title    = (string) get_post_meta( $post->ID, '_nrseo_title', true );
		$desc     = (string) get_post_meta( $post->ID, '_nrseo_description', true );
		$keyword  = (string) get_post_meta( $post->ID, '_nrseo_keyword', true );
		$fallback = self::fill( self::template_for( $post->post_type ), $post );
		$saved    = 'auto-draft' !== $post->post_status;
		$link     = $saved ? (string) get_permalink( $post ) : home_url( '/' );
		$host     = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$path     = trim( (string) wp_parse_url( $link, PHP_URL_PATH ), '/' );
		$checks   = $saved ? self::checks( $post ) : array();
		$todo     = array();
		$done     = array();
		foreach ( $checks as $check ) {
			if ( $check[0] ) {
				$done[] = $check[1];
			} else {
				$todo[] = $check[1];
			}
		}
		$icon = get_site_icon_url( 32 );
		$mark = '<svg class="nrseo-mb-mark" viewBox="190 200 1010 885" aria-hidden="true" focusable="false"><path fill="#1f4fd8" d="M210 370H505V488L655 370H920L1020 488V1085H765V576H612L465 693V1085H210Z"/><path fill="#3fd3f2" d="M865 228H1172L1095 537L952 373L995 328H762Z"/></svg>';
		$tab  = static function ( $key, $icon_name, $label, $on, $extra = '' ) {
			return '<button type="button" role="tab" class="nrseo-mb-tab' . ( $on ? ' is-on' : '' ) . '" id="nrseo-tab-' . esc_attr( $key ) . '" data-tab="' . esc_attr( $key ) . '" aria-controls="nrseo-panel-' . esc_attr( $key ) . '" aria-selected="' . ( $on ? 'true' : 'false' ) . '"' . ( $on ? '' : ' tabindex="-1"' ) . '>' . NRSEO_UI::icon( $icon_name, 16 ) . '<span>' . esc_html( $label ) . '</span>' . $extra . '</button>';
		};
		$chip = static function ( $token, $label ) {
			return '<button type="button" class="nrseo-mb-chip" data-insert="' . esc_attr( $token ) . '">' . esc_html( $label ) . '</button>';
		};

		echo '<div class="nrseo-mb" data-title-max="' . (int) NRSEO_Seo::TITLE_MAX . '" data-desc-max="' . (int) NRSEO_Seo::DESC_MAX . '" data-desc-min="' . (int) NRSEO_Seo::DESC_MIN . '" data-title-fallback="' . esc_attr( $fallback ) . '" data-desc-fallback="' . esc_attr( self::excerpt( $post ) ) . '" data-sep="' . esc_attr( self::separator() ) . '" data-sitename="' . esc_attr( self::site_name() ) . '" data-post-title="' . esc_attr( wp_strip_all_tags( get_the_title( $post ) ) ) . '">';

		// Brand row with the overall result.
		echo wp_kses( '<div class="nrseo-mb-top"><span class="nrseo-mb-brand">' . $mark . '<span class="nrseo-mb-brand-text"><strong>Nice Rank</strong><em>SEO</em></span></span>', nrseo_allowed_html() );
		if ( $saved ) {
			/* translators: 1: checks passed, 2: all checks */
			echo '<span class="nrseo-mb-score ' . ( $todo ? 'is-todo' : 'is-ok' ) . '"><i aria-hidden="true"></i>' . esc_html( sprintf( __( '%1$d of %2$d checks passed', 'nice-rank-seo' ), count( $done ), count( $checks ) ) ) . '</span>';
		}
		echo '</div>';

		// Structured data from Nice Rank's Schema Builder (1.2.7): waiting until someone ticks the box, then on the page.
		$pending = get_post_meta( $post->ID, '_nrseo_schema_pending', true );
		$live    = get_post_meta( $post->ID, '_nrseo_schema_live', true );
		if ( is_array( $pending ) && ! empty( $pending['type'] ) ) {
			echo '<div class="nrseo-mb-schema is-waiting"><p><strong>' . esc_html__( 'Structured data from Nice Rank', 'nice-rank-seo' ) . '</strong> ';
			/* translators: %s: schema type, for example LocalBusiness */
			echo esc_html( sprintf( __( 'A %s schema is waiting for your OK. Nothing is added to this page until you tick the box and update the page.', 'nice-rank-seo' ), $pending['type'] ) ) . '</p>';
			echo '<label class="nrseo-mb-option"><input type="checkbox" name="nrseo_schema_approve" value="1"><span>' . esc_html__( 'Add to this page', 'nice-rank-seo' ) . '</span></label>';
			echo '<pre class="nrseo-mb-code">' . esc_html( (string) wp_json_encode( json_decode( (string) $pending['json'], true ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) . '</pre></div>';
		}
		if ( is_array( $live ) && ! empty( $live['type'] ) ) {
			echo '<div class="nrseo-mb-schema is-live"><p><strong>' . esc_html__( 'Structured data from Nice Rank', 'nice-rank-seo' ) . '</strong> ';
			/* translators: %s: schema type, for example LocalBusiness */
			echo esc_html( sprintf( __( 'A %s schema is on this page.', 'nice-rank-seo' ), $live['type'] ) ) . '</p>';
			echo '<label class="nrseo-mb-option"><input type="checkbox" name="nrseo_schema_remove" value="1"><span>' . esc_html__( 'Remove from this page', 'nice-rank-seo' ) . '</span></label></div>';
		}

		echo '<div class="nrseo-mb-tabs" role="tablist" aria-label="' . esc_attr__( 'Nice Rank SEO', 'nice-rank-seo' ) . '">';
		echo wp_kses( $tab( 'search', 'seo', __( 'Search appearance', 'nice-rank-seo' ), true ), nrseo_allowed_html() );
		echo wp_kses( $tab( 'checks', 'tasks', __( 'Checks', 'nice-rank-seo' ), false, $saved ? '<b class="nrseo-mb-count ' . ( $todo ? 'is-todo' : 'is-ok' ) . '">' . (int) ( $todo ? count( $todo ) : count( $done ) ) . '</b>' : '' ), nrseo_allowed_html() );
		echo wp_kses( $tab( 'advanced', 'settings', __( 'Advanced', 'nice-rank-seo' ), false ), nrseo_allowed_html() );
		echo '</div>';

		// Search appearance.
		echo '<div class="nrseo-mb-panel" id="nrseo-panel-search" role="tabpanel" aria-labelledby="nrseo-tab-search">';
		echo '<div class="nrseo-mb-field"><label for="nrseo-mb-keyword">' . esc_html__( 'Target keyword', 'nice-rank-seo' ) . '</label><input type="text" id="nrseo-mb-keyword" name="nrseo_keyword" value="' . esc_attr( $keyword ) . '" autocomplete="off"><p class="nrseo-mb-help">' . esc_html__( 'The main word or phrase you want this page to be found for.', 'nice-rank-seo' ) . '</p></div>';

		echo '<div class="nrseo-mb-field"><div class="nrseo-mb-row"><span class="nrseo-mb-label">' . esc_html__( 'Google preview', 'nice-rank-seo' ) . '</span><span class="nrseo-mb-seg" role="group" aria-label="' . esc_attr__( 'Preview as', 'nice-rank-seo' ) . '"><button type="button" data-device="mobile" aria-pressed="true" class="is-on">' . esc_html__( 'Mobile', 'nice-rank-seo' ) . '</button><button type="button" data-device="desktop" aria-pressed="false">' . esc_html__( 'Desktop', 'nice-rank-seo' ) . '</button></span></div>';
		echo '<div class="nrseo-serp is-mobile" aria-live="polite"><div class="nrseo-serp-site">' . ( $icon ? '<img src="' . esc_url( $icon ) . '" alt="" width="28" height="28">' : '<span class="nrseo-serp-icon" aria-hidden="true">' . esc_html( strtoupper( function_exists( 'mb_substr' ) ? mb_substr( self::site_name(), 0, 1 ) : substr( self::site_name(), 0, 1 ) ) ) . '</span>' ) . '<span class="nrseo-serp-who"><strong>' . esc_html( self::site_name() ) . '</strong><span>' . esc_html( $host . ( '' !== $path ? ' › ' . str_replace( '/', ' › ', $path ) : '' ) ) . '</span></span></div><div class="nrseo-serp-title"></div><div class="nrseo-serp-desc"></div></div></div>';

		echo '<div class="nrseo-mb-field"><div class="nrseo-mb-row"><label for="nrseo-mb-title">' . esc_html__( 'Search title', 'nice-rank-seo' ) . '</label><span class="nrseo-mb-len" data-for="title"></span></div><input type="text" id="nrseo-mb-title" name="nrseo_title" value="' . esc_attr( $title ) . '" placeholder="' . esc_attr( $fallback ) . '" autocomplete="off"><div class="nrseo-bar"><span></span></div>';
		echo wp_kses( '<div class="nrseo-mb-chips"><span>' . esc_html__( 'Insert', 'nice-rank-seo' ) . '</span>' . $chip( '%title%', __( 'Title', 'nice-rank-seo' ) ) . $chip( '%sep%', __( 'Separator', 'nice-rank-seo' ) ) . $chip( '%sitename%', __( 'Site name', 'nice-rank-seo' ) ) . '</div>', nrseo_allowed_html() );
		echo '<p class="nrseo-mb-help">' . esc_html__( 'Leave empty to use the template from Settings.', 'nice-rank-seo' ) . '</p></div>';

		echo '<div class="nrseo-mb-field"><div class="nrseo-mb-row"><label for="nrseo-mb-desc">' . esc_html__( 'Description', 'nice-rank-seo' ) . '</label><span class="nrseo-mb-len" data-for="desc"></span></div><textarea rows="3" id="nrseo-mb-desc" name="nrseo_description">' . esc_textarea( $desc ) . '</textarea><div class="nrseo-bar"><span></span></div><p class="nrseo-mb-help">' . esc_html__( 'The line under the title in search results. Without one, the start of the page is used.', 'nice-rank-seo' ) . '</p></div>';
		echo '</div>';

		// Checks.
		echo '<div class="nrseo-mb-panel" id="nrseo-panel-checks" role="tabpanel" aria-labelledby="nrseo-tab-checks" hidden>';
		if ( ! $saved ) {
			echo '<p class="nrseo-mb-empty">' . esc_html__( 'Save the page to see its checks.', 'nice-rank-seo' ) . '</p>';
		} else {
			$groups = array(
				/* translators: %d: number of checks */
				array( 'is-todo', sprintf( __( 'To fix (%d)', 'nice-rank-seo' ), count( $todo ) ), $todo, __( 'To do:', 'nice-rank-seo' ) ),
				/* translators: %d: number of checks */
				array( 'is-ok', sprintf( __( 'Passed (%d)', 'nice-rank-seo' ), count( $done ) ), $done, __( 'Done:', 'nice-rank-seo' ) ),
			);
			foreach ( $groups as $g ) {
				if ( ! $g[2] ) {
					continue;
				}
				echo '<h3 class="nrseo-mb-group">' . esc_html( $g[1] ) . '</h3><ul class="nrseo-mb-checks">';
				foreach ( $g[2] as $text ) {
					echo '<li class="' . esc_attr( $g[0] ) . '"><span class="screen-reader-text">' . esc_html( $g[3] ) . '</span>' . esc_html( $text ) . '</li>';
				}
				echo '</ul>';
			}
			echo '<p class="nrseo-mb-help">' . esc_html__( 'The checks update when you save.', 'nice-rank-seo' ) . '</p>';
		}
		echo '</div>';

		// Advanced.
		echo '<div class="nrseo-mb-panel" id="nrseo-panel-advanced" role="tabpanel" aria-labelledby="nrseo-tab-advanced" hidden>';
		echo '<label class="nrseo-mb-option"><input type="checkbox" name="nrseo_noindex" value="1"' . checked( (bool) get_post_meta( $post->ID, '_nrseo_noindex', true ), true, false ) . '><span><strong>' . esc_html__( 'Hide this page from search engines', 'nice-rank-seo' ) . '</strong><small>' . esc_html__( 'Asks Google and other search engines not to show this page in results. People with the link can still open it.', 'nice-rank-seo' ) . '</small></span></label>';
		echo '</div>';

		echo '</div>';
	}

	public static function save_meta_box( $post_id, $post ) {
		if ( ! isset( $_POST['nrseo_meta_box_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nrseo_meta_box_nonce'] ) ), 'nrseo_meta_box' ) ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$values = array(
			'_nrseo_title'       => isset( $_POST['nrseo_title'] ) ? sanitize_text_field( wp_unslash( $_POST['nrseo_title'] ) ) : '',
			'_nrseo_description' => isset( $_POST['nrseo_description'] ) ? sanitize_text_field( wp_unslash( $_POST['nrseo_description'] ) ) : '',
			'_nrseo_keyword'     => isset( $_POST['nrseo_keyword'] ) ? sanitize_text_field( wp_unslash( $_POST['nrseo_keyword'] ) ) : '',
			'_nrseo_noindex'     => empty( $_POST['nrseo_noindex'] ) ? '' : '1',
		);
		foreach ( $values as $key => $value ) {
			if ( '' === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $value );
			}
		}
		// Structured data from Nice Rank: added only when a person ticks the box, removed the same way.
		if ( ! empty( $_POST['nrseo_schema_remove'] ) ) {
			delete_post_meta( $post_id, '_nrseo_schema_live' );
		}
		$pending = get_post_meta( $post_id, '_nrseo_schema_pending', true );
		if ( ! empty( $_POST['nrseo_schema_approve'] ) && is_array( $pending ) && ! empty( $pending['json'] ) ) {
			update_post_meta( $post_id, '_nrseo_schema_live', array_merge( $pending, array( 'approved' => time(), 'approved_by' => get_current_user_id() ) ) );
			delete_post_meta( $post_id, '_nrseo_schema_pending' );
		}
	}
}
