<?php
/**
 * Meta box, save handling, uniqueness validation, admin notices.
 *
 * @package MM_Plugin_Sticky_Contact
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sticky contact post meta.
 */
final class MM_Plg_Sticky_Contact_Meta {

	public const META_PHONE    = 'mm_plg_phone';
	public const META_PAGE_IDS = 'mm_plg_page_ids';
	public const META_ACTIVE   = 'mm_plg_active';
	public const META_POSITION = 'mm_plg_position';
	public const META_BUTTON   = 'mm_plg_button_text';
	public const META_STICKY_ENABLED           = 'mm_plg_sticky_enabled';
	public const META_AUTO_SCROLL_HIDE_ENABLED = 'mm_plg_auto_scroll_hide_enabled';
	public const META_CLOSE_BUTTON_ENABLED     = 'mm_plg_close_button_enabled';
	public const META_MOBILE_MODE              = 'mm_plg_mobile_mode';
	public const META_OFFSET_X                = 'mm_plg_offset_x';
	public const META_OFFSET_Y                = 'mm_plg_offset_y';
	public const META_BORDER_RADIUS           = 'mm_plg_border_radius';

	private const NONCE_ACTION = 'mm_plg_sticky_contact_save';
	private const NONCE_NAME   = 'mm_plg_meta_nonce';

