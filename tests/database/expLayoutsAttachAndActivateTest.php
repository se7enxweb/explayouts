<?php
/**
 * attachToNode stores a disabled rule that waits for the layout identifier; publishing the layout, on either publish
 * path, enables it unless another enabled rule already targets the node. On a throwaway database.
 *
 * Run: EXP_TEST_DB_USER=... EXP_TEST_DB_PASSWORD=... php vendor/bin/phpunit --no-coverage --group database extension/explayouts/tests/database/expLayoutsAttachAndActivateTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/../fixtures/explayoutsdatabasetestcase.php';

#[Group( 'database' )]
class expLayoutsAttachAndActivateTest extends expLayoutsDatabaseTestCase
{
    const ADMIN_ID = 14;

    private ?eZUser $previousUser = null;
    private static int $counter = 0;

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
    }

    protected function tearDown(): void
    {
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

    /** A user of its own (no groups): only the policies given here apply. */
    private function userWithPolicies( array $policies ): eZUser
    {
        $class = eZContentClass::fetchByIdentifier( 'user' );
        if ( !$class instanceof eZContentClass )
            $this->markTestSkipped( 'needs the user class' );
        $object = $class->instantiate( self::ADMIN_ID );
        $userId = (int)$object->attribute( 'id' );
        $user = eZUser::create( $userId );
        $user->setAttribute( 'login', 'svc-attach-' . ++self::$counter . '-' . bin2hex( random_bytes( 3 ) ) );
        $user->setAttribute( 'email', $user->attribute( 'login' ) . '@example.invalid' );
        $user->store();
        $role = eZRole::create( 'Svc attach ' . $user->attribute( 'login' ) );
        $role->store();
        foreach ( $policies as $policy )
            $role->appendPolicy( $policy[0], $policy[1], isset( $policy[2] ) ? $policy[2] : array() );
        $role->assignToUser( $userId );
        eZRole::expireCache();
        eZUser::purgeUserCacheByUserId( $userId );
        return eZUser::fetch( $userId );
    }

    /** A new layout draft with one hero block. @return array id and identifier */
    private function draft(): array
    {
        $plan = array(
            'plan' => 1,
            'name' => 'Attach ' . ++self::$counter,
            'layout_type' => '1_column',
            'main_language' => 'eng-GB',
            'zones' => array( 'main' => array( array( 'definition' => 'hero', 'parameters' => array( 'title' => 'Welcome' ) ) ) ),
        );
        $result = $this->call( 'createDraftFromPlan', array(), array( 'plan' => json_encode( $plan ) ) );
        $this->assertTrue( $result['ok'], json_encode( $result ) );
        return array( (int)$result['data']['id'], (string)$result['data']['identifier'] );
    }

    /** A published layout. @return int its id */
    private function publishedLayout(): int
    {
        $published = ( new expLayoutsCoreLayoutService() )->publish( $this->draft()[0] );
        return (int)$published->attribute( 'id' );
    }

    /** A published folder below the root node. @return int its node id */
    private function folderNode(): int
    {
        $folder = new ezpObject( 'folder', 2, self::ADMIN_ID );
        $folder->name = 'Attach page ' . ++self::$counter;
        $objectId = $folder->publish();
        $nodeId = (int)eZContentObject::fetch( $objectId )->attribute( 'main_node_id' );
        $this->assertGreaterThan( 0, $nodeId );
        return $nodeId;
    }

    private function attach( int $layoutId, int $nodeId ): array
    {
        return $this->call( 'attachToNode', array( (string)$layoutId, (string)$nodeId ) );
    }

    /** @return expLayoutsRule[] the rules waiting for the layout of an identifier */
    private function waitingRules( string $identifier ): array
    {
        return eZPersistentObject::fetchObjectList( expLayoutsRule::definition(), null,
            array( 'activate_with_layout' => $identifier ), null, null, true );
    }

    private function ruleCount(): int
    {
        $rows = eZDB::instance()->arrayQuery( 'SELECT COUNT(*) AS n FROM explayouts_rule' );
        return (int)$rows[0]['n'];
    }

    public function testRuleTableHasActivateWithLayout(): void
    {
        $db = eZDB::instance();
        $this->assertTrue( expLayoutsSchemaUpgrade::columnExists( $db, 'explayouts_rule', 'activate_with_layout' ), 'after the seed' );

        $this->oldSchema();
        $this->assertFalse( expLayoutsSchemaUpgrade::columnExists( $db, 'explayouts_rule', 'activate_with_layout' ) );
        $this->assertTrue( expLayoutsSchemaUpgrade::isPending() );
        $joined = implode( "\n", expLayoutsSchemaUpgrade::run( $db, 'eng-GB', true )['pending'] );
        $this->assertStringContainsString( 'activate_with_layout', $joined );

        $result = expLayoutsSchemaUpgrade::run( $db, 'eng-GB', false );
        $this->assertSame( array(), $result['errors'] );
        $this->assertTrue( expLayoutsSchemaUpgrade::columnExists( $db, 'explayouts_rule', 'activate_with_layout' ), 'after the update file' );
        $this->assertFalse( expLayoutsSchemaUpgrade::isPending() );
        $this->assertSame( array(), expLayoutsSchemaUpgrade::run( $db, 'eng-GB', true )['pending'] );
    }

    public function testAttachStoresAnInactiveRuleKeyedByIdentifier(): void
    {
        list( $draftId, $identifier ) = $this->draft();
        $nodeId = $this->folderNode();

        $result = $this->attach( $draftId, $nodeId );

        $this->assertTrue( $result['ok'], json_encode( $result ) );
        $this->assertFalse( $result['data']['enabled'] );
        $this->assertSame( $identifier, $result['data']['activate_with_layout'] );
        $this->assertNull( $result['data']['existing_rule'] );
        $rule = expLayoutsRule::fetch( $result['data']['rule_id'] );
        $this->assertInstanceOf( expLayoutsRule::class, $rule );
        $this->assertSame( 0, (int)$rule->attribute( 'enabled' ) );
        $this->assertSame( $draftId, (int)$rule->attribute( 'layout_id' ) );
        $this->assertSame( $identifier, $rule->attribute( 'activate_with_layout' ) );
        $targets = $rule->targets();
        $this->assertCount( 1, $targets );
        $this->assertSame( 'node', $targets[0]->attribute( 'target_type' ) );
        $this->assertSame( (string)$nodeId, (string)$targets[0]->attribute( 'target_value' ) );
        $this->assertSame( 1, (int)expLayoutsLayout::fetch( $draftId )->attribute( 'status' ) );
    }

    public function testAttachTwiceReturnsTheSameRule(): void
    {
        list( $draftId, $identifier ) = $this->draft();
        $nodeId = $this->folderNode();

        $first = $this->attach( $draftId, $nodeId );
        $second = $this->attach( $draftId, $nodeId );

        $this->assertTrue( $second['ok'], json_encode( $second ) );
        $this->assertSame( $first['data']['rule_id'], $second['data']['rule_id'] );
        $this->assertCount( 1, $this->waitingRules( $identifier ) );
    }

    public function testAttachRefusesPublishedLayoutAndUnreadableNode(): void
    {
        $publishedId = $this->publishedLayout();
        $nodeId = $this->folderNode();
        $before = $this->ruleCount();

        $published = $this->attach( $publishedId, $nodeId );
        $this->assertFalse( $published['ok'] );
        $this->assertSame( 409, $published['error']['code'] );
        $this->assertStringContainsString( 'createDraftOf', $published['error']['message'] );

        $this->assertSame( 404, $this->attach( $this->draft()[0], 999999 )['error']['code'] );

        $draftId = $this->draft()[0];
        $this->actAs( $this->userWithPolicies( array( array( 'explayouts', 'read' ), array( 'explayouts', 'edit' ) ) ) );
        $unreadable = $this->attach( $draftId, $nodeId );
        $this->assertFalse( $unreadable['ok'] );
        $this->assertSame( 403, $unreadable['error']['code'] );

        $this->actAs( $this->userWithPolicies( array( array( 'explayouts', 'read' ), array( 'content', 'read' ) ) ) );
        $this->assertSame( 403, $this->attach( $draftId, $nodeId )['error']['code'] );

        $this->assertSame( $before, $this->ruleCount() );
    }

    public function testAttachRefusesANodeTheCallerCannotEdit(): void
    {
        $draftId = $this->draft()[0];
        $nodeId = $this->folderNode();
        $before = $this->ruleCount();
        $this->actAs( $this->userWithPolicies( array( array( 'explayouts', 'read' ), array( 'explayouts', 'edit' ), array( 'content', 'read' ) ) ) );

        $this->assertTrue( eZContentObjectTreeNode::fetch( $nodeId )->canRead() );
        $result = $this->attach( $draftId, $nodeId );

        $this->assertFalse( $result['ok'] );
        $this->assertSame( 403, $result['error']['code'] );
        $this->assertSame( $before, $this->ruleCount() );
    }

    public function testAttachIsAuditedWithTheCallerOnce(): void
    {
        if ( !class_exists( 'expAudit' ) )
            $this->markTestSkipped( 'needs the audit' );
        require_once eZSys::rootDir() . '/tests/tests/kernel/classes/audit/fixtures/expaudittestfixtures.php';
        $draftId = $this->draft()[0];
        $nodeId = $this->folderNode();
        $user = $this->userWithPolicies( array( array( 'explayouts', 'read' ), array( 'explayouts', 'edit' ),
            array( 'content', 'read' ), array( 'content', 'edit' ) ) );
        $userId = (int)$user->attribute( 'contentobject_id' );
        $dir = expAuditTestFixtures::setUp( 'layouts-attach', array( 'AuditEventSettings/Branches' => array( 'explayouts' => 'expLayoutsAuditBranch' ), 'context' => null ) );
        try
        {
            $this->actAs( $user );
            $first = $this->attach( $draftId, $nodeId );
            $this->assertTrue( $first['ok'], json_encode( $first ) );
            // the waiting rule is returned: nothing written, nothing audited
            $this->assertSame( $first['data']['rule_id'], $this->attach( $draftId, $nodeId )['data']['rule_id'] );
            expAudit::flush();
            $records = array();
            foreach ( glob( $dir . 'log/*' ) as $file )
                foreach ( file( $file, FILE_IGNORE_NEW_LINES ) as $line )
                {
                    $record = json_decode( $line, true );
                    if ( is_array( $record ) && strpos( (string)( $record['name'] ?? '' ), 'content.explayouts.' ) === 0 )
                        $records[] = $record;
                }
        }
        finally
        {
            expAuditTestFixtures::tearDown();
        }
        $this->assertSame( array( 'content.explayouts.service.attachtonode' ), array_column( $records, 'name' ) );
        $this->assertSame( $userId, (int)( $records[0]['actor']['user_id'] ?? 0 ) );
        $this->assertSame( $draftId, (int)( $records[0]['object']['id'] ?? 0 ) );
    }

    public function testActivationThroughLegacyPublish(): void
    {
        list( $draftId, $identifier ) = $this->draft();
        $ruleId = $this->attach( $draftId, $this->folderNode() )['data']['rule_id'];

        expLayoutsLayout::fetch( $draftId )->publish();

        $rule = expLayoutsRule::fetch( $ruleId );
        $this->assertSame( 1, (int)$rule->attribute( 'enabled' ) );
        $this->assertSame( $draftId, (int)$rule->attribute( 'layout_id' ) );
        $this->assertSame( 2, (int)expLayoutsLayout::fetch( $draftId )->attribute( 'status' ) );
        $this->assertSame( '', (string)$rule->attribute( 'activate_with_layout' ) );
        $this->assertCount( 0, $this->waitingRules( $identifier ) );
    }

    public function testActivationThroughCorePublish(): void
    {
        $publishedId = $this->publishedLayout();
        $draft = $this->call( 'createDraftOf', array( (string)$publishedId ) );
        $this->assertTrue( $draft['ok'], json_encode( $draft ) );
        $draftId = (int)$draft['data']['id'];
        $this->assertNotSame( $publishedId, $draftId );
        $ruleId = $this->attach( $draftId, $this->folderNode() )['data']['rule_id'];

        $published = ( new expLayoutsCoreLayoutService() )->publish( $draftId );

        $this->assertSame( $publishedId, (int)$published->attribute( 'id' ) );
        $this->assertNotInstanceOf( expLayoutsLayout::class, expLayoutsLayout::fetch( $draftId ), 'the draft row is gone' );
        $rule = expLayoutsRule::fetch( $ruleId );
        $this->assertSame( 1, (int)$rule->attribute( 'enabled' ) );
        $this->assertSame( $publishedId, (int)$rule->attribute( 'layout_id' ) );
        $this->assertSame( '', (string)$rule->attribute( 'activate_with_layout' ) );
    }

    /** Deleting a never published draft ends the wait: a later layout that takes the free identifier does not activate the rule. */
    public function testAWaitingRuleStopsWaitingWhenItsDraftIsDeleted(): void
    {
        list( $draftId, $identifier ) = $this->draft();
        $ruleId = $this->attach( $draftId, $this->folderNode() )['data']['rule_id'];

        $this->assertTrue( ( new expLayoutsCoreLayoutService() )->delete( $draftId ) );
        $rule = expLayoutsRule::fetch( $ruleId );
        $this->assertSame( 0, (int)$rule->attribute( 'enabled' ) );
        $this->assertSame( '', (string)$rule->attribute( 'activate_with_layout' ) );
        $this->assertCount( 0, $this->waitingRules( $identifier ) );

        $other = expLayoutsLayout::create( $identifier, 'Someone else', '1_column' );
        $other->setAttribute( 'status', 1 );
        $other->store();
        $published = ( new expLayoutsCoreLayoutService() )->publish( (int)$other->attribute( 'id' ) );
        $this->assertInstanceOf( expLayoutsLayout::class, $published );
        $this->assertSame( 0, (int)expLayoutsRule::fetch( $ruleId )->attribute( 'enabled' ), 'the rule of the deleted draft stays off' );
    }

    /** A rule waiting for $identifier, made the way an older attach or an administrator could have left it. */
    private function waitingRule( int $layoutId, string $identifier, array $targets, array $conditions = array(), int $enabled = 0 ): int
    {
        $rules = new expLayoutsCoreRuleService();
        $ruleId = (int)$rules->create( $layoutId, null, $enabled )->attribute( 'id' );
        $rules->setTargets( $ruleId, $targets );
        $rules->setConditions( $ruleId, $conditions );
        $rule = expLayoutsRule::fetch( $ruleId );
        $rule->setAttribute( 'activate_with_layout', $identifier );
        $rule->store();
        return $ruleId;
    }

    public function testOnlyAPlainStaleRuleIsRemoved(): void
    {
        $nodeId = $this->folderNode();
        $otherNodeId = $this->folderNode();
        list( $firstDraftId, $identifier ) = $this->draft();
        $liveRuleId = $this->attach( $firstDraftId, $nodeId )['data']['rule_id'];
        $publishedId = (int)( new expLayoutsCoreLayoutService() )->publish( $firstDraftId )->attribute( 'id' );
        $this->assertSame( 1, (int)expLayoutsRule::fetch( $liveRuleId )->attribute( 'enabled' ) );
        $draftId = (int)$this->call( 'createDraftOf', array( (string)$publishedId ) )['data']['id'];

        $node = array( 'type' => 'node', 'value' => (string)$nodeId );
        $plain = $this->waitingRule( $draftId, $identifier, array( $node ) );
        // enabled by hand on another published layout, the waiting mark left behind
        $otherId = $this->publishedLayout();
        $enabledByHand = $this->waitingRule( $otherId, $identifier, array( $node ), array(), 1 );
        $twoNodes = $this->waitingRule( $draftId, $identifier, array( $node, array( 'type' => 'node', 'value' => (string)$otherNodeId ) ) );
        $retargeted = $this->waitingRule( $draftId, $identifier, array( $node, array( 'type' => 'path', 'value' => '/landing' ) ) );
        $conditioned = $this->waitingRule( $draftId, $identifier, array( $node ), array( array( 'type' => 'siteaccess', 'value' => '["site"]' ) ) );

        $this->assertSame( array( $plain, $twoNodes, $retargeted, $conditioned ),
            array_map( static function ( $rule ) { return (int)$rule->attribute( 'id' ); }, expLayoutsRuleActivation::waitingRules( $identifier ) ),
            'a rule enabled by hand does not wait' );

        ( new expLayoutsCoreLayoutService() )->publish( $draftId );

        $this->assertNotInstanceOf( expLayoutsRule::class, expLayoutsRule::fetch( $plain ), 'the plain stale rule is removed' );
        $byHand = expLayoutsRule::fetch( $enabledByHand );
        $this->assertInstanceOf( expLayoutsRule::class, $byHand, 'a rule enabled by hand is not removed' );
        $this->assertSame( $otherId, (int)$byHand->attribute( 'layout_id' ), 'nor repointed' );
        $this->assertSame( 1, (int)$byHand->attribute( 'enabled' ) );
        foreach ( array( $twoNodes, $retargeted, $conditioned ) as $ruleId )
        {
            $rule = expLayoutsRule::fetch( $ruleId );
            $this->assertInstanceOf( expLayoutsRule::class, $rule, "rule $ruleId is kept" );
            $this->assertSame( 0, (int)$rule->attribute( 'enabled' ), "rule $ruleId stays disabled" );
            $this->assertSame( $identifier, (string)$rule->attribute( 'activate_with_layout' ), "rule $ruleId keeps waiting" );
        }
        $this->assertSame( 1, (int)expLayoutsRule::fetch( $liveRuleId )->attribute( 'enabled' ) );
        $this->assertSame( $publishedId, (int)expLayoutsRule::fetch( $liveRuleId )->attribute( 'layout_id' ) );
    }

    public function testNodeAlreadyHasALayout(): void
    {
        $nodeId = $this->folderNode();
        $otherId = $this->publishedLayout();
        $rules = new expLayoutsCoreRuleService();
        $existing = $rules->create( $otherId, null, 1 );
        $existingId = (int)$existing->attribute( 'id' );
        $rules->setTargets( $existingId, array( array( 'type' => 'node', 'value' => (string)$nodeId ) ) );
        list( $draftId, $identifier ) = $this->draft();

        $result = $this->attach( $draftId, $nodeId );

        $this->assertTrue( $result['ok'], json_encode( $result ) );
        $this->assertSame( array( 'id' => $existingId, 'layout_id' => $otherId, 'priority' => (int)$existing->attribute( 'priority' ) ),
            $result['data']['existing_rule'] );
        $ruleId = (int)$result['data']['rule_id'];

        $published = ( new expLayoutsCoreLayoutService() )->publish( $draftId );
        $publishedId = (int)$published->attribute( 'id' );

        $rule = expLayoutsRule::fetch( $ruleId );
        $this->assertSame( 0, (int)$rule->attribute( 'enabled' ), 'publishing does not override the enabled rule' );
        $this->assertSame( $publishedId, (int)$rule->attribute( 'layout_id' ) );
        $this->assertSame( $identifier, (string)$rule->attribute( 'activate_with_layout' ) );
        $existing = expLayoutsRule::fetch( $existingId );
        $this->assertSame( 1, (int)$existing->attribute( 'enabled' ) );
        $this->assertSame( $otherId, (int)$existing->attribute( 'layout_id' ) );

        $report = expLayoutsRuleActivation::activateFor( $published );
        $this->assertSame( array(), $report['activated'] );
        $this->assertSame( array( $ruleId => $existingId ), $report['blocked'] );
        $this->assertSame( $existingId, (int)expLayoutsRuleActivation::blockingRule( $nodeId, $ruleId )->attribute( 'id' ) );
        $this->assertNull( expLayoutsRuleActivation::blockingRule( $nodeId, $existingId ) );
    }
}
