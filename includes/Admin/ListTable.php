<?php
/**
 * Columns and row actions on the "All Lists" screen, and the Duplicate action.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Admin;

use LabReflist\Activator;
use LabReflist\Model\ListSettings;
use LabReflist\Refresh\Refresher;
use LabReflist\Storage\ResultStore;

/**
 * Uses the standard WordPress posts list table, with extra columns.
 */
final class ListTable {

	private const DUPLICATE = 'labrl_duplicate';
	private const REFRESH   = 'labrl_refresh';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_filter( 'manage_' . PostType::NAME . '_posts_columns', array( self::class, 'columns' ) );
		add_action( 'manage_' . PostType::NAME . '_posts_custom_column', array( self::class, 'column' ), 10, 2 );
		add_filter( 'post_row_actions', array( self::class, 'row_actions' ), 10, 2 );
		add_action( 'admin_post_' . self::DUPLICATE, array( self::class, 'duplicate' ) );
		add_action( 'admin_post_' . self::REFRESH, array( self::class, 'refresh' ) );
		add_action( 'admin_notices', array( self::class, 'refresh_notice' ) );
	}

	/**
	 * Column headings.
	 *
	 * @param array<string, string> $columns Default columns.
	 * @return array<string, string>
	 */
	public static function columns( $columns ): array {
		return array(
			'cb'              => (string) ( $columns['cb'] ?? '<input type="checkbox">' ),
			'title'           => __( 'Title', 'lab-reflist' ),
			'labrl_shortcode' => __( 'Shortcode', 'lab-reflist' ),
			'labrl_source'    => __( 'Source', 'lab-reflist' ),
			'labrl_results'   => __( 'Results', 'lab-reflist' ),
			'labrl_refreshed' => __( 'Last refreshed', 'lab-reflist' ),
			'labrl_status'    => __( 'Status', 'lab-reflist' ),
			'labrl_modified'  => __( 'Last modified', 'lab-reflist' ),
		);
	}

	/**
	 * Prints one cell.
	 *
	 * @param string $column  Column id.
	 * @param int    $post_id Post id.
	 */
	public static function column( $column, $post_id ): void {
		$post_id = (int) $post_id;
		switch ( $column ) {
			case 'labrl_shortcode':
				$post = get_post( $post_id );
				if ( $post instanceof \WP_Post && '' !== $post->post_name ) {
					self::shortcode_html( $post->post_name );
				} else {
					echo '—';
				}
				break;
			case 'labrl_source':
				$source = PostType::settings( $post_id )->get( 'source' );
				echo esc_html( 'pubmed' === $source ? __( 'PubMed', 'lab-reflist' ) : __( 'Europe PMC', 'lab-reflist' ) );
				break;
			case 'labrl_results':
				echo esc_html( ResultStore::has_results( $post_id ) ? number_format_i18n( count( ResultStore::records( $post_id ) ) ) : '—' );
				break;
			case 'labrl_refreshed':
				$meta = ResultStore::meta( $post_id );
				$when = __( 'Never', 'lab-reflist' );
				if ( isset( $meta['time'] ) ) {
					/* translators: %s: time difference, e.g. "3 hours". */
					$when = sprintf( __( '%s ago', 'lab-reflist' ), human_time_diff( (int) $meta['time'] ) );
				}
				echo esc_html( $when );
				break;
			case 'labrl_status':
				self::status_cell( $post_id );
				break;
			case 'labrl_modified':
				$post = get_post( $post_id );
				if ( $post instanceof \WP_Post ) {
					$user = get_userdata( (int) get_post_meta( $post_id, '_edit_last', true ) );
					echo esc_html( get_the_modified_date( '', $post ) );
					if ( false !== $user ) {
						echo '<br>' . esc_html( $user->display_name );
					}
				}
				break;
		}
	}

	/**
	 * Status cell: draft, not refreshed yet, OK, or error with message.
	 *
	 * @param int $post_id Post id.
	 */
	private static function status_cell( int $post_id ): void {
		$status = ResultStore::status( $post_id );
		if ( 'publish' !== get_post_status( $post_id ) ) {
			echo '<span class="labrl-badge">' . esc_html__( 'Draft: not shown on the site', 'lab-reflist' ) . '</span>';
		} elseif ( 'error' === ( $status['state'] ?? '' ) ) {
			echo '<span class="labrl-badge labrl-badge--error">' . esc_html__( 'Error', 'lab-reflist' ) . '</span> ';
			echo esc_html( (string) ( $status['message'] ?? '' ) );
		} elseif ( ResultStore::has_results( $post_id ) ) {
			echo '<span class="labrl-badge labrl-badge--ok">' . esc_html__( 'OK', 'lab-reflist' ) . '</span>';
		} else {
			echo '<span class="labrl-badge">' . esc_html__( 'Not refreshed yet', 'lab-reflist' ) . '</span>';
		}
	}

	/**
	 * Shortcode in a read-only field with a copy button (the button works with admin.js).
	 *
	 * @param string $slug List slug.
	 * @param string $view View slug; '' for the default view.
	 */
	public static function shortcode_html( string $slug, string $view = '' ): void {
		$code = PostType::shortcode( $slug, $view );
		printf(
			'<span class="labrl-shortcode"><code>%1$s</code> <button type="button" class="button button-small labrl-copy" data-copy="%2$s" aria-label="%3$s">%4$s</button></span>',
			esc_html( $code ),
			esc_attr( $code ),
			/* translators: %s: shortcode. */
			esc_attr( sprintf( __( 'Copy shortcode %s', 'lab-reflist' ), $code ) ),
			esc_html__( 'Copy', 'lab-reflist' )
		);
	}

	/**
	 * Row actions: removes "Quick Edit" (it would bypass validation) and adds "Duplicate".
	 *
	 * @param mixed $actions Actions.
	 * @param mixed $post    Post.
	 * @return array<string, string>
	 */
	public static function row_actions( $actions, $post ): array {
		$actions = is_array( $actions ) ? $actions : array();
		if ( ! $post instanceof \WP_Post || PostType::NAME !== $post->post_type ) {
			return $actions;
		}
		unset( $actions['inline hide-if-no-js'], $actions['view'] );
		if ( current_user_can( Activator::CAP ) && 'trash' !== $post->post_status ) {
			$url = wp_nonce_url(
				admin_url( 'admin-post.php?action=' . self::DUPLICATE . '&post=' . $post->ID ),
				self::DUPLICATE . '_' . $post->ID
			);

			$refresh_url = wp_nonce_url(
				admin_url( 'admin-post.php?action=' . self::REFRESH . '&post=' . $post->ID ),
				self::REFRESH . '_' . $post->ID
			);

			$actions['labrl_refresh'] = sprintf(
				'<a href="%1$s" aria-label="%2$s">%3$s</a>',
				esc_url( $refresh_url ),
				/* translators: %s: list title. */
				esc_attr( sprintf( __( 'Refresh "%s" now', 'lab-reflist' ), get_the_title( $post ) ) ),
				esc_html__( 'Refresh now', 'lab-reflist' )
			);

			$actions['labrl_duplicate'] = sprintf(
				'<a href="%1$s" aria-label="%2$s">%3$s</a>',
				esc_url( $url ),
				/* translators: %s: list title. */
				esc_attr( sprintf( __( 'Duplicate "%s"', 'lab-reflist' ), get_the_title( $post ) ) ),
				esc_html__( 'Duplicate', 'lab-reflist' )
			);
		}
		return $actions;
	}

	/**
	 * "Refresh now" without JavaScript: refreshes, then returns to the list table with a notice.
	 * (With JavaScript, admin.js calls the REST endpoint instead and shows a spinner.)
	 */
	public static function refresh(): void {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( self::REFRESH . '_' . $post_id );
		if ( ! current_user_can( 'edit_post', $post_id ) || PostType::NAME !== get_post_type( $post_id ) ) {
			wp_die( esc_html__( 'You are not allowed to refresh this list.', 'lab-reflist' ), 403 );
		}
		Refresher::allow_long_request();
		$result = Refresher::refresh( $post_id, 'manual' );
		wp_safe_redirect(
			add_query_arg(
				array(
					'post_type'       => PostType::NAME,
					'labrl_refreshed' => $post_id,
					'labrl_state'     => 'ok' === $result['state'] ? 'ok' : 'error',
				),
				admin_url( 'edit.php' )
			)
		);
		exit;
	}

	/**
	 * Notice after a refresh without JavaScript.
	 */
	public static function refresh_notice(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only.
		if ( ! isset( $_GET['labrl_refreshed'], $_GET['labrl_state'] ) ) {
			return;
		}
		$post_id = absint( $_GET['labrl_refreshed'] );
		$ok      = 'ok' === sanitize_key( wp_unslash( $_GET['labrl_state'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$status = ResultStore::status( $post_id );
		if ( $ok ) {
			/* translators: %s: list title. */
			$message = sprintf( __( '"%s" was refreshed.', 'lab-reflist' ), get_the_title( $post_id ) );
		} else {
			/* translators: 1: list title, 2: error message. */
			$message = sprintf( __( '"%1$s" could not be refreshed: %2$s', 'lab-reflist' ), get_the_title( $post_id ), (string) ( $status['message'] ?? '' ) );
		}
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			$ok ? 'success' : 'error',
			esc_html( $message )
		);
	}

	/**
	 * Creates a draft copy of a list (settings only, no stored results) and opens it.
	 */
	public static function duplicate(): void {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( self::DUPLICATE . '_' . $post_id );
		$source = get_post( $post_id );
		if ( ! $source instanceof \WP_Post || PostType::NAME !== $source->post_type || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'You are not allowed to duplicate this list.', 'lab-reflist' ), 403 );
		}
		$new_id = wp_insert_post(
			array(
				'post_type'   => PostType::NAME,
				'post_status' => 'draft',
				/* translators: %s: original list title. */
				'post_title'  => sprintf( __( '%s (copy)', 'lab-reflist' ), $source->post_title ),
				'post_author' => get_current_user_id(),
			),
			true
		);
		if ( is_wp_error( $new_id ) ) {
			wp_die( esc_html( $new_id->get_error_message() ) );
		}
		$settings = get_post_meta( $post_id, ListSettings::META_KEY, true );
		if ( is_array( $settings ) ) {
			update_post_meta( $new_id, ListSettings::META_KEY, $settings );
		}
		wp_safe_redirect( admin_url( 'post.php?action=edit&post=' . $new_id ) );
		exit;
	}
}
