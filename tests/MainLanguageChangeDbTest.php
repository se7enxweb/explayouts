<?php
/**
 * Changing the main language of a layout swaps the main and the translated values, and is refused while the new main
 * language lacks a translation, on a throwaway database.
 *
 * Run: EXP_TEST_DB_USER=... EXP_TEST_DB_PASSWORD=... php vendor/bin/phpunit --no-coverage --group database extension/explayouts/tests/MainLanguageChangeDbTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/fixtures/explayoutsdatabasetestcase.php';

#[Group( 'database' )]
class MainLanguageChangeDbTest extends expLayoutsDatabaseTestCase
{
    private static int $counter = 0;
    private $savedLocale;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedLocale = $GLOBALS['eZLocaleStringDefault'] ?? null;
        eZContentLanguage::fetchByLocale( 'eng-GB', true );
        eZContentLanguage::fetchByLocale( 'fre-FR', true );
        eZContentLanguage::fetchByLocale( 'ger-DE', true );
    }

    protected function tearDown(): void
    {
        if ( $this->savedLocale === null )
            unset( $GLOBALS['eZLocaleStringDefault'] );
        else
            $GLOBALS['eZLocaleStringDefault'] = $this->savedLocale;
        parent::tearDown();
    }

    /** @return array array( layout id, zone id ) of a published layout whose main language is German */
    private function layout( int $status = 2 ): array
    {
        $db = eZDB::instance();
        $identifier = 'ml' . ++self::$counter;
        $db->query( "INSERT INTO explayouts_layout ( identifier, name, layout_type, main_language_code, shared, status, created, modified ) VALUES ( '$identifier', 'T', 'page', 'ger-DE', 0, $status, 1, 1 )" );
        $layoutId = (int)$db->lastSerialID( 'explayouts_layout', 'id' );
        $db->query( "INSERT INTO explayouts_zone ( identifier, layout_id, position, status ) VALUES ( 'main', $layoutId, 0, $status )" );
        return array( $layoutId, (int)$db->lastSerialID( 'explayouts_zone', 'id' ) );
    }

    private function block( int $layoutId, int $zoneId, string $definition, array $params, int $status = 2 ): int
    {
        $db = eZDB::instance();
        $db->query( "INSERT INTO explayouts_block ( definition_identifier, item_view_type, layout_id, name, parent_id, placeholder, position, status, view_type, zone_id ) VALUES ( '$definition', '', $layoutId, '$definition', 0, '', 0, $status, 'default', $zoneId )" );
        $id = (int)$db->lastSerialID( 'explayouts_block', 'id' );
        foreach ( $params as $name => $value )
            $db->query( "INSERT INTO explayouts_block_parameter ( block_id, name, value ) VALUES ( $id, '$name', '" . $db->escapeString( $value ) . "' )" );
        return $id;
    }

    private function tr( int $block, string $name, string $language, string $value, ?string $mainValue = null ): void
    {
        $main = $mainValue ?? expLayoutsTranslationStatus::mainValue( $block, $name === 'items.title' || $name === 'items.text' ? 'items' : $name );
        expLayoutsBlockParameterTranslation::set( $block, $name, $language, $value, expLayoutsTranslationStatus::hashOf( $main ) );
    }

    private function main( int $block, string $name ): ?string
    {
        return expLayoutsTranslationStatus::mainValue( $block, $name );
    }

    private function row( int $block, string $language, string $name ): ?expLayoutsBlockParameterTranslation
    {
        return expLayoutsBlockParameterTranslation::fetchByBlockAndLanguage( $block, $language )[$name] ?? null;
    }

    private function fresh( int $layoutId ): expLayoutsLayout
    {
        return expLayoutsLayout::fetch( $layoutId );
    }

    private function snapshot(): array
    {
        $db = eZDB::instance();
        return array(
            $db->arrayQuery( 'SELECT * FROM explayouts_block_parameter ORDER BY id' ),
            $db->arrayQuery( 'SELECT * FROM explayouts_block_parameter_translation ORDER BY id' ),
            $db->arrayQuery( 'SELECT id, main_language_code FROM explayouts_layout ORDER BY id' ),
        );
    }

    public function testRefusedWithMissingFieldsAndNothingChanges(): void
    {
        list( $lid, $zone ) = $this->layout();
        $hero = $this->block( $lid, $zone, 'hero', array( 'title' => 'Der Koenigstuhl' ) );
        $text = $this->block( $lid, $zone, 'text', array( 'content' => 'Hallo' ) );
        $this->tr( $hero, 'title', 'eng-GB', 'The Koenigstuhl' );
        $before = $this->snapshot();

        $result = expLayoutsMainLanguageChange::change( $this->fresh( $lid ), 'eng-GB' );

        $this->assertFalse( $result['changed'] );
        $this->assertSame( array( array( 'block_id' => $text, 'name' => 'content' ) ), $result['missing'] );
        $this->assertSame( $before, $this->snapshot() );
        $this->assertSame( 'ger-DE', $this->fresh( $lid )->attribute( 'main_language_code' ) );
    }

    public function testCompleteSwapExchangesValuesAndRowsAndFrontendFollows(): void
    {
        list( $lid, $zone ) = $this->layout();
        $text = $this->block( $lid, $zone, 'text', array( 'content' => 'Hallo' ) );
        $hero = $this->block( $lid, $zone, 'hero', array( 'title' => 'Titel', 'image_url' => '/a.jpg' ) );
        $this->tr( $text, 'content', 'eng-GB', 'Hello' );
        $this->tr( $hero, 'title', 'eng-GB', 'Title' );
        $this->tr( $hero, 'title', 'fre-FR', 'Titre' );
        $this->tr( $text, 'content', 'fre-FR', 'Bonjour' );

        $result = expLayoutsMainLanguageChange::change( $this->fresh( $lid ), 'eng-GB' );

        $this->assertTrue( $result['changed'] );
        $this->assertSame( array(), $result['missing'] );
        $layout = $this->fresh( $lid );
        $this->assertSame( 'eng-GB', $layout->attribute( 'main_language_code' ) );
        $this->assertSame( 'Hello', $this->main( $text, 'content' ) );
        $this->assertSame( 'Title', $this->main( $hero, 'title' ) );
        $this->assertSame( '/a.jpg', $this->main( $hero, 'image_url' ) );

        $de = $this->row( $text, 'ger-DE', 'content' );
        $this->assertSame( 'Hallo', $de->attribute( 'value' ) );
        $this->assertSame( expLayoutsTranslationStatus::hashOf( 'Hello' ), $de->attribute( 'source_hash' ) );
        $this->assertSame( 0, (int)$de->attribute( 'outdated' ) );
        $this->assertNull( $this->row( $text, 'eng-GB', 'content' ), 'the new main language keeps no row' );
        $this->assertNull( $this->row( $hero, 'eng-GB', 'title' ) );
        $this->assertSame( 'Titel', $this->row( $hero, 'ger-DE', 'title' )->attribute( 'value' ) );

        $this->assertSame( 'complete', expLayoutsTranslationStatus::layoutStatus( $layout, 2, 'ger-DE' )['status'] );
        $this->assertSame( 'outdated', expLayoutsTranslationStatus::layoutStatus( $layout, 2, 'fre-FR' )['status'], 'other languages follow the new main text' );

        $GLOBALS['eZLocaleStringDefault'] = 'ger-DE';
        $blocks = expLayoutsRenderer::prepareLayout( $layout )['zones'][0]['blocks'];
        $this->assertSame( 'Hallo', $blocks[0]['parameters']['content'] );
        $GLOBALS['eZLocaleStringDefault'] = 'eng-GB';
        $blocks = expLayoutsRenderer::prepareLayout( $layout )['zones'][0]['blocks'];
        $this->assertSame( 'Hello', $blocks[0]['parameters']['content'] );
    }

    public function testOutdatedTranslationDoesNotBlockAndIsCarriedOver(): void
    {
        list( $lid, $zone ) = $this->layout();
        $text = $this->block( $lid, $zone, 'text', array( 'content' => 'Hallo' ) );
        $this->tr( $text, 'content', 'eng-GB', 'Hello', 'Hallo alt' );

        $result = expLayoutsMainLanguageChange::change( $this->fresh( $lid ), 'eng-GB' );

        $this->assertTrue( $result['changed'] );
        $this->assertSame( 'Hello', $this->main( $text, 'content' ) );
        $this->assertSame( 'Hallo', $this->row( $text, 'ger-DE', 'content' )->attribute( 'value' ) );
    }

    public function testListSubFieldsSwap(): void
    {
        list( $lid, $zone ) = $this->layout();
        $b = $this->block( $lid, $zone, 'features', array( 'items' => "Eins|Erster Text\nZwei|Zweiter Text\n\nDrei" ) );
        $this->tr( $b, 'items.title', 'eng-GB', json_encode( array( 'One', 'Two', 'Three' ) ) );
        $this->tr( $b, 'items.text', 'eng-GB', json_encode( array( 'First text', '' ) ) );

        $result = expLayoutsMainLanguageChange::change( $this->fresh( $lid ), 'eng-GB' );

        $this->assertTrue( $result['changed'] );
        $this->assertSame( "One|First text\nTwo|Zweiter Text\n\nThree", $this->main( $b, 'items' ) );
        $this->assertSame( array( 'Eins', 'Zwei', 'Drei' ), json_decode( $this->row( $b, 'ger-DE', 'items.title' )->attribute( 'value' ), true ) );
        $this->assertSame( array( 'Erster Text', 'Zweiter Text', '' ), json_decode( $this->row( $b, 'ger-DE', 'items.text' )->attribute( 'value' ), true ) );
        $this->assertNull( $this->row( $b, 'eng-GB', 'items.title' ) );
        $this->assertNull( $this->row( $b, 'eng-GB', 'items.text' ) );
        $this->assertSame( expLayoutsTranslationStatus::hashOf( $this->main( $b, 'items' ) ), $this->row( $b, 'ger-DE', 'items.title' )->attribute( 'source_hash' ) );
        $this->assertSame( 'complete', expLayoutsTranslationStatus::layoutStatus( $this->fresh( $lid ), 2, 'ger-DE' )['status'] );
    }

    public function testSwapToTheSameLanguageIsANoOp(): void
    {
        list( $lid, $zone ) = $this->layout();
        $text = $this->block( $lid, $zone, 'text', array( 'content' => 'Hallo' ) );
        $this->tr( $text, 'content', 'eng-GB', 'Hello' );
        $before = $this->snapshot();

        $result = expLayoutsMainLanguageChange::change( $this->fresh( $lid ), 'ger-DE' );

        $this->assertFalse( $result['changed'] );
        $this->assertSame( array(), $result['missing'] );
        $this->assertSame( $before, $this->snapshot() );
    }

    public function testSwapBackRestoresTheOriginal(): void
    {
        list( $lid, $zone ) = $this->layout();
        $text = $this->block( $lid, $zone, 'text', array( 'content' => 'Hallo' ) );
        $list = $this->block( $lid, $zone, 'features', array( 'items' => "Eins|Erster\nZwei|Zweiter" ) );
        $this->tr( $text, 'content', 'eng-GB', 'Hello' );
        $this->tr( $list, 'items.title', 'eng-GB', json_encode( array( 'One', 'Two' ) ) );
        $this->tr( $list, 'items.text', 'eng-GB', json_encode( array( 'First', 'Second' ) ) );

        $this->assertTrue( expLayoutsMainLanguageChange::change( $this->fresh( $lid ), 'eng-GB' )['changed'] );
        $back = expLayoutsMainLanguageChange::change( $this->fresh( $lid ), 'ger-DE' );
        $this->assertSame( array(), $back['missing'] );
        $this->assertTrue( $back['changed'] );

        $this->assertSame( 'ger-DE', $this->fresh( $lid )->attribute( 'main_language_code' ) );
        $this->assertSame( 'Hallo', $this->main( $text, 'content' ) );
        $this->assertSame( "Eins|Erster\nZwei|Zweiter", $this->main( $list, 'items' ) );
        $this->assertSame( 'Hello', $this->row( $text, 'eng-GB', 'content' )->attribute( 'value' ) );
        $this->assertSame( array( 'One', 'Two' ), json_decode( $this->row( $list, 'eng-GB', 'items.title' )->attribute( 'value' ), true ) );
        $this->assertSame( array( 'First', 'Second' ), json_decode( $this->row( $list, 'eng-GB', 'items.text' )->attribute( 'value' ), true ) );
        $this->assertNull( $this->row( $text, 'ger-DE', 'content' ) );
    }

    public function testUnknownLanguageIsRefused(): void
    {
        list( $lid, $zone ) = $this->layout();
        $text = $this->block( $lid, $zone, 'text', array( 'content' => 'Hallo' ) );
        $this->tr( $text, 'content', 'xxx-XX', 'Hi' );
        $before = $this->snapshot();

        $result = expLayoutsMainLanguageChange::change( $this->fresh( $lid ), 'xxx-XX' );

        $this->assertFalse( $result['changed'] );
        $this->assertSame( 'unknown_language', $result['error'] );
        $this->assertSame( $before, $this->snapshot() );
    }

    public function testEmptyMainFieldsNeedNoTranslationAndOtherStatusIsUntouched(): void
    {
        list( $lid, $zone ) = $this->layout();
        $empty = $this->block( $lid, $zone, 'text', array( 'content' => '' ) );
        $text = $this->block( $lid, $zone, 'text', array( 'content' => 'Hallo' ) );
        $this->tr( $text, 'content', 'eng-GB', 'Hello' );
        $draftBlock = $this->block( $lid, $zone, 'text', array( 'content' => 'Entwurf' ), 1 );

        $result = expLayoutsMainLanguageChange::change( $this->fresh( $lid ), 'eng-GB' );

        $this->assertTrue( $result['changed'] );
        $this->assertSame( '', $this->main( $empty, 'content' ) );
        $this->assertNull( $this->row( $empty, 'ger-DE', 'content' ) );
        $this->assertSame( 'Entwurf', $this->main( $draftBlock, 'content' ), 'blocks in another status keep their values' );
    }
}
