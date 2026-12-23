<?php
/**
 * Admin screens: links, add/edit, generate, link report, import/export,
 * statistics and settings.
 *
 * @package AriLinks
 */

defined( 'ABSPATH' ) || exit;

class AriLinks_Admin {

	const PAGE = 'arilinks';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ARILINKS_FILE ), array( __CLASS__, 'action_links' ) );

		add_action( 'admin_post_arilinks_save_rule', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_arilinks_bulk', array( __CLASS__, 'handle_bulk' ) );
		add_action( 'admin_post_arilinks_delete', array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_arilinks_import', array( __CLASS__, 'handle_import' ) );
		add_action( 'admin_post_arilinks_export', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_arilinks_reset_stats', array( __CLASS__, 'handle_reset_stats' ) );
		add_action( 'admin_post_arilinks_generate', array( __CLASS__, 'handle_generate' ) );
		add_action( 'admin_post_arilinks_activate_paused', array( __CLASS__, 'handle_activate_paused' ) );
		add_action( 'admin_post_arilinks_import_plugin', array( __CLASS__, 'handle_import_plugin' ) );
		add_action( 'admin_post_arilinks_dismiss_switch', array( __CLASS__, 'handle_dismiss_switch' ) );
		add_action( 'admin_post_arilinks_quick_add', array( __CLASS__, 'handle_quick_add' ) );
		add_action( 'admin_post_arilinks_add_variant', array( __CLASS__, 'handle_add_variant' ) );
		add_action( 'admin_notices', array( __CLASS__, 'switch_notice' ) );
		add_action( 'wp_ajax_arilinks_find_posts', array( __CLASS__, 'ajax_find_posts' ) );
		add_action( 'wp_ajax_arilinks_reach', array( __CLASS__, 'ajax_reach' ) );
	}

	public static function menu() {
		add_menu_page( __( 'AriLinks', 'arilinks' ), __( 'AriLinks', 'arilinks' ), 'manage_options', self::PAGE, array( __CLASS__, 'render_page' ), 'dashicons-admin-links', 58 );
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url( 'links' ) ) . '">' . esc_html__( 'Manage links', 'arilinks' ) . '</a>' );
		return $links;
	}

	public static function assets( $hook ) {
		if ( 'edit.php' === $hook ) {
			wp_register_style( 'arilinks-list', false, array(), ARILINKS_VERSION );
			wp_enqueue_style( 'arilinks-list' );
			wp_add_inline_style( 'arilinks-list', '.column-arilinks{width:120px}.arilinks-flag{display:inline-block;padding:0 6px;border-radius:99px;font-size:11px;background:#fcf0e3;color:#8a4b00}.arilinks-muted{color:#8c8f94}' );
			return;
		}
		if ( 'toplevel_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'arilinks-admin', ARILINKS_URL . 'assets/css/admin.css', array(), ARILINKS_VERSION );
		wp_enqueue_script( 'arilinks-admin', ARILINKS_URL . 'assets/js/admin.js', array(), ARILINKS_VERSION, true );
		wp_localize_script(
			'arilinks-admin',
			'AriLinksAdmin',
			array(
				'ajax'      => admin_url( 'admin-ajax.php' ),
				'findNonce' => wp_create_nonce( 'arilinks_find_posts' ),
				'scanNonce' => wp_create_nonce( 'arilinks_scan' ),
				'reachNonce' => wp_create_nonce( 'arilinks_reach' ),
				'reportUrl' => self::url( 'report', array( 'arilinks_msg' => 'scanned' ) ),
				'i18n'      => array(
					'noResults' => __( 'Nothing found.', 'arilinks' ),
					/* translators: 1: pages scanned so far, 2: total pages */
					'scanning'  => __( 'Scanning %1$d of %2$d…', 'arilinks' ),
					'scanError' => __( 'The scan stopped because of an error. Please try again.', 'arilinks' ),
					'confirm'   => __( 'Are you sure?', 'arilinks' ),
					'checking'  => __( 'Checking your content…', 'arilinks' ),
					'pickSearch' => __( 'Search pages by title…', 'arilinks' ),
					'pickRemove' => __( 'Remove', 'arilinks' ),
					'pickNone'  => __( 'No pages chosen.', 'arilinks' ),
					/* translators: %d: number of pages */
					'reachSome' => __( 'Mentioned on %d other pages, so the link can appear there.', 'arilinks' ),
					'reachOne'  => __( 'Mentioned on 1 other page, so the link can appear there.', 'arilinks' ),
					'reachNone' => __( 'Not found on any other published page, so this link would not appear anywhere yet. Use the words you really write, or add them as variants.', 'arilinks' ),
					'reachCap'  => __( 'Counted on the newest 1,000 matching pages.', 'arilinks' ),
					'generic'   => __( 'Very common word: it would link almost everywhere. A longer, more specific phrase usually works better.', 'arilinks' ),
					/* translators: %s: keyword of the other link */
					'dupLine'   => __( 'Another link already uses "%s" for a page in the same language. Only the older link appears.', 'arilinks' ),
					/* translators: 1: this keyword's words, 2: the other link's keyword */
					'containsLine' => __( 'Contains the keyword "%1$s" of another link. Where the whole phrase appears, the longer keyword wins; elsewhere "%2$s" still links.', 'arilinks' ),
					/* translators: 1: other link's keyword */
					'insideLine' => __( 'Is part of the longer keyword "%1$s" of another link. Where that phrase appears, it wins.', 'arilinks' ),
					'openLink'  => __( 'Open', 'arilinks' ),
					'suggestLine' => __( 'Not found on other pages. Wordings your pages do use:', 'arilinks' ),
					'addVariant'  => __( 'Add as variant', 'arilinks' ),
					/* translators: 1: keyword, 2: title of another page */
					'titleLine' => __( '"%1$s" is also the exact title of the page "%2$s". Visitors may expect the link to go there; check the target, or use a different keyword.', 'arilinks' ),
				),
			)
		);
	}

	public static function register_settings() {
		register_setting(
			'arilinks_group',
			AriLinks_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'AriLinks_Settings', 'sanitize' ),
				'default'           => AriLinks_Settings::defaults(),
			)
		);
	}

	/* ------------------------------------------------------------------ *
	 * Helpers
	 * ------------------------------------------------------------------ */

	public static function url( $tab = 'links', array $args = array() ) {
		$args = array_filter(
			array_merge(
				array(
					'page' => self::PAGE,
					'tab'  => $tab,
				),
				$args
			),
			function ( $v ) {
				return null !== $v && '' !== $v;
			}
		);
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	private static function require_admin() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'arilinks' ), '', array( 'response' => 403 ) );
		}
	}

	private static function redirect( $tab, array $args = array() ) {
		wp_safe_redirect( self::url( $tab, $args ) );
		exit;
	}

	private static function truthy( $value ) {
		return in_array( strtolower( trim( (string) $value ) ), array( '1', 'yes', 'true', 'y', 'on' ), true ) ? '1' : '';
	}

	/** Neutralise spreadsheet formulas in exported text. */
	private static function guard_cell( $value ) {
		$value = (string) $value;
		return ( '' !== $value && false !== strpos( '=+-@', $value[0] ) ) ? "'" . $value : $value;
	}

	private static function unguard_cell( $value ) {
		$value = (string) $value;
		if ( strlen( $value ) > 1 && "'" === $value[0] && false !== strpos( '=+-@', $value[1] ) ) {
			return substr( $value, 1 );
		}
		return $value;
	}

	private static function lower( $s ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
	}

	private static function cut( $s, $len ) {
		return function_exists( 'mb_substr' ) ? mb_substr( $s, 0, $len, 'UTF-8' ) : substr( $s, 0, $len );
	}

	/** Labels for where a rule came from. */
	private static function source_labels() {
		return array(
			'manual' => __( 'Manual', 'arilinks' ),
			'editor' => __( 'Editor', 'arilinks' ),
			'title'  => __( 'From title', 'arilinks' ),
			'focus'  => __( 'Focus keyword', 'arilinks' ),
			'import' => __( 'Imported', 'arilinks' ),
		);
	}

	/**
	 * Turn raw (unslashed) input into a clean rule, or null when unusable.
	 *
	 * @param array $in              Input.
	 * @param bool  $with_conditions Let add-ons store conditions.
	 */
	/**
	 * Sanitize a submitted rule form: the link field as a URL, post types as keys, everything else as plain text.
	 *
	 * @param array $raw Unslashed form values.
	 * @return array
	 */
	private static function clean_rule_input( array $raw ) {
		$out = array();
		foreach ( $raw as $key => $value ) {
			$key = sanitize_key( $key );
			if ( 'url' === $key ) {
				$out[ $key ] = is_string( $value ) ? esc_url_raw( trim( $value ) ) : '';
			} elseif ( 'post_types' === $key ) {
				$out[ $key ] = array_map( 'sanitize_key', array_filter( (array) $value, 'is_scalar' ) );
			} else {
				$out[ $key ] = map_deep( $value, 'sanitize_textarea_field' );
			}
		}
		return $out;
	}

	private static function rule_from_input( array $in, $with_conditions ) {
		$keyword = trim( preg_replace( '/\s+/u', ' ', sanitize_text_field( isset( $in['keyword'] ) ? $in['keyword'] : '' ) ) );
		$keyword = self::cut( $keyword, 191 );
		$len     = function_exists( 'mb_strlen' ) ? mb_strlen( $keyword, 'UTF-8' ) : strlen( $keyword );

		$target = isset( $in['target_post'] ) ? absint( $in['target_post'] ) : 0;
		$mode   = isset( $in['target_mode'] ) ? (string) $in['target_mode'] : ( $target ? 'post' : 'url' );
		$url    = '';

		if ( 'post' === $mode && $target && get_post( $target ) && 'trash' !== get_post_status( $target ) ) {
			$url = (string) get_permalink( $target );
		} else {
			$target = 0;
			$raw    = trim( isset( $in['url'] ) ? (string) $in['url'] : '' );
			if ( 0 === strpos( $raw, '/' ) && 0 !== strpos( $raw, '//' ) ) {
				$url = esc_url_raw( $raw ); // Relative internal path, kept as entered.
			} else {
				$url = AriLinks_Linker::normalize_url( $raw );
			}
		}
		if ( $len < 2 || '' === $url ) {
			return null;
		}

		$variants = array();
		foreach ( preg_split( '/\R|\|/u', (string) ( isset( $in['variants'] ) ? $in['variants'] : '' ) ) as $v ) {
			$v = trim( preg_replace( '/\s+/u', ' ', sanitize_text_field( $v ) ) );
			if ( '' !== $v && self::lower( $v ) !== self::lower( $keyword ) ) {
				$variants[ self::lower( $v ) ] = self::cut( $v, 191 );
			}
		}

		$status = 1;
		if ( isset( $in['status'] ) && ( '' === (string) $in['status'] || '0' === (string) $in['status'] ) ) {
			$status = 0;
		}

		$data = array(
			'keyword'        => $keyword,
			'variants'       => implode( "\n", $variants ),
			'url'            => $url,
			'target_post'    => $target,
			'post_types'     => implode( ',', AriLinks_Settings::parse_types( isset( $in['post_types'] ) ? $in['post_types'] : array() ) ),
			'nofollow'       => empty( $in['nofollow'] ) ? 0 : 1,
			'new_tab'        => empty( $in['new_tab'] ) ? 0 : 1,
			'case_sensitive' => empty( $in['case_sensitive'] ) ? 0 : 1,
			'max_per_post'   => max( 1, min( 10, absint( isset( $in['max_per_post'] ) ? $in['max_per_post'] : 1 ) ) ),
			'only_posts'     => implode( ', ', AriLinks_Settings::parse_ids( isset( $in['only_posts'] ) ? $in['only_posts'] : '' ) ),
			'status'         => $status,
		);

		// Add-ons (AriLinks Pro) may store extra conditions. When none are active the
		// existing value is left untouched.
		if ( $with_conditions && has_filter( 'arilinks_rule_conditions' ) ) {
			$cond               = apply_filters( 'arilinks_rule_conditions', array(), $in );
			$data['conditions'] = $cond ? wp_json_encode( $cond ) : '';
		}
		return $data;
	}

	/* ------------------------------------------------------------------ *
	 * Form handlers
	 * ------------------------------------------------------------------ */

	public static function handle_save() {
		self::require_admin();
		check_admin_referer( 'arilinks_save_rule' );
		$id   = isset( $_POST['rule_id'] ) ? absint( $_POST['rule_id'] ) : 0;
		$data = self::rule_from_input( self::clean_rule_input( wp_unslash( $_POST ) ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is sanitized by clean_rule_input().
		if ( ! $data ) {
			self::redirect( 'add', array( 'edit' => $id ? $id : null, 'arilinks_msg' => 'invalid' ) );
		}
		if ( ! $id ) {
			$data['source'] = 'manual';
		}
		$saved = AriLinks_DB::save_rule( $data, $id );
		$msg   = $saved ? 'saved' : 'error';
		if ( $saved && isset( AriLinks_Conflicts::hidden()[ $saved ] ) ) {
			$msg = 'saveddup';
		}
		self::redirect( 'links', array( 'arilinks_msg' => $msg ) );
	}

	public static function handle_bulk() {
		self::require_admin();
		check_admin_referer( 'arilinks_bulk' );
		$ids    = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
		$action = isset( $_POST['bulk'] ) ? sanitize_key( wp_unslash( $_POST['bulk'] ) ) : '';
		if ( $ids ) {
			if ( 'delete' === $action ) {
				AriLinks_DB::delete_rules( $ids );
			} elseif ( 'activate' === $action ) {
				AriLinks_DB::set_status( $ids, 1 );
			} elseif ( 'pause' === $action ) {
				AriLinks_DB::set_status( $ids, 0 );
			}
		}
		self::redirect( 'links', array( 'arilinks_msg' => 'bulk' ) );
	}

	public static function handle_delete() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce name contains the id; verified on the next lines.
		self::require_admin();
		check_admin_referer( 'arilinks_delete_' . $id );
		AriLinks_DB::delete_rules( array( $id ) );
		self::redirect( 'links', array( 'arilinks_msg' => 'deleted' ) );
	}

	public static function handle_reset_stats() {
		self::require_admin();
		check_admin_referer( 'arilinks_reset_stats' );
		AriLinks_DB::reset_stats();
		self::redirect( 'stats', array( 'arilinks_msg' => 'reset' ) );
	}

	/**
	 * Hide the "switch from another plugin" notice for this user, for that plugin.
	 */
	public static function handle_dismiss_switch() {
		self::require_admin();
		$slug = isset( $_GET['slug'] ) ? sanitize_key( wp_unslash( $_GET['slug'] ) ) : '';
		check_admin_referer( 'arilinks_dismiss_switch_' . $slug );
		$known = AriLinks_Importer::known();
		if ( isset( $known[ $slug ] ) ) {
			$user      = get_current_user_id();
			$dismissed = array_filter( (array) get_user_meta( $user, 'arilinks_switch_dismissed', true ) );
			$dismissed[] = $slug;
			update_user_meta( $user, 'arilinks_switch_dismissed', array_values( array_unique( $dismissed ) ) );
		}
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url( 'plugins.php' ) );
		exit;
	}

	/**
	 * One click from an orphan page's keyword ideas: create an active link to that page.
	 */
	public static function handle_quick_add() {
		self::require_admin();
		check_admin_referer( 'arilinks_quick_add' );
		$target  = isset( $_POST['target'] ) ? absint( $_POST['target'] ) : 0;
		$keyword = isset( $_POST['keyword'] ) ? trim( preg_replace( '/\s+/u', ' ', sanitize_text_field( wp_unslash( $_POST['keyword'] ) ) ) ) : '';
		$post    = $target ? get_post( $target ) : null;
		$len     = function_exists( 'mb_strlen' ) ? mb_strlen( $keyword ) : strlen( $keyword );
		if ( ! $post || $len < 2 || $len > 191 ) {
			self::redirect( 'report', array( 'filter' => 'orphans', 'arilinks_msg' => 'invalid' ) );
		}
		if ( AriLinks_Conflicts::taken( $keyword, $target ) ) {
			self::redirect( 'report', array( 'filter' => 'orphans', 'arilinks_msg' => 'ideataken' ) );
		}
		$saved = AriLinks_DB::save_rule(
			array(
				'keyword'        => $keyword,
				'variants'       => '',
				'url'            => (string) get_permalink( $post ),
				'target_post'    => $target,
				'post_types'     => '',
				'source'         => 'manual',
				'nofollow'       => 0,
				'new_tab'        => 0,
				'case_sensitive' => 0,
				'max_per_post'   => 1,
				'only_posts'     => '',
				'status'         => 1,
			)
		);
		self::redirect( 'report', array( 'filter' => 'orphans', 'arilinks_msg' => $saved ? 'ideaadded' : 'error' ) );
	}

	/** One click: add a suggested wording to a link's variants. */
	public static function handle_add_variant() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'arilinks' ) );
		}
		check_admin_referer( 'arilinks_add_variant' );
		// The button sends "rule id|wording" (one form serves every button, see variant_form()).
		$pair    = isset( $_POST['pair'] ) ? sanitize_text_field( wp_unslash( $_POST['pair'] ) ) : '';
		$parts   = explode( '|', $pair, 2 );
		$rule    = absint( $parts[0] );
		$variant = isset( $parts[1] ) ? trim( $parts[1] ) : '';
		$back    = isset( $_POST['back'] ) && 'edit' === $_POST['back'] ? 'edit' : 'list';
		$ok      = $rule && '' !== $variant && ! AriLinks_Conflicts::taken( $variant, (int) ( AriLinks_DB::get_rule( $rule )['target_post'] ?? 0 ), $rule ) && AriLinks_Variants::add( $rule, $variant );
		$msg     = $ok ? 'variantadded' : 'variantnot';
		if ( 'edit' === $back ) {
			self::redirect( 'add', array( 'edit' => $rule, 'arilinks_msg' => $msg ) );
		}
		self::redirect( 'links', array( 'issue' => 'unused', 'arilinks_msg' => $msg ) );
	}

	/** Buttons that add a suggested wording to a link (Links nowhere). */
	private static function variant_buttons( array $rule, $back = 'list' ) {
		$sug = AriLinks_Variants::suggest( $rule, 3 );
		if ( ! $sug ) {
			echo '<div class="arilinks-idea arilinks-muted">' . esc_html__( 'No other wording of this keyword is used on your pages. Pause it, or pick a phrase your pages really use.', 'arilinks' ) . '</div>';
			return;
		}
		echo '<div class="arilinks-idea"><span class="arilinks-muted">' . esc_html__( 'Wordings your pages use:', 'arilinks' ) . '</span> ';
		foreach ( $sug as $s ) {
			// The buttons may sit inside another form (the Links table), so they point to
			// one separate form with the form attribute instead of nesting forms.
			?>
			<button type="submit" form="arilinks-add-variant" name="pair" value="<?php echo esc_attr( (int) $rule['id'] . '|' . $s['keyword'] ); ?>" class="button button-small arilinks-variant-btn" title="<?php esc_attr_e( 'Add as a variant of this link', 'arilinks' ); ?>">+ "<?php echo esc_html( $s['keyword'] ); ?>" · <?php echo esc_html( sprintf( /* translators: %d: number of pages */ _n( '%d page', '%d pages', $s['reach'], 'arilinks' ), $s['reach'] ) ); ?></button>
			<?php
		}
		echo '</div>';
	}

	/** The one form the suggestion buttons submit; printed outside any other form. */
	private static function variant_form( $back = 'list' ) {
		?>
		<form id="arilinks-add-variant" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" hidden>
			<input type="hidden" name="action" value="arilinks_add_variant">
			<input type="hidden" name="back" value="<?php echo esc_attr( $back ); ?>">
			<?php wp_nonce_field( 'arilinks_add_variant' ); ?>
		</form>
		<?php
	}

	public static function handle_activate_paused() {
		self::require_admin();
		check_admin_referer( 'arilinks_activate_paused' );
		$r = AriLinks_DB::activate_all_paused();
		self::redirect(
			'links',
			array(
				'arilinks_msg' => 'activated',
				'n'            => $r['activated'],
				'k'            => $r['kept'] ? $r['kept'] : null,
			)
		);
	}

	public static function handle_import_plugin() {
		self::require_admin();
		check_admin_referer( 'arilinks_import_plugin' );
		$slug  = isset( $_POST['plugin'] ) ? sanitize_key( wp_unslash( $_POST['plugin'] ) ) : '';
		$known = AriLinks_Importer::known();
		if ( ! isset( $known[ $slug ] ) ) {
			self::redirect( 'import', array( 'arilinks_msg' => 'error' ) );
		}
		$result = AriLinks_Importer::import( $slug );
		if ( '' !== $result['error'] ) {
			self::redirect( 'import', array( 'arilinks_msg' => 'switchfail' ) );
		}
		self::redirect(
			'import',
			array(
				'arilinks_msg' => 'switched',
				'n'            => $result['added'],
				's'            => $result['skipped'],
				'from'         => $slug,
			)
		);
	}

	/**
	 * When another internal linking plugin is active, offer to switch.
	 */
	public static function switch_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		// Only where it is relevant: the Plugins screen and AriLinks itself. Never on the Dashboard.
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'toplevel_page_' . self::PAGE ), true ) ) {
			return;
		}
		$dismissed = (array) get_user_meta( get_current_user_id(), 'arilinks_switch_dismissed', true );
		foreach ( AriLinks_Importer::known() as $slug => $info ) {
			if ( ! AriLinks_Importer::is_active( $slug ) || in_array( $slug, $dismissed, true ) ) {
				continue;
			}
			$dismiss_url = wp_nonce_url(
				add_query_arg(
					array(
						'action' => 'arilinks_dismiss_switch',
						'slug'   => $slug,
					),
					admin_url( 'admin-post.php' )
				),
				'arilinks_dismiss_switch_' . $slug
			);
			$done = get_option( 'arilinks_imported_' . $slug );
			echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'AriLinks', 'arilinks' ) . ':</strong> ';
			if ( $done ) {
				/* translators: %s: plugin name */
				echo esc_html( sprintf( __( 'Your links from %s are in AriLinks. Deactivate the old plugin so the same words are not linked twice.', 'arilinks' ), $info['label'] ) );
				echo ' <a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Go to Plugins', 'arilinks' ) . '</a>';
			} else {
				/* translators: %s: plugin name */
				echo esc_html( sprintf( __( '%s is active. Move its links to AriLinks in one click; nothing in the old plugin is changed.', 'arilinks' ), $info['label'] ) );
				echo ' <a class="button button-small" href="' . esc_url( self::url( 'import' ) . '#switch' ) . '">' . esc_html__( 'Switch to AriLinks', 'arilinks' ) . '</a>';
			}
			echo ' <a href="' . esc_url( $dismiss_url ) . '">' . esc_html__( 'Dismiss', 'arilinks' ) . '</a>';
			echo '</p></div>';
		}
	}

	public static function handle_generate() {
		self::require_admin();
		check_admin_referer( 'arilinks_generate' );
		$items  = isset( $_POST['items'] ) && is_array( $_POST['items'] ) ? map_deep( wp_unslash( $_POST['items'] ), 'sanitize_text_field' ) : array();
		$source = isset( $_POST['source'] ) && 'focus' === $_POST['source'] ? 'focus' : 'title';
		$paused = ! empty( $_POST['paused'] );
		$added  = 0;
		$skip   = 0;

		foreach ( $items as $post_id => $item ) {
			$post_id = absint( $post_id );
			if ( ! is_array( $item ) || empty( $item['on'] ) || ! $post_id ) {
				continue;
			}
			$post = get_post( $post_id );
			if ( ! $post || 'publish' !== $post->post_status ) {
				++$skip;
				continue;
			}
			$data = self::rule_from_input(
				array(
					'keyword'     => isset( $item['kw'] ) ? (string) $item['kw'] : '',
					'target_mode' => 'post',
					'target_post' => $post_id,
					'status'      => $paused ? '0' : '1',
				),
				false
			);
			if ( ! $data || AriLinks_DB::find_by_keyword( $data['keyword'] ) ) {
				++$skip;
				continue;
			}
			$data['source'] = $source;
			if ( AriLinks_DB::save_rule( $data, 0, false ) ) {
				++$added;
			}
		}
		AriLinks_DB::bump();
		self::redirect( 'links', array( 'arilinks_msg' => 'generated', 'n' => $added, 's' => $skip, 'status' => $paused ? 'paused' : null ) );
	}

	public static function handle_export() {
		self::require_admin();
		check_admin_referer( 'arilinks_export' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $out ) {
			wp_die( esc_html__( 'The export could not be started. Please try again.', 'arilinks' ), '', array( 'response' => 500 ) );
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="arilinks-' . gmdate( 'Ymd' ) . '.csv"' );

		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		fputcsv( $out, array( 'keyword', 'variants', 'url', 'target_post', 'post_types', 'nofollow', 'new_tab', 'case_sensitive', 'max_per_post', 'status', 'only_posts', 'source', 'clicks' ), ',', '"', '\\' );

		$page = 1;
		do {
			$batch = AriLinks_DB::get_rules( '', $page, 500, 'id', 'asc' );
			foreach ( $batch['rows'] as $r ) {
				$url = (int) $r['target_post'] && get_post( (int) $r['target_post'] ) ? get_permalink( (int) $r['target_post'] ) : $r['url'];
				fputcsv(
					$out,
					array(
						self::guard_cell( $r['keyword'] ),
						self::guard_cell( str_replace( "\n", '|', (string) $r['variants'] ) ),
						$url,
						(int) $r['target_post'],
						$r['post_types'],
						(int) $r['nofollow'],
						(int) $r['new_tab'],
						(int) $r['case_sensitive'],
						(int) $r['max_per_post'],
						(int) $r['status'],
						$r['only_posts'],
						$r['source'],
						(int) $r['clicks'],
					),
					',',
					'"',
					'\\'
				);
			}
			++$page;
		} while ( count( $batch['rows'] ) === 500 );

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Keep a post ID from a CSV only when it belongs to the same page on this
	 * site. IDs from another site would otherwise point at the wrong page.
	 */
	private static function import_target( $id, $url ) {
		$id = absint( $id );
		if ( ! $id || ! get_post( $id ) ) {
			return 0;
		}
		$a = untrailingslashit( (string) wp_parse_url( (string) get_permalink( $id ), PHP_URL_PATH ) );
		$b = untrailingslashit( (string) wp_parse_url( (string) $url, PHP_URL_PATH ) );
		return $a === $b ? $id : 0;
	}

	public static function handle_import() {
		self::require_admin();
		check_admin_referer( 'arilinks_import' );

		$file = isset( $_FILES['csv'] ) ? $_FILES['csv'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- validated below.
		if ( ! $file || ! isset( $file['error'], $file['tmp_name'], $file['name'], $file['size'] ) || UPLOAD_ERR_OK !== (int) $file['error'] ) {
			self::redirect( 'import', array( 'arilinks_msg' => 'nofile' ) );
		}
		$check = wp_check_filetype( sanitize_file_name( $file['name'] ), array( 'csv' => 'text/csv' ) );
		if ( 'csv' !== $check['ext'] || (int) $file['size'] > 2 * MB_IN_BYTES || ! is_uploaded_file( $file['tmp_name'] ) ) {
			self::redirect( 'import', array( 'arilinks_msg' => 'badfile' ) );
		}

		$mode   = ( isset( $_POST['mode'] ) && 'update' === sanitize_key( wp_unslash( $_POST['mode'] ) ) ) ? 'update' : 'skip';
		$handle = fopen( $file['tmp_name'], 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $handle ) {
			self::redirect( 'import', array( 'arilinks_msg' => 'badfile' ) );
		}

		$cols     = array( 'keyword', 'variants', 'url', 'nofollow', 'new_tab', 'case_sensitive', 'max_per_post', 'status', 'only_posts' );
		$allowed  = array_merge( $cols, array( 'target_post', 'post_types', 'source', 'clicks' ) );
		$map      = array_flip( $cols );
		$first    = true;
		$added    = 0;
		$updated  = 0;
		$skipped  = 0;
		$rowcount = 0;

		while ( false !== ( $row = fgetcsv( $handle, 0, ',', '"', '\\' ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition
			if ( $first ) {
				$first  = false;
				$row[0] = isset( $row[0] ) ? preg_replace( '/^\xEF\xBB\xBF/', '', (string) $row[0] ) : '';
				if ( 'keyword' === strtolower( trim( $row[0] ) ) ) {
					$map = array();
					foreach ( $row as $i => $name ) {
						$name = strtolower( trim( (string) $name ) );
						if ( in_array( $name, $allowed, true ) ) {
							$map[ $name ] = $i;
						}
					}
					continue;
				}
			}
			if ( ++$rowcount > 5000 ) {
				break;
			}

			$in = array();
			foreach ( $map as $name => $i ) {
				if ( isset( $row[ $i ] ) ) {
					$value       = self::unguard_cell( $row[ $i ] );
					$in[ $name ] = in_array( $name, array( 'nofollow', 'new_tab', 'case_sensitive', 'status' ), true ) ? self::truthy( $value ) : $value;
				}
			}
			if ( ! isset( $map['status'] ) ) {
				$in['status'] = '1';
			}
			if ( ! isset( $in['max_per_post'] ) || '' === $in['max_per_post'] ) {
				$in['max_per_post'] = 1;
			}
			$in['target_post'] = self::import_target( isset( $in['target_post'] ) ? $in['target_post'] : 0, isset( $in['url'] ) ? $in['url'] : '' );
			$in['target_mode'] = $in['target_post'] ? 'post' : 'url';

			$data = self::rule_from_input( $in, false );
			if ( ! $data ) {
				++$skipped;
				continue;
			}
			$existing = AriLinks_DB::find_by_keyword( $data['keyword'] );
			if ( $existing && 'skip' === $mode ) {
				++$skipped;
			} elseif ( $existing ) {
				AriLinks_DB::save_rule( $data, $existing, false );
				++$updated;
			} else {
				$source         = isset( $in['source'] ) ? sanitize_key( $in['source'] ) : '';
				$data['source'] = isset( self::source_labels()[ $source ] ) ? $source : 'import';
				AriLinks_DB::save_rule( $data, 0, false );
				++$added;
			}
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		AriLinks_DB::bump();

		self::redirect(
			'import',
			array(
				'arilinks_msg' => 'imported',
				'n'            => $added,
				'u'            => $updated,
				's'            => $skipped,
			)
		);
	}

	/**
	 * Search posts for the target picker.
	 */
	/**
	 * A list of pages chosen by searching their titles. The value is stored as
	 * comma-separated post IDs, as before; without JavaScript the plain field stays usable.
	 *
	 * @param string $name  Field name.
	 * @param string $id    Field id.
	 * @param string $value Comma-separated post IDs.
	 */
	private static function multipick( $name, $id, $value ) {
		$titles = array();
		foreach ( AriLinks_Settings::parse_ids( $value ) as $pid ) {
			$p = get_post( $pid );
			$titles[ $pid ] = $p ? html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ) : sprintf( /* translators: %d: post ID */ __( 'Missing page #%d', 'arilinks' ), $pid );
		}
		printf(
			'<input id="%1$s" name="%2$s" type="text" class="regular-text" value="%3$s" placeholder="12, 48, 103" data-arilinks-multipick data-titles="%4$s">',
			esc_attr( $id ),
			esc_attr( $name ),
			esc_attr( $value ),
			esc_attr( (string) wp_json_encode( (object) $titles ) )
		);
	}

	public static function ajax_find_posts() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array(), 403 );
		}
		check_ajax_referer( 'arilinks_find_posts', 'nonce' );
		$term = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
		$out  = array();
		if ( '' !== $term ) {
			$types = AriLinks_Settings::public_types();
			$posts = get_posts(
				array(
					's'                      => $term,
					'post_type'              => array_keys( $types ),
					'post_status'            => array( 'publish', 'future', 'draft', 'pending', 'private' ),
					'posts_per_page'         => 15,
					'orderby'                => 'relevance',
					'update_post_term_cache' => false,
					'update_post_meta_cache' => false,
				)
			);
			if ( ctype_digit( $term ) && get_post( (int) $term ) ) {
				array_unshift( $posts, get_post( (int) $term ) );
			}
			$seen = array();
			foreach ( $posts as $p ) {
				if ( isset( $seen[ $p->ID ] ) || ! isset( $types[ $p->post_type ] ) ) {
					continue;
				}
				$seen[ $p->ID ] = true;
				$out[]          = array(
					'id'     => $p->ID,
					'title'  => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
					'type'   => $types[ $p->post_type ]->labels->singular_name,
					'status' => 'publish' === $p->post_status ? '' : get_post_status_object( $p->post_status )->label,
					'url'    => get_permalink( $p ),
				);
			}
		}
		wp_send_json_success( $out );
	}

	/* ------------------------------------------------------------------ *
	 * Page shell
	 * ------------------------------------------------------------------ */

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tabs = array(
			'overview' => __( 'Overview', 'arilinks' ),
			'links'    => __( 'Links', 'arilinks' ),
			'add'      => __( 'Add link', 'arilinks' ),
			'generate' => __( 'Generate', 'arilinks' ),
			'report'   => __( 'Link report', 'arilinks' ),
			'import'   => __( 'Import / Export', 'arilinks' ),
			'stats'    => __( 'Clicks', 'arilinks' ),
			'settings' => __( 'Settings', 'arilinks' ),
		);
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'overview';
		}
		?>
		<div class="wrap arilinks-admin">
			<div class="arilinks-hero">
				<svg class="arilinks-hero__mark" viewBox="0 0 120 120" aria-hidden="true"><defs><linearGradient id="arilg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#1FB6FF"/><stop offset=".52" stop-color="#8B7CF6"/><stop offset="1" stop-color="#FF5C9D"/></linearGradient><linearGradient id="arilh" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#fff" stop-opacity=".22"/><stop offset=".5" stop-color="#fff" stop-opacity="0"/></linearGradient></defs><rect width="120" height="120" rx="30" fill="url(#arilg)"/><rect width="120" height="120" rx="30" fill="url(#arilh)"/><g stroke="#fff" stroke-width="9" stroke-linecap="round" fill="none"><path d="M60 31 33 89M60 31 87 89"/><path d="M45 66H75" stroke-width="8"/></g><g fill="#fff"><circle cx="60" cy="30" r="12"/><circle cx="33" cy="89" r="10"/><circle cx="87" cy="89" r="10"/></g></svg>
				<div>
					<h1><?php esc_html_e( 'AriLinks', 'arilinks' ); ?> <span><?php echo esc_html( 'v' . ARILINKS_VERSION ); ?></span></h1>
					<p><?php esc_html_e( 'Internal links that build themselves, and a clear view of which pages still need them. By AriHub.', 'arilinks' ); ?></p>
				</div>
			</div>
			<hr class="wp-header-end">

			<?php self::notice(); ?>

			<?php
			// Six top tabs; Links and Tools hold two screens each. Every tab= address still works.
			$groups = array(
				'overview' => array( __( 'Overview', 'arilinks' ), array( 'overview' ) ),
				'links'    => array( __( 'Links', 'arilinks' ), array( 'links', 'add' ) ),
				'report'   => array( __( 'Link report', 'arilinks' ), array( 'report' ) ),
				'generate' => array( __( 'Generate', 'arilinks' ), array( 'generate' ) ),
				'tools'    => array( __( 'Tools', 'arilinks' ), array( 'import', 'stats' ) ),
				'settings' => array( __( 'Settings', 'arilinks' ), array( 'settings' ) ),
			);
			$sub_labels = array(
				'links'  => __( 'All links', 'arilinks' ),
				'add'    => __( 'Add link', 'arilinks' ),
				'import' => __( 'Import / Export', 'arilinks' ),
				'stats'  => __( 'Clicks', 'arilinks' ),
			);
			$current = 'overview';
			foreach ( $groups as $g => $def ) {
				if ( in_array( $tab, $def[1], true ) ) {
					$current = $g;
				}
			}
			?>
			<nav class="nav-tab-wrapper arilinks-tabs" aria-label="<?php esc_attr_e( 'AriLinks sections', 'arilinks' ); ?>">
				<?php foreach ( $groups as $g => $def ) : ?>
					<a class="nav-tab<?php echo $g === $current ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( self::url( $def[1][0] ) ); ?>"<?php echo $g === $current ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $def[0] ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php if ( count( $groups[ $current ][1] ) > 1 ) : ?>
				<ul class="arilinks-subnav">
					<?php foreach ( $groups[ $current ][1] as $sub ) : ?>
						<li><a href="<?php echo esc_url( self::url( $sub ) ); ?>"<?php echo $sub === $tab ? ' class="is-current" aria-current="page"' : ''; ?>><?php echo esc_html( $sub_labels[ $sub ] ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<?php
			switch ( $tab ) {
				case 'links':
					self::tab_links();
					break;
				case 'add':
					self::tab_add();
					break;
				case 'generate':
					self::tab_generate();
					break;
				case 'report':
					self::tab_report();
					break;
				case 'import':
					self::tab_import();
					break;
				case 'stats':
					self::tab_stats();
					break;
				case 'settings':
					self::tab_settings();
					break;
				default:
					self::tab_overview();
			}
			?>
		</div>
		<?php
	}

	private static function notice() {
		// phpcs:disable WordPress.Security.NonceVerification
		if ( ! isset( $_GET['arilinks_msg'] ) ) {
			return;
		}
		$msg = sanitize_key( wp_unslash( $_GET['arilinks_msg'] ) );
		$n   = isset( $_GET['n'] ) ? absint( $_GET['n'] ) : 0;
		$u   = isset( $_GET['u'] ) ? absint( $_GET['u'] ) : 0;
		$s   = isset( $_GET['s'] ) && in_array( $msg, array( 'imported', 'generated', 'switched' ), true ) ? absint( $_GET['s'] ) : 0;
		$k   = isset( $_GET['k'] ) ? absint( $_GET['k'] ) : 0;
		// phpcs:enable

		$ok  = array(
			'saved'     => __( 'Link saved.', 'arilinks' ),
			'deleted'   => __( 'Link deleted.', 'arilinks' ),
			/* translators: %d: number of links */
			'activated' => sprintf( _n( '%d link is now active and appears on your site.', '%d links are now active and appear on your site.', $n, 'arilinks' ), $n ) . ( $k ? ' ' . sprintf( /* translators: %d: number of keywords */ _n( '%d very common keyword stays paused; activate it on its own page if you really want it.', '%d very common keywords stay paused; activate them on their own page if you really want them.', $k, 'arilinks' ), $k ) : '' ),
			/* translators: 1: added, 2: skipped */
			'switched'  => sprintf( __( 'Moved to AriLinks: %1$d links added, %2$d skipped because AriLinks already had the keyword or the target was missing. Run the link report to see where they appear.', 'arilinks' ), $n, $s ),
			'bulk'      => __( 'Bulk action applied.', 'arilinks' ),
			'variantadded' => __( 'Variant added. The link report updates in the background.', 'arilinks' ),
			'variantnot'   => __( 'That wording could not be added: it is already used by this or another link.', 'arilinks' ),
			'ideaadded' => __( 'Link created and active. It appears on the pages that mention the keyword; the report updates in the background.', 'arilinks' ),
			'reset'     => __( 'Click statistics were reset.', 'arilinks' ),
			'scanned'   => __( 'Scan finished. The report below is up to date.', 'arilinks' ),
			/* translators: 1: added, 2: updated, 3: skipped */
			'imported'  => sprintf( __( 'Import finished: %1$d added, %2$d updated, %3$d skipped.', 'arilinks' ), $n, $u, $s ),
			/* translators: 1: created, 2: skipped */
			'generated' => sprintf( __( '%1$d links created, %2$d skipped. New links from Generate start paused: check them, then activate.', 'arilinks' ), $n, $s ),
		);
		$bad = array(
			'invalid' => __( 'Please enter a keyword (at least 2 characters) and choose a page or enter a valid URL.', 'arilinks' ),
			'error'      => __( 'Something went wrong while saving.', 'arilinks' ),
			'ideataken'  => __( 'Another link already uses that keyword for a page in the same language, so nothing was created.', 'arilinks' ),
			'switchfail' => __( 'The links of the other plugin could not be read from the database, so nothing was moved. Please try again, or export them from that plugin as CSV and import the file below.', 'arilinks' ),
			'nofile'  => __( 'Please choose a CSV file to import.', 'arilinks' ),
			'badfile' => __( 'That file could not be used. Upload a .csv file up to 2 MB.', 'arilinks' ),
		);
		$warn = array(
			'saveddup' => __( 'Link saved, but an older link already uses this keyword for a page in the same language, so only the older one appears. Change the keyword of one of them, or delete one.', 'arilinks' ),
		);
		if ( isset( $warn[ $msg ] ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html( $warn[ $msg ] ) . ' <a href="' . esc_url( self::url( 'links', array( 'issue' => 'duplicate' ) ) ) . '">' . esc_html__( 'Show duplicates', 'arilinks' ) . '</a></p></div>';
		} elseif ( isset( $ok[ $msg ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $ok[ $msg ] ) . '</p></div>';
		} elseif ( isset( $bad[ $msg ] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $bad[ $msg ] ) . '</p></div>';
		}
	}

	// phpcs:enable WordPress.Security.NonceVerification
	/**
	 * Target of a rule as HTML for the tables.
	 */
	private static function target_html( array $r ) {
		$target = (int) $r['target_post'];
		if ( $target ) {
			$p = get_post( $target );
			if ( ! $p ) {
				return '<span class="arilinks-warn">' . esc_html__( 'Target page was deleted', 'arilinks' ) . '</span>';
			}
			$html = '<a href="' . esc_url( (string) get_edit_post_link( $p ) ) . '">' . esc_html( get_the_title( $p ) ? get_the_title( $p ) : __( '(no title)', 'arilinks' ) ) . '</a>';
			if ( 'publish' !== $p->post_status ) {
				/* translators: %s: post status, for example Draft */
				$html .= ' <span class="arilinks-warn">' . esc_html( sprintf( __( 'Waiting: %s', 'arilinks' ), get_post_status_object( $p->post_status ) ? get_post_status_object( $p->post_status )->label : $p->post_status ) ) . '</span>';
			} elseif ( '' !== $p->post_password ) {
				$html .= ' <span class="arilinks-warn">' . esc_html__( 'Password protected, not linked', 'arilinks' ) . '</span>';
			}
			return $html . '<div class="arilinks-muted arilinks-url">' . esc_html( wp_html_excerpt( (string) get_permalink( $p ), 70, '…' ) ) . '</div>';
		}
		return '<span class="arilinks-url"><a href="' . esc_url( AriLinks_Linker::normalize_url( $r['url'] ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( wp_html_excerpt( $r['url'], 60, '…' ) ) . '</a></span>';
	}


	/* ------------------------------------------------------------------ *
	 * Tab: overview (home)
	 * ------------------------------------------------------------------ */

	/**
	 * Things worth doing next, built from the site's real data, most useful first.
	 *
	 * @return array[] Each: level (warn|todo|ok), title, text, actions[] (label, url, primary, form).
	 */
	private static function next_steps() {
		$steps   = array();
		$total   = AriLinks_DB::count_rules();
		$paused  = AriLinks_DB::count_paused();
		$indexed = AriLinks_Report::has_index();
		$fresh   = $indexed && ! AriLinks_Report::is_stale();

		foreach ( AriLinks_Importer::detect() as $slug => $info ) {
			if ( $info['count'] && ! get_option( 'arilinks_imported_' . $slug ) ) {
				$steps[] = array(
					'level'   => 'todo',
					/* translators: 1: number of links, 2: plugin name */
					'title'   => sprintf( _n( '%1$d link from %2$s can be moved to AriLinks', '%1$d links from %2$s can be moved to AriLinks', $info['count'], 'arilinks' ), $info['count'], $info['label'] ),
					'text'    => __( 'One click copies keywords, targets and options. The old plugin and its data are not changed.', 'arilinks' ),
					'actions' => array(
						array(
							'label'   => __( 'Move them', 'arilinks' ),
							'url'     => self::url( 'import' ) . '#switch',
							'primary' => true,
						),
					),
				);
			}
		}

		if ( ! $total ) {
			$steps[] = array(
				'level'   => 'todo',
				'title'   => __( 'Create your first links', 'arilinks' ),
				'text'    => __( 'Generate suggests a keyword for each page from its title or SEO focus keyword and shows how many pages mention it, so you only create links that will appear.', 'arilinks' ),
				'actions' => array(
					array(
						'label'   => __( 'Generate links', 'arilinks' ),
						'url'     => self::url( 'generate' ),
						'primary' => true,
					),
					array(
						'label' => __( 'Add one by hand', 'arilinks' ),
						'url'   => self::url( 'add' ),
					),
				),
			);
		}

		$common = AriLinks_DB::issue_ids( 'common' );
		if ( $common ) {
			$steps[] = array(
				'level'   => 'warn',
				/* translators: %d: number of keywords */
				'title'   => sprintf( _n( '%d very common keyword is live', '%d very common keywords are live', count( $common ), 'arilinks' ), count( $common ) ),
				'text'    => __( 'Words like "SEO" or "Blog" turn up on almost every page, so they add many links with little meaning. Google asks for descriptive anchor text. Use a longer phrase, or pause them.', 'arilinks' ),
				'actions' => array(
					array(
						'label'   => __( 'Review them', 'arilinks' ),
						'url'     => self::url( 'links', array( 'issue' => 'common' ) ),
						'primary' => true,
					),
				),
			);
		}

		$dups = AriLinks_DB::issue_ids( 'duplicate' );
		if ( $dups ) {
			$steps[] = array(
				'level'   => 'warn',
				/* translators: %d: number of links */
				'title'   => sprintf( _n( '%d link never appears because an older link uses the same keyword', '%d links never appear because older links use the same keywords', count( $dups ), 'arilinks' ), count( $dups ) ),
				'text'    => __( 'Each keyword can point to one page per language. Give each link its own keyword, or delete the one you do not need.', 'arilinks' ),
				'actions' => array(
					array(
						'label'   => __( 'Show them', 'arilinks' ),
						'url'     => self::url( 'links', array( 'issue' => 'duplicate' ) ),
						'primary' => true,
					),
				),
			);
		}

		$ready = $paused ? AriLinks_DB::count_activatable() : 0;
		if ( $ready ) { // Very common keywords left paused on purpose are not a next step.
			$steps[] = array(
				'level'   => 'todo',
				/* translators: %d: number of links */
				'title'   => sprintf( _n( '%d link is paused', '%d links are paused', $ready, 'arilinks' ), $ready ),
				'text'    => __( 'Paused links are not shown on your site. Check them, then activate the ones you want. Activate all skips very common words.', 'arilinks' ),
				'actions' => array(
					array(
						'label'   => __( 'Review paused links', 'arilinks' ),
						'url'     => self::url( 'links', array( 'status' => 'paused' ) ),
						'primary' => true,
					),
					array(
						'label' => __( 'Activate all', 'arilinks' ),
						'form'  => 'activate_paused',
					),
				),
			);
		}

		if ( $fresh ) {
			$unused = AriLinks_DB::issue_ids( 'unused' );
			if ( $unused ) {
				$steps[] = array(
					'level'   => 'warn',
					/* translators: %d: number of keywords */
					'title'   => sprintf( _n( '%d active keyword links nowhere', '%d active keywords link nowhere', count( $unused ), 'arilinks' ), count( $unused ) ),
					'text'    => __( 'They are not found on any page that can link to the target. Usually the exact phrase is not used in your text: add the forms you really write as variants, or use a shorter phrase.', 'arilinks' ),
					'actions' => array(
						array(
							'label'   => __( 'Fix them', 'arilinks' ),
							'url'     => self::url( 'links', array( 'issue' => 'unused' ) ),
							'primary' => true,
						),
					),
				);
			}
			$broken = AriLinks_DB::count_broken();
			if ( $broken ) {
				$steps[] = array(
					'level'   => 'warn',
					/* translators: %d: number of links */
					'title'   => sprintf( _n( '%d link in your content points to a page visitors cannot open', '%d links in your content point to pages visitors cannot open', $broken, 'arilinks' ), $broken ),
					'text'    => __( 'The page it points to is in the trash, a draft, private or scheduled. Visitors who click get an error page.', 'arilinks' ),
					'actions' => array(
						array(
							'label'   => __( 'Show broken links', 'arilinks' ),
							'url'     => self::url( 'report', array( 'filter' => 'broken' ) ),
							'primary' => true,
						),
					),
				);
			}
			$sum = AriLinks_DB::report_summary();
			if ( $sum['orphans'] ) {
				$steps[] = array(
					'level'   => 'todo',
					/* translators: %d: number of pages */
					'title'   => sprintf( _n( '%d page has no internal links pointing to it', '%d pages have no internal links pointing to them', $sum['orphans'], 'arilinks' ), $sum['orphans'] ),
					'text'    => __( 'Visitors and search engines reach these pages only through menus or search. Give each one a keyword that other pages mention.', 'arilinks' ),
					'actions' => array(
						array(
							'label'   => __( 'Show orphan pages', 'arilinks' ),
							'url'     => self::url( 'report', array( 'filter' => 'orphans' ) ),
							'primary' => true,
						),
					),
				);
			}
		}

		if ( ! $steps ) {
			$steps[] = array(
				'level'   => 'ok',
				'title'   => $fresh ? __( 'Everything looks good', 'arilinks' ) : __( 'Nothing to do while the report updates', 'arilinks' ),
				'text'    => $fresh ? __( 'Every active keyword appears somewhere and every scanned page has a link pointing to it. New posts are checked when you publish them.', 'arilinks' ) : __( 'More checks appear here when the scan is finished.', 'arilinks' ),
				'actions' => array(),
			);
		}
		return $steps;
	}

	/** Progress banner for the background scan; continues in the browser while open. */
	private static function progress_banner( $return_tab ) {
		$p = AriLinks_Report::progress();
		if ( null === $p ) {
			return;
		}
		$pct = $p['total'] ? min( 100, (int) round( $p['done'] / $p['total'] * 100 ) ) : 0;
		// Come back to the same view (filter, search, page) and keep the message the user just triggered.
		$keep = array();
		foreach ( array( 'filter', 'issue', 'status', 'orderby', 'order', 'paged', 'arilinks_msg', 'n', 'k', 'u' ) as $key ) {
			if ( isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$keep[ $key ] = sanitize_key( wp_unslash( $_GET[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			}
		}
		if ( isset( $_GET['s'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$keep['s'] = sanitize_text_field( wp_unslash( $_GET['s'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		?>
		<div class="arilinks-progress-card" data-arilinks-scan data-arilinks-scan-auto data-arilinks-scan-return="<?php echo esc_url( self::url( $return_tab, $keep ) ); ?>">
			<div>
				<strong><?php echo AriLinks_Report::has_index() ? esc_html__( 'Updating the link report…', 'arilinks' ) : esc_html__( 'Reading your content for the first time…', 'arilinks' ); ?></strong>
				<span class="arilinks-muted"><?php esc_html_e( 'This continues in the background if you leave this page.', 'arilinks' ); ?></span>
			</div>
			<span class="arilinks-progress"><span class="arilinks-progress__bar"><span data-arilinks-scan-bar style="width:<?php echo (int) $pct; ?>%"></span></span> <span class="arilinks-muted" data-arilinks-scan-text aria-live="polite"><?php echo $p['total'] ? esc_html( sprintf( /* translators: 1: pages scanned so far, 2: total pages */ __( 'Scanning %1$d of %2$d…', 'arilinks' ), $p['done'], $p['total'] ) ) : esc_html__( 'Starting…', 'arilinks' ); ?></span></span>
			<button type="button" class="button" data-arilinks-scan-start hidden></button>
		</div>
		<?php
	}

	private static function tab_overview() {
		$total   = AriLinks_DB::count_rules();
		$paused  = AriLinks_DB::count_paused();
		$indexed = AriLinks_Report::has_index();
		$sum     = $indexed ? AriLinks_DB::report_summary() : null;
		$steps   = self::next_steps();
		self::progress_banner( 'overview' );
		?>
		<div class="arilinks-cards arilinks-cards--4">
			<a class="arilinks-stat" href="<?php echo esc_url( self::url( 'links', array( 'status' => 'active' ) ) ); ?>"><span><?php echo esc_html( number_format_i18n( $total - $paused ) ); ?></span><?php esc_html_e( 'Active keywords', 'arilinks' ); ?>
				<?php if ( $paused ) : ?>
					<em>
						<?php
						/* translators: %s: number of paused keywords */
						echo esc_html( sprintf( __( '+ %s paused', 'arilinks' ), number_format_i18n( $paused ) ) );
						?>
					</em>
				<?php endif; ?>
			</a>
			<div class="arilinks-stat"><span><?php echo $sum ? esc_html( number_format_i18n( $sum['auto'] ) ) : '—'; ?></span><?php esc_html_e( 'Automatic links on your pages', 'arilinks' ); ?></div>
			<a class="arilinks-stat" href="<?php echo esc_url( self::url( 'report' ) ); ?>"><span><?php echo $sum ? esc_html( number_format_i18n( $sum['scanned'] ) ) : '—'; ?></span><?php esc_html_e( 'Pages in the report', 'arilinks' ); ?></a>
			<a class="arilinks-stat<?php echo $sum && $sum['orphans'] ? ' arilinks-stat--warn' : ''; ?>" href="<?php echo esc_url( self::url( 'report', array( 'filter' => 'orphans' ) ) ); ?>"><span><?php echo $sum ? esc_html( number_format_i18n( $sum['orphans'] ) ) : '—'; ?></span><?php esc_html_e( 'Orphan pages', 'arilinks' ); ?></a>
		</div>

		<div class="arilinks-card">
			<h2><?php esc_html_e( 'Next steps', 'arilinks' ); ?></h2>
			<ol class="arilinks-steps">
				<?php foreach ( $steps as $step ) : ?>
					<li class="arilinks-step arilinks-step--<?php echo esc_attr( $step['level'] ); ?>">
						<div class="arilinks-step__body">
							<strong><?php echo esc_html( $step['title'] ); ?></strong>
							<p><?php echo esc_html( $step['text'] ); ?></p>
						</div>
						<?php if ( $step['actions'] ) : ?>
							<div class="arilinks-step__actions">
								<?php foreach ( $step['actions'] as $act ) : ?>
									<?php if ( isset( $act['form'] ) && 'activate_paused' === $act['form'] ) : ?>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
											<input type="hidden" name="action" value="arilinks_activate_paused">
											<?php wp_nonce_field( 'arilinks_activate_paused' ); ?>
											<button class="button" data-arilinks-confirm="<?php esc_attr_e( 'Activate all paused links except very common words?', 'arilinks' ); ?>"><?php echo esc_html( $act['label'] ); ?></button>
										</form>
									<?php else : ?>
										<a class="button<?php echo empty( $act['primary'] ) ? '' : ' button-primary'; ?>" href="<?php echo esc_url( $act['url'] ); ?>"><?php echo esc_html( $act['label'] ); ?></a>
									<?php endif; ?>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ol>
		</div>

		<div class="arilinks-grid">
			<div class="arilinks-card">
				<h2><?php esc_html_e( 'How AriLinks works', 'arilinks' ); ?></h2>
				<ol class="arilinks-how">
					<li><?php esc_html_e( 'You choose a keyword and the page it should point to.', 'arilinks' ); ?></li>
					<li><?php esc_html_e( 'Where that keyword appears in plain text on other pages, visitors see a link. Your saved content is never changed.', 'arilinks' ); ?></li>
					<li><?php esc_html_e( 'The link report shows where each link appears and which pages still have none pointing to them.', 'arilinks' ); ?></li>
				</ol>
			</div>
			<div class="arilinks-card">
				<h2><?php esc_html_e( 'Shortcuts', 'arilinks' ); ?></h2>
				<p class="arilinks-shortcuts">
					<a class="button button-primary" href="<?php echo esc_url( self::url( 'add' ) ); ?>"><?php esc_html_e( 'Add link', 'arilinks' ); ?></a>
					<a class="button" href="<?php echo esc_url( self::url( 'generate' ) ); ?>"><?php esc_html_e( 'Generate from content', 'arilinks' ); ?></a>
					<a class="button" href="<?php echo esc_url( self::url( 'report' ) ); ?>"><?php esc_html_e( 'Link report', 'arilinks' ); ?></a>
				</p>
				<p class="description"><?php esc_html_e( 'Tip: on any page of your site, the AriLinks menu in the admin bar highlights the automatic links on that page.', 'arilinks' ); ?></p>
			</div>
		</div>
		<?php
	}

	/**
	 * AJAX: on how many pages does a keyword appear? Used while typing in Add link.
	 */
	public static function ajax_reach() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array(), 403 );
		}
		check_ajax_referer( 'arilinks_reach', 'nonce' );
		$keyword  = isset( $_POST['keyword'] ) ? sanitize_text_field( wp_unslash( $_POST['keyword'] ) ) : '';
		$variants = isset( $_POST['variants'] ) ? sanitize_textarea_field( wp_unslash( $_POST['variants'] ) ) : '';
		$target   = isset( $_POST['target'] ) ? absint( $_POST['target'] ) : 0;
		$case     = ! empty( $_POST['case'] );
		$phrases  = AriLinks_Linker::phrases(
			array(
				'keyword'  => $keyword,
				'variants' => $variants,
			)
		);
		if ( ! $phrases ) {
			wp_send_json_success( array( 'empty' => true ) );
		}
		$r     = AriLinks_Reach::lookup(
			$phrases,
			array(
				'skip'    => $target,
				'target'  => $target,
				'case'    => $case,
			)
		);
		$posts = array();
		foreach ( $r['posts'] as $id ) {
			$posts[] = array(
				'title' => html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ),
				'url'   => (string) get_permalink( $id ),
			);
		}
		$rule_id   = isset( $_POST['rule'] ) ? absint( $_POST['rule'] ) : 0;
		$conflicts = array();
		foreach ( AriLinks_Conflicts::for_rule( $keyword, $variants, $target, $rule_id, $case ) as $c ) {
			$c['url']    = self::url( 'add', array( 'edit' => $c['rule'] ) );
			$conflicts[] = $c;
		}
		$clash = $target ? AriLinks_Conflicts::title_clash( $keyword, $variants, $target ) : null;
		if ( $clash ) {
			// Already covered when an older link uses this keyword for that very page.
			foreach ( $conflicts as $c ) {
				$other = 'duplicate' === $c['type'] ? AriLinks_DB::get_rule( (int) $c['rule'] ) : null;
				if ( $other && (int) $other['target_post'] === $clash['id'] ) {
					$clash = null;
					break;
				}
			}
		}
		if ( $clash ) {
			$clash['url'] = (string) get_permalink( $clash['id'] );
		}
		wp_send_json_success(
			array(
				'count'      => $r['count'],
				'capped'     => $r['capped'],
				'posts'      => $posts,
				'generic'    => AriLinks_Settings::is_generic( $keyword ),
				'conflicts'  => $conflicts,
				'titleClash' => $clash,
				'suggest'    => ( 0 === (int) $r['count'] && '' !== $keyword ) ? AriLinks_Variants::suggest(
					array(
						'id'          => $rule_id,
						'keyword'     => $keyword,
						'variants'    => $variants,
						'target_post' => $target,
					),
					4
				) : array(),
			)
		);
	}

	/* ------------------------------------------------------------------ *
	 * Tab: links
	 * ------------------------------------------------------------------ */

	private static function sort_link( $label, $col, $orderby, $order, array $keep ) {
		$next  = ( $orderby === $col && 'asc' === $order ) ? 'desc' : 'asc';
		$arrow = $orderby === $col ? ( 'asc' === $order ? ' ↑' : ' ↓' ) : '';
		return '<a href="' . esc_url( self::url( 'links', array_merge( $keep, array( 'orderby' => $col, 'order' => $next ) ) ) ) . '">' . esc_html( $label . $arrow ) . '</a>';
	}

	private static function tab_links() {
		// phpcs:disable WordPress.Security.NonceVerification
		$search  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$page    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'id';
		$order   = isset( $_GET['order'] ) && 'asc' === $_GET['order'] ? 'asc' : 'desc';
		$source  = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : '';
		$status  = isset( $_GET['status'] ) && in_array( $_GET['status'], array( 'active', 'paused' ), true ) ? sanitize_key( $_GET['status'] ) : '';
		$issue   = isset( $_GET['issue'] ) && in_array( $_GET['issue'], array( 'common', 'unused', 'duplicate' ), true ) ? sanitize_key( $_GET['issue'] ) : '';
		// phpcs:enable
		$labels = self::source_labels();
		if ( ! isset( $labels[ $source ] ) ) {
			$source = '';
		}
		$per   = 30;
		$only   = '' !== $issue ? AriLinks_DB::issue_ids( $issue ) : null;
		$data   = AriLinks_DB::get_rules( $search, $page, $per, $orderby, $order, $source, $status, $only );
		$pages  = max( 1, (int) ceil( $data['total'] / $per ) );
		$keep   = array(
			's'      => $search,
			'source' => $source,
			'status' => $status,
			'issue'  => $issue,
		);
		$paused  = AriLinks_DB::count_paused();
		$indexed = AriLinks_Report::has_index();
		$fresh   = $indexed && ! AriLinks_Report::is_stale();
		$used    = $indexed ? AriLinks_DB::placement_counts( wp_list_pluck( $data['rows'], 'id' ) ) : array();
		$hidden  = AriLinks_Conflicts::hidden();
		$live    = array();
		foreach ( AriLinks_DB::active_rules() as $lr ) {
			$live[ (int) $lr['id'] ] = true;
		}
		self::progress_banner( 'links' );
		$issues = array(
			'common' => array(
				__( 'Active keywords that are very common words', 'arilinks' ),
				__( 'These link almost everywhere. Edit each one to a more specific phrase (for example "technical SEO audit" instead of "SEO"), or pause it.', 'arilinks' ),
			),
			'duplicate' => array(
				__( 'Links hidden by an older link with the same keyword', 'arilinks' ),
				__( 'An older link uses the same keyword for a page in the same language, so these never appear. Give each one a different keyword, or delete the one you do not need.', 'arilinks' ),
			),
			'unused' => array(
				__( 'Active keywords that link nowhere', 'arilinks' ),
				__( 'At the last scan none of these appeared on a page that can link to the target. Open one to see which pages mention it, then add the words you really use as variants or choose a shorter phrase.', 'arilinks' ),
			),
		);
		?>
		<?php if ( '' !== $issue ) : ?>
			<div class="arilinks-callout arilinks-callout--info">
				<div>
					<strong><?php echo esc_html( $issues[ $issue ][0] ); ?></strong>
					<span><?php echo esc_html( $issues[ $issue ][1] ); ?></span>
				</div>
				<div class="arilinks-callout__actions"><a class="button" href="<?php echo esc_url( self::url( 'links' ) ); ?>"><?php esc_html_e( 'Show all links', 'arilinks' ); ?></a></div>
			</div>
		<?php endif; ?>
		<?php if ( $paused ) : ?>
			<div class="arilinks-callout">
				<div>
					<strong>
						<?php
						/* translators: %d: number of paused links */
						echo esc_html( sprintf( _n( '%d link is paused and does not appear on your site.', '%d links are paused and do not appear on your site.', $paused, 'arilinks' ), $paused ) );
						?>
					</strong>
					<span><?php esc_html_e( 'Links made with Generate start paused so you can check them first. Edit or delete any you do not want, then activate the rest.', 'arilinks' ); ?></span>
				</div>
				<div class="arilinks-callout__actions">
					<?php if ( 'paused' !== $status ) : ?>
						<a class="button" href="<?php echo esc_url( self::url( 'links', array( 'status' => 'paused' ) ) ); ?>"><?php esc_html_e( 'Review paused links', 'arilinks' ); ?></a>
					<?php endif; ?>
					<?php
					$ready = AriLinks_DB::count_activatable();
					if ( $ready ) :
						/* translators: %d: number of links */
						$ask = sprintf( _n( 'Activate %d paused link?', 'Activate %d paused links?', $ready, 'arilinks' ), $ready );
						if ( $paused > $ready ) {
							/* translators: %d: number of keywords */
							$ask .= ' ' . sprintf( _n( '%d very common keyword stays paused.', '%d very common keywords stay paused.', $paused - $ready, 'arilinks' ), $paused - $ready );
						}
						?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="arilinks_activate_paused">
						<?php wp_nonce_field( 'arilinks_activate_paused' ); ?>
						<button class="button button-primary" data-arilinks-confirm="<?php echo esc_attr( $ask ); ?>"><?php esc_html_e( 'Activate all', 'arilinks' ); ?></button>
					</form>
					<?php endif; ?>
				</div>
			</div>
		<?php endif; ?>
		<div class="arilinks-card">
			<div class="arilinks-bar">
				<form method="get" class="arilinks-search">
					<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
					<input type="hidden" name="tab" value="links">
					<?php if ( '' !== $issue ) : ?>
						<input type="hidden" name="issue" value="<?php echo esc_attr( $issue ); ?>">
					<?php endif; ?>
					<label class="screen-reader-text" for="arilinks-source"><?php esc_html_e( 'Filter by source', 'arilinks' ); ?></label>
					<select name="source" id="arilinks-source">
						<option value=""><?php esc_html_e( 'All sources', 'arilinks' ); ?></option>
						<?php foreach ( $labels as $slug => $label ) : ?>
							<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $source, $slug ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<label class="screen-reader-text" for="arilinks-status"><?php esc_html_e( 'Filter by status', 'arilinks' ); ?></label>
					<select name="status" id="arilinks-status">
						<option value=""><?php esc_html_e( 'Active and paused', 'arilinks' ); ?></option>
						<option value="active" <?php selected( $status, 'active' ); ?>><?php esc_html_e( 'Active', 'arilinks' ); ?></option>
						<option value="paused" <?php selected( $status, 'paused' ); ?>><?php esc_html_e( 'Paused', 'arilinks' ); ?></option>
					</select>
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search keywords or URLs', 'arilinks' ); ?>">
					<button class="button"><?php esc_html_e( 'Filter', 'arilinks' ); ?></button>
				</form>
				<div>
					<a class="button" href="<?php echo esc_url( self::url( 'generate' ) ); ?>"><?php esc_html_e( 'Generate from content', 'arilinks' ); ?></a>
					<a class="button button-primary" href="<?php echo esc_url( self::url( 'add' ) ); ?>"><?php esc_html_e( 'Add link', 'arilinks' ); ?></a>
				</div>
			</div>

			<?php if ( ! $data['rows'] ) : ?>
				<div class="arilinks-empty">
					<?php if ( '' !== $issue ) : ?>
						<p><strong><?php esc_html_e( 'Nothing to fix here.', 'arilinks' ); ?></strong></p>
					<?php elseif ( '' === $search && '' === $source ) : ?>
						<p><strong><?php esc_html_e( 'No links yet.', 'arilinks' ); ?></strong></p>
						<p><?php esc_html_e( 'Add a keyword and a target page, or let AriLinks suggest links from your post titles and SEO focus keywords.', 'arilinks' ); ?></p>
						<p><a class="button button-primary" href="<?php echo esc_url( self::url( 'generate' ) ); ?>"><?php esc_html_e( 'Generate links from my content', 'arilinks' ); ?></a></p>
					<?php else : ?>
						<p><?php esc_html_e( 'Nothing matches your search.', 'arilinks' ); ?></p>
					<?php endif; ?>
				</div>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="arilinks_bulk">
					<?php wp_nonce_field( 'arilinks_bulk' ); ?>
					<div class="arilinks-bulk">
						<label class="screen-reader-text" for="arilinks-bulk"><?php esc_html_e( 'Bulk action', 'arilinks' ); ?></label>
						<select name="bulk" id="arilinks-bulk">
							<option value=""><?php esc_html_e( 'Bulk actions', 'arilinks' ); ?></option>
							<option value="activate"><?php esc_html_e( 'Activate', 'arilinks' ); ?></option>
							<option value="pause"><?php esc_html_e( 'Pause', 'arilinks' ); ?></option>
							<option value="delete"><?php esc_html_e( 'Delete', 'arilinks' ); ?></option>
						</select>
						<button class="button" data-arilinks-confirm-bulk><?php esc_html_e( 'Apply', 'arilinks' ); ?></button>
						<span class="arilinks-muted">
							<?php
							/* translators: %s: number of links */
							echo esc_html( sprintf( _n( '%s link', '%s links', $data['total'], 'arilinks' ), number_format_i18n( $data['total'] ) ) );
							?>
						</span>
					</div>
					<table class="widefat striped arilinks-table">
						<thead>
							<tr>
								<td class="check-column"><input type="checkbox" data-arilinks-all aria-label="<?php esc_attr_e( 'Select all', 'arilinks' ); ?>"></td>
								<th><?php echo self::sort_link( __( 'Keyword', 'arilinks' ), 'keyword', $orderby, $order, $keep ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in sort_link(). ?></th>
								<th><?php esc_html_e( 'Links to', 'arilinks' ); ?></th>
								<th><?php esc_html_e( 'Options', 'arilinks' ); ?></th>
								<th><?php esc_html_e( 'Appears on', 'arilinks' ); ?></th>
								<th><?php echo self::sort_link( __( 'Clicks', 'arilinks' ), 'clicks', $orderby, $order, $keep ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in sort_link(). ?></th>
								<th><?php esc_html_e( 'Status', 'arilinks' ); ?></th>
							</tr>
						</thead>
						<tbody>
						<?php foreach ( $data['rows'] as $r ) : ?>
							<?php
							$variants = array_filter( preg_split( '/\R/u', (string) $r['variants'] ) );
							$del      = wp_nonce_url( admin_url( 'admin-post.php?action=arilinks_delete&id=' . (int) $r['id'] ), 'arilinks_delete_' . (int) $r['id'] );
							?>
							<tr>
								<th scope="row" class="check-column"><input type="checkbox" name="ids[]" value="<?php echo (int) $r['id']; ?>"></th>
								<td>
									<strong><a href="<?php echo esc_url( self::url( 'add', array( 'edit' => (int) $r['id'] ) ) ); ?>"><?php echo esc_html( $r['keyword'] ); ?></a></strong>
									<?php if ( $variants ) : ?>
										<div class="arilinks-muted" title="<?php echo esc_attr( implode( ', ', $variants ) ); ?>">
											<?php
											/* translators: %d: number of variants */
											echo esc_html( sprintf( _n( '+ %d variant', '+ %d variants', count( $variants ), 'arilinks' ), count( $variants ) ) );
											?>
										</div>
									<?php endif; ?>
									<div class="row-actions" style="position:static">
										<a href="<?php echo esc_url( self::url( 'add', array( 'edit' => (int) $r['id'] ) ) ); ?>"><?php esc_html_e( 'Edit', 'arilinks' ); ?></a> |
										<a href="<?php echo esc_url( $del ); ?>" class="submitdelete" data-arilinks-confirm="<?php esc_attr_e( 'Delete this link?', 'arilinks' ); ?>"><?php esc_html_e( 'Delete', 'arilinks' ); ?></a>
									</div>
								</td>
								<td><?php echo self::target_html( $r ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in target_html(). ?></td>
								<td>
									<?php
									$badges = array();
									if ( AriLinks_Settings::is_generic( $r['keyword'] ) ) {
										echo '<span class="arilinks-warn" title="' . esc_attr__( 'A very common word links almost everywhere. A longer, more specific phrase usually works better.', 'arilinks' ) . '">' . esc_html__( 'Very common word', 'arilinks' ) . '</span> ';
									}
									if ( isset( $labels[ $r['source'] ] ) && 'manual' !== $r['source'] ) {
										$badges[] = $labels[ $r['source'] ];
									}
									if ( $r['nofollow'] ) {
										$badges[] = 'nofollow';
									}
									if ( $r['new_tab'] ) {
										$badges[] = __( 'new tab', 'arilinks' );
									}
									if ( $r['case_sensitive'] ) {
										$badges[] = __( 'case', 'arilinks' );
									}
									if ( trim( (string) $r['only_posts'] ) ) {
										$badges[] = __( 'selected pages', 'arilinks' );
									}
									if ( trim( (string) $r['post_types'] ) ) {
										$badges[] = str_replace( ',', ', ', $r['post_types'] );
									}
									/* translators: %d: maximum links per page */
									$badges[] = sprintf( __( 'max %d', 'arilinks' ), (int) $r['max_per_post'] );
									foreach ( $badges as $b ) {
										echo '<span class="arilinks-badge">' . esc_html( $b ) . '</span> ';
									}
									?>
								</td>
								<td>
									<?php
									$where = self::url( 'add', array( 'edit' => (int) $r['id'] ) ) . '#where';
									if ( ! $indexed ) {
										echo '<span class="arilinks-muted">—</span>';
									} elseif ( ! $r['status'] ) {
										echo '<a class="arilinks-muted" href="' . esc_url( $where ) . '">' . esc_html__( 'Paused', 'arilinks' ) . '</a>';
									} elseif ( isset( $hidden[ (int) $r['id'] ] ) ) {
										echo '<a class="arilinks-warn" href="' . esc_url( self::url( 'add', array( 'edit' => $hidden[ (int) $r['id'] ] ) ) ) . '" title="' . esc_attr__( 'An older link uses the same keyword for a page in the same language. Open the older link.', 'arilinks' ) . '">' . esc_html__( 'Hidden by an older link', 'arilinks' ) . '</a>';
									} elseif ( ! isset( $live[ (int) $r['id'] ] ) ) {
										echo '<span class="arilinks-muted">' . esc_html__( 'Waiting for its page', 'arilinks' ) . '</span>';
									} else {
										$pages_n = isset( $used[ (int) $r['id'] ] ) ? $used[ (int) $r['id'] ] : 0;
										if ( ! $pages_n && $fresh ) {
											echo '<a class="arilinks-warn" href="' . esc_url( $where ) . '" title="' . esc_attr__( 'Not found on any page that can link to the target. Open to see why.', 'arilinks' ) . '">' . esc_html__( 'Links nowhere', 'arilinks' ) . '</a>';
											if ( 'unused' === $issue ) {
												self::variant_buttons( $r, 'list' );
											}
										} else {
											/* translators: %d: number of pages */
											echo '<a href="' . esc_url( $where ) . '">' . esc_html( sprintf( _n( '%d page', '%d pages', $pages_n, 'arilinks' ), $pages_n ) ) . '</a>';
										}
									}
									?>
								</td>
								<td><?php echo esc_html( number_format_i18n( (int) $r['clicks'] ) ); ?></td>
								<td><span class="arilinks-status arilinks-status--<?php echo $r['status'] ? 'on' : 'off'; ?>"><?php echo $r['status'] ? esc_html__( 'Active', 'arilinks' ) : esc_html__( 'Paused', 'arilinks' ); ?></span></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</form>
				<?php
				if ( 'unused' === $issue ) {
					self::variant_form( 'list' );
				}
				self::pagination( $page, $pages );
				?>
			<?php endif; ?>
		</div>
		<?php
	}

	// phpcs:enable WordPress.Security.NonceVerification
	private static function pagination( $page, $pages ) {
		if ( $pages < 2 ) {
			return;
		}
		echo '<div class="tablenav"><div class="tablenav-pages">';
		echo wp_kses_post(
			paginate_links(
				array(
					'base'      => add_query_arg( 'paged', '%#%' ),
					'format'    => '',
					'current'   => $page,
					'total'     => $pages,
					'prev_text' => '‹',
					'next_text' => '›',
				)
			)
		);
		echo '</div></div>';
	}

	/* ------------------------------------------------------------------ *
	 * Tab: add / edit
	 * ------------------------------------------------------------------ */

	private static function tab_add() {
		// phpcs:disable WordPress.Security.NonceVerification
		$id   = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
		$pre  = isset( $_GET['target'] ) ? absint( $_GET['target'] ) : 0;
		$prek = isset( $_GET['keyword'] ) ? sanitize_text_field( wp_unslash( $_GET['keyword'] ) ) : '';
		// phpcs:enable
		$rule = $id ? AriLinks_DB::get_rule( $id ) : null;
		if ( $id && ! $rule ) {
			echo '<div class="arilinks-card"><p>' . esc_html__( 'That link no longer exists.', 'arilinks' ) . '</p></div>';
			return;
		}
		$r = wp_parse_args(
			$rule ? $rule : array(),
			array(
				'keyword'        => $prek,
				'variants'       => '',
				'url'            => '',
				'target_post'    => $pre && get_post( $pre ) ? $pre : 0,
				'post_types'     => '',
				'nofollow'       => 0,
				'new_tab'        => 0,
				'case_sensitive' => 0,
				'max_per_post'   => 1,
				'only_posts'     => '',
				'status'         => 1,
			)
		);
		$target      = (int) $r['target_post'];
		$target_post = $target ? get_post( $target ) : null;
		$mode        = ( $target || ( ! $rule && '' === $r['url'] ) ) ? 'post' : 'url';
		$rule_types  = array_filter( explode( ',', (string) $r['post_types'] ) );
		$enabled     = (array) AriLinks_Settings::get( 'post_types' );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="arilinks-card arilinks-narrow">
			<input type="hidden" name="action" value="arilinks_save_rule">
			<input type="hidden" name="rule_id" value="<?php echo (int) $id; ?>">
			<?php wp_nonce_field( 'arilinks_save_rule' ); ?>

			<h2><?php echo $id ? esc_html__( 'Edit link', 'arilinks' ) : esc_html__( 'Add link', 'arilinks' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="al-keyword"><?php esc_html_e( 'Keyword', 'arilinks' ); ?></label></th>
					<td><input id="al-keyword" name="keyword" type="text" class="regular-text" maxlength="191" required value="<?php echo esc_attr( $r['keyword'] ); ?>" data-arilinks-reach-input>
					<p class="description"><?php esc_html_e( 'The word or phrase that becomes a link, for example: running shoes', 'arilinks' ); ?></p>
					<div class="arilinks-reach" data-arilinks-reach data-rule="<?php echo (int) $id; ?>" aria-live="polite" hidden></div></td>
				</tr>
				<tr>
					<th scope="row"><label for="al-variants"><?php esc_html_e( 'Keyword variants', 'arilinks' ); ?></label></th>
					<td><textarea id="al-variants" name="variants" rows="3" class="large-text" data-arilinks-reach-input><?php echo esc_textarea( $r['variants'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Other forms that should link to the same page, one per line: running shoe, jogging shoes', 'arilinks' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Links to', 'arilinks' ); ?></th>
					<td>
						<label class="arilinks-check--inline arilinks-check"><input type="radio" name="target_mode" value="post" <?php checked( $mode, 'post' ); ?> data-arilinks-mode> <?php esc_html_e( 'A page on this site', 'arilinks' ); ?></label>
						<label class="arilinks-check--inline arilinks-check"><input type="radio" name="target_mode" value="url" <?php checked( $mode, 'url' ); ?> data-arilinks-mode> <?php esc_html_e( 'A custom URL', 'arilinks' ); ?></label>

						<div class="arilinks-target" data-arilinks-for="post"<?php echo 'post' === $mode ? '' : ' hidden'; ?>>
							<input type="hidden" name="target_post" value="<?php echo (int) $target; ?>" data-arilinks-target-id>
							<div class="arilinks-picked" data-arilinks-picked<?php echo $target_post ? '' : ' hidden'; ?>>
								<strong data-arilinks-picked-title><?php echo $target_post ? esc_html( get_the_title( $target_post ) ) : ''; ?></strong>
								<span class="arilinks-muted" data-arilinks-picked-url><?php echo $target_post ? esc_html( (string) get_permalink( $target_post ) ) : ''; ?></span>
								<button type="button" class="button-link" data-arilinks-change><?php esc_html_e( 'Change', 'arilinks' ); ?></button>
							</div>
							<div class="arilinks-picker" data-arilinks-picker<?php echo $target_post ? ' hidden' : ''; ?>>
								<input type="search" class="regular-text" placeholder="<?php esc_attr_e( 'Search posts and pages by title…', 'arilinks' ); ?>" autocomplete="off" data-arilinks-search aria-label="<?php esc_attr_e( 'Search for the target page', 'arilinks' ); ?>">
								<ul class="arilinks-results" data-arilinks-results role="listbox"></ul>
							</div>
							<p class="description"><?php esc_html_e( 'Recommended. The link follows the page if its address changes, and pauses itself while the page is a draft, private or in the trash.', 'arilinks' ); ?></p>
						</div>

						<div class="arilinks-target" data-arilinks-for="url"<?php echo 'url' === $mode ? '' : ' hidden'; ?>>
							<input id="al-url" name="url" type="text" class="large-text" placeholder="/category/running-shoes/ or https://…" value="<?php echo esc_attr( $target ? '' : $r['url'] ); ?>" aria-label="<?php esc_attr_e( 'Target URL', 'arilinks' ); ?>">
							<p class="description"><?php esc_html_e( 'For category pages, archives, other sites or affiliate links.', 'arilinks' ); ?></p>
						</div>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="al-max"><?php esc_html_e( 'Links per page', 'arilinks' ); ?></label></th>
					<td><input id="al-max" name="max_per_post" type="number" min="1" max="10" class="small-text" value="<?php echo (int) $r['max_per_post']; ?>">
					<p class="description"><?php esc_html_e( 'How many times this keyword may be linked on one page.', 'arilinks' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Use on', 'arilinks' ); ?></th>
					<td>
						<?php foreach ( AriLinks_Settings::public_types() as $pt ) : ?>
							<?php if ( in_array( $pt->name, $enabled, true ) ) : ?>
								<label class="arilinks-check arilinks-check--inline"><input type="checkbox" name="post_types[]" value="<?php echo esc_attr( $pt->name ); ?>" <?php checked( in_array( $pt->name, $rule_types, true ) ); ?>> <?php echo esc_html( $pt->labels->name ); ?></label>
							<?php endif; ?>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'Leave all unticked to use the link in every content type enabled in Settings.', 'arilinks' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Options', 'arilinks' ); ?></th>
					<td>
						<label class="arilinks-check"><input type="checkbox" name="new_tab" value="1" <?php checked( $r['new_tab'], 1 ); ?>> <?php esc_html_e( 'Open in a new tab', 'arilinks' ); ?></label>
						<label class="arilinks-check"><input type="checkbox" name="nofollow" value="1" <?php checked( $r['nofollow'], 1 ); ?>> <?php esc_html_e( 'Add rel="nofollow"', 'arilinks' ); ?></label>
						<label class="arilinks-check"><input type="checkbox" name="case_sensitive" value="1" <?php checked( $r['case_sensitive'], 1 ); ?> data-arilinks-reach-input> <?php esc_html_e( 'Match upper and lower case exactly', 'arilinks' ); ?></label>
						<input type="hidden" name="status" value="0">
						<label class="arilinks-check"><input type="checkbox" name="status" value="1" <?php checked( $r['status'], 1 ); ?>> <?php esc_html_e( 'Active', 'arilinks' ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="al-only"><?php esc_html_e( 'Only on these pages', 'arilinks' ); ?></label></th>
					<td><?php self::multipick( 'only_posts', 'al-only', (string) $r['only_posts'] ); ?>
					<p class="description"><?php esc_html_e( 'Optional. Search and add the pages where this link may appear. Leave empty to use it everywhere.', 'arilinks' ); ?></p></td>
				</tr>
				<?php
				do_action( 'arilinks_rule_form_fields', $rule );
				if ( ! defined( 'ARILINKS_PRO_VERSION' ) ) :
					?>
					<tr class="arilinks-pro-row">
						<th scope="row"><?php esc_html_e( 'Category conditions', 'arilinks' ); ?> <span class="arilinks-pro-tag">Pro</span></th>
						<td><p class="description"><?php esc_html_e( 'Link only in, or never in, chosen categories and tags. Planned for AriLinks Pro.', 'arilinks' ); ?></p></td>
					</tr>
				<?php endif; ?>
			</table>
			<?php submit_button( $id ? __( 'Update link', 'arilinks' ) : __( 'Save link', 'arilinks' ) ); ?>
		</form>
		<?php
		if ( $rule ) {
			self::where_card( $rule );
		}
	}

	// phpcs:enable WordPress.Security.NonceVerification
	/**
	 * Where a rule's links appear, and which pages mention the keyword.
	 *
	 * @param array $rule Rule row.
	 */
	private static function where_card( array $rule ) {
		$placed = AriLinks_Report::has_index() ? AriLinks_DB::placements_for_rule( (int) $rule['id'] ) : array();
		$placed_ids = array_map( 'intval', wp_list_pluck( $placed, 'post_id' ) );
		$mention = AriLinks_DB::posts_mentioning( AriLinks_Linker::phrases( $rule ), 30 );
		?>
		<div class="arilinks-card arilinks-narrow" id="where">
			<h2><?php esc_html_e( 'Where this link appears', 'arilinks' ); ?></h2>
			<?php if ( ! $rule['status'] ) : ?>
				<p><span class="arilinks-warn"><?php esc_html_e( 'Paused', 'arilinks' ); ?></span> <?php esc_html_e( 'This link is not shown anywhere until you tick Active above and save.', 'arilinks' ); ?></p>
			<?php elseif ( ! AriLinks_Report::has_index() ) : ?>
				<p><?php esc_html_e( 'Run the link report once to see exactly which pages show this link.', 'arilinks' ); ?> <a href="<?php echo esc_url( self::url( 'report' ) ); ?>"><?php esc_html_e( 'Open the link report', 'arilinks' ); ?></a></p>
			<?php elseif ( ! $placed ) : ?>
				<p><?php esc_html_e( 'Not linked on any page at the last scan.', 'arilinks' ); ?> <?php echo AriLinks_Report::is_stale() ? esc_html__( 'Your links changed since then, so run the link report again.', 'arilinks' ) : ''; ?></p>
				<?php self::variant_buttons( $rule, 'edit' ); ?>
				<?php self::variant_form( 'edit' ); ?>
			<?php else : ?>
				<ul class="arilinks-where">
					<?php foreach ( $placed as $p ) : ?>
						<li>
							<a href="<?php echo esc_url( add_query_arg( 'arilinks_highlight', '1', (string) get_permalink( (int) $p['post_id'] ) ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( '' !== $p['post_title'] ? $p['post_title'] : __( '(no title)', 'arilinks' ) ); ?></a>
							<?php if ( (int) $p['hits'] > 1 ) : ?>
								<span class="arilinks-muted">
									<?php
									/* translators: %d: number of times */
									echo esc_html( sprintf( __( '%d times', 'arilinks' ), (int) $p['hits'] ) );
									?>
								</span>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
				<p class="description"><?php esc_html_e( 'Opens the page with automatic links highlighted (visible only to you).', 'arilinks' ); ?></p>
			<?php endif; ?>

			<?php
			$others = array_filter(
				$mention,
				function ( $p ) use ( $placed_ids, $rule ) {
					return ! in_array( (int) $p->ID, $placed_ids, true ) && (int) $p->ID !== (int) $rule['target_post'];
				}
			);
			if ( $others ) :
				?>
				<h3><?php esc_html_e( 'Pages that mention the keyword but are not linked', 'arilinks' ); ?></h3>
				<p class="description"><?php esc_html_e( 'Usually because the page already links to the same target, reached its link limit, the words sit in a heading or excluded block, or it is in another language.', 'arilinks' ); ?></p>
				<ul class="arilinks-where">
					<?php foreach ( $others as $p ) : ?>
						<li><a href="<?php echo esc_url( (string) get_permalink( $p ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( get_the_title( $p ) ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ *
	 * Tab: generate
	 * ------------------------------------------------------------------ */

	private static function tab_generate() {
		// phpcs:disable WordPress.Security.NonceVerification
		$sources = AriLinks_Generator::sources();
		$preview = ! empty( $_GET['preview'] );
		$source  = isset( $_GET['source'] ) && isset( $sources[ sanitize_key( $_GET['source'] ) ] ) ? sanitize_key( $_GET['source'] ) : ( $sources['focus']['available'] ? 'focus' : 'title' );
		$types   = isset( $_GET['types'] ) ? AriLinks_Settings::parse_types( array_map( 'sanitize_key', (array) wp_unslash( $_GET['types'] ) ) ) : array_values( array_intersect( array( 'post', 'page' ), array_keys( AriLinks_Settings::public_types() ) ) );
		$words   = isset( $_GET['words'] ) ? max( 1, min( 12, absint( $_GET['words'] ) ) ) : 4;
		// phpcs:enable
		?>
		<div class="arilinks-card arilinks-narrow">
			<h2><?php esc_html_e( 'Generate links from your content', 'arilinks' ); ?></h2>
			<p><?php esc_html_e( 'AriLinks reads keywords you already have and suggests a link for each page. Nothing is saved until you review the list and confirm.', 'arilinks' ); ?></p>
			<form method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
				<input type="hidden" name="tab" value="generate">
				<input type="hidden" name="preview" value="1">
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Use', 'arilinks' ); ?></th>
						<td>
							<?php foreach ( $sources as $slug => $info ) : ?>
								<label class="arilinks-check"><input type="radio" name="source" value="<?php echo esc_attr( $slug ); ?>" <?php checked( $source, $slug ); ?>> <?php echo esc_html( $info['label'] ); ?>
								<?php if ( ! $info['available'] ) : ?>
									<span class="arilinks-muted"><?php esc_html_e( '(none found on this site)', 'arilinks' ); ?></span>
								<?php endif; ?>
								</label>
							<?php endforeach; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Link to', 'arilinks' ); ?></th>
						<td>
							<?php foreach ( AriLinks_Settings::public_types() as $pt ) : ?>
								<label class="arilinks-check arilinks-check--inline"><input type="checkbox" name="types[]" value="<?php echo esc_attr( $pt->name ); ?>" <?php checked( in_array( $pt->name, $types, true ) ); ?>> <?php echo esc_html( $pt->labels->name ); ?></label>
							<?php endforeach; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="al-words"><?php esc_html_e( 'Longest title', 'arilinks' ); ?></label></th>
						<td><input id="al-words" type="number" min="1" max="12" class="small-text" name="words" value="<?php echo (int) $words; ?>"> <?php esc_html_e( 'words', 'arilinks' ); ?>
						<p class="description"><?php esc_html_e( 'Only for titles. Long titles rarely appear word for word in other posts, so short ones make better keywords.', 'arilinks' ); ?></p></td>
					</tr>
				</table>
				<?php submit_button( __( 'Show suggestions', 'arilinks' ), 'secondary', '', false ); ?>
			</form>
		</div>
		<?php
		if ( ! $preview ) {
			return;
		}
		$list = AriLinks_Generator::suggestions( $source, $types, $words );
		// Most useful first: new keywords that appear on the most pages.
		$rank = array(
			'new'       => 0,
			'generic'   => 1,
			'nowhere'   => 2,
			'targeted'  => 3,
			'exists'    => 4,
			'duplicate' => 5,
		);
		usort(
			$list,
			function ( $a, $b ) use ( $rank ) {
				$x = $rank[ $a['status'] ] - $rank[ $b['status'] ];
				return 0 !== $x ? $x : (int) $b['reach'] - (int) $a['reach'];
			}
		);
		$new  = count(
			array_filter(
				$list,
				function ( $i ) {
					return 'new' === $i['status'];
				}
			)
		);
		$states = array(
			'new'       => __( 'New', 'arilinks' ),
			'nowhere'   => __( 'Not found on other pages', 'arilinks' ),
			'exists'    => __( 'Keyword already used', 'arilinks' ),
			'targeted'  => __( 'Page already has a link', 'arilinks' ),
			'duplicate' => __( 'Same keyword as another page', 'arilinks' ),
			'generic'   => __( 'Very common word: would link almost everywhere', 'arilinks' ),
		);
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="arilinks-card">
			<input type="hidden" name="action" value="arilinks_generate">
			<input type="hidden" name="source" value="<?php echo esc_attr( $source ); ?>">
			<?php wp_nonce_field( 'arilinks_generate' ); ?>
			<h2>
				<?php
				/* translators: 1: suggestions, 2: new ones */
				echo esc_html( sprintf( __( '%1$d suggestions, %2$d new', 'arilinks' ), count( $list ), $new ) );
				?>
			</h2>
			<?php if ( ! $list ) : ?>
				<p class="arilinks-empty"><?php esc_html_e( 'No suggestions. Try another source, more content types or a higher word limit.', 'arilinks' ); ?></p>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'Edit a keyword before saving if it reads oddly. Only ticked rows are created. "Found on" counts the other published pages that mention the keyword, so you can see where each link would appear.', 'arilinks' ); ?></p>
				<?php if ( AriLinks_Reach::corpus_capped() ) : ?>
					<p class="arilinks-muted">
						<?php
						/* translators: %s: number of pages */
						echo esc_html( sprintf( __( 'Counted on your newest %s pages.', 'arilinks' ), number_format_i18n( AriLinks_Reach::CORPUS ) ) );
						?>
					</p>
				<?php endif; ?>
				<table class="widefat striped arilinks-table">
					<thead><tr>
						<td class="check-column"><input type="checkbox" data-arilinks-all aria-label="<?php esc_attr_e( 'Select all', 'arilinks' ); ?>"></td>
						<th><?php esc_html_e( 'Keyword', 'arilinks' ); ?></th>
						<th><?php esc_html_e( 'Links to', 'arilinks' ); ?></th>
						<th class="num"><?php esc_html_e( 'Found on', 'arilinks' ); ?></th>
						<th><?php esc_html_e( 'Status', 'arilinks' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $list as $item ) : ?>
						<?php
						$pid  = (int) $item['post']->ID;
						$isnw = 'new' === $item['status'];
						$can  = $isnw || 'generic' === $item['status'] || 'nowhere' === $item['status'];
						?>
						<tr>
							<th scope="row" class="check-column"><input type="checkbox" name="items[<?php echo $pid; // phpcs:ignore WordPress.Security.EscapeOutput -- int. ?>][on]" value="1" <?php checked( $isnw ); ?> <?php disabled( ! $can ); ?>></th>
							<td><input type="text" class="regular-text" maxlength="191" name="items[<?php echo $pid; // phpcs:ignore WordPress.Security.EscapeOutput -- int. ?>][kw]" value="<?php echo esc_attr( $item['keyword'] ); ?>" <?php disabled( ! $can ); ?> aria-label="<?php esc_attr_e( 'Keyword', 'arilinks' ); ?>"></td>
							<td><a href="<?php echo esc_url( (string) get_permalink( $item['post'] ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( get_the_title( $item['post'] ) ); ?></a></td>
							<td class="num">
								<?php
								if ( null === $item['reach'] ) {
									echo '<span class="arilinks-muted">—</span>';
								} else {
									/* translators: %s: number of pages */
									echo esc_html( sprintf( _n( '%s page', '%s pages', (int) $item['reach'], 'arilinks' ), number_format_i18n( (int) $item['reach'] ) ) );
								}
								?>
							</td>
							<td><span class="<?php echo in_array( $item['status'], array( 'generic', 'nowhere' ), true ) ? 'arilinks-warn' : 'arilinks-badge'; ?><?php echo $isnw ? ' arilinks-badge--new' : ''; ?>"><?php echo esc_html( $states[ $item['status'] ] ); ?></span></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p><label class="arilinks-check"><input type="checkbox" name="paused" value="1" checked> <?php esc_html_e( 'Create them paused, so I can check them before they go live', 'arilinks' ); ?></label></p>
				<?php submit_button( __( 'Create selected links', 'arilinks' ), 'primary', 'submit', false ); ?>
				<?php if ( count( $list ) >= AriLinks_Generator::LIMIT ) : ?>
					<p class="arilinks-muted">
						<?php
						/* translators: %d: limit */
						echo esc_html( sprintf( __( 'Showing the %d newest pages. Run it again after saving to see more.', 'arilinks' ), AriLinks_Generator::LIMIT ) );
						?>
					</p>
				<?php endif; ?>
			<?php endif; ?>
		</form>
		<?php
	}

	/* ------------------------------------------------------------------ *
	 * Tab: link report
	 * ------------------------------------------------------------------ */

	/** Label for a page status that visitors cannot open. */
	// phpcs:enable WordPress.Security.NonceVerification
	private static function status_label( $status ) {
		$labels = array(
			'trash'   => __( 'in the trash', 'arilinks' ),
			'draft'   => __( 'a draft', 'arilinks' ),
			'pending' => __( 'waiting for review', 'arilinks' ),
			'private' => __( 'private', 'arilinks' ),
			'future'  => __( 'scheduled, not published yet', 'arilinks' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/** Links in your content that point to pages visitors cannot open. */
	private static function broken_rows( array $rows ) {
		if ( ! $rows ) {
			echo '<p class="arilinks-empty">' . esc_html__( 'No broken links. Every link in your content that points to one of your pages points to a published page.', 'arilinks' ) . '</p>';
			return;
		}
		?>
		<p class="description"><?php esc_html_e( 'These links are written in your content and point to pages of yours that visitors cannot open. Edit the page to change or remove the link, or publish the page it points to.', 'arilinks' ); ?></p>
		<table class="widefat striped arilinks-table">
			<thead><tr>
				<th><?php esc_html_e( 'On page', 'arilinks' ); ?></th>
				<th><?php esc_html_e( 'Link address', 'arilinks' ); ?></th>
				<th><?php esc_html_e( 'Points to', 'arilinks' ); ?></th>
				<th><?php esc_html_e( 'Fix', 'arilinks' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $rows as $row ) : ?>
				<?php
				$sid    = (int) $row['source_id'];
				$tid    = (int) $row['target_id'];
				$stitle = '' !== $row['source_title'] ? $row['source_title'] : __( '(no title)', 'arilinks' );
				$ttitle = $tid ? get_the_title( $tid ) : '';
				?>
				<tr>
					<td><strong><a href="<?php echo esc_url( (string) get_edit_post_link( $sid ) ); ?>"><?php echo esc_html( $stitle ); ?></a></strong></td>
					<td><code class="arilinks-url"><?php echo esc_html( $row['url'] ); ?></code></td>
					<td>
						<?php echo esc_html( '' !== $ttitle ? $ttitle : __( '(no title)', 'arilinks' ) ); ?>
						<span class="arilinks-badge arilinks-badge--warn"><?php echo esc_html( self::status_label( $row['status'] ) ); ?></span>
					</td>
					<td>
						<a class="button button-small" href="<?php echo esc_url( (string) get_edit_post_link( $sid ) ); ?>"><?php esc_html_e( 'Edit the link', 'arilinks' ); ?></a>
						<?php if ( $tid && 'trash' !== $row['status'] && get_edit_post_link( $tid ) ) : ?>
							<a class="button button-small" href="<?php echo esc_url( (string) get_edit_post_link( $tid ) ); ?>"><?php esc_html_e( 'Open the target page', 'arilinks' ); ?></a>
						<?php elseif ( $tid && 'trash' === $row['status'] ) : ?>
							<a class="button button-small" href="<?php echo esc_url( admin_url( 'edit.php?post_status=trash&post_type=' . get_post_type( $tid ) ) ); ?>"><?php esc_html_e( 'Open the trash', 'arilinks' ); ?></a>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	private static function tab_report() {
		if ( ! AriLinks_Report::has_index() ) {
			self::progress_banner( 'report' );
			?>
			<div class="arilinks-card arilinks-narrow">
				<h2><?php esc_html_e( 'See how your content is linked', 'arilinks' ); ?></h2>
				<p><?php esc_html_e( 'AriLinks reads your published content once and shows, for every page, how many internal links point to it and how many it gives. Pages that nothing links to (orphan pages) are hard for search engines and visitors to find, so they are the best place to start.', 'arilinks' ); ?></p>
				<p class="description"><?php esc_html_e( 'The scan runs in small batches in the background, so it is safe on large sites. Keeping this page open makes it finish sooner.', 'arilinks' ); ?></p>
			</div>
			<?php
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification
		$filter  = isset( $_GET['filter'] ) ? sanitize_key( wp_unslash( $_GET['filter'] ) ) : 'all';
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'inbound';
		$order   = isset( $_GET['order'] ) && 'desc' === $_GET['order'] ? 'desc' : 'asc';
		$page    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$search  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable
		$filters = array(
			'all'     => __( 'All pages', 'arilinks' ),
			'orphans' => __( 'Orphan pages', 'arilinks' ),
			'thin'    => __( '1–2 links in', 'arilinks' ),
			'no_out'  => __( 'No links out', 'arilinks' ),
		);
		$broken_count = AriLinks_DB::count_broken();
		if ( $broken_count || 'broken' === $filter ) {
			/* translators: %s: number of links */
			$filters['broken'] = sprintf( __( 'Broken links (%s)', 'arilinks' ), number_format_i18n( $broken_count ) );
		}
		if ( ! isset( $filters[ $filter ] ) ) {
			$filter = 'all';
		}
		$sum   = AriLinks_DB::report_summary();
		$per   = 30;
		$data  = 'broken' === $filter ? AriLinks_DB::broken_links( $page, $per ) : AriLinks_DB::report( $filter, $orderby, $order, $page, $per, $search );
		$pages = max( 1, (int) ceil( $data['total'] / $per ) );
		$keep  = array(
			'filter' => $filter,
			's'      => $search,
		);
		$sort  = function ( $label, $col ) use ( $orderby, $order, $keep ) {
			$next  = ( $orderby === $col && 'asc' === $order ) ? 'desc' : 'asc';
			$arrow = $orderby === $col ? ( 'asc' === $order ? ' ↑' : ' ↓' ) : '';
			return '<a href="' . esc_url( self::url( 'report', array_merge( $keep, array( 'orderby' => $col, 'order' => $next ) ) ) ) . '">' . esc_html( $label . $arrow ) . '</a>';
		};
		?>
		<?php self::progress_banner( 'report' ); ?>

		<div class="arilinks-cards arilinks-cards--4">
			<div class="arilinks-stat"><span><?php echo esc_html( number_format_i18n( $sum['scanned'] ) ); ?></span><?php esc_html_e( 'Pages scanned', 'arilinks' ); ?></div>
			<a class="arilinks-stat arilinks-stat--warn" href="<?php echo esc_url( self::url( 'report', array( 'filter' => 'orphans' ) ) ); ?>"><span><?php echo esc_html( number_format_i18n( $sum['orphans'] ) ); ?></span><?php esc_html_e( 'Orphan pages', 'arilinks' ); ?></a>
			<a class="arilinks-stat" href="<?php echo esc_url( self::url( 'report', array( 'filter' => 'no_out' ) ) ); ?>"><span><?php echo esc_html( number_format_i18n( $sum['no_out'] ) ); ?></span><?php esc_html_e( 'Pages without links out', 'arilinks' ); ?></a>
			<div class="arilinks-stat"><span><?php echo esc_html( number_format_i18n( $sum['auto'] ) ); ?></span><?php esc_html_e( 'Automatic links placed', 'arilinks' ); ?></div>
		</div>

		<div class="arilinks-card">
			<div class="arilinks-bar">
				<ul class="subsubsub" style="margin:0">
					<?php
					$items = array();
					foreach ( $filters as $slug => $label ) {
						$items[] = '<li><a href="' . esc_url( self::url( 'report', array( 'filter' => $slug, 's' => $search ) ) ) . '"' . ( $slug === $filter ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a></li>';
					}
					echo implode( ' | ', $items ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
					?>
				</ul>
				<?php if ( 'broken' !== $filter ) : ?>
				<form method="get" class="arilinks-search">
					<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
					<input type="hidden" name="tab" value="report">
					<input type="hidden" name="filter" value="<?php echo esc_attr( $filter ); ?>">
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search titles', 'arilinks' ); ?>">
					<button class="button"><?php esc_html_e( 'Search', 'arilinks' ); ?></button>
				</form>
				<?php endif; ?>
			</div>

			<?php if ( 'broken' === $filter ) : ?>
				<?php self::broken_rows( $data['rows'] ); ?>
				<?php self::pagination( $page, $pages ); ?>
			<?php elseif ( ! $data['rows'] ) : ?>
				<p class="arilinks-empty"><?php echo 'orphans' === $filter ? esc_html__( 'No orphan pages. Every scanned page has at least one internal link pointing to it.', 'arilinks' ) : esc_html__( 'Nothing to show here.', 'arilinks' ); ?></p>
			<?php else : ?>
				<table class="widefat striped arilinks-table">
					<thead><tr>
						<th><?php echo $sort( __( 'Page', 'arilinks' ), 'title' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></th>
						<th class="num"><?php echo $sort( __( 'Links in', 'arilinks' ), 'inbound' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></th>
						<th class="num"><?php echo $sort( __( 'Manual out', 'arilinks' ), 'internal_out' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></th>
						<th class="num"><?php echo $sort( __( 'Automatic out', 'arilinks' ), 'auto_out' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></th>
						<th class="num"><?php echo $sort( __( 'External', 'arilinks' ), 'external_out' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></th>
						<th class="num"><?php echo $sort( __( 'Words', 'arilinks' ), 'words' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></th>
						<th><?php esc_html_e( 'Next step', 'arilinks' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $data['rows'] as $row ) : ?>
						<?php
						$pid      = (int) $row['post_id'];
						$type     = get_post_type_object( $row['post_type'] );
						$targeted = AriLinks_DB::rules_for_target( $pid );
						$title    = '' !== $row['post_title'] ? $row['post_title'] : __( '(no title)', 'arilinks' );
						?>
						<tr>
							<td>
								<strong><a href="<?php echo esc_url( (string) get_edit_post_link( $pid ) ); ?>"><?php echo esc_html( $title ); ?></a></strong>
								<span class="arilinks-muted"><?php echo esc_html( $type ? $type->labels->singular_name : $row['post_type'] ); ?></span>
								<div class="row-actions" style="position:static"><a href="<?php echo esc_url( (string) get_permalink( $pid ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View', 'arilinks' ); ?></a></div>
							</td>
							<td class="num"><?php echo 0 === (int) $row['inbound'] ? '<span class="arilinks-flag">0</span>' : esc_html( number_format_i18n( (int) $row['inbound'] ) ); ?></td>
							<td class="num"><?php echo esc_html( number_format_i18n( (int) $row['internal_out'] ) ); ?></td>
							<td class="num"><?php echo esc_html( number_format_i18n( (int) $row['auto_out'] ) ); ?></td>
							<td class="num"><?php echo esc_html( number_format_i18n( (int) $row['external_out'] ) ); ?></td>
							<td class="num"><?php echo esc_html( number_format_i18n( (int) $row['words'] ) ); ?></td>
							<td>
								<?php
								$ideas = 0 === (int) $row['inbound'] ? AriLinks_Ideas::for_page( $pid ) : array();
								if ( $ideas ) :
									?>
									<div class="arilinks-ideas">
										<span class="arilinks-muted"><?php esc_html_e( 'Keyword ideas other pages already use:', 'arilinks' ); ?></span>
										<?php foreach ( $ideas as $idea ) : ?>
											<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="arilinks-idea">
												<input type="hidden" name="action" value="arilinks_quick_add">
												<input type="hidden" name="target" value="<?php echo (int) $pid; ?>">
												<input type="hidden" name="keyword" value="<?php echo esc_attr( $idea['keyword'] ); ?>">
												<?php wp_nonce_field( 'arilinks_quick_add' ); ?>
												<button class="button button-small" title="<?php esc_attr_e( 'Create this link now', 'arilinks' ); ?>">
													<?php
													/* translators: 1: keyword, 2: number of pages */
													echo esc_html( sprintf( _n( '+ "%1$s" · %2$d page', '+ "%1$s" · %2$d pages', $idea['reach'], 'arilinks' ), $idea['keyword'], $idea['reach'] ) );
													?>
												</button>
											</form>
										<?php endforeach; ?>
									</div>
								<?php endif; ?>
								<?php if ( $targeted ) : ?>
									<a href="<?php echo esc_url( self::url( 'add', array( 'edit' => (int) $targeted[0]['id'] ) ) ); ?>">
										<?php
										/* translators: %s: keyword */
										echo esc_html( sprintf( __( 'Keyword: %s', 'arilinks' ), $targeted[0]['keyword'] ) );
										?>
									</a>
								<?php else : ?>
									<a class="button button-small" href="<?php echo esc_url( self::url( 'add', array( 'target' => $pid, 'keyword' => wp_strip_all_tags( $row['post_title'] ) ) ) ); ?>"><?php esc_html_e( 'Add keyword', 'arilinks' ); ?></a>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<?php self::pagination( $page, $pages ); ?>
			<?php endif; ?>
			<p class="arilinks-muted">
				<?php
				if ( $sum['last'] ) {
					/* translators: %s: date and time */
					echo esc_html( sprintf( __( 'Last scan: %s.', 'arilinks' ), get_date_from_gmt( $sum['last'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ) ) . ' ';
				}
				esc_html_e( 'Counts cover links written in the content and automatic links. Menus, sidebars and footers are not counted. Pages are rescanned when you update them.', 'arilinks' );
				?>
			</p>
			<?php if ( ! AriLinks_Report::is_stale() ) : ?>
				<?php self::scan_button( __( 'Scan again', 'arilinks' ), true ); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	// phpcs:enable WordPress.Security.NonceVerification
	private static function scan_button( $label, $secondary = false ) {
		?>
		<span class="arilinks-scan" data-arilinks-scan>
			<button type="button" class="button<?php echo $secondary ? '' : ' button-primary'; ?>" data-arilinks-scan-start><?php echo esc_html( $label ); ?></button>
			<span class="arilinks-progress" hidden><span class="arilinks-progress__bar"><span data-arilinks-scan-bar></span></span> <span class="arilinks-muted" data-arilinks-scan-text aria-live="polite"></span></span>
		</span>
		<?php
	}

	/* ------------------------------------------------------------------ *
	 * Tab: import / export
	 * ------------------------------------------------------------------ */

	private static function tab_import() {
		$export   = wp_nonce_url( admin_url( 'admin-post.php?action=arilinks_export' ), 'arilinks_export' );
		$detected = AriLinks_Importer::detect();
		?>
		<div class="arilinks-card" id="switch">
			<h2><?php esc_html_e( 'Switch from another plugin', 'arilinks' ); ?></h2>
			<?php if ( ! $detected ) : ?>
				<p><?php esc_html_e( 'No links from Internal Links Manager, Internal Link Juicer, Link Manager (DAEXT) or Automatic Internal Links for SEO were found on this site.', 'arilinks' ); ?></p>
				<p class="description"><?php esc_html_e( 'If the old plugin was deleted with its data, its links are gone. If it can still export a CSV file, import that file below.', 'arilinks' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'AriLinks found links saved by these plugins. Moving them copies keywords, targets and options; the old plugin and its data stay as they are.', 'arilinks' ); ?></p>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Plugin', 'arilinks' ); ?></th><th><?php esc_html_e( 'Links found', 'arilinks' ); ?></th><th><?php esc_html_e( 'Status', 'arilinks' ); ?></th><th></th></tr></thead>
					<tbody>
					<?php foreach ( $detected as $slug => $d ) : ?>
						<tr>
							<td><strong><?php echo esc_html( $d['label'] ); ?></strong></td>
							<td><?php echo esc_html( number_format_i18n( $d['count'] ) ); ?></td>
							<td><?php echo $d['active'] ? '<span class="arilinks-warn">' . esc_html__( 'Active', 'arilinks' ) . '</span>' : esc_html__( 'Inactive or deleted, data still present', 'arilinks' ); ?></td>
							<td>
								<?php if ( $d['count'] ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<input type="hidden" name="action" value="arilinks_import_plugin">
										<input type="hidden" name="plugin" value="<?php echo esc_attr( $slug ); ?>">
										<?php wp_nonce_field( 'arilinks_import_plugin' ); ?>
										<button class="button button-primary"><?php echo get_option( 'arilinks_imported_' . $slug ) ? esc_html__( 'Move again', 'arilinks' ) : esc_html__( 'Move to AriLinks', 'arilinks' ); ?></button>
									</form>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description"><?php esc_html_e( 'After moving, deactivate the old plugin so the same words are not linked twice. Keywords AriLinks already has are skipped, so moving again is safe.', 'arilinks' ); ?></p>
			<?php endif; ?>
		</div>
		<div class="arilinks-grid">
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="arilinks-card">
				<input type="hidden" name="action" value="arilinks_import">
				<?php wp_nonce_field( 'arilinks_import' ); ?>
				<h2><?php esc_html_e( 'Import from CSV', 'arilinks' ); ?></h2>
				<p><?php esc_html_e( 'Add hundreds of links at once. The first row should contain column names, for example:', 'arilinks' ); ?></p>
				<pre class="arilinks-code">keyword,variants,url,nofollow,new_tab,case_sensitive,max_per_post,status
running shoes,running shoe|jogging shoes,/category/running-shoes/,0,0,0,1,1</pre>
				<p class="description"><?php esc_html_e( 'Separate variants with a | character. Only keyword and url are required. Files exported from AriLinks also carry target_post and post_types. Up to 5,000 rows and 2 MB per file.', 'arilinks' ); ?></p>
				<p><input type="file" name="csv" accept=".csv,text/csv" required></p>
				<p>
					<label class="arilinks-check"><input type="radio" name="mode" value="skip" checked> <?php esc_html_e( 'Skip keywords that already exist', 'arilinks' ); ?></label>
					<label class="arilinks-check"><input type="radio" name="mode" value="update"> <?php esc_html_e( 'Update keywords that already exist', 'arilinks' ); ?></label>
				</p>
				<?php submit_button( __( 'Import', 'arilinks' ), 'primary', 'submit', false ); ?>
			</form>
			<div class="arilinks-card">
				<h2><?php esc_html_e( 'Export to CSV', 'arilinks' ); ?></h2>
				<p><?php esc_html_e( 'Download all your links as a spreadsheet for backup, bulk editing or moving to another site.', 'arilinks' ); ?></p>
				<p><a class="button button-primary" href="<?php echo esc_url( $export ); ?>"><?php esc_html_e( 'Download CSV', 'arilinks' ); ?></a></p>
			</div>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ *
	 * Tab: click statistics
	 * ------------------------------------------------------------------ */

	private static function tab_stats() {
		$daily = AriLinks_DB::daily_clicks( 30 );
		$top   = AriLinks_DB::top_rules( 20 );
		$max   = max( 1, max( $daily ) );
		$w     = 720;
		$h     = 150;
		$bw    = $w / count( $daily );
		if ( ! AriLinks_Settings::get( 'track_clicks' ) ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Click tracking is switched off in Settings, so no new clicks are counted.', 'arilinks' ) . '</p></div>';
		}
		?>
		<div class="arilinks-cards">
			<div class="arilinks-stat"><span><?php echo esc_html( number_format_i18n( AriLinks_DB::total_clicks() ) ); ?></span><?php esc_html_e( 'Total clicks', 'arilinks' ); ?></div>
			<div class="arilinks-stat"><span><?php echo esc_html( number_format_i18n( array_sum( $daily ) ) ); ?></span><?php esc_html_e( 'Last 30 days', 'arilinks' ); ?></div>
			<div class="arilinks-stat"><span><?php echo esc_html( number_format_i18n( count( AriLinks_DB::active_rules() ) ) ); ?></span><?php esc_html_e( 'Active links', 'arilinks' ); ?></div>
		</div>

		<div class="arilinks-card">
			<h2><?php esc_html_e( 'Clicks per day', 'arilinks' ); ?></h2>
			<svg class="arilinks-chart" viewBox="0 0 <?php echo (int) $w; ?> <?php echo (int) $h + 22; ?>" role="img" aria-label="<?php esc_attr_e( 'Bar chart of clicks per day for the last 30 days', 'arilinks' ); ?>">
				<defs><linearGradient id="alc" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#8B7CF6"/><stop offset="1" stop-color="#1FB6FF"/></linearGradient></defs>
				<?php
				$i = 0;
				foreach ( $daily as $day => $clicks ) {
					$bar = max( 2, round( ( $clicks / $max ) * $h ) );
					printf(
						'<rect x="%1$s" y="%2$s" width="%3$s" height="%4$s" rx="3" fill="url(#alc)" opacity="%5$s"><title>%6$s: %7$s</title></rect>',
						esc_attr( round( $i * $bw + 2, 1 ) ),
						esc_attr( $h - $bar ),
						esc_attr( round( $bw - 4, 1 ) ),
						esc_attr( $bar ),
						$clicks ? '1' : '.25',
						esc_html( $day ),
						esc_html( number_format_i18n( $clicks ) )
					);
					++$i;
				}
				$keys = array_keys( $daily );
				?>
				<text x="0" y="<?php echo (int) $h + 16; ?>" font-size="11" fill="#646970"><?php echo esc_html( reset( $keys ) ); ?></text>
				<text x="<?php echo (int) $w; ?>" y="<?php echo (int) $h + 16; ?>" font-size="11" fill="#646970" text-anchor="end"><?php echo esc_html( end( $keys ) ); ?></text>
			</svg>
		</div>

		<div class="arilinks-card">
			<h2><?php esc_html_e( 'Top performing links', 'arilinks' ); ?></h2>
			<?php if ( ! $top ) : ?>
				<p class="arilinks-empty"><?php esc_html_e( 'No clicks recorded yet. Statistics appear once visitors click your automatic links.', 'arilinks' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Keyword', 'arilinks' ); ?></th><th><?php esc_html_e( 'Links to', 'arilinks' ); ?></th><th><?php esc_html_e( 'Clicks', 'arilinks' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $top as $r ) : ?>
						<tr>
							<td><a href="<?php echo esc_url( self::url( 'add', array( 'edit' => (int) $r['id'] ) ) ); ?>"><?php echo esc_html( $r['keyword'] ); ?></a></td>
							<td><?php echo self::target_html( $r ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in target_html(). ?></td>
							<td><strong><?php echo esc_html( number_format_i18n( (int) $r['clicks'] ) ); ?></strong></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:14px">
					<input type="hidden" name="action" value="arilinks_reset_stats">
					<?php wp_nonce_field( 'arilinks_reset_stats' ); ?>
					<button class="button" data-arilinks-confirm="<?php esc_attr_e( 'Reset all click statistics?', 'arilinks' ); ?>"><?php esc_html_e( 'Reset statistics', 'arilinks' ); ?></button>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ *
	 * Tab: settings
	 * ------------------------------------------------------------------ */

	private static function field( $key, $multi = false ) {
		return esc_attr( AriLinks_Settings::OPTION . '[' . $key . ']' . ( $multi ? '[]' : '' ) );
	}

	private static function tab_settings() {
		$s = AriLinks_Settings::all();
		settings_errors();
		?>
		<div class="arilinks-layout">
			<form method="post" action="options.php" class="arilinks-card">
				<?php settings_fields( 'arilinks_group' ); ?>

				<h2><?php esc_html_e( 'Where links are added', 'arilinks' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Content types', 'arilinks' ); ?></th>
						<td>
							<?php
							foreach ( AriLinks_Settings::public_types() as $pt ) {
								printf(
									'<label class="arilinks-check"><input type="checkbox" name="%s" value="%s"%s> %s</label>',
									self::field( 'post_types', true ), // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in field().
									esc_attr( $pt->name ),
									checked( in_array( $pt->name, (array) $s['post_types'], true ), true, false ),
									esc_html( $pt->labels->name )
								);
							}
							?>
							<p class="description"><?php esc_html_e( 'Automatic links are added to these, and the link report covers them.', 'arilinks' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="al-maxl"><?php esc_html_e( 'Maximum links per page', 'arilinks' ); ?></label></th>
						<td><input id="al-maxl" type="number" min="1" max="100" class="small-text" name="<?php echo self::field( 'max_links' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="<?php echo esc_attr( $s['max_links'] ); ?>">
						<p class="description"><?php esc_html_e( 'Automatic links in total on a single page. About 10 is a good balance.', 'arilinks' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Smart rules', 'arilinks' ); ?></th>
						<td>
							<label class="arilinks-check"><input type="checkbox" name="<?php echo self::field( 'unique_urls' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="1" <?php checked( $s['unique_urls'], 1 ); ?>> <?php esc_html_e( 'Link to each target page only once per page', 'arilinks' ); ?></label>
							<label class="arilinks-check"><input type="checkbox" name="<?php echo self::field( 'vary_anchors' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="1" <?php checked( $s['vary_anchors'], 1 ); ?>> <?php esc_html_e( 'Vary the anchor text: when a page mentions several variants of a keyword, different pages link different variants', 'arilinks' ); ?></label>
							<label class="arilinks-check"><input type="checkbox" name="<?php echo self::field( 'skip_self' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="1" <?php checked( $s['skip_self'], 1 ); ?>> <?php esc_html_e( 'Never link a page to itself', 'arilinks' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="al-ign"><?php esc_html_e( 'Pages to ignore', 'arilinks' ); ?></label></th>
						<td><?php self::multipick( self::field( 'ignore_ids' ), 'al-ign', (string) $s['ignore_ids'] ); ?>
						<p class="description"><?php esc_html_e( 'Pages that never get automatic links. Search and add them here, or switch linking off in the editor of each page.', 'arilinks' ); ?></p></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Fine-tuning', 'arilinks' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Never link inside', 'arilinks' ); ?></th>
						<td>
							<?php
							foreach ( AriLinks_Settings::optional_tags() as $tag => $label ) {
								printf(
									'<label class="arilinks-check arilinks-check--inline"><input type="checkbox" name="%s" value="%s"%s> %s</label>',
									self::field( 'exclude_tags', true ), // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in field().
									esc_attr( $tag ),
									checked( in_array( $tag, (array) $s['exclude_tags'], true ), true, false ),
									esc_html( $label )
								);
							}
							?>
							<p class="description"><?php esc_html_e( 'Existing links, buttons, navigation, scripts and form fields are always protected.', 'arilinks' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="al-xcls"><?php esc_html_e( 'Skip CSS classes', 'arilinks' ); ?></label></th>
						<td><input id="al-xcls" type="text" class="regular-text" name="<?php echo self::field( 'exclude_classes' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="<?php echo esc_attr( $s['exclude_classes'] ); ?>" placeholder="no-arilinks wp-block-button">
						<p class="description"><?php esc_html_e( 'Elements with any of these classes are never linked, including everything inside them. Separate with spaces. In the block editor, add the class under Advanced → Additional CSS class(es).', 'arilinks' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="al-bl"><?php esc_html_e( 'Blacklist', 'arilinks' ); ?></label></th>
						<td><textarea id="al-bl" rows="4" class="large-text" name="<?php echo self::field( 'blacklist' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>"><?php echo esc_textarea( $s['blacklist'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Words and phrases that must never be linked, one per line. A blacklisted phrase also stops shorter keywords from linking inside it.', 'arilinks' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="al-cls"><?php esc_html_e( 'CSS class', 'arilinks' ); ?></label></th>
						<td><input id="al-cls" type="text" class="regular-text" name="<?php echo self::field( 'link_class' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="<?php echo esc_attr( $s['link_class'] ); ?>">
						<p class="description"><?php esc_html_e( 'Added to every automatic link so you can style them. Leave empty for none.', 'arilinks' ); ?></p></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Editor and admin', 'arilinks' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Editor box', 'arilinks' ); ?></th>
						<td><label class="arilinks-check"><input type="checkbox" name="<?php echo self::field( 'editor_keywords' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="1" <?php checked( $s['editor_keywords'], 1 ); ?>> <?php esc_html_e( 'Let editors and administrators set the keywords that link to a page while editing it', 'arilinks' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Post list', 'arilinks' ); ?></th>
						<td><label class="arilinks-check"><input type="checkbox" name="<?php echo self::field( 'list_column' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="1" <?php checked( $s['list_column'], 1 ); ?>> <?php esc_html_e( 'Show a Links column with links in and out (after the first scan)', 'arilinks' ); ?></label></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Statistics and data', 'arilinks' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Click tracking', 'arilinks' ); ?></th>
						<td><label class="arilinks-check"><input type="checkbox" name="<?php echo self::field( 'track_clicks' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="1" <?php checked( $s['track_clicks'], 1 ); ?>> <?php esc_html_e( 'Count clicks on automatic links', 'arilinks' ); ?></label>
						<p class="description"><?php esc_html_e( 'Only daily totals per link are stored. No cookies, no visitor profiles and no IP addresses. Known bots are ignored.', 'arilinks' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Uninstall', 'arilinks' ); ?></th>
						<td><label class="arilinks-check"><input type="checkbox" name="<?php echo self::field( 'delete_data' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>" value="1" <?php checked( $s['delete_data'], 1 ); ?>> <?php esc_html_e( 'Delete all links, statistics and the link report when the plugin is deleted', 'arilinks' ); ?></label></td>
					</tr>
				</table>
				<?php submit_button( __( 'Save changes', 'arilinks' ) ); ?>
			</form>

			<aside>
				<?php if ( defined( 'ARILINKS_PRO_VERSION' ) ) : ?>
					<div class="arilinks-card">
						<h2><?php esc_html_e( 'AriLinks Pro is active', 'arilinks' ); ?></h2>
						<p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=arilinks-pro' ) ); ?>"><?php esc_html_e( 'Open Pro settings', 'arilinks' ); ?></a></p>
					</div>
				<?php else : ?>
					<div class="arilinks-card arilinks-pro">
						<span class="arilinks-pro-tag"><?php esc_html_e( 'Coming soon', 'arilinks' ); ?></span>
						<h2><?php esc_html_e( 'AriLinks Pro', 'arilinks' ); ?></h2>
						<ul>
							<li><?php esc_html_e( 'Category and tag conditions per link', 'arilinks' ); ?></li>
							<li><?php esc_html_e( 'Silo mode: link only within the same category', 'arilinks' ); ?></li>
							<li><?php esc_html_e( 'WooCommerce, ACF and page builder content', 'arilinks' ); ?></li>
							<li><?php esc_html_e( 'Cached output for very large sites', 'arilinks' ); ?></li>
							<li><?php esc_html_e( 'Priority email support', 'arilinks' ); ?></li>
						</ul>
						<a class="button button-primary" href="https://www.arihub.com/arilinks/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Learn more', 'arilinks' ); ?></a>
					</div>
				<?php endif; ?>
				<div class="arilinks-card">
					<h2><?php esc_html_e( 'Tips', 'arilinks' ); ?></h2>
					<p><?php esc_html_e( 'Start with the link report: give every orphan page a keyword, then check again after a week.', 'arilinks' ); ?></p>
					<p><?php esc_html_e( 'Wrap a passage in [arilinks_skip]…[/arilinks_skip] to keep it free of automatic links.', 'arilinks' ); ?></p>
				</div>
			</aside>
		</div>
		<?php
	}
}
