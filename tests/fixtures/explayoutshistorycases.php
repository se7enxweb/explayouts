<?php
/**
 * The cases of the layout history (expLayoutsHistory), run on each database engine by HistorySqliteTest,
 * HistoryDbTest (MySQL, MariaDB) and HistoryPostgresqlTest. The class that uses the trait sets the eZDB instance to an
 * empty database with the explayouts tables.
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
trait expLayoutsHistoryCases
{
    private static int $counter = 0;

    protected function keep( $count ): void
    {
        eZINI::instance( 'explayouts.ini' )->setVariable( 'HistorySettings', 'KeepVersions', (string)$count );
    }

    /** Runs after setUp() of the engine: the state every case starts with. */
    protected function startHistory(): void
    {
        expLayoutsSchemaUpgrade::forgetPending();
        expLayoutsHistory::forgetAvailable();
        expLayoutsBlock::resetUuidColumn();
        $this->keep( 10 );
        eZINI::instance( 'explayouts.ini' )->setVariable( 'ExtraFieldSettings', 'OlderServers', 'enabled' );
    }

    private function rowCount( string $table, string $where = '1 = 1' ): int
    {
        $rows = eZDB::instance()->arrayQuery( "SELECT COUNT(*) AS n FROM $table WHERE $where" );
        return (int)$rows[0]['n'];
    }

    /** A draft with one zone "main": a two-column block with a list in it, and the text $text beside it. */
    private function draft( string $text = 'first' ): expLayoutsLayout
    {
        $layout = expLayoutsLayout::create( 'history_' . ++self::$counter . '_' . bin2hex( random_bytes( 3 ) ), 'Page ' . $text, 'layout_1' );
        $layout->setAttribute( 'created', 1000000 + self::$counter );
        $layout->setAttribute( 'main_language_code', 'eng-US' );
        $layout->store();
        $layoutId = (int)$layout->attribute( 'id' );
        $zone = expLayoutsZone::create( $layoutId, 'main' );
        $zone->store();
        $zoneId = (int)$zone->attribute( 'id' );

        $title = expLayoutsBlock::create( $zoneId, $layoutId, 'title', 'Title' );
        $title->store();
        expLayoutsBlockParameter::set( (int)$title->attribute( 'id' ), 'title', $text );
        expLayoutsBlockParameterTranslation::set( (int)$title->attribute( 'id' ), 'title', 'ger-DE', $text . ' (de)', 'hash' );

        $columns = expLayoutsBlock::create( $zoneId, $layoutId, 'two_columns', 'Columns' );
        $columns->setAttribute( 'position', 1 );
        $columns->store();
        $list = expLayoutsBlock::create( $zoneId, $layoutId, 'list', 'List' );
        $list->setAttribute( 'parent_id', (int)$columns->attribute( 'id' ) );
        $list->setAttribute( 'placeholder', 'left' );
        $list->store();
        $collection = expLayoutsCollection::create( (int)$list->attribute( 'id' ) );
        $collection->store();
        foreach ( array( 11, 12, 11 ) as $valueId )
            expLayoutsCollectionItem::create( (int)$collection->attribute( 'id' ), $valueId )->store();
        expLayoutsCollectionQuery::set( (int)$collection->attribute( 'id' ), 'content', '{"limit":3}' );
        return $layout;
    }

    private function setTitle( expLayoutsLayout $layout, string $text ): void
    {
        foreach ( expLayoutsZone::fetchByLayout( (int)$layout->attribute( 'id' ), (int)$layout->attribute( 'status' ) ) as $zone )
            foreach ( expLayoutsBlock::fetchByZone( (int)$zone->attribute( 'id' ), (int)$layout->attribute( 'status' ) ) as $block )
                if ( $block->attribute( 'definition_identifier' ) === 'title' )
                    expLayoutsBlockParameter::set( (int)$block->attribute( 'id' ), 'title', $text );
    }

    /** What a layout holds, without ids: comparable between a published row, a version and a draft. */
    private function content( array $document ): array
    {
        $blocks = array();
        foreach ( $document['blocks'] as $block )
        {
            $entry = array( $block['definition_identifier'], $block['placeholder'], $block['position'], $block['uuid'], $block['parent_id'] > 0 );
            foreach ( array( 'block_parameters', 'block_translations' ) as $part )
                foreach ( $document[$part] as $row )
                    if ( $row['block_id'] === $block['id'] )
                        $entry[] = $row['name'] . '=' . $row['value'];
            foreach ( $document['collections'] as $collection )
            {
                if ( $collection['block_id'] !== $block['id'] )
                    continue;
                foreach ( $document['items'] as $item )
                    if ( $item['collection_id'] === $collection['id'] )
                        $entry[] = 'item ' . $item['position'] . ':' . $item['value_id'];
                foreach ( $document['queries'] as $query )
                    if ( $query['collection_id'] === $collection['id'] )
                        $entry[] = $query['query_type'] . $query['parameters'];
            }
            $blocks[] = $entry;
        }
        sort( $blocks );
        return array( array_column( $document['zones'], 'identifier' ), $blocks );
    }

    private function published( string $identifier ): expLayoutsLayout
    {
        $layout = expLayoutsLayout::fetchByIdentifier( $identifier, 2 );
        $this->assertInstanceOf( expLayoutsLayout::class, $layout );
        return $layout;
    }

    /** Both ways to publish: the draft row promoted (the classic views), and the layout service of explayouts_core. */
    private function publishWays(): array
    {
        $ways = array( 'row' => static function ( expLayoutsLayout $draft ) { $draft->publish(); } );
        if ( class_exists( 'expLayoutsCoreLayoutService' ) )
            $ways['service'] = static function ( expLayoutsLayout $draft ) { ( new expLayoutsCoreLayoutService() )->publish( (int)$draft->attribute( 'id' ) ); };
        return $ways;
    }

    private function newDraft( expLayoutsLayout $published ): expLayoutsLayout
    {
        // the draft an editor gets, without the service: what a version restores is written by the same code
        $this->assertNotNull( expLayoutsHistory::keep( $published ) );
        $versions = expLayoutsHistory::versions( $published );
        $version = expLayoutsHistory::version( $published, (int)$versions[0]->attribute( 'version' ) );
        $draft = expLayoutsHistory::restore( $version );
        $version->remove();
        return $draft;
    }

    public function testPublishKeepsTheVersionItReplaces(): void
    {
        foreach ( $this->publishWays() as $way => $publish )
        {
            $draft = $this->draft();
            $identifier = (string)$draft->attribute( 'identifier' );
            $publish( $draft );
            $first = $this->published( $identifier );
            $this->assertSame( array(), expLayoutsHistory::versions( $first ), "$way: the first publish replaces nothing" );
            $before = $this->content( expLayoutsHistory::document( $first ) );

            $draft = $this->newDraft( $first );
            $this->setTitle( $draft, 'second' );
            $publish( $draft );
            $second = $this->published( $identifier );
            $versions = expLayoutsHistory::versions( $second );
            $this->assertCount( 1, $versions, $way );
            $this->assertSame( 1, (int)$versions[0]->attribute( 'version' ) );
            $this->assertSame( (int)$first->attribute( 'created' ), (int)$second->attribute( 'created' ), "$way keeps the creation time" );
            $this->assertSame( (int)$first->attribute( 'modified' ), (int)$versions[0]->attribute( 'published' ) );
            $version = expLayoutsHistory::version( $second, 1 );
            $this->assertSame( $before, $this->content( expLayoutsHistory::read( $version ) ), $way );
            $this->assertNotSame( $before, $this->content( expLayoutsHistory::document( $second ) ) );
            $this->assertSame( 1, $this->rowCount( 'explayouts_layout', "identifier = '$identifier'" ), "$way: no archived row in the layout table" );
        }
    }

    public function testPublishLeavesNoRowsBehind(): void
    {
        foreach ( $this->publishWays() as $way => $publish )
        {
            $draft = $this->draft();
            $identifier = (string)$draft->attribute( 'identifier' );
            $publish( $draft );
            $tables = array( 'explayouts_zone', 'explayouts_block', 'explayouts_block_parameter', 'explayouts_block_parameter_translation', 'explayouts_collection', 'explayouts_collection_item', 'explayouts_collection_query' );
            $before = array_map( function ( $table ) { return $this->rowCount( $table ); }, $tables );
            $publish( $this->newDraft( $this->published( $identifier ) ) );
            $this->assertSame( $before, array_map( function ( $table ) { return $this->rowCount( $table ); }, $tables ), $way );
        }
    }

    public function testOnlyTheNewestVersionsAreKept(): void
    {
        foreach ( $this->publishWays() as $way => $publish )
        {
            $this->keep( 2 );
            $draft = $this->draft();
            $identifier = (string)$draft->attribute( 'identifier' );
            $publish( $draft );
            for ( $n = 0; $n < 4; $n++ )
                $publish( $this->newDraft( $this->published( $identifier ) ) );
            $numbers = array_map( static function ( $v ) { return (int)$v->attribute( 'version' ); }, expLayoutsHistory::versions( $this->published( $identifier ) ) );
            $this->assertCount( 2, $numbers, $way );
            $this->assertGreaterThan( $numbers[1], $numbers[0], 'newest first' );
        }
    }

    public function testNothingIsKeptWhenSwitchedOff(): void
    {
        $draft = $this->draft();
        $identifier = (string)$draft->attribute( 'identifier' );
        $draft->publish();
        $draft = $this->newDraft( $this->published( $identifier ) );
        $this->keep( 0 );
        $draft->publish();
        $this->assertSame( 0, $this->rowCount( 'explayouts_layout_version', "layout_identifier = '$identifier'" ) );
    }

    public function testRestoreMakesADraftAndLeavesThePublishedLayout(): void
    {
        $draft = $this->draft();
        $identifier = (string)$draft->attribute( 'identifier' );
        $draft->publish();
        $first = $this->content( expLayoutsHistory::document( $this->published( $identifier ) ) );
        $draft = $this->newDraft( $this->published( $identifier ) );
        $this->setTitle( $draft, 'second' );
        $draft->setAttribute( 'name', 'Renamed' );
        $draft->store();
        $draft->publish();
        $published = $this->published( $identifier );
        $second = $this->content( expLayoutsHistory::document( $published ) );

        // a draft with other work in it is replaced, with everything in it
        $other = $this->newDraft( $published );
        $this->setTitle( $other, 'third' );
        $rows = $this->rowCount( 'explayouts_block' );

        $restored = expLayoutsHistory::restore( expLayoutsHistory::version( $published, 1 ), $unlinked );
        $this->assertSame( array(), $unlinked );
        $this->assertSame( 1, (int)$restored->attribute( 'status' ) );
        $this->assertSame( 'Renamed', (string)$restored->attribute( 'name' ), 'the name is the published one' );
        $this->assertSame( $first, $this->content( expLayoutsHistory::document( $restored ) ) );
        $this->assertSame( $rows, $this->rowCount( 'explayouts_block' ), 'the replaced draft leaves nothing behind' );
        $this->assertNull( expLayoutsLayout::fetch( (int)$other->attribute( 'id' ) ) );
        $this->assertSame( $second, $this->content( expLayoutsHistory::document( $this->published( $identifier ) ) ) );
        $this->assertSame( 0, $this->rowCount( 'explayouts_collection', 'status <> 1 AND block_id IN ( SELECT id FROM explayouts_block WHERE layout_id = ' . (int)$restored->attribute( 'id' ) . ' )' ) );
    }

    public function testRestoreDropsALinkToALayoutThatIsGone(): void
    {
        $shared = $this->draft( 'shared' );
        $shared->setAttribute( 'shared', 1 );
        $shared->store();
        $shared->publish();
        $draft = $this->draft();
        $identifier = (string)$draft->attribute( 'identifier' );
        $zone = expLayoutsZone::create( (int)$draft->attribute( 'id' ), 'header' );
        $zone->setAttribute( 'linked_layout_id', (int)$shared->attribute( 'id' ) );
        $zone->setAttribute( 'linked_zone_identifier', 'main' );
        $zone->store();
        $draft->publish();
        $this->newDraft( $this->published( $identifier ) )->publish();
        $published = $this->published( $identifier );

        expLayoutsHistory::restore( expLayoutsHistory::version( $published, 1 ), $unlinked );
        $this->assertSame( array(), $unlinked, 'the shared layout is there' );
        expLayoutsHistory::removeContent( $shared );
        $shared->remove();
        $restored = expLayoutsHistory::restore( expLayoutsHistory::version( $published, 1 ), $unlinked );
        $this->assertSame( array( 'header' ), $unlinked );
        $this->assertFalse( expLayoutsZone::fetchByLayoutAndIdentifier( (int)$restored->attribute( 'id' ), 'header', 1 )->isLinked() );
    }

    public function testAVersionOfAnUnknownFormatIsRefused(): void
    {
        $draft = $this->draft();
        $identifier = (string)$draft->attribute( 'identifier' );
        $draft->publish();
        $draft = $this->newDraft( $this->published( $identifier ) );
        $draft->publish();
        $version = expLayoutsHistory::version( $this->published( $identifier ), 1 );
        $version->setAttribute( 'data', str_replace( '"format":1', '"format":2', (string)$version->attribute( 'data' ) ) );
        $version->store();
        $before = $this->rowCount( 'explayouts_layout' );
        try
        {
            expLayoutsHistory::restore( expLayoutsHistory::version( $this->published( $identifier ), 1 ) );
            $this->fail( 'not refused' );
        }
        catch ( RuntimeException $e )
        {
            $this->assertSame( $before, $this->rowCount( 'explayouts_layout' ) );
        }
    }

    public function testAFailedPublishKeepsNoVersion(): void
    {
        $draft = $this->draft();
        $identifier = (string)$draft->attribute( 'identifier' );
        $draft->publish();
        $before = $this->content( expLayoutsHistory::document( $this->published( $identifier ) ) );
        $draft = $this->newDraft( $this->published( $identifier ) );
        $this->setTitle( $draft, 'second' );

        $db = eZDB::instance();
        $db->begin();
        try
        {
            expLayoutsHistory::keep( $this->published( $identifier ) );
            throw new RuntimeException( 'the publish failed' );
        }
        catch ( RuntimeException $e )
        {
            $db->rollback();
        }
        $this->assertSame( 0, $this->rowCount( 'explayouts_layout_version', "layout_identifier = '$identifier'" ), 'the version goes with the transaction' );
        $this->assertSame( $before, $this->content( expLayoutsHistory::document( $this->published( $identifier ) ) ) );
    }

    public function testALaterLayoutOfTheSameIdentifierHasNoVersions(): void
    {
        $draft = $this->draft();
        $identifier = (string)$draft->attribute( 'identifier' );
        $draft->publish();
        $this->newDraft( $this->published( $identifier ) )->publish();
        $published = $this->published( $identifier );
        $this->assertCount( 1, expLayoutsHistory::versions( $published ) );
        $later = expLayoutsLayout::create( $identifier );
        $later->setAttribute( 'created', 5 );
        $this->assertSame( array(), expLayoutsHistory::versions( $later ) );

        expLayoutsHistory::removeContent( $published );
        $published->remove();
        expLayoutsPublishHooks::deleted( $published );
        $this->assertSame( 0, $this->rowCount( 'explayouts_layout_version', "layout_identifier = '$identifier'" ) );
    }

    public function testAVersionIsPreparedWithoutWriting(): void
    {
        $draft = $this->draft();
        $identifier = (string)$draft->attribute( 'identifier' );
        $draft->publish();
        $draft = $this->newDraft( $this->published( $identifier ) );
        $this->setTitle( $draft, 'second' );
        $draft->publish();
        $rows = $this->rowCount( 'explayouts_block' );
        $prepared = expLayoutsHistory::prepare( expLayoutsHistory::version( $this->published( $identifier ), 1 ) );
        $this->assertSame( $rows, $this->rowCount( 'explayouts_block' ) );
        $this->assertCount( 1, $prepared['zones'] );
        $json = json_encode( $prepared );
        $this->assertStringContainsString( '"title":"first"', $json );
        $this->assertStringNotContainsString( '"second"', $json );
        $this->assertStringContainsString( 'two_columns', $json );
    }

    public function testWithoutTheTableEverythingElseWorks(): void
    {
        $db = eZDB::instance();
        $db->query( 'DROP TABLE explayouts_layout_version' );
        expLayoutsHistory::forgetAvailable();
        $this->assertFalse( expLayoutsHistory::isAvailable() );
        $this->assertFalse( expLayoutsSchemaUpgrade::isPending(), 'the site shows its layouts' );
        $this->assertSame( array( 'explayouts_layout_version' ), expLayoutsSchemaUpgrade::missingFeatures() );
        foreach ( $this->publishWays() as $way => $publish )
        {
            $draft = $this->draft();
            $identifier = (string)$draft->attribute( 'identifier' );
            $publish( $draft );
            $published = $this->published( $identifier );
            $this->assertSame( array(), expLayoutsHistory::versions( $published ) );
            $this->assertNull( expLayoutsHistory::keep( $published ) );
        }

        $result = expLayoutsSchemaUpgrade::run( $db, 'eng-US', true );
        $this->assertSame( array(), $result['errors'] );
        $this->assertNotSame( array(), $result['pending'] );
        $this->assertFalse( expLayoutsSchemaUpgrade::tableExists( $db, 'explayouts_layout_version' ), 'a dry run changes nothing' );
        $result = expLayoutsSchemaUpgrade::run( $db, 'eng-US', false );
        $this->assertSame( array(), $result['errors'] );
        $this->assertTrue( expLayoutsHistory::isAvailable() );
        $this->assertSame( array(), expLayoutsSchemaUpgrade::run( $db, 'eng-US', false )['pending'], 'a second run finds nothing' );
        $this->assertNotNull( expLayoutsHistory::keep( $published ) );
    }
}
