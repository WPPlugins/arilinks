<?php
/**
 * Keyword ideas for a page that nothing links to: phrases from its SEO focus
 * keyword and title that other published pages really use, so a link made
 * from them appears straight away.
 *
 * @package AriLinks
 */

defined( 'ABSPATH' ) || exit;

class AriLinks_Ideas {

	/** @var int|null Most pages an idea may be found on before it is too common to say much. */
	private static $max_reach = null;

	/**
	 * Small words that make a weak start or end of a link text (English, Norwegian
	 * bokmål and nynorsk, Swedish, Danish, Finnish, German), and bare numbers such as
 * years. Short words that carry meaning (SEO, Ads, AI) are allowed.
	 */
	public static function is_small_word( $word ) {
		$w     = AriLinks_Conflicts::lower( trim( (string) $word, " \t'’\"" ) );
		$words = array( 'into', 'onto', 'with', 'from', 'that', 'this', 'than', 'then', 'your', 'their', 'what', 'when', 'which', 'while', 'where', 'about', 'after', 'before', 'over', 'under', 'without', 'within', 'between', 'through', 'every', 'more', 'most', 'some', 'very', 'just', 'like', 'also', 'only', 'does', 'have', 'will', 'should', 'could', 'would', 'these', 'those', 'them', 'they', 'here', 'there', 'other', 'others', 'such', 'each', 'both', 'make', 'made', 'best', 'top', 'ultimate', 'complete', 'guide', 'guides', 'tips', 'ways', 'things', 'great', 'good', 'better', 'easy', 'simple', 'free', 'new', 'next', 'first', 'last', 'more', 'step', 'steps',
			'slik', 'sånn', 'eller', 'over', 'under', 'etter', 'innen', 'uten', 'utan', 'mellom', 'gjennom', 'hvordan', 'korleis', 'hvorfor', 'kvifor', 'alle', 'andre', 'noen', 'nokre', 'denne', 'dette', 'disse', 'desse', 'deres', 'dine', 'ditt', 'vårt', 'våre', 'også', 'bare', 'berre', 'mest', 'mer', 'meir', 'hver', 'kvar', 'beste', 'bästa', 'bedste', 'enkel', 'enkelt', 'gratis', 'komplett', 'veiledning', 'rettleiing', 'tips', 'praktisk', 'praktiske', 'praktiskt', 'praktisk',
			'eller', 'efter', 'innan', 'mellan', 'genom', 'hur', 'varför', 'alla', 'några', 'denna', 'detta', 'dessa', 'sina', 'också', 'bara', 'varje', 'sådan', 'sådana', 'guide',
			'hvordan', 'hvorfor', 'nogle', 'disse', 'deres', 'også', 'kun', 'hver', 'sådan', 'gennem', 'mellem', 'uden',
			'miten', 'miksi', 'kaikki', 'joka', 'jotka', 'tämä', 'nämä', 'sekä', 'myös', 'vain', 'ilman', 'kanssa', 'kautta', 'paras', 'parhaat', 'opas', 'vinkit', 'ilmainen',
			'oder', 'nach', 'über', 'unter', 'ohne', 'durch', 'zwischen', 'diese', 'dieser', 'dieses', 'alle', 'einen', 'einem', 'einer', 'eine', 'nicht', 'auch', 'nur', 'beste', 'besten', 'kostenlos', 'leitfaden' );
		// Short function words; other short words (SEO, Ads, AI, CRM) are meaningful and allowed.
		$short = array( '&', '+', '/', 'a', 'an', 'the', 'to', 'of', 'in', 'on', 'at', 'for', 'by', 'and', 'or', 'but', 'is', 'are', 'was', 'be', 'as', 'its', 'it', 'our', 'my', 'we', 'you', 'no', 'not', 'vs', 'via', 'per', 'up', 'out', 'off', 'how', 'why', 'all', 'any', 'can', 'get', 'use',
			'og', 'i', 'på', 'til', 'av', 'med', 'en', 'et', 'ei', 'den', 'det', 'de', 'som', 'om', 'er', 'å', 'du', 'vi', 'din', 'ditt', 'nå', 'no', 'nu', 'att', 'och', 'af', 'är', 'för', 'ja', 'tai', 'ei', 'on', 'der', 'die', 'das', 'und', 'mit', 'von', 'zu', 'im', 'am', 'für', 'ist' );
		if ( in_array( $w, $short, true ) || in_array( $w, $words, true ) || preg_match( '/^\d+$/', $w ) ) {
			return true; // Includes years and other bare numbers.
		}
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $w, 'UTF-8' ) : strlen( $w );
		return $len > 3 && AriLinks_Settings::is_generic( $w );
	}

	/** Stock phrases that fit almost any page and say nothing about this one. */
	private static function is_stock_phrase( $phrase ) {
		$p = AriLinks_Conflicts::lower( preg_replace( '/[^\p{L}\p{N}]+/u', ' ', (string) $phrase ) );
		$p = trim( preg_replace( '/\s+/u', ' ', $p ) );
		$stock = array( 'complete guide', 'ultimate guide', 'practical guide', 'beginner s guide', 'beginners guide', 'in depth guide', 'step by step', 'best practices', 'tips and tricks', 'how to', 'what is', 'everything you need to know', 'a practical guide', 'the basics', 'getting started', 'frequently asked questions', 'case study', 'read more', 'learn more', 'praktisk guide', 'en praktisk guide', 'ein praktisk guide', 'käytännön opas', 'steg for steg', 'steg för steg', 'trin for trin', 'vaihe vaiheelta', 'schritt für schritt' );
		/**
		 * Phrases AriLinks never offers as keyword ideas.
		 *
		 * @param string[] $stock Lowercase phrases, words separated by single spaces.
		 */
		$stock = (array) apply_filters( 'arilinks_stock_phrases', $stock );
		return in_array( $p, $stock, true );
	}

	/**
	 * Ideas found on more pages than this are too common: a link from them tells
	 * visitors and search engines little about the page. 10% of published pages,
	 * at least 10.
	 */
	public static function max_reach() {
		if ( null === self::$max_reach ) {
			$total = 0;
			foreach ( (array) AriLinks_Settings::get( 'post_types' ) as $type ) {
				$c      = wp_count_posts( $type );
				$total += isset( $c->publish ) ? (int) $c->publish : 0;
			}
			/**
			 * Most pages a keyword idea may be found on.
			 *
			 * @param int $max   Default: 10% of published pages, at least 10.
			 * @param int $total Published pages in the content types AriLinks links.
			 */
			self::$max_reach = (int) apply_filters( 'arilinks_idea_max_reach', max( 10, (int) ceil( $total * 0.1 ) ), $total );
		}
		return self::$max_reach;
	}

	/** Forget cached counts (tests, long-running processes). */
	public static function reset() {
		self::$max_reach = null;
	}

	/**
	 * Candidate phrases for a page, most specific first.
	 *
	 * @param int $post_id Page.
	 * @return string[]
	 */
	public static function candidates( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return array();
		}
		$out   = array();
		$focus = AriLinks_Generator::focus_keyword( $post_id );
		if ( '' !== $focus ) {
			$out[] = $focus;
		}
		$title = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ) ) ) );
		$words = preg_split( '/[\s\p{Pd}:;,.!?()\[\]"“”«»]+/u', $title, -1, PREG_SPLIT_NO_EMPTY );
		$words = is_array( $words ) ? $words : array();
		if ( count( $words ) >= 2 && count( $words ) <= 6 ) {
			$out[] = implode( ' ', $words );
		}
		// Phrases of 4, 3 and 2 words that do not start or end with a small word, taken from
		// each part of the title on its own: a phrase never runs across ":", "–" or "|".
		$parts = preg_split( '/\s*(?::|\||,|;|\?|!|\s[\x{2013}\x{2014}-]\s)\s*/u', $title, -1, PREG_SPLIT_NO_EMPTY );
		foreach ( (array) $parts as $part ) {
			$pw = preg_split( '/[\s\p{Pd};,.!?()\[\]"“”«»]+/u', $part, -1, PREG_SPLIT_NO_EMPTY );
			$pw = is_array( $pw ) ? $pw : array();
			for ( $n = min( 4, count( $pw ) ); $n >= 2; $n-- ) {
				for ( $i = 0; $i + $n <= count( $pw ); $i++ ) {
					$slice = array_slice( $pw, $i, $n );
					if ( $n === count( $words ) || self::is_small_word( $slice[0] ) || self::is_small_word( $slice[ $n - 1 ] ) ) {
						continue;
					}
					$out[] = implode( ' ', $slice );
				}
			}
		}
		$seen = array();
		$list = array();
		$site = AriLinks_Conflicts::lower( trim( wp_strip_all_tags( html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) ) ) );
		foreach ( $out as $p ) {
			$k = AriLinks_Conflicts::lower( $p );
			if ( isset( $seen[ $k ] ) || ( function_exists( 'mb_strlen' ) ? mb_strlen( $p ) : strlen( $p ) ) < 4 || AriLinks_Settings::is_generic( $p ) || self::is_stock_phrase( $p ) || ( '' !== $site && $k === $site ) ) {
				continue;
			}
			$seen[ $k ] = true;
			$list[]     = $p;
		}
		return array_slice( $list, 0, 12 );
	}

	/**
	 * The best keyword ideas for a page.
	 *
	 * @param int $post_id Page.
	 * @param int $limit   How many.
	 * @return array[] Each: keyword, reach (other pages that mention it).
	 */
	public static function for_page( $post_id, $limit = 3 ) {
		$scored = array();
		foreach ( self::candidates( $post_id ) as $i => $phrase ) {
			if ( AriLinks_Conflicts::taken( $phrase, (int) $post_id ) ) {
				continue;
			}
			$reach = AriLinks_Reach::count_in_corpus( array( $phrase ), (int) $post_id );
			if ( $reach < 1 || $reach > self::max_reach() ) {
				continue; // Used nowhere else, or so widely that the link would say little.
			}
			$words = count( preg_split( '/\s+/u', $phrase, -1, PREG_SPLIT_NO_EMPTY ) );
			// Specific phrases beat vague ones: reach counts up to 10 pages, every word adds weight,
			// and the focus keyword (first candidate) gets a small bonus.
			$scored[] = array(
				'keyword' => $phrase,
				'reach'   => $reach,
				'score'   => min( $reach, 10 ) * $words + ( 0 === $i ? 5 : 0 ),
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
}
