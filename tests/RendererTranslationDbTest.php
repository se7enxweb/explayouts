<?php
/**
 * The renderer shows block parameters in the language of the current locale, on a throwaway database.
 *
 * Run: EXP_TEST_DB_USER=... EXP_TEST_DB_PASSWORD=... php vendor/bin/phpunit --no-coverage --group database extension/explayouts/tests/RendererTranslationDbTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/fixtures/explayoutsdatabasetestcase.php';

#[Group( 'database' )]
class RendererTranslationDbTest extends expLayoutsDatabaseTestCase
{
    private static int $counter = 0;
    private $savedLocale;
    private $savedSetting;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedLocale = $GLOBALS['eZLocaleStringDefault'] ?? null;
        $ini = eZINI::instance( 'explayouts.ini' );
        $this->savedSetting = $ini->hasVariable( 'TranslationSettings', 'MissingTranslation' )
            ? $ini->variable( 'TranslationSettings', 'MissingTranslation' ) : null;
    }

    protected function tearDown(): void
    {
        if ( $this->savedLocale === null )
            unset( $GLOBALS['eZLocaleStringDefault'] );
        else
            $GLOBALS['eZLocaleStringDefault'] = $this->savedLocale;
        eZINI::instance( 'explayouts.ini' )->setVariable( 'TranslationSettings', 'MissingTranslation', $this->savedSetting ?? 'fallback' );
        parent::tearDown();
    }

    private function locale( string $code ): void
    {
        $GLOBALS['eZLocaleStringDefault'] = $code;
    }

    private function missing( string $mode ): void
    {
        eZINI::instance( 'explayouts.ini' )->setVariable( 'TranslationSettings', 'MissingTranslation', $mode );
    }

    /** @return array array( layout, zone id, layout id ) of a published layout whose main language is German */
    private function layout(): array
    {
        $db = eZDB::instance();
        $identifier = 'rt' . ++self::$counter;
        $db->query( "INSERT INTO explayouts_layout ( identifier, name, layout_type, main_language_code, shared, status, created, modified ) VALUES ( '$identifier', 'T', 'page', 'ger-DE', 0, 2, 1, 1 )" );
        $layoutId = (int)$db->lastSerialID( 'explayouts_layout', 'id' );
        $db->query( "INSERT INTO explayouts_zone ( identifier, layout_id, position, status ) VALUES ( 'main', $layoutId, 0, 2 )" );
        $zoneId = (int)$db->lastSerialID( 'explayouts_zone', 'id' );
        return array( expLayoutsLayout::fetch( $layoutId ), $zoneId, $layoutId );
    }

    private function block( int $layoutId, int $zoneId, string $definition, array $params, int $position = 0, int $parent = 0 ): int
    {
        $db = eZDB::instance();
        $db->query( "INSERT INTO explayouts_block ( definition_identifier, item_view_type, layout_id, name, parent_id, placeholder, position, status, view_type, zone_id ) VALUES ( '$definition', '', $layoutId, '$definition', $parent, '', $position, 2, 'default', $zoneId )" );
        $id = (int)$db->lastSerialID( 'explayouts_block', 'id' );
        foreach ( $params as $name => $value )
            $db->query( "INSERT INTO explayouts_block_parameter ( block_id, name, value ) VALUES ( $id, '$name', '" . $db->escapeString( $value ) . "' )" );
        return $id;
    }

    private function tr( int $block, string $name, string $language, string $value ): void
    {
        expLayoutsBlockParameterTranslation::set( $block, $name, $language, $value, 'h' );
    }

    private function blocks( $layout ): array
    {
        $prepared = expLayoutsRenderer::prepareLayout( $layout );
        return $prepared['zones'][0]['blocks'];
    }

    public function testHeroBlockInTwoLanguages(): void
    {
        list( $layout, $zone, $lid ) = $this->layout();
        $b = $this->block( $lid, $zone, 'hero', array( 'title' => 'Der Königstuhl', 'image_url' => '/a.jpg' ) );
        $this->tr( $b, 'title', 'eng-GB', 'The Königstuhl' );

        $this->locale( 'ger-DE' );
        $de = $this->blocks( $layout )[0];
        $this->locale( 'eng-GB' );
        $en = $this->blocks( $layout )[0];

        $this->assertSame( 'Der Königstuhl', $de['parameters']['title'] );
        $this->assertSame( 'ger-DE', $de['language'] );
        $this->assertFalse( $de['is_fallback'] );
        $this->assertSame( 'The Königstuhl', $en['parameters']['title'] );
        $this->assertSame( 'The Königstuhl', $en['values']['title'] );
        $this->assertSame( 'eng-GB', $en['language'] );
        $this->assertFalse( $en['is_fallback'] );
        $this->assertSame( $de['parameters']['image_url'], $en['parameters']['image_url'] );
    }

    public function testMissingTranslationFallback(): void
    {
        list( $layout, $zone, $lid ) = $this->layout();
        $this->block( $lid, $zone, 'hero', array( 'title' => 'Der Königstuhl' ) );
        $this->block( $lid, $zone, 'text', array( 'content' => 'Hallo' ), 1 );

        $this->locale( 'fre-FR' );
        $blocks = $this->blocks( $layout );

        $this->assertCount( 2, $blocks );
        $this->assertSame( 'Der Königstuhl', $blocks[0]['parameters']['title'] );
        $this->assertSame( 'ger-DE', $blocks[0]['language'] );
        $this->assertTrue( $blocks[0]['is_fallback'] );
    }

    public function testMissingTranslationHide(): void
    {
        list( $layout, $zone, $lid ) = $this->layout();
        $translated = $this->block( $lid, $zone, 'text', array( 'content' => 'Hallo' ) );
        $this->block( $lid, $zone, 'hero', array( 'title' => 'Der Königstuhl' ), 1 );
        $this->block( $lid, $zone, 'spacer', array(), 2 );
        $this->tr( $translated, 'content', 'fre-FR', 'Bonjour' );

        $this->locale( 'fre-FR' );
        $this->missing( 'hide' );
        $blocks = $this->blocks( $layout );

        $this->assertSame( array( 'text', 'spacer' ), array_column( $blocks, 'definition_identifier' ) );
        $this->assertSame( 'Bonjour', $blocks[0]['parameters']['content'] );
    }

    public function testTranslatedListValuesCannotChangeTheStructure(): void
    {
        list( $layout, $zone, $lid ) = $this->layout();
        $b = $this->block( $lid, $zone, 'features', array( 'items' => "Eins|Erster Text\nZwei|Zweiter Text" ) );
        $this->tr( $b, 'items.title', 'eng-GB', json_encode( array( "One|x\nInjected|y", 'Two' ) ) );
        $this->tr( $b, 'items.text', 'eng-GB', json_encode( array( "First\r\nline", 'Second' ) ) );

        $this->locale( 'eng-GB' );
        $en = $this->blocks( $layout )[0]['values']['items'];

        $this->assertCount( 2, $en );
        $this->assertSame( array( 'One x Injected y', 'Two' ), array_column( $en, 'title' ) );
        $this->assertSame( array( 'First line', 'Second' ), array_column( $en, 'text' ) );
    }

    public function testHideDropsChildrenAndIgnoresEmptyMainValues(): void
    {
        list( $layout, $zone, $lid ) = $this->layout();
        $container = $this->block( $lid, $zone, 'hero', array( 'title' => 'Titel' ) );
        $this->block( $lid, $zone, 'spacer', array(), 1, $container );
        $this->block( $lid, $zone, 'hero', array( 'title' => '', 'content' => '' ), 2 );

        $this->locale( 'fre-FR' );
        $this->missing( 'hide' );
        $blocks = $this->blocks( $layout );

        $this->assertCount( 1, $blocks );
        $this->assertFalse( $blocks[0]['is_fallback'] );
    }

    public function testPartlyTranslatedBlock(): void
    {
        list( $layout, $zone, $lid ) = $this->layout();
        $b = $this->block( $lid, $zone, 'button', array( 'text' => 'Anmelden', 'label' => 'Link', 'url' => '/x' ) );
        $this->tr( $b, 'label', 'fre-FR', 'Lien' );

        $this->locale( 'fre-FR' );
        $block = $this->blocks( $layout )[0];

        $this->assertSame( 'Lien', $block['parameters']['label'] );
        $this->assertSame( 'Anmelden', $block['parameters']['text'] );
        $this->assertSame( 'fre-FR', $block['language'] );
        $this->assertTrue( $block['is_fallback'] );
        $this->assertSame( '/x', $block['parameters']['url'] );
    }

    public function testListOfItemsInTwoLanguages(): void
    {
        list( $layout, $zone, $lid ) = $this->layout();
        $items = "Eins|Erster Text\nZwei|Zweiter Text\n\nDrei";
        $b = $this->block( $lid, $zone, 'features', array( 'items' => $items ) );
        $this->tr( $b, 'items.title', 'eng-GB', json_encode( array( 'One', 'Two', 'Three' ) ) );
        $this->tr( $b, 'items.text', 'eng-GB', json_encode( array( 'First text', '' ) ) );

        $this->locale( 'ger-DE' );
        $de = $this->blocks( $layout )[0]['values']['items'];
        $this->locale( 'eng-GB' );
        $block = $this->blocks( $layout )[0];
        $en = $block['values']['items'];

        $this->assertCount( 3, $de );
        $this->assertCount( 3, $en );
        $this->assertSame( array( 'One', 'Two', 'Three' ), array_column( $en, 'title' ) );
        $this->assertSame( array( 'First text', 'Zweiter Text', '' ), array_column( $en, 'text' ) );
        $this->assertSame( array( 'Eins', 'Zwei', 'Drei' ), array_column( $de, 'title' ) );
        $this->assertSame( 'eng-GB', $block['language'] );
    }

    public function testHideDropsDescendantsWhateverTheFetchOrder(): void
    {
        list( $layout, $zone, $lid ) = $this->layout();
        // Positions put the grandchild and the child before the hidden parent; ids are in the opposite order
        $parent = $this->block( $lid, $zone, 'hero', array( 'title' => 'Titel' ), 5 );
        $child = $this->block( $lid, $zone, 'spacer', array(), 3, $parent );
        $this->block( $lid, $zone, 'spacer', array(), 1, $child );
        $this->block( $lid, $zone, 'text', array( 'content' => 'Hallo' ), 6 );
        $kept = eZDB::instance()->arrayQuery( "SELECT MAX(id) AS id FROM explayouts_block" )[0]['id'];
        $this->tr( (int)$kept, 'content', 'fre-FR', 'Bonjour' );

        $this->locale( 'fre-FR' );
        $this->missing( 'hide' );
        $blocks = $this->blocks( $layout );

        $this->assertSame( array( 'text' ), array_column( $blocks, 'definition_identifier' ) );
    }

    public function testHiddenContainerTakesItsColumnsAlong(): void
    {
        list( $layout, $zone, $lid ) = $this->layout();
        $before = $this->block( $lid, $zone, 'text', array( 'content' => 'Vorher' ), 0 );
        $this->tr( $before, 'content', 'fre-FR', 'Avant' );
        $two = $this->block( $lid, $zone, 'two_columns', array(), 1 );
        $this->block( $lid, $zone, 'text', array( 'content' => 'Links' ), 2 );
        $this->block( $lid, $zone, 'column', array(), 3 );
        $this->block( $lid, $zone, 'text', array( 'content' => 'Rechts' ), 4 );
        $after = $this->block( $lid, $zone, 'text', array( 'content' => 'Nachher' ), 5 );
        $this->tr( $after, 'content', 'fre-FR', 'Apres' );
        $db = eZDB::instance();
        $db->query( "INSERT INTO explayouts_block_parameter ( block_id, name, value ) VALUES ( $two, 'content', 'Container' )" );
        // The shipped containers carry no translatable text; give this one a parameter so it can be hidden
        $ini = eZINI::instance( 'explayouts.ini' );
        $saved = $ini->variable( 'BlockDefinition_two_columns', 'TranslatableParameters' );
        $ini->setVariable( 'BlockDefinition_two_columns', 'TranslatableParameters', array( 'content' ) );
        try
        {
            $this->locale( 'fre-FR' );
            $this->missing( 'hide' );
            $blocks = $this->blocks( $layout );
        }
        finally
        {
            $ini->setVariable( 'BlockDefinition_two_columns', 'TranslatableParameters', $saved );
        }

        // Blocks after the second column up to the next container belong to the group, as buildZoneItems() renders them
        $this->assertSame( array( 'Avant' ), array_column( array_column( $blocks, 'parameters' ), 'content' ) );
    }

    public function testListSubFieldWithoutMainTextIsNotMissing(): void
    {
        list( $layout, $zone, $lid ) = $this->layout();
        $b = $this->block( $lid, $zone, 'features', array( 'items' => "Eins\nZwei" ) );
        $this->tr( $b, 'items.title', 'fre-FR', json_encode( array( 'Un', 'Deux' ) ) );

        $this->locale( 'fre-FR' );
        $this->missing( 'hide' );
        $blocks = $this->blocks( $layout );

        $this->assertCount( 1, $blocks );
        $this->assertFalse( $blocks[0]['is_fallback'] );
    }

    public function testMainLanguageDoesNotReadTheTranslationTable(): void
    {
        list( $layout, $zone, $lid ) = $this->layout();
        $this->block( $lid, $zone, 'hero', array( 'title' => 'Der Königstuhl' ) );
        eZDB::instance()->query( 'DROP TABLE explayouts_block_parameter_translation' );
        expLayoutsSchemaUpgrade::forgetPending();

        $this->locale( 'ger-DE' );
        $prepared = expLayoutsRenderer::prepareLayout( $layout );

        $this->assertIsArray( $prepared );
        $this->assertSame( 'Der Königstuhl', $prepared['zones'][0]['blocks'][0]['parameters']['title'] );
    }
}
