<?php
/**
 * Background refreshes with WP-Cron: an hourly check for due lists, and one-off refreshes.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Cron;

use LabReflist\Admin\PostType;
use LabReflist\Refresh\Refresher;
use LabReflist\Refresh\Schedule;
use LabReflist\Storage\ResultStore;
use LabReflist\Support\Lock;
use LabReflist\Support\Options;

/**
 * WP-Cron runs only when the site gets visits; a low-traffic site can call wp-cron.php from a real
 * server cron job. Each run refreshes at most a few lists, so it stays short.
 */
final class Runner {

	public const HOOK        = 'labrl_refresh_due';
	public const SINGLE_HOOK = 'labrl_refresh_list';

	/** Option with the time of the last hourly run, for diagnostics. */
	public const LAST_RUN_OPTION = 'labrl_last_cron';

	/** Lists refreshed per run at most. */
	private const MAX_PER_RUN = 5;

	/** Stop starting new refreshes after this many seconds. */
	private const TIME_BUDGET = 120;

	/**
	 * Schedules the hourly event if it is missing (on activation and on admin page loads).
	 */
	public static function schedule(): void {
		if ( false === wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'hourly', self::HOOK );
		}
	}

	/**
	 * Removes all of the plugin's scheduled events (on deactivation).
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
		wp_unschedule_hook( self::SINGLE_HOOK );
	}

	/**
	 * Schedules a one-off refresh of a list. If one is already scheduled for later, it is moved earlier.
	 *
	 * @param int $post_id List post id.
	 * @param int $delay   Seconds from now.
	 */
	public static function schedule_single( int $post_id, int $delay = 0 ): void {
		$args     = array( $post_id );
		$when     = time() + $delay;
		$existing = wp_next_scheduled( self::SINGLE_HOOK, $args );
		if ( false !== $existing && $existing <= $when ) {
			return;
		}
		if ( false !== $existing ) {
			wp_unschedule_event( $existing, self::SINGLE_HOOK, $args );
		}
		wp_schedule_single_event( $when, self::SINGLE_HOOK, $args );
	}

	/**
	 * Hourly run: refreshes the published lists that are due, most overdue first.
	 */
	public static function run(): void {
		if ( ! Lock::acquire( 'cron', 15 * MINUTE_IN_SECONDS ) ) {
			return;
		}
		try {
			update_option( self::LAST_RUN_OPTION, time(), false );
			$start = time();
			$done  = 0;
			foreach ( self::due_lists( time() ) as $post_id ) {
				if ( $done >= self::MAX_PER_RUN || time() - $start > self::TIME_BUDGET ) {
					break;
				}
				Refresher::refresh( $post_id, 'cron' );
				++$done;
			}
		} finally {
			Lock::release( 'cron' );
		}
	}

	/**
	 * One-off run for one list (after a save, or when a page shows a list that has no results yet).
	 * Skipped if the list was refreshed with its current settings in the meantime.
	 *
	 * @param mixed $post_id List post id.
	 */
	public static function run_single( $post_id ): void {
		$post_id = (int) $post_id;
		if ( Schedule::needs_refresh( ResultStore::meta( $post_id ), PostType::settings( $post_id )->fetch_hash() ) ) {
			Refresher::refresh( $post_id, 'scheduled' );
		}
	}

	/**
	 * Ids of published lists that are due, most overdue first.
	 *
	 * @param int $now Current time.
	 * @return array<int>
	 */
	public static function due_lists( int $now ): array {
		$default = (string) Options::get( 'default_refresh' );
		$due     = array();
		foreach ( self::published_ids() as $id ) {
			$settings = PostType::settings( $id );
			$next     = Schedule::next_due(
				ResultStore::meta( $id ),
				ResultStore::status( $id ),
				$settings->fetch_hash(),
				Schedule::interval( (string) $settings->get( 'refresh' ), $default )
			);
			if ( $next <= $now ) {
				$due[ $id ] = $next;
			}
		}
		asort( $due );
		return array_keys( $due );
	}

	/**
	 * Ids of all published lists, fetched 100 at a time.
	 *
	 * @return array<int>
	 */
	private static function published_ids(): array {
		$all  = array();
		$page = 1;
		do {
			$ids = get_posts(
				array(
					'post_type'   => PostType::NAME,
					'post_status' => 'publish',
					'fields'      => 'ids',
					'numberposts' => 100,
					'paged'       => $page,
					'orderby'     => 'ID',
					'order'       => 'ASC',
				)
			);

			$all   = array_merge( $all, array_map( 'intval', $ids ) );
			$full  = 100 === count( $ids );
			$page += 1;
		} while ( $full && $page <= 50 );
		return $all;
	}

	/**
	 * When a list will next be refreshed automatically (approximately: the hourly check may add up to an
	 * hour). 0 when due now; null for unpublished lists.
	 *
	 * @param int $post_id List post id.
	 */
	public static function next_refresh( int $post_id ): ?int {
		if ( 'publish' !== get_post_status( $post_id ) ) {
			return null;
		}
		$settings = PostType::settings( $post_id );
		return Schedule::next_due(
			ResultStore::meta( $post_id ),
			ResultStore::status( $post_id ),
			$settings->fetch_hash(),
			Schedule::interval( (string) $settings->get( 'refresh' ), (string) Options::get( 'default_refresh' ) )
		);
	}
}
