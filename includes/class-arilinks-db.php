<?php
/**
 * Database layer: rules, click statistics and the link index.
 *
 * @package AriLinks
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- AriLinks keeps its own tables; every query goes through $wpdb->prepare(), with %i for table and column names, and caching is handled by the rules transient.

class AriLinks_DB {

	const DB_VERSION = '4';

	public static function rules_table() {
		global $wpdb;
		return $wpdb->prefix . 'arilinks_rules';
	}

	public static function stats_table() {
		global $wpdb;
		return $wpdb->prefix . 'arilinks_stats';
	}

	public static function index_table() {
		global $wpdb;
		return $wpdb->prefix . 'arilinks_index';
	}

	public static function broken_table() {
		global $wpdb;
		return $wpdb->prefix . 'arilinks_broken';
	}

	public static function placements_table() {
		global $wpdb;
		return $wpdb->prefix . 'arilinks_placements';
	}

	public static function edges_table() {
		global $wpdb;
		return $wpdb->prefix . 'arilinks_edges';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$rules   = self::rules_table();
		$stats   = self::stats_table();
		$index   = self::index_table();
		$edges   = self::edges_table();
		$places  = self::placements_table();

		dbDelta(
			"CREATE TABLE {$rules} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			keyword varchar(191) NOT NULL,
			variants text NULL,
			url text NOT NULL,
			target_post bigint(20) unsigned NOT NULL DEFAULT 0,
			post_types varchar(255) NOT NULL DEFAULT '',
			source varchar(20) NOT NULL DEFAULT 'manual',
			nofollow tinyint(1) NOT NULL DEFAULT 0,
			new_tab tinyint(1) NOT NULL DEFAULT 0,
			case_sensitive tinyint(1) NOT NULL DEFAULT 0,
			max_per_post smallint(5) unsigned NOT NULL DEFAULT 1,
			only_posts text NULL,
			conditions longtext NULL,
			status tinyint(1) NOT NULL DEFAULT 1,
			clicks bigint(20) unsigned NOT NULL DEFAULT 0,
			created datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY keyword (keyword),
			KEY status (status),
			KEY target_post (target_post)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$stats} (
			rule_id bigint(20) unsigned NOT NULL,
			day date NOT NULL,
			clicks int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (rule_id,day),
			KEY day (day)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$index} (
			post_id bigint(20) unsigned NOT NULL,
			words int(10) unsigned NOT NULL DEFAULT 0,
			internal_out smallint(5) unsigned NOT NULL DEFAULT 0,
			external_out smallint(5) unsigned NOT NULL DEFAULT 0,
			auto_out smallint(5) unsigned NOT NULL DEFAULT 0,
			scanned datetime NOT NULL,
			PRIMARY KEY  (post_id)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$edges} (
			source_id bigint(20) unsigned NOT NULL,
			target_id bigint(20) unsigned NOT NULL,
			auto tinyint(1) NOT NULL DEFAULT 0,
			PRIMARY KEY  (source_id,target_id,auto),
			KEY target_id (target_id)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$places} (
			source_id bigint(20) unsigned NOT NULL,
			rule_id bigint(20) unsigned NOT NULL,
			hits smallint(5) unsigned NOT NULL DEFAULT 1,
			PRIMARY KEY  (source_id,rule_id),
			KEY rule_id (rule_id)
			) {$charset};"
		);

		$broken = self::broken_table();
		dbDelta(
			"CREATE TABLE {$broken} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source_id bigint(20) unsigned NOT NULL,
			target_id bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT '',
			url text NOT NULL,
			PRIMARY KEY  (id),
			KEY source_id (source_id)
			) {$charset};"
		);

		update_option( 'arilinks_db_version', self::DB_VERSION );
		AriLinks_Settings::install_defaults();
		self::bump();
	}

	public static function maybe_upgrade() {
		if ( get_option( 'arilinks_db_version' ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/* ------------------------------------------------------------------ *
	 * Rules cache
	 * ------------------------------------------------------------------ */

	/**
	 * Version number that changes whenever rules change (used in cache keys).
	 */
	public static function version() {
		return (string) get_option( 'arilinks_rules_version', '1' );
	}

	public static function bump() {
		delete_transient( 'arilinks_active_rules' );
		update_option( 'arilinks_rules_version', (string) time() . wp_rand( 10, 99 ), false );
		AriLinks_Conflicts::reset();
		/**
		 * Rules, settings or a target page changed, so automatic links may change.
		 */
		do_action( 'arilinks_rules_changed' );
	}

	/**
	 * All active rules, cached, with the target URL already resolved in `_url`.
	 * Rules that point at a post which is gone, unpublished or private are left
	 * out, so AriLinks never links to a page visitors cannot open.
	 *
	 * @return array
	 */
	public static function active_rules() {
		$rules = get_transient( 'arilinks_active_rules' );
		if ( is_array( $rules ) ) {
			return $rules;
		}

		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, keyword, variants, url, target_post, post_types, nofollow, new_tab, case_sensitive, max_per_post, only_posts, conditions FROM %i WHERE status = 1 ORDER BY id ASC', self::rules_table() ), ARRAY_A );
		$rows  = is_array( $rows ) ? $rows : array();

		$targets = array();
		foreach ( $rows as $r ) {
			if ( (int) $r['target_post'] ) {
				$targets[] = (int) $r['target_post'];
			}
		}
		if ( $targets ) {
			_prime_post_caches( array_unique( $targets ), false, false );
		}

		$rules = array();
		foreach ( $rows as $r ) {
			$target = (int) $r['target_post'];
			if ( $target ) {
				$p = get_post( $target );
				if ( ! $p || 'publish' !== $p->post_status || '' !== $p->post_password ) {
					continue;
				}
				$url = get_permalink( $p );
			} else {
				$url = AriLinks_Linker::normalize_url( $r['url'] );
			}
			if ( ! $url ) {
				continue;
			}
			$r['_url'] = $url;
			$rules[]   = $r;
		}

		set_transient( 'arilinks_active_rules', $rules, DAY_IN_SECONDS );
		return $rules;
	}

	/**
	 * Is this post the target of at least one rule?
	 */
	public static function is_target( $post_id ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE target_post = %d LIMIT 1', self::rules_table(), (int) $post_id ) );
	}

	/* ------------------------------------------------------------------ *
	 * CRUD
	 * ------------------------------------------------------------------ */

	/**
	 * Paged list of rules for the admin table.
	 *
	 * @param string $search  Search text.
	 * @param int    $page    Page number.
	 * @param int    $per_page Rows per page.
	 * @param string $orderby id|keyword|clicks.
	 * @param string $order   asc|desc.
	 * @param string $source  Optional source filter.
	 */
	public static function get_rules( $search = '', $page = 1, $per_page = 30, $orderby = 'id', $order = 'desc', $source = '', $status = '', $only_ids = null ) {
		global $wpdb;
		$per_page = max( 1, (int) $per_page );
		$offset   = max( 0, ( (int) $page - 1 ) * $per_page );

		// One fixed query: every filter is switched on or off by its own placeholder.
		$like      = '' === $search ? '' : '%' . $wpdb->esc_like( $search ) . '%';
		$status_on = ( 'paused' === $status || 'active' === $status ) ? 1 : 0;
		$status_is = 'active' === $status ? 1 : 0;
		$ids_on    = is_array( $only_ids ) ? 1 : 0;
		$ids       = $ids_on ? array_values( array_filter( array_map( 'absint', $only_ids ) ) ) : array();
		if ( $ids_on && ! $ids ) {
			return array(
				'rows'  => array(),
				'total' => 0,
			);
		}
		$id_list = implode( ',', $ids );

		$columns = array(
			'id'      => 'id',
			'keyword' => 'keyword',
			'clicks'  => 'clicks',
		);
		$col = isset( $columns[ $orderby ] ) ? $columns[ $orderby ] : 'id';
		$asc = 'asc' === strtolower( (string) $order ) ? 'asc' : 'desc';

		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE ( %s = '' OR keyword LIKE %s OR variants LIKE %s OR url LIKE %s ) AND ( %s = '' OR source = %s ) AND ( %d = 0 OR status = %d ) AND ( %d = 0 OR FIND_IN_SET( id, %s ) > 0 )",
				self::rules_table(),
				$like,
				$like,
				$like,
				$like,
				(string) $source,
				(string) $source,
				$status_on,
				$status_is,
				$ids_on,
				$id_list
			)
		);

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE ( %s = '' OR keyword LIKE %s OR variants LIKE %s OR url LIKE %s ) AND ( %s = '' OR source = %s ) AND ( %d = 0 OR status = %d ) AND ( %d = 0 OR FIND_IN_SET( id, %s ) > 0 ) ORDER BY CASE WHEN %s = 'asc' THEN %i END ASC, CASE WHEN %s = 'desc' THEN %i END DESC, id DESC LIMIT %d OFFSET %d",
				self::rules_table(),
				$like,
				$like,
				$like,
				$like,
				(string) $source,
				(string) $source,
				$status_on,
				$status_is,
				$ids_on,
				$id_list,
				$asc,
				$col,
				$asc,
				$col,
				$per_page,
				$offset
			),
			ARRAY_A
		);

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	public static function get_rule( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::rules_table(), (int) $id ), ARRAY_A );
		return $row ? $row : null;
	}

	public static function find_by_keyword( $keyword ) {
		global $wpdb;
		$id = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE keyword = %s LIMIT 1', self::rules_table(), $keyword ) );
		return $id ? (int) $id : 0;
	}

	/**
	 * Rules that point at a given post.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $source  Optional source filter.
	 * @return array
	 */
	public static function rules_for_target( $post_id, $source = '' ) {
		global $wpdb;
		if ( '' !== $source ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE target_post = %d AND source = %s ORDER BY id ASC', self::rules_table(), (int) $post_id, $source ), ARRAY_A );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE target_post = %d ORDER BY id ASC', self::rules_table(), (int) $post_id ), ARRAY_A );
		}
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Insert or update a rule. $data must already be sanitized.
	 *
	 * @param array $data Rule data.
	 * @param int   $id   Existing rule id, or 0 to insert.
	 * @param bool  $bump Clear the rules cache afterwards (turn off for bulk work and bump once).
	 * @return int Rule id or 0.
	 */
	public static function save_rule( array $data, $id = 0, $bump = true ) {
		global $wpdb;
		$formats = array(
			'keyword'        => '%s',
			'variants'       => '%s',
			'url'            => '%s',
			'target_post'    => '%d',
			'post_types'     => '%s',
			'source'         => '%s',
			'nofollow'       => '%d',
			'new_tab'        => '%d',
			'case_sensitive' => '%d',
			'max_per_post'   => '%d',
			'only_posts'     => '%s',
			'conditions'     => '%s',
			'status'         => '%d',
		);
		$row    = array();
		$format = array();
		foreach ( $formats as $key => $fmt ) {
			if ( array_key_exists( $key, $data ) ) {
				$row[ $key ] = $data[ $key ];
				$format[]    = $fmt;
			}
		}

		if ( $id ) {
			$ok = false !== $wpdb->update( self::rules_table(), $row, array( 'id' => (int) $id ), $format, array( '%d' ) );
			$id = $ok ? (int) $id : 0;
		} else {
			$row['created'] = current_time( 'mysql', true );
			$format[]       = '%s';
			$ok             = false !== $wpdb->insert( self::rules_table(), $row, $format );
			$id             = $ok ? (int) $wpdb->insert_id : 0;
		}
		if ( $bump ) {
			self::bump();
		}
		return $id;
	}

	/** Positive integer IDs, duplicates removed. */
	private static function clean_ids( array $ids ) {
		return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	}

	public static function delete_rules( array $ids ) {
		global $wpdb;
		$ids = self::clean_ids( $ids );
		if ( ! $ids ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( self::rules_table() ), $ids ) ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE rule_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( self::stats_table() ), $ids ) ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE rule_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( self::placements_table() ), $ids ) ) );
		self::bump();
	}

	public static function set_status( array $ids, $status ) {
		global $wpdb;
		$ids = self::clean_ids( $ids );
		if ( ! $ids ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %d WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( self::rules_table(), $status ? 1 : 0 ), $ids ) ) );
		self::bump();
	}

	public static function count_paused() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = 0', self::rules_table() ) );
	}

	/** Paused links that Activate all would turn on (everything except very common keywords). */
	public static function count_activatable() {
		global $wpdb;
		$n = 0;
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT keyword FROM %i WHERE status = 0', self::rules_table() ) ) as $kw ) {
			if ( ! AriLinks_Settings::is_generic( $kw ) ) {
				++$n;
			}
		}
		return $n;
	}

	/**
	 * Activate every paused rule except very common keywords, which would link
	 * almost everywhere. Those stay paused until someone activates them one by one.
	 *
	 * @return array{activated:int,kept:int}
	 */
	public static function activate_all_paused() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, keyword FROM %i WHERE status = 0', self::rules_table() ), ARRAY_A );
		$ids  = array();
		$kept = 0;
		foreach ( (array) $rows as $r ) {
			if ( AriLinks_Settings::is_generic( $r['keyword'] ) ) {
				++$kept;
			} else {
				$ids[] = (int) $r['id'];
			}
		}
		$n = 0;
		foreach ( array_chunk( $ids, 500 ) as $chunk ) {
			$n += (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = 1 WHERE id IN (' . implode( ',', array_fill( 0, count( $chunk ), '%d' ) ) . ')', array_merge( array( self::rules_table() ), $chunk ) ) );
		}
		self::bump();
		return array(
			'activated' => $n,
			'kept'      => $kept,
		);
	}

	/**
	 * Rule IDs that need attention.
	 *
	 * @param string $issue common (active very common keyword) | unused (active, links nowhere at the last scan) | duplicate (hidden by an older link with the same keyword).
	 * @return int[]
	 */
	public static function issue_ids( $issue ) {
		global $wpdb;
		if ( 'duplicate' === $issue ) {
			return array_keys( AriLinks_Conflicts::hidden() );
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, keyword FROM %i WHERE status = 1', self::rules_table() ), ARRAY_A );
		$rows = is_array( $rows ) ? $rows : array();
		if ( 'common' === $issue ) {
			$out = array();
			foreach ( $rows as $r ) {
				if ( AriLinks_Settings::is_generic( $r['keyword'] ) ) {
					$out[] = (int) $r['id'];
				}
			}
			return $out;
		}
		if ( 'unused' === $issue ) {
			$ids  = array_map( 'intval', wp_list_pluck( $rows, 'id' ) );
			$used = array();
			foreach ( array_chunk( $ids, 500 ) as $chunk ) {
				$used += self::placement_counts( $chunk );
			}
			$active = array();
			foreach ( self::active_rules() as $r ) {
				$active[ (int) $r['id'] ] = true; // Live rules only: a rule whose target is unpublished is "waiting", not unused.
			}
			return array_values(
				array_filter(
					$ids,
					function ( $id ) use ( $used, $active ) {
						return isset( $active[ $id ] ) && empty( $used[ $id ] );
					}
				)
			);
		}
		return array();
	}

	/**
	 * Remove report rows for pages that left the report: no longer published,
	 * deleted, or their content type was switched off in Settings.
	 *
	 * @param string[] $types Content types the report covers.
	 * @return int Rows removed.
	 */
	public static function prune_index( array $types ) {
		global $wpdb;
		$types = array_values( array_filter( array_map( 'sanitize_key', $types ) ) );
		if ( $types ) {
			$old = $wpdb->get_col( $wpdb->prepare( "SELECT i.post_id FROM %i i LEFT JOIN %i p ON p.ID = i.post_id AND p.post_status = 'publish' AND p.post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') WHERE p.ID IS NULL', array_merge( array( self::index_table(), $wpdb->posts ), $types ) ) );
		} else {
			$old = $wpdb->get_col( $wpdb->prepare( 'SELECT post_id FROM %i', self::index_table() ) );
		}
		foreach ( (array) $old as $id ) {
			self::delete_index( (int) $id );
		}
		return count( (array) $old );
	}

	public static function count_rules() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::rules_table() ) );
	}

	/* ------------------------------------------------------------------ *
	 * Statistics
	 * ------------------------------------------------------------------ */

	public static function record_click( $rule_id ) {
		global $wpdb;
		$rule_id = (int) $rule_id;
		$updated = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET clicks = clicks + 1 WHERE id = %d', self::rules_table(), $rule_id ) );
		if ( ! $updated ) {
			return false;
		}
		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (rule_id, day, clicks) VALUES (%d, %s, 1) ON DUPLICATE KEY UPDATE clicks = clicks + 1', self::stats_table(), $rule_id, gmdate( 'Y-m-d' ) ) );
		return true;
	}

	public static function top_rules( $limit = 20 ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, keyword, url, target_post, clicks FROM %i WHERE clicks > 0 ORDER BY clicks DESC LIMIT %d', self::rules_table(), (int) $limit ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Clicks per day for the last N days, oldest first, zero filled.
	 */
	public static function daily_clicks( $days = 30 ) {
		global $wpdb;
		$from = gmdate( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT day, SUM(clicks) AS c FROM %i WHERE day >= %s GROUP BY day', self::stats_table(), $from ), ARRAY_A );
		$map  = array();
		foreach ( (array) $rows as $r ) {
			$map[ $r['day'] ] = (int) $r['c'];
		}
		$out = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$d         = gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS );
			$out[ $d ] = isset( $map[ $d ] ) ? $map[ $d ] : 0;
		}
		return $out;
	}

	public static function total_clicks() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(clicks),0) FROM %i', self::rules_table() ) );
	}

	public static function reset_stats() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::stats_table() ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET clicks = 0', self::rules_table() ) );
	}

	/* ------------------------------------------------------------------ *
	 * Link index (used by the link report)
	 * ------------------------------------------------------------------ */

	public static function clear_index() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::index_table() ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::edges_table() ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::placements_table() ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::broken_table() ) );
	}

	/**
	 * Store the scan result for one post.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $row     words, internal_out, external_out, auto_out.
	 * @param array $edges      List of array( target_id, auto ).
	 * @param array $placements Rule id => number of automatic links it placed here.
	 * @param array $broken     List of array( url, target_id, status ) for links to pages visitors cannot open.
	 */
	public static function save_index( $post_id, array $row, array $edges, array $placements = array(), array $broken = array() ) {
		global $wpdb;
		$post_id = (int) $post_id;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE post_id = %d', self::index_table(), $post_id ) );
		$wpdb->insert(
			self::index_table(),
			array(
				'post_id'      => $post_id,
				'words'        => (int) $row['words'],
				'internal_out' => min( 65535, (int) $row['internal_out'] ),
				'external_out' => min( 65535, (int) $row['external_out'] ),
				'auto_out'     => min( 65535, (int) $row['auto_out'] ),
				'scanned'      => current_time( 'mysql', true ),
			),
			array( '%d', '%d', '%d', '%d', '%d', '%s' )
		);
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE source_id = %d', self::edges_table(), $post_id ) );
		$seen = array();
		foreach ( $edges as $e ) {
			$target = (int) $e[0];
			$auto   = $e[1] ? 1 : 0;
			$key    = $target . ':' . $auto;
			if ( ! $target || $target === $post_id || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$wpdb->insert(
				self::edges_table(),
				array(
					'source_id' => $post_id,
					'target_id' => $target,
					'auto'      => $auto,
				),
				array( '%d', '%d', '%d' )
			);
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE source_id = %d', self::placements_table(), $post_id ) );
		foreach ( $placements as $rule_id => $hits ) {
			$wpdb->insert(
				self::placements_table(),
				array(
					'source_id' => $post_id,
					'rule_id'   => (int) $rule_id,
					'hits'      => min( 65535, (int) $hits ),
				),
				array( '%d', '%d', '%d' )
			);
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE source_id = %d', self::broken_table(), $post_id ) );
		foreach ( $broken as $b ) {
			$wpdb->insert(
				self::broken_table(),
				array(
					'source_id' => $post_id,
					'url'       => (string) $b[0],
					'target_id' => (int) $b[1],
					'status'    => (string) $b[2],
				),
				array( '%d', '%s', '%d', '%s' )
			);
		}
	}

	/**
	 * Pages whose own content links to a page (manual links found at the last scan),
	 * plus pages that had a broken link to it.
	 *
	 * @return int[]
	 */
	public static function pages_linking_to( $post_id, $limit = 50 ) {
		global $wpdb;
		$a = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT source_id FROM %i WHERE target_id = %d AND auto = 0 LIMIT %d', self::edges_table(), (int) $post_id, (int) $limit ) );
		$b = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT source_id FROM %i WHERE target_id = %d LIMIT %d', self::broken_table(), (int) $post_id, (int) $limit ) );
		return array_values( array_unique( array_map( 'intval', array_merge( (array) $a, (array) $b ) ) ) );
	}

	/** Number of links (in published, scanned pages) that point to pages visitors cannot open. */
	public static function count_broken() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i b INNER JOIN %i i ON i.post_id = b.source_id', self::broken_table(), self::index_table() ) );
	}

	/**
	 * Links to pages visitors cannot open, with the page they are on.
	 *
	 * @return array{rows: array, total: int}
	 */
	public static function broken_links( $page = 1, $per_page = 30 ) {
		global $wpdb;
		$total = self::count_broken();
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT b.source_id, b.target_id, b.status, b.url, p.post_title AS source_title, p.post_type AS source_type FROM %i b INNER JOIN %i i ON i.post_id = b.source_id INNER JOIN %i p ON p.ID = b.source_id ORDER BY p.post_title ASC, b.id ASC LIMIT %d OFFSET %d', self::broken_table(), self::index_table(), $wpdb->posts, (int) $per_page, ( max( 1, (int) $page ) - 1 ) * (int) $per_page ), ARRAY_A );
		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Pages where a rule placed automatic links at the last scan.
	 *
	 * @param int $rule_id Rule id.
	 * @param int $limit   Max rows.
	 * @return array List of array( post_id, hits, post_title, post_type ).
	 */
	public static function placements_for_rule( $rule_id, $limit = 200 ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT pl.source_id AS post_id, pl.hits, po.post_title, po.post_type FROM %i pl INNER JOIN %i po ON po.ID = pl.source_id WHERE pl.rule_id = %d AND po.post_status = 'publish' ORDER BY po.post_title ASC LIMIT %d", self::placements_table(), $wpdb->posts, (int) $rule_id, (int) $limit ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Number of pages each rule appears on.
	 *
	 * @param int[] $ids Rule ids.
	 * @return array rule_id => pages
	 */
	public static function placement_counts( array $ids ) {
		global $wpdb;
		$ids = self::clean_ids( $ids );
		if ( ! $ids ) {
			return array();
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT rule_id, COUNT(*) AS c FROM %i WHERE rule_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') GROUP BY rule_id', array_merge( array( self::placements_table() ), $ids ) ), ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r['rule_id'] ] = (int) $r['c'];
		}
		return $out;
	}

	/**
	 * Published posts whose content mentions any of the given phrases.
	 *
	 * @param string[] $phrases Phrases.
	 * @param int      $limit   Max rows.
	 * @return WP_Post[]
	 */
	public static function posts_mentioning( array $phrases, $limit = 20 ) {
		global $wpdb;
		$phrases = array_slice( array_values( array_filter( array_map( 'trim', $phrases ) ) ), 0, 10 );
		$types   = (array) AriLinks_Settings::get( 'post_types' );
		if ( ! $phrases || ! $types ) {
			return array();
		}
		$likes = array();
		foreach ( $phrases as $p ) {
			$likes[] = '%' . $wpdb->esc_like( $p ) . '%';
		}
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM %i WHERE post_status = 'publish' AND (" . implode( ' OR ', array_fill( 0, count( $likes ), 'post_content LIKE %s' ) ) . ') AND post_type IN (' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') ORDER BY post_date DESC LIMIT %d', array_merge( array( $wpdb->posts ), $likes, $types, array( (int) $limit ) ) ) );
		return $ids ? array_filter( array_map( 'get_post', $ids ) ) : array();
	}

	public static function delete_index( $post_id ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE post_id = %d', self::index_table(), (int) $post_id ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE source_id = %d OR target_id = %d', self::edges_table(), (int) $post_id, (int) $post_id ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE source_id = %d', self::placements_table(), (int) $post_id ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE source_id = %d', self::broken_table(), (int) $post_id ) );
	}

	/**
	 * Index data for one post, with inbound counts.
	 *
	 * @return array|null
	 */
	public static function index_for( $post_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE post_id = %d', self::index_table(), (int) $post_id ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		$row['inbound'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT source_id) FROM %i WHERE target_id = %d', self::edges_table(), (int) $post_id ) );
		return $row;
	}

	/**
	 * Inbound counts for many posts at once.
	 *
	 * @param int[] $ids Post IDs.
	 * @return array post_id => count
	 */
	public static function inbound_counts( array $ids ) {
		global $wpdb;
		$ids = self::clean_ids( $ids );
		if ( ! $ids ) {
			return array();
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT target_id, COUNT(DISTINCT source_id) AS c FROM %i WHERE target_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') GROUP BY target_id', array_merge( array( self::edges_table() ), $ids ) ), ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r['target_id'] ] = (int) $r['c'];
		}
		return $out;
	}

	/**
	 * Report rows: scanned posts with their link counts.
	 *
	 * @param string $filter  all|orphans|no_out|thin.
	 * @param string $orderby inbound|internal_out|auto_out|external_out|words|title.
	 * @param string $order   asc|desc.
	 * @param int    $page    Page.
	 * @param int    $per     Per page.
	 * @param string $search  Title search.
	 */
	public static function report( $filter = 'all', $orderby = 'inbound', $order = 'asc', $page = 1, $per = 30, $search = '' ) {
		global $wpdb;
		$per    = max( 1, (int) $per );
		$offset = max( 0, ( (int) $page - 1 ) * $per );
		$like   = '' === $search ? '' : '%' . $wpdb->esc_like( $search ) . '%';

		// Each filter is switched on or off by its own placeholder.
		$orphans = 'orphans' === $filter ? 1 : 0;
		$no_out  = 'no_out' === $filter ? 1 : 0;
		$thin    = 'thin' === $filter ? 1 : 0;

		$cols = array(
			'inbound'      => 'inbound',
			'internal_out' => 'internal_out',
			'auto_out'     => 'auto_out',
			'external_out' => 'external_out',
			'words'        => 'words',
			'title'        => 'post_title',
		);
		$col = isset( $cols[ $orderby ] ) ? $cols[ $orderby ] : 'inbound';
		$asc = 'desc' === strtolower( (string) $order ) ? 'desc' : 'asc';

		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM ( SELECT ix.post_id, COALESCE(inb.c,0) AS inbound FROM %i ix INNER JOIN %i po ON po.ID = ix.post_id LEFT JOIN ( SELECT target_id, COUNT(DISTINCT source_id) AS c FROM %i GROUP BY target_id ) inb ON inb.target_id = ix.post_id WHERE po.post_status = 'publish' AND ( %s = '' OR po.post_title LIKE %s ) AND ( %d = 0 OR (ix.internal_out + ix.auto_out) = 0 ) HAVING ( %d = 0 OR inbound = 0 ) AND ( %d = 0 OR inbound BETWEEN 1 AND 2 ) ) t",
				self::index_table(),
				$wpdb->posts,
				self::edges_table(),
				$like,
				$like,
				$no_out,
				$orphans,
				$thin
			)
		);

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ix.*, po.post_title, po.post_type, COALESCE(inb.c,0) AS inbound FROM %i ix INNER JOIN %i po ON po.ID = ix.post_id LEFT JOIN ( SELECT target_id, COUNT(DISTINCT source_id) AS c FROM %i GROUP BY target_id ) inb ON inb.target_id = ix.post_id WHERE po.post_status = 'publish' AND ( %s = '' OR po.post_title LIKE %s ) AND ( %d = 0 OR (ix.internal_out + ix.auto_out) = 0 ) HAVING ( %d = 0 OR inbound = 0 ) AND ( %d = 0 OR inbound BETWEEN 1 AND 2 ) ORDER BY CASE WHEN %s = 'asc' THEN %i END ASC, CASE WHEN %s = 'desc' THEN %i END DESC, po.post_title ASC LIMIT %d OFFSET %d",
				self::index_table(),
				$wpdb->posts,
				self::edges_table(),
				$like,
				$like,
				$no_out,
				$orphans,
				$thin,
				$asc,
				$col,
				$asc,
				$col,
				$per,
				$offset
			),
			ARRAY_A
		);

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Summary numbers for the report cards.
	 */
	public static function report_summary() {
		global $wpdb;
		$scanned = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i ix INNER JOIN %i po ON po.ID = ix.post_id WHERE po.post_status = 'publish'", self::index_table(), $wpdb->posts ) );
		$orphans = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i ix INNER JOIN %i po ON po.ID = ix.post_id WHERE po.post_status = 'publish' AND NOT EXISTS (SELECT 1 FROM %i ed WHERE ed.target_id = ix.post_id)", self::index_table(), $wpdb->posts, self::edges_table() ) );
		$no_out  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i ix INNER JOIN %i po ON po.ID = ix.post_id WHERE po.post_status = 'publish' AND (ix.internal_out + ix.auto_out) = 0", self::index_table(), $wpdb->posts ) );
		$auto    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(ix.auto_out),0) FROM %i ix INNER JOIN %i po ON po.ID = ix.post_id WHERE po.post_status = 'publish'", self::index_table(), $wpdb->posts ) );
		$last    = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(scanned) FROM %i', self::index_table() ) );

		return array(
			'scanned' => $scanned,
			'orphans' => $orphans,
			'no_out'  => $no_out,
			'auto'    => $auto,
			'last'    => $last,
		);
	}
}
