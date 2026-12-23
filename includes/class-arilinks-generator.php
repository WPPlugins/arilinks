<?php
/**
 * Suggests rules from content that already exists: post titles and the focus
 * keywords set in Yoast SEO, Rank Math, SEOPress or All in One SEO.
 *
 * @package AriLinks
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- AriLinks keeps its own tables; every query goes through $wpdb->prepare(), with %i for table and column names, and caching is handled by the rules transient.

class AriLinks_Generator {

	const LIMIT = 300;

	/**
	 * Available sources with a label and whether data was found.
	 *
	 * @return array slug => array( label, available )
	 */
	public static function sources() {
		return array(
			'focus' => array(
				'label'     => __( 'SEO focus keywords (AriSEO, Yoast SEO, Rank Math, SEOPress, All in One SEO)', 'arilinks' ),
				'available' => self::has_focus_data(),
			),
			'title' => array(
				'label'     => __( 'Post and page titles', 'arilinks' ),
				'available' => true,
			),
		);
	}

	private static function aioseo_table() {
		global $wpdb;
		$table = $wpdb->prefix . 'aioseo_posts';
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		return $found === $table ? $table : '';
	}

	private static function has_focus_data() {
		global $wpdb;
		$keys = array( '_ariseo_focus', '_yoast_wpseo_focuskw', 'rank_math_focus_keyword', '_seopress_analysis_target_kw' );
		$hit  = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM %i WHERE meta_key IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ") AND meta_value <> '' LIMIT 1", array_merge( array( $wpdb->postmeta ), $keys ) ) );
		if ( $hit ) {
			return true;
		}
		$table = self::aioseo_table();
		if ( $table ) {
			return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE keyphrases LIKE %s LIMIT 1', $table, '%' . $wpdb->esc_like( 'keyphrase' ) . '%' ) );
		}
		return false;
	}

	/**
	 * The focus keyword of a post from whichever SEO plugin has one.
	 */
	public static function focus_keyword( $post_id ) {
		$first = function ( $value ) {
			$parts = explode( ',', (string) $value );
			return trim( (string) reset( $parts ) );
		};

		$kw = $first( get_post_meta( $post_id, '_ariseo_focus', true ) );
		if ( '' === $kw ) {
			$kw = trim( (string) get_post_meta( $post_id, '_yoast_wpseo_focuskw', true ) );
		}
		if ( '' === $kw ) {
			$kw = $first( get_post_meta( $post_id, 'rank_math_focus_keyword', true ) );
		}
		if ( '' === $kw ) {
			$kw = $first( get_post_meta( $post_id, '_seopress_analysis_target_kw', true ) );
		}
		if ( '' === $kw ) {
			$table = self::aioseo_table();
			if ( $table ) {
				global $wpdb;
				$json = $wpdb->get_var( $wpdb->prepare( 'SELECT keyphrases FROM %i WHERE post_id = %d', $table, (int) $post_id ) );
				$data = $json ? json_decode( $json, true ) : null;
				if ( is_array( $data ) && ! empty( $data['focus']['keyphrase'] ) ) {
					$kw = trim( (string) $data['focus']['keyphrase'] );
				}
			}
		}
		return $kw;
	}

	private static function clean( $s ) {
		$s = html_entity_decode( wp_strip_all_tags( (string) $s ), ENT_QUOTES, 'UTF-8' );
		return trim( preg_replace( '/\s+/u', ' ', $s ) );
	}

	/**
	 * Suggested rules.
	 *
	 * @param string $source    focus|title.
	 * @param array  $types     Post types.
	 * @param int    $max_words Longest title (in words) to suggest.
	 * @return array List of array( post, keyword, status, reach ). Status is
	 *               new|nowhere|exists|targeted|duplicate|generic; reach is the
	 *               number of other pages that mention the keyword (null when not counted).
	 */
	public static function suggestions( $source, array $types, $max_words = 4 ) {
		$types = AriLinks_Settings::parse_types( $types );
		if ( ! $types ) {
			return array();
		}
		$args = array(
			'post_type'              => $types,
			'post_status'            => 'publish',
			'posts_per_page'         => self::LIMIT,
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'has_password'           => false,
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'ignore_sticky_posts'    => true,
		);
		if ( 'focus' === $source ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				'relation' => 'OR',
				array(
					'key'     => '_ariseo_focus',
					'value'   => '',
					'compare' => '!=',
				),
				array(
					'key'     => '_yoast_wpseo_focuskw',
					'value'   => '',
					'compare' => '!=',
				),
				array(
					'key'     => 'rank_math_focus_keyword',
					'value'   => '',
					'compare' => '!=',
				),
				array(
					'key'     => '_seopress_analysis_target_kw',
					'value'   => '',
					'compare' => '!=',
				),
			);
			if ( self::aioseo_table() ) {
				unset( $args['meta_query'] ); // AIOSEO keeps its data in its own table, so check every post.
			}
		}

		$out  = array();
		$seen = array();
		foreach ( get_posts( $args ) as $post ) {
			$kw = 'focus' === $source ? self::focus_keyword( $post->ID ) : $post->post_title;
			$kw = self::clean( $kw );
			$wc = count( preg_split( '/\s+/u', $kw, -1, PREG_SPLIT_NO_EMPTY ) );
			if ( '' === $kw || ( function_exists( 'mb_strlen' ) ? mb_strlen( $kw ) : strlen( $kw ) ) < 3 ) {
				continue;
			}
			if ( 'title' === $source && $wc > max( 1, (int) $max_words ) ) {
				continue;
			}
			// A keyword may be used once per language (the linker keeps languages apart).
			$lower = ( function_exists( 'mb_strtolower' ) ? mb_strtolower( $kw ) : strtolower( $kw ) ) . '|' . AriLinks_Linker::post_language( $post->ID );
			if ( isset( $seen[ $lower ] ) ) {
				$status = 'duplicate';
			} elseif ( AriLinks_Conflicts::taken( $kw, (int) $post->ID ) ) {
				$status = 'exists';
			} elseif ( AriLinks_DB::rules_for_target( $post->ID ) ) {
				$status = 'targeted';
			} elseif ( AriLinks_Settings::is_generic( $kw ) ) {
				$status = 'generic';
			} else {
				$status = 'new';
			}
			// Only keywords that can still become links are worth counting.
			$reach = null;
			if ( 'new' === $status || 'generic' === $status ) {
				$reach = AriLinks_Reach::count_in_corpus( array( $kw ), (int) $post->ID );
				if ( 'new' === $status && 0 === $reach ) {
					$status = 'nowhere';
				}
			}
			$seen[ $lower ] = true;
			$out[]          = array(
				'post'    => $post,
				'keyword' => $kw,
				'status'  => $status,
				'reach'   => $reach,
			);
		}
		return $out;
	}
}
