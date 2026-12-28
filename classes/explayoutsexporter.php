<?php
/**
 * The export of a layout (version 2: version 1 plus the main language of the layout and the translations of each
 * block; an importer reads both). The class was named expLayoutsExponentialorter by a search and replace of
 * "Exp" over "Exporter"; the layout list calls expLayoutsExporter, so the export answered with a fatal error. The
 * old name stays as an alias at the end of this file.
 */
class expLayoutsExporter
{
    static function exportLayout( $layoutId )
    {
        return json_encode( self::exportArray( $layoutId ), JSON_PRETTY_PRINT );
    }

    static function exportArray( $layoutId )
    {
        $layout = expLayoutsLayout::fetch( $layoutId, 2 );
        if ( !$layout )
            return false;

        $zones = array();
        foreach ( expLayoutsZone::fetchByLayout( $layoutId, 2 ) as $zone )
        {
            $blocks = array();
            foreach ( expLayoutsBlock::fetchByZone( $zone->attribute( 'id' ), 2 ) as $block )
            {
                $blocks[] = self::exportBlock( $block );
            }
            $zones[] = array(
                'id' => (int)$zone->attribute( 'id' ),
                'identifier' => $zone->attribute( 'identifier' ),
                'position' => (int)$zone->attribute( 'position' ),
                'linked_layout_id' => $zone->attribute( 'linked_layout_id' ),
                'linked_layout_identifier' => self::linkedLayoutIdentifier( $zone ),
                'linked_zone_identifier' => $zone->attribute( 'linked_zone_identifier' ),
                'blocks' => $blocks,
            );
        }

        $description = expLayoutsExtraFields::description( $layout );
        return ( $description !== '' ? array( 'description' => $description ) : array() ) + array(
            'version' => 2,
            'identifier' => $layout->attribute( 'identifier' ),
            'name' => $layout->attribute( 'name' ),
            'layout_type' => $layout->attribute( 'layout_type' ),
            'main_language' => $layout->mainLanguageCode(),
            'shared' => (int)$layout->attribute( 'shared' ) === 1,
            'zones' => $zones,
        );
    }

    /**
     * A link carried by the shared layout's identifier as well as its id, so
     * an export can be read back on an installation whose row ids differ.
     */
    static function linkedLayoutIdentifier( $zone )
    {
        $linkedLayoutId = (int)$zone->attribute( 'linked_layout_id' );
        if ( $linkedLayoutId <= 0 )
            return null;

        $linked = expLayoutsLayout::fetch( $linkedLayoutId );
        return $linked ? (string)$linked->attribute( 'identifier' ) : null;
    }

    static function exportBlock( $block )
    {
        $parameters = array();
        foreach ( expLayoutsBlockParameter::fetchByBlock( $block->attribute( 'id' ) ) as $param )
        {
            $parameters[$param->attribute( 'name' )] = $param->attribute( 'value' );
        }
        $settings = expLayoutsExtraFields::exportBlock( $block, $parameters );

        $collection = expLayoutsCollection::fetchByBlock( $block->attribute( 'id' ) );
        $exportedCollection = false;
        if ( $collection )
        {
            $items = array();
            foreach ( expLayoutsExtraFields::withCopies( $collection->attribute( 'id' ), expLayoutsCollectionItem::fetchByCollection( $collection->attribute( 'id' ) ) ) as $item )
            {
                $items[] = array(
                    'position' => (int)$item->attribute( 'position' ),
                    'value_type' => $item->attribute( 'value_type' ),
                    'value_id' => (int)$item->attribute( 'value_id' ),
                    'item_type' => $item->attribute( 'item_type' ),
                ) + expLayoutsExtraFields::exportItem( $item );
            }

            $exportedCollection = array(
                'collection_type' => $collection->attribute( 'collection_type' ),
                'offset_value' => (int)$collection->attribute( 'offset_value' ),
                'limit_value' => (int)$collection->attribute( 'limit_value' ),
                'status' => (int)$collection->attribute( 'status' ),
                'items' => $items,
            );
        }

        $translations = expLayoutsTranslationTransfer::exportBlock( (int)$block->attribute( 'id' ) );

        return array(
            'id' => (int)$block->attribute( 'id' ),
            'definition_identifier' => $block->attribute( 'definition_identifier' ),
            'view_type' => $block->attribute( 'view_type' ),
            'name' => $block->attribute( 'name' ),
            'position' => (int)$block->attribute( 'position' ),
            'parameters' => expLayoutsExtraFields::withoutReserved( $parameters ),
            'translations' => $translations ? $translations : new stdClass(),
            'collection' => $exportedCollection,
        ) + $settings;
    }
}

// the name the class had, for code that found it under that name
if ( !class_exists( 'expLayoutsExponentialorter', false ) )
    class_alias( 'expLayoutsExporter', 'expLayoutsExponentialorter' );
