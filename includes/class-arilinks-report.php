<?php
/**
 * Link report: scans content for internal, external and automatic links,
 * finds orphan pages and shows link counts in the post list.
 *
 * @package AriLinks
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- AriLinks keeps its own tables; every query goes through $wpdb->prepare(), with %i for table and column names, and caching is handled by the rules transient.

class AriLinks_Report {

	const BATCH = 25;

	/** @var array URL => post ID, per request. */
	private static $url_ids = array();
	/** @var array Link address => broken target, per request. */
	private static $broken = array();

	/** @var array|null Prefetched rows for the post list column. */
	private static $column_rows = null;

	const CRON  = 'arilinks_rescan';
	const STATE = 'arilinks_rescan_state';

	public static function init() {
		add_action( 'save_post', array( __CLASS__, 'on_save' ), 30, 2 );
		add_action( 'deleted_post', array( __CLASS__, 'on_delete' ), 30 );
		add_action( 'wp_ajax_arilinks_scan', array( __CLASS__, 'ajax_scan' ) );

		// Keep the report up to date by itself: rescan in the background
		// whenever rules, settings or a target page change.
		add_action( 'arilinks_rules_changed', array( __CLASS__, 'schedule' ) );
		add_action( self::CRON, array( __CLASS__, 'cron_run' ) );
		add_action( 'init', array( __CLASS__, 'maybe_schedule' ), 20 );

		if ( is_admin() && AriLinks_Settings::get( 'list_column' ) ) {
			add_action( 'admin_init', array( __CLASS__, 'register_columns' ) );
		}
	}

	public static function has_index() {
		return (bool) get_option( 'arilinks_index_version' );
	}

	/** True when rules or settings changed after the last full scan. */
	public static function is_stale() {
		return self::has_index() && get_option( 'arilinks_index_version' ) !== AriLinks_DB::version();
	}

	/** True when the report is missing or out of date. */
	public static function needs_scan() {
		return ! self::has_index() || self::is_stale();
	}

	/* ------------------------------------------------------------------ *
	 * Background rescan
	 * ------------------------------------------------------------------ */

	/** Queue a background rescan shortly (several quick changes share one run). */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time() + 30, self::CRON );
		}
	}

	/** Make sure an out-of-date report is being refreshed. Cheap: two option reads. */
	public static function maybe_schedule() {
		if ( self::needs_scan() && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time() + 30, self::CRON );
		}
	}

	/** WP-Cron: scan for up to 15 seconds, then hand over to the next run. */
	public static function cron_run() {
		$until = microtime( true ) + 15;
		do {
			$p = self::step();
		} while ( ! $p['done'] && microtime( true ) < $until );
		if ( ! $p['done'] ) {
			wp_schedule_single_event( time() + 15, self::CRON );
		}
	}

	/**
	 * Progress of the running scan, or null when the report is up to date.
	 *
	 * @return array{done:int,total:int}|null
	 */
	public static function progress() {
		if ( ! self::needs_scan() ) {
			return null;
		}
		$st = get_option( self::STATE );
		if ( ! is_array( $st ) || ( isset( $st['version'] ) && AriLinks_DB::version() !== $st['version'] ) ) {
			return array(
				'done'  => 0,
				'total' => 0,
			);
		}
		return array(
			'done'  => (int) $st['offset'],
			'total' => (int) $st['total'],
		);
	}

	/**
	 * Scan the next batch. The existing report stays visible while it runs;
	 * pages that left the report are removed when the run finishes.
	 *
	 * @return array{next:int,total:int,done:bool}
	 */
	public static function step() {
		// Fresh answers for every batch: page statuses and redirects can change between batches.
		self::$url_ids = array();
		self::$broken  = array();
		$version = AriLinks_DB::version();
		$st      = get_option( self::STATE );
		if ( ! is_array( $st ) || ! isset( $st['version'] ) || $st['version'] !== $version ) {
			$st = array(
				'version' => $version,
				'offset'  => 0,
				'total'   => 0,
				'started' => current_time( 'mysql', true ),
			);
		}

		$batch = self::batch( (int) $st['offset'] );
		if ( $batch['ids'] ) {
			_prime_post_caches( $batch['ids'], false, true );
		}
		foreach ( $batch['ids'] as $id ) {
			self::scan_post( $id );
		}
		$st['offset'] = (int) $st['offset'] + count( $batch['ids'] );
		$st['total']  = (int) $batch['total'];
		$done         = ! $batch['ids'] || $st['offset'] >= $st['total'];

		if ( $done ) {
			AriLinks_DB::prune_index( (array) AriLinks_Settings::get( 'post_types' ) );
			delete_option( self::STATE );
			if ( AriLinks_DB::version() === $version ) {
				update_option( 'arilinks_index_version', $version, false );
			} else {
				$done = false; // Something changed during the run: start over.
			}
		} else {
			update_option( self::STATE, $st, false );
		}

		return array(
			'next'  => (int) $st['offset'],
			'total' => (int) $st['total'],
			'done'  => $done,
		);
	}

	/* ------------------------------------------------------------------ *
	 * Scanning
	 * ------------------------------------------------------------------ */

	private static function home_host() {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return strtolower( preg_replace( '/^www\./i', '', (string) $host ) );
	}

	/**
	 * Is this href a link to this site? Returns the absolute URL or ''.
	 */
	private static function internal_url( $href ) {
		$href = html_entity_decode( trim( (string) $href ), ENT_QUOTES, 'UTF-8' );
		if ( '' === $href || '#' === $href[0] || preg_match( '/^(mailto|tel|javascript|data|sms):/i', $href ) ) {
			return '';
		}
		if ( 0 === strpos( $href, '/' ) && 0 !== strpos( $href, '//' ) ) {
			return home_url( $href );
		}
		if ( 0 === strpos( $href, '//' ) ) {
			$href = 'https:' . $href;
		}
		$host = wp_parse_url( $href, PHP_URL_HOST );
		if ( ! $host ) {
			return '';
		}
		return strtolower( preg_replace( '/^www\./i', '', $host ) ) === self::home_host() ? $href : '';
	}

	private static function is_external( $href ) {
		return (bool) preg_match( '#^(https?:)?//#i', trim( (string) $href ) ) && '' === self::internal_url( $href );
	}

	private static function url_to_id( $url ) {
		$key = strtok( $url, '#' );
		if ( ! isset( self::$url_ids[ $key ] ) ) {
			self::$url_ids[ $key ] = (int) url_to_postid( $key );
		}
		return self::$url_ids[ $key ];
	}

	/**
	 * Scan one post and store the result.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function scan_post( $post ) {
		$post = get_post( $post );
		if ( ! $post || 'publish' !== $post->post_status ) {
			return;
		}
		$content = (string) $post->post_content;
		$text    = wp_strip_all_tags( strip_shortcodes( $content ) );
		$words   = preg_match_all( '/[\p{L}\p{N}]+/u', $text );

		$internal = 0;
		$external = 0;
		$edges    = array();
		$broken   = array();

		if ( preg_match_all( '/<a\s[^>]*?href\s*=\s*(["\'])(.*?)\1/is', $content, $m ) ) {
			foreach ( $m[2] as $href ) {
				$url = self::internal_url( $href );
				if ( '' !== $url ) {
					++$internal;
					$target = self::url_to_id( $url );
					if ( $target ) {
						$edges[] = array( $target, 0 );
					}
					$bad = self::broken_target( $url, $target );
					if ( $bad ) {
						$broken[] = array( $href, $bad[0], $bad[1] );
					}
				} elseif ( self::is_external( $href ) ) {
					++$external;
				}
			}
		}

		// Simulate the automatic links visitors see on this post.
		$auto       = 0;
		$placements = array();
		if ( AriLinks_Frontend::post_allowed( $post ) ) {
			$html = str_replace( array( '[arilinks_skip]', '[/arilinks_skip]' ), array( AriLinks_Linker::SKIP_START, AriLinks_Linker::SKIP_END ), $content );
			AriLinks_Linker::process( $html, $post );
			foreach ( AriLinks_Linker::$last_links as $link ) {
				++$auto;
				$placements[ $link['rule'] ] = isset( $placements[ $link['rule'] ] ) ? $placements[ $link['rule'] ] + 1 : 1;
				$target = $link['target'] ? $link['target'] : self::url_to_id( $link['url'] );
				if ( $target ) {
					$edges[] = array( $target, 1 );
				}
			}
		}

		AriLinks_DB::save_index(
			$post->ID,
			array(
				'words'        => $words,
				'internal_out' => $internal,
				'external_out' => $external,
				'auto_out'     => $auto,
			),
			$edges,
			$placements,
			$broken
		);
	}

	/**
	 * Keep the index fresh for a post that was just saved.
	 */
	public static function on_save( $post_id, $post ) {
		if ( ! self::has_index() || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		// Pages that link to this one may now have a link visitors cannot open (or no longer).
		$linking = AriLinks_DB::pages_linking_to( $post_id );
		if ( 'publish' === $post->post_status && in_array( $post->post_type, (array) AriLinks_Settings::get( 'post_types' ), true ) ) {
			self::scan_post( $post );
		} else {
			AriLinks_DB::delete_index( $post_id );
		}
		self::rescan_pages( $linking, $post_id );
	}

	/** A page was deleted for good: refresh the pages that pointed to it. */
	public static function on_delete( $post_id ) {
		if ( ! self::has_index() ) {
			return;
		}
		$linking = AriLinks_DB::pages_linking_to( $post_id );
		AriLinks_DB::delete_index( $post_id );
		// Core clears the post cache only after this hook, so the rescan would still find the deleted page.
		clean_post_cache( $post_id );
		self::rescan_pages( $linking, $post_id );
	}

	private static function rescan_pages( array $ids, $skip ) {
		self::$url_ids = array();
		self::$broken  = array();
		foreach ( $ids as $id ) {
			if ( (int) $id !== (int) $skip ) {
				self::scan_post( (int) $id );
			}
		}
	}

	/**
	 * Does an internal link point to a page that exists but visitors cannot open
	 * (trash, draft, pending review, private, scheduled)? Links WordPress cannot
	 * match to any page are left alone: they may be archives, files or redirects.
	 *
	 * @return array|null array( target_id, status ) or null.
	 */
	private static function broken_target( $url, $target ) {
		$key = strtok( $url, '#' );
		if ( array_key_exists( $key, self::$broken ) ) {
			return self::$broken[ $key ];
		}
		$hit = null;
		if ( $target ) {
			$p = get_post( $target );
			if ( $p && ! in_array( $p->post_status, array( 'publish', 'inherit' ), true ) ) {
				$hit = array( (int) $p->ID, $p->post_status );
			}
		} else {
			$path = trim( (string) wp_parse_url( $key, PHP_URL_PATH ), '/' );
			$slug = $path ? sanitize_title( rawurldecode( basename( $path ) ) ) : '';
			if ( '' !== $slug ) {
				global $wpdb;
				$types = array_values( array_filter( array_map( 'sanitize_key', get_post_types( array( 'public' => true ) ) ) ) );
				$ids   = $types ? $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM %i WHERE post_name IN (%s, %s) AND post_status IN ('draft','pending','private','future','trash') AND post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') LIMIT 5', array_merge( array( $wpdb->posts, $slug, $slug . '__trashed' ), $types ) ) ) : array();
				$want  = strtolower( untrailingslashit( rawurldecode( (string) wp_parse_url( $key, PHP_URL_PATH ) ) ) );
				foreach ( (array) $ids as $id ) {
					$p = get_post( (int) $id );
					if ( ! $p ) {
						continue;
					}
					// Only when the link is exactly the address this page has when it is published.
					$as              = clone $p;
					$as->post_status = 'publish';
					$as->post_name   = preg_replace( '/__trashed$/', '', $as->post_name );
					$would           = strtolower( untrailingslashit( rawurldecode( (string) wp_parse_url( get_permalink( $as ), PHP_URL_PATH ) ) ) );
					if ( '' !== $would && $would === $want ) {
						$hit = array( (int) $p->ID, $p->post_status );
						break;
					}
				}
			}
		}
		if ( $hit && self::redirected( $key ) ) {
			$hit = null; // The old address leads somewhere: visitors do not get an error page.
		}
		self::$broken[ $key ] = $hit;
		return $hit;
	}

	/**
	 * Does this address on the site redirect (or still open)? Checked only for
	 * links that already point to a page visitors cannot open.
	 * 1. The arilinks_link_redirects filter (true / false; null = no answer).
	 * 2. AriSEO's redirect manager, read directly.
	 * 3. One HEAD request to the address, without following redirects.
	 *    A 3xx with a Location or a 2xx means it is not broken. If the request
	 *    fails (some hosts block requests to themselves), the link stays listed.
	 */
	private static function redirected( $url ) {
		$answer = apply_filters( 'arilinks_link_redirects', null, $url );
		if ( null !== $answer ) {
			return (bool) $answer;
		}
		if ( class_exists( 'AriSEO_Redirects' ) && method_exists( 'AriSEO_Redirects', 'find' ) && method_exists( 'AriSEO_Redirects', 'normalize' ) ) {
			try {
				$enabled = ! class_exists( 'AriSEO_Options' ) || ! method_exists( 'AriSEO_Options', 'get' ) || AriSEO_Options::get( 'redirects_enabled' );
				$path    = AriSEO_Redirects::normalize( $url );
				$query   = method_exists( 'AriSEO_Redirects', 'normalize_query' ) ? AriSEO_Redirects::normalize_query( (string) wp_parse_url( $url, PHP_URL_QUERY ) ) : '';
				if ( $enabled && '' !== $path && AriSEO_Redirects::find( $path, $query ) ) {
					return true;
				}
			} catch ( Throwable $e ) {
				unset( $e ); // Fall through to the request check.
			}
		}
		$res = wp_remote_head(
			$url,
			array(
				'redirection' => 0,
				'timeout'     => 5,
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core filter.
				'user-agent'  => 'AriLinks/' . ARILINKS_VERSION . ' (link check; ' . home_url( '/' ) . ')',
			)
		);
		if ( is_wp_error( $res ) ) {
			return false;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( $code >= 300 && $code < 400 ) {
			return '' !== (string) wp_remote_retrieve_header( $res, 'location' );
		}
		return $code >= 200 && $code < 300;
	}

	/**
	 * Published posts that the report covers.
	 *
	 * @return array{ids:int[],total:int}
	 */
	private static function batch( $offset ) {
		$q = new WP_Query(
			array(
				'post_type'              => (array) AriLinks_Settings::get( 'post_types' ),
				'post_status'            => 'publish',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'posts_per_page'         => self::BATCH,
				'offset'                 => (int) $offset,
				'no_found_rows'          => false,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false,
				'ignore_sticky_posts'    => true,
			)
		);
		return array(
			'ids'   => array_map( 'intval', $q->posts ),
			'total' => (int) $q->found_posts,
		);
	}

	public static function ajax_scan() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'arilinks' ) ), 403 );
		}
		check_ajax_referer( 'arilinks_scan', 'nonce' );

		// "Scan again" forces a fresh run even when the report looks current.
		if ( ! empty( $_POST['restart'] ) ) {
			delete_option( self::STATE );
			if ( self::has_index() ) {
				update_option( 'arilinks_index_version', 'restart', false ); // Out of date, but the old report stays visible.
			}
		}
		wp_send_json_success( self::step() );
	}

	/* ------------------------------------------------------------------ *
	 * Post list column
	 * ------------------------------------------------------------------ */

	public static function register_columns() {
		if ( ! self::has_index() || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		foreach ( (array) AriLinks_Settings::get( 'post_types' ) as $type ) {
			add_filter( "manage_{$type}_posts_columns", array( __CLASS__, 'add_column' ) );
			add_action( "manage_{$type}_posts_custom_column", array( __CLASS__, 'render_column' ), 10, 2 );
		}
	}

	public static function add_column( $columns ) {
		$columns['arilinks'] = __( 'Links', 'arilinks' );
		return $columns;
	}

	public static function render_column( $column, $post_id ) {
		if ( 'arilinks' !== $column ) {
			return;
		}
		if ( null === self::$column_rows ) {
			self::$column_rows = array();
			global $wp_query, $wpdb;
			$ids = $wp_query && $wp_query->posts ? wp_list_pluck( $wp_query->posts, 'ID' ) : array( $post_id );
			$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
			if ( $ids ) {
				$rows    = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE post_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( AriLinks_DB::index_table() ), $ids ) ), ARRAY_A );
				$inbound = AriLinks_DB::inbound_counts( $ids );
				foreach ( (array) $rows as $r ) {
					$r['inbound']                             = isset( $inbound[ (int) $r['post_id'] ] ) ? $inbound[ (int) $r['post_id'] ] : 0;
					self::$column_rows[ (int) $r['post_id'] ] = $r;
				}
			}
		}
		$r = isset( self::$column_rows[ (int) $post_id ] ) ? self::$column_rows[ (int) $post_id ] : null;
		if ( ! $r ) {
			echo '<span class="arilinks-muted" aria-label="' . esc_attr__( 'Not scanned yet', 'arilinks' ) . '">—</span>';
			return;
		}
		$out = (int) $r['internal_out'] + (int) $r['auto_out'];
		printf(
			'<span title="%1$s">↓ %2$s</span> &nbsp; <span title="%3$s">↑ %4$s</span>%5$s',
			esc_attr__( 'Internal links pointing to this page', 'arilinks' ),
			esc_html( number_format_i18n( (int) $r['inbound'] ) ),
			esc_attr__( 'Internal links on this page (manual and automatic)', 'arilinks' ),
			esc_html( number_format_i18n( $out ) ),
			0 === (int) $r['inbound'] ? ' <span class="arilinks-flag">' . esc_html__( 'Orphan', 'arilinks' ) . '</span>' : ''
		);
	}
}
