<?php
/**
 * Front end: content filter, click tracking endpoint and cache upkeep.
 *
 * @package AriLinks
 */

defined( 'ABSPATH' ) || exit;

class AriLinks_Frontend {

	const META = '_arilinks_off';

	public static function init() {
		add_filter( 'the_content', array( __CLASS__, 'filter_content' ), 30 );
		add_shortcode( 'arilinks_skip', array( __CLASS__, 'skip_shortcode' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 90 );

		// Keep cached target URLs correct when a target page changes.
		add_action( 'save_post', array( __CLASS__, 'maybe_bump' ), 20 );
		add_action( 'trashed_post', array( __CLASS__, 'maybe_bump' ) );
		add_action( 'untrashed_post', array( __CLASS__, 'maybe_bump' ) );
		add_action( 'deleted_post', array( __CLASS__, 'post_deleted' ) );
		add_action( 'update_option_permalink_structure', array( 'AriLinks_DB', 'bump' ) );
		add_action( 'update_option_home', array( 'AriLinks_DB', 'bump' ) );
	}

	/**
	 * [arilinks_skip]text that must not be linked[/arilinks_skip]
	 */
	public static function skip_shortcode( $atts, $content = '' ) {
		return wp_kses_post( AriLinks_Linker::SKIP_START . do_shortcode( (string) $content ) . AriLinks_Linker::SKIP_END );
	}

	/**
	 * Does this post accept automatic links according to the settings?
	 * (No request checks, so it can also be used by the link report.)
	 */
	public static function post_allowed( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return false;
		}
		$s = AriLinks_Settings::all();
		if ( ! in_array( $post->post_type, (array) $s['post_types'], true ) ) {
			return false;
		}
		if ( in_array( (int) $post->ID, AriLinks_Settings::parse_ids( $s['ignore_ids'] ), true ) ) {
			return false;
		}
		if ( get_post_meta( $post->ID, self::META, true ) || '' !== $post->post_password ) {
			return false;
		}
		return true;
	}

	/**
	 * Should automatic links be added to this post in the current request?
	 */
	public static function is_allowed( $post ) {
		if ( ! $post instanceof WP_Post || is_admin() || is_feed() || ! is_singular() ) {
			return false;
		}
		// Only the main article, never related-post loops, widgets or excerpts.
		if ( (int) get_queried_object_id() !== (int) $post->ID || doing_filter( 'get_the_excerpt' ) ) {
			return false;
		}
		if ( post_password_required( $post ) ) {
			return false;
		}
		/**
		 * Last word on whether a post gets automatic links in this request.
		 *
		 * @param bool    $allowed Whether links are added.
		 * @param WP_Post $post    The post.
		 */
		return (bool) apply_filters( 'arilinks_is_allowed', self::post_allowed( $post ), $post );
	}

	/**
	 * Public helper for add-ons: link any HTML that belongs to the current post.
	 */
	public static function link_html( $html, $post = null ) {
		$post = $post ? get_post( $post ) : get_post();
		if ( ! self::is_allowed( $post ) ) {
			return $html;
		}
		$out = AriLinks_Linker::process( $html, $post );
		self::maybe_enqueue( $out );
		return $out;
	}

	/** @var int|null Automatic links placed in the main content of this request. */
	private static $page_count = null;

