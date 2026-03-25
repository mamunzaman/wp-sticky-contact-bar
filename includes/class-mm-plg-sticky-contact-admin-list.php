<?php
/**
 * Admin list table columns for Sticky Contacts.
 *
 * @package MM_Plugin_Sticky_Contact
 */

defined( 'ABSPATH' ) || exit;

/**
 * List table UI.
 */
final class MM_Plg_Sticky_Contact_Admin_List {

	private const PREVIEW_TITLE_LIMIT = 4;

	public static function init(): void {
		add_filter( 'manage_' . MM_Plg_Sticky_Contact_CPT::POST_TYPE . '_posts_columns', array( self::class, 'columns' ) );
		add_action( 'manage_' . MM_Plg_Sticky_Contact_CPT::POST_TYPE . '_posts_custom_column', array( self::class, 'render_column' ), 10, 2 );
		add_filter( 'manage_edit-' . MM_Plg_Sticky_Contact_CPT::POST_TYPE . '_sortable_columns', array( self::class, 'sortable_columns' ) );
		add_action( 'pre_get_posts', array( self::class, 'sort_by_meta' ) );
	}

	/**
	 * @param string[] $columns
	 * @return string[]
	 */
	public static function columns( array $columns ): array {
		$next = array();

		if ( isset( $columns['cb'] ) ) {
			$next['cb'] = $columns['cb'];
		}

		$next['title']                  = $columns['title'] ?? __( 'Title', 'mm-plg-sticky-contact' );
		$next['mm_plg_phone']          = __( 'Phone Number', 'mm-plg-sticky-contact' );
		$next['mm_plg_assigned_pages'] = __( 'Assigned Pages', 'mm-plg-sticky-contact' );
		$next['mm_plg_status']         = __( 'Status', 'mm-plg-sticky-contact' );
		$next['mm_plg_position_col']   = __( 'Position', 'mm-plg-sticky-contact' );
		$next['date']                  = $columns['date'] ?? __( 'Date', 'mm-plg-sticky-contact' );

		return $next;
	}

	/**
	 * @param string[] $sortable
	 * @return string[]
	 */
	public static function sortable_columns( array $sortable ): array {
		$sortable['mm_plg_phone']        = 'mm_plg_phone';
		$sortable['mm_plg_status']       = 'mm_plg_status';
		$sortable['mm_plg_position_col'] = 'mm_plg_position';

		return $sortable;
	}

	public static function sort_by_meta( WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		$pt = $query->get( 'post_type' );
		if ( MM_Plg_Sticky_Contact_CPT::POST_TYPE !== $pt ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'edit-' . MM_Plg_Sticky_Contact_CPT::POST_TYPE !== $screen->id ) {
			return;
		}

		$orderby = $query->get( 'orderby' );

		if ( 'mm_plg_phone' === $orderby ) {
			$query->set( 'meta_key', MM_Plg_Sticky_Contact_Meta::META_PHONE );
			$query->set( 'orderby', 'meta_value' );

			return;
		}

		if ( 'mm_plg_status' === $orderby ) {
			$query->set( 'meta_key', MM_Plg_Sticky_Contact_Meta::META_ACTIVE );
			$query->set( 'orderby', 'meta_value' );

			return;
		}

		if ( 'mm_plg_position' === $orderby ) {
			$query->set( 'meta_key', MM_Plg_Sticky_Contact_Meta::META_POSITION );
			$query->set( 'orderby', 'meta_value' );
		}
	}

	public static function render_column( string $column, $post_id ): void {
		$post_id = (int) $post_id;

		switch ( $column ) {
			case 'mm_plg_phone':
				$phone = get_post_meta( $post_id, MM_Plg_Sticky_Contact_Meta::META_PHONE, true );
				$phone = is_string( $phone ) ? trim( $phone ) : '';
				if ( '' === $phone ) {
					echo esc_html( '—' );
				} else {
					echo esc_html( $phone );
				}
				break;

			case 'mm_plg_assigned_pages':
				self::render_assigned_pages_cell( $post_id );
				break;

			case 'mm_plg_status':
				echo esc_html( self::status_label( $post_id ) );
				break;

			case 'mm_plg_position_col':
				echo esc_html( self::position_label( $post_id ) );
				break;

			default:
				break;
		}
	}

	private static function render_assigned_pages_cell( int $post_id ): void {
		$pages = get_post_meta( $post_id, MM_Plg_Sticky_Contact_Meta::META_PAGE_IDS, true );
		if ( ! is_array( $pages ) ) {
			$pages = array();
		}
		$page_ids = array_values( array_filter( array_map( 'absint', $pages ) ) );
		$count    = count( $page_ids );

		echo esc_html(
			sprintf(
				/* translators: %d: number of pages */
				_n( '%d page', '%d pages', $count, 'mm-plg-sticky-contact' ),
				$count
			)
		);

		$preview = self::page_titles_preview( $page_ids );
		if ( '' !== $preview ) {
			echo '<br /><span class="description" style="display:block;margin-top:4px;">' . esc_html( $preview ) . '</span>';
		}
	}

	/**
	 * @param int[] $page_ids
	 */
	private static function page_titles_preview( array $page_ids ): string {
		if ( empty( $page_ids ) ) {
			return '';
		}

		$slice  = array_slice( $page_ids, 0, self::PREVIEW_TITLE_LIMIT );
		$labels = array();
		foreach ( $slice as $pid ) {
			$post = get_post( $pid );
			if ( ! $post || 'page' !== $post->post_type ) {
				continue;
			}
			$t = get_the_title( $pid );
			if ( '' === (string) $t ) {
				$t = '#' . (string) $pid;
			}
			$labels[] = $t;
		}

		if ( empty( $labels ) ) {
			return '';
		}

		$out   = implode( ', ', $labels );
		$total = count( $page_ids );
		if ( $total > self::PREVIEW_TITLE_LIMIT ) {
			$out .= ' ' . sprintf(
				/* translators: %d: additional pages not listed in the preview */
				__( '(+%d more)', 'mm-plg-sticky-contact' ),
				$total - self::PREVIEW_TITLE_LIMIT
			);
		}

		return $out;
	}

	private static function status_label( int $post_id ): string {
		$active = get_post_meta( $post_id, MM_Plg_Sticky_Contact_Meta::META_ACTIVE, true );
		$on     = ( '1' === (string) $active ) || ( 'yes' === (string) $active );
		if ( '' === (string) $active ) {
			$on = true;
		}

		return $on
			? __( 'Active', 'mm-plg-sticky-contact' )
			: __( 'Inactive', 'mm-plg-sticky-contact' );
	}

	private static function position_label( int $post_id ): string {
		$pos = get_post_meta( $post_id, MM_Plg_Sticky_Contact_Meta::META_POSITION, true );
		$pos = in_array( (string) $pos, array( 'left', 'right' ), true ) ? (string) $pos : 'right';

		return 'left' === $pos
			? __( 'Left', 'mm-plg-sticky-contact' )
			: __( 'Right', 'mm-plg-sticky-contact' );
	}
}
