<?php
/**
 * The page plan validator reports every fault of a plan at once and stores nothing, on a throwaway database.
 *
 * Run: EXP_TEST_DB_USER=... EXP_TEST_DB_PASSWORD=... php vendor/bin/phpunit --no-coverage --group database extension/explayouts/tests/database/expLayoutsPlanValidatorTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/../fixtures/explayoutsdatabasetestcase.php';

#[Group( 'database' )]
class expLayoutsPlanValidatorTest extends expLayoutsDatabaseTestCase
{
    const ADMIN_ID = 14;

    private ?eZUser $previousUser = null;

    protected function setUp(): void
    {
        parent::setUp();
        eZContentLanguage::fetchByLocale( 'eng-GB', true );
        eZContentLanguage::fetchByLocale( 'ger-DE', true );
        eZContentLanguage::expireCache();
        $this->previousUser = eZUser::currentUser();
        $this->actAs( eZUser::fetch( self::ADMIN_ID ) );
    }

    protected function tearDown(): void
    {
        if ( $this->previousUser instanceof eZUser )
            $this->actAs( $this->previousUser );
        $ini = eZINI::instance( 'explayouts.ini' );
        $ini->setVariable( 'ServiceSettings', 'MaxBlocksPerPlan', '40' );
        parent::tearDown();
    }

    private function actAs( eZUser $user ): void
    {
        // objects keep the access answer of the user they were asked for
        eZContentObject::clearCache();
        eZUser::setCurrentlyLoggedInUser( $user, (int)$user->attribute( 'contentobject_id' ) );
    }

    private function plan( ?array $blocks = null, array $over = array() ): array
    {
        if ( $blocks === null )
        {
            $blocks = array( array(
                'definition' => 'hero',
                'parameters' => array( 'title' => 'Welcome' ),
                'translations' => array( 'ger-DE' => array( 'title' => 'Willkommen' ) ),
            ) );
        }
        return $over + array(
            'plan' => 1,
            'name' => 'Landing',
            'layout_type' => '1_column',
            'main_language' => 'eng-GB',
            'zones' => array( 'main' => $blocks ),
        );
    }

    private function paths( array $problems ): array
    {
        return array_map( static function ( $problem ) { return $problem['path']; }, $problems );
    }

    private function messageAt( array $problems, string $path ): string
    {
        foreach ( $problems as $problem )
        {
            if ( $problem['path'] === $path )
                return $problem['message'];
        }
        $this->fail( "no problem at $path, got: " . implode( ', ', $this->paths( $problems ) ) );
    }

    /** An object of the folder class, (published, so the access check applies) in the given section. */
    private function objectInSection( int $section ): int
    {
        $class = eZContentClass::fetchByIdentifier( 'folder' );
        if ( !$class instanceof eZContentClass )
            $this->markTestSkipped( 'needs the folder class' );
        $object = $class->instantiate( self::ADMIN_ID );
        $object->setAttribute( 'section_id', $section );
        $object->setAttribute( 'status', eZContentObject::STATUS_PUBLISHED );
        $object->store();
        return (int)$object->attribute( 'id' );
    }

    /** A user whose only role may read the objects of section 1. */
    private function readerOfSectionOne(): eZUser
    {
        $class = eZContentClass::fetchByIdentifier( 'user' );
        if ( !$class instanceof eZContentClass )
            $this->markTestSkipped( 'needs the user class' );
        $object = $class->instantiate( self::ADMIN_ID );
        $userId = (int)$object->attribute( 'id' );
        $user = eZUser::create( $userId );
        $user->setAttribute( 'login', 'plan-reader-' . bin2hex( random_bytes( 3 ) ) );
        $user->setAttribute( 'email', $user->attribute( 'login' ) . '@example.invalid' );
        $user->store();
        $role = eZRole::create( 'Plan reader ' . $user->attribute( 'login' ) );
        $role->store();
        $role->appendPolicy( 'content', 'read', array( 'Section' => array( 1 ) ) );
        $role->assignToUser( $userId );
        eZRole::expireCache();
        eZUser::purgeUserCacheByUserId( $userId );
        return eZUser::fetch( $userId );
    }

    private function collectionBlock( array $items ): array
    {
        return array( 'definition' => 'list', 'collection' => array( 'type' => 'manual', 'items' => $items ) );
    }

    public function testValidPlanHasNoProblems(): void
    {
        $this->assertSame( array(), expLayoutsPlanValidator::validate( $this->plan() ) );
    }

    public function testUnknownDefinitionNamesTheBlockAndTheKnownOnes(): void
    {
        $problems = expLayoutsPlanValidator::validate( $this->plan( array( array( 'definition' => 'no_such_block' ) ) ) );
        $this->assertSame( array( 'zones.main.0.definition' ), $this->paths( $problems ) );
        $message = $this->messageAt( $problems, 'zones.main.0.definition' );
        $this->assertStringContainsString( 'no_such_block', $message );
        $this->assertStringContainsString( 'hero', $message );
    }

    public function testZoneNotOfTheLayoutType(): void
    {
        $plan = $this->plan();
        $plan['zones'] = array( 'sidebar' => $plan['zones']['main'] );
        $problems = expLayoutsPlanValidator::validate( $plan );
        $this->assertSame( array( 'zones.sidebar' ), $this->paths( $problems ) );
        $this->assertStringContainsString( 'main', $problems[0]['message'] );
    }

    public function testUnknownLayoutTypeAndAdminTypeRefused(): void
    {
        $problems = expLayoutsPlanValidator::validate( $this->plan( null, array( 'layout_type' => 'no_such_type' ) ) );
        $this->assertContains( 'layout_type', $this->paths( $problems ) );

        $admin = null;
        foreach ( expLayoutsLayoutType::getAvailableTypes( false ) as $type )
        {
            if ( $type['group'] === 'admin' )
                $admin = $type['identifier'];
        }
        if ( $admin === null )
            $this->markTestSkipped( 'no admin layout type configured' );
        $problems = expLayoutsPlanValidator::validate( $this->plan( null, array( 'layout_type' => $admin ) ) );
        $this->assertContains( 'layout_type', $this->paths( $problems ) );
    }

    public function testUnknownViewType(): void
    {
        $block = array( 'definition' => 'hero', 'view_type' => 'no_such_view' );
        $problems = expLayoutsPlanValidator::validate( $this->plan( array( $block ) ) );
        $this->assertSame( array( 'zones.main.0.view_type' ), $this->paths( $problems ) );
    }

    public function testUnknownParameterName(): void
    {
        $block = array( 'definition' => 'hero', 'parameters' => array( 'no_such_parameter' => 'x' ) );
        $problems = expLayoutsPlanValidator::validate( $this->plan( array( $block ) ) );
        $this->assertSame( array( 'zones.main.0.parameters.no_such_parameter' ), $this->paths( $problems ) );
    }

    public function testTranslationOfANonTranslatableParameter(): void
    {
        $block = array( 'definition' => 'hero', 'translations' => array( 'ger-DE' => array( 'image_url' => 'x.png' ) ) );
        $problems = expLayoutsPlanValidator::validate( $this->plan( array( $block ) ) );
        $this->assertSame( array( 'zones.main.0.translations.ger-DE.image_url' ), $this->paths( $problems ) );
    }

    public function testLanguageTheSiteDoesNotHave(): void
    {
        $block = array( 'definition' => 'hero', 'translations' => array( 'fre-FR' => array( 'title' => 'Bienvenue' ) ) );
        $problems = expLayoutsPlanValidator::validate( $this->plan( array( $block ), array( 'main_language' => 'fre-FR' ) ) );
        $paths = $this->paths( $problems );
        $this->assertContains( 'main_language', $paths );
        $this->assertContains( 'zones.main.0.translations.fre-FR', $paths );
        $this->assertCount( 2, $paths );
    }

    public function testItemReferenceWithoutRefs(): void
    {
        $block = $this->collectionBlock( array( array( 'object' => 'item:3' ) ) );
        $problems = expLayoutsPlanValidator::validate( $this->plan( array( $block ) ) );
        $this->assertSame( array( 'zones.main.0.collection.items.0.object' ), $this->paths( $problems ) );
        $this->assertStringContainsString( 'item:3', $problems[0]['message'] );

        $objectId = $this->objectInSection( 1 );
        $this->assertSame( array(), expLayoutsPlanValidator::validate( $this->plan( array( $block ) ), array( 'item:3' => $objectId ) ) );
    }

    public function testObjectTheCallerMayNotRead(): void
    {
        $objectId = $this->objectInSection( 99 );
        $block = $this->collectionBlock( array( array( 'object' => $objectId ) ) );
        $this->assertSame( array(), expLayoutsPlanValidator::validate( $this->plan( array( $block ) ) ), 'the editor reads it' );

        $this->actAs( $this->readerOfSectionOne() );
        $problems = expLayoutsPlanValidator::validate( $this->plan( array( $block ) ) );
        $this->assertSame( array( 'zones.main.0.collection.items.0.object' ), $this->paths( $problems ) );

        $problems = expLayoutsPlanValidator::validate( $this->plan( array( $this->collectionBlock( array( array( 'object' => 'item:1' ) ) ) ) ),
            array( 'item:1' => $objectId ) );
        $this->assertSame( array( 'zones.main.0.collection.items.0.object' ), $this->paths( $problems ), 'also through refs' );
    }

    public function testQueryTypeNotInAvailableQueries(): void
    {
        $block = array( 'definition' => 'list', 'collection' => array( 'type' => 'query', 'query' => array( 'type' => 'no_such_query', 'parameters' => array() ) ) );
        $problems = expLayoutsPlanValidator::validate( $this->plan( array( $block ) ) );
        $this->assertSame( array( 'zones.main.0.collection.query.type' ), $this->paths( $problems ) );

        $block['collection']['query']['type'] = 'children';
        $this->assertSame( array(), expLayoutsPlanValidator::validate( $this->plan( array( $block ) ) ) );
    }

    public function testQueryParameterTheQueryTypeDoesNotReadRefused(): void
    {
        $block = array( 'definition' => 'list', 'collection' => array( 'type' => 'query', 'query' => array( 'type' => 'children',
            'parameters' => array( 'parent_node_id' => 2, 'limit' => 5, 'title' => 'Overwritten', 'query_type' => 'tree' ) ) ) );
        $problems = expLayoutsPlanValidator::validate( $this->plan( array( $block ) ) );
        $this->assertSame( array( 'zones.main.0.collection.query.parameters.title', 'zones.main.0.collection.query.parameters.query_type' ),
            $this->paths( $problems ) );
        $this->assertStringContainsString( 'parent_node_id', $this->messageAt( $problems, 'zones.main.0.collection.query.parameters.title' ) );

        unset( $block['collection']['query']['parameters']['title'], $block['collection']['query']['parameters']['query_type'] );
        $this->assertSame( array(), expLayoutsPlanValidator::validate( $this->plan( array( $block ) ) ) );

        $block['collection']['query'] = array( 'type' => 'exponential_content_search', 'parameters' => array( 'parent_location_id' => 2, 'sort_type' => 'content_name', 'limit' => 3 ) );
        $this->assertSame( array(), expLayoutsPlanValidator::validate( $this->plan( array( $block ) ) ), 'the names of the handler\'s own parameters' );
    }

    public function testEveryQueryNodeParameterMustBeReadable(): void
    {
        $query = static function ( string $type, array $parameters ): array {
            return array( 'definition' => 'list', 'collection' => array( 'type' => 'query', 'query' => array( 'type' => $type, 'parameters' => $parameters ) ) );
        };
        $blocks = array(
            $query( 'exponential_content_search', array( 'parent_location_id' => 999999, 'parent_node_id' => 2 ) ),
            $query( 'parent', array( 'node_id' => 999999 ) ),
        );
        $problems = expLayoutsPlanValidator::validate( $this->plan( $blocks ) );
        $this->assertSame( array( 'zones.main.0.collection.query.parameters.parent_location_id', 'zones.main.1.collection.query.parameters.node_id' ),
            $this->paths( $problems ) );

        // node 5 (users) is not in section 1
        $blocks = array( $query( 'exponential_content_search', array( 'parent_location_id' => 5 ) ) );
        $this->assertSame( array(), expLayoutsPlanValidator::validate( $this->plan( $blocks ) ), 'the editor reads it' );
        $this->actAs( $this->readerOfSectionOne() );
        $this->assertSame( array( 'zones.main.0.collection.query.parameters.parent_location_id' ),
            $this->paths( expLayoutsPlanValidator::validate( $this->plan( $blocks ) ) ) );
    }

    public function testGalleryParentNodeMustBeReadable(): void
    {
        // node 5 (users) is not in section 1
        $blocks = array( array( 'definition' => 'gallery', 'parameters' => array( 'parent_node_id' => 5 ) ) );
        $this->assertSame( array(), expLayoutsPlanValidator::validate( $this->plan( $blocks ) ), 'the editor reads it' );
        $this->actAs( $this->readerOfSectionOne() );
        $this->assertSame( array( 'zones.main.0.parameters.parent_node_id' ), $this->paths( expLayoutsPlanValidator::validate( $this->plan( $blocks ) ) ) );
        $blocks[0]['parameters']['parent_node_id'] = 2;
        $this->assertSame( array(), expLayoutsPlanValidator::validate( $this->plan( $blocks ) ) );
    }

    public function testSingleNodeMustBeReadable(): void
    {
        $blocks = array( array( 'definition' => 'single', 'parameters' => array( 'node_id' => 5 ) ) );
        $this->assertSame( array(), expLayoutsPlanValidator::validate( $this->plan( $blocks ) ), 'the editor reads it' );
        $this->actAs( $this->readerOfSectionOne() );
        $this->assertSame( array( 'zones.main.0.parameters.node_id' ), $this->paths( expLayoutsPlanValidator::validate( $this->plan( $blocks ) ) ) );
        $blocks[0]['parameters']['node_id'] = 999999;
        $this->assertSame( array( 'zones.main.0.parameters.node_id' ), $this->paths( expLayoutsPlanValidator::validate( $this->plan( $blocks ) ) ) );
    }

    public function testQueryLocationAndTopicMustBeReadable(): void
    {
        $objectId = $this->objectInSection( 99 );
        $query = static function ( string $type, array $parameters ): array {
            return array( 'definition' => 'list', 'collection' => array( 'type' => 'query', 'query' => array( 'type' => $type, 'parameters' => $parameters ) ) );
        };
        $blocks = array(
            $query( 'exp_content_relation_list', array( 'location_id' => 5 ) ),
            $query( 'content_by_topic', array( 'topic_content_id' => $objectId ) ),
        );
        $this->assertSame( array(), expLayoutsPlanValidator::validate( $this->plan( $blocks ) ), 'the editor reads them' );
        $this->actAs( $this->readerOfSectionOne() );
        $this->assertSame( array( 'zones.main.0.collection.query.parameters.location_id', 'zones.main.1.collection.query.parameters.topic_content_id' ),
            $this->paths( expLayoutsPlanValidator::validate( $this->plan( $blocks ) ) ) );
    }

    public function testMoreBlocksThanMaxBlocksPerPlan(): void
    {
        $blocks = array();
        for ( $i = 0; $i < 41; $i++ )
            $blocks[] = array( 'definition' => 'hero' );
        $problems = expLayoutsPlanValidator::validate( $this->plan( $blocks ) );
        $this->assertSame( array( 'zones' ), $this->paths( $problems ) );
        $this->assertStringContainsString( '40', $problems[0]['message'] );

        eZINI::instance( 'explayouts.ini' )->setVariable( 'ServiceSettings', 'MaxBlocksPerPlan', '41' );
        $this->assertSame( array(), expLayoutsPlanValidator::validate( $this->plan( $blocks ) ) );
    }

    public function testAllProblemsAreReportedTogether(): void
    {
        $blocks = array(
            array( 'definition' => 'no_such_block' ),
            array( 'definition' => 'hero', 'translations' => array( 'ger-DE' => array( 'image_url' => 'x.png' ) ) ),
            array( 'definition' => 'hero', 'translations' => array( 'fre-FR' => array( 'title' => 'x' ) ) ),
        );
        $problems = expLayoutsPlanValidator::validate( $this->plan( $blocks ) );
        $this->assertSame(
            array( 'zones.main.0.definition', 'zones.main.1.translations.ger-DE.image_url', 'zones.main.2.translations.fre-FR' ),
            $this->paths( $problems ) );
    }

    public function testPlanVersionOtherThanOneRefused(): void
    {
        $problems = expLayoutsPlanValidator::validate( $this->plan( null, array( 'plan' => 2 ) ) );
        $this->assertContains( 'plan', $this->paths( $problems ) );
        $plan = $this->plan();
        unset( $plan['plan'] );
        $this->assertContains( 'plan', $this->paths( expLayoutsPlanValidator::validate( $plan ) ) );
    }

    public function testSiteLanguagesListsTheLocalesOfTheSite(): void
    {
        $this->assertContains( 'eng-GB', expLayoutsPlanValidator::siteLanguages() );
        $this->assertContains( 'ger-DE', expLayoutsPlanValidator::siteLanguages() );
    }
}
