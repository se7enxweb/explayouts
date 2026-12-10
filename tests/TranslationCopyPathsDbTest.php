<?php
/**
 * Translation rows follow a block through every copy, remove and publish path, on a throwaway database.
 *
 * Run: EXP_TEST_DB_USER=... EXP_TEST_DB_PASSWORD=... php vendor/bin/phpunit --no-coverage --group database extension/explayouts/tests/TranslationCopyPathsDbTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/fixtures/explayoutsdatabasetestcase.php';

#[Group( 'database' )]
class TranslationCopyPathsDbTest extends expLayoutsDatabaseTestCase
{
    private static int $counter = 0;

    protected function tearDown(): void
    {
        expLayoutsPublishHooks::removeListeners();
        parent::tearDown();
    }

    private function layoutService(): expLayoutsCoreLayoutService
    {
        return new expLayoutsCoreLayoutService();
    }

    private function blockService(): expLayoutsCoreBlockService
    {
        return new expLayoutsCoreBlockService();
    }

    /** A draft layout with one zone and one block that has a title and an eng-GB translation of it. @return array [layout, zone, block] */
    private function draftWithBlock( string $mainLanguage = 'ger-DE' ): array
    {
        $layout = $this->layoutService()->create( 'paths' . ++self::$counter, 'Paths' );
        $layout->setAttribute( 'main_language_code', $mainLanguage );
        $layout->store();
        $zone = expLayoutsZone::create( (int)$layout->attribute( 'id' ), 'main', 1 );
        $zone->store();
        $block = $this->blockService()->create( (int)$zone->attribute( 'id' ), (int)$layout->attribute( 'id' ), 'hero' );
        $block->setAttribute( 'status', 1 );
        $block->store();
        expLayoutsBlockParameter::set( (int)$block->attribute( 'id' ), 'title', 'Der Königstuhl' );
        expLayoutsBlockParameterTranslation::set( (int)$block->attribute( 'id' ), 'title', 'eng-GB', 'The Königstuhl', sha1( 'Der Königstuhl' ) );
        return array( $layout, $zone, $block );
    }

    /** A published layout (and its first block) made through the service. @return array [published layout, published block] */
    private function publishedWithBlock(): array
    {
        list( $layout ) = $this->draftWithBlock();
        $published = $this->layoutService()->publish( (int)$layout->attribute( 'id' ) );
        $this->assertNotFalse( $published );
        $blocks = $this->blocksOf( $published );
        $this->assertCount( 1, $blocks );
        return array( $published, $blocks[0] );
    }

    /** @return expLayoutsBlock[] */
    private function blocksOf( expLayoutsLayout $layout ): array
    {
        $blocks = array();
        foreach ( expLayoutsZone::fetchByLayout( (int)$layout->attribute( 'id' ), (int)$layout->attribute( 'status' ) ) as $zone )
            foreach ( expLayoutsBlock::fetchByZone( (int)$zone->attribute( 'id' ), (int)$layout->attribute( 'status' ) ) as $block )
                $blocks[] = $block;
        return $blocks;
    }

    private function rowCount( int $blockId ): int
    {
        $rows = eZDB::instance()->arrayQuery( "SELECT COUNT(*) AS c FROM explayouts_block_parameter_translation WHERE block_id = $blockId" );
        return (int)$rows[0]['c'];
    }

    public function testAFailingPublishListenerDoesNotStopTheLaterOnes(): void
    {
        $calls = 0;
        expLayoutsPublishHooks::addListener( function () { throw new RuntimeException( 'boom' ); } );
        expLayoutsPublishHooks::addListener( function () use ( &$calls ) { $calls++; } );

        expLayoutsPublishHooks::published( new expLayoutsLayout() );

        $this->assertSame( 1, $calls );
    }

    public function testDraftCopiesTranslations(): void
    {
        list( $published, $block ) = $this->publishedWithBlock();
        $draft = $this->layoutService()->createDraft( (int)$published->attribute( 'id' ) );

        $draftBlocks = $this->blocksOf( $draft );
        $this->assertCount( 1, $draftBlocks );
        $rows = expLayoutsBlockParameterTranslation::fetchByBlockAndLanguage( (int)$draftBlocks[0]->attribute( 'id' ), 'eng-GB' );
        $this->assertSame( 'The Königstuhl', $rows['title']->attribute( 'value' ) );
        $this->assertSame( 'ger-DE', (string)$draft->attribute( 'main_language_code' ) );
    }

    public function testCopyKeepsStatusFields(): void
    {
        list( $layout, , $block ) = $this->draftWithBlock();
        $row = expLayoutsBlockParameterTranslation::set( (int)$block->attribute( 'id' ), 'title', 'eng-GB', 'The Königstuhl', 'hash-one' );
        $row->setAttribute( 'outdated', 1 );
        $row->store();

        $copy = $this->blockService()->copy( $block );
        $copied = expLayoutsBlockParameterTranslation::fetchByBlockAndLanguage( (int)$copy->attribute( 'id' ), 'eng-GB' );
        $this->assertSame( 1, (int)$copied['title']->attribute( 'outdated' ) );
        $this->assertSame( 'hash-one', $copied['title']->attribute( 'source_hash' ) );
    }

    public function testTranslationSavedOnADraft(): void
    {
        list( $published ) = $this->publishedWithBlock();
        $draft = $this->layoutService()->createDraft( (int)$published->attribute( 'id' ) );
        $draftBlocks = $this->blocksOf( $draft );
        expLayoutsBlockParameterTranslation::set( (int)$draftBlocks[0]->attribute( 'id' ), 'title', 'eng-GB', 'The Old Bridge', 'x' );

        $rows = expLayoutsBlockParameterTranslation::fetchByLayout( (int)$published->attribute( 'id' ), 2, 'eng-GB' );
        $this->assertCount( 1, $rows );
        $this->assertSame( 'The Königstuhl', current( $rows )['title']->attribute( 'value' ) );
    }

    public function testPublishPathBCarriesTranslationsAndMainLanguage(): void
    {
        list( $published ) = $this->publishedWithBlock();
        $publishedId = (int)$published->attribute( 'id' );
        $draft = $this->layoutService()->createDraft( $publishedId );
        $draftId = (int)$draft->attribute( 'id' );
        $draft->setAttribute( 'main_language_code', 'eng-GB' );
        $draft->store();
        $draftBlocks = $this->blocksOf( $draft );
        expLayoutsBlockParameterTranslation::set( (int)$draftBlocks[0]->attribute( 'id' ), 'title', 'eng-GB', 'The Old Bridge', 'y' );

        $calls = array();
        expLayoutsPublishHooks::addListener( function ( expLayoutsLayout $layout ) use ( &$calls ) {
            $calls[] = $layout;
        } );
        $result = $this->layoutService()->publish( $draftId );

        $this->assertSame( $publishedId, (int)$result->attribute( 'id' ) );
        $this->assertSame( 'eng-GB', (string)expLayoutsLayout::fetch( $publishedId )->attribute( 'main_language_code' ) );
        $rows = expLayoutsBlockParameterTranslation::fetchByLayout( $publishedId, 2, 'eng-GB' );
        $this->assertSame( 'The Old Bridge', current( $rows )['title']->attribute( 'value' ) );
        $this->assertEmpty( expLayoutsLayout::fetch( $draftId ) );
        $this->assertCount( 1, $calls );
        $this->assertSame( $publishedId, (int)$calls[0]->attribute( 'id' ) );
    }

    public function testPublishPathAKeepsTranslations(): void
    {
        list( $layout, , $block ) = $this->draftWithBlock( 'eng-GB' );
        $calls = array();
        expLayoutsPublishHooks::addListener( function ( expLayoutsLayout $l ) use ( &$calls ) {
            $calls[] = $l;
        } );

        $layout->publish();

        $row = expLayoutsLayout::fetch( (int)$layout->attribute( 'id' ) );
        $this->assertSame( 2, (int)$row->attribute( 'status' ) );
        $this->assertSame( 'eng-GB', (string)$row->attribute( 'main_language_code' ) );
        $rows = expLayoutsBlockParameterTranslation::fetchByLayout( (int)$layout->attribute( 'id' ), 2, 'eng-GB' );
        $this->assertSame( 'The Königstuhl', current( $rows )['title']->attribute( 'value' ) );
        $this->assertCount( 1, $calls );
    }

    public function testFirstPublishThroughServiceCallsHookOnce(): void
    {
        list( $layout ) = $this->draftWithBlock();
        $calls = array();
        expLayoutsPublishHooks::addListener( function ( expLayoutsLayout $l ) use ( &$calls ) {
            $calls[] = $l;
        } );

        $this->layoutService()->publish( (int)$layout->attribute( 'id' ) );

        $this->assertCount( 1, $calls );
    }

    public function testLayoutCopyCopiesTranslations(): void
    {
        list( $published ) = $this->publishedWithBlock();
        $copy = $this->layoutService()->copy( (int)$published->attribute( 'id' ) );

        $this->assertSame( 'ger-DE', (string)$copy->attribute( 'main_language_code' ) );
        $blocks = $this->blocksOf( $copy );
        $this->assertCount( 1, $blocks );
        $rows = expLayoutsBlockParameterTranslation::fetchByBlockAndLanguage( (int)$blocks[0]->attribute( 'id' ), 'eng-GB' );
        $this->assertSame( 'The Königstuhl', $rows['title']->attribute( 'value' ) );
    }

    public function testLayoutCopyKeepsAnEmptyStoredMainLanguage(): void
    {
        list( $layout ) = $this->draftWithBlock( '' );
        $copy = $this->layoutService()->copy( (int)$layout->attribute( 'id' ) );

        $this->assertSame( '', (string)expLayoutsLayout::fetch( (int)$copy->attribute( 'id' ) )->attribute( 'main_language_code' ) );
    }

    public function testBlockDuplicateCopiesTranslations(): void
    {
        list( , , $block ) = $this->draftWithBlock();
        $copy = $this->blockService()->copy( $block );

        $this->assertNotSame( (int)$block->attribute( 'id' ), (int)$copy->attribute( 'id' ) );
        $rows = expLayoutsBlockParameterTranslation::fetchByBlockAndLanguage( (int)$copy->attribute( 'id' ), 'eng-GB' );
        $this->assertSame( 'The Königstuhl', $rows['title']->attribute( 'value' ) );
        $this->assertSame( 1, $this->rowCount( (int)$block->attribute( 'id' ) ) );
    }

    public function testLegacyCopyFallbackCopiesTranslations(): void
    {
        list( , , $block ) = $this->draftWithBlock();
        $target = expLayoutsBlock::create( 0, (int)$block->attribute( 'layout_id' ), 'hero' );
        $target->store();

        $count = expLayoutsBlockParameterTranslation::copyByBlock( (int)$block->attribute( 'id' ), (int)$target->attribute( 'id' ) );

        $this->assertSame( 1, $count );
        $rows = expLayoutsBlockParameterTranslation::fetchByBlockAndLanguage( (int)$target->attribute( 'id' ), 'eng-GB' );
        $this->assertSame( 'The Königstuhl', $rows['title']->attribute( 'value' ) );
    }

    public function testRemovingABlockRemovesItsTranslations(): void
    {
        list( $layout, $zone, $parent ) = $this->draftWithBlock();
        $child = $this->blockService()->create( (int)$zone->attribute( 'id' ), (int)$layout->attribute( 'id' ), 'text' );
        $child->setAttribute( 'parent_id', (int)$parent->attribute( 'id' ) );
        $child->setAttribute( 'status', 1 );
        $child->store();
        expLayoutsBlockParameterTranslation::set( (int)$child->attribute( 'id' ), 'title', 'eng-GB', 'Child', 'z' );
        $parentId = (int)$parent->attribute( 'id' );
        $childId = (int)$child->attribute( 'id' );

        $this->assertTrue( $this->blockService()->delete( $childId ) );
        $this->assertSame( 0, $this->rowCount( $childId ) );
        $this->assertSame( 1, $this->rowCount( $parentId ) );

        $this->layoutService()->delete( (int)$layout->attribute( 'id' ) );
        $this->assertSame( 0, $this->rowCount( $parentId ) );
        $this->assertSame( 0, $this->rowCount( $childId ) );
    }

    public function testDiscardDropsDraftTranslations(): void
    {
        list( $published, $publishedBlock ) = $this->publishedWithBlock();
        $draft = $this->layoutService()->createDraft( (int)$published->attribute( 'id' ) );
        $draftBlockId = (int)$this->blocksOf( $draft )[0]->attribute( 'id' );
        $this->assertSame( 1, $this->rowCount( $draftBlockId ) );

        $this->layoutService()->discard( (int)$draft->attribute( 'id' ) );

        $this->assertSame( 0, $this->rowCount( $draftBlockId ) );
        $this->assertSame( 1, $this->rowCount( (int)$publishedBlock->attribute( 'id' ) ) );
    }
}
