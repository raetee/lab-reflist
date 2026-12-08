<?php
/**
 * When a list is due for a refresh, and how long to wait after failures.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Refresh;

/**
 * Pure functions (no WordPress calls), so the rules are easy to test.
 */
final class Schedule {

	public const INTERVALS = array(
		'6h'     => 21600,
		'12h'    => 43200,
		'daily'  => 86400,
		'weekly' => 604800,
	);

	/** First wait after a failure, in seconds; doubles with each further failure. */
	public const BACKOFF_START = 900;

	/** Longest wait after repeated failures (7 days). */
	public const BACKOFF_MAX = 604800;

	/**
	 * Refresh interval in seconds.
	 *
	 * @param string $refresh      List setting ('inherit', '6h', …).
	 * @param string $site_default Site default interval.
	 */
	public static function interval( string $refresh, string $site_default ): int {
		$key = 'inherit' === $refresh ? $site_default : $refresh;
		return self::INTERVALS[ $key ] ?? self::INTERVALS['daily'];
	}

	/**
	 * Seconds to wait before retrying after $failures consecutive failures (1 → 15 min, 2 → 30 min, …).
	 *
	 * @param int $failures Consecutive failures (at least 1).
	 */
	public static function backoff( int $failures ): int {
		$failures = max( 1, min( 30, $failures ) );
		return (int) min( self::BACKOFF_MAX, self::BACKOFF_START * ( 2 ** ( $failures - 1 ) ) );
	}

	/**
	 * Whether the stored results are missing or were fetched with different settings.
	 *
	 * @param array<string, mixed> $meta Stored results meta (ResultStore::meta()).
	 * @param string               $hash Current ListSettings::fetch_hash().
	 */
	public static function needs_refresh( array $meta, string $hash ): bool {
		return ! isset( $meta['time'] ) || ( $meta['hash'] ?? '' ) !== $hash;
	}

	/**
	 * Time at which the list is next due. 0 means "now".
	 *
	 * A failing list waits for its back-off. Otherwise a list without results, or whose settings changed,
	 * is due now; else it is due one interval after the last successful refresh.
	 *
	 * @param array<string, mixed> $meta     Stored results meta.
	 * @param array<string, mixed> $status   Latest attempt (ResultStore::status()).
	 * @param string               $hash     Current ListSettings::fetch_hash().
	 * @param int                  $interval Interval in seconds.
	 */
	public static function next_due( array $meta, array $status, string $hash, int $interval ): int {
		if ( 'error' === ( $status['state'] ?? '' ) && (int) ( $status['next_attempt'] ?? 0 ) > 0 ) {
			return (int) $status['next_attempt'];
		}
		if ( self::needs_refresh( $meta, $hash ) ) {
			return 0;
		}
		return (int) $meta['time'] + $interval;
	}
}
