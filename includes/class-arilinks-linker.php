<?php
/**
 * The linking engine. Only plain text between tags is ever touched, so
 * existing links, headings, code and other excluded HTML stay as they are.
 *
 * @package AriLinks
 */

defined( 'ABSPATH' ) || exit;

class AriLinks_Linker {

	/** Tags whose content is never linked, no matter the settings. */
	private static $always_skip = array( 'a', 'script', 'style', 'textarea', 'button', 'select', 'option', 'label', 'svg', 'math', 'iframe', 'noscript', 'title', 'head', 'nav', 'template', 'video', 'audio', 'object', 'canvas' );

	/** Elements that never have a closing tag. */
	private static $void = array( 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr' );

	const SKIP_START = '<!--arilinks-skip-start-->';
	const SKIP_END   = '<!--arilinks-skip-end-->';

	/**
	 * Links added by the last call to process(): list of rule id, url and target post.
	 *
	 * @var array
	 */
	public static $last_links = array();

	/**
	 * When true, links carry data attributes and a title so a site owner can
	 * see them highlighted on the page (set by the front end for admins).
	 *
	 * @var bool
	 */
	public static $highlight = false;

	/**
	 * Language of a post from AriLanguages, Polylang or WPML, or '' when unknown.
	 */
	public static function post_language( $post_id ) {
		$post_id = (int) $post_id;
		if ( ! $post_id ) {
			return '';
		}
		$lang = '';
		if ( function_exists( 'arilang_get_post_language' ) ) {
			$lang = (string) arilang_get_post_language( $post_id, 'slug' );
		} elseif ( function_exists( 'pll_get_post_language' ) ) {
			$lang = (string) pll_get_post_language( $post_id, 'slug' );
		} elseif ( has_filter( 'wpml_element_language_code' ) ) {
			$lang = (string) apply_filters(
				'wpml_element_language_code', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's documented filter.
				null,
				array(
					'element_id'   => $post_id,
					'element_type' => 'post_' . get_post_type( $post_id ),
				)
			);
		}
		/**
		 * Language of a post, for multilingual plugins AriLinks does not know.
		 *
		 * @param string $lang    Language code or ''.
		 * @param int    $post_id Post ID.
		 */
		return (string) apply_filters( 'arilinks_post_language', $lang, $post_id );
	}

	private static function len( $s ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $s, 'UTF-8' ) : strlen( $s );
	}

	private static function clean( $s ) {
		return trim( preg_replace( '/\s+/u', ' ', (string) $s ) );
	}

