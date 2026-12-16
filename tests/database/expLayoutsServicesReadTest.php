<?php
/**
 * The read services of the layouts domain describe the site's layout types and block definitions and return a layout
 * with its translation status, as the calling user, on a throwaway database.
 *
 * Run: EXP_TEST_DB_USER=... EXP_TEST_DB_PASSWORD=... php vendor/bin/phpunit --no-coverage --group database extension/explayouts/tests/database/expLayoutsServicesReadTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/../fixtures/explayoutsdatabasetestcase.php';

#[Group( 'database' )]
class expLayoutsServicesReadTest extends expLayoutsDatabaseTestCase
{
    const ADMIN_ID = 14;

    private ?eZUser $previousUser = null;
    private array $savedBlocks = array();
    private static int $counter = 0;

    protected function setUp(): void
    {
        parent::setUp();
        if ( !class_exists( 'expServiceBase' ) )
            $this->markTestSkipped( 'needs the expservices extension' );
        eZContentLanguage::fetchByLocale( 'eng-GB', true );
        eZContentLanguage::fetchByLocale( 'ger-DE', true );
        eZContentLanguage::expireCache();
        expServiceBase::$trustRequest = true;
        $this->previousUser = eZUser::currentUser();
        $this->actAs( eZUser::fetch( self::ADMIN_ID ) );
        $this->savedBlocks = eZINI::instance( 'explayouts.ini' )->variable( 'BlockSettings', 'AvailableBlocks' );
    }

    protected function tearDown(): void
    {
        eZINI::instance( 'explayouts.ini' )->setVariable( 'BlockSettings', 'AvailableBlocks', $this->savedBlocks );
        expServiceBase::$trustRequest = null;
        expServiceBase::$postData = null;
        if ( $this->previousUser instanceof eZUser )
            $this->actAs( $this->previousUser );
        parent::tearDown();
    }

    private function actAs( eZUser $user ): void
    {
        eZContentObject::clearCache();
        eZUser::setCurrentlyLoggedInUser( $user, (int)$user->attribute( 'contentobject_id' ) );
    }

    private function call( string $method, array $args = array() ): array
    {
        return expServiceBase::invoke( 'expLayoutsServices', $method, $args );
    }

    private function definition( array $data, string $identifier ): array
    {
        foreach ( $data as $entry )
        {
            if ( $entry['identifier'] === $identifier )
                return $entry;
        }
        $this->fail( "no definition $identifier" );
    }

    /** A published layout with one hero block that has a German translation of its title. @return int layout id */
    private function layoutWithHero(): int
    {
        $db = eZDB::instance();
        $identifier = 'svc_read' . ++self::$counter;
        $db->query( "INSERT INTO explayouts_layout ( identifier, name, layout_type, main_language_code, shared, status, created, modified ) VALUES ( '$identifier', 'Read', '1_column', 'eng-GB', 0, 2, 1, 1 )" );
        $layoutId = (int)$db->lastSerialID( 'explayouts_layout', 'id' );
        $db->query( "INSERT INTO explayouts_zone ( identifier, layout_id, position, status ) VALUES ( 'main', $layoutId, 0, 2 )" );
        $zoneId = (int)$db->lastSerialID( 'explayouts_zone', 'id' );
        $db->query( "INSERT INTO explayouts_block ( definition_identifier, item_view_type, layout_id, name, parent_id, placeholder, position, status, view_type, zone_id ) VALUES ( 'hero', '', $layoutId, 'hero', 0, '', 0, 2, 'default', $zoneId )" );
        $blockId = (int)$db->lastSerialID( 'explayouts_block', 'id' );
        $db->query( "INSERT INTO explayouts_block_parameter ( block_id, name, value ) VALUES ( $blockId, 'title', 'Welcome' )" );
        expLayoutsBlockParameterTranslation::set( $blockId, 'title', 'ger-DE', 'Willkommen',
            expLayoutsTranslationStatus::hashOf( 'Welcome' ) );
        return $layoutId;
    }

    public function testDomainIsListedByTheCatalog(): void
    {
        $this->assertSame( 'expLayoutsServices', expServicesCatalog::domainClasses()['layouts'] ?? null );
        $services = expLayoutsServices::$services;
        $this->assertEqualsCanonicalizing(
            array( 'types', 'blockDefinitions', 'layout', 'translationStatus', 'createDraftFromPlan', 'updateDraft', 'createDraftOf', 'attachToNode' ),
            array_keys( $services ) );
        foreach ( array( 'types', 'blockDefinitions', 'layout', 'translationStatus' ) as $read )
            $this->assertEmpty( $services[$read]['write'] );
        foreach ( array( 'createDraftFromPlan', 'updateDraft', 'createDraftOf', 'attachToNode' ) as $write )
            $this->assertTrue( $services[$write]['write'] );
    }

    public function testBlockDefinitionsMarkTranslatableParameters(): void
    {
        $result = $this->call( 'blockDefinitions' );
        $this->assertTrue( $result['ok'] );

        $hero = $this->definition( $result['data'], 'hero' );
        $parameters = array();
        foreach ( $hero['parameters'] as $parameter )
            $parameters[$parameter['name']] = $parameter;
        $this->assertTrue( $parameters['title']['translatable'] );
        $this->assertTrue( $parameters['title']['content'] );
        $this->assertFalse( $parameters['image_url']['translatable'] );
        $this->assertArrayHasKey( 'options', $parameters['level'] );
        $this->assertFalse( $hero['has_collection'] );

        $features = $this->definition( $result['data'], 'features' );
        $this->assertContains( 'items.title', $features['translatable_fields'] );
    }

    public function testDisabledDefinitionIsNotListed(): void
    {
        $available = array_values( array_diff( $this->savedBlocks, array( 'hero' ) ) );
        eZINI::instance( 'explayouts.ini' )->setVariable( 'BlockSettings', 'AvailableBlocks', $available );

        $identifiers = array_column( $this->call( 'blockDefinitions' )['data'], 'identifier' );
        $this->assertNotContains( 'hero', $identifiers );
        $this->assertContains( 'features', $identifiers );
    }

    public function testTypesListSiteTypesOnly(): void
    {
        $result = $this->call( 'types' );
        $this->assertTrue( $result['ok'] );
        $identifiers = array_column( $result['data'], 'identifier' );
        $this->assertContains( '1_column', $identifiers );
        foreach ( expLayoutsLayoutType::getAvailableTypes( false ) as $type )
        {
            if ( $type['group'] === 'admin' )
                $this->assertNotContains( $type['identifier'], $identifiers );
        }
        $oneColumn = $result['data'][array_search( '1_column', $identifiers, true )];
        $this->assertContains( 'main', $oneColumn['zones'] );
    }

    public function testLayoutReturnsZonesBlocksTranslationsAndStatus(): void
    {
        $id = $this->layoutWithHero();
        $result = $this->call( 'layout', array( (string)$id ) );
        $this->assertTrue( $result['ok'] );

        $layout = $result['data'];
        $this->assertSame( $id, $layout['id'] );
        $this->assertStringStartsWith( 'svc_read', $layout['identifier'] );
        $this->assertSame( 2, $layout['status'] );
        $this->assertSame( 'eng-GB', $layout['main_language'] );
        $this->assertSame( 'main', $layout['zones'][0]['identifier'] );

        $block = $layout['zones'][0]['blocks'][0];
        $this->assertSame( 'hero', $block['definition'] );
        $this->assertSame( 'Welcome', $block['parameters']['title'] );
        $this->assertSame( array( 'ger-DE' => array( 'title' => 'Willkommen' ) ), $block['translations'] );
        $this->assertNull( $block['collection'] );
        $this->assertSame( array(), $layout['rules'] );
        $this->assertSame( 'complete', $layout['translation_status']['ger-DE'] );

        $status = $this->call( 'translationStatus', array( (string)$id ) );
        $this->assertTrue( $status['ok'] );
        $this->assertSame( 'eng-GB', $status['data']['main_language'] );
        $this->assertSame( 'complete', $status['data']['languages']['ger-DE'] );
        $this->assertNotContains( 'ger-DE', array_column( $status['data']['fields'], 'language' ) );

        $this->assertSame( 404, $this->call( 'layout', array( '999999' ) )['error']['code'] );
    }

    public function testNoRightToReadLayouts(): void
    {
        $id = $this->layoutWithHero();
        $class = eZContentClass::fetchByIdentifier( 'user' );
        if ( !$class instanceof eZContentClass )
            $this->markTestSkipped( 'needs the user class' );
        $object = $class->instantiate( self::ADMIN_ID );
        $userId = (int)$object->attribute( 'id' );
        $user = eZUser::create( $userId );
        $user->setAttribute( 'login', 'svc-reader-' . bin2hex( random_bytes( 3 ) ) );
        $user->setAttribute( 'email', $user->attribute( 'login' ) . '@example.invalid' );
        $user->store();
        $role = eZRole::create( 'Svc reader ' . $user->attribute( 'login' ) );
        $role->store();
        $role->appendPolicy( 'content', 'read' );
        $role->assignToUser( $userId );
        eZRole::expireCache();
        eZUser::purgeUserCacheByUserId( $userId );
        $this->actAs( eZUser::fetch( $userId ) );

        foreach ( array( array( 'layout', array( (string)$id ) ), array( 'blockDefinitions', array() ) ) as $call )
        {
            $result = $this->call( $call[0], $call[1] );
            $this->assertFalse( $result['ok'] );
            $this->assertSame( 403, $result['error']['code'] );
            $this->assertArrayNotHasKey( 'data', $result );
        }
    }
}
