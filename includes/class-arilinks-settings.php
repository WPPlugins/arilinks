<?php
/**
 * Settings defaults and sanitizing.
 *
 * @package AriLinks
 */

defined( 'ABSPATH' ) || exit;

class AriLinks_Settings {

	const OPTION = 'arilinks_settings';

	public static function defaults() {
		return array(
			'post_types'      => array( 'post', 'page' ),
			'max_links'       => 10,
			'unique_urls'     => 1,
			'vary_anchors'    => 1,
			'skip_self'       => 1,
			'exclude_tags'    => array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'code', 'pre', 'figcaption' ),
			'exclude_classes' => 'no-arilinks',
			'blacklist'       => '',
			'ignore_ids'      => '',
			'link_class'      => 'arilink',
			'track_clicks'    => 1,
			'editor_keywords' => 1,
			'list_column'     => 1,
			'delete_data'     => 0,
		);
	}

	public static function install_defaults() {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, self::defaults() );
		}
	}

	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/** HTML tags a site owner can choose to skip. */
	public static function optional_tags() {
		return array(
			'h1'         => 'H1',
			'h2'         => 'H2',
			'h3'         => 'H3',
			'h4'         => 'H4',
			'h5'         => 'H5',
			'h6'         => 'H6',
			'strong'     => __( 'Bold text', 'arilinks' ),
			'em'         => __( 'Italic text', 'arilinks' ),
			'code'       => __( 'Code', 'arilinks' ),
			'pre'        => __( 'Preformatted text', 'arilinks' ),
			'blockquote' => __( 'Quotes', 'arilinks' ),
			'figcaption' => __( 'Image captions', 'arilinks' ),
			'table'      => __( 'Tables', 'arilinks' ),
			'li'         => __( 'List items', 'arilinks' ),
		);
	}

	/**
	 * Public content types that can receive automatic links.
	 *
	 * @return WP_Post_Type[]
	 */
	public static function public_types() {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		return $types;
	}

	/**
	 * Post IDs entered as "1, 2, 3" turned into an int array.
	 */
	public static function parse_ids( $raw ) {
		$ids = preg_split( '/[\s,]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY );
		return array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
	}

	/**
	 * A comma list of post type slugs turned into an array of existing public types.
	 */
	public static function parse_types( $raw ) {
		$list = is_array( $raw ) ? $raw : preg_split( '/[\s,|]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY );
		return array_values( array_intersect( array_map( 'sanitize_key', (array) $list ), array_keys( self::public_types() ) ) );
	}

	public static function blacklist_phrases() {
		$out = array();
		foreach ( preg_split( '/\R/u', (string) self::get( 'blacklist' ) ) as $line ) {
			$line = trim( preg_replace( '/\s+/u', ' ', $line ) );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}
		return $out;
	}

	/**
	 * CSS classes whose elements are never linked.
	 *
	 * @return string[]
	 */
	public static function excluded_classes() {
		$list = preg_split( '/[\s,]+/', (string) self::get( 'exclude_classes' ), -1, PREG_SPLIT_NO_EMPTY );
		return array_values( array_unique( array_filter( array_map( 'sanitize_html_class', (array) $list ) ) ) );
	}

	/**
	 * Is a keyword so common that it would link far too often? Single words
	 * of three letters or fewer, and everyday page names in the languages
	 * AriHub ships, count as generic.
	 *
	 * @param string $keyword Keyword.
	 */
	public static function is_generic( $keyword ) {
		$k = trim( (string) $keyword );
		$k = function_exists( 'mb_strtolower' ) ? mb_strtolower( $k, 'UTF-8' ) : strtolower( $k );
		if ( '' === $k || preg_match( '/\s/u', $k ) ) {
			return false;
		}
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $k, 'UTF-8' ) : strlen( $k );
		if ( $len <= 3 ) {
			return true;
		}
		$common = array( 'about', 'contact', 'privacy', 'policy', 'terms', 'blog', 'news', 'home', 'shop', 'store', 'cart', 'checkout', 'account', 'login', 'resource', 'resources', 'service', 'services', 'support', 'help', 'faq', 'team', 'careers', 'jobs', 'here', 'more', 'read', 'click', 'page', 'pages', 'post', 'posts', 'sitemap', 'search', 'blogg', 'blogi', 'kontakt', 'personvern', 'integritetspolicy', 'tietosuoja', 'yhteystiedot', 'ressurs', 'ressurser', 'resurs', 'resurser', 'resurssi', 'resurssit', 'resurss', 'ressource', 'ressourcer', 'recurso', 'recursos', 'om', 'tietoa', 'meista', 'contacto', 'privacidad', 'nyheter', 'uutiset' );
		/**
		 * Words AriLinks treats as too generic to be good keywords.
		 *
		 * @param string[] $common Lowercase words.
		 */
		$common = (array) apply_filters( 'arilinks_generic_keywords', $common );
		return in_array( $k, $common, true );
	}

	public static function sanitize( $input ) {
		$d     = self::defaults();
		$input = is_array( $input ) ? $input : array();
		$out   = array();

		$out['post_types'] = self::parse_types( isset( $input['post_types'] ) ? (array) $input['post_types'] : array() );

		$max              = isset( $input['max_links'] ) ? absint( $input['max_links'] ) : $d['max_links'];
		$out['max_links'] = max( 1, min( 100, $max ) );

		foreach ( array( 'unique_urls', 'vary_anchors', 'skip_self', 'track_clicks', 'editor_keywords', 'list_column', 'delete_data' ) as $flag ) {
			$out[ $flag ] = empty( $input[ $flag ] ) ? 0 : 1;
		}

		$tags                = isset( $input['exclude_tags'] ) ? (array) $input['exclude_tags'] : array();
		$out['exclude_tags'] = array_values( array_intersect( array_map( 'sanitize_key', $tags ), array_keys( self::optional_tags() ) ) );

		$classes                = preg_split( '/[\s,]+/', isset( $input['exclude_classes'] ) ? (string) $input['exclude_classes'] : '', -1, PREG_SPLIT_NO_EMPTY );
		$out['exclude_classes'] = implode( ' ', array_unique( array_filter( array_map( 'sanitize_html_class', (array) $classes ) ) ) );

		$out['blacklist']  = isset( $input['blacklist'] ) ? sanitize_textarea_field( $input['blacklist'] ) : '';
		$out['ignore_ids'] = isset( $input['ignore_ids'] ) ? implode( ', ', self::parse_ids( $input['ignore_ids'] ) ) : '';

		$class             = isset( $input['link_class'] ) ? trim( preg_replace( '/[^A-Za-z0-9_\- ]/', '', $input['link_class'] ) ) : '';
		$out['link_class'] = $class;

		// Settings change what gets linked, so cached rules and the report go stale.
		AriLinks_DB::bump();

		return $out;
	}
}
