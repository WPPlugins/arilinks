<?php
/**
 * Wordings to try when a keyword links nowhere: forms of the keyword (and of its
 * target's title) that other pages really use.
 *
 * @package AriLinks
 */

defined( 'ABSPATH' ) || exit;

class AriLinks_Variants {

	/**
	 * Other ways of writing a keyword: singular/plural, hyphens, "&"/"and",
	 * "X for Y" → "Y X", shorter parts, and acronyms the target's title spells out.
	 *
	 * @param string $keyword Keyword.
	 * @param int    $target  Target post ID (for acronyms in its title).
	 * @return string[] Unique forms, the keyword itself left out.
	 */
	public static function forms( $keyword, $target = 0 ) {
		$kw  = trim( preg_replace( '/\s+/u', ' ', (string) $keyword ) );
		$out = array();
		if ( '' === $kw ) {
			return $out;
		}

		// "&" and "and".
		if ( false !== strpos( $kw, '&' ) ) {
			$out[] = preg_replace( '/\s*&\s*/u', ' and ', $kw );
		}
		if ( preg_match( '/\band\b/iu', $kw ) ) {
			$out[] = preg_replace( '/\s+and\s+/iu', ' & ', $kw );
		}

		// Hyphens: "e-commerce" → "ecommerce" and "e commerce"; "ecommerce" → "e-commerce".
		if ( false !== strpos( $kw, '-' ) ) {
			$out[] = str_replace( '-', '', $kw );
			$out[] = str_replace( '-', ' ', $kw );
		}
		$out[] = preg_replace( '/\be(commerce|mail|book|learning|business)\b/iu', 'e-$1', $kw );

		// Singular and plural of the last word.
		$out[] = self::other_number( $kw );

		// "SEO for WordPress" → "WordPress SEO", "Rules of Thumb" stays out (2+2 words only).
		if ( preg_match( '/^(\S+(?: \S+)?) (?:for|of|in|on) (\S+(?: \S+)?)$/iu', $kw, $m ) ) {
			$out[] = $m[2] . ' ' . $m[1];
			$out[] = self::other_number( $m[2] . ' ' . $m[1] );
		}

		// Shorter parts: 2+ word slices that do not start or end on a small word.
		$words = preg_split( '/\s+/u', $kw, -1, PREG_SPLIT_NO_EMPTY );
		$n     = count( $words );
		for ( $len = $n - 1; $len >= 2; $len-- ) {
			for ( $i = 0; $i + $len <= $n; $i++ ) {
				$slice = array_slice( $words, $i, $len );
				if ( AriLinks_Ideas::is_small_word( $slice[0] ) || AriLinks_Ideas::is_small_word( $slice[ $len - 1 ] ) ) {
					continue;
				}
				$out[] = implode( ' ', $slice );
			}
		}

		// Acronyms the target's title spells out: "Conversion Rate Optimization (CRO)".
		if ( $target ) {
			$title = html_entity_decode( (string) get_the_title( $target ), ENT_QUOTES, 'UTF-8' );
			if ( preg_match_all( '/\(([A-Z][A-Za-z0-9]{1,6})\)/u', $title, $am ) ) {
				foreach ( $am[1] as $acr ) {
					$out[] = $acr;
				}
			}
		}

		$seen = array( AriLinks_Conflicts::lower( $kw ) => true );
		$list = array();
		foreach ( $out as $f ) {
			$f = trim( preg_replace( '/\s+/u', ' ', (string) $f ) );
			$k = AriLinks_Conflicts::lower( $f );
			if ( '' === $f || isset( $seen[ $k ] ) ) {
				continue;
			}
			$seen[ $k ] = true;
			$list[]     = $f;
		}
		return $list;
	}

