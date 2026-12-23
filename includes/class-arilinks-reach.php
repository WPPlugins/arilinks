<?php
/**
 * Reach: on which published pages does a keyword actually appear?
 *
 * Used before a link is saved (Add link, Generate) so nobody creates a keyword
 * that can never become a link. Matching follows the linker: whole words,
 * entities decoded, curly quotes and non-breaking spaces normalised, and
 * case-insensitive unless the rule says otherwise.
 *
 * @package AriLinks
 */

defined( 'ABSPATH' ) || exit;

class AriLinks_Reach {

	/** Most candidate pages checked per keyword in a live lookup. */
	const CANDIDATES = 1000;

	/** Most pages loaded when many keywords are checked at once (Generate). */
	const CORPUS = 3000;

	/** @var array|null post_id => array( text, lower, type ) */
	private static $corpus = null;

	/** @var array post_id => language code */
	private static $langs = array();

	/** Case-insensitive strpos that works without mbstring. */
	private static function ipos( $haystack, $needle ) {
		return function_exists( 'mb_stripos' ) ? mb_stripos( $haystack, $needle, 0, 'UTF-8' ) : stripos( $haystack, $needle );
	}

	/** String length that works without mbstring. */
	private static function len( $s ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $s, 'UTF-8' ) : strlen( $s );
	}

	/**
	 * Plain, normalised text of a post's content as visitors read it.
	 *
	 * @param string $content Raw post content.
	 * @param bool   $lower   Lowercase it.
	 */
	public static function text( $content, $lower = true ) {
		$content = preg_replace( '#\[arilinks_skip\].*?\[/arilinks_skip\]#is', ' ', (string) $content );
		$content = preg_replace( '#<(script|style|textarea)\b[^>]*>.*?</\1>#is', ' ', $content );
		$content = preg_replace( '#<[^>]*>#', ' ', $content );
		return AriLinks_Linker::normalize( strip_shortcodes( $content ), $lower );
	}

	/**
	 * Regex that finds the phrase as whole words in normalised text.
	 *
	 * @param string $phrase Phrase.
	 * @param bool   $case   Case-sensitive.
	 */
	public static function pattern( $phrase, $case = false ) {
		$p = AriLinks_Linker::normalize( $phrase, ! $case );
		if ( '' === $p ) {
			return '';
		}
		return '/(?<![\p{L}\p{N}])' . preg_quote( $p, '/' ) . '(?![\p{L}\p{N}])/u' . ( $case ? '' : 'i' );
	}

	/**
	 * Does the normalised text contain any of the phrases?
	 *
	 * @param string   $text     Text from text() (lowercased unless $case).
	 * @param string[] $patterns Patterns from pattern().
	 * @param string[] $needles  Lowercased phrases for a cheap pre-check.
	 */
	private static function has_any( $text, array $patterns, array $needles ) {
		foreach ( $patterns as $i => $re ) {
			if ( isset( $needles[ $i ] ) && false === self::ipos( $text, $needles[ $i ] ) ) {
				continue;
			}
			if ( preg_match( $re, $text ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Language of a post, cached per request.
	 */
	private static function lang( $post_id ) {
		if ( ! isset( self::$langs[ $post_id ] ) ) {
			self::$langs[ $post_id ] = AriLinks_Linker::post_language( $post_id );
		}
		return self::$langs[ $post_id ];
	}

	/**
	 * The longest plain word of a phrase, used to narrow the database search.
	 */
	private static function anchor_word( $phrase ) {
		$plain = html_entity_decode( (string) $phrase, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		preg_match_all( '/[\p{L}\p{N}]+/u', $plain, $m );
		$best = '';
		foreach ( $m[0] as $w ) {
			if ( self::len( $w ) > self::len( $best ) ) {
				$best = $w;
			}
		}
		return $best;
	}

	/**
	 * Count the published pages that mention a keyword or one of its variants.
	 *
	 * @param string[] $phrases Keyword and variants.
	 * @param array    $args {
	 *     @type int      $skip    Post ID to leave out (the target).
	 *     @type bool     $case    Case-sensitive matching.
	 *     @type string[] $types   Post types; default: the ones enabled in Settings.
	 *     @type int      $target  Target post; when it has a language, only pages in that language (or none) count.
	 *     @type int      $sample  How many matching pages to return.
	 * }
	 * @return array{count:int,posts:int[],capped:bool}
	 */
	public static function lookup( array $phrases, array $args = array() ) {
		global $wpdb;
		$args    = wp_parse_args(
			$args,
			array(
				'skip'    => 0,
				'case'    => false,
				'types'   => (array) AriLinks_Settings::get( 'post_types' ),
				'target'  => 0,
				'sample'  => 5,
			)
		);
		$phrases = array_values( array_filter( array_map( 'trim', $phrases ), 'strlen' ) );
		$types   = array_values( array_filter( array_map( 'sanitize_key', (array) $args['types'] ) ) );
		$empty   = array(
			'count'  => 0,
			'posts'  => array(),
			'capped' => false,
		);
		if ( ! $phrases || ! $types ) {
			return $empty;
		}

		// Narrow the search in SQL with the longest word of each phrase, then
		// check every candidate properly in PHP (whole words, entities, case).
		$likes = array();
		foreach ( array_slice( $phrases, 0, 10 ) as $p ) {
			$word = self::anchor_word( $p );
			if ( '' === $word ) {
				continue;
			}
			$likes[] = '%' . $wpdb->esc_like( $word ) . '%';
		}
		if ( ! $likes ) {
			return $empty;
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content FROM %i WHERE post_status = 'publish' AND post_password = '' AND (" . implode( ' OR ', array_fill( 0, count( $likes ), 'post_content LIKE %s' ) ) . ') AND post_type IN (' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') AND ID <> %d ORDER BY post_date DESC LIMIT %d', array_merge( array( $wpdb->posts ), $likes, $types, array( (int) $args['skip'], self::CANDIDATES + 1 ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- an on-demand admin preview; the result depends on the phrase typed.
		$rows  = is_array( $rows ) ? $rows : array();

		$capped = count( $rows ) > self::CANDIDATES;
		$rows   = array_slice( $rows, 0, self::CANDIDATES );
		$lang   = $args['target'] ? self::lang( (int) $args['target'] ) : '';
		list( $patterns, $needles ) = self::compile( $phrases, (bool) $args['case'] );

		$count = 0;
		$posts = array();
		foreach ( $rows as $row ) {
			if ( '' !== $lang ) {
				$l = self::lang( (int) $row->ID );
				if ( '' !== $l && $l !== $lang ) {
					continue;
				}
			}
			if ( self::has_any( self::text( $row->post_content, ! $args['case'] ), $patterns, $needles ) ) {
				++$count;
				if ( count( $posts ) < (int) $args['sample'] ) {
					$posts[] = (int) $row->ID;
				}
			}
		}
		return array(
			'count'  => $count,
			'posts'  => $posts,
			'capped' => $capped,
		);
	}

	/**
	 * Patterns and cheap pre-check needles for a list of phrases.
	 */
	private static function compile( array $phrases, $case ) {
		$patterns = array();
		$needles  = array();
		foreach ( $phrases as $i => $p ) {
			$re = self::pattern( $p, $case );
			if ( '' === $re ) {
				continue;
			}
			$patterns[ $i ] = $re;
			$needles[ $i ]  = AriLinks_Linker::normalize( $p, ! $case );
		}
		return array( $patterns, $needles );
	}

	/**
	 * Load the newest published pages once, for checking many keywords at once.
	 *
	 * @param string[] $types Post types.
	 */
	private static function corpus( array $types ) {
		if ( null !== self::$corpus ) {
			return self::$corpus;
		}
		global $wpdb;
		self::$corpus = array();
		$types        = array_values( array_filter( array_map( 'sanitize_key', $types ) ) );
		if ( ! $types ) {
			return self::$corpus;
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content FROM %i WHERE post_status = 'publish' AND post_password = '' AND post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') ORDER BY post_date DESC LIMIT %d', array_merge( array( $wpdb->posts ), $types, array( self::CORPUS ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read once per request and kept in self::$corpus.
		foreach ( (array) $rows as $row ) {
			self::$corpus[ (int) $row->ID ] = self::text( $row->post_content, true );
		}
		return self::$corpus;
	}

	/**
	 * How many pages mention the keyword, from the cached corpus (case-insensitive).
	 *
	 * @param string[] $phrases Keyword and variants.
	 * @param int      $target  Target post, left out and used for the language.
	 * @return int
	 */
	public static function count_in_corpus( array $phrases, $target ) {
		$types = (array) AriLinks_Settings::get( 'post_types' );
		$pages = self::corpus( $types );
		$lang  = $target ? self::lang( (int) $target ) : '';
		list( $patterns, $needles ) = self::compile( array_values( array_filter( array_map( 'trim', $phrases ), 'strlen' ) ), false );
		if ( ! $patterns ) {
			return 0;
		}
		$n = 0;
		foreach ( $pages as $id => $text ) {
			if ( $id === (int) $target ) {
				continue;
			}
			if ( self::has_any( $text, $patterns, $needles ) ) {
				if ( '' !== $lang ) {
					$l = self::lang( $id );
					if ( '' !== $l && $l !== $lang ) {
						continue;
					}
				}
				++$n;
			}
		}
		return $n;
	}

	/** True when count_in_corpus() only looked at the newest CORPUS pages. */
	public static function corpus_capped() {
		return null !== self::$corpus && count( self::$corpus ) >= self::CORPUS;
	}

	/** Forget cached data (tests, long requests). */
	public static function reset() {
		self::$corpus = null;
		self::$langs  = array();
	}
}
