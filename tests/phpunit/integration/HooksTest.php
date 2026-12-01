<?php

namespace MediaWiki\Extension\UnlinkedWikibase\Test;

use MediaWiki\Content\WikitextContent;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Title\Title;
use MediaWikiIntegrationTestCase;
use MockHttpTrait;

/**
 * @covers MediaWiki\Extension\UnlinkedWikibase\Hooks
 * @group Database
 */
class HooksTest extends MediaWikiIntegrationTestCase {

	use MockHttpTrait;

	public function testEntityUsageIsSavedToProperties() {
		$this->installMockHttp( function ( $url ) {
			preg_match( '/(Q[0-9]+)/', $url, $matches );
			return $this->makeFakeHttpRequest( json_encode( [
				'entities' => [ [ 'id' => $matches[1] ?? null ] ],
			] ) );
		} );
		$this->overrideConfigValue( 'UnlinkedWikibaseSitelinkSuffix', null );

		$this->editPage( 'Module:Test', '
		local p = {}
		p.main = function ( frame )
			mw.ext.UnlinkedWikibase.getEntity( frame.args[1] );
		end
		return p
		' );

		$entityPage = $this->editPage( 'Entity page', '{{#unlinkedwikibase:|id=Q123}}' );
		$this->assertSame( 2, $entityPage->getValue()['revision-record']->getId() );
		$page1 = $this->editPage( 'Query page 1', '{{#invoke:test|main|Q123}}{{#invoke:test|main|Q456}}' );
		$this->assertSame( 3, $page1->getValue()['revision-record']->getId() );
		$page2 = $this->editPage( 'Query page 2', '{{#invoke:test|main|Q123}}' );
		$this->assertSame( 4, $page2->getValue()['revision-record']->getId() );
		$this->newSelectQueryBuilder()
			->select( [ 'pp_page', 'pp_propname', 'pp_value' ] )
			->from( 'page_props' )
			->assertResultSet( [
				[ '2', 'unlinkedwikibase_id', 'Q123' ],
				[ '3', 'unlinkedwikibase_entities_used_Q123', 'Q123' ],
				[ '3', 'unlinkedwikibase_entities_used_Q456', 'Q456' ],
				[ '4', 'unlinkedwikibase_entities_used_Q123', 'Q123' ],
			] );
	}

	/**
	 * Parsoid parses each transclusion separately and merges the metadata, so the recorded entity usage must not
	 * depend on state of the parser output.
	 */
	public function testEntityUsageWithParsoid() {
		$this->installMockHttp( function ( $url ) {
			preg_match( '/(Q[0-9]+)/', $url, $matches );
			return $this->makeFakeHttpRequest( json_encode( [
				'entities' => [ [ 'id' => $matches[1] ?? null ] ],
			] ) );
		} );
		$this->overrideConfigValue( 'UnlinkedWikibaseSitelinkSuffix', null );
		$this->editPage( 'Module:Test', '
		local p = {}
		p.main = function ( frame )
			mw.ext.UnlinkedWikibase.getEntity( frame.args[1] );
		end
		return p
		' );

		$options = ParserOptions::newFromAnon();
		$options->setUseParsoid();
		$output = $this->getServiceContainer()->getContentRenderer()->getParserOutput(
			new WikitextContent( '{{#invoke:test|main|Q123}}{{#invoke:test|main|Q456}}{{#invoke:test|main|Q123}}' ),
			Title::makeTitle( NS_MAIN, 'Parsoid page' ),
			null,
			$options
		);
		$this->assertEqualsCanonicalizing(
			[
				'unlinkedwikibase_entities_used_Q123' => 'Q123',
				'unlinkedwikibase_entities_used_Q456' => 'Q456',
			],
			$output->getPageProperties()
		);
	}

}
