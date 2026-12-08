<?php
/**
 * Refreshes one list: fetch, process, and save the results only if the fetch succeeded.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Refresh;

use LabReflist\Admin\PostType;
use LabReflist\Cache\HtmlCache;
use LabReflist\Http\HttpError;
use LabReflist\Sources\SourceError;
use LabReflist\Sources\SourceRegistry;
use LabReflist\Storage\ResultStore;
use LabReflist\Support\Lock;
use LabReflist\Support\Options;

/**
 * The one rule that matters most: a failed refresh never replaces good stored results. Failures are
 * recorded in the list's status, with a growing wait before the next automatic attempt.
 *
 * Results are also kept (and the list flagged) when a new fetch looks wrong while good results exist:
 * PubMed ignored some query terms, or the search suddenly returned nothing.
 */
final class Refresher {

	/** Seconds after which a refresh lock is considered abandoned. */
	private const LOCK_TTL = 600;

	/** Option with the latest success/error per source, for the diagnostics panel. */
	public const SOURCE_STATUS_OPTION = 'labrl_source_status';

	/**
	 * Refreshes a list.
	 *
	 * @param int                 $post_id  List post id.
	 * @param string              $trigger  What started it: save, manual, cron, scheduled.
	 * @param SourceRegistry|null $registry Sources (for tests); built from the settings when null.
	 * @return array<string, mixed> The new status: state (ok|error|busy), message, count, kept.
	 */
	public static function refresh( int $post_id, string $trigger, ?SourceRegistry $registry = null ): array {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || PostType::NAME !== $post->post_type || 'trash' === $post->post_status ) {
			return array(
				'state'   => 'error',
				'message' => __( 'This list does not exist.', 'lab-reflist' ),
			);
		}
		if ( ! Lock::acquire( 'list_' . $post_id, self::LOCK_TTL ) ) {
			return array(
				'state'   => 'busy',
				'message' => __( 'This list is already being refreshed. Try again in a minute.', 'lab-reflist' ),
			);
		}
		try {
			return self::run( $post_id, $trigger, $registry );
		} finally {
			Lock::release( 'list_' . $post_id );
		}
	}

	/**
	 * The refresh itself (lock held).
	 *
	 * @param int                 $post_id  List post id.
	 * @param string              $trigger  Trigger.
	 * @param SourceRegistry|null $registry Sources.
	 * @return array<string, mixed>
	 */
	private static function run( int $post_id, string $trigger, ?SourceRegistry $registry ): array {
		$settings = PostType::settings( $post_id );
		if ( '' === trim( (string) $settings->get( 'query' ) ) ) {
			return self::fail( $post_id, $trigger, '', __( 'The query is empty.', 'lab-reflist' ) );
		}

		if ( null === $registry ) {
			$options  = Options::all();
			$registry = SourceRegistry::create( Options::contact_email(), (string) $options['ncbi_api_key'], (int) $options['http_timeout'] );
		}
		$source = $registry->get( (string) $settings->get( 'source' ) );

		try {
			$outcome = Fetcher::run( $settings, $source );
		} catch ( HttpError | SourceError $e ) {
			$message = wp_specialchars_decode( $e->getMessage() );
			self::record_source( $source->id(), $message );
			return self::fail( $post_id, $trigger, $source->id(), $message );
		}
		self::record_source( $source->id(), '' );

		$had_results = ResultStore::has_results( $post_id );
		if ( $had_results && $outcome->unreliable ) {
			return self::fail(
				$post_id,
				$trigger,
				$source->id(),
				__( 'PubMed ignored part of the query, so the previous results were kept. Check the query with "Test query".', 'lab-reflist' ),
				$outcome->warnings
			);
		}
		if ( $had_results && array() === $outcome->records && array() !== ResultStore::records( $post_id ) ) {
			return self::fail(
				$post_id,
				$trigger,
				$source->id(),
				__( 'The search returned no results, so the previous results were kept.', 'lab-reflist' ),
				$outcome->warnings
			);
		}

		$now = time();
		ResultStore::save(
			$post_id,
			$outcome->records,
			array(
				'time'       => $now,
				'hash'       => $settings->fetch_hash(),
				'source'     => $source->id(),
				'total_hits' => $outcome->total_hits,
				'count'      => count( $outcome->records ),
				'query_sent' => $outcome->query_sent,
				'web_url'    => $outcome->web_url,
				'stats'      => $outcome->stats,
			)
		);
		$status = array(
			'state'        => 'ok',
			'time'         => $now,
			'trigger'      => $trigger,
			'message'      => '',
			'warnings'     => $outcome->warnings,
			'failures'     => 0,
			'next_attempt' => 0,
		);
		ResultStore::save_status( $post_id, $status );
		HtmlCache::flush_list( $post_id );

		return array_merge(
			$status,
			array(
				'count' => count( $outcome->records ),
				'kept'  => false,
			)
		);
	}

	/**
	 * Asks PHP for up to two minutes (Europe PMC can take half a minute per page). Some hosts ignore
	 * this; then a long refresh fails and the next automatic attempt tries again.
	 */
	public static function allow_long_request(): void {
		if ( function_exists( 'set_time_limit' ) && false === strpos( (string) ini_get( 'disable_functions' ), 'set_time_limit' ) ) {
			set_time_limit( 120 );
		}
	}

	/**
	 * Records a failed attempt. Stored results are left untouched.
	 *
	 * @param int           $post_id   List post id.
	 * @param string        $trigger   Trigger.
	 * @param string        $source_id Source id, or "".
	 * @param string        $message   Plain-text reason.
	 * @param array<string> $warnings  Warnings from the fetch, if any.
	 * @return array<string, mixed>
	 */
	private static function fail( int $post_id, string $trigger, string $source_id, string $message, array $warnings = array() ): array {
		$previous = ResultStore::status( $post_id );
		$failures = (int) ( $previous['failures'] ?? 0 ) + 1;
		$now      = time();
		$status   = array(
			'state'        => 'error',
			'time'         => $now,
			'trigger'      => $trigger,
			'source'       => $source_id,
			'message'      => $message,
			'warnings'     => $warnings,
			'failures'     => $failures,
			'next_attempt' => $now + Schedule::backoff( $failures ),
		);
		ResultStore::save_status( $post_id, $status );
		return array_merge(
			$status,
			array(
				'count' => count( ResultStore::records( $post_id ) ),
				'kept'  => ResultStore::has_results( $post_id ),
			)
		);
	}

	/**
	 * Remembers the latest success or error per source, for the diagnostics panel.
	 *
	 * @param string $source_id Source id.
	 * @param string $error     Error message, or "" for success.
	 */
	private static function record_source( string $source_id, string $error ): void {
		$all   = get_option( self::SOURCE_STATUS_OPTION, array() );
		$all   = is_array( $all ) ? $all : array();
		$entry = is_array( $all[ $source_id ] ?? null ) ? $all[ $source_id ] : array();
		if ( '' === $error ) {
			$entry['last_ok'] = time();
		} else {
			$entry['last_error']      = $error;
			$entry['last_error_time'] = time();
		}
		$all[ $source_id ] = $entry;
		update_option( self::SOURCE_STATUS_OPTION, $all, false );
	}
}
