<?php
/**
 * Reads and writes a list's stored ("last known good") results and refresh status in post meta.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Storage;

use LabReflist\Model\Record;

/**
 * Three meta keys per list:
 * - RESULTS: the records, as arrays (written only after a successful refresh);
 * - META:    details of that successful refresh (time, hits, query, warnings);
 * - STATUS:  the outcome of the latest attempt (ok / error and message), written every time.
 */
final class ResultStore {

	public const RESULTS = '_labrl_results';
	public const META    = '_labrl_results_meta';
	public const STATUS  = '_labrl_status';

	/**
	 * Stored records.
	 *
	 * @param int $post_id List post id.
	 * @return array<Record>
	 */
	public static function records( int $post_id ): array {
		$stored = get_post_meta( $post_id, self::RESULTS, true );
		if ( ! is_array( $stored ) ) {
			return array();
		}
		$records = array();
		foreach ( $stored as $row ) {
			if ( is_array( $row ) && isset( $row['uid'] ) ) {
				$records[] = Record::from_array( $row );
			}
		}
		return $records;
	}

	/**
	 * Whether the list has ever been refreshed successfully.
	 *
	 * @param int $post_id List post id.
	 */
	public static function has_results( int $post_id ): bool {
		return is_array( get_post_meta( $post_id, self::RESULTS, true ) );
	}

	/**
	 * Details of the last successful refresh.
	 *
	 * @param int $post_id List post id.
	 * @return array<string, mixed>
	 */
	public static function meta( int $post_id ): array {
		$meta = get_post_meta( $post_id, self::META, true );
		return is_array( $meta ) ? $meta : array();
	}

	/**
	 * Latest refresh attempt: array with 'state' ('ok'|'error'), 'time' and 'message', or empty.
	 *
	 * @param int $post_id List post id.
	 * @return array<string, mixed>
	 */
	public static function status( int $post_id ): array {
		$status = get_post_meta( $post_id, self::STATUS, true );
		return is_array( $status ) ? $status : array();
	}

	/**
	 * Saves successful results.
	 *
	 * @param int                  $post_id List post id.
	 * @param array<Record>        $records Records.
	 * @param array<string, mixed> $meta    Refresh details.
	 */
	public static function save( int $post_id, array $records, array $meta ): void {
		update_post_meta( $post_id, self::RESULTS, array_map( static fn( Record $r ): array => $r->to_array(), $records ) );
		update_post_meta( $post_id, self::META, $meta );
	}

	/**
	 * Saves the outcome of a refresh attempt. Never touches the stored results.
	 *
	 * @param int                  $post_id List post id.
	 * @param array<string, mixed> $status  Status.
	 */
	public static function save_status( int $post_id, array $status ): void {
		update_post_meta( $post_id, self::STATUS, $status );
	}

	/**
	 * Compares fresh records with stored ones, by uid.
	 *
	 * @param array<Record> $stored Stored records.
	 * @param array<Record> $fresh  New records.
	 * @return array{new: array<Record>, removed: array<Record>}
	 */
	public static function diff( array $stored, array $fresh ): array {
		$index = static function ( array $records ): array {
			$out = array();
			foreach ( $records as $record ) {
				$out[ $record->uid ] = $record;
			}
			return $out;
		};

		$old = $index( $stored );
		$new = $index( $fresh );
		return array(
			'new'     => array_values( array_diff_key( $new, $old ) ),
			'removed' => array_values( array_diff_key( $old, $new ) ),
		);
	}
}
