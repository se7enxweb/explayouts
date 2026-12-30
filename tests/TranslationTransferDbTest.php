<?php
/**
 * The three transfer formats (the export of the layout list, the layout editor's and the layouts transfer file of
 * explayouts_core) carry the main language of a layout and the translations of its blocks, read back what they wrote,
 * accept files written without them, and keep and report a language the site does not have, on a throwaway database.
 *
 * Run: EXP_TEST_DB_USER=... EXP_TEST_DB_PASSWORD=... php vendor/bin/phpunit --no-coverage --group database extension/explayouts/tests/TranslationTransferDbTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/fixtures/explayoutsdatabasetestcase.php';

/** Opens the protected export and import of the layout editor's API to the test. */
class expLayoutsTransferProbe extends expLayoutsUIApplicationApi
{
    public static function exportIt( expLayoutsLayout $layout ) { return self::exportLayout( $layout ); }
    public static function importIt( $data, &$error = null, &$report = null ) { return self::importLayout( $data, $error, $report ); }
}

#[Group( 'database' )]
class TranslationTransferDbTest extends expLayoutsDatabaseTestCase
{
    private static int $counter = 0;
    private array $files = array();

    protected function setUp(): void
    {
        parent::setUp();
        eZContentLanguage::fetchByLocale( 'eng-GB', true );
        eZContentLanguage::fetchByLocale( 'ger-DE', true );
        eZContentLanguage::fetchByLocale( 'fre-FR', true );
    }

    protected function tearDown(): void
    {
        foreach ( $this->files as $file )
            @unlink( $file );
        parent::tearDown();
    }

    /** @return int the id of a published layout with a main language of German, a text block and a list block, translated */
    private function layout(): int
    {
        $db = eZDB::instance();
        $identifier = 'tt' . ++self::$counter;
        $db->query( "INSERT INTO explayouts_layout ( identifier, name, layout_type, main_language_code, shared, status, created, modified ) VALUES ( '$identifier', 'T', '1_column', 'ger-DE', 0, 2, 1, 1 )" );
        $layoutId = (int)$db->lastSerialID( 'explayouts_layout', 'id' );
        $db->query( "INSERT INTO explayouts_zone ( identifier, layout_id, position, status ) VALUES ( 'main', $layoutId, 0, 2 )" );
        $zoneId = (int)$db->lastSerialID( 'explayouts_zone', 'id' );
        $text = $this->block( $layoutId, $zoneId, 'text', array( 'content' => 'Hallo' ), 0 );
        $list = $this->block( $layoutId, $zoneId, 'features', array( 'items' => "Eins|Erster\nZwei|Zweiter" ), 1 );
        expLayoutsBlockParameterTranslation::set( $text, 'content', 'eng-GB', 'Hello', sha1( 'Hallo' ) );
        $outdated = expLayoutsBlockParameterTranslation::set( $text, 'content', 'fre-FR', 'Bonjour', sha1( 'Hallo alt' ) );
        $outdated->setAttribute( 'outdated', 1 );
        $outdated->store();
        expLayoutsBlockParameterTranslation::set( $list, 'items.title', 'eng-GB', json_encode( array( 'One', 'Two' ) ), sha1( 'x' ) );
        return $layoutId;
    }

    private function block( int $layoutId, int $zoneId, string $definition, array $params, int $position ): int
    {
        $db = eZDB::instance();
        $db->query( "INSERT INTO explayouts_block ( definition_identifier, item_view_type, layout_id, name, parent_id, placeholder, position, status, view_type, zone_id ) VALUES ( '$definition', '', $layoutId, '$definition', 0, '', $position, 2, 'default', $zoneId )" );
        $id = (int)$db->lastSerialID( 'explayouts_block', 'id' );
        foreach ( $params as $name => $value )
            $db->query( "INSERT INTO explayouts_block_parameter ( block_id, name, value ) VALUES ( $id, '$name', '" . $db->escapeString( $value ) . "' )" );
        return $id;
    }

