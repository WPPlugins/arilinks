<?php
/**
 * Conflicts between links: the same keyword used twice for pages in the same
 * language (only the older link can appear), and keywords inside other keywords.
 *
 * The linker gives each piece of text to the first matching link by age and
 * skips links whose target is in another language, so a keyword may be used
 * once per language: "pricing" for the English page and again for the
 * Norwegian one is fine.
 *
 * @package AriLinks
 */

defined( 'ABSPATH' ) || exit;

class AriLinks_Conflicts {

	/** @var array|null id => array( phrases[], lang, status, restricted, keyword, target ) */
	private static $index = null;

	/** Forget the cached rule index (after saving rules, in tests). */
	public static function reset() {
		self::$index = null;
	}

	/**
	 * Normalised phrases of a keyword and its variants.
	 *
	 * @param string $keyword  Keyword.
	 * @param string $variants Variants, one per line or comma-separated.
	 * @param bool   $case     Case-sensitive.
	 * @return string[]
	 */
	public static function phrases( $keyword, $variants = '', $case = false ) {
		$out = array();
		foreach ( AriLinks_Linker::phrases(
			array(
				'keyword'  => (string) $keyword,
				'variants' => (string) $variants,
			)
		) as $p ) {
			$n = AriLinks_Linker::normalize( $p, ! $case );
			if ( '' !== $n ) {
				$out[ $n ] = true;
			}
		}
		return array_keys( $out );
	}

