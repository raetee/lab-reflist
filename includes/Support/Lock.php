<?php
/**
 * A simple lock stored as an option, so two refreshes of the same list (or two cron runs) do not overlap.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Support;

/**
 * Best effort: add_option() fails when the option already exists, which covers the realistic case of
 * two overlapping requests. A lock older than its time-to-live is treated as abandoned (e.g. PHP was
 * stopped mid-refresh) and taken over.
 */
final class Lock {

	private const PREFIX = 'labrl_lock_';

	/**
	 * Takes the lock.
	 *
	 * @param string $name Lock name.
	 * @param int    $ttl  Seconds after which the lock is considered abandoned.
	 * @return bool Whether the lock was taken.
	 */
	public static function acquire( string $name, int $ttl ): bool {
		$option = self::PREFIX . $name;
		if ( add_option( $option, time() + $ttl, '', false ) ) {
			return true;
		}
		if ( (int) get_option( $option ) > time() ) {
			return false;
		}
		delete_option( $option );
		return add_option( $option, time() + $ttl, '', false );
	}

	/**
	 * Releases the lock.
	 *
	 * @param string $name Lock name.
	 */
	public static function release( string $name ): void {
		delete_option( self::PREFIX . $name );
	}
}
