<?php
/**
 * Switch from another internal linking plugin: finds keyword rules left by
 * Internal Links Manager, Internal Link Juicer, Link Manager (DAEXT) and
 * Automatic Internal Links for SEO, and copies them into AriLinks.
 *
 * Only reads the other plugin's data. Nothing in it is changed or removed.
 *
 * @package AriLinks
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- reads other plugins' own tables; every query goes through $wpdb->prepare(), with %i for table names from $wpdb->prefix and a fixed list.

class AriLinks_Importer {

	const LIMIT = 5000;

	/** @var string Database error from the last read, or ''. */
	public static $error = '';

	/**
	 * Run a read query and remember any database error, so a failed read is
	 * reported instead of looking like "no links found".
	 *
	 * @param array|null $rows Result of $wpdb->get_results( ..., ARRAY_A ).
	 * @return array
	 */
	private static function rows( $rows ) {
		global $wpdb;
		if ( '' !== (string) $wpdb->last_error ) {
			self::$error = (string) $wpdb->last_error;
			return array();
		}
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Known plugins: label, plugin folder, and where their links live.
	 */
	public static function known() {
		return array(
			'salb'  => array(
				'label'  => 'Internal Links Manager (SEO Automated Link Building)',
				'folder' => 'seo-automated-link-building',
				'table'  => 'seo_automated_link_building',
			),
			'ilj'   => array(
				'label'  => 'Internal Link Juicer',
				'folder' => 'internal-links',
				'meta'   => 'ilj_linkdefinition',
			),
			'daext' => array(
				'label'  => 'Link Manager (DAEXT Autolinks Manager)',
				'folder' => 'daext-autolinks-manager',
				'table'  => 'daextam_autolink',
			),
			'ail'   => array(
				'label'  => 'Automatic Internal Links for SEO',
				'folder' => 'automatic-internal-links-for-seo',
				'table'  => 'auto_internal_links',
			),
		);
	}

	private static function table_exists( $name ) {
		global $wpdb;
		$table = $wpdb->prefix . $name;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Is the other plugin active right now?
	 */
	public static function is_active( $slug ) {
		$known = self::known();
		if ( ! isset( $known[ $slug ] ) ) {
			return false;
		}
		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			if ( 0 === strpos( (string) $file, $known[ $slug ]['folder'] . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Plugins whose data is present, with how many links each holds.
	 *
	 * @return array slug => array( label, count, active )
	 */
	public static function detect() {
		global $wpdb;
		$out = array();
		foreach ( self::known() as $slug => $info ) {
			$count = 0;
			if ( isset( $info['table'] ) ) {
				if ( self::table_exists( $info['table'] ) ) {
					$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $wpdb->prefix . $info['table'] ) );
				}
			} else {
				$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE meta_key = %s AND meta_value <> ''", $wpdb->postmeta, $info['meta'] ) );
			}
			$active = self::is_active( $slug );
			if ( $count || $active ) {
				$out[ $slug ] = array(
					'label'  => $info['label'],
					'count'  => $count,
					'active' => $active,
				);
			}
		}
		return $out;
	}

	private static function split( $value ) {
		$parts = preg_split( '/\R|,|\|/u', (string) $value );
		return array_values( array_filter( array_map( 'trim', (array) $parts ), 'strlen' ) );
	}

	/**
	 * Links stored by one plugin, in a common shape.
	 *
	 * @param string $slug Source.
	 * @return array List of array( keywords[], url, target, nofollow, new_tab, case, max, status ).
	 */
	public static function read( $slug ) {
		global $wpdb;
		self::$error = '';
		$known = self::known();
		$items = array();
		if ( ! isset( $known[ $slug ] ) ) {
			return $items;
		}
		$info = $known[ $slug ];
		if ( isset( $info['table'] ) && ! self::table_exists( $info['table'] ) ) {
			return $items;
		}
		$table = isset( $info['table'] ) ? $wpdb->prefix . $info['table'] : '';

		if ( 'salb' === $slug ) {
			foreach ( self::rows( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i LIMIT %d', $table, self::LIMIT ), ARRAY_A ) ) as $r ) {
				$kw = json_decode( (string) $r['keywords'], true );
				$items[] = array(
					'keywords' => is_array( $kw ) ? array_map( 'strval', $kw ) : self::split( $r['keywords'] ),
					'url'      => (string) $r['url'],
					'target'   => isset( $r['page_id'] ) ? (int) $r['page_id'] : 0,
					'nofollow' => ! empty( $r['nofollow'] ),
					'new_tab'  => isset( $r['target'] ) && '_blank' === $r['target'],
					'case'     => ! empty( $r['case_sensitive'] ),
					'max'      => isset( $r['num'] ) ? (int) $r['num'] : 1,
					'status'   => ! isset( $r['active'] ) || ! empty( $r['active'] ),
				);
			}
		} elseif ( 'ail' === $slug ) {
			foreach ( self::rows( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i LIMIT %d', $table, self::LIMIT ), ARRAY_A ) ) as $r ) {
				$items[] = array(
					'keywords' => self::split( $r['keyword'] ),
					'url'      => (string) $r['url'],
					'target'   => empty( $r['use_custom'] ) && ! empty( $r['post_id'] ) ? (int) $r['post_id'] : 0,
					'nofollow' => ! empty( $r['nofollow'] ),
					'new_tab'  => ! empty( $r['new_tab'] ),
					'case'     => ! empty( $r['case_sensitive'] ),
					'max'      => isset( $r['max_links'] ) ? (int) $r['max_links'] : 1,
					'status'   => ! isset( $r['status'] ) || ! empty( $r['status'] ),
				);
			}
		} elseif ( 'daext' === $slug ) {
			foreach ( self::rows( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i LIMIT %d', $table, self::LIMIT ), ARRAY_A ) ) as $r ) {
				$items[] = array(
					'keywords' => array( (string) $r['keyword'] ),
					'url'      => (string) $r['url'],
					'target'   => 0,
					'nofollow' => ! empty( $r['use_nofollow'] ),
					'new_tab'  => ! empty( $r['open_new_tab'] ),
					'case'     => ! empty( $r['case_sensitive_search'] ),
					'max'      => isset( $r['max_number_autolinks'] ) ? (int) $r['max_number_autolinks'] : 1,
					'status'   => true,
				);
			}
		} elseif ( 'ilj' === $slug ) {
			$rows = self::rows( $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM %i WHERE meta_key = %s AND meta_value <> '' LIMIT %d", $wpdb->postmeta, $info['meta'], self::LIMIT ), ARRAY_A ) );
			foreach ( $rows as $r ) {
				$kw = maybe_unserialize( $r['meta_value'] );
				// Skip Internal Link Juicer's placeholder patterns such as "{2}".
				$kw = array_values( array_filter( (array) $kw, function ( $k ) {
					return is_string( $k ) && false === strpos( $k, '{' );
				} ) );
				if ( $kw ) {
					$items[] = array(
						'keywords' => $kw,
						'url'      => '',
						'target'   => (int) $r['post_id'],
						'nofollow' => false,
						'new_tab'  => false,
						'case'     => false,
						'max'      => 1,
						'status'   => true,
					);
				}
			}
		}
		return $items;
	}

	/**
	 * Copy one plugin's links into AriLinks. Keywords AriLinks already has are skipped.
	 *
	 * @param string $slug Source.
	 * @return array added, skipped
	 */
	public static function import( $slug ) {
		$added   = 0;
		$skipped = 0;
		$items   = self::read( $slug );
		if ( '' !== self::$error ) {
			return array(
				'added'   => 0,
				'skipped' => 0,
				'error'   => self::$error,
			);
		}
		foreach ( $items as $item ) {
			$keywords = array();
			foreach ( $item['keywords'] as $k ) {
				$k = trim( preg_replace( '/\s+/u', ' ', sanitize_text_field( $k ) ) );
				$l = function_exists( 'mb_strtolower' ) ? mb_strtolower( $k ) : strtolower( $k );
				if ( ( function_exists( 'mb_strlen' ) ? mb_strlen( $k ) : strlen( $k ) ) >= 2 && ! isset( $keywords[ $l ] ) ) {
					$keywords[ $l ] = function_exists( 'mb_substr' ) ? mb_substr( $k, 0, 191 ) : substr( $k, 0, 191 );
				}
			}
			$keywords = array_values( $keywords );
			if ( ! $keywords || AriLinks_Conflicts::taken( $keywords[0], (int) $item['target'] ) ) {
				++$skipped;
				continue;
			}

			$target = (int) $item['target'];
			if ( $target && ( ! get_post( $target ) || 'trash' === get_post_status( $target ) ) ) {
				$target = 0;
			}
			$url = $target ? (string) get_permalink( $target ) : AriLinks_Linker::normalize_url( $item['url'] );
			if ( ! $target && '' !== $url ) {
				// Internal address: link to the post itself so it follows slug changes.
				$found = url_to_postid( $url );
				if ( $found ) {
					$target = (int) $found;
				}
			}
			if ( '' === $url ) {
				++$skipped;
				continue;
			}

			$saved = AriLinks_DB::save_rule(
				array(
					'keyword'        => array_shift( $keywords ),
					'variants'       => implode( "\n", $keywords ),
					'url'            => $url,
					'target_post'    => $target,
					'post_types'     => '',
					'source'         => 'import',
					'nofollow'       => $item['nofollow'] ? 1 : 0,
					'new_tab'        => $item['new_tab'] ? 1 : 0,
					'case_sensitive' => $item['case'] ? 1 : 0,
					'max_per_post'   => max( 1, min( 10, (int) $item['max'] ) ),
					'only_posts'     => '',
					'status'         => $item['status'] ? 1 : 0,
				),
				0,
				false
			);
			$saved ? ++$added : ++$skipped;
		}
		AriLinks_DB::bump();
		update_option( 'arilinks_imported_' . sanitize_key( $slug ), time(), false );
		return array(
			'added'   => $added,
			'skipped' => $skipped,
			'error'   => '',
		);
	}
}