    /** @return array block name => translations as the files carry them, of the blocks of a layout (by status) */
    private function translationsOf( int $layoutId ): array
    {
        $result = array();
        $rows = eZDB::instance()->arrayQuery( 'SELECT id, name, definition_identifier FROM explayouts_block WHERE layout_id = ' . $layoutId . ' ORDER BY position, id' );
        foreach ( $rows as $row )
            $result[$row['definition_identifier']] = expLayoutsTranslationTransfer::exportBlock( (int)$row['id'] );
        return $result;
    }

    private function mainLanguageOf( int $layoutId ): string
    {
        return (string)expLayoutsLayout::fetch( $layoutId )->attribute( 'main_language_code' );
    }

    private function rowCount( int $layoutId ): int
    {
        $rows = eZDB::instance()->arrayQuery( 'SELECT COUNT(*) AS n FROM explayouts_block_parameter_translation t INNER JOIN explayouts_block b ON b.id = t.block_id WHERE b.layout_id = ' . $layoutId );
        return (int)$rows[0]['n'];
    }

    /** The same file without what version 2 added. */
    private static function stripVersion2( array $layout ): array
    {
        unset( $layout['main_language'], $layout['main_language_code'] );
        foreach ( $layout['zones'] as &$zone )
            foreach ( $zone['blocks'] as &$block )
                unset( $block['translations'] );
        return $layout;
    }

    // layout list: expLayoutsExporter / expLayoutsImporter

    public function testTheExportOfTheLayoutListIsVersion2WithMainLanguageAndTranslations(): void
    {
        $layoutId = $this->layout();
        $export = expLayoutsExporter::exportArray( $layoutId );

        $this->assertSame( 2, $export['version'] );
        $this->assertSame( 'ger-DE', $export['main_language'] );
        $blocks = $export['zones'][0]['blocks'];
        $this->assertSame( array( 'eng-GB', 'fre-FR' ), array_keys( $blocks[0]['translations'] ) );
        $this->assertSame( array( 'value' => 'Hello', 'source_hash' => sha1( 'Hallo' ), 'outdated' => false ), $blocks[0]['translations']['eng-GB']['content'] );
        $this->assertTrue( $blocks[0]['translations']['fre-FR']['content']['outdated'] );
        $this->assertEquals( new stdClass(), $this->blockWithoutTranslations(), 'a block without translations carries an empty object' );
    }

    private function blockWithoutTranslations()
    {
        $db = eZDB::instance();
        $db->query( "INSERT INTO explayouts_block ( definition_identifier, item_view_type, layout_id, name, parent_id, placeholder, position, status, view_type, zone_id ) VALUES ( 'text', '', 0, 'none', 0, '', 0, 2, 'default', 0 )" );
        $id = (int)$db->lastSerialID( 'explayouts_block', 'id' );
        return expLayoutsExporter::exportBlock( expLayoutsBlock::fetch( $id ) )['translations'];
    }

    public function testLayoutListRoundTripIsEqual(): void
    {
        $layoutId = $this->layout();
        $json = expLayoutsExporter::exportLayout( $layoutId );

        $result = expLayoutsImporter::importJson( $json );

        $this->assertArrayNotHasKey( 'error', $result );
        $this->assertSame( array(), $result['unknown_languages'] );
        $newId = $result['layout_id'];
        $this->assertSame( 'ger-DE', $this->mainLanguageOf( $newId ) );
        $this->assertSame( $this->translationsOf( $layoutId ), $this->translationsOf( $newId ) );
        $this->assertSame( 3, $this->rowCount( $newId ) );
    }

    public function testLayoutListFileFromAnOlderVersionImportsWithTheSiteLanguageAndNoTranslations(): void
    {
        $layoutId = $this->layout();
        $old = self::stripVersion2( expLayoutsExporter::exportArray( $layoutId ) );
        $old['version'] = 1;

        $result = expLayoutsImporter::import( $old );

        $this->assertArrayNotHasKey( 'error', $result );
        $this->assertSame( expLayoutsLayout::siteMainLanguageCode(), $this->mainLanguageOf( $result['layout_id'] ) );
        $this->assertSame( 0, $this->rowCount( $result['layout_id'] ) );
        $this->assertSame( array(), $result['unknown_languages'] );
    }