	/** The last word in singular if it looks plural, otherwise in plural (English). */
	private static function other_number( $phrase ) {
		if ( ! preg_match( '/^(.*?)(\p{L}+)$/u', $phrase, $m ) ) {
			return '';
		}
		$w = $m[2];
		if ( preg_match( '/[A-Z]{2,}$/', $w ) || preg_match( '/^\p{L}+\p{Lu}/u', $w ) ) {
			return ''; // Acronyms (SEO, CMS) and brand names (WordPress, WooCommerce) have no plural to guess.
		}
		if ( preg_match( '/ies$/iu', $w ) ) {
			return $m[1] . preg_replace( '/ies$/iu', 'y', $w );
		}
		if ( preg_match( '/(ss|us|is)$/iu', $w ) ) {
			return $m[1] . $w . 'es';
		}
		if ( preg_match( '/s$/iu', $w ) ) {
			return $m[1] . substr( $w, 0, -1 );
		}
		if ( preg_match( '/[^aeiou]y$/iu', $w ) ) {
			return $m[1] . substr( $w, 0, -1 ) . 'ies';
		}
		return $m[1] . $w . 's';
	}

	/**
	 * Forms of a link's keyword that other pages use and nothing else claims.
	 *
	 * @param array $rule  Rule row (id, keyword, variants, target_post, case_sensitive).
	 * @param int   $limit Most suggestions to return.
	 * @return array[] { keyword, reach } sorted best first.
	 */
	public static function suggest( array $rule, $limit = 4 ) {
		$target  = isset( $rule['target_post'] ) ? (int) $rule['target_post'] : 0;
		$exclude = isset( $rule['id'] ) ? (int) $rule['id'] : 0;
		$have    = array();
		foreach ( AriLinks_Conflicts::phrases( (string) $rule['keyword'], isset( $rule['variants'] ) ? (string) $rule['variants'] : '', false ) as $p ) {
			$have[ AriLinks_Conflicts::lower( $p ) ] = true;
		}
		$max    = AriLinks_Ideas::max_reach();
		$scored = array();
		foreach ( self::forms( (string) $rule['keyword'], $target ) as $form ) {
			$k = AriLinks_Conflicts::lower( $form );
			if ( isset( $have[ $k ] ) ) {
				continue;
			}
			$acronym = (bool) preg_match( '/^[A-Z][A-Za-z0-9]{1,6}$/', $form ) && preg_match( '/[A-Z].*[A-Z]/', $form );
			if ( ! $acronym && AriLinks_Settings::is_generic( $form ) ) {
				continue;
			}
			if ( AriLinks_Conflicts::taken( $form, $target, $exclude ) ) {
				continue;
			}
			$r = AriLinks_Reach::lookup(
				array( $form ),
				array(
					'skip'   => $target,
					'target' => $target,
					'sample' => 0,
				)
			);
			$reach = (int) $r['count'];
			if ( $reach < 1 || $reach > $max ) {
				continue;
			}
			$words    = count( preg_split( '/\s+/u', $form, -1, PREG_SPLIT_NO_EMPTY ) );
			$scored[] = array(
				'keyword' => $form,
				'reach'   => $reach,
				'score'   => min( $reach, 10 ) * max( 1, $words ),
			);
		}
		usort(
			$scored,
			function ( $a, $b ) {
				return $b['score'] - $a['score'];
			}
		);
		$out = array();
		foreach ( array_slice( $scored, 0, max( 1, (int) $limit ) ) as $s ) {
			$out[] = array(
				'keyword' => $s['keyword'],
				'reach'   => $s['reach'],
			);
		}
		return $out;
	}

	/**
	 * Add one wording to a link's variants.
	 *
	 * @return bool True when it was added.
	 */
	public static function add( $rule_id, $variant ) {
		$rule    = AriLinks_DB::get_rule( (int) $rule_id );
		$variant = trim( sanitize_text_field( (string) $variant ) );
		if ( ! $rule || '' === $variant ) {
			return false;
		}
		$list = array_values( array_filter( array_map( 'trim', preg_split( '/[\r\n]+/', (string) $rule['variants'] ) ), 'strlen' ) );
		foreach ( array_merge( array( $rule['keyword'] ), $list ) as $p ) {
			if ( AriLinks_Conflicts::lower( $p ) === AriLinks_Conflicts::lower( $variant ) ) {
				return false;
			}
		}
		$list[]           = $variant;
		$rule['variants'] = implode( "\n", $list );
		return (bool) AriLinks_DB::save_rule( $rule, (int) $rule_id );
	}
}
