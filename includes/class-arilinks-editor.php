<?php
/**
 * Editor box: switch linking off for a page, set the keywords that should
 * link to the page, and see its link counts.
 *
 * @package AriLinks
 */

defined( 'ABSPATH' ) || exit;

class AriLinks_Editor {

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_metabox' ) );
		add_action( 'save_post', array( __CLASS__, 'save_metabox' ), 10, 2 );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_panel' ) );
	}

	/**
	 * Capability needed to add keywords from the editor. Rules affect the
	 * whole site, so by default only editors and administrators get the field.
	 */
	public static function keyword_cap() {
		return (string) apply_filters( 'arilinks_editor_keywords_cap', 'edit_others_posts' );
	}

	private static function can_edit_keywords() {
		return AriLinks_Settings::get( 'editor_keywords' ) && current_user_can( self::keyword_cap() );
	}

	public static function add_metabox() {
		$types = array_keys( AriLinks_Settings::public_types() );
		foreach ( $types as $type ) {
			add_meta_box( 'arilinks_box', __( 'AriLinks', 'arilinks' ), array( __CLASS__, 'render_metabox' ), $type, 'side', 'default', array( '__back_compat_meta_box' => true ) );
		}
	}

	public static function render_metabox( $post ) {
		wp_nonce_field( 'arilinks_save_' . $post->ID, 'arilinks_nonce' );
		$enabled = in_array( $post->post_type, (array) AriLinks_Settings::get( 'post_types' ), true );
		$off     = (bool) get_post_meta( $post->ID, AriLinks_Frontend::META, true );

		if ( self::can_edit_keywords() ) {
			$own   = AriLinks_DB::rules_for_target( $post->ID, 'editor' );
			$lines = array();
			if ( $own ) {
				$lines[] = $own[0]['keyword'];
				foreach ( preg_split( '/\R/u', (string) $own[0]['variants'] ) as $v ) {
					if ( '' !== trim( $v ) ) {
						$lines[] = trim( $v );
					}
				}
			}
			echo '<p><label for="arilinks-kw"><strong>' . esc_html__( 'Keywords that link here', 'arilinks' ) . '</strong></label></p>';
			echo '<textarea id="arilinks-kw" name="arilinks_keywords" rows="3" style="width:100%">' . esc_textarea( implode( "\n", $lines ) ) . '</textarea>';
			echo '<p class="description">' . esc_html__( 'One per line. AriLinks turns these words into links to this page across your site once it is published.', 'arilinks' ) . '</p>';

			$other = array_filter(
				AriLinks_DB::rules_for_target( $post->ID ),
				function ( $r ) {
					return 'editor' !== $r['source'];
				}
			);
			if ( $other ) {
				echo '<p class="description">' . esc_html__( 'Also linking here:', 'arilinks' ) . ' ';
				$names = array();
				foreach ( $other as $r ) {
					$label   = esc_html( $r['keyword'] );
					$names[] = current_user_can( 'manage_options' ) ? '<a href="' . esc_url( AriLinks_Admin::url( 'add', array( 'edit' => (int) $r['id'] ) ) ) . '">' . $label . '</a>' : $label;
				}
				echo wp_kses_post( implode( ', ', $names ) ) . '</p>';
			}
		}

		if ( $enabled ) {
			echo '<p><label><input type="checkbox" name="arilinks_off" value="1"' . checked( $off, true, false ) . '> ' . esc_html__( 'Do not add automatic links on this page', 'arilinks' ) . '</label></p>';
		}

		$index = AriLinks_DB::index_for( $post->ID );
		if ( $index ) {
			printf(
				'<p class="description">%s</p>',
				esc_html(
					sprintf(
						/* translators: 1: inbound links, 2: internal links on the page, 3: automatic links, 4: external links */
						__( 'Links in: %1$d · Links out: %2$d (%3$d automatic) · External: %4$d', 'arilinks' ),
						(int) $index['inbound'],
						(int) $index['internal_out'] + (int) $index['auto_out'],
						(int) $index['auto_out'],
						(int) $index['external_out']
					)
				)
			);
		}

		if ( $enabled ) {
			echo '<p class="description">' . esc_html__( 'To protect a passage, wrap it in [arilinks_skip]…[/arilinks_skip].', 'arilinks' ) . '</p>';
		}
	}

	/* ------------------------------------------------------------------ *
	 * Block editor panel (REST + script)
	 * ------------------------------------------------------------------ */

	public static function register_rest() {
		register_rest_route(
			'arilinks/v1',
			'/editor/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'rest_get' ),
					'permission_callback' => array( __CLASS__, 'rest_can' ),
					'args'                => array(
						'check' => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_textarea_field',
						),
					),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'rest_save' ),
					'permission_callback' => array( __CLASS__, 'rest_can' ),
					'args'                => array(
						'keywords' => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_textarea_field',
						),
						'off'      => array( 'type' => 'boolean' ),
					),
				),
			)
		);
	}

	/** Only people who may edit the post. */
	public static function rest_can( WP_REST_Request $request ) {
		$id = (int) $request['id'];
		return $id && get_post( $id ) && current_user_can( 'edit_post', $id );
	}

	/** Keywords of the editor rule for a post, one per array item. */
	private static function own_lines( $post_id ) {
		$own   = AriLinks_DB::rules_for_target( $post_id, 'editor' );
		$lines = array();
		if ( $own ) {
			$lines[] = $own[0]['keyword'];
			foreach ( preg_split( '/\R/u', (string) $own[0]['variants'] ) as $v ) {
				if ( '' !== trim( $v ) ) {
					$lines[] = trim( $v );
				}
			}
		}
		return $lines;
	}

	/**
	 * Everything the panel shows for a post.
	 *
	 * @param int    $post_id Post.
	 * @param string $check   Keywords typed but not saved yet (one per line), for a live check.
	 */
	public static function state( $post_id, $check = null ) {
		$post    = get_post( $post_id );
		$can_kw  = self::can_edit_keywords();
		$lines   = $can_kw ? self::own_lines( $post_id ) : array();
		$phrases = null === $check ? $lines : array_values( array_filter( array_map( 'trim', preg_split( '/\R/u', (string) $check ) ), 'strlen' ) );
		$reach   = null;
		$sample  = array();
		$warn    = array();
		if ( $can_kw && $phrases ) {
			$r      = AriLinks_Reach::lookup(
				$phrases,
				array(
					'skip'   => (int) $post_id,
					'target' => (int) $post_id,
				)
			);
			$reach  = $r['count'];
			foreach ( $r['posts'] as $pid ) {
				$sample[] = array(
					'title' => html_entity_decode( get_the_title( $pid ), ENT_QUOTES, 'UTF-8' ),
					'url'   => (string) get_permalink( $pid ),
				);
			}
			$own = AriLinks_DB::rules_for_target( $post_id, 'editor' );
			foreach ( AriLinks_Conflicts::for_rule( $phrases[0], implode( "\n", array_slice( $phrases, 1 ) ), (int) $post_id, $own ? (int) $own[0]['id'] : 0 ) as $c ) {
				if ( 'duplicate' === $c['type'] ) {
					$warn[] = $c['keyword'];
				}
			}
			if ( AriLinks_Settings::is_generic( $phrases[0] ) ) {
				$warn[] = '__generic';
			}
		}
		$others = array();
		if ( $can_kw ) {
			foreach ( AriLinks_DB::rules_for_target( $post_id ) as $r ) {
				if ( 'editor' !== $r['source'] ) {
					$others[] = array(
						'keyword' => $r['keyword'],
						'url'     => current_user_can( 'manage_options' ) ? AriLinks_Admin::url( 'add', array( 'edit' => (int) $r['id'] ) ) : '',
					);
				}
			}
		}
		$index = AriLinks_DB::index_for( $post_id );
		return array(
			'canKeywords' => $can_kw,
			'enabled'     => $post && in_array( $post->post_type, (array) AriLinks_Settings::get( 'post_types' ), true ),
			'off'         => (bool) get_post_meta( $post_id, AriLinks_Frontend::META, true ),
			'keywords'    => implode( "\n", $lines ),
			'reach'       => $reach,
			'sample'      => $sample,
			'duplicates'  => array_values( array_diff( $warn, array( '__generic' ) ) ),
			'generic'     => in_array( '__generic', $warn, true ),
			'others'      => $others,
			'published'   => $post && 'publish' === $post->post_status,
			'counts'      => $index ? array(
				'in'   => (int) $index['inbound'],
				'out'  => (int) $index['internal_out'] + (int) $index['auto_out'],
				'auto' => (int) $index['auto_out'],
				'ext'  => (int) $index['external_out'],
			) : null,
		);
	}

	public static function rest_get( WP_REST_Request $request ) {
		$check = $request->get_param( 'check' );
		return rest_ensure_response( self::state( (int) $request['id'], null === $check ? null : (string) $check ) );
	}

	public static function rest_save( WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( null !== $request->get_param( 'off' ) ) {
			if ( $request->get_param( 'off' ) ) {
				update_post_meta( $id, AriLinks_Frontend::META, 1 );
			} else {
				delete_post_meta( $id, AriLinks_Frontend::META );
			}
		}
		if ( null !== $request->get_param( 'keywords' ) ) {
			if ( ! self::can_edit_keywords() ) {
				return new WP_Error( 'arilinks_forbidden', __( 'You are not allowed to set keywords.', 'arilinks' ), array( 'status' => 403 ) );
			}
			self::sync_keywords( $id, (string) $request->get_param( 'keywords' ) );
		}
		return rest_ensure_response( self::state( $id ) );
	}

	/** Load the sidebar panel in the block editor for content types AriLinks handles. */
	public static function enqueue_panel() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->post_type, array_keys( AriLinks_Settings::public_types() ), true ) ) {
			return;
		}
		wp_enqueue_script(
			'arilinks-editor',
			ARILINKS_URL . 'assets/js/editor.js',
			array( 'wp-plugins', 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-data', 'wp-i18n', 'wp-edit-post' ),
			ARILINKS_VERSION,
			true
		);
		wp_set_script_translations( 'arilinks-editor', 'arilinks' );
		wp_register_style( 'arilinks-editor', false, array(), ARILINKS_VERSION );
		wp_enqueue_style( 'arilinks-editor' );
		wp_add_inline_style( 'arilinks-editor', '.arilinks-panel__ok{color:#0a7a55}.arilinks-panel__warn{color:#8a4b00}.arilinks-panel__muted{color:#646970;font-size:12px}.arilinks-panel__list{margin:0 0 12px 16px;list-style:disc}.arilinks-panel__msg{color:#1e1e1e;font-weight:600}.arilinks-panel__save{margin:4px 0 16px}' );
		wp_add_inline_script(
			'arilinks-editor',
			'window.arilinksEditor = ' . wp_json_encode(
				array(
					'adminUrl' => current_user_can( 'manage_options' ) ? AriLinks_Admin::url( 'links' ) : '',
				)
			) . ';',
			'before'
		);
	}

	public static function save_metabox( $post_id, $post ) {
		if ( ! isset( $_POST['arilinks_nonce'] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['arilinks_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'arilinks_save_' . $post_id ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( ! empty( $_POST['arilinks_off'] ) ) {
			update_post_meta( $post_id, AriLinks_Frontend::META, 1 );
		} else {
			delete_post_meta( $post_id, AriLinks_Frontend::META );
		}

		if ( isset( $_POST['arilinks_keywords'] ) && self::can_edit_keywords() ) {
			$raw = sanitize_textarea_field( wp_unslash( $_POST['arilinks_keywords'] ) );
			self::sync_keywords( $post_id, $raw );
		}
	}

	/**
	 * Create, update or remove the editor rule for a post.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $raw     Keywords, one per line.
	 */
	public static function sync_keywords( $post_id, $raw ) {
		$lines = array();
		foreach ( preg_split( '/\R/u', (string) $raw ) as $line ) {
			$line = trim( preg_replace( '/\s+/u', ' ', $line ) );
			$key  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $line ) : strtolower( $line );
			if ( ( function_exists( 'mb_strlen' ) ? mb_strlen( $line ) : strlen( $line ) ) >= 2 && ! isset( $lines[ $key ] ) ) {
				$lines[ $key ] = function_exists( 'mb_substr' ) ? mb_substr( $line, 0, 191 ) : substr( $line, 0, 191 );
			}
		}
		$lines = array_values( $lines );
		$own   = AriLinks_DB::rules_for_target( $post_id, 'editor' );
		$id    = $own ? (int) $own[0]['id'] : 0;

		if ( ! $lines ) {
			if ( $id ) {
				AriLinks_DB::delete_rules( array( $id ) );
			}
			return;
		}

		$data = array(
			'keyword'     => array_shift( $lines ),
			'variants'    => implode( "\n", $lines ),
			'url'         => (string) get_permalink( $post_id ),
			'target_post' => (int) $post_id,
			'source'      => 'editor',
		);
		if ( ! $id ) {
			$data += array(
				'post_types'     => '',
				'nofollow'       => 0,
				'new_tab'        => 0,
				'case_sensitive' => 0,
				'max_per_post'   => 1,
				'only_posts'     => '',
				'status'         => 1,
			);
		}
		AriLinks_DB::save_rule( $data, $id );
	}
}
