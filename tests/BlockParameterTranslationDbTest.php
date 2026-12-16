<?php
/**
 * Block parameter translations and the main language of a layout, on a throwaway database.
 *
 * Run: EXP_TEST_DB_USER=... EXP_TEST_DB_PASSWORD=... php vendor/bin/phpunit --no-coverage --group database extension/explayouts/tests/BlockParameterTranslationDbTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/fixtures/explayoutsdatabasetestcase.php';

#[Group( 'database' )]
class BlockParameterTranslationDbTest extends expLayoutsDatabaseTestCase
{
    private static int $counter = 0;

    private function uniqueIdentifier(): string
    {
        return 'layout' . ++self::$counter;
    }

    private function insertLayout( string $identifier, int $status = 2, string $mainLanguage = '' ): int
    {
        $db = eZDB::instance();
        $lang = $db->escapeString( $mainLanguage );
        $db->query( "INSERT INTO explayouts_layout ( identifier, name, layout_type, main_language_code, shared, status, created, modified ) VALUES ( '$identifier', 'Test', 'page', '$lang', 0, $status, 1, 1 )" );
        return (int)$db->lastSerialID( 'explayouts_layout', 'id' );
    }

    private function insertBlock( int $layoutId, int $status = 2 ): int
    {
        $db = eZDB::instance();
        $db->query( "INSERT INTO explayouts_block ( definition_identifier, item_view_type, layout_id, name, parent_id, placeholder, position, status, view_type, zone_id ) VALUES ( 'hero', '', $layoutId, 'Hero', 0, '', 0, $status, 'default', 0 )" );
        return (int)$db->lastSerialID( 'explayouts_block', 'id' );
    }

    private function rowCount( int $blockId ): int
    {
        $rows = eZDB::instance()->arrayQuery( "SELECT COUNT(*) AS c FROM explayouts_block_parameter_translation WHERE block_id = $blockId" );
        return (int)$rows[0]['c'];
    }

    public function testStoreAndFetchByBlockAndLanguage(): void
    {
        $b = $this->insertBlock( $this->insertLayout( $this->uniqueIdentifier() ) );
        expLayoutsBlockParameterTranslation::set( $b, 'title', 'eng-GB', 'The Königstuhl', sha1( 'Der Königstuhl' ) );

        $rows = expLayoutsBlockParameterTranslation::fetchByBlockAndLanguage( $b, 'eng-GB' );
        $this->assertSame( 'The Königstuhl', $rows['title']->attribute( 'value' ) );
        $this->assertSame( sha1( 'Der Königstuhl' ), $rows['title']->attribute( 'source_hash' ) );
        $this->assertSame( 0, (int)$rows['title']->attribute( 'outdated' ) );
        $this->assertGreaterThan( 0, (int)$rows['title']->attribute( 'modified' ) );
        $this->assertSame( array(), expLayoutsBlockParameterTranslation::fetchByBlockAndLanguage( $b, 'fre-FR' ) );
    }

    public function testSetUpdatesInsteadOfDuplicating(): void
    {
        $b = $this->insertBlock( $this->insertLayout( $this->uniqueIdentifier() ) );
        expLayoutsBlockParameterTranslation::set( $b, 'title', 'eng-GB', 'One', 'h1' );
        eZDB::instance()->query( "UPDATE explayouts_block_parameter_translation SET outdated = 1 WHERE block_id = $b" );
        expLayoutsBlockParameterTranslation::set( $b, 'title', 'eng-GB', 'Two', 'h2' );

        $this->assertSame( 1, $this->rowCount( $b ) );
        $row = expLayoutsBlockParameterTranslation::fetchByBlockAndLanguage( $b, 'eng-GB' )['title'];
        $this->assertSame( 'Two', $row->attribute( 'value' ) );
        $this->assertSame( 0, (int)$row->attribute( 'outdated' ) );
        $this->assertCount( 1, expLayoutsBlockParameterTranslation::fetchByBlock( $b ) );
    }

    public function testFetchByLayoutIsPerStatusAndLanguage(): void
    {
        $draft = $this->insertLayout( 'x', 1 );
        $published = $this->insertLayout( 'x', 2 );
        $draftBlock = $this->insertBlock( $draft, 1 );
        $blockA = $this->insertBlock( $published );
        $blockB = $this->insertBlock( $published );
        expLayoutsBlockParameterTranslation::set( $draftBlock, 'title', 'eng-GB', 'Draft', 'h' );
        expLayoutsBlockParameterTranslation::set( $blockA, 'title', 'eng-GB', 'A', 'h' );
        expLayoutsBlockParameterTranslation::set( $blockB, 'title', 'eng-GB', 'B', 'h' );
        expLayoutsBlockParameterTranslation::set( $blockA, 'title', 'fre-FR', 'A fr', 'h' );

        $result = expLayoutsBlockParameterTranslation::fetchByLayout( $published, 2, 'eng-GB' );
        $this->assertSame( array( $blockA, $blockB ), array_keys( $result ) );
        $this->assertSame( 'A', $result[$blockA]['title']->attribute( 'value' ) );
        $this->assertSame( 'B', $result[$blockB]['title']->attribute( 'value' ) );
        $this->assertSame( array(), expLayoutsBlockParameterTranslation::fetchByLayout( $draft, 2, 'eng-GB' ) );
    }

    public function testRemoveByBlock(): void
    {
        $layout = $this->insertLayout( $this->uniqueIdentifier() );
        $b1 = $this->insertBlock( $layout );
        $b2 = $this->insertBlock( $layout );
        expLayoutsBlockParameterTranslation::set( $b1, 'title', 'eng-GB', 'A', 'h' );
        expLayoutsBlockParameterTranslation::set( $b1, 'title', 'fre-FR', 'B', 'h' );
        expLayoutsBlockParameterTranslation::set( $b2, 'title', 'eng-GB', 'C', 'h' );

        expLayoutsBlockParameterTranslation::removeByBlock( $b1 );

        $this->assertSame( 0, $this->rowCount( $b1 ) );
        $this->assertSame( 1, $this->rowCount( $b2 ) );
    }

    public function testInvalidLanguageCodeIsRefused(): void
    {
        $b = $this->insertBlock( $this->insertLayout( $this->uniqueIdentifier() ) );
        foreach ( array( '', str_repeat( 'a', 21 ), 'eng GB', "eng'GB" ) as $code )
        {
            try
            {
                expLayoutsBlockParameterTranslation::set( $b, 'title', $code, 'x', 'h' );
                $this->fail( 'Expected InvalidArgumentException for ' . var_export( $code, true ) );
            }
            catch ( InvalidArgumentException $e )
            {
                $this->assertTrue( true );
            }
        }
        $this->assertSame( 0, $this->rowCount( $b ) );
    }

    public function testUnknownLanguageIsStored(): void
    {
        $b = $this->insertBlock( $this->insertLayout( $this->uniqueIdentifier() ) );
        expLayoutsBlockParameterTranslation::set( $b, 'title', 'nor-NO', 'Hei', 'h' );
        $this->assertSame( 'Hei', expLayoutsBlockParameterTranslation::fetchByBlockAndLanguage( $b, 'nor-NO' )['title']->attribute( 'value' ) );
    }

    public function testNewLayoutStoresTheTopLanguage(): void
    {
        $top = eZContentLanguage::topPriorityLanguage()->attribute( 'locale' );
        $layout = expLayoutsLayout::create( 'x' );
        $this->assertNotSame( '', $top );
        $this->assertSame( $top, $layout->attribute( 'main_language_code' ) );
    }

    public function testEmptyMainLanguageReadsAsSiteDefault(): void
    {
        $top = eZContentLanguage::topPriorityLanguage()->attribute( 'locale' );

        $empty = expLayoutsLayout::fetch( $this->insertLayout( $this->uniqueIdentifier(), 2, '' ) );
        $this->assertSame( $top, $empty->mainLanguageCode() );
        $this->assertFalse( $empty->hasStoredMainLanguage() );

        $stored = expLayoutsLayout::fetch( $this->insertLayout( $this->uniqueIdentifier(), 2, 'ger-DE' ) );
        $this->assertSame( 'ger-DE', $stored->mainLanguageCode() );
        $this->assertTrue( $stored->hasStoredMainLanguage() );
    }
}
