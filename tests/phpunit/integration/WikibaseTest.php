<?php

namespace MediaWiki\Extension\UnlinkedWikibase\Tests;

use MediaWiki\Extension\UnlinkedWikibase\Hooks;
use MediaWiki\Extension\UnlinkedWikibase\Wikibase;
use MediaWiki\JobQueue\JobQueueGroup;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Title\Title;
use MediaWikiIntegrationTestCase;
use MockHttpTrait;
use Wikimedia\ObjectCache\BagOStuff;
use Wikimedia\ObjectCache\HashBagOStuff;
use Wikimedia\ObjectCache\WANObjectCache;

/**
 * @covers \MediaWiki\Extension\UnlinkedWikibase\Wikibase
 * @group UnlinkedWikibase
 * @group Database
 */
class WikibaseTest extends MediaWikiIntegrationTestCase {
	use MockHttpTrait;

	public function testFetchWithoutCache(): void {
		// No job should be pushed to the queue.
		$jobQueueGroup = $this->createMock( JobQueueGroup::class );
		$jobQueueGroup->expects( $this->never() )
			->method( 'lazyPush' );

		// One request should be made.
		$this->installMockHttp( $this->makeFakeHttpRequest( '[ "test data" ]' ) );

		// Run the fetch.
		$services = $this->getServiceContainer();
		$wikibase = new Wikibase(
			$services->getMainConfig(),
			$services->getHttpRequestFactory(),
			$services->getMainWANObjectCache(),
			$services->getContentLanguage(),
			$services->getLanguageFallback(),
			$jobQueueGroup,
			false
		);
		$data = $wikibase->fetch( 'https://example.org/', 500 );

		// The data was returned.
		$this->assertSame( [ "test data" ], $data );
	}

	public function testFetchWithCache(): void {
		// One job should be queued.
		$jobQueueGroup = $this->createMock( JobQueueGroup::class );
		$jobQueueGroup->expects( $this->once() )
			->method( 'lazyPush' );

		// No requests should be made.
		$this->installMockHttp( [] );

		// Run the fetch.
		$cache = $this->makeCache( BagOStuff::QOS_DURABILITY_RDBMS );
		$services = $this->getServiceContainer();
		$wikibase = new Wikibase(
			$services->getMainConfig(),
			$services->getHttpRequestFactory(),
			$cache,
			$services->getContentLanguage(),
			$services->getLanguageFallback(),
			$jobQueueGroup,
			true
		);
		$data = $wikibase->fetch( 'https://example.org/', 500 );

		// No data was returned.
		$this->assertSame( [], $data );
	}

	public function testEntityUsageIsRecordedPerEntity(): void {
		$jobs = [];
		$wikibase = $this->makeWikibase( $jobs );
		$page = Title::makeTitle( NS_MAIN, 'Parsed_twice' );
		$outputs = [];
		// The same service parses the same page twice (as in a job runner), using the entities in a different order.
		foreach ( [ [ 'Q1', 'Q2' ], [ 'Q2', 'Q1', 'Q2', 'Q3' ] ] as $ids ) {
			$parser = $this->getServiceContainer()->getParserFactory()->create();
			$parser->startExternalParse( $page, ParserOptions::newFromAnon(), $parser::OT_HTML );
			foreach ( $ids as $id ) {
				$wikibase->getEntity( $parser, $id );
			}
			$outputs[] = $parser->getOutput()->getPageProperties();
		}
		$prefix = Hooks::PAGE_PROP_ENTITIES_USED_PREFIX;
		$this->assertSame( [ $prefix . 'Q1' => 'Q1', $prefix . 'Q2' => 'Q2' ], $outputs[0] );
		$this->assertEqualsCanonicalizing(
			[ $prefix . 'Q1' => 'Q1', $prefix . 'Q2' => 'Q2', $prefix . 'Q3' => 'Q3' ],
			$outputs[1]
		);
	}

	/**
	 * Make a Wikibase service with a durable cache that records pushed jobs.
	 */
	private function makeWikibase( array &$jobs ): Wikibase {
		$jobQueueGroup = $this->createMock( JobQueueGroup::class );
		$record = static function ( $j ) use ( &$jobs ) {
			foreach ( is_array( $j ) ? $j : [ $j ] as $job ) {
				$jobs[] = $job;
			}
		};
		$jobQueueGroup->method( 'lazyPush' )->willReturnCallback( $record );
		$jobQueueGroup->method( 'push' )->willReturnCallback( $record );
		$this->installMockHttp( [] );
		$services = $this->getServiceContainer();
		return new Wikibase(
			$services->getMainConfig(),
			$services->getHttpRequestFactory(),
			$this->makeCache( BagOStuff::QOS_DURABILITY_RDBMS ),
			$services->getContentLanguage(),
			$services->getLanguageFallback(),
			$jobQueueGroup,
			true
		);
	}

	/**
	 * Make an (in-process) cache object with a faked QoS.
	 *
	 * @param int $qos
	 *
	 * @return WANObjectCache
	 */
	private function makeCache( int $qos ): WANObjectCache {
		return new class( $qos ) extends WANObjectCache {
			private int $qos;

			public function __construct( int $qos ) {
				parent::__construct( [ 'cache' => new HashBagOStuff() ] );
				$this->qos = $qos;
			}

			public function getQoS( $flag ) {
				if ( $flag === BagOStuff::ATTR_DURABILITY ) {
					return $this->qos;
				}
				return parent::getQoS( $flag );
			}
		};
	}

}
