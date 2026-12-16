<?php
/**
 * The content/publish listener publishes the layout draft attached to a visible node of the published object, holds it
 * while a workflow holds the content publish, leaves it a draft below a hidden node, never breaks the content publish,
 * and resolves the pending collection items of the object. On a throwaway database.
 *
 * Run: EXP_TEST_DB_USER=... EXP_TEST_DB_PASSWORD=... php vendor/bin/phpunit --no-coverage --group database extension/explayouts/tests/database/expLayoutsPublishWithContentTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/../fixtures/explayoutsdatabasetestcase.php';

/** A workflow event that holds the publish until the test lets it pass, as an approval does. */
class expLayoutsHoldTestEventType extends eZWorkflowEventType
{
    const TYPE = 'explayoutsholdtest';

    public static bool $accept = false;

    public function __construct()
    {
        parent::__construct( self::TYPE, 'Hold for the layouts test' );
        $this->setTriggerTypes( array( 'content' => array( 'publish' => array( 'before' ) ) ) );
    }

    public function execute( $process, $event )
    {
        return self::$accept ? eZWorkflowType::STATUS_ACCEPTED : eZWorkflowType::STATUS_DEFERRED_TO_CRON_REPEAT;
    }
}

#[Group( 'database' )]
class expLayoutsPublishWithContentTest extends expLayoutsDatabaseTestCase
{
    const ADMIN_ID = 14;
    const LISTENER = 'content/publish@expLayoutsContentPublishListener::published';

    private ?eZUser $previousUser = null;
    private static int $counter = 0;
    private $publishWithContent = null;

    protected function setUp(): void
    {
        parent::setUp();
        if ( !class_exists( 'expServiceBase' ) )
            $this->markTestSkipped( 'needs the expservices extension' );
        if ( !class_exists( 'expLayoutsCoreLayoutService' ) )
            $this->markTestSkipped( 'needs the explayouts_core extension' );
        eZContentLanguage::fetchByLocale( 'eng-GB', true );
        eZContentLanguage::expireCache();
        expLayoutsPublishHooks::removeListeners();
        expServiceBase::$trustRequest = true;
        expServiceBase::$postData = null;
        $this->previousUser = eZUser::currentUser();
        $this->actAs( eZUser::fetch( self::ADMIN_ID ) );

        $listeners = eZINI::instance()->variable( 'Event', 'Listeners' );
        $this->assertContains( self::LISTENER, is_array( $listeners ) ? $listeners : array(), 'site.ini [Event] Listeners[] of the package' );
        ezpEvent::resetInstance();
        ezpEvent::getInstance()->registerEventListeners();

        $ini = eZINI::instance( 'explayouts.ini' );
        $this->publishWithContent = $ini->hasVariable( 'ServiceSettings', 'PublishWithContent' ) ? $ini->variable( 'ServiceSettings', 'PublishWithContent' ) : null;
        $ini->setVariable( 'ServiceSettings', 'PublishWithContent', 'enabled' );
    }