	/**
	 * Bring text from HTML and from a rule to the same form: entities decoded,
	 * curly quotes straightened, non-breaking spaces turned into spaces.
	 *
	 * @param string $s     Text.
	 * @param bool   $lower Also lowercase it.
	 */
	public static function normalize( $s, $lower = true ) {
		$s = html_entity_decode( (string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$s = str_replace( array( "\u{2019}", "\u{2018}", "\u{201C}", "\u{201D}", "\u{00A0}" ), array( "'", "'", '"', '"', ' ' ), $s );
		$s = self::clean( $s );
		if ( $lower ) {
			$s = function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
		}
		return $s;
	}

	/**
	 * Turn a stored URL into an absolute, safe URL (or '' if unusable).
	 */
	public static function normalize_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		if ( 0 === strpos( $url, '/' ) && 0 !== strpos( $url, '//' ) ) {
			$url = home_url( $url );
		}
		return esc_url_raw( $url );
	}

	private static function url_key( $url ) {
		$url = strtok( (string) $url, '#' );
		$url = preg_replace( '#^https?://#i', '', (string) $url );
		return strtolower( untrailingslashit( (string) $url ) );
	}

	/**
	 * All phrases (keyword and variants) of a rule.
	 */
	public static function phrases( array $rule ) {
		$list = array( self::clean( $rule['keyword'] ) );
		foreach ( preg_split( '/\R|\|/u', (string) $rule['variants'] ) as $v ) {
			$list[] = self::clean( $v );
		}
		$out = array();
		foreach ( $list as $p ) {
			if ( self::len( $p ) >= 2 ) {
				$out[ $p ] = $p;
			}
		}
		return array_values( $out );
	}

	/**
	 * Case endings a Bengali keyword may carry and still be the same word:
	 * গাছ → গাছের, বিজ্ঞান → বিজ্ঞানে, সাময়িকী → সাময়িকীর. The ending goes
	 * inside the link, so a link never stops in the middle of a word.
	 * Longest first.
	 */
	const BN_ENDINGS = array( 'েদেরকে', 'েদের', 'েরাই', 'েরা', 'েরই', 'েরও', 'ের', 'েই', 'েও', 'ে', 'গুলোর', 'গুলো', 'গুলির', 'গুলি', 'দেরকে', 'দের', 'টির', 'টার', 'টিই', 'টি', 'টা', 'কেই', 'কে', 'তেই', 'তে', 'রাই', 'রা', 'রই', 'রও', 'র', 'য়', 'ও', 'ই' );

	/**
	 * The full regex for a list of phrase patterns.
	 *
	 * A match may not start or end inside a word. In Bengali a word goes on
	 * after its last letter with vowel signs (ে ি া), the hasanta (্), nukta,
	 * chandrabindu and joiners, which are marks, not letters; a link that
	 * stopped before them would split the letter from its sign and the sign
	 * would show as a dotted circle. So marks and joiners count as part of the
	 * word on both sides, and a Bengali keyword may take one case ending
	 * (BN_ENDINGS), which the link then includes. The phrase itself is group 1.
	 *
	 * @param string[] $alts Phrase patterns (from phrase_pattern()).
	 * @return string
	 */
	public static function pattern( array $alts ) {
		$endings = array();
		foreach ( self::BN_ENDINGS as $e ) {
			$endings[] = preg_quote( $e, '/' );
		}
		return '/(?<![\p{L}\p{M}\p{N}_\x{200C}\x{200D}])(?<!&)(?<!&\#)(' . implode( '|', $alts ) . ')'
			. '(?:(?<=[\x{0980}-\x{09FF}])(?:' . implode( '|', $endings ) . '))?'
			. '(?![\p{L}\p{M}\p{N}_\x{200C}\x{200D}])/iu';
	}

	/**
	 * Regex for one phrase that also matches the way WordPress stores and
	 * displays it: &amp; for &, curly quotes, &nbsp; and so on.
	 */
	private static function phrase_pattern( $phrase ) {
		$phrase = self::normalize( $phrase, false );
		$chars  = preg_split( '//u', $phrase, -1, PREG_SPLIT_NO_EMPTY );
		$out    = '';
		$space  = false;
		foreach ( (array) $chars as $c ) {
			if ( ' ' === $c ) {
				if ( ! $space ) {
					$out  .= '(?:\s|&nbsp;|&\#160;|\x{00A0})+';
					$space = true;
				}
				continue;
			}
			$space = false;
			if ( "'" === $c ) {
				$out .= "(?:'|\x{2019}|\x{2018}|&\#0?39;|&\#821[67];|&[lr]squo;|&apos;)";
			} elseif ( '"' === $c ) {
				$out .= '(?:"|\x{201C}|\x{201D}|&quot;|&\#0?34;|&\#822[01];|&[lr]dquo;)';
			} elseif ( '&' === $c ) {
				$out .= '(?:&amp;|&\#0?38;|&)';
			} else {
				$out .= preg_quote( $c, '/' );
			}
		}
		return $out;
	}

	/**
	 * Add automatic links to an HTML string.
	 *
	 * @param string       $html HTML.
	 * @param WP_Post|null $post Post the HTML belongs to.
	 * @return string
	 */
	public static function process( $html, $post = null ) {
		self::$last_links = array();
		if ( ! is_string( $html ) || strlen( $html ) < 20 ) {
			return $html;
		}
		$rules = AriLinks_DB::active_rules();
		if ( ! $rules ) {
			return $html;
		}

		$settings = AriLinks_Settings::all();
		$post     = $post instanceof WP_Post ? $post : get_post( $post );
		$post_id  = $post ? (int) $post->ID : 0;
		$post_url = $post ? self::url_key( get_permalink( $post ) ) : '';

		// Phrase lookup. Blacklisted phrases map to false so that they "use up"
		// the text and stop shorter keywords from linking inside them.
		$map  = array();
		$text = array();
		foreach ( AriLinks_Settings::blacklist_phrases() as $p ) {
			$k = self::normalize( $p );
			if ( '' !== $k && ! isset( $map[ $k ] ) ) {
				$map[ $k ]  = false;
				$text[ $k ] = $p;
			}
		}
		$has_rule    = false;
		$rules_by_id = array();
		$lang_cache  = array();

		foreach ( $rules as $rule ) {
			if ( '' !== trim( (string) $rule['only_posts'] ) ) {
				if ( ! $post_id || ! in_array( $post_id, AriLinks_Settings::parse_ids( $rule['only_posts'] ), true ) ) {
					continue;
				}
			}
			if ( '' !== trim( (string) $rule['post_types'] ) ) {
				if ( ! $post || ! in_array( $post->post_type, explode( ',', $rule['post_types'] ), true ) ) {
					continue;
				}
			}
			// On multilingual sites, only link to pages in the same language.
			if ( $post_id && (int) $rule['target_post'] ) {
				$from = isset( $lang_cache[ $post_id ] ) ? $lang_cache[ $post_id ] : ( $lang_cache[ $post_id ] = self::post_language( $post_id ) );
				$tid  = (int) $rule['target_post'];
				$to   = isset( $lang_cache[ $tid ] ) ? $lang_cache[ $tid ] : ( $lang_cache[ $tid ] = self::post_language( $tid ) );
				if ( '' !== $from && '' !== $to && $from !== $to ) {
					continue;
				}
			}
			if ( ! empty( $settings['skip_self'] ) ) {
				if ( ( $post_id && (int) $rule['target_post'] === $post_id ) || ( '' !== $post_url && self::url_key( $rule['_url'] ) === $post_url ) ) {
					continue;
				}
			}
			/**
			 * Let add-ons decide whether a rule applies to this post.
			 *
			 * @param bool         $applies Whether the rule applies.
			 * @param array        $rule    The rule row.
			 * @param WP_Post|null $post    The post.
			 */
			if ( ! apply_filters( 'arilinks_rule_applies', true, $rule, $post ) ) {
				continue;
			}

			$rule['_phrases'] = array();
			foreach ( self::phrases( $rule ) as $p ) {
				$k = self::normalize( $p );
				$rule['_phrases'][] = self::normalize( $p, false );
				if ( '' === $k || isset( $map[ $k ] ) ) {
					continue;
				}
				$map[ $k ]  = $rule['id'];
				$text[ $k ] = $p;
				$has_rule   = true;
			}
			$rule['_key']                 = self::url_key( $rule['_url'] );
			$rules_by_id[ $rule['id'] ] = $rule;
		}

		if ( ! $has_rule ) {
			return $html;
		}

		// Longest phrases first so "red running shoes" wins over "running shoes".
		uasort(
			$text,
			function ( $a, $b ) {
				return self::len( $b ) - self::len( $a );
			}
		);

		$regexes = array();
		foreach ( array_chunk( $text, 200, true ) as $chunk ) {
			$alts = array();
			foreach ( $chunk as $phrase ) {
				$alts[] = self::phrase_pattern( $phrase );
			}
			// Not inside a word, and never inside an HTML entity such as &amp;.
			$regexes[] = self::pattern( $alts );
		}

		$skip = array_flip( self::$always_skip );
		foreach ( (array) $settings['exclude_tags'] as $tag ) {
			$skip[ $tag ] = true;
		}

		$ctx = array(
			'map'      => $map,
			'rules'    => $rules_by_id,
			'counts'   => array(),
			'urls'     => array(),
			'total'    => 0,
			'max'      => max( 1, (int) $settings['max_links'] ),
			'unique'   => ! empty( $settings['unique_urls'] ),
			'track'    => ! empty( $settings['track_clicks'] ),
			'class'    => (string) $settings['link_class'],
			'skip_tag' => $skip,
			'classes'  => AriLinks_Settings::excluded_classes(),
			'post'     => $post,
		);

		$ctx['prefer'] = ( $post_id && ! empty( $settings['vary_anchors'] ) ) ? self::preferred_phrases( $html, $post_id, $rules_by_id, $map, $text ) : array();

		foreach ( $regexes as $re ) {
			if ( $ctx['total'] >= $ctx['max'] ) {
				break;
			}
			$html = self::apply( $html, $re, $ctx );
		}

		// A preferred variant can sit where links are not allowed (a heading, a link).
		// Rules that got no link that way try again with any of their phrases.
		$retry = array();
		foreach ( array_keys( $ctx['prefer'] ) as $rid ) {
			if ( empty( $ctx['counts'][ $rid ] ) ) {
				$retry[] = $rid;
			}
		}
		if ( $retry ) {
			foreach ( $retry as $rid ) {
				unset( $ctx['prefer'][ $rid ] );
			}
			foreach ( $regexes as $re ) {
				if ( $ctx['total'] >= $ctx['max'] ) {
					break;
				}
				$html = self::apply( $html, $re, $ctx );
			}
		}
		return $html;
	}

	/**
	 * Anchor variety. For a rule that links once per page and whose keyword and
	 * variants appear several times on this page, pick one of the phrases present
	 * by post ID, so different pages use different anchor text for the same target.
	 *
	 * @return array Rule id => normalised phrase to link.
	 */
	private static function preferred_phrases( $html, $post_id, array $rules, array $map, array $text ) {
		$plain  = wp_strip_all_tags( $html );
		$owned  = array();
		foreach ( $map as $k => $rid ) {
			if ( false !== $rid && isset( $rules[ $rid ] ) && 1 === max( 1, (int) $rules[ $rid ]['max_per_post'] ) ) {
				$owned[ $rid ][] = $k;
			}
		}
		$prefer = array();
		foreach ( $owned as $rid => $keys ) {
			if ( count( $keys ) < 2 ) {
				continue;
			}
			$present = array();
			foreach ( $keys as $k ) {
				if ( preg_match( self::pattern( array( self::phrase_pattern( $text[ $k ] ) ) ), $plain ) ) {
					$present[] = $k;
				}
			}
			if ( count( $present ) > 1 ) {
				sort( $present );
				$prefer[ $rid ] = $present[ $post_id % count( $present ) ];
			}
		}
		return $prefer;
	}

	/**
	 * Does an opening tag carry one of the excluded CSS classes?
	 */
	private static function has_excluded_class( $tag_html, array $classes ) {
		if ( ! $classes || false === stripos( $tag_html, 'class' ) ) {
			return false;
		}
		if ( ! preg_match( '/\sclass\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag_html, $m ) ) {
			return false;
		}
		$value = isset( $m[3] ) && '' !== $m[3] ? $m[3] : ( isset( $m[2] ) && '' !== $m[2] ? $m[2] : $m[1] );
		$have  = preg_split( '/\s+/', strtolower( $value ), -1, PREG_SPLIT_NO_EMPTY );
		return (bool) array_intersect( array_map( 'strtolower', $classes ), (array) $have );
	}

	/**
	 * Run one regex over every text node that is allowed to be linked.
	 */
	private static function apply( $html, $re, array &$ctx ) {
		// Comments, whole script/style/textarea blocks (their content may contain
		// "<"), then tags. Quoted attribute values may contain ">".
		$parts = preg_split( '/(<!--.*?-->|<script\b.*?<\/script\s*>|<style\b.*?<\/style\s*>|<textarea\b.*?<\/textarea\s*>|<(?:[^>"\']|"[^"]*"|\'[^\']*\')*>)/is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) ) {
			return $html;
		}

		$open   = array(); // Skip-listed tag name => depth.
		$scoped = array(); // Stack of [tag, depth] for elements skipped by CSS class.
		$manual = 0;
		$out    = '';

		foreach ( $parts as $part ) {
			if ( '' === $part ) {
				continue;
			}
			if ( '<' === $part[0] ) {
				if ( 0 === strpos( $part, '<!--' ) ) {
					if ( self::SKIP_START === $part ) {
						++$manual;
					} elseif ( self::SKIP_END === $part ) {
						$manual = max( 0, $manual - 1 );
					}
				} elseif ( preg_match( '#^<(/?)([a-z][a-z0-9-]*)#i', $part, $m ) ) {
					$tag     = strtolower( $m[2] );
					$closing = '/' === $m[1];

					// A complete raw-text block is one token: nothing to track.
					if ( ! $closing && in_array( $tag, array( 'script', 'style', 'textarea' ), true ) && preg_match( '#</' . $tag . '\s*>$#i', $part ) ) {
						$out .= $part;
						continue;
					}
					$void    = in_array( $tag, self::$void, true ) || '/>' === substr( $part, -2 );

					if ( $scoped ) {
						$top = count( $scoped ) - 1;
						if ( $scoped[ $top ][0] === $tag ) {
							if ( $closing ) {
								--$scoped[ $top ][1];
								if ( $scoped[ $top ][1] <= 0 ) {
									array_pop( $scoped );
								}
							} elseif ( ! $void ) {
								++$scoped[ $top ][1];
							}
						}
					}

					if ( isset( $ctx['skip_tag'][ $tag ] ) ) {
						if ( $closing ) {
							$open[ $tag ] = isset( $open[ $tag ] ) ? max( 0, $open[ $tag ] - 1 ) : 0;
						} elseif ( ! $void ) {
							$open[ $tag ] = isset( $open[ $tag ] ) ? $open[ $tag ] + 1 : 1;
						}
					} elseif ( ! $closing && ! $void && self::has_excluded_class( $part, $ctx['classes'] ) ) {
						$scoped[] = array( $tag, 1 );
					}
				}
				$out .= $part;
				continue;
			}

			if ( $manual || $scoped || array_sum( $open ) || $ctx['total'] >= $ctx['max'] || '' === trim( $part ) ) {
				$out .= $part;
				continue;
			}

			$replaced = preg_replace_callback(
				$re,
				function ( $m ) use ( &$ctx ) {
					return self::link_match( $m[0], $ctx, $m[1] );
				},
				$part
			);
			$out     .= ( null === $replaced ) ? $part : $replaced;
		}
		return $out;
	}

	/**
	 * Decide for one match whether to link it, and build the anchor.
	 *
	 * @param string $matched The whole match: the phrase and any Bengali case ending.
	 * @param array  $ctx     Linking state.
	 * @param string $phrase  The phrase alone, which decides the rule.
	 */
	private static function link_match( $matched, array &$ctx, $phrase = null ) {
		$phrase = null === $phrase ? $matched : $phrase;
		$norm   = self::normalize( $phrase );
		if ( ! array_key_exists( $norm, $ctx['map'] ) ) {
			return $matched;
		}
		$rule_id = $ctx['map'][ $norm ];
		if ( false === $rule_id || ! isset( $ctx['rules'][ $rule_id ] ) ) {
			return $matched; // Blacklisted.
		}
		$rule = $ctx['rules'][ $rule_id ];

		if ( ! empty( $rule['case_sensitive'] ) && ! in_array( self::normalize( $phrase, false ), $rule['_phrases'], true ) ) {
			return $matched;
		}

		$id    = (int) $rule['id'];
		if ( isset( $ctx['prefer'][ $id ] ) && $norm !== $ctx['prefer'][ $id ] ) {
			return $matched; // Another variant of this keyword is used on this page.
		}
		$count = isset( $ctx['counts'][ $id ] ) ? $ctx['counts'][ $id ] : 0;
		if ( $count >= max( 1, (int) $rule['max_per_post'] ) || $ctx['total'] >= $ctx['max'] ) {
			return $matched;
		}
		if ( $ctx['unique'] && isset( $ctx['urls'][ $rule['_key'] ] ) && $ctx['urls'][ $rule['_key'] ] !== $id ) {
			return $matched;
		}

		$ctx['counts'][ $id ]          = $count + 1;
		$ctx['urls'][ $rule['_key'] ] = $id;
		++$ctx['total'];

		$attrs = array( 'href' => $rule['_url'] );
		if ( '' !== $ctx['class'] ) {
			$attrs['class'] = $ctx['class'];
		}
		if ( $ctx['track'] ) {
			$attrs['data-arilink'] = (string) $id;
		}
		$rel = array();
		if ( ! empty( $rule['nofollow'] ) ) {
			$rel[] = 'nofollow';
		}
		if ( ! empty( $rule['new_tab'] ) ) {
			$attrs['target'] = '_blank';
			$rel[]           = 'noopener';
		}
		if ( $rel ) {
			$attrs['rel'] = implode( ' ', $rel );
		}

		/**
		 * Change the attributes of an automatic link.
		 *
		 * @param array        $attrs Attribute name => value.
		 * @param array        $rule  The rule row.
		 * @param WP_Post|null $post  The post being linked.
		 */
		$attrs = apply_filters( 'arilinks_link_attributes', $attrs, $rule, $ctx['post'] );

		if ( self::$highlight ) {
			$attrs['data-arilinks-kw'] = (string) $rule['keyword'];
			/* translators: 1: keyword, 2: target address */
			$attrs['title'] = sprintf( __( 'AriLinks: "%1$s" → %2$s', 'arilinks' ), $rule['keyword'], $rule['_url'] );
		}

		$a = '<a';
		foreach ( (array) $attrs as $name => $value ) {
			$name = preg_replace( '/[^a-z0-9_\-:]/i', '', (string) $name );
			if ( '' === $name ) {
				continue;
			}
			$a .= ' ' . $name . '="' . ( 'href' === $name ? esc_url( $value ) : esc_attr( $value ) ) . '"';
		}

		self::$last_links[] = array(
			'rule'   => $id,
			'url'    => $rule['_url'],
			'target' => (int) $rule['target_post'],
		);

		return $a . '>' . $matched . '</a>';
	}
}