	/** Lowercase that is safe for non-English letters. */
	public static function lower( $s ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $s, 'UTF-8' ) : strtolower( (string) $s );
	}

	/** Language of a link's target, or '' for custom URLs and single-language sites. */
	private static function lang_of( $target ) {
		return $target ? AriLinks_Linker::post_language( (int) $target ) : '';
	}

	/** Two links compete when their target languages are equal or either is unknown. */
	private static function same_lang( $a, $b ) {
		return '' === $a || '' === $b || $a === $b;
	}

	/** All rules, once per request. */
	private static function index() {
		if ( null !== self::$index ) {
			return self::$index;
		}
		global $wpdb;
		self::$index = array();
		$rows        = $wpdb->get_results( $wpdb->prepare( 'SELECT id, keyword, variants, target_post, case_sensitive, status, only_posts, post_types FROM %i ORDER BY id ASC', AriLinks_DB::rules_table() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- AriLinks' own table, read once per request.
		foreach ( (array) $rows as $r ) {
			self::$index[ (int) $r['id'] ] = array(
				'keyword'    => (string) $r['keyword'],
				'target'     => (int) $r['target_post'],
				'phrases'    => self::phrases( $r['keyword'], $r['variants'], ! empty( $r['case_sensitive'] ) ),
				'lang'       => self::lang_of( (int) $r['target_post'] ),
				'status'     => (int) $r['status'],
				'restricted' => '' !== trim( (string) $r['only_posts'] ) || '' !== trim( (string) $r['post_types'] ),
			);
		}
		return self::$index;
	}

	/**
	 * Is the keyword already used by another link for a page in the same language?
	 *
	 * @param string $keyword Keyword.
	 * @param int    $target  Target post (0 for a custom URL).
	 * @param int    $exclude Rule ID to ignore (the one being edited).
	 * @return int The other rule's ID, or 0.
	 */
	public static function taken( $keyword, $target = 0, $exclude = 0 ) {
		$mine = self::phrases( $keyword );
		if ( ! $mine ) {
			return 0;
		}
		$lang = self::lang_of( $target );
		foreach ( self::index() as $id => $r ) {
			if ( $id === (int) $exclude || ! self::same_lang( $lang, $r['lang'] ) ) {
				continue;
			}
			if ( in_array( self::lower( $mine[0] ), array_map( array( __CLASS__, 'lower' ), $r['phrases'] ), true ) ) {
				return $id;
			}
		}
		return 0;
	}

	/**
	 * Conflicts for a link that is being added or edited.
	 *
	 * @param string $keyword  Keyword.
	 * @param string $variants Variants.
	 * @param int    $target   Target post.
	 * @param int    $exclude  Rule being edited (0 for new).
	 * @param bool   $case     Case-sensitive.
	 * @return array[] Each: type (duplicate|contains|inside), rule (id), keyword (other link's keyword), phrase (the overlapping words).
	 */
	public static function for_rule( $keyword, $variants, $target, $exclude = 0, $case = false ) {
		$mine = self::phrases( $keyword, $variants, $case );
		$lang = self::lang_of( $target );
		$out  = array();
		foreach ( self::index() as $id => $r ) {
			if ( $id === (int) $exclude || ! self::same_lang( $lang, $r['lang'] ) ) {
				continue;
			}
			$theirs = array_map( array( __CLASS__, 'lower' ), $r['phrases'] );
			foreach ( $mine as $p ) {
				$lp = self::lower( $p );
				if ( in_array( $lp, $theirs, true ) ) {
					$out[] = array(
						'type'    => 'duplicate',
						'rule'    => $id,
						'keyword' => $r['keyword'],
						'phrase'  => $p,
					);
					continue 2;
				}
				foreach ( $theirs as $t ) {
					if ( self::has_words( $lp, $t ) ) {
						$out[] = array(
							'type'    => 'contains',
							'rule'    => $id,
							'keyword' => $r['keyword'],
							'phrase'  => $t,
						);
						continue 3;
					}
					if ( self::has_words( $t, $lp ) ) {
						$out[] = array(
							'type'    => 'inside',
							'rule'    => $id,
							'keyword' => $r['keyword'],
							'phrase'  => $t,
						);
						continue 3;
					}
				}
			}
		}
		return $out;
	}

	/**
	 * A keyword that is exactly the title of another published page (in the same
	 * language) makes visitors expect the link to go to that page.
	 *
	 * @return array|null { id, title, phrase } of the first such page, or null.
	 */
	public static function title_clash( $keyword, $variants, $target ) {
		global $wpdb;
		$phrases = self::phrases( $keyword, $variants, false );
		$types   = array_values( array_filter( array_map( 'sanitize_key', (array) AriLinks_Settings::get( 'post_types' ) ) ) );
		if ( ! $phrases || ! $types ) {
			return null;
		}
		$titles = array();
		foreach ( $phrases as $p ) {
			$titles[] = $p;
			$titles[] = esc_html( $p ); // WordPress stores & as &amp; in titles.
		}
		$titles = array_values( array_unique( $titles ) );
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title FROM %i WHERE post_status = 'publish' AND post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') AND post_title IN (' . implode( ',', array_fill( 0, count( $titles ), '%s' ) ) . ') AND ID <> %d ORDER BY ID ASC LIMIT 10', array_merge( array( $wpdb->posts ), $types, $titles, array( (int) $target ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one small lookup when a link is saved.
		$lang   = self::lang_of( $target );
		foreach ( (array) $rows as $row ) {
			if ( ! self::same_lang( $lang, self::lang_of( (int) $row['ID'] ) ) ) {
				continue;
			}
			$title = html_entity_decode( $row['post_title'], ENT_QUOTES, 'UTF-8' );
			foreach ( $phrases as $p ) {
				if ( self::lower( $p ) === self::lower( $title ) ) {
					return array(
						'id'     => (int) $row['ID'],
						'title'  => $title,
						'phrase' => $p,
					);
				}
			}
		}
		return null;
	}

	/** Does $long contain $short as whole words (and is longer)? */
	private static function has_words( $long, $short ) {
		if ( $long === $short || strlen( $short ) >= strlen( $long ) ) {
			return false;
		}
		return (bool) preg_match( '/(?<![\p{L}\p{N}])' . preg_quote( $short, '/' ) . '(?![\p{L}\p{N}])/u', $long );
	}

	/**
	 * Active links that can never appear because an older active link uses the
	 * same keyword for a page in the same language, everywhere.
	 *
	 * @return array<int,int> Hidden rule ID => the older rule ID that wins.
	 */
	public static function hidden() {
		$owner = array(); // phrase => list of [id, lang] of older unrestricted active rules.
		$out   = array();
		foreach ( self::index() as $id => $r ) {
			if ( 1 !== $r['status'] || ! $r['phrases'] ) {
				continue;
			}
			$main = self::lower( $r['phrases'][0] );
			if ( isset( $owner[ $main ] ) ) {
				foreach ( $owner[ $main ] as $o ) {
					if ( self::same_lang( $o[1], $r['lang'] ) ) {
						$out[ $id ] = $o[0];
						break;
					}
				}
			}
			if ( ! isset( $out[ $id ] ) && ! $r['restricted'] ) {
				foreach ( $r['phrases'] as $p ) {
					$owner[ self::lower( $p ) ][] = array( $id, $r['lang'] );
				}
			}
		}
		return $out;
	}
}
