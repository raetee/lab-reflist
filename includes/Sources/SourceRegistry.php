<?php
/**
 * Creates source adapters from plugin settings.
 *
 * @package LabReflist
 */

declare(strict_types=1);

namespace LabReflist\Sources;

use LabReflist\Http\Client;
use LabReflist\Http\ClientInterface;

/**
 * Registry of available sources. The first registered source is the default.
 */
final class SourceRegistry {

	/**
	 * Registered sources by id.
	 *
	 * @var array<string, SourceInterface>
	 */
	private array $sources = array();

	/**
	 * Registers a source.
	 *
	 * @param SourceInterface $source Source.
	 */
	public function add( SourceInterface $source ): void {
		$this->sources[ $source->id() ] = $source;
	}

	/**
	 * Returns a source by id, or the default source for an unknown id.
	 *
	 * @param string $id Source id.
	 */
	public function get( string $id ): SourceInterface {
		return $this->sources[ $id ] ?? $this->sources[ array_key_first( $this->sources ) ];
	}

	/**
	 * Id => label, for select boxes.
	 *
	 * @return array<string, string>
	 */
	public function choices(): array {
		return array_map( static fn( SourceInterface $s ): string => $s->label(), $this->sources );
	}

	/**
	 * The standard registry: Europe PMC (default) and PubMed.
	 *
	 * @param string               $email   Contact email.
	 * @param string               $api_key NCBI API key.
	 * @param int                  $timeout HTTP timeout in seconds.
	 * @param ClientInterface|null $client  Override for tests.
	 */
	public static function create( string $email, string $api_key = '', int $timeout = 30, ?ClientInterface $client = null ): self {
		$client ??= new Client( Client::user_agent( home_url( '/' ), $email ), $timeout );
		$registry = new self();
		$registry->add( new EuropePmcSource( $client ) );
		$registry->add( new PubMedSource( $client, $email, $api_key ) );
		return $registry;
	}
}
