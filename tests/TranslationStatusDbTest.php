<?php
/**
 * The translation status of fields and layouts follows the main text, and confirming clears "outdated", on a
 * throwaway database.
 *
 * Run: EXP_TEST_DB_USER=... EXP_TEST_DB_PASSWORD=... php vendor/bin/phpunit --no-coverage --group database extension/explayouts/tests/TranslationStatusDbTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/fixtures/explayoutsdatabasetestcase.php';

#[Group( 'database' )]
class TranslationStatusDbTest extends expLayoutsDatabaseTestCase
{
    private static int $counter = 0;

    /** @return array array( layout, block id of a text block with German content ) */
    private function layoutWithText( string $content = 'Hallo' ): array
    {
        $db = eZDB::instance();
        $identifier = 'ts' . ++self::$counter;
        $db->query( "INSERT INTO explayouts_layout ( identifier, name, layout_type, main_language_code, shared, status, created, modified ) VALUES ( '$identifier', 'T', 'page', 'ger-DE', 0, 2, 1, 1 )" );
        $layoutId = (int)$db->lastSerialID( 'explayouts_layout', 'id' );
        $db->query( "INSERT INTO explayouts_zone ( identifier, layout_id, position, status ) VALUES ( 'main', $layoutId, 0, 2 )" );
        $zoneId = (int)$db->lastSerialID( 'explayouts_zone', 'id' );
        $db->query( "INSERT INTO explayouts_block ( definition_identifier, item_view_type, layout_id, name, parent_id, placeholder, position, status, view_type, zone_id ) VALUES ( 'text', '', $layoutId, 'text', 0, '', 0, 2, 'default', $zoneId )" );
        $blockId = (int)$db->lastSerialID( 'explayouts_block', 'id' );
        $this->setMain( $blockId, $content );
        return array( expLayoutsLayout::fetch( $layoutId ), $blockId );
    }

    private function setMain( int $blockId, string $content ): void
    {
        $db = eZDB::instance();
        $db->query( "DELETE FROM explayouts_block_parameter WHERE block_id = $blockId AND name = 'content'" );
        $db->query( "INSERT INTO explayouts_block_parameter ( block_id, name, value ) VALUES ( $blockId, 'content', '" . $db->escapeString( $content ) . "' )" );
    }

    private function saveTranslation( int $blockId, string $language, string $value ): void
    {
        expLayoutsBlockParameterTranslation::set( $blockId, 'content', $language,
            $value, expLayoutsTranslationStatus::hashOf( expLayoutsTranslationStatus::mainValue( $blockId, 'content' ) ) );
    }

    public function testMissingThenCompleteAfterSaving(): void
    {
        list( $layout, $block ) = $this->layoutWithText();
        $status = expLayoutsTranslationStatus::layoutStatus( $layout, 2, 'eng-GB' );
        $this->assertSame( 'missing', $status['status'] );
        $this->assertSame( array( array( 'block_id' => $block, 'name' => 'content', 'status' => 'missing' ) ), $status['fields'] );

        $this->saveTranslation( $block, 'eng-GB', 'Hello' );
        $status = expLayoutsTranslationStatus::layoutStatus( $layout, 2, 'eng-GB' );
        $this->assertSame( 'complete', $status['status'] );
        $this->assertSame( array(), $status['fields'] );
        $this->assertSame( 'missing', expLayoutsTranslationStatus::layoutStatus( $layout, 2, 'fre-FR' )['status'] );
    }

    public function testMainTextChangeMakesFieldOutdatedAndNamesIt(): void
    {
        list( $layout, $block ) = $this->layoutWithText();
        $this->saveTranslation( $block, 'eng-GB', 'Hello' );
        $this->setMain( $block, 'Hallo Welt' );

        $status = expLayoutsTranslationStatus::layoutStatus( $layout, 2, 'eng-GB' );
        $this->assertSame( 'outdated', $status['status'] );
        $this->assertSame( array( array( 'block_id' => $block, 'name' => 'content', 'status' => 'outdated' ) ), $status['fields'] );
        $rows = expLayoutsBlockParameterTranslation::fetchByBlockAndLanguage( $block, 'eng-GB' );
        $this->assertSame( 'Hello', $rows['content']->attribute( 'value' ), 'saving the main text leaves the translation alone' );
    }

    public function testConfirmClearsOutdatedWithoutChangingTheValue(): void
    {
        list( $layout, $block ) = $this->layoutWithText();
        $this->saveTranslation( $block, 'eng-GB', 'Hello' );
        $this->setMain( $block, 'Hallo Welt' );

        $this->assertTrue( expLayoutsTranslationStatus::confirm( $block, 'content', 'eng-GB' ) );
        $this->assertSame( 'complete', expLayoutsTranslationStatus::layoutStatus( $layout, 2, 'eng-GB' )['status'] );
        $rows = expLayoutsBlockParameterTranslation::fetchByBlockAndLanguage( $block, 'eng-GB' );
        $this->assertSame( 'Hello', $rows['content']->attribute( 'value' ) );

        $this->setMain( $block, 'Hallo Welt!' );
        $this->assertSame( 'outdated', expLayoutsTranslationStatus::layoutStatus( $layout, 2, 'eng-GB' )['status'], 'a later change outdates it again' );
    }

    public function testFlaggedRowIsOutdatedAndConfirmClearsTheFlag(): void
    {
        list( $layout, $block ) = $this->layoutWithText();
        $this->saveTranslation( $block, 'eng-GB', 'Hello' );
        eZDB::instance()->query( "UPDATE explayouts_block_parameter_translation SET outdated = 1 WHERE block_id = $block" );
        $this->assertSame( 'outdated', expLayoutsTranslationStatus::layoutStatus( $layout, 2, 'eng-GB' )['status'] );

        $this->assertTrue( expLayoutsTranslationStatus::confirm( $block, 'content', 'eng-GB' ) );
        $this->assertSame( 'complete', expLayoutsTranslationStatus::layoutStatus( $layout, 2, 'eng-GB' )['status'] );
    }

    public function testConfirmRefusesWithoutATranslation(): void
    {
        list( $layout, $block ) = $this->layoutWithText();
        $this->assertFalse( expLayoutsTranslationStatus::confirm( $block, 'content', 'eng-GB' ) );
        $this->saveTranslation( $block, 'eng-GB', '' );
        $this->assertFalse( expLayoutsTranslationStatus::confirm( $block, 'content', 'eng-GB' ) );
        $this->assertSame( 'missing', expLayoutsTranslationStatus::layoutStatus( $layout, 2, 'eng-GB' )['status'] );
    }

    public function testEmptyMainTextNeedsNoTranslationAndWorstStatusWins(): void
    {
        list( $layout, $block ) = $this->layoutWithText( '' );
        $this->assertSame( 'complete', expLayoutsTranslationStatus::layoutStatus( $layout, 2, 'eng-GB' )['status'] );

        $this->setMain( $block, 'Hallo' );
        $this->saveTranslation( $block, 'eng-GB', 'Hello' );
        $this->setMain( $block, 'Hallo 2' );
        $this->assertSame( 'outdated', expLayoutsTranslationStatus::layoutStatus( $layout, 2, 'eng-GB' )['status'] );
        $this->assertSame( 'missing', expLayoutsTranslationStatus::worst( 'outdated', 'missing' ) );
        $this->assertSame( 'outdated', expLayoutsTranslationStatus::worst( 'complete', 'outdated' ) );
    }

    public function testDraftAndPublishedAreSeparateAndListPathHashesTheWholeList(): void
    {
        list( $layout, $block ) = $this->layoutWithText();
        $db = eZDB::instance();
        $layoutId = (int)$layout->attribute( 'id' );
        $zoneId = (int)$db->arrayQuery( "SELECT id FROM explayouts_zone WHERE layout_id = $layoutId" )[0]['id'];
        // A draft copy of the layout's block without any translation row.
        $db->query( "INSERT INTO explayouts_block ( definition_identifier, item_view_type, layout_id, name, parent_id, placeholder, position, status, view_type, zone_id ) VALUES ( 'text', '', $layoutId, 'text', 0, '', 0, 1, 'default', $zoneId )" );
        $draft = (int)$db->lastSerialID( 'explayouts_block', 'id' );
        $db->query( "INSERT INTO explayouts_block_parameter ( block_id, name, value ) VALUES ( $draft, 'content', 'Hallo' )" );
        $this->saveTranslation( $block, 'eng-GB', 'Hello' );

        $this->assertSame( 'complete', expLayoutsTranslationStatus::layoutStatus( $layout, 2, 'eng-GB' )['status'] );
        $this->assertSame( 'missing', expLayoutsTranslationStatus::layoutStatus( $layout, 1, 'eng-GB' )['status'] );

        $this->setMain( $block, "A|x\nB|y" );
        $list = $block;
        expLayoutsBlockParameterTranslation::set( $list, 'content', 'eng-GB', 'Hello', expLayoutsTranslationStatus::hashOf( "A|x\nB|y" ) );
        $this->assertNull( expLayoutsTranslationStatus::fieldStatus( '', null ) );
        $row = expLayoutsBlockParameterTranslation::fetchByBlockAndLanguage( $list, 'eng-GB' )['content'];
        $this->assertSame( 'complete', expLayoutsTranslationStatus::fieldStatus( "A|x\nB|y", $row ) );
        $this->assertSame( 'outdated', expLayoutsTranslationStatus::fieldStatus( "A|x\nB|z", $row ) );
    }
}
