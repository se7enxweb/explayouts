<?php
/**
 * The cases of the display settings of blocks, items and layouts (expLayoutsExtraFields), run on each database engine
 * together with expLayoutsHistoryCases, whose helpers they use.
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
trait expLayoutsExtraFieldsCases
{
    private static array $hidden = array( 'visibility' => array( 'visibility_status' => 'hidden', 'visible_from' => null, 'visible_to' => null ) );

    private function olderServers( string $value ): void
    {
        eZINI::instance( 'explayouts.ini' )->setVariable( 'ExtraFieldSettings', 'OlderServers', $value );
    }

    private function blockOf( expLayoutsLayout $layout, string $definition ): expLayoutsBlock
    {
        foreach ( expLayoutsZone::fetchByLayout( (int)$layout->attribute( 'id' ), (int)$layout->attribute( 'status' ) ) as $zone )
            foreach ( expLayoutsBlock::fetchByZone( (int)$zone->attribute( 'id' ), (int)$layout->attribute( 'status' ) ) as $block )
                if ( $block->attribute( 'definition_identifier' ) === $definition )
                    return $block;
        $this->fail( "no block $definition" );
    }

    /** @return expLayoutsCollectionItem[] */
    private function itemsOf( expLayoutsBlock $block ): array
    {
        $collection = expLayoutsCollection::fetchByBlock( (int)$block->attribute( 'id' ) );
        return expLayoutsCollectionItem::fetchByCollection( (int)$collection->attribute( 'id' ) );
    }

    /** A draft whose list is hidden and whose three items (11, 12, 11) have settings: the third its own view type, the second hidden. */
    private function draftWithSettings(): expLayoutsLayout
    {
        $draft = $this->draft();
        expLayoutsExtraFields::setDescription( $draft, 'For the summer' );
        $draft->store();
        $list = $this->blockOf( $draft, 'list' );
        $items = $this->itemsOf( $list );
        expLayoutsExtraFields::applyItem( $items[1], array( 'config' => self::$hidden ) );
        $items[1]->store();
        expLayoutsExtraFields::applyItem( $items[2], array( 'view_type' => 'overlay' ) );
        $items[2]->store();
        expLayoutsExtraFields::setBlock( $list, array( 'config' => self::$hidden + array( 'other' => array( 'kept' => 1 ) ), 'always_available' => false, 'translatable' => false ) );
        return $draft;
    }

    private function assertSettings( expLayoutsLayout $layout, string $message ): void
    {
        $list = $this->blockOf( $layout, 'list' );
        $settings = expLayoutsExtraFields::ofBlock( $list );
        $this->assertSame( 'hidden', $settings['config']['visibility']['visibility_status'] ?? '', $message );
        $this->assertSame( array( 'kept' => 1 ), $settings['config']['other'] ?? null, "$message: an unknown key stays" );
        $this->assertFalse( $settings['always_available'], $message );
        $this->assertFalse( $settings['translatable'], $message );
        $collection = expLayoutsCollection::fetchByBlock( (int)$list->attribute( 'id' ) );
        $shown = expLayoutsExtraFields::shownItems( (int)$collection->attribute( 'id' ) );
        $this->assertSame( array( array( '11', '' ), array( '11', 'overlay' ) ), array_map( static function ( $item ) {
            return array( (string)$item->attribute( 'value_id' ), (string)$item->attribute( 'view_type' ) );
        }, $shown ), $message );
        $this->assertArrayNotHasKey( expLayoutsExtraFields::PARAMETER, $list->parameters(), $message );
    }

    /** What code without the columns leaves: rows with their defaults, config and description NULL, the parameters copied. */
    private function asWrittenByOlderCode( expLayoutsLayout $layout ): void
    {
        $db = eZDB::instance();
        $id = (int)$layout->attribute( 'id' );
        $db->query( "UPDATE explayouts_layout SET description = NULL WHERE id = $id" );
        $db->query( "UPDATE explayouts_block SET config = NULL, always_available = 1, translatable = 1 WHERE layout_id = $id" );
        foreach ( $this->itemsOf( $this->blockOf( $layout, 'list' ) ) as $item )
            $db->query( "UPDATE explayouts_collection_item SET config = NULL, view_type = '' WHERE id = " . (int)$item->attribute( 'id' ) );
    }

    public function testSettingsFollowPublishAndHistory(): void
    {
        foreach ( $this->publishWays() as $way => $publish )
        {
            $draft = $this->draftWithSettings();
            $identifier = (string)$draft->attribute( 'identifier' );
            $publish( $draft );
            $published = $this->published( $identifier );
            $this->assertSettings( $published, "$way: published" );
            $this->assertSame( 'For the summer', expLayoutsExtraFields::description( $published ) );

            $draft = $this->newDraft( $published );
            $this->assertSettings( $draft, "$way: restored" );
            $this->assertSame( 'For the summer', expLayoutsExtraFields::description( $draft ) );
            expLayoutsExtraFields::setBlock( $this->blockOf( $draft, 'list' ), expLayoutsExtraFields::defaults() );
            expLayoutsExtraFields::setDescription( $draft, '' );
            $draft->store();
            $publish( $draft );
            $published = $this->published( $identifier );
            $this->assertSame( expLayoutsExtraFields::defaults(), expLayoutsExtraFields::ofBlock( $this->blockOf( $published, 'list' ) ), $way );
            $this->assertSame( '', expLayoutsExtraFields::description( $published ), "$way: a description can be removed" );
            $this->assertSettings( expLayoutsHistory::restore( expLayoutsHistory::version( $published, 1 ) ), "$way: the old version still has them" );
        }
    }

    public function testDraftAndCopyOfTheServiceHaveTheSettings(): void
    {
        if ( !class_exists( 'expLayoutsCoreLayoutService' ) )
            $this->markTestSkipped( 'explayouts_core is not installed.' );
        $draft = $this->draftWithSettings();
        $identifier = (string)$draft->attribute( 'identifier' );
        $draft->publish();
        $published = $this->published( $identifier );
        $service = new expLayoutsCoreLayoutService();
        $this->assertSettings( $service->createDraft( (int)$published->attribute( 'id' ) ), 'draft' );
        $copy = $service->copy( (int)$published->attribute( 'id' ) );
        $this->assertSettings( $copy, 'copy' );
        $this->assertSame( 'For the summer', expLayoutsExtraFields::description( $copy ) );
    }

    public function testAPublishByAnOlderServerLosesNothing(): void
    {
        $draft = $this->draftWithSettings();
        $identifier = (string)$draft->attribute( 'identifier' );
        $draft->publish();
        $published = $this->published( $identifier );
        $this->asWrittenByOlderCode( $published );
        $published = $this->published( $identifier );
        $this->assertSettings( $published, 'read from the copy' );

        // a new block of that layout takes it over, and the copy no longer counts
        $list = $this->blockOf( $published, 'list' );
        expLayoutsExtraFields::adopt( $list );
        $list = $this->blockOf( $published, 'list' );
        $this->assertNotNull( $list->attribute( 'config' ) );
        $this->assertSettings( $published, 'taken over' );
        expLayoutsBlockParameter::set( (int)$list->attribute( 'id' ), expLayoutsExtraFields::PARAMETER, '{"config":{},"always_available":1,"translatable":1,"items":[]}' );
        $this->assertSettings( $published, 'an old copy never wins over the columns' );
    }

    public function testNoCopyWithoutSettings(): void
    {
        $draft = $this->draftWithSettings();
        $where = "name = '" . expLayoutsExtraFields::PARAMETER . "'";
        $this->assertSame( 1, $this->rowCount( 'explayouts_block_parameter', $where ), 'only the block with settings has one' );
        $list = $this->blockOf( $draft, 'list' );
        foreach ( $this->itemsOf( $list ) as $item )
        {
            expLayoutsExtraFields::applyItem( $item, array() );
            $item->store();
        }
        expLayoutsExtraFields::setBlock( $list, expLayoutsExtraFields::defaults() );
        $this->assertSame( 0, $this->rowCount( 'explayouts_block_parameter', $where ) );
    }

    public function testCopiesAreRemovedWhenAllServersAreUpdated(): void
    {
        $draft = $this->draftWithSettings();
        $this->asWrittenByOlderCode( $draft );
        try
        {
            expLayoutsExtraFields::removeCopies();
            $this->fail( 'not refused' );
        }
        catch ( RuntimeException $e )
        {
            $this->assertStringContainsString( 'OlderServers', $e->getMessage() );
        }
        $this->olderServers( 'disabled' );
        $this->assertSame( array( 'copies' => 1, 'adopted' => 1 ), expLayoutsExtraFields::removeCopies( true ) );
        $this->assertSame( array( 'copies' => 1, 'adopted' => 1 ), expLayoutsExtraFields::removeCopies() );
        $this->assertSame( array( 'copies' => 0, 'adopted' => 0 ), expLayoutsExtraFields::removeCopies() );
        $this->assertSettings( expLayoutsLayout::fetch( (int)$draft->attribute( 'id' ) ), 'in the columns now' );
        $this->assertSame( 0, $this->rowCount( 'explayouts_block_parameter', "name = '" . expLayoutsExtraFields::PARAMETER . "'" ) );
    }

    public function testExportAndImportCarryTheSettings(): void
    {
        $draft = $this->draftWithSettings();
        $list = $this->blockOf( $draft, 'list' );
        $export = json_decode( json_encode( expLayoutsExporter::exportBlock( $list ) ), true );
        $this->assertArrayNotHasKey( expLayoutsExtraFields::PARAMETER, $export['parameters'] );
        $title = expLayoutsExporter::exportBlock( $this->blockOf( $draft, 'title' ) );
        foreach ( array( 'config', 'always_available', 'translatable' ) as $key )
            $this->assertArrayNotHasKey( $key, $title, 'a block without settings is exported as before' );

        // and as a server without the columns exports it: the copy is a parameter there
        $older = $export;
        unset( $older['config'], $older['always_available'], $older['translatable'] );
        foreach ( array_keys( $older['collection']['items'] ) as $index )
            unset( $older['collection']['items'][$index]['config'], $older['collection']['items'][$index]['view_type'] );
        foreach ( expLayoutsBlockParameter::fetchByBlock( (int)$list->attribute( 'id' ) ) as $parameter )
            $older['parameters'][$parameter->attribute( 'name' )] = $parameter->attribute( 'value' );

        foreach ( array( 'new' => $export, 'older' => $older ) as $kind => $data )
        {
            $target = $this->draft();
            foreach ( array( 'title', 'two_columns', 'list' ) as $definition )
                $this->blockOf( $target, $definition )->remove();
            $zone = expLayoutsZone::fetchByLayout( (int)$target->attribute( 'id' ), 1 )[0];
            expLayoutsImporter::importBlock( $data, (int)$zone->attribute( 'id' ), (int)$target->attribute( 'id' ) );
            $this->assertSettings( $target, "import of the $kind export" );
        }
    }

    public function testWithoutTheColumnsEverythingIsADefault(): void
    {
        $db = eZDB::instance();
        foreach ( array( 'explayouts_block' => array( 'config', 'always_available', 'translatable' ), 'explayouts_collection_item' => array( 'config', 'view_type' ),
                         'explayouts_layout' => array( 'description' ) ) as $table => $columns )
            foreach ( $columns as $column )
                $this->assertNotFalse( $db->query( "ALTER TABLE $table DROP COLUMN $column" ), "$table.$column" );
        expLayoutsSchemaUpgrade::forgetPending();
        expLayoutsBlock::resetUuidColumn();
        $this->assertFalse( expLayoutsExtraFields::isAvailable() );
        $this->assertFalse( expLayoutsSchemaUpgrade::isPending(), 'the site shows its layouts' );
        $this->assertSame( array( 'explayouts_block.config' ), expLayoutsSchemaUpgrade::missingFeatures() );

        foreach ( $this->publishWays() as $way => $publish )
        {
            $draft = $this->draftWithSettings();
            $identifier = (string)$draft->attribute( 'identifier' );
            $publish( $draft );
            $publish( $this->newDraft( $this->published( $identifier ) ) );
            $published = $this->published( $identifier );
            $this->assertSame( expLayoutsExtraFields::defaults(), expLayoutsExtraFields::ofBlock( $this->blockOf( $published, 'list' ) ), $way );
            $this->assertCount( 3, $this->itemsOf( $this->blockOf( $published, 'list' ) ), $way );
        }
        $this->assertSame( 0, $this->rowCount( 'explayouts_block_parameter', "name = '" . expLayoutsExtraFields::PARAMETER . "'" ) );

        $result = expLayoutsSchemaUpgrade::run( $db, 'eng-US', false );
        $this->assertSame( array(), $result['errors'] );
        $this->assertCount( 6, $result['pending'], 'six columns, not the table again' );
        $this->assertTrue( expLayoutsExtraFields::isAvailable() );
        $this->assertSame( array(), expLayoutsSchemaUpgrade::run( $db, 'eng-US', false )['pending'], 'a second run finds nothing' );
        $published = $this->published( $identifier );
        $list = $this->blockOf( $published, 'list' );
        $this->assertSame( expLayoutsExtraFields::defaults(), expLayoutsExtraFields::ofBlock( $list ) );
        expLayoutsExtraFields::setBlock( $list, array( 'config' => self::$hidden ) );
        $this->assertSame( 'hidden', expLayoutsExtraFields::ofBlock( $this->blockOf( $published, 'list' ) )['config']['visibility']['visibility_status'] );
    }

    public function testVisibilityAndItsNextChange(): void
    {
        $at = static function ( $from, $to ) {
            $value = static function ( $time ) { return $time === null ? null : array( 'datetime' => $time, 'timezone' => 'Europe/Berlin' ); };
            return array( 'visibility' => array( 'visibility_status' => 'scheduled', 'visible_from' => $value( $from ), 'visible_to' => $value( $to ) ) );
        };
        $config = $at( '2027-01-01 08:00:00.000000', '2027-01-01 10:00:00.000000' );
        $from = 1798786800; // 2027-01-01 07:00 UTC
        $to = $from + 7200;
        $this->assertSame( array( false, $from ), expLayoutsExtraFields::visibility( $config, $from - 1 ) );
        $this->assertSame( array( true, $to + 1 ), expLayoutsExtraFields::visibility( $config, $from ) );
        $this->assertSame( array( true, $to + 1 ), expLayoutsExtraFields::visibility( $config, $to ) );
        $this->assertSame( array( false, null ), expLayoutsExtraFields::visibility( $config, $to + 1 ) );
        $this->assertSame( array( true, null ), expLayoutsExtraFields::visibility( $at( null, null ), 1 ) );
        $this->assertSame( array( true, null ), expLayoutsExtraFields::visibility( $at( 'nonsense', null ), 1 ) );
        $this->assertSame( array( false, null ), expLayoutsExtraFields::visibility( self::$hidden, 1 ) );
        foreach ( array( '', 'x', '[]', '{"visibility":"hidden"}', '{"visibility":{"visibility_status":"other"}}' ) as $json )
            $this->assertSame( array( true, null ), expLayoutsExtraFields::visibility( expLayoutsExtraFields::decode( $json ), 1 ), $json );
    }

    public function testOnlyAnExplicitChoiceTakesThePageOutOfTheCache(): void
    {
        $ini = eZINI::instance( 'explayouts.ini' );
        $ini->setVariable( 'ExtraFieldSettings', 'MinimumLifetime', '60' );
        $lifetime = static function ( $cache ) { return expLayoutsExtraFields::pageLifetime( array( 'http_cache' => $cache ) ); };
        $this->assertSame( 0, $lifetime( array( 'use_http_cache' => false, 'shared_max_age' => null ) ) );
        foreach ( array( array(), null, 'off', array( 'use_http_cache' => null ), array( 'use_http_cache' => 0 ), array( 'use_http_cache' => '' ), array( 'use_http_cache' => true, 'shared_max_age' => null ) ) as $cache )
            $this->assertNull( $lifetime( $cache ), json_encode( $cache ) );
        $this->assertSame( 60, $lifetime( array( 'use_http_cache' => true, 'shared_max_age' => 0 ) ), 'a short lifetime is raised' );
        $this->assertSame( 60, $lifetime( array( 'shared_max_age' => 5 ) ) );
        $this->assertSame( 300, $lifetime( array( 'use_http_cache' => true, 'shared_max_age' => 300 ) ) );
        $ini->setVariable( 'ExtraFieldSettings', 'MinimumLifetime', '0' );
        $this->assertSame( 60, $lifetime( array( 'shared_max_age' => 5 ) ), 'the minimum cannot be switched off by accident' );
    }
}
