<?php
/**
 * The content/hide listener: showing a hidden page publishes the layout draft attached to it and to every node below it
 * that becomes visible; a node that stays invisible below another hidden node keeps its draft, and a failure in the
 * listener never stops the show. On a throwaway database.
 *
 * Run: EXP_TEST_DB_USER=... EXP_TEST_DB_PASSWORD=... php vendor/bin/phpunit --no-coverage --group database extension/explayouts/tests/database/expLayoutsActivationOnShowTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/../fixtures/explayoutsdatabasetestcase.php';

#[Group( 'database' )]
class expLayoutsActivationOnShowTest extends expLayoutsDatabaseTestCase
{
    const ADMIN_ID = 14;
    const LISTENER = 'content/hide@expLayoutsContentPublishListener::shown';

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

    /** A new layout draft. @return array id and identifier */
    private function draft(): array
    {
        $plan = array(
            'plan' => 1,
            'name' => 'Shown page layout ' . ++self::$counter,
            'layout_type' => '1_column',
            'main_language' => 'eng-GB',
            'zones' => array( 'main' => array( array( 'definition' => 'hero', 'parameters' => array( 'title' => 'Welcome' ) ) ) ),
        );
        $result = $this->call( 'createDraftFromPlan', array(), array( 'plan' => json_encode( $plan ) ) );
        $this->assertTrue( $result['ok'], json_encode( $result ) );
        return array( (int)$result['data']['id'], (string)$result['data']['identifier'] );
    }

    /** A folder, published once, hidden when $hidden. @return int its node id */
    private function page( int $parentNodeId = 2, bool $hidden = false ): int
    {
        $folder = new ezpObject( 'folder', $parentNodeId, self::ADMIN_ID );
        $folder->name = 'Shown page ' . ++self::$counter;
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
        return $nodeId;
    }

    private function attach( int $layoutId, int $nodeId ): int
    {
        $result = $this->call( 'attachToNode', array( (string)$layoutId, (string)$nodeId ) );
        $this->assertTrue( $result['ok'], json_encode( $result ) );
        return (int)$result['data']['rule_id'];
    }

    /** Shows (or hides) a node through the content/hide operation. */
    private function toggle( int $nodeId ): void
    {
        $result = eZOperationHandler::execute( 'content', 'hide', array( 'node_id' => $nodeId ), null, true );
        $this->assertSame( eZModuleOperationInfo::STATUS_CONTINUE, $result['status'] );
    }

    private function invisible( int $nodeId ): int
    {
        return (int)eZContentObjectTreeNode::fetch( $nodeId )->attribute( 'is_invisible' );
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

    public function testShowingTheHiddenPagePublishesItsLayout(): void
    {
        $nodeId = $this->page( 2, true );
        $this->assertSame( 1, $this->invisible( $nodeId ) );
        list( $draftId, $identifier ) = $this->draft();
        $ruleId = $this->attach( $draftId, $nodeId );
        $this->assertWaiting( $identifier, $ruleId );

        $this->toggle( $nodeId );

        $this->assertSame( 0, $this->invisible( $nodeId ) );
        $this->assertLive( $identifier, $ruleId );
    }

    public function testHidingDoesNotPublish(): void
    {
        $nodeId = $this->page();
        list( $draftId, $identifier ) = $this->draft();
        $ruleId = $this->attach( $draftId, $nodeId );

        $this->toggle( $nodeId );

        $this->assertSame( 1, $this->invisible( $nodeId ) );
        $this->assertWaiting( $identifier, $ruleId );
    }

    public function testShowingAnAncestorActivatesTheLayoutBelow(): void
    {
        $parentId = $this->page( 2, true );
        $childId = $this->page( $parentId );
        $this->assertSame( 1, $this->invisible( $childId ) );
        list( $draftId, $identifier ) = $this->draft();
        $ruleId = $this->attach( $draftId, $childId );

        $this->toggle( $parentId );

        $this->assertSame( 0, $this->invisible( $childId ) );
        $this->assertLive( $identifier, $ruleId );
    }

    public function testLayoutBelowAStillHiddenNodeStaysADraft(): void
    {
        $parentId = $this->page( 2, true );
        $childId = $this->page( $parentId, true );
        list( $draftId, $identifier ) = $this->draft();
        $ruleId = $this->attach( $draftId, $childId );

        $this->toggle( $childId );

        $child = eZContentObjectTreeNode::fetch( $childId );
        $this->assertSame( 0, (int)$child->attribute( 'is_hidden' ), 'the child itself is shown' );
        $this->assertSame( 1, (int)$child->attribute( 'is_invisible' ), 'but stays invisible below its hidden parent' );
        $this->assertWaiting( $identifier, $ruleId );
    }

    public function testShowingAnAncestorKeepsTheDraftBelowAHiddenChild(): void
    {
        $parentId = $this->page( 2, true );
        $childId = $this->page( $parentId, true );
        list( $draftId, $identifier ) = $this->draft();
        $ruleId = $this->attach( $draftId, $childId );

        $this->toggle( $parentId );

        $this->assertSame( 0, $this->invisible( $parentId ) );
        $this->assertSame( 1, $this->invisible( $childId ), 'the child is still hidden itself' );
        $this->assertWaiting( $identifier, $ruleId );
    }

    public function testPublishWithContentDisabledLeavesTheDraft(): void
    {
        eZINI::instance( 'explayouts.ini' )->setVariable( 'ServiceSettings', 'PublishWithContent', 'disabled' );
        $nodeId = $this->page( 2, true );
        list( $draftId, $identifier ) = $this->draft();
        $ruleId = $this->attach( $draftId, $nodeId );

        $this->toggle( $nodeId );

        $this->assertSame( 0, $this->invisible( $nodeId ) );
        $this->assertWaiting( $identifier, $ruleId );
    }

    public function testListenerExceptionDoesNotStopTheShow(): void
    {
        $nodeId = $this->page( 2, true );
        list( $draftId, $identifier ) = $this->draft();
        $ruleId = $this->attach( $draftId, $nodeId );

        // publishing the draft reads its zones inside a transaction: without the table that read fails and, with
        // exception error handling, throws out of the layout publish into the listener
        $db = eZDB::instance();
        $db->setErrorHandling( eZDB::ERROR_HANDLING_EXCEPTIONS );
        $db->query( 'ALTER TABLE explayouts_zone RENAME TO explayouts_zone_away' );
        try
        {
            $this->toggle( $nodeId );
        }
        finally
        {
            $db->setErrorHandling( eZDB::ERROR_HANDLING_STANDARD );
            $db->query( 'ALTER TABLE explayouts_zone_away RENAME TO explayouts_zone' );
        }

        $this->assertSame( 0, $db->transactionCounter(), 'no transaction is left open' );
        $node = eZContentObjectTreeNode::fetch( $nodeId );
        $this->assertSame( 0, (int)$node->attribute( 'is_hidden' ) );
        $this->assertSame( 0, (int)$node->attribute( 'is_invisible' ) );
        $this->assertWaiting( $identifier, $ruleId );
    }
}