    protected function tearDown(): void
    {
        $ini = eZINI::instance( 'explayouts.ini' );
        if ( $this->publishWithContent !== null )
            $ini->setVariable( 'ServiceSettings', 'PublishWithContent', $this->publishWithContent );
        ezpEvent::resetInstance();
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

    private function call( string $method, array $args = array(), ?array $post = null ): array
    {
        expServiceBase::$postData = $post;
        return expServiceBase::invoke( 'expLayoutsServices', $method, $args );
    }

    /** A new layout draft; $blocks replaces its hero block. @return array id and identifier */
    private function draft( ?array $blocks = null, array $refs = array() ): array
    {
        $plan = array(
            'plan' => 1,
            'name' => 'Page layout ' . ++self::$counter,
            'layout_type' => '1_column',
            'main_language' => 'eng-GB',
            'zones' => array( 'main' => $blocks ?? array( array( 'definition' => 'hero', 'parameters' => array( 'title' => 'Welcome' ) ) ) ),
        );
        $post = array( 'plan' => json_encode( $plan ) );
        if ( $refs )
            $post['refs'] = json_encode( $refs );
        $result = $this->call( 'createDraftFromPlan', array(), $post );
        $this->assertTrue( $result['ok'], json_encode( $result ) );
        return array( (int)$result['data']['id'], (string)$result['data']['identifier'] );
    }

    /** A folder below the root node, published once. @return array object id and node id */
    private function page( bool $hidden = false ): array
    {
        $folder = new ezpObject( 'folder', 2, self::ADMIN_ID );
        $folder->name = 'Landing page ' . ++self::$counter;
        $objectId = (int)$folder->object->attribute( 'id' );
        if ( $hidden )
        {
            foreach ( eZNodeAssignment::fetchForObject( $objectId, 1 ) as $assignment )
            {
                $assignment->setAttribute( 'is_hidden', 1 );
                $assignment->store();
            }
        }
        $folder->publish();
        $nodeId = (int)eZContentObject::fetch( $objectId )->attribute( 'main_node_id' );
        $this->assertGreaterThan( 0, $nodeId );
        return array( $objectId, $nodeId );
    }

    /** @return int the number of a new version of an object */
    private function newVersion( int $objectId ): int
    {
        eZContentObject::clearCache();
        return (int)eZContentObject::fetch( $objectId )->createNewVersion()->attribute( 'version' );
    }

    /** Publishes a version through the content/publish operation. @return array the operation result */
    private function publishVersion( int $objectId, int $version ): array
    {
        return (array)eZOperationHandler::execute( 'content', 'publish', array( 'object_id' => $objectId, 'version' => $version ) );
    }

    private function publishNewVersion( int $objectId ): array
    {
        return $this->publishVersion( $objectId, $this->newVersion( $objectId ) );
    }

    private function attach( int $layoutId, int $nodeId ): int
    {
        $result = $this->call( 'attachToNode', array( (string)$layoutId, (string)$nodeId ) );
        $this->assertTrue( $result['ok'], json_encode( $result ) );
        return (int)$result['data']['rule_id'];
    }

    private function assertLive( string $identifier, int $ruleId ): void
    {
        $published = expLayoutsLayout::fetchByIdentifier( $identifier, 2 );
        $this->assertInstanceOf( expLayoutsLayout::class, $published, 'the layout is published' );
        $this->assertNotInstanceOf( expLayoutsLayout::class, expLayoutsLayout::fetchByIdentifier( $identifier, 1 ), 'no draft is left' );
        $rule = expLayoutsRule::fetch( $ruleId );
        $this->assertSame( 1, (int)$rule->attribute( 'enabled' ) );
        $this->assertSame( (int)$published->attribute( 'id' ), (int)$rule->attribute( 'layout_id' ) );
    }

    private function assertWaiting( string $identifier, int $ruleId ): void
    {
        $this->assertInstanceOf( expLayoutsLayout::class, expLayoutsLayout::fetchByIdentifier( $identifier, 1 ), 'the layout is a draft' );
        $this->assertNotInstanceOf( expLayoutsLayout::class, expLayoutsLayout::fetchByIdentifier( $identifier, 2 ), 'the layout is not published' );
        $rule = expLayoutsRule::fetch( $ruleId );
        $this->assertSame( 0, (int)$rule->attribute( 'enabled' ) );
        $this->assertSame( $identifier, (string)$rule->attribute( 'activate_with_layout' ) );
    }

    public function testContentPublishPublishesTheAttachedDraft(): void
    {
        list( $objectId, $nodeId ) = $this->page();
        list( $draftId, $identifier ) = $this->draft();
        $ruleId = $this->attach( $draftId, $nodeId );
        $this->assertWaiting( $identifier, $ruleId );

        $result = $this->publishNewVersion( $objectId );

        $this->assertSame( eZModuleOperationInfo::STATUS_CONTINUE, $result['status'] );
        $this->assertLive( $identifier, $ruleId );
    }

    public function testPublishWithContentDisabledLeavesTheDraft(): void
    {
        eZINI::instance( 'explayouts.ini' )->setVariable( 'ServiceSettings', 'PublishWithContent', 'disabled' );
        list( $objectId, $nodeId ) = $this->page();
        list( $draftId, $identifier ) = $this->draft();
        $ruleId = $this->attach( $draftId, $nodeId );

        $this->publishNewVersion( $objectId );

        $this->assertWaiting( $identifier, $ruleId );
    }

    public function testApprovalWorkflowHoldsTheLayout(): void
    {
        list( $objectId, $nodeId ) = $this->page();
        list( $draftId, $identifier ) = $this->draft();
        $ruleId = $this->attach( $draftId, $nodeId );

        eZWorkflowEventType::registerEventType( expLayoutsHoldTestEventType::TYPE, 'expLayoutsHoldTestEventType' );
        $workflowIni = eZINI::instance( 'workflow.ini' );
        $types = $workflowIni->variable( 'EventSettings', 'AvailableEventTypes' );
        $workflowIni->setVariable( 'EventSettings', 'AvailableEventTypes', array_merge( $types, array( 'event_' . expLayoutsHoldTestEventType::TYPE ) ) );
        unset( $GLOBALS['eZWorkflowAllowedTypes'] );
        $workflow = eZWorkflow::create( self::ADMIN_ID );
        $workflow->setAttribute( 'name', 'Hold for the layouts test' );
        $workflow->setAttribute( 'version', 0 );
        $workflow->store();
        $workflowId = (int)$workflow->attribute( 'id' );
        $event = eZWorkflowEvent::create( $workflowId, 'event_' . expLayoutsHoldTestEventType::TYPE );
        $event->setAttribute( 'version', 0 );
        $event->setAttribute( 'placement', 1 );
        $event->store();
        $trigger = eZTrigger::createNew( 'content', 'publish', 'b', $workflowId );
        expLayoutsHoldTestEventType::$accept = false;

        try
        {
            $version = $this->newVersion( $objectId );
            $held = $this->publishVersion( $objectId, $version );
            $this->assertNotSame( eZModuleOperationInfo::STATUS_CONTINUE, $held['status'], 'the workflow holds the publish' );
            eZContentObject::clearCache();
            $this->assertNotSame( $version, (int)eZContentObject::fetch( $objectId )->attribute( 'current_version' ) );
            $this->assertWaiting( $identifier, $ruleId );

            expLayoutsHoldTestEventType::$accept = true;
            $done = $this->publishVersion( $objectId, $version );

            $this->assertSame( eZModuleOperationInfo::STATUS_CONTINUE, $done['status'] );
            eZContentObject::clearCache();
            $this->assertSame( $version, (int)eZContentObject::fetch( $objectId )->attribute( 'current_version' ) );
            $this->assertLive( $identifier, $ruleId );
        }
        finally
        {
            $trigger->remove();
            eZWorkflow::removeEvents( false, $workflowId, 0 );
            eZWorkflow::removeWorkflow( $workflowId, 0 );
            $workflowIni->setVariable( 'EventSettings', 'AvailableEventTypes', $types );
            unset( $GLOBALS['eZWorkflowAllowedTypes'] );
            expLayoutsHoldTestEventType::$accept = false;
        }
    }

    public function testDiscardedDraftDoesNotBreakTheContentPublish(): void
    {
        list( $objectId, $nodeId ) = $this->page();
        list( $draftId, $identifier ) = $this->draft();
        $ruleId = $this->attach( $draftId, $nodeId );
        ( new expLayoutsCoreLayoutService() )->delete( $draftId );

        $result = $this->publishNewVersion( $objectId );

        $this->assertSame( eZModuleOperationInfo::STATUS_CONTINUE, $result['status'] );
        $rule = expLayoutsRule::fetch( $ruleId );
        $this->assertSame( 0, (int)$rule->attribute( 'enabled' ) );
        // the deleted draft freed its identifier: the rule no longer waits for a later layout that takes it
        $this->assertSame( '', (string)$rule->attribute( 'activate_with_layout' ), $identifier );
    }

    public function testAttachADraftOfTheLayoutAlreadyLiveOnTheNode(): void
    {
        list( $objectId, $nodeId ) = $this->page();
        list( $draftId, $identifier ) = $this->draft();
        $liveRuleId = $this->attach( $draftId, $nodeId );
        $this->publishNewVersion( $objectId );
        $this->assertLive( $identifier, $liveRuleId );
        $publishedId = (int)expLayoutsLayout::fetchByIdentifier( $identifier, 2 )->attribute( 'id' );
        $rows = eZDB::instance()->arrayQuery( 'SELECT COUNT(*) AS n FROM explayouts_rule' );
        $rulesBefore = (int)$rows[0]['n'];

        $draftOf = $this->call( 'createDraftOf', array( (string)$publishedId ) );
        $this->assertTrue( $draftOf['ok'], json_encode( $draftOf ) );
        $result = $this->call( 'attachToNode', array( (string)$draftOf['data']['id'], (string)$nodeId ) );

        $this->assertTrue( $result['ok'], json_encode( $result ) );
        $this->assertSame( $liveRuleId, $result['data']['rule_id'], 'the live rule, not a second one' );
        $this->assertTrue( $result['data']['enabled'] );
        $this->assertSame( '', $result['data']['activate_with_layout'] );
        $this->assertNull( $result['data']['existing_rule'] );
        $rows = eZDB::instance()->arrayQuery( 'SELECT COUNT(*) AS n FROM explayouts_rule' );
        $this->assertSame( $rulesBefore, (int)$rows[0]['n'] );

        // a stale rule waiting for the same layout (left by an older attach) must not publish the fresh draft
        $rules = new expLayoutsCoreRuleService();
        $stale = $rules->create( (int)$draftOf['data']['id'], null, 0 );
        $staleId = (int)$stale->attribute( 'id' );
        $rules->setTargets( $staleId, array( array( 'type' => 'node', 'value' => (string)$nodeId ) ) );
        $stale = expLayoutsRule::fetch( $staleId );
        $stale->setAttribute( 'activate_with_layout', $identifier );
        $stale->store();

        $this->publishNewVersion( $objectId );

        $this->assertInstanceOf( expLayoutsLayout::class, expLayoutsLayout::fetchByIdentifier( $identifier, 1 ), 'the fresh draft stays a draft' );
        $this->assertSame( $publishedId, (int)expLayoutsLayout::fetchByIdentifier( $identifier, 2 )->attribute( 'id' ) );
        $this->assertSame( 0, (int)expLayoutsRule::fetch( $staleId )->attribute( 'enabled' ) );

        // publishing the layout by hand removes the stale rule: the node already shows this layout
        ( new expLayoutsCoreLayoutService() )->publish( (int)$draftOf['data']['id'] );
        $this->assertNotInstanceOf( expLayoutsRule::class, expLayoutsRule::fetch( $staleId ) );
        $live = expLayoutsRule::fetch( $liveRuleId );
        $this->assertSame( 1, (int)$live->attribute( 'enabled' ) );
        $this->assertSame( $publishedId, (int)$live->attribute( 'layout_id' ) );
    }

    public function testPublishWithContentIsAudited(): void
    {
        if ( !class_exists( 'expAudit' ) )
            $this->markTestSkipped( 'needs the audit' );
        require_once eZSys::rootDir() . '/tests/tests/kernel/classes/audit/fixtures/expaudittestfixtures.php';
        list( $objectId, $nodeId ) = $this->page();
        list( $draftId, $identifier ) = $this->draft();
        $ruleId = $this->attach( $draftId, $nodeId );
        $dir = expAuditTestFixtures::setUp( 'layouts-publish-with-content', array( 'AuditEventSettings/Branches' => array( 'explayouts' => 'expLayoutsAuditBranch' ), 'context' => null ) );
        try
        {
            $this->publishNewVersion( $objectId );
            expAudit::flush();
            $records = array();
            foreach ( glob( $dir . 'log/*' ) as $file )
                foreach ( file( $file, FILE_IGNORE_NEW_LINES ) as $line )
                {
                    $record = json_decode( $line, true );
                    if ( is_array( $record ) && ( $record['name'] ?? '' ) === 'content.explayouts.publishwithcontent' )
                        $records[] = $record;
                }
        }
        finally
        {
            expAuditTestFixtures::tearDown();
        }
        $this->assertLive( $identifier, $ruleId );
        $this->assertCount( 1, $records );
        $this->assertSame( self::ADMIN_ID, (int)( $records[0]['actor']['user_id'] ?? 0 ) );
        $this->assertSame( (int)expLayoutsLayout::fetchByIdentifier( $identifier, 2 )->attribute( 'id' ), (int)( $records[0]['object']['id'] ?? 0 ) );
        $this->assertSame( $objectId, (int)( $records[0]['x']['content_object_id'] ?? 0 ), json_encode( $records[0] ) );
    }

    public function testHiddenPagePublishKeepsTheLayoutADraft(): void
    {
        list( $objectId, $nodeId ) = $this->page( true );
        $this->assertSame( 1, (int)eZContentObjectTreeNode::fetch( $nodeId )->attribute( 'is_invisible' ) );
        list( $draftId, $identifier ) = $this->draft();
        $ruleId = $this->attach( $draftId, $nodeId );

        $result = $this->publishNewVersion( $objectId );

        $this->assertSame( eZModuleOperationInfo::STATUS_CONTINUE, $result['status'] );
        $this->assertWaiting( $identifier, $ruleId );
    }

    public function testPendingItemResolvedWhenItsObjectIsPublished(): void
    {
        $folder = new ezpObject( 'folder', 2, self::ADMIN_ID );
        $folder->name = 'Item published later ' . ++self::$counter;
        $itemObjectId = (int)$folder->object->attribute( 'id' );
        $blocks = array( array( 'definition' => 'list', 'collection' => array( 'type' => 'manual',
            'items' => array( array( 'object' => 'item:1' ) ) ) ) );
        list( $draftId ) = $this->draft( $blocks, array( 'item:1' => $itemObjectId ) );
        $item = $this->itemsOf( $draftId )[0];
        $this->assertSame( expLayoutsPlanValidator::PENDING, $item->attribute( 'value_type' ) );

        // the switch only governs the layout publish; pending items are resolved either way
        eZINI::instance( 'explayouts.ini' )->setVariable( 'ServiceSettings', 'PublishWithContent', 'disabled' );
        $folder->publish();

        $mainNodeId = (int)eZContentObject::fetch( $itemObjectId )->attribute( 'main_node_id' );
        $this->assertGreaterThan( 0, $mainNodeId );
        $item = $this->itemsOf( $draftId )[0];
        $this->assertSame( 'ez_content', $item->attribute( 'value_type' ) );
        $this->assertSame( $mainNodeId, (int)$item->attribute( 'value_id' ) );
    }

    /** @return expLayoutsCollectionItem[] the items of the first collection of a layout */
    private function itemsOf( int $layoutId ): array
    {
        foreach ( expLayoutsZone::fetchByLayout( $layoutId, 1 ) as $zone )
            foreach ( expLayoutsBlock::fetchByZone( (int)$zone->attribute( 'id' ), 1 ) as $block )
            {
                $collection = expLayoutsCollection::fetchByBlock( (int)$block->attribute( 'id' ) );
                if ( $collection instanceof expLayoutsCollection )
                    return expLayoutsCollectionItem::fetchByCollection( (int)$collection->attribute( 'id' ) );
            }
        $this->fail( "The layout $layoutId has no collection." );
    }
}