    public function testLayoutListKeepsAndReportsALanguageTheSiteLacks(): void
    {
        $layoutId = $this->layout();
        $export = expLayoutsExporter::exportArray( $layoutId );
        $export['zones'][0]['blocks'][0]['translations']['dut-NL'] = array( 'content' => array( 'value' => 'Hallo NL', 'source_hash' => sha1( 'Hallo' ), 'outdated' => false ) );
        $this->assertFalse( eZContentLanguage::fetchByLocale( 'dut-NL' ) );

        $result = expLayoutsImporter::import( $export );

        $this->assertArrayNotHasKey( 'error', $result );
        $this->assertSame( array( 'dut-NL' ), $result['unknown_languages'] );
        $kept = $this->translationsOf( $result['layout_id'] )['text']['dut-NL']['content'];
        $this->assertSame( 'Hallo NL', $kept['value'] );
    }

    public function testLayoutListRefusesAMalformedLanguage(): void
    {
        $export = expLayoutsExporter::exportArray( $this->layout() );
        $export['main_language'] = '../x';
        $this->assertArrayHasKey( 'error', expLayoutsImporter::import( $export ) );
        $export['main_language'] = 'ger-DE';
        $export['zones'][0]['blocks'][0]['translations'] = array( 'eng-GB' => array( 'content' => 'Hello' ) );
        $this->assertArrayHasKey( 'error', expLayoutsImporter::import( $export ) );
    }

    public function testLayoutListRefusesAnOversizedNameAndHash(): void
    {
        $export = expLayoutsExporter::exportArray( $this->layout() );
        $export['main_language'] = 'ger-DE';
        $export['zones'][0]['blocks'][0]['translations'] = array( 'eng-GB' => array( str_repeat( 'n', 256 ) => array( 'value' => 'x', 'source_hash' => sha1( 'x' ) ) ) );
        $this->assertArrayHasKey( 'error', expLayoutsImporter::import( $export ) );
        $export['zones'][0]['blocks'][0]['translations'] = array( 'eng-GB' => array( 'content' => array( 'value' => 'x', 'source_hash' => str_repeat( 'h', 41 ) ) ) );
        $this->assertArrayHasKey( 'error', expLayoutsImporter::import( $export ) );
    }

    public function testEditorImportRefusesAnOversizedNameAndHash(): void
    {
        $export = json_decode( json_encode( expLayoutsTransferProbe::exportIt( expLayoutsLayout::fetch( $this->layout() ) ) ), true );
        $export['zones'][0]['blocks'][0]['translations'] = array( 'eng-GB' => array( 'content' => array( 'value' => 'x', 'source_hash' => str_repeat( 'h', 41 ) ) ) );
        $error = '';
        $report = null;
        $this->assertFalse( expLayoutsTransferProbe::importIt( $export, $error, $report ) );
        $this->assertNotSame( '', $error );
    }

    // the layout editor's export and import

    public function testEditorExportIsVersion2AndRoundTripIsEqual(): void
    {
        $layoutId = $this->layout();
        $export = expLayoutsTransferProbe::exportIt( expLayoutsLayout::fetch( $layoutId ) );

        $this->assertSame( 2, $export['version'] );
        $this->assertSame( 'ger-DE', $export['main_language'] );

        $error = '';
        $report = null;
        $layout = expLayoutsTransferProbe::importIt( json_decode( json_encode( $export ), true ), $error, $report );

        $this->assertInstanceOf( expLayoutsLayout::class, $layout, $error );
        $newId = (int)$layout->attribute( 'id' );
        $this->assertSame( 'ger-DE', $this->mainLanguageOf( $newId ) );
        $this->assertSame( array(), $report['unknown_languages'] );
        $this->assertSame( 3, $this->rowCount( $newId ) );
        // the import is a draft; its blocks carry the rows of the original
        $this->assertSame( $this->translationsOf( $layoutId ), $this->translationsOf( $newId ) );
    }

    public function testEditorFileFromAnOlderVersionImportsWithTheSiteLanguageAndNoTranslations(): void
    {
        $layoutId = $this->layout();
        $old = self::stripVersion2( json_decode( json_encode( expLayoutsTransferProbe::exportIt( expLayoutsLayout::fetch( $layoutId ) ) ), true ) );
        unset( $old['version'] );

        $layout = expLayoutsTransferProbe::importIt( $old, $error, $report );

        $this->assertInstanceOf( expLayoutsLayout::class, $layout, (string)$error );
        $this->assertSame( expLayoutsLayout::siteMainLanguageCode(), $this->mainLanguageOf( (int)$layout->attribute( 'id' ) ) );
        $this->assertSame( 0, $this->rowCount( (int)$layout->attribute( 'id' ) ) );
        $this->assertSame( array(), $report['unknown_languages'] );
    }

