<?php
/**
 * The write services of the layouts domain create and change layout drafts only, as the calling user, validate a plan
 * or a patch as a whole before the first write and are audited with the caller, on a throwaway database.
 *
 * Run: EXP_TEST_DB_USER=... EXP_TEST_DB_PASSWORD=... php vendor/bin/phpunit --no-coverage --group database extension/explayouts/tests/database/expLayoutsServicesWriteTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/../fixtures/explayoutsdatabasetestcase.php';

#[Group( 'database' )]
class expLayoutsServicesWriteTest extends expLayoutsDatabaseTestCase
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
        eZContentLanguage::fetchByLocale( 'ger-DE', true );
        eZContentLanguage::expireCache();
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
        $user->setAttribute( 'login', 'svc-writer-' . ++self::$counter . '-' . bin2hex( random_bytes( 3 ) ) );
        $user->setAttribute( 'email', $user->attribute( 'login' ) . '@example.invalid' );
        $user->store();
        $role = eZRole::create( 'Svc writer ' . $user->attribute( 'login' ) );
        $role->store();
        foreach ( $policies as $policy )
            $role->appendPolicy( $policy[0], $policy[1], isset( $policy[2] ) ? $policy[2] : array() );
        $role->assignToUser( $userId );
        eZRole::expireCache();
        eZUser::purgeUserCacheByUserId( $userId );
        return eZUser::fetch( $userId );
    }

    private function plan( array $over = array() ): array
    {
        return $over + array(
            'plan' => 1,
            'name' => 'Landing ' . ++self::$counter,
            'layout_type' => '1_column',
            'main_language' => 'eng-GB',
            'zones' => array( 'main' => array(
                array(
                    'definition' => 'hero',
                    'parameters' => array( 'title' => 'Welcome', 'level' => '1' ),
                    'translations' => array( 'ger-DE' => array( 'title' => 'Willkommen' ) ),
                ),
                array( 'definition' => 'hero', 'parameters' => array( 'title' => 'Second' ) ),
            ) ),
        );
    }

    private function rows( string $table ): int
    {
        $rows = eZDB::instance()->arrayQuery( "SELECT COUNT(*) AS n FROM $table" );
        return (int)$rows[0]['n'];
    }

    private function counts(): array
    {
        $counts = array();
        foreach ( array( 'explayouts_layout', 'explayouts_zone', 'explayouts_block', 'explayouts_block_parameter',
                         'explayouts_block_parameter_translation', 'explayouts_collection', 'explayouts_collection_item' ) as $table )
            $counts[$table] = $this->rows( $table );
        return $counts;
    }

    /** @return expLayoutsBlock[] the blocks of a layout in its own status, by position */
    private function blocksOf( int $layoutId ): array
    {
        $layout = expLayoutsLayout::fetch( $layoutId );
        $blocks = array();
        foreach ( expLayoutsZone::fetchByLayout( $layoutId, (int)$layout->attribute( 'status' ) ) as $zone )
            foreach ( expLayoutsBlock::fetchByZone( (int)$zone->attribute( 'id' ), (int)$layout->attribute( 'status' ) ) as $block )
                $blocks[] = $block;
        return $blocks;
    }

    private function createDraft( ?array $plan = null, array $refs = array() ): array
    {
        $post = array( 'plan' => json_encode( $plan ?? $this->plan() ) );
        if ( $refs )
            $post['refs'] = json_encode( $refs );
        return $this->call( 'createDraftFromPlan', array(), $post );
    }

    /** A published layout with one hero block. @return int its id */
    private function publishedLayout(): int
    {
        $result = $this->createDraft();
        $this->assertTrue( $result['ok'], json_encode( $result ) );
        $published = ( new expLayoutsCoreLayoutService() )->publish( $result['data']['id'] );
        return (int)$published->attribute( 'id' );
    }

    private function parameter( int $blockId, string $name ): ?string
    {
        foreach ( expLayoutsBlockParameter::fetchByBlock( $blockId ) as $param )
            if ( $param->attribute( 'name' ) === $name )
                return (string)$param->attribute( 'value' );
        return null;
    }

    /** An object without a location: a new, never published draft. */
    private function objectWithoutLocation(): eZContentObject
    {
        $class = eZContentClass::fetchByIdentifier( 'folder' );
        if ( !$class instanceof eZContentClass )
            $this->markTestSkipped( 'needs the folder class' );
        $object = $class->instantiate( self::ADMIN_ID );
        $this->assertNull( $object->attribute( 'main_node_id' ) ?: null );
        return $object;
    }

    public function testValidPlanCreatesOneDraft(): void
    {
        $plan = $this->plan();
        $result = $this->createDraft( $plan );
        $this->assertTrue( $result['ok'], json_encode( $result ) );
        $data = $result['data'];
        $this->assertSame( 1, $data['status'] );
        $this->assertSame( 2, $data['blocks'] );
        $this->assertSame( 'explayouts/layout_preview/' . $data['id'] . '/1', $data['preview'] );

        $layout = expLayoutsLayout::fetch( $data['id'] );
        $this->assertSame( 1, (int)$layout->attribute( 'status' ) );
        $this->assertSame( $data['identifier'], $layout->attribute( 'identifier' ) );
        $this->assertSame( 'eng-GB', $layout->attribute( 'main_language_code' ) );
        $this->assertSame( $plan['name'], $layout->attribute( 'name' ) );
        $this->assertFalse( expLayoutsLayout::fetchByIdentifier( $data['identifier'], 2 ) );

        $blocks = $this->blocksOf( $data['id'] );
        $this->assertCount( 2, $blocks );
        $this->assertSame( 'hero', $blocks[0]->attribute( 'definition_identifier' ) );
        $this->assertSame( 1, (int)$blocks[0]->attribute( 'status' ) );
        $this->assertSame( 'Welcome', $this->parameter( (int)$blocks[0]->attribute( 'id' ), 'title' ) );
        $this->assertSame( 'Second', $this->parameter( (int)$blocks[1]->attribute( 'id' ), 'title' ) );
        $this->assertLessThan( (int)$blocks[1]->attribute( 'position' ), (int)$blocks[0]->attribute( 'position' ) );

        $rows = expLayoutsBlockParameterTranslation::fetchByBlockAndLanguage( (int)$blocks[0]->attribute( 'id' ), 'ger-DE' );
        $this->assertSame( 'Willkommen', $rows['title']->attribute( 'value' ) );
        $this->assertSame( sha1( 'Welcome' ), $rows['title']->attribute( 'source_hash' ) );

        foreach ( expLayoutsRule::fetchAll() as $rule )
        {
            if ( (int)$rule->attribute( 'enabled' ) === 1 )
                $this->assertNotSame( (int)$data['id'], (int)$rule->attribute( 'layout_id' ) );
        }
    }

    public function testIdentifierOfAPublishedLayoutIsNotTaken(): void
    {
        $publishedId = $this->publishedLayout();
        $published = expLayoutsLayout::fetch( $publishedId );
        $result = $this->createDraft( $this->plan( array( 'name' => (string)$published->attribute( 'identifier' ) ) ) );
        $this->assertTrue( $result['ok'], json_encode( $result ) );
        $this->assertNotSame( $published->attribute( 'identifier' ), $result['data']['identifier'] );
        $this->assertFalse( expLayoutsLayout::fetchByIdentifier( (string)$published->attribute( 'identifier' ), 1 ) );
    }

    public function testInvalidPlanStoresNothing(): void
    {
        $before = $this->counts();
        $plan = $this->plan();
        $plan['zones']['main'][] = array( 'definition' => 'no_such_block' );
        $plan['zones']['main'][0]['translations']['fre-FR'] = array( 'title' => 'Bienvenue' );
        $result = $this->createDraft( $plan );

        $this->assertFalse( $result['ok'] );
        $this->assertSame( 422, $result['error']['code'] );
        $this->assertStringContainsString( 'no_such_block', $result['error']['message'] );
        $this->assertStringContainsString( 'fre-FR', $result['error']['message'] );
        $this->assertSame( array( 'zones.main.0.translations.fre-FR', 'zones.main.2.definition' ),
            array_column( $result['meta']['problems'], 'path' ) );
        $this->assertSame( $before, $this->counts() );
    }

    public function testMainLanguageAndRefsProblemsComeWithTheOthers(): void
    {
        $before = $this->counts();
        $plan = $this->plan();
        $plan['zones']['main'][0]['translations']['eng-GB'] = array( 'title' => 'Main' );
        $plan['zones']['main'][] = array( 'definition' => 'no_such_block' );
        $result = $this->createDraft( $plan, array( 'item:1' => 2, 'bad' => 3 ) );

        $this->assertSame( 422, $result['error']['code'] ?? null, json_encode( $result ) );
        $this->assertSame( array( 'refs.bad', 'zones.main.2.definition', 'zones.main.0.translations.eng-GB' ),
            array_column( $result['meta']['problems'], 'path' ) );
        $this->assertSame( $before, $this->counts() );
    }

    public function testUpdateDraftReportsEveryProblem(): void
    {
        $id = $this->createDraft()['data']['id'];
        $blockId = (int)$this->blocksOf( $id )[0]->attribute( 'id' );
        $before = $this->counts();

        $patch = array( 'blocks' => array( $blockId => array( 'parameters' => array( 'nope' => 'x' ) ) ), 'extra' => 1, 'refs' => array( 'bad' => 1 ) );
        $result = $this->call( 'updateDraft', array( (string)$id ), array( 'patch' => json_encode( $patch ) ) );
        $this->assertSame( 422, $result['error']['code'] ?? null, json_encode( $result ) );
        $this->assertSame( array( 'extra', 'refs.bad', "blocks.$blockId.parameters.nope" ), array_column( $result['meta']['problems'], 'path' ) );

        $patch = array( 'refs' => 'none' );
        $result = $this->call( 'updateDraft', array( (string)$id ), array( 'patch' => json_encode( $patch ) ) );
        $this->assertSame( 422, $result['error']['code'] ?? null, json_encode( $result ) );
        $this->assertSame( array( 'blocks', 'refs' ), array_column( $result['meta']['problems'], 'path' ) );
        $this->assertSame( $before, $this->counts() );
    }

    public function testCheckPlanAndCheckPatchReportWhatTheWritesReport(): void
    {
        $id = $this->createDraft()['data']['id'];
        $blockId = (int)$this->blocksOf( $id )[0]->attribute( 'id' );
        $before = $this->counts();

        $plan = $this->plan();
        $plan['zones']['main'][0]['translations']['eng-GB'] = array( 'title' => 'Main' );
        $plan['zones']['main'][] = array( 'definition' => 'no_such_block' );
        $refs = array( 'item:1' => 2, 'bad' => 3 );
        $problems = expLayoutsPlanValidator::checkPlan( $plan, $refs, $valid );
        $this->assertSame( array( 'refs.bad', 'zones.main.2.definition', 'zones.main.0.translations.eng-GB' ), array_column( $problems, 'path' ) );
        $this->assertSame( array( 'item:1' => 2 ), $valid, 'the valid refs' );
        $this->assertSame( array(), expLayoutsPlanValidator::checkPlan( $this->plan(), array() ) );
        $this->assertSame( 'refs', expLayoutsPlanValidator::checkPlan( $this->plan(), 'none' )[0]['path'] );

        $layout = expLayoutsLayout::fetch( $id );
        $patch = array( 'blocks' => array( $blockId => array( 'parameters' => array( 'nope' => 'x' ) ) ), 'extra' => 1, 'refs' => array( 'bad' => 1 ) );
        $this->assertSame( array( 'extra', 'refs.bad', "blocks.$blockId.parameters.nope" ),
                           array_column( expLayoutsPlanValidator::checkPatch( $layout, $patch ), 'path' ) );
        $this->assertSame( array( 'blocks', 'refs' ), array_column( expLayoutsPlanValidator::checkPatch( $layout, array( 'refs' => 'none' ) ), 'path' ) );
        $this->assertSame( array( "blocks.999999" ), array_column( expLayoutsPlanValidator::checkPatch( $layout, array( 'blocks' => array( 999999 => array( 'position' => 1 ) ) ) ), 'path' ) );
        $good = array( 'blocks' => array( $blockId => array( 'parameters' => array( 'title' => 'Hello' ), 'translations' => array( 'eng-GB' => array( 'title' => 'x' ) ) ) ) );
        $this->assertSame( array( "blocks.$blockId.translations.eng-GB" ), array_column( expLayoutsPlanValidator::checkPatch( $layout, $good ), 'path' ), 'the main language goes into the parameters' );
        unset( $good['blocks'][$blockId]['translations'] );
        $this->assertSame( array(), expLayoutsPlanValidator::checkPatch( $layout, $good, $blocks ) );
        $this->assertSame( array( $blockId ), array_map( static function ( $entry ) { return (int)$entry[0]->attribute( 'id' ); }, $blocks ) );
        $this->assertSame( $before, $this->counts(), 'the checks write nothing' );
    }

    public function testWriterFailsWhenTheCoreRefusesAWrite(): void
    {
        $id = $this->createDraft()['data']['id'];
        $block = $this->blocksOf( $id )[0];
        ( new expLayoutsCoreBlockService() )->delete( (int)$block->attribute( 'id' ) );
        foreach ( array( array( 'parameters' => array( 'title' => 'Gone' ) ), array( 'position' => 3 ) ) as $data )
        {
            $message = null;
            try
            {
                expLayoutsPlanWriter::writeBlock( $block, $data, array(), 'eng-GB' );
            }
            catch ( RuntimeException $e )
            {
                $message = $e->getMessage();
            }
            $this->assertNotNull( $message, 'no exception for ' . json_encode( $data ) );
            $this->assertStringContainsString( (string)$block->attribute( 'id' ), $message );
        }
    }

    public function testItemRefToObjectWithoutLocationIsStoredPending(): void
    {
        $pending = $this->objectWithoutLocation();
        $rootObjectId = (int)eZContentObjectTreeNode::fetch( 2 )->attribute( 'contentobject_id' );
        $plan = $this->plan();
        $plan['zones']['main'] = array( array( 'definition' => 'list', 'collection' => array( 'type' => 'manual',
            'items' => array( array( 'object' => $rootObjectId ), array( 'object' => 'item:1' ) ) ) ) );
        $result = $this->createDraft( $plan, array( 'item:1' => (int)$pending->attribute( 'id' ) ) );
        $this->assertTrue( $result['ok'], json_encode( $result ) );

        $block = $this->blocksOf( $result['data']['id'] )[0];
        $collection = expLayoutsCollection::fetchByBlock( (int)$block->attribute( 'id' ) );
        $this->assertSame( 'manual', $collection->attribute( 'collection_type' ) );
        $items = expLayoutsCollectionItem::fetchByCollection( (int)$collection->attribute( 'id' ) );
        $this->assertCount( 2, $items );
        $this->assertSame( 'ez_content', $items[0]->attribute( 'value_type' ) );
        $this->assertSame( 2, (int)$items[0]->attribute( 'value_id' ) );
        $this->assertSame( expLayoutsPlanValidator::PENDING, $items[1]->attribute( 'value_type' ) );
        $this->assertSame( (int)$pending->attribute( 'id' ), (int)$items[1]->attribute( 'value_id' ) );
    }

    public function testQueryCollectionIsStoredAsBlockParameters(): void
    {
        $plan = $this->plan();
        $plan['zones']['main'] = array( array( 'definition' => 'list', 'collection' => array( 'type' => 'query',
            'query' => array( 'type' => 'children', 'parameters' => array( 'parent_node_id' => 2, 'limit' => 5 ) ) ) ) );
        $result = $this->createDraft( $plan );
        $this->assertTrue( $result['ok'], json_encode( $result ) );
        $blockId = (int)$this->blocksOf( $result['data']['id'] )[0]->attribute( 'id' );
        $this->assertSame( 'children', $this->parameter( $blockId, 'query_type' ) );
        $this->assertSame( '2', $this->parameter( $blockId, 'parent_node_id' ) );
        $this->assertSame( '5', $this->parameter( $blockId, 'limit' ) );
    }

    public function testQueryNodeMustExistAndBeReadable(): void
    {
        $before = $this->counts();
        $plan = $this->plan();
        $plan['zones']['main'] = array( array( 'definition' => 'list', 'collection' => array( 'type' => 'query',
            'query' => array( 'type' => 'children', 'parameters' => array( 'parent_node_id' => 999999 ) ) ) ) );
        $result = $this->createDraft( $plan );
        $this->assertSame( 422, $result['error']['code'] ?? null, json_encode( $result ) );
        $this->assertSame( array( 'zones.main.0.collection.query.parameters.parent_node_id' ), array_column( $result['meta']['problems'], 'path' ) );
        $this->assertSame( $before, $this->counts() );
    }

    public function testManualHandlerSkipsPendingItems(): void
    {
        $db = eZDB::instance();
        $db->query( "INSERT INTO explayouts_collection ( block_id, collection_type, offset_value, limit_value ) VALUES ( 999999, 'manual', 0, 0 )" );
        $collectionId = (int)$db->lastSerialID( 'explayouts_collection', 'id' );
        // the pending item's object id is also the id of an existing node: it must not be read as one
        $db->query( "INSERT INTO explayouts_collection_item ( collection_id, item_type, position, value_id, value_type ) VALUES ( $collectionId, 'manual', 0, 2, '" . expLayoutsPlanValidator::PENDING . "' )" );
        $db->query( "INSERT INTO explayouts_collection_item ( collection_id, item_type, position, value_id, value_type ) VALUES ( $collectionId, 'manual', 1, 2, 'ez_content' )" );

        $result = ( new expLayoutsManualQueryHandler() )->fetch( array( 'collection_id' => $collectionId ) );
        $this->assertSame( 1, $result['total'] );
        $this->assertSame( 2, (int)$result['items'][0]->attribute( 'node_id' ) );
    }

    public function testUpdateDraftChangesParametersTranslationsAndOrder(): void
    {
        $id = $this->createDraft()['data']['id'];
        list( $first, $second ) = $this->blocksOf( $id );
        $firstId = (int)$first->attribute( 'id' );
        $secondId = (int)$second->attribute( 'id' );

        $patch = array( 'blocks' => array(
            $firstId => array( 'parameters' => array( 'title' => 'Hello' ), 'translations' => array( 'ger-DE' => array( 'title' => 'Hallo' ) ), 'position' => 5 ),
            $secondId => array( 'position' => 0 ),
        ) );
        $result = $this->call( 'updateDraft', array( (string)$id ), array( 'patch' => json_encode( $patch ) ) );
        $this->assertTrue( $result['ok'], json_encode( $result ) );
        $this->assertSame( array( 'id' => $id, 'changed' => 2 ), $result['data'] );

        $this->assertSame( 'Hello', $this->parameter( $firstId, 'title' ) );
        $rows = expLayoutsBlockParameterTranslation::fetchByBlockAndLanguage( $firstId, 'ger-DE' );
        $this->assertSame( 'Hallo', $rows['title']->attribute( 'value' ) );
        $this->assertSame( sha1( 'Hello' ), $rows['title']->attribute( 'source_hash' ) );
        $order = array_map( static function ( $block ) { return (int)$block->attribute( 'id' ); }, $this->blocksOf( $id ) );
        $this->assertSame( array( $secondId, $firstId ), $order );
    }

    public function testUpdateDraftRefusesAPublishedLayout(): void
    {
        $id = $this->publishedLayout();
        $blockId = (int)$this->blocksOf( $id )[0]->attribute( 'id' );
        $patch = array( 'blocks' => array( $blockId => array( 'parameters' => array( 'title' => 'Changed' ) ) ) );
        $result = $this->call( 'updateDraft', array( (string)$id ), array( 'patch' => json_encode( $patch ) ) );

        $this->assertFalse( $result['ok'] );
        $this->assertSame( 409, $result['error']['code'] );
        $this->assertStringContainsString( 'createDraftOf', $result['error']['message'] );
        $this->assertSame( 'Welcome', $this->parameter( $blockId, 'title' ) );
    }

    public function testUpdateDraftRefusesABlockOfAnotherLayout(): void
    {
        $publishedId = $this->publishedLayout();
        $publishedBlockId = (int)$this->blocksOf( $publishedId )[0]->attribute( 'id' );
        $draftOfPublished = $this->call( 'createDraftOf', array( (string)$publishedId ) )['data']['id'];
        $otherId = $this->createDraft()['data']['id'];
        $otherBlockId = (int)$this->blocksOf( $otherId )[0]->attribute( 'id' );
        $ownBlockId = (int)$this->blocksOf( $draftOfPublished )[0]->attribute( 'id' );

        $before = $this->counts();
        $patch = array( 'blocks' => array(
            $ownBlockId => array( 'parameters' => array( 'title' => 'Own' ) ),
            $otherBlockId => array( 'parameters' => array( 'title' => 'Other' ) ),
            $publishedBlockId => array( 'parameters' => array( 'title' => 'Published' ) ),
        ) );
        $result = $this->call( 'updateDraft', array( (string)$draftOfPublished ), array( 'patch' => json_encode( $patch ) ) );

        $this->assertFalse( $result['ok'] );
        $this->assertSame( 422, $result['error']['code'] );
        $this->assertSame( array( "blocks.$otherBlockId", "blocks.$publishedBlockId" ), array_column( $result['meta']['problems'], 'path' ) );
        $this->assertSame( 'Welcome', $this->parameter( $ownBlockId, 'title' ) );
        $this->assertSame( 'Welcome', $this->parameter( $otherBlockId, 'title' ) );
        $this->assertSame( 'Welcome', $this->parameter( $publishedBlockId, 'title' ) );
        $this->assertSame( $before, $this->counts() );
    }

    public function testCreateDraftOfReturnsTheExistingDraft(): void
    {
        $publishedId = $this->publishedLayout();
        $first = $this->call( 'createDraftOf', array( (string)$publishedId ) );
        $this->assertTrue( $first['ok'], json_encode( $first ) );
        $this->assertSame( 1, $first['data']['status'] );
        $this->assertNotSame( $publishedId, $first['data']['id'] );
        $this->assertSame( 'explayouts/layout_preview/' . $first['data']['id'] . '/1', $first['data']['preview'] );
        $this->assertSame( 2, $first['data']['blocks'] );

        $second = $this->call( 'createDraftOf', array( (string)$publishedId ) );
        $this->assertSame( $first['data']['id'], $second['data']['id'] );
        $this->assertSame( $first['data']['id'], $this->call( 'createDraftOf', array( (string)$first['data']['id'] ) )['data']['id'] );
        $this->assertSame( 404, $this->call( 'createDraftOf', array( '999999' ) )['error']['code'] );
    }

    public function testWritesNeedEditRight(): void
    {
        $draftId = $this->createDraft()['data']['id'];
        $publishedId = $this->publishedLayout();
        $before = $this->counts();
        $this->actAs( $this->userWithPolicies( array( array( 'explayouts', 'read' ), array( 'content', 'read' ) ) ) );

        $calls = array(
            array( 'createDraftFromPlan', array(), array( 'plan' => json_encode( $this->plan() ) ) ),
            array( 'updateDraft', array( (string)$draftId ), array( 'patch' => json_encode( array( 'blocks' => array() ) ) ) ),
            array( 'createDraftOf', array( (string)$publishedId ), null ),
        );
        foreach ( $calls as $call )
        {
            $result = $this->call( $call[0], $call[1], $call[2] );
            $this->assertFalse( $result['ok'], $call[0] );
            $this->assertSame( 403, $result['error']['code'], $call[0] );
        }
        $this->assertSame( $before, $this->counts() );
    }

    public function testTranslationOutsideTheUsersLanguagesRefused(): void
    {
        $user = $this->userWithPolicies( array(
            array( 'explayouts', 'edit', array( 'Language' => array( 'eng-GB' ) ) ),
            array( 'explayouts', 'read' ),
            array( 'content', 'read' ),
        ) );
        $draftId = $this->createDraft()['data']['id'];
        $blockId = (int)$this->blocksOf( $draftId )[0]->attribute( 'id' );
        $this->actAs( $user );
        $before = $this->counts();

        $result = $this->createDraft();
        $this->assertSame( 403, $result['error']['code'] ?? null, json_encode( $result ) );
        $this->assertStringContainsString( 'ger-DE', $result['error']['message'] );

        $patch = array( 'blocks' => array( $blockId => array( 'translations' => array( 'ger-DE' => array( 'title' => 'Neu' ) ) ) ) );
        $result = $this->call( 'updateDraft', array( (string)$draftId ), array( 'patch' => json_encode( $patch ) ) );
        $this->assertSame( 403, $result['error']['code'] ?? null, json_encode( $result ) );
        $this->assertSame( $before, $this->counts() );
        $this->assertSame( 'Willkommen', expLayoutsBlockParameterTranslation::fetchByBlockAndLanguage( $blockId, 'ger-DE' )['title']->attribute( 'value' ) );

        // the main language is the user's: a plan without other languages is written
        $plan = $this->plan();
        unset( $plan['zones']['main'][0]['translations'] );
        $this->assertTrue( $this->createDraft( $plan )['ok'] );
    }

    public function testEveryWriteIsAuditedWithTheCaller(): void
    {
        if ( !class_exists( 'expAudit' ) )
            $this->markTestSkipped( 'needs the audit' );
        require_once eZSys::rootDir() . '/tests/tests/kernel/classes/audit/fixtures/expaudittestfixtures.php';
        $user = $this->userWithPolicies( array( array( 'explayouts', 'edit' ), array( 'explayouts', 'read' ), array( 'content', 'read' ) ) );
        $userId = (int)$user->attribute( 'contentobject_id' );
        // no fixed actor: the record names the user who made the call
        $branches = eZINI::instance( 'audit.ini' )->variable( 'AuditEventSettings', 'Branches' );
        $this->assertSame( 'expLayoutsAuditBranch', $branches['explayouts'] ?? null, 'the package registers its branch' );
        $dir = expAuditTestFixtures::setUp( 'layouts-services', array( 'AuditEventSettings/Branches' => array( 'explayouts' => 'expLayoutsAuditBranch' ), 'context' => null ) );
        try
        {
            $this->actAs( $user );
            $created = $this->createDraft();
            $this->assertTrue( $created['ok'], json_encode( $created ) );
            $refused = $this->createDraft( $this->plan( array( 'plan' => 2 ) ) );
            $this->assertSame( 422, $refused['error']['code'] );
            $draftId = $created['data']['id'];
            $blockId = (int)$this->blocksOf( $draftId )[0]->attribute( 'id' );
            $patch = array( 'blocks' => array( $blockId => array( 'parameters' => array( 'title' => 'Audited' ) ) ) );
            $this->assertTrue( $this->call( 'updateDraft', array( (string)$draftId ), array( 'patch' => json_encode( $patch ) ) )['ok'] );
            // the draft itself: nothing is written, nothing audited
            $this->assertSame( $draftId, $this->call( 'createDraftOf', array( (string)$draftId ) )['data']['id'] );
            $publishedId = (int)( new expLayoutsCoreLayoutService() )->publish( $draftId )->attribute( 'id' );
            $draftOf = $this->call( 'createDraftOf', array( (string)$publishedId ) );
            $this->assertTrue( $draftOf['ok'], json_encode( $draftOf ) );
            // an existing draft is returned, not written again
            $this->assertSame( $draftOf['data']['id'], $this->call( 'createDraftOf', array( (string)$publishedId ) )['data']['id'] );
            expAudit::flush();
            $records = array();
            foreach ( glob( $dir . 'log/*' ) as $file )
                foreach ( file( $file, FILE_IGNORE_NEW_LINES ) as $line )
                {
                    $record = json_decode( $line, true );
                    if ( is_array( $record ) && strpos( (string)( $record['name'] ?? '' ), 'content.explayouts.service.' ) === 0 )
                        $records[] = $record;
                }
        }
        finally
        {
            expAuditTestFixtures::tearDown();
        }
        $this->assertSame( array( 'content.explayouts.service.createdraftfromplan', 'content.explayouts.service.updatedraft',
            'content.explayouts.service.createdraftof' ),
            array_column( $records, 'name' ), 'the writes only, not the refused one nor a call that wrote nothing' );
        $this->assertSame( array( $draftId, $draftId, $draftOf['data']['id'] ),
            array_map( static function ( $record ) { return (int)( $record['object']['id'] ?? 0 ); }, $records ) );
        foreach ( $records as $record )
            $this->assertSame( $userId, (int)( $record['actor']['user_id'] ?? 0 ) );
    }
}
