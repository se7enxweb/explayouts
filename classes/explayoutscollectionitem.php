<?php
class expLayoutsCollectionItem extends eZPersistentObject
{
    static function definition()
    {
        $definition = self::fullDefinition();
        if ( !expLayoutsBlock::hasExtraColumns() )
            unset( $definition['fields']['view_type'], $definition['fields']['config'] );
        return $definition;
    }

    protected static function fullDefinition()
    {
        return array(
            "fields" => array(
                "id" => array( 'name' => 'ID', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                "collection_id" => array( 'name' => 'CollectionID', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                "position" => array( 'name' => 'Position', 'datatype' => 'integer', 'default' => 0, 'required' => false ),
                "value_type" => array( 'name' => 'ValueType', 'datatype' => 'string', 'default' => 'ez_content', 'required' => false ),
                "value_id" => array( 'name' => 'ValueID', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                "item_type" => array( 'name' => 'ItemType', 'datatype' => 'string', 'default' => 'manual', 'required' => false ),
                // The view type of this item instead of the block's item_view_type, and its visibility as JSON, see
                // expLayoutsExtraFields; config is NULL when code without these columns wrote the row
                "view_type" => array( 'name' => 'ViewType', 'datatype' => 'string', 'default' => '', 'required' => false ),
                "config" => array( 'name' => 'Config', 'datatype' => 'text', 'default' => null, 'required' => false ),
            ),
            "keys" => array( "id" ),
            "increment_key" => "id",
            "class_name" => "expLayoutsCollectionItem",
            "name" => "explayouts_collection_item"
        );
    }

    static function fetch( $id, $asObject = true )
    {
        if ( expLayoutsVersionRows::isId( $id ) )
            return expLayoutsVersionRows::fetchOne( 'expLayoutsCollectionItem', 'id', $id, $asObject, null );
        return eZPersistentObject::fetchObject( self::definition(), null, array( 'id' => (int)$id ), $asObject );
    }

    static function fetchByCollection( $collectionId, $asObject = true )
    {
        if ( expLayoutsVersionRows::isId( $collectionId ) )
            return expLayoutsVersionRows::fetch( 'expLayoutsCollectionItem', 'collection_id', $collectionId, $asObject );
        return eZPersistentObject::fetchObjectList( self::definition(), null,
            array( 'collection_id' => $collectionId ),
            array( 'position' => 'asc', 'id' => 'asc' ), null, $asObject );
    }

    static function create( $collectionId, $valueId, $valueType = 'ez_content', $itemType = 'manual' )
    {
        $maxPosition = 0;
        $list = self::fetchByCollection( $collectionId, true );
        foreach ( $list as $item )
        {
            $pos = (int)$item->attribute( 'position' );
            if ( $pos > $maxPosition )
                $maxPosition = $pos;
        }
        $row = array(
            'collection_id' => $collectionId,
            'position' => $maxPosition + 1,
            'value_type' => $valueType,
            'value_id' => $valueId,
            'item_type' => $itemType,
        );
        if ( expLayoutsBlock::hasExtraColumns() )
            $row += array( 'view_type' => '', 'config' => '{}' );
        return new self( $row );
    }
}