    public function testEditorKeepsAndReportsALanguageTheSiteLacks(): void
    {
        $export = json_decode( json_encode( expLayoutsTransferProbe::exportIt( expLayoutsLayout::fetch( $this->layout() ) ) ), true );
        $export['zones'][0]['blocks'][0]['translations']['dut-NL'] = array( 'content' => array( 'value' => 'Hallo NL', 'source_hash' => sha1( 'Hallo' ), 'outdated' => false ) );

        $layout = expLayoutsTransferProbe::importIt( $export, $error, $report );

        $this->assertInstanceOf( expLayoutsLayout::class, $layout, (string)$error );
        $this->assertSame( array( 'dut-NL' ), $report['unknown_languages'] );
        $this->assertSame( 'Hallo NL', $this->translationsOf( (int)$layout->attribute( 'id' ) )['text']['dut-NL']['content']['value'] );
    }

    // the layouts transfer file of explayouts_core

    private function archive( array $documents, ?int $formatVersion = null ): string
    {
        $files = expLayoutsCoreTransferFormat::files( $documents );
        if ( $formatVersion !== null )
        {
            $manifest = json_decode( $files[expLayoutsCoreTransferFormat::MANIFEST], true );
            $manifest['format_version'] = $formatVersion;
            $files[expLayoutsCoreTransferFormat::MANIFEST] = expLayoutsCoreTransferFormat::encode( $manifest );
        }
        $path = tempnam( sys_get_temp_dir(), 'exptransfer' ) . '.zip';
        $this->assertTrue( expLayoutsCoreTransferFormat::writeArchive( $path, $files ) );
        $this->files[] = $path;
        return $path;
    }

    private function documentsOf( int $layoutId, string $identifier ): array
    {
        $exporter = new expLayoutsCoreTransferExporter();
        $documents = $exporter->export( expLayoutsCoreTransferExporter::normaliseSelection( array( 'layouts' => array( $identifier ) ) ) );
        $this->assertNotEmpty( $documents['layouts.json']['layouts'] );
        return json_decode( json_encode( $documents ), true );
    }

    private function identifierOf( int $layoutId ): string
    {
        return (string)expLayoutsLayout::fetch( $layoutId )->attribute( 'identifier' );
    }

    private function service(): expLayoutsCoreTransferService
    {
        return new expLayoutsCoreTransferService( sys_get_temp_dir() );
    }

    public function testCoreManifestIsVersion2WithMainLanguageAndTranslations(): void
    {
        $layoutId = $this->layout();
        $documents = $this->documentsOf( $layoutId, $this->identifierOf( $layoutId ) );
        $files = expLayoutsCoreTransferFormat::files( $documents );

        $this->assertSame( 2, json_decode( $files[expLayoutsCoreTransferFormat::MANIFEST], true )['format_version'] );
        $layout = $documents['layouts.json']['layouts'][0];
        $this->assertSame( 'ger-DE', $layout['main_language'] );
        $this->assertSame( 'Hello', $layout['zones'][0]['blocks'][0]['translations']['eng-GB']['content']['value'] );
        $this->assertSame( 3, json_decode( $files[expLayoutsCoreTransferFormat::MANIFEST], true )['counts']['translations'] );
        $this->assertTrue( expLayoutsCoreTransferFormat::readFiles( $files )['ok'] );
    }

    public function testCoreRoundTripIsEqual(): void
    {
        $layoutId = $this->layout();
        $identifier = $this->identifierOf( $layoutId );
        $path = $this->archive( $this->documentsOf( $layoutId, $identifier ) );

        $result = $this->service()->import( $path, array( 'dry_run' => false, 'strategy' => 'copy' ) );

        $this->assertTrue( $result['ok'], implode( ' ', $result['errors'] ) );
        $this->assertSame( array(), $result['import']['unknown_languages'] );
        $newId = (int)$result['import']['written'][0]['id'];
        $this->assertNotSame( $layoutId, $newId );
        $this->assertSame( 'ger-DE', $this->mainLanguageOf( $newId ) );
        $this->assertSame( $this->translationsOf( $layoutId ), $this->translationsOf( $newId ) );
    }

