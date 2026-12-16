<?php
/**
 * The language of the layout preview: prepareLayout() with a language shows that language's translations, and the
 * view explayouts/layout_preview takes an optional (language) parameter and renders the layout row's own status.
 * On a throwaway database.
 *
 * Run: EXP_TEST_DB_USER=... EXP_TEST_DB_PASSWORD=... php vendor/bin/phpunit --no-coverage --group database extension/explayouts/tests/database/expLayoutsPreviewLanguageTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/../fixtures/explayoutsdatabasetestcase.php';

/** Stands in for the module of the view: remembers the error the view asked for. */
class expLayoutsPreviewTestModule
{
    public $error = null;

    public function handleError( $code, $type )
    {
        $this->error = $code;
        return array( 'error' => $code );
    }
}

#[Group( 'database' )]
class expLayoutsPreviewLanguageTest extends expLayoutsDatabaseTestCase
{
    const ADMIN_ID = 14;

    private static int $counter = 0;
    private ?eZUser $previousUser = null;
    private $savedLocale;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousUser = eZUser::currentUser();
        $this->savedLocale = $GLOBALS['eZLocaleStringDefault'] ?? null;
        eZUser::setCurrentlyLoggedInUser( eZUser::fetch( self::ADMIN_ID ), self::ADMIN_ID );
    }

    protected function tearDown(): void
    {
        if ( $this->savedLocale === null )
            unset( $GLOBALS['eZLocaleStringDefault'] );
        else
            $GLOBALS['eZLocaleStringDefault'] = $this->savedLocale;
        if ( $this->previousUser instanceof eZUser )
            eZUser::setCurrentlyLoggedInUser( $this->previousUser, (int)$this->previousUser->attribute( 'contentobject_id' ) );
        parent::tearDown();
    }

    /** A layout whose main language is German with one hero block of the given status. @return int the layout id */
    private function layout( int $status, string $title ): int
    {
        $db = eZDB::instance();
        $identifier = 'pl' . ++self::$counter;
        $db->query( "INSERT INTO explayouts_layout ( identifier, name, layout_type, main_language_code, shared, status, created, modified ) VALUES ( '$identifier', 'T', 'page', 'ger-DE', 0, $status, 1, 1 )" );
        $layoutId = (int)$db->lastSerialID( 'explayouts_layout', 'id' );
        $db->query( "INSERT INTO explayouts_zone ( identifier, layout_id, position, status ) VALUES ( 'main', $layoutId, 0, $status )" );
        $zoneId = (int)$db->lastSerialID( 'explayouts_zone', 'id' );
        $db->query( "INSERT INTO explayouts_block ( definition_identifier, item_view_type, layout_id, name, parent_id, placeholder, position, status, view_type, zone_id ) VALUES ( 'hero', '', $layoutId, 'hero', 0, '', 0, $status, 'default', $zoneId )" );
        $blockId = (int)$db->lastSerialID( 'explayouts_block', 'id' );
        $db->query( "INSERT INTO explayouts_block_parameter ( block_id, name, value ) VALUES ( $blockId, 'title', '" . $db->escapeString( $title ) . "' )" );
        expLayoutsBlockParameterTranslation::set( $blockId, 'title', 'eng-GB', 'Welcome', 'h' );
        return $layoutId;
    }

    /** Runs the preview view. @return array array( view result, module ) */
    private function preview( int $layoutId, int $status, ?string $language ): array
    {
        $module = new expLayoutsPreviewTestModule();
        $params = array( 'Module' => $module, 'LayoutID' => $layoutId, 'Status' => $status );
        if ( $language !== null )
            $params['Language'] = $language;
        $view = new \Exponential\View\Extension\Explayouts\Explayouts\Preview();
        $scope = array( 'Params' => $params );
        return array( $view->run( $scope ), $module );
    }

    public function testPrepareLayoutWithLanguageOverlaysThatLanguage(): void
    {
        $layout = expLayoutsLayout::fetch( $this->layout( 2, 'Willkommen' ) );
        $GLOBALS['eZLocaleStringDefault'] = 'ger-DE';

        $english = expLayoutsRenderer::prepareLayout( $layout, 2, true, 'eng-GB' )['zones'][0]['blocks'][0];
        $this->assertSame( 'Welcome', $english['parameters']['title'] );
        $this->assertSame( 'eng-GB', $english['language'] );

        $main = expLayoutsRenderer::prepareLayout( $layout, 2 )['zones'][0]['blocks'][0];
        $this->assertSame( 'Willkommen', $main['parameters']['title'] );
        $this->assertSame( 'ger-DE', $main['language'] );
    }

    public function testDraftPreviewShowsTheDraftsBlocks(): void
    {
        $draftId = $this->layout( 1, 'Entwurfstitel' );
        list( $result, $module ) = $this->preview( $draftId, 1, null );

        $this->assertNull( $module->error );
        $this->assertStringContainsString( 'Entwurfstitel', $result['content'] );
    }

    public function testPreviewInEnglishShowsEnglish(): void
    {
        $layoutId = $this->layout( 2, 'Willkommen' );
        $GLOBALS['eZLocaleStringDefault'] = 'ger-DE';
        $english = eZContentLanguage::fetchByLocale( 'eng-GB' );
        if ( !$english )
            eZContentLanguage::addLanguage( 'eng-GB' );

        list( $result, $module ) = $this->preview( $layoutId, 2, 'eng-GB' );
        $this->assertNull( $module->error );
        $this->assertStringContainsString( 'Welcome', $result['content'] );
        $this->assertStringNotContainsString( 'Willkommen', $result['content'] );
    }

    public function testUnknownLanguageIsNotFound(): void
    {
        $layoutId = $this->layout( 2, 'Willkommen' );
        list( , $module ) = $this->preview( $layoutId, 2, 'xxx-XX' );
        $this->assertSame( eZError::KERNEL_NOT_FOUND, $module->error );
    }
}