	public static function init(): void {
		add_action( 'add_meta_boxes', array( self::class, 'register_meta_box' ) );
		add_action( 'save_post_' . MM_Plg_Sticky_Contact_CPT::POST_TYPE, array( self::class, 'save' ), 10, 2 );
		add_action( 'admin_notices', array( self::class, 'maybe_show_notices' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_admin_assets' ) );
	}

	public static function enqueue_admin_assets( string $hook_suffix ): void {
		if ( 'post.php' !== $hook_suffix && 'post-new.php' !== $hook_suffix ) {
			return;
		}
		if ( ! function_exists( 'get_current_screen' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || MM_Plg_Sticky_Contact_CPT::POST_TYPE !== $screen->post_type ) {
			return;
		}

		wp_enqueue_style(
			'mm-plg-sticky-contact-admin',
			MM_PLG_STICKY_CONTACT_URL . 'assets/css/mm-plg-sticky-contact-admin.css',
			array(),
			MM_PLG_STICKY_CONTACT_VERSION
		);

		wp_enqueue_script(
			'mm-plg-sticky-contact-admin',
			MM_PLG_STICKY_CONTACT_URL . 'assets/js/mm-plg-sticky-contact-admin.js',
			array(),
			MM_PLG_STICKY_CONTACT_VERSION,
			true
		);
	}

	public static function register_meta_box(): void {
		add_meta_box(
			'mm_plg_sticky_contact_details',
			__( 'Sticky contact details', 'mm-plg-sticky-contact' ),
			array( self::class, 'render_meta_box' ),
			MM_Plg_Sticky_Contact_CPT::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Active sticky contact assigned to a published page (at most one expected).
	 *
	 * @param int $page_id Page ID.
	 * @return array{id:int, phone:string, button_text:string, position:string, sticky_enabled:string, auto_scroll_hide_enabled:string, close_button_enabled:string, mobile_mode:string, offset_x:string, offset_y:string, border_radius:string}|null
	 */
	public static function get_active_assignment_for_page( int $page_id ): ?array {
		$page_id = absint( $page_id );
		if ( ! $page_id ) {
			return null;
		}

		$page = get_post( $page_id );
		if ( ! $page || 'page' !== $page->post_type || 'publish' !== $page->post_status ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Required targeted assignment lookup by page.
		$candidates = get_posts(
			array(
				'post_type'              => MM_Plg_Sticky_Contact_CPT::POST_TYPE,
				'post_status'            => 'publish',
				'posts_per_page'         => -1,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
				'meta_key'               => self::META_PAGE_IDS,
				'meta_value'             => 'i:' . $page_id . ';',
				'meta_compare'           => 'LIKE',
			)
		);

		// Fallback for legacy serialized string storage.
		if ( empty( $candidates ) ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Required fallback for legacy assignment serialization.
			$candidates = get_posts(
				array(
					'post_type'              => MM_Plg_Sticky_Contact_CPT::POST_TYPE,
					'post_status'            => 'publish',
					'posts_per_page'         => -1,
					'orderby'                => 'ID',
					'order'                  => 'ASC',
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => true,
					'update_post_term_cache' => false,
					'meta_key'               => self::META_PAGE_IDS,
					'meta_value'             => '"' . $page_id . '"',
					'meta_compare'           => 'LIKE',
				)
			);
		}

		$contact_id = 0;
		foreach ( $candidates as $candidate_id ) {
			$candidate_id = (int) $candidate_id;
			if ( ! self::is_sticky_post_active( $candidate_id ) ) {
				continue;
			}

			$phone_test = get_post_meta( $candidate_id, self::META_PHONE, true );
			$phone_test = is_string( $phone_test ) ? trim( $phone_test ) : '';
			if ( '' === $phone_test ) {
				continue;
			}

			$contact_id = $candidate_id;
			break;
		}
		if ( ! $contact_id ) {
			return null;
		}

		$phone = get_post_meta( $contact_id, self::META_PHONE, true );
		$phone = is_string( $phone ) ? trim( $phone ) : '';
		if ( '' === $phone ) {
			return null;
		}

		$button = get_post_meta( $contact_id, self::META_BUTTON, true );
		$button = is_string( $button ) ? trim( $button ) : '';

		$position = get_post_meta( $contact_id, self::META_POSITION, true );
		$position = in_array( (string) $position, array( 'left', 'right' ), true ) ? (string) $position : 'right';

		$sticky_enabled = get_post_meta( $contact_id, self::META_STICKY_ENABLED, true );
		$sticky_enabled = ( '' === (string) $sticky_enabled || '0' !== (string) $sticky_enabled ) ? '1' : '0';

		$auto_hide = get_post_meta( $contact_id, self::META_AUTO_SCROLL_HIDE_ENABLED, true );
		$auto_hide = ( '' === (string) $auto_hide || '0' !== (string) $auto_hide ) ? '1' : '0';

		$close_enabled = get_post_meta( $contact_id, self::META_CLOSE_BUTTON_ENABLED, true );
		$close_enabled = ( '' === (string) $close_enabled || '0' !== (string) $close_enabled ) ? '1' : '0';

		$mobile_mode = get_post_meta( $contact_id, self::META_MOBILE_MODE, true );
		$mobile_mode = ( 'icon_only' === (string) $mobile_mode ) ? 'icon_only' : 'full';

		$offset_x = get_post_meta( $contact_id, self::META_OFFSET_X, true );
		$offset_x = is_string( $offset_x ) ? trim( $offset_x ) : '';
		if ( '' === $offset_x ) {
			$offset_x = '24px';
		} elseif ( is_numeric( $offset_x ) ) {
			$offset_x = (string) ( (int) $offset_x ) . 'px';
		} elseif ( ! preg_match( '/^-?\d+(?:\.\d+)?(?:px|%)$/', $offset_x ) ) {
			$offset_x = '24px';
		}

		$offset_y = get_post_meta( $contact_id, self::META_OFFSET_Y, true );
		$offset_y = is_string( $offset_y ) ? trim( $offset_y ) : '';
		if ( '' === $offset_y ) {
			$offset_y = '0px';
		} elseif ( is_numeric( $offset_y ) ) {
			$offset_y = (string) ( (int) $offset_y ) . 'px';
		} elseif ( ! preg_match( '/^-?\d+(?:\.\d+)?(?:px|%)$/', $offset_y ) ) {
			$offset_y = '0px';
		}

		$border_radius = get_post_meta( $contact_id, self::META_BORDER_RADIUS, true );
		$border_radius = is_string( $border_radius ) ? trim( $border_radius ) : '';
		if ( '' === $border_radius ) {
			$border_radius = '20px';
		} elseif ( is_numeric( $border_radius ) ) {
			$border_radius = (string) ( (int) $border_radius ) . 'px';
		} else {
			$tokens = preg_split( '/\s+/', $border_radius );
			$tokens = is_array( $tokens ) ? array_values( array_filter( array_map( 'trim', $tokens ) ) ) : array();
			$valid  = true;
			foreach ( $tokens as $t ) {
				if ( ! preg_match( '/^\d+(?:\.\d+)?(?:px|%)$/', $t ) ) {
					$valid = false;
					break;
				}
			}
			if ( ! $valid || empty( $tokens ) ) {
				$border_radius = '20px';
			} elseif ( 1 === count( $tokens ) ) {
				$border_radius = $tokens[0] . ' ' . $tokens[0] . ' ' . $tokens[0] . ' ' . $tokens[0];
			} elseif ( 2 === count( $tokens ) ) {
				$border_radius = $tokens[0] . ' ' . $tokens[1] . ' ' . $tokens[0] . ' ' . $tokens[1];
			} elseif ( 3 === count( $tokens ) ) {
				$border_radius = $tokens[0] . ' ' . $tokens[1] . ' ' . $tokens[2] . ' ' . $tokens[1];
			} else {
				$border_radius = $tokens[0] . ' ' . $tokens[1] . ' ' . $tokens[2] . ' ' . $tokens[3];
			}
		}

		return array(
			'id'          => $contact_id,
			'phone'       => $phone,
			'button_text' => $button,
			'position'    => $position,
			'sticky_enabled'           => $sticky_enabled,
			'auto_scroll_hide_enabled' => $auto_hide,
			'close_button_enabled'     => $close_enabled,
			'mobile_mode'              => $mobile_mode,
			'offset_x'                 => $offset_x,
			'offset_y'                 => $offset_y,
			'border_radius'            => $border_radius,
		);
	}

	/**
	 * @param int $post_id Sticky contact post ID.
	 */
	private static function is_sticky_post_active( int $post_id ): bool {
		$active = get_post_meta( $post_id, self::META_ACTIVE, true );
		if ( '0' === (string) $active ) {
			return false;
		}

		return true;
	}

	/**
	 * @return int[]
	 */
	public static function get_page_ids_assigned_excluding_post( int $exclude_post_id ): array {
		$post_ids = get_posts(
			array(
				'post_type'              => MM_Plg_Sticky_Contact_CPT::POST_TYPE,
				'post_status'            => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$taken = array();
		foreach ( $post_ids as $pid ) {
			$pid = (int) $pid;
			if ( $pid === $exclude_post_id ) {
				continue;
			}
			$pages = get_post_meta( $pid, self::META_PAGE_IDS, true );
			if ( is_array( $pages ) ) {
				foreach ( $pages as $page_id ) {
					$taken[] = absint( $page_id );
				}
			}
		}

		return array_values( array_unique( array_filter( $taken ) ) );
	}

	/**
	 * @param int[] $page_ids Candidate page IDs.
	 * @return array<int, int> Page ID => owning sticky contact post ID.
	 */
	public static function find_page_conflicts( int $current_post_id, array $page_ids ): array {
		$page_ids = array_filter( array_map( 'absint', $page_ids ) );
		if ( empty( $page_ids ) ) {
			return array();
		}

		$others = get_posts(
			array(
				'post_type'              => MM_Plg_Sticky_Contact_CPT::POST_TYPE,
				'post_status'            => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$assigned_map = array();
		foreach ( $others as $pid ) {
			$pid   = (int) $pid;
			if ( $pid === $current_post_id ) {
				continue;
			}
			$pages = get_post_meta( $pid, self::META_PAGE_IDS, true );
			if ( is_array( $pages ) ) {
				foreach ( $pages as $p ) {
					$p = absint( $p );
					if ( $p ) {
						$assigned_map[ $p ] = $pid;
					}
				}
			}
		}

		$conflicts = array();
		foreach ( $page_ids as $pid ) {
			if ( isset( $assigned_map[ $pid ] ) ) {
				$conflicts[ $pid ] = $assigned_map[ $pid ];
			}
		}

		return $conflicts;
	}

	/**
	 * @param int[] $page_ids
	 * @return int[]
	 */
	private static function filter_published_page_ids( array $page_ids ): array {
		$out = array();
		foreach ( array_unique( array_filter( array_map( 'absint', $page_ids ) ) ) as $id ) {
			$post = get_post( $id );
			if ( $post && 'page' === $post->post_type && 'publish' === $post->post_status ) {
				$out[] = $id;
			}
		}

		return $out;
	}

	public static function render_meta_box( WP_Post $post ): void {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );

		$phone    = get_post_meta( $post->ID, self::META_PHONE, true );
		$page_ids = get_post_meta( $post->ID, self::META_PAGE_IDS, true );
		$active   = get_post_meta( $post->ID, self::META_ACTIVE, true );
		$position = get_post_meta( $post->ID, self::META_POSITION, true );
		$button   = get_post_meta( $post->ID, self::META_BUTTON, true );
		$sticky_enabled = get_post_meta( $post->ID, self::META_STICKY_ENABLED, true );
		$auto_scroll_hide_enabled = get_post_meta( $post->ID, self::META_AUTO_SCROLL_HIDE_ENABLED, true );
		$close_button_enabled = get_post_meta( $post->ID, self::META_CLOSE_BUTTON_ENABLED, true );
		$mobile_mode = get_post_meta( $post->ID, self::META_MOBILE_MODE, true );
		$offset_x = get_post_meta( $post->ID, self::META_OFFSET_X, true );
		$offset_y = get_post_meta( $post->ID, self::META_OFFSET_Y, true );

		if ( ! is_array( $page_ids ) ) {
			$page_ids = array();
		}
		$page_ids = array_map( 'absint', $page_ids );

		$reserved_elsewhere = self::get_page_ids_assigned_excluding_post( (int) $post->ID );

		$pages = get_pages(
			array(
				'sort_column' => 'post_title',
				'sort_order'  => 'ASC',
				'post_status' => 'publish',
			)
		);

		$active_checked = ( '1' === (string) $active ) || ( 'yes' === (string) $active );
		if ( '' === (string) $active && 'auto-draft' !== $post->post_status ) {
			$active_checked = true;
		}
		$sticky_checked = '0' !== (string) $sticky_enabled;
		if ( '' === (string) $sticky_enabled && 'auto-draft' !== $post->post_status ) {
			$sticky_checked = true;
		}
		$auto_hide_checked = '0' !== (string) $auto_scroll_hide_enabled;
		if ( '' === (string) $auto_scroll_hide_enabled && 'auto-draft' !== $post->post_status ) {
			$auto_hide_checked = true;
		}
		$close_checked = '0' !== (string) $close_button_enabled;
		if ( '' === (string) $close_button_enabled && 'auto-draft' !== $post->post_status ) {
			$close_checked = true;
		}

		$position = in_array( (string) $position, array( 'left', 'right' ), true ) ? (string) $position : 'right';
		$mobile_mode = ( 'icon_only' === (string) $mobile_mode ) ? 'icon_only' : 'full';
		$offset_x_str = is_string( $offset_x ) ? trim( $offset_x ) : '';
		if ( '' === $offset_x_str ) {
			$offset_x_str = '24px';
		} elseif ( is_numeric( $offset_x_str ) ) {
			$offset_x_str = (string) ( (int) $offset_x_str ) . 'px';
		} elseif ( ! preg_match( '/^-?\d+(?:\.\d+)?(?:px|%)$/', $offset_x_str ) ) {
			$offset_x_str = '24px';
		}
		$offset_y_str = is_string( $offset_y ) ? trim( $offset_y ) : '';
		if ( '' === $offset_y_str ) {
			$offset_y_str = '0px';
		} elseif ( is_numeric( $offset_y_str ) ) {
			$offset_y_str = (string) ( (int) $offset_y_str ) . 'px';
		} elseif ( ! preg_match( '/^-?\d+(?:\.\d+)?(?:px|%)$/', $offset_y_str ) ) {
			$offset_y_str = '0px';
		}

		$offset_x_value = $offset_x_str;
		$offset_y_value = $offset_y_str;

		$border_radius = get_post_meta( $post->ID, self::META_BORDER_RADIUS, true );
		$border_radius_str = is_string( $border_radius ) ? trim( $border_radius ) : '';
		if ( '' === $border_radius_str ) {
			$border_radius_str = '20px';
		} elseif ( is_numeric( $border_radius_str ) ) {
			$border_radius_str = (string) ( (int) $border_radius_str ) . 'px';
		} else {
			$tokens = preg_split( '/\s+/', $border_radius_str );
			$tokens = is_array( $tokens ) ? array_values( array_filter( array_map( 'trim', $tokens ) ) ) : array();
			$valid  = true;
			foreach ( $tokens as $t ) {
				if ( ! preg_match( '/^\d+(?:\.\d+)?(?:px|%)$/', $t ) ) {
					$valid = false;
					break;
				}
			}
			if ( ! $valid || empty( $tokens ) ) {
				$border_radius_str = '20px';
			} elseif ( 1 === count( $tokens ) ) {
				$border_radius_str = $tokens[0] . ' ' . $tokens[0] . ' ' . $tokens[0] . ' ' . $tokens[0];
			} elseif ( 2 === count( $tokens ) ) {
				$border_radius_str = $tokens[0] . ' ' . $tokens[1] . ' ' . $tokens[0] . ' ' . $tokens[1];
			} elseif ( 3 === count( $tokens ) ) {
				$border_radius_str = $tokens[0] . ' ' . $tokens[1] . ' ' . $tokens[2] . ' ' . $tokens[1];
			} else {
				$border_radius_str = $tokens[0] . ' ' . $tokens[1] . ' ' . $tokens[2] . ' ' . $tokens[3];
			}
		}
		$border_tokens = preg_split( '/\s+/', $border_radius_str );
		$border_tokens = is_array( $border_tokens ) ? array_values( array_filter( array_map( 'trim', $border_tokens ) ) ) : array( '20px', '20px', '20px', '20px' );
		while ( count( $border_tokens ) < 4 ) {
			$border_tokens[] = $border_tokens[0] ?? '20px';
		}
		$br_tl = $border_tokens[0];
		$br_tr = $border_tokens[1];
		$br_br = $border_tokens[2];
		$br_bl = $border_tokens[3];

		$br_tl_value = $br_tl;
		$br_tr_value = $br_tr;
		$br_br_value = $br_br;
		$br_bl_value = $br_bl;

		echo '<div class="mm-plg-sc-admin">';

		echo '<div class="mm-plg-sc-card mm-plg-sc-card--summary">';
		echo '<div class="mm-plg-sc-card__title">' . esc_html__( 'Summary', 'mm-plg-sticky-contact' ) . '</div>';
		echo '<div class="mm-plg-sc-summary">';
		echo '<div class="mm-plg-sc-summary__item"><span class="mm-plg-sc-summary__label">' . esc_html__( 'Active', 'mm-plg-sticky-contact' ) . '</span><span class="mm-plg-sc-summary__value">' . esc_html( $active_checked ? __( 'Yes', 'mm-plg-sticky-contact' ) : __( 'No', 'mm-plg-sticky-contact' ) ) . '</span></div>';
		echo '<div class="mm-plg-sc-summary__item"><span class="mm-plg-sc-summary__label">' . esc_html__( 'Sticky enabled', 'mm-plg-sticky-contact' ) . '</span><span class="mm-plg-sc-summary__value">' . esc_html( $sticky_checked ? __( 'Yes', 'mm-plg-sticky-contact' ) : __( 'No', 'mm-plg-sticky-contact' ) ) . '</span></div>';
		echo '<div class="mm-plg-sc-summary__item"><span class="mm-plg-sc-summary__label">' . esc_html__( 'Assigned pages', 'mm-plg-sticky-contact' ) . '</span><span class="mm-plg-sc-summary__value">' . esc_html( (string) count( array_filter( $page_ids ) ) ) . '</span></div>';
		echo '<div class="mm-plg-sc-summary__item"><span class="mm-plg-sc-summary__label">' . esc_html__( 'Position', 'mm-plg-sticky-contact' ) . '</span><span class="mm-plg-sc-summary__value">' . esc_html( $position ) . '</span></div>';
		echo '<div class="mm-plg-sc-summary__item"><span class="mm-plg-sc-summary__label">' . esc_html__( 'Mobile mode', 'mm-plg-sticky-contact' ) . '</span><span class="mm-plg-sc-summary__value">' . esc_html( $mobile_mode ) . '</span></div>';
		echo '</div>';
		echo '</div>';

		echo '<div class="mm-plg-sc-card">';
		echo '<div class="mm-plg-sc-card__title">' . esc_html__( 'Content', 'mm-plg-sticky-contact' ) . '</div>';
		echo '<div class="mm-plg-sc-grid">';
		echo '<div class="mm-plg-sc-field">';
		echo '<label class="mm-plg-sc-label" for="mm_plg_phone">' . esc_html__( 'Phone Number', 'mm-plg-sticky-contact' ) . '</label>';
		echo '<input type="text" id="mm_plg_phone" name="mm_plg_phone" class="widefat mm-plg-sc-input" value="' . esc_attr( (string) $phone ) . '" required />';
		echo '<div class="mm-plg-sc-desc">' . esc_html__( 'Number used for the click-to-call button.', 'mm-plg-sticky-contact' ) . '</div>';
		echo '</div>';
		echo '<div class="mm-plg-sc-field">';
		echo '<label class="mm-plg-sc-label" for="mm_plg_button_text">' . esc_html__( 'Button Text (optional)', 'mm-plg-sticky-contact' ) . '</label>';
		echo '<input type="text" id="mm_plg_button_text" name="mm_plg_button_text" class="widefat mm-plg-sc-input" value="' . esc_attr( (string) $button ) . '" />';
		echo '<div class="mm-plg-sc-desc">' . esc_html__( 'Visible label shown on the sticky contact button.', 'mm-plg-sticky-contact' ) . '</div>';
		echo '</div>';
		echo '</div>';
		echo '</div>';

		// Behavior.
		echo '<div class="mm-plg-sc-card">';
		echo '<div class="mm-plg-sc-card__title">' . esc_html__( 'Behavior', 'mm-plg-sticky-contact' ) . '</div>';

		echo '<div class="mm-plg-sc-checklist">';
		echo '<label class="mm-plg-sc-check mm-plg-sc-check--toggle"><input type="checkbox" id="mm_plg_active" name="mm_plg_active" value="1" ' . checked( $active_checked, true, false ) . ' /> <span class="mm-plg-sc-toggle" aria-hidden="true"></span> <span class="mm-plg-sc-check__text">' . esc_html__( 'Active', 'mm-plg-sticky-contact' ) . '</span></label>';
		echo '<div class="mm-plg-sc-desc mm-plg-sc-desc--inline">' . esc_html__( 'Enable or disable this Sticky Contact entry.', 'mm-plg-sticky-contact' ) . '</div>';
		echo '<label class="mm-plg-sc-check mm-plg-sc-check--toggle"><input type="checkbox" id="mm_plg_sticky_enabled" name="mm_plg_sticky_enabled" value="1" ' . checked( $sticky_checked, true, false ) . ' /> <span class="mm-plg-sc-toggle" aria-hidden="true"></span> <span class="mm-plg-sc-check__text">' . esc_html__( 'Sticky enabled', 'mm-plg-sticky-contact' ) . '</span></label>';
		echo '<div class="mm-plg-sc-desc mm-plg-sc-desc--inline">' . esc_html__( 'If enabled, the future bar stays fixed on screen.', 'mm-plg-sticky-contact' ) . '</div>';
		echo '<label class="mm-plg-sc-check mm-plg-sc-check--toggle"><input type="checkbox" id="mm_plg_auto_scroll_hide_enabled" name="mm_plg_auto_scroll_hide_enabled" value="1" ' . checked( $auto_hide_checked, true, false ) . ' /> <span class="mm-plg-sc-toggle" aria-hidden="true"></span> <span class="mm-plg-sc-check__text">' . esc_html__( 'Auto scroll hide enabled', 'mm-plg-sticky-contact' ) . '</span></label>';
		echo '<div class="mm-plg-sc-desc mm-plg-sc-desc--inline">' . esc_html__( 'If enabled, the future bar may hide while scrolling down and reappear on scroll up.', 'mm-plg-sticky-contact' ) . '</div>';
		echo '<label class="mm-plg-sc-check mm-plg-sc-check--toggle"><input type="checkbox" id="mm_plg_close_button_enabled" name="mm_plg_close_button_enabled" value="1" ' . checked( $close_checked, true, false ) . ' /> <span class="mm-plg-sc-toggle" aria-hidden="true"></span> <span class="mm-plg-sc-check__text">' . esc_html__( 'Close button enabled', 'mm-plg-sticky-contact' ) . '</span></label>';
		echo '<div class="mm-plg-sc-desc mm-plg-sc-desc--inline">' . esc_html__( 'If enabled, users can dismiss the future bar.', 'mm-plg-sticky-contact' ) . '</div>';
		echo '</div>';

		echo '<div class="mm-plg-sc-field mm-plg-sc-field--mobile-mode">';
		echo '<label class="mm-plg-sc-label" for="mm_plg_mobile_mode">' . esc_html__( 'Mobile mode', 'mm-plg-sticky-contact' ) . '</label>';
		echo '<select id="mm_plg_mobile_mode" name="mm_plg_mobile_mode" class="mm-plg-sc-select">';
		echo '<option value="full"' . selected( $mobile_mode, 'full', false ) . '>' . esc_html__( 'Full', 'mm-plg-sticky-contact' ) . '</option>';
		echo '<option value="icon_only"' . selected( $mobile_mode, 'icon_only', false ) . '>' . esc_html__( 'Icon only', 'mm-plg-sticky-contact' ) . '</option>';
		echo '</select>';
		echo '<div class="mm-plg-sc-desc">' . esc_html__( 'On mobile, show full text or an icon-only button.', 'mm-plg-sticky-contact' ) . '</div>';
		echo '</div>';
		echo '</div>';

		// Placement.
		echo '<div class="mm-plg-sc-card">';
		echo '<div class="mm-plg-sc-card__title">' . esc_html__( 'Placement', 'mm-plg-sticky-contact' ) . '</div>';
		echo '<div class="mm-plg-sc-grid mm-plg-sc-grid--compact">';
		echo '<div class="mm-plg-sc-field mm-plg-sc-field--position">';
		echo '<label class="mm-plg-sc-label" for="mm_plg_position">' . esc_html__( 'Position', 'mm-plg-sticky-contact' ) . '</label>';
		echo '<select id="mm_plg_position" name="mm_plg_position" class="mm-plg-sc-select">';
		echo '<option value="left"' . selected( $position, 'left', false ) . '>' . esc_html__( 'Left', 'mm-plg-sticky-contact' ) . '</option>';
		echo '<option value="right"' . selected( $position, 'right', false ) . '>' . esc_html__( 'Right', 'mm-plg-sticky-contact' ) . '</option>';
		echo '</select>';
		echo '<div class="mm-plg-sc-desc">' . esc_html__( 'Choose left or right side of the screen for the future bar.', 'mm-plg-sticky-contact' ) . '</div>';
		echo '</div>';
		echo '<div class="mm-plg-sc-field mm-plg-sc-field--offset-x">';
		echo '<label class="mm-plg-sc-label" for="mm_plg_offset_x">' . esc_html__( 'Horizontal offset', 'mm-plg-sticky-contact' ) . '</label>';
		echo '<div class="mm-plg-sc-inline">';
		echo '<input type="text" id="mm_plg_offset_x" name="mm_plg_offset_x" class="widefat mm-plg-sc-input" value="' . esc_attr( (string) $offset_x_value ) . '" placeholder="24px or 10%" />';
		echo '</div>';
		echo '<div class="mm-plg-sc-desc">' . esc_html__( 'Distance from the left/right screen edge. Default is 24px.', 'mm-plg-sticky-contact' ) . '</div>';
		echo '</div>';
		echo '<div class="mm-plg-sc-field mm-plg-sc-field--offset-y">';
		echo '<label class="mm-plg-sc-label" for="mm_plg_offset_y">' . esc_html__( 'Vertical offset', 'mm-plg-sticky-contact' ) . '</label>';
		echo '<div class="mm-plg-sc-inline">';
		echo '<input type="text" id="mm_plg_offset_y" name="mm_plg_offset_y" class="widefat mm-plg-sc-input" value="' . esc_attr( (string) $offset_y_value ) . '" placeholder="0px or 5%" />';
		echo '</div>';
		echo '<div class="mm-plg-sc-desc">' . esc_html__( 'Shift up/down from the vertical center. Default is 0px.', 'mm-plg-sticky-contact' ) . '</div>';
		echo '</div>';
		echo '</div>';
		echo '</div>';

		// Design.
		echo '<div class="mm-plg-sc-card">';
		echo '<div class="mm-plg-sc-card__title">' . esc_html__( 'Design', 'mm-plg-sticky-contact' ) . '</div>';
		echo '<div class="mm-plg-sc-field mm-plg-sc-field--radius">';
		echo '<div class="mm-plg-sc-label">' . esc_html__( 'Rounded corners', 'mm-plg-sticky-contact' ) . '</div>';
		echo '<div class="mm-plg-sc-radius-grid">';
		echo '<div class="mm-plg-sc-field mm-plg-sc-field--mobile-mode">';
		echo '<label class="mm-plg-sc-label" for="mm_plg_mobile_mode">' . esc_html__( 'Mobile mode', 'mm-plg-sticky-contact' ) . '</label>';
		echo '<select id="mm_plg_mobile_mode" name="mm_plg_mobile_mode" class="mm-plg-sc-select">';
		echo '<option value="full"' . selected( $mobile_mode, 'full', false ) . '>' . esc_html__( 'Full', 'mm-plg-sticky-contact' ) . '</option>';
		echo '<option value="icon_only"' . selected( $mobile_mode, 'icon_only', false ) . '>' . esc_html__( 'Icon only', 'mm-plg-sticky-contact' ) . '</option>';
		echo '</select>';
		echo '<div class="mm-plg-sc-desc">' . esc_html__( 'On mobile, show full text or an icon-only button.', 'mm-plg-sticky-contact' ) . '</div>';
		echo '</div>';
		echo '<div class="mm-plg-sc-field mm-plg-sc-field--offset-x">';
		echo '<label class="mm-plg-sc-label" for="mm_plg_offset_x">' . esc_html__( 'Horizontal offset', 'mm-plg-sticky-contact' ) . '</label>';
		echo '<div class="mm-plg-sc-inline">';
		echo '<input type="text" id="mm_plg_offset_x" name="mm_plg_offset_x" class="widefat mm-plg-sc-input" value="' . esc_attr( (string) $offset_x_value ) . '" placeholder="24px or 10%" />';
		echo '</div>';
		echo '<div class="mm-plg-sc-desc">' . esc_html__( 'Distance from the left/right screen edge. Default is 24px.', 'mm-plg-sticky-contact' ) . '</div>';
		echo '</div>';
		echo '<div class="mm-plg-sc-field mm-plg-sc-field--offset-y">';
		echo '<label class="mm-plg-sc-label" for="mm_plg_offset_y">' . esc_html__( 'Vertical offset', 'mm-plg-sticky-contact' ) . '</label>';
		echo '<div class="mm-plg-sc-inline">';
		echo '<input type="text" id="mm_plg_offset_y" name="mm_plg_offset_y" class="widefat mm-plg-sc-input" value="' . esc_attr( (string) $offset_y_value ) . '" placeholder="0px or 5%" />';
		echo '</div>';
		echo '<div class="mm-plg-sc-desc">' . esc_html__( 'Shift up/down from the vertical center. Default is 0px.', 'mm-plg-sticky-contact' ) . '</div>';
		echo '</div>';
		echo '<div class="mm-plg-sc-field mm-plg-sc-field--radius">';
		echo '<div class="mm-plg-sc-label">' . esc_html__( 'Rounded corners', 'mm-plg-sticky-contact' ) . '</div>';
		echo '<div class="mm-plg-sc-radius-grid">';

		echo '<div class="mm-plg-sc-radius-item">';
		echo '<label class="mm-plg-sc-radius-label" for="mm_plg_border_radius_tl">' . esc_html__( 'Top left', 'mm-plg-sticky-contact' ) . '</label>';
		echo '<div class="mm-plg-sc-inline">';
		echo '<input type="text" id="mm_plg_border_radius_tl" name="mm_plg_border_radius_tl" class="widefat mm-plg-sc-input" value="' . esc_attr( (string) $br_tl_value ) . '" placeholder="20px" />';
		echo '</div>';
		echo '</div>';

		echo '<div class="mm-plg-sc-radius-item">';
		echo '<label class="mm-plg-sc-radius-label" for="mm_plg_border_radius_tr">' . esc_html__( 'Top right', 'mm-plg-sticky-contact' ) . '</label>';
		echo '<div class="mm-plg-sc-inline">';
		echo '<input type="text" id="mm_plg_border_radius_tr" name="mm_plg_border_radius_tr" class="widefat mm-plg-sc-input" value="' . esc_attr( (string) $br_tr_value ) . '" placeholder="20px" />';
		echo '</div>';
		echo '</div>';

		echo '<div class="mm-plg-sc-radius-item">';
		echo '<label class="mm-plg-sc-radius-label" for="mm_plg_border_radius_br">' . esc_html__( 'Bottom right', 'mm-plg-sticky-contact' ) . '</label>';
		echo '<div class="mm-plg-sc-inline">';
		echo '<input type="text" id="mm_plg_border_radius_br" name="mm_plg_border_radius_br" class="widefat mm-plg-sc-input" value="' . esc_attr( (string) $br_br_value ) . '" placeholder="20px" />';
		echo '</div>';
		echo '</div>';

		echo '<div class="mm-plg-sc-radius-item">';
		echo '<label class="mm-plg-sc-radius-label" for="mm_plg_border_radius_bl">' . esc_html__( 'Bottom left', 'mm-plg-sticky-contact' ) . '</label>';
		echo '<div class="mm-plg-sc-inline">';
		echo '<input type="text" id="mm_plg_border_radius_bl" name="mm_plg_border_radius_bl" class="widefat mm-plg-sc-input" value="' . esc_attr( (string) $br_bl_value ) . '" placeholder="20px" />';
		echo '</div>';
		echo '</div>';

		echo '</div>';
		echo '<div class="mm-plg-sc-desc">' . esc_html__( 'Border radius for each corner of the bar. Defaults are 20px.', 'mm-plg-sticky-contact' ) . ' ' . esc_html__( 'Tip: If Position is Right, you usually want the left corners (Top left / Bottom left) more rounded. If Position is Left, you usually want the right corners (Top right / Bottom right) more rounded.', 'mm-plg-sticky-contact' ) . '</div>';
		echo '</div>';
		echo '</div>';

		// Page assignment.
		echo '<div class="mm-plg-sc-card mm-plg-sc-card--pages">';
		echo '<div class="mm-plg-sc-card__title">' . esc_html__( 'Page assignment', 'mm-plg-sticky-contact' ) . '</div>';
		echo '<div class="mm-plg-sc-desc">' . esc_html__( 'Choose which pages should use this Sticky Contact entry.', 'mm-plg-sticky-contact' ) . '</div>';
		echo '<div class="mm-plg-sc-desc">' . esc_html__( 'Each page can only be assigned to one sticky contact.', 'mm-plg-sticky-contact' ) . ' ';
		echo esc_html__( 'Published pages already used elsewhere are disabled; pages already on this contact remain selectable.', 'mm-plg-sticky-contact' ) . '</div>';
		echo '<div class="mm-plg-sc-page-assign" data-mm-plg-page-assign="1">';
		echo '<div class="mm-plg-sc-selected">';
		echo '<div class="mm-plg-sc-selected__label">' . esc_html__( 'Selected pages', 'mm-plg-sticky-contact' ) . '</div>';
		echo '<div class="mm-plg-sc-chips" aria-live="polite"></div>';
		echo '</div>';

		echo '<div class="mm-plg-sc-page-toolbar">';
		echo '<input type="search" class="mm-plg-sc-page-search" placeholder="' . esc_attr__( 'Search pages…', 'mm-plg-sticky-contact' ) . '" />';
		echo '<div class="mm-plg-sc-page-actions">';
		echo '<button type="button" class="button button-small mm-plg-sc-select-all">' . esc_html__( 'Select all', 'mm-plg-sticky-contact' ) . '</button>';
		echo '<button type="button" class="button button-small mm-plg-sc-select-none">' . esc_html__( 'Select none', 'mm-plg-sticky-contact' ) . '</button>';
		echo '</div>';
		echo '</div>';

		echo '<div class="mm-plg-page-picker mm-plg-sc-page-picker" data-mm-plg-page-list="1">';

		if ( empty( $pages ) ) {
			echo '<p>' . esc_html__( 'No published pages.', 'mm-plg-sticky-contact' ) . '</p>';
		} else {
			foreach ( $pages as $page ) {
				$pid      = (int) $page->ID;
				$is_mine  = in_array( $pid, $page_ids, true );
				$disabled = ! $is_mine && in_array( $pid, $reserved_elsewhere, true );
				$label    = get_the_title( $page );
				$id_attr  = 'mm_plg_page_' . $pid;
				echo '<div class="mm-plg-sc-check-row mm-plg-sc-page-row" data-mm-plg-page-id="' . esc_attr( (string) $pid ) . '" data-mm-plg-page-title="' . esc_attr( (string) $label ) . '">';
				echo '<label for="' . esc_attr( $id_attr ) . '">';
				echo '<input type="checkbox" class="mm-plg-sc-page-checkbox" id="' . esc_attr( $id_attr ) . '" name="mm_plg_page_ids[]" value="' . esc_attr( (string) $pid ) . '" ' . checked( $is_mine, true, false );
				if ( $disabled ) {
					echo ' disabled="disabled"';
				}
				echo ' /> ';
				echo '<span class="mm-plg-page-title">' . esc_html( $label ) . '</span>';
				if ( $disabled ) {
					echo ' <span class="description">(' . esc_html__( 'Already assigned', 'mm-plg-sticky-contact' ) . ')</span>';
				}
				echo '</label>';
				echo '</div>';
			}
		}
		echo '</div>';
		echo '</div>';
		echo '</div>';
	}

	public static function save( int $post_id, WP_Post $post ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( ! isset( $_POST[ self::NONCE_NAME ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ), self::NONCE_ACTION ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$notice_errors   = array();
		$notice_warnings = array();

		$phone = isset( $_POST['mm_plg_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['mm_plg_phone'] ) ) : '';
		if ( '' === trim( $phone ) ) {
			$notice_errors[] = __( 'Phone Number is required.', 'mm-plg-sticky-contact' );
			$phone           = '';
		}

		$page_raw = array();
		$posted_page_ids = filter_input( INPUT_POST, 'mm_plg_page_ids', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY );
		if ( is_array( $posted_page_ids ) ) {
			foreach ( wp_unslash( $posted_page_ids ) as $raw ) {
				$page_raw[] = absint( $raw );
			}
		}
		$page_input = self::filter_published_page_ids( $page_raw );

		$active_raw = isset( $_POST['mm_plg_active'] ) ? sanitize_text_field( wp_unslash( $_POST['mm_plg_active'] ) ) : '';
		$active     = ( '1' === $active_raw ) ? '1' : '0';

		$position = isset( $_POST['mm_plg_position'] ) ? sanitize_key( wp_unslash( $_POST['mm_plg_position'] ) ) : 'right';
		if ( ! in_array( $position, array( 'left', 'right' ), true ) ) {
			$position = 'right';
		}

		$mobile_mode = isset( $_POST['mm_plg_mobile_mode'] ) ? sanitize_key( wp_unslash( $_POST['mm_plg_mobile_mode'] ) ) : 'full';
		if ( ! in_array( $mobile_mode, array( 'full', 'icon_only' ), true ) ) {
			$mobile_mode = 'full';
		}

		$button = isset( $_POST['mm_plg_button_text'] ) ? sanitize_text_field( wp_unslash( $_POST['mm_plg_button_text'] ) ) : '';

		$sticky_enabled_raw = isset( $_POST['mm_plg_sticky_enabled'] ) ? sanitize_text_field( wp_unslash( $_POST['mm_plg_sticky_enabled'] ) ) : '';
		$sticky_enabled = ( '1' === $sticky_enabled_raw ) ? '1' : '0';

		$auto_hide_raw = isset( $_POST['mm_plg_auto_scroll_hide_enabled'] ) ? sanitize_text_field( wp_unslash( $_POST['mm_plg_auto_scroll_hide_enabled'] ) ) : '';
		$auto_hide_enabled = ( '1' === $auto_hide_raw ) ? '1' : '0';

		$close_enabled_raw = isset( $_POST['mm_plg_close_button_enabled'] ) ? sanitize_text_field( wp_unslash( $_POST['mm_plg_close_button_enabled'] ) ) : '';
		$close_enabled = ( '1' === $close_enabled_raw ) ? '1' : '0';

		$offset_x_in = isset( $_POST['mm_plg_offset_x'] ) ? sanitize_text_field( wp_unslash( $_POST['mm_plg_offset_x'] ) ) : '';
		$offset_y_in = isset( $_POST['mm_plg_offset_y'] ) ? sanitize_text_field( wp_unslash( $_POST['mm_plg_offset_y'] ) ) : '';

		$offset_x_in = trim( $offset_x_in );
		$offset_y_in = trim( $offset_y_in );

		if ( '' === $offset_x_in ) {
			$offset_x = '24px';
		} elseif ( is_numeric( $offset_x_in ) ) {
			$offset_x = (string) ( (int) $offset_x_in ) . 'px';
		} elseif ( preg_match( '/^-?\d+(?:\.\d+)?(?:px|%)$/', $offset_x_in ) ) {
			$offset_x = $offset_x_in;
		} else {
			$offset_x = '24px';
		}

		if ( '' === $offset_y_in ) {
			$offset_y = '0px';
		} elseif ( is_numeric( $offset_y_in ) ) {
			$offset_y = (string) ( (int) $offset_y_in ) . 'px';
		} elseif ( preg_match( '/^-?\d+(?:\.\d+)?(?:px|%)$/', $offset_y_in ) ) {
			$offset_y = $offset_y_in;
		} else {
			$offset_y = '0px';
		}

		$br_tl_in = isset( $_POST['mm_plg_border_radius_tl'] ) ? sanitize_text_field( wp_unslash( $_POST['mm_plg_border_radius_tl'] ) ) : '';
		$br_tr_in = isset( $_POST['mm_plg_border_radius_tr'] ) ? sanitize_text_field( wp_unslash( $_POST['mm_plg_border_radius_tr'] ) ) : '';
		$br_br_in = isset( $_POST['mm_plg_border_radius_br'] ) ? sanitize_text_field( wp_unslash( $_POST['mm_plg_border_radius_br'] ) ) : '';
		$br_bl_in = isset( $_POST['mm_plg_border_radius_bl'] ) ? sanitize_text_field( wp_unslash( $_POST['mm_plg_border_radius_bl'] ) ) : '';

		$br_tl_in = trim( $br_tl_in );
		$br_tr_in = trim( $br_tr_in );
		$br_br_in = trim( $br_br_in );
		$br_bl_in = trim( $br_bl_in );

		$br_tl_out = ( '' === $br_tl_in ) ? '20px' : ( is_numeric( $br_tl_in ) ? (string) (int) $br_tl_in . 'px' : ( preg_match( '/^\d+(?:\.\d+)?(?:px|%)$/', $br_tl_in ) ? $br_tl_in : '20px' ) );
		$br_tr_out = ( '' === $br_tr_in ) ? '20px' : ( is_numeric( $br_tr_in ) ? (string) (int) $br_tr_in . 'px' : ( preg_match( '/^\d+(?:\.\d+)?(?:px|%)$/', $br_tr_in ) ? $br_tr_in : '20px' ) );
		$br_br_out = ( '' === $br_br_in ) ? '20px' : ( is_numeric( $br_br_in ) ? (string) (int) $br_br_in . 'px' : ( preg_match( '/^\d+(?:\.\d+)?(?:px|%)$/', $br_br_in ) ? $br_br_in : '20px' ) );
		$br_bl_out = ( '' === $br_bl_in ) ? '20px' : ( is_numeric( $br_bl_in ) ? (string) (int) $br_bl_in . 'px' : ( preg_match( '/^\d+(?:\.\d+)?(?:px|%)$/', $br_bl_in ) ? $br_bl_in : '20px' ) );

		$border_radius = $br_tl_out . ' ' . $br_tr_out . ' ' . $br_br_out . ' ' . $br_bl_out;

		$conflicts      = self::find_page_conflicts( $post_id, $page_input );
		$conflict_ids   = array_keys( $conflicts );
		$saved_page_ids = array_values( array_diff( $page_input, $conflict_ids ) );

		if ( ! empty( $conflicts ) ) {
			$labels = array();
			foreach ( $conflict_ids as $cid ) {
				$t = get_the_title( $cid );
				$labels[] = $t ? $t : (string) $cid;
			}
			$notice_warnings[] = sprintf(
				/* translators: %s: comma-separated page titles */
				__( 'Some selected pages are already assigned to another sticky contact and were not saved: %s. Other valid page selections were kept.', 'mm-plg-sticky-contact' ),
				implode( ', ', $labels )
			);
		}

		if ( '' !== $phone ) {
			update_post_meta( $post_id, self::META_PHONE, $phone );
		}
		update_post_meta( $post_id, self::META_PAGE_IDS, $saved_page_ids );
		update_post_meta( $post_id, self::META_ACTIVE, $active );
		update_post_meta( $post_id, self::META_POSITION, $position );
		update_post_meta( $post_id, self::META_MOBILE_MODE, $mobile_mode );
		update_post_meta( $post_id, self::META_BUTTON, $button );
		update_post_meta( $post_id, self::META_STICKY_ENABLED, $sticky_enabled );
		update_post_meta( $post_id, self::META_AUTO_SCROLL_HIDE_ENABLED, $auto_hide_enabled );
		update_post_meta( $post_id, self::META_CLOSE_BUTTON_ENABLED, $close_enabled );
		update_post_meta( $post_id, self::META_OFFSET_X, $offset_x );
		update_post_meta( $post_id, self::META_OFFSET_Y, $offset_y );
		update_post_meta( $post_id, self::META_BORDER_RADIUS, $border_radius );

		$key = self::notice_transient_key( $post_id );
		if ( empty( $notice_errors ) && empty( $notice_warnings ) ) {
			delete_transient( $key );
			return;
		}

		set_transient(
			$key,
			array(
				'errors'   => $notice_errors,
				'warnings' => $notice_warnings,
			),
			MINUTE_IN_SECONDS * 2
		);
	}

	private static function notice_transient_key( int $post_id ): string {
		return 'mm_plg_notice_' . get_current_user_id() . '_' . $post_id;
	}

	public static function maybe_show_notices(): void {
		if ( ! is_admin() || ! function_exists( 'get_current_screen' ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || 'post' !== $screen->base || MM_Plg_Sticky_Contact_CPT::POST_TYPE !== $screen->post_type ) {
			return;
		}

		$post_id = absint( (int) filter_input( INPUT_GET, 'post', FILTER_SANITIZE_NUMBER_INT ) );
		if ( ! $post_id ) {
			return;
		}

		$key  = self::notice_transient_key( $post_id );
		$data = get_transient( $key );
		if ( ! is_array( $data ) || empty( $data ) ) {
			return;
		}

		delete_transient( $key );

		if ( ! array_key_exists( 'errors', $data ) && ! array_key_exists( 'warnings', $data ) ) {
			$errors   = array_values( array_filter( array_map( 'strval', $data ) ) );
			$warnings = array();
		} else {
			$errors   = isset( $data['errors'] ) && is_array( $data['errors'] ) ? $data['errors'] : array();
			$warnings = isset( $data['warnings'] ) && is_array( $data['warnings'] ) ? $data['warnings'] : array();
		}

		foreach ( $errors as $msg ) {
			if ( ! is_string( $msg ) || '' === $msg ) {
				continue;
			}
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
		}
		foreach ( $warnings as $msg ) {
			if ( ! is_string( $msg ) || '' === $msg ) {
				continue;
			}
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
		}
	}
}
