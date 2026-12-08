<?php

namespace MediaWiki\Extension\UnlinkedWikibase\Test;

use MediaWiki\Extension\Scribunto\Engines\LuaCommon\LuaEngine;
use MediaWiki\Extension\Scribunto\Tests\Engines\LuaCommon\LuaStandaloneTestBase;
use MediaWiki\Extension\UnlinkedWikibase\UnlinkedWikibaseLuaLibrary;
use MockHttpTrait;

/**
 * @covers \MediaWiki\Extension\UnlinkedWikibase\UnlinkedWikibaseLuaLibrary
 */
class UnlinkedWikibaseLuaLibraryTest extends LuaStandaloneTestBase {
	use MockHttpTrait;

	/**
	 * @dataProvider provideZeroIndexed
	 */
	public function testZeroIndexed( array $in, array $out ) {
		$engine = $this->createMock( LuaEngine::class );
		$lib = new UnlinkedWikibaseLuaLibrary( $engine );
		$this->assertSame( $out, $lib->arrayConvertToOneIndex( $in ) );
	}

	public static function provideZeroIndexed() {
		return [
			'simple' => [
				[ 0 => 'a', 1 => 'b' ],
				[ 1 => 'a', 2 => 'b' ],
			],
			'not 0 indexed 1' => [
				[ 'c' => [ 1 => 'd' ], 1 => 'b' ],
				[ 'c' => [ 1 => 'd' ], 1 => 'b' ],
			],
			'not 0 indexed 2' => [
				[ 'c' => [ 'd' => 'e', 0 => 'f' ], 1 => 'b' ],
				[ 'c' => [ 'd' => 'e', 1 => 'f' ], 1 => 'b' ],
			],
		];
	}

	public function testGetEntity(): void {
		$this->installMockHttp( function ( $url ) {
			preg_match( '/(Q[0-9]+)/', $url, $matches );
			return $this->makeFakeHttpRequest( json_encode( [
				'entities' => [ [ 'id' => $matches[1] ?? null ] ],
			] ) );
		} );

		$lib = new UnlinkedWikibaseLuaLibrary( $this->getEngine() );
		$good = $lib->getEntity( 'Q42' );
		$this->assertSame( 'Q42', $good[0]['id'] );
		$this->assertSame( [ null ], $lib->getEntity( 'badQ42' ) );
		$this->assertSame( [ null ], $lib->getEntity( 'Q42bad' ) );
		$this->assertSame( [ null ], $lib->getEntity( 'Q0' ) );
		$this->assertSame( [ null ], $lib->getEntity( '' ) );
	}
}
