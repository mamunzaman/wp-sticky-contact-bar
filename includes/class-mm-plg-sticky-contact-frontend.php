<?php
/**
 * Frontend output for page-assigned sticky contact.
 *
 * @package MM_Plugin_Sticky_Contact
 */

defined( 'ABSPATH' ) || exit;

final class MM_Plg_Sticky_Contact_Frontend {

	private static $rendered = false;
	private static $assignment = null;

	public static function init(): void {
		add_action( 'wp_footer', array( self::class, 'render' ), 99 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'maybe_enqueue_assets' ), 20 );
	}

	public static function register_assets(): void {
		if ( wp_style_is( 'mm-plg-sticky-contact-frontend', 'registered' ) ) {
			return;
		}
		wp_register_style(
			'mm-plg-sticky-contact-frontend',
			MM_PLG_STICKY_CONTACT_URL . 'assets/css/mm-plg-sticky-contact-frontend.css',
			array(),
			MM_PLG_STICKY_CONTACT_VERSION
		);

		wp_register_script(
			'mm-plg-sticky-contact-frontend',
			MM_PLG_STICKY_CONTACT_URL . 'assets/js/mm-plg-sticky-contact-frontend.js',
			array(),
			MM_PLG_STICKY_CONTACT_VERSION,
			true
		);
	}

	public static function maybe_enqueue_assets(): void {
		if ( is_admin() || self::$rendered ) {
			return;
		}
		if ( ! is_page() ) {
			return;
		}
		if ( ! class_exists( 'MM_Plg_Sticky_Contact_Meta' ) ) {
			return;
		}

		$page_id = absint( get_queried_object_id() );
		if ( ! $page_id ) {
			return;
		}

		$assign = MM_Plg_Sticky_Contact_Meta::get_active_assignment_for_page( $page_id );
		if ( null === $assign ) {
			return;
		}

		self::$assignment = $assign;

		wp_enqueue_style( 'mm-plg-sticky-contact-frontend' );
		wp_enqueue_script( 'mm-plg-sticky-contact-frontend' );
	}

	public static function render(): void {
		if ( self::$rendered || is_admin() ) {
			return;
		}
		if ( ! is_page() ) {
			return;
		}
		if ( ! class_exists( 'MM_Plg_Sticky_Contact_Meta' ) ) {
			return;
		}

		$page_id = absint( get_queried_object_id() );
		if ( ! $page_id ) {
			return;
		}

		$assign = is_array( self::$assignment ) ? self::$assignment : MM_Plg_Sticky_Contact_Meta::get_active_assignment_for_page( $page_id );
		if ( null === $assign ) {
			return;
		}

		$phone = is_string( $assign['phone'] ?? '' ) ? trim( (string) $assign['phone'] ) : '';
		if ( '' === $phone ) {
			return;
		}

		$label = is_string( $assign['button_text'] ?? '' ) ? trim( (string) $assign['button_text'] ) : '';
		if ( '' === $label ) {
			$label = esc_html__( 'Rufen Sie uns an!', 'mm-plg-sticky-contact' );
		}

		$position = ( 'left' === (string) ( $assign['position'] ?? '' ) ) ? 'left' : 'right';

		$sticky_enabled = ( '0' === (string) ( $assign['sticky_enabled'] ?? '1' ) ) ? '0' : '1';
		$auto_hide      = ( '0' === (string) ( $assign['auto_scroll_hide_enabled'] ?? '1' ) ) ? 'no' : 'yes';
		$close_enabled  = ( '0' === (string) ( $assign['close_button_enabled'] ?? '1' ) ) ? '0' : '1';
		$mobile_mode    = ( 'icon_only' === (string) ( $assign['mobile_mode'] ?? 'full' ) ) ? 'icon_only' : 'full';
		$offset_x       = is_string( $assign['offset_x'] ?? '' ) ? trim( (string) $assign['offset_x'] ) : '';
		$offset_y       = is_string( $assign['offset_y'] ?? '' ) ? trim( (string) $assign['offset_y'] ) : '';
		$offset_x       = preg_match( '/^-?\d+(?:\.\d+)?(?:px|%)$/', $offset_x ) ? $offset_x : '24px';
		$offset_y       = preg_match( '/^-?\d+(?:\.\d+)?(?:px|%)$/', $offset_y ) ? $offset_y : '0px';
		$border_radius  = is_string( $assign['border_radius'] ?? '' ) ? trim( (string) $assign['border_radius'] ) : '';
		if ( '' === $border_radius ) {
			$border_radius = '20px';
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

		$tel = self::build_tel_href( $phone );

		$classes = array( 'mm-plg-ecbar', 'mm-plg-ecbar--' . $position );
		if ( '1' === $sticky_enabled ) {
			$classes[] = 'mm-plg-ecbar--sticky';
		}
		if ( 'icon_only' === $mobile_mode ) {
			$classes[] = 'mm-plg-ecbar--mobile-icon';
		}
		if ( '1' === $sticky_enabled && 'yes' === $auto_hide ) {
			$classes[] = 'mm-plg-ecbar--scroll';
		}
		if ( '1' === $sticky_enabled && '1' === $close_enabled ) {
			$classes[] = 'mm-plg-ecbar--dismissible';
		}

		$dismiss_key = '';
		if ( '1' === $sticky_enabled && '1' === $close_enabled ) {
			$dismiss_key = self::build_dismiss_storage_key( $page_id, (int) ( $assign['id'] ?? 0 ) );
		}

		$attrs = array(
			'class'                   => implode( ' ', array_map( 'sanitize_html_class', $classes ) ),
			'style'                   => '--mm-plg-ecbar-offset-x:' . $offset_x . ';--mm-plg-ecbar-offset-y:' . $offset_y . ';--mm-plg-ecbar-radius:' . $border_radius . ';',
			'data-mm-plg-analytics'   => '1',
			'data-mm-plg-auto-hide'   => ( '1' === $sticky_enabled ) ? $auto_hide : 'no',
			'data-mm-plg-widget-id'   => 'auto_' . absint( (int) ( $assign['id'] ?? 0 ) ),
			'data-mm-plg-page-id'     => (string) $page_id,
			'data-mm-plg-data-source' => 'page_assignment',
			'data-mm-plg-position'    => $position,
			'data-mm-plg-mobile-mode' => $mobile_mode,
			'data-mm-plg-sticky'      => ( '1' === $sticky_enabled ) ? '1' : '0',
			'data-mm-plg-phone-present' => '1',
		);
		if ( '' !== $dismiss_key ) {
			$attrs['data-mm-plg-dismiss-key'] = $dismiss_key;
		}

		self::$rendered = true;

		echo '<div';
		foreach ( $attrs as $k => $v ) {
			echo ' ' . esc_attr( (string) $k ) . '="' . esc_attr( (string) $v ) . '"';
		}
		echo '>';

		$link_attrs = array(
			'class' => 'mm-plg-ecbar__link',
			'href'  => esc_url( $tel ),
		);
		if ( 'icon_only' === $mobile_mode ) {
			$link_attrs['aria-label'] = esc_attr(
				sprintf(
					/* translators: 1: visible call-to-action text, 2: phone number. */
					__( '%1$s — call %2$s', 'mm-plg-sticky-contact' ),
					wp_strip_all_tags( $label ),
					$phone
				)
			);
		} elseif ( '' === $label && '' !== $phone ) {
			$link_attrs['aria-label'] = esc_attr(
				sprintf(
					/* translators: %s: phone number. */
					__( 'Call %s', 'mm-plg-sticky-contact' ),
					$phone
				)
			);
		}

		echo '<a';
		foreach ( $link_attrs as $k => $v ) {
			echo ' ' . esc_attr( (string) $k ) . '="' . esc_attr( (string) $v ) . '"';
		}
		echo '>';

		echo '<span class="mm-plg-ecbar__inner">';

		echo '<span class="mm-plg-ecbar__icon-wrap mm-plg-ecbar__icon-wrap--fallback" aria-hidden="true">';
		self::render_fallback_phone_icon();
		echo '</span>';

		echo '<span class="mm-plg-ecbar__text">';
		if ( '' !== $label ) {
			echo '<span class="mm-plg-ecbar__label">' . esc_html( $label ) . '</span>';
		}
		echo '<span class="mm-plg-ecbar__phone">' . esc_html( $phone ) . '</span>';
		echo '</span>';

		echo '</span>';
		echo '</a>';

		if ( '1' === $sticky_enabled && '1' === $close_enabled ) {
			printf(
				'<button type="button" class="mm-plg-ecbar__close" aria-label="%1$s"><span aria-hidden="true">&times;</span></button>',
				esc_attr__( 'Dismiss contact bar', 'mm-plg-sticky-contact' )
			);
		}

		echo '</div>';

		if ( '' !== $dismiss_key ) {
			$key_json = wp_json_encode( $dismiss_key );
			if ( false === $key_json ) {
				$key_json = '""';
			}
			$inline_script = '(function(){var el=document.currentScript&&document.currentScript.previousElementSibling;if(!el||!el.getAttribute)return;var k=' . $key_json . ';try{if(typeof sessionStorage!=="undefined"&&sessionStorage.getItem(k)==="1")el.classList.add("mm-plg-ecbar--prehidden");}catch(e){}})();';
			wp_print_inline_script_tag( $inline_script );
		}
	}

	private static function build_dismiss_storage_key( int $page_id, int $contact_id ): string {
		return 'mm_plg_sc_page_' . absint( $page_id ) . '_contact_' . absint( $contact_id );
	}

	private static function build_tel_href( string $phone ): string {
		$phone = trim( $phone );
		if ( '' === $phone ) {
			return '#';
		}
		$digits = preg_replace( '/[^\d+]/', '', $phone );
		if ( '' === (string) $digits ) {
			return '#';
		}
		return 'tel:' . $digits;
	}

	private static function render_fallback_phone_icon(): void {
		echo '<svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor" focusable="false" xmlns="http://www.w3.org/2000/svg"><path d="M6.62 10.79c1.44 2.83 3.76 5.14 6.59 6.59l2.2-2.2c.27-.27.67-.36 1.02-.24 1.12.37 2.33.57 3.57.57.55 0 1 .45 1 1V20c0 .55-.45 1-1 1-9.39 0-17-7.61-17-17 0-.55.45-1 1-1h3.5c.55 0 1 .45 1 1 0 1.25.2 2.45.57 3.57.11.35.03.74-.25 1.02l-2.2 2.2z"/></svg>';
	}
}