	/**
	 * Is an administrator viewing the page with link highlighting switched on?
	 */
	public static function highlighting() {
		return isset( $_GET['arilinks_highlight'] ) && is_user_logged_in() && current_user_can( 'manage_options' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display switch.
	}

	/**
	 * Admin bar entry on single pages: how many automatic links the page has,
	 * and a switch that highlights them.
	 *
	 * @param WP_Admin_Bar $bar Admin bar.
	 */
	public static function admin_bar( $bar ) {
		if ( is_admin() || ! is_singular() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		$on = self::highlighting();
		if ( ! self::post_allowed( $post ) ) {
			$title = __( 'AriLinks: off on this page', 'arilinks' );
		} else {
			if ( null === self::$page_count ) {
				$html = str_replace( array( '[arilinks_skip]', '[/arilinks_skip]' ), array( AriLinks_Linker::SKIP_START, AriLinks_Linker::SKIP_END ), (string) $post->post_content );
				AriLinks_Linker::process( $html, $post );
				self::$page_count = count( AriLinks_Linker::$last_links );
			}
			/* translators: %d: number of automatic links on this page */
			$title = sprintf( _n( 'AriLinks: %d link', 'AriLinks: %d links', self::$page_count, 'arilinks' ), self::$page_count );
		}
		$bar->add_node(
			array(
				'id'    => 'arilinks',
				'title' => esc_html( $title ),
				'href'  => $on ? remove_query_arg( 'arilinks_highlight' ) : add_query_arg( 'arilinks_highlight', '1' ),
			)
		);
		$bar->add_node(
			array(
				'parent' => 'arilinks',
				'id'     => 'arilinks-highlight',
				'title'  => $on ? esc_html__( 'Stop highlighting', 'arilinks' ) : esc_html__( 'Highlight automatic links', 'arilinks' ),
				'href'   => $on ? remove_query_arg( 'arilinks_highlight' ) : add_query_arg( 'arilinks_highlight', '1' ),
			)
		);
		$bar->add_node(
			array(
				'parent' => 'arilinks',
				'id'     => 'arilinks-manage',
				'title'  => esc_html__( 'Manage links', 'arilinks' ),
				'href'   => admin_url( 'admin.php?page=arilinks' ),
			)
		);
	}

	private static function enqueue_highlight() {
		wp_register_style( 'arilinks-highlight', false, array(), ARILINKS_VERSION );
		wp_enqueue_style( 'arilinks-highlight' );
		wp_add_inline_style( 'arilinks-highlight', 'a[data-arilinks-kw]{outline:2px solid #8B7CF6;outline-offset:2px;border-radius:3px;background:rgba(139,124,246,.14)}a[data-arilinks-kw]:hover{background:rgba(255,92,157,.18)}' );
	}

	public static function filter_content( $content ) {
		// in_the_loop() is not used on purpose: block themes render post content
		// outside the classic loop. The queried-object check in is_allowed() keeps
		// links to the main article.
		if ( ! is_main_query() ) {
			return $content;
		}
		$post = get_post();
		if ( ! self::is_allowed( $post ) ) {
			return $content;
		}

		/**
		 * Short-circuit with ready-made HTML (used by the Pro cache).
		 *
		 * @param string|null $pre     Return a string to skip processing.
		 * @param string      $content Original HTML.
		 * @param WP_Post     $post    The post.
		 */
		$highlight = self::highlighting();
		$out       = $highlight ? null : apply_filters( 'arilinks_pre_filter', null, $content, $post );
		if ( ! is_string( $out ) ) {
			AriLinks_Linker::$highlight = $highlight;
			$out                        = AriLinks_Linker::process( $content, $post );
			AriLinks_Linker::$highlight = false;
			self::$page_count           = count( AriLinks_Linker::$last_links );
			if ( ! $highlight ) {
				do_action( 'arilinks_after_process', $post, $content, $out );
			}
		}
		if ( $highlight ) {
			self::enqueue_highlight();
		}

		self::maybe_enqueue( $out );
		return $out;
	}

	private static function maybe_enqueue( $html ) {
		if ( ! AriLinks_Settings::get( 'track_clicks' ) || false === strpos( (string) $html, 'data-arilink=' ) ) {
			return;
		}
		wp_enqueue_script( 'arilinks', ARILINKS_URL . 'assets/js/arilinks.js', array(), ARILINKS_VERSION, true );
		wp_add_inline_script( 'arilinks', 'window.AriLinksData=' . wp_json_encode( array( 'url' => esc_url_raw( rest_url( 'arilinks/v1/click' ) ) ) ) . ';', 'before' );
	}

	/* ------------------------------------------------------------------ *
	 * Cache upkeep
	 * ------------------------------------------------------------------ */

	public static function maybe_bump( $post_id ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( AriLinks_DB::is_target( $post_id ) ) {
			AriLinks_DB::bump();
		}
	}

	public static function post_deleted( $post_id ) {
		self::maybe_bump( $post_id );
		AriLinks_DB::delete_index( $post_id );
	}

	/* ------------------------------------------------------------------ *
	 * Click tracking (public, rate limited, counts only)
	 * ------------------------------------------------------------------ */

	public static function register_rest() {
		register_rest_route(
			'arilinks/v1',
			'/click',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_click' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id' => array(
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	public static function rest_click( WP_REST_Request $request ) {
		$id = absint( $request->get_param( 'id' ) );
		if ( ! $id || ! AriLinks_Settings::get( 'track_clicks' ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 400 );
		}
		// Only count links that exist and are active. Checked against the cached
		// rule list before anything is stored, so requests with made-up IDs
		// cannot fill the database with rate-limit entries.
		if ( ! in_array( $id, array_map( 'intval', wp_list_pluck( AriLinks_DB::active_rules(), 'id' ) ), true ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 404 );
		}

		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) ) : '';
		if ( '' === $agent || preg_match( '/bot|crawl|spider|slurp|preview|headless|lighthouse/', $agent ) ) {
			return new WP_REST_Response( array( 'ok' => true ), 200 );
		}

		// Short rate limit per visitor and link. The address is hashed with the
		// site's secret salt and the entry expires after 20 seconds.
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'arilinks_c_' . substr( wp_hash( $ip . '|' . $id ), 0, 20 );
		if ( false === get_transient( $key ) ) {
			set_transient( $key, 1, 20 );
			AriLinks_DB::record_click( $id );
		}
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}
}