    public function testCoreFileOfVersion1IsAcceptedAndChangesNeitherLanguageNorTranslations(): void
    {
        $layoutId = $this->layout();
        $identifier = $this->identifierOf( $layoutId );
        $documents = $this->documentsOf( $layoutId, $identifier );
        $documents['layouts.json']['layouts'][0] = self::stripVersion2( $documents['layouts.json']['layouts'][0] );
        $path = $this->archive( $documents, 1 );

        $preview = $this->service()->import( $path );
        $this->assertTrue( $preview['ok'], implode( ' ', $preview['errors'] ) );
        $this->assertSame( 1, $preview['manifest']['format_version'] );

        // a new layout (another identifier): the site's language, no translations
        $documents['layouts.json']['layouts'][0]['identifier'] = $identifier . '_old';
        $result = $this->service()->import( $this->archive( $documents, 1 ), array( 'dry_run' => false ) );

        $this->assertTrue( $result['ok'], implode( ' ', $result['errors'] ) );
        $newId = (int)$result['import']['written'][0]['id'];
        $this->assertSame( expLayoutsLayout::siteMainLanguageCode(), $this->mainLanguageOf( $newId ) );
        $this->assertSame( 0, $this->rowCount( $newId ) );
    }

    public function testCoreFileOfVersion1DoesNotDifferInMainLanguage(): void
    {
        $layoutId = $this->layout();
        $documents = $this->documentsOf( $layoutId, $this->identifierOf( $layoutId ) );
        unset( $documents['layouts.json']['layouts'][0]['main_language'] );
        foreach ( $documents['layouts.json']['layouts'][0]['zones'][0]['blocks'] as &$block )
            unset( $block['translations'] );
        unset( $block );

        $preview = $this->service()->import( $this->archive( $documents, 1 ) );

        $this->assertTrue( $preview['ok'] );
        $item = $preview['plan']['layouts'][0];
        $this->assertSame( expLayoutsCoreTransferDiff::STATE_CHANGED, $item['state'], 'the translations of the layout here are not in the file' );
        $this->assertStringNotContainsString( 'main_language', implode( ' ', $item['differences'] ) );
    }

    public function testCoreKeepsAndReportsALanguageTheSiteLacks(): void
    {
        $layoutId = $this->layout();
        $documents = $this->documentsOf( $layoutId, $this->identifierOf( $layoutId ) );
        $documents['layouts.json']['layouts'][0]['identifier'] = 'dutch_' . self::$counter;
        $documents['layouts.json']['layouts'][0]['zones'][0]['blocks'][0]['translations']['dut-NL'] = array(
            'content' => array( 'value' => 'Hallo NL', 'source_hash' => sha1( 'Hallo' ), 'outdated' => false ) );

        $result = $this->service()->import( $this->archive( $documents ), array( 'dry_run' => false ) );

        $this->assertTrue( $result['ok'], implode( ' ', $result['errors'] ) );
        $this->assertSame( array( 'dut-NL' ), $result['import']['unknown_languages'] );
        $this->assertStringContainsString( 'dut-NL', implode( ' ', $result['warnings'] ) );
        $newId = (int)$result['import']['written'][0]['id'];
        $this->assertSame( 'Hallo NL', $this->translationsOf( $newId )['text']['dut-NL']['content']['value'] );
    }

    public function testCoreRefusesAMalformedLanguageAndAFutureVersion(): void
    {
        $layoutId = $this->layout();
        $documents = $this->documentsOf( $layoutId, $this->identifierOf( $layoutId ) );
        $documents['layouts.json']['layouts'][0]['main_language'] = 'a b';
        $this->assertNotEmpty( expLayoutsCoreTransferFormat::validateDocuments( $documents ) );

        $this->assertNotEmpty( expLayoutsCoreTransferFormat::validateManifest( array( 'format' => expLayoutsCoreTransferFormat::FORMAT, 'format_version' => expLayoutsCoreTransferFormat::VERSION + 1, 'files' => array() ) ) );
    }
}
