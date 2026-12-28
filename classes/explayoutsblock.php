<?php
class expLayoutsBlock extends eZPersistentObject
{
    /** @var bool|null the table has the column uuid (hasUuidColumn()) */
    protected static $uuidColumn = null;

    /** @var bool the table has the columns of expLayoutsExtraFields (hasExtraColumns()), read with $uuidColumn */
    protected static $extraColumns = false;

    /** The columns the database update of 1.6 adds */
    const EXTRA_COLUMNS = array( 'config', 'always_available', 'translatable' );

    /** @var int when $uuidColumn was read */
    protected static $uuidColumnAt = 0;

    /**
     * Whether explayouts_block has the column uuid (the database update 1.4.57 to 1.4.58). The code may be deployed
     * before the update: without the column the class neither reads nor writes it, and a block has no uuid. Read from
     * the schema of the database (no failing query, so never inside a transaction), kept for five minutes per process;
     * an engine whose schema cannot be read is taken to have it.
     *
     * @return bool
     */
    static function hasUuidColumn()
    {
        if ( self::$uuidColumn !== null && time() - self::$uuidColumnAt < 300 )
            return self::$uuidColumn;
        self::$uuidColumn = true;
        self::$extraColumns = null;
        self::$uuidColumnAt = time();
        try
        {
            $db = eZDB::instance();
            $type = (string)$db->databaseName();
            if ( $type === 'mongo' || $type === 'mongodb' )
                self::$extraColumns = true;
            if ( $type !== 'mongo' && $type !== 'mongodb' && class_exists( 'eZDbSchema' ) )
            {
                $schema = eZDbSchema::instance( $db );
                $tables = is_object( $schema ) ? $schema->schema( array( 'format' => 'generic', 'table_include' => array( 'explayouts_block' ) ) ) : null;
                if ( is_array( $tables ) && isset( $tables['explayouts_block']['fields'] ) && is_array( $tables['explayouts_block']['fields'] ) )
                {
                    self::$uuidColumn = isset( $tables['explayouts_block']['fields']['uuid'] );
                    self::$extraColumns = !array_diff( self::EXTRA_COLUMNS, array_keys( $tables['explayouts_block']['fields'] ) );
                }
            }
            // an engine whose schema cannot be read is asked for the last column of the update
            if ( self::$extraColumns === null )
                self::$extraColumns = expLayoutsSchemaUpgrade::columnExists( $db, 'explayouts_block', self::EXTRA_COLUMNS[0] );
        }
        catch ( Throwable $e )
        {
            self::$uuidColumn = true;
            self::$extraColumns = false;
        }
        return self::$uuidColumn;
    }

    /**
     * Whether the database update of 1.6 has added the columns of expLayoutsExtraFields. The update adds those of
     * explayouts_block last, so they stand for the ones of the layouts and the collection items as well. Without them
     * the classes neither read nor write any of them.
     *
     * @return bool
     */
    static function hasExtraColumns()
    {
        self::hasUuidColumn();
        return (bool)self::$extraColumns;
    }

    /**
     * Reads hasUuidColumn() again at its next call (after the database update, and in tests).
     */
    static function resetUuidColumn()
    {
        self::$uuidColumn = null;
    }

    static function definition()
    {
        $definition = self::fullDefinition();
        if ( !self::hasUuidColumn() )
            unset( $definition['fields']['uuid'] );
        if ( !self::hasExtraColumns() )
            foreach ( self::EXTRA_COLUMNS as $column )
                unset( $definition['fields'][$column] );
        return $definition;
    }

    protected static function fullDefinition()
    {
        return array(
            "fields" => array(
                "id" => array( 'name' => 'ID', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                "zone_id" => array( 'name' => 'ZoneID', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                "layout_id" => array( 'name' => 'LayoutID', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                "position" => array( 'name' => 'Position', 'datatype' => 'integer', 'default' => 0, 'required' => false ),
                "definition_identifier" => array( 'name' => 'DefinitionIdentifier', 'datatype' => 'string', 'default' => '', 'required' => true ),
                "view_type" => array( 'name' => 'ViewType', 'datatype' => 'string', 'default' => '', 'required' => false ),
                // How a block renders each of its ITEMS (overlay, listitem, line, mini,
                // standard_with_intro, standard). Distinct from view_type, which is how
                // the block itself renders. Without it every list rendered its items in
                // the same default view, unlike the reference.
                // Populated from the reference by
                // ai/bin/one/sqlite-query-update-repair-explayouts-block-data-from-nexus.sh
                "item_view_type" => array( 'name' => 'ItemViewType', 'datatype' => 'string', 'default' => '', 'required' => false ),
                "name" => array( 'name' => 'Name', 'datatype' => 'string', 'default' => '', 'required' => false ),
                "parent_id" => array( 'name' => 'ParentID', 'datatype' => 'integer', 'default' => 0, 'required' => false ),
                "placeholder" => array( 'name' => 'Placeholder', 'datatype' => 'string', 'default' => '', 'required' => false ),
                "status" => array( 'name' => 'Status', 'datatype' => 'integer', 'default' => 1, 'required' => true ),
                // The identity of the block across its layout's draft and publish: createDraft() and publish() copy the
                // rows of a layout under new ids and keep it, a copy of a block or a layout gets a new one. A UUID
                // (RFC 4122, version 4); '' on rows stored before 1.4.58 until bin/php/backfill_block_uuids.php ran.
                "uuid" => array( 'name' => 'UUID', 'datatype' => 'string', 'default' => '', 'required' => false ),
                // Visibility and cache settings as JSON, and the language flags, see expLayoutsExtraFields. No default
                // for config: NULL says that code without these columns wrote the row.
                "config" => array( 'name' => 'Config', 'datatype' => 'text', 'default' => null, 'required' => false ),
                "always_available" => array( 'name' => 'AlwaysAvailable', 'datatype' => 'integer', 'default' => 1, 'required' => false ),
                "translatable" => array( 'name' => 'Translatable', 'datatype' => 'integer', 'default' => 1, 'required' => false ),
            ),
            "keys" => array( "id" ),
            "increment_key" => "id",
            "class_name" => "expLayoutsBlock",
            "name" => "explayouts_block"
        );
    }

    static function fetch( $id, $asObject = true )
    {
        if ( expLayoutsVersionRows::isId( $id ) )
            return expLayoutsVersionRows::fetchOne( 'expLayoutsBlock', 'id', $id, $asObject, null );
        return eZPersistentObject::fetchObject( self::definition(), null, array( 'id' => $id ), $asObject );
    }

    static function fetchByZone( $zoneId, $status = 2, $asObject = true )
    {
        if ( expLayoutsVersionRows::isId( $zoneId ) )
            return expLayoutsVersionRows::fetch( 'expLayoutsBlock', 'zone_id', $zoneId, $asObject );
        $conditions = array( 'zone_id' => $zoneId );
        if ( $status !== null )
            $conditions['status'] = $status;

        return eZPersistentObject::fetchObjectList( self::definition(), null,
            $conditions,
            array( 'position' => 'asc', 'id' => 'asc' ), null, $asObject );
    }

    static function fetchChildren( $blockId, $status = 2, $asObject = true )
    {
        if ( expLayoutsVersionRows::isId( $blockId ) )
            return expLayoutsVersionRows::fetch( 'expLayoutsBlock', 'parent_id', $blockId, $asObject );
        $conditions = array( 'parent_id' => $blockId );
        if ( $status !== null )
            $conditions['status'] = $status;

        return eZPersistentObject::fetchObjectList( self::definition(), null,
            $conditions,
            array( 'position' => 'asc', 'id' => 'asc' ), null, $asObject );
    }

    /**
     * The block of a layout row with a uuid, or null.
     *
     * @param int $layoutId the layout row (a draft or the published row)
     * @param string $uuid
     * @param int|null $status
     * @return expLayoutsBlock|null
     */
    static function fetchByUuid( $layoutId, $uuid, $status = null )
    {
        if ( (string)$uuid === '' || !self::hasUuidColumn() )
            return null;
        $conditions = array( 'layout_id' => (int)$layoutId, 'uuid' => (string)$uuid );
        if ( $status !== null )
            $conditions['status'] = (int)$status;
        $list = eZPersistentObject::fetchObjectList( self::definition(), null, $conditions, array( 'id' => 'asc' ), array( 'offset' => 0, 'length' => 1 ), true );
        return $list ? $list[0] : null;
    }

    /**
     * @return string a new UUID, version 4
     */
    static function newUuid()
    {
        $bytes = random_bytes( 16 );
        $bytes[6] = chr( ( ord( $bytes[6] ) & 0x0f ) | 0x40 );
        $bytes[8] = chr( ( ord( $bytes[8] ) & 0x3f ) | 0x80 );
        return vsprintf( '%s%s-%s-%s-%s-%s%s%s', str_split( bin2hex( $bytes ), 4 ) );
    }

    /**
     * Stores the block; a block without a uuid gets one first.
     *
     * @param array|null $fieldFilters
     */
    function store( $fieldFilters = null )
    {
        if ( $this->hasAttribute( 'uuid' ) && (string)$this->attribute( 'uuid' ) === '' )
            $this->setAttribute( 'uuid', self::newUuid() );
        return parent::store( $fieldFilters );
    }

    /**
     * Gives every block without a uuid one (rows stored before 1.4.58). The blocks of a layout's draft take the uuid
     * of the published block they match: the same zone, the same chain of container placeholders, positions and
     * definitions from the zone down (a draft starts as a copy of the published layout). Blocks with a uuid keep it.
     *
     * @return int[] array( 'assigned' => blocks given a new uuid, 'matched' => draft blocks given a published one )
     */
    static function backfillUuids()
    {
        $counts = array( 'assigned' => 0, 'matched' => 0 );
        self::resetUuidColumn();
        if ( !self::hasUuidColumn() )
            return $counts + array( 'missing' => true );
        $byIdentifier = array();
        foreach ( (array)expLayoutsLayout::fetchList( false ) as $layout )
            $byIdentifier[(string)$layout->attribute( 'identifier' )][(int)$layout->attribute( 'status' )] = $layout;
        foreach ( $byIdentifier as $rows )
        {
            // the published row (2) is read first, the draft (1) matched against it
            $published = isset( $rows[2] ) ? self::blocksByKey( $rows[2] ) : array();
            foreach ( $published as $block )
            {
                if ( (string)$block->attribute( 'uuid' ) === '' )
                {
                    $block->setAttribute( 'uuid', self::newUuid() );
                    $block->store( array( 'uuid' ) );
                    $counts['assigned']++;
                }
            }
            foreach ( $rows as $status => $layout )
            {
                if ( $status === 2 )
                    continue;
                foreach ( self::blocksByKey( $layout ) as $key => $block )
                {
                    if ( (string)$block->attribute( 'uuid' ) !== '' )
                        continue;
                    $match = isset( $published[$key] ) ? (string)$published[$key]->attribute( 'uuid' ) : '';
                    $block->setAttribute( 'uuid', $match !== '' ? $match : self::newUuid() );
                    $block->store( array( 'uuid' ) );
                    $counts[$match !== '' ? 'matched' : 'assigned']++;
                }
            }
        }
        return $counts;
    }

    /**
     * @param expLayoutsLayout $layout
     * @return expLayoutsBlock[] key => block: every block of a layout row by its zone and its chain from the zone down
     */
    protected static function blocksByKey( $layout )
    {
        $status = (int)$layout->attribute( 'status' );
        $byKey = array();
        $walk = function ( $blocks, $prefix ) use ( &$walk, &$byKey, $status ) {
            foreach ( $blocks as $block )
            {
                $key = $prefix . '/' . (string)$block->attribute( 'placeholder' ) . ':' . (int)$block->attribute( 'position' ) . ':'
                       . (string)$block->attribute( 'definition_identifier' );
                for ( $n = 2; isset( $byKey[$key] ); $n++ )
                    $key = preg_replace( '/#\d+$/', '', $key ) . '#' . $n;
                $byKey[$key] = $block;
                $walk( (array)self::fetchChildren( (int)$block->attribute( 'id' ), $status ), $key );
            }
        };
        foreach ( (array)expLayoutsZone::fetchByLayout( (int)$layout->attribute( 'id' ), $status ) as $zone )
        {
            $top = array();
            foreach ( (array)self::fetchByZone( (int)$zone->attribute( 'id' ), $status ) as $block )
            {
                if ( !(int)$block->attribute( 'parent_id' ) )
                    $top[] = $block;
            }
            $walk( $top, (string)$zone->attribute( 'identifier' ) );
        }
        return $byKey;
    }

    static function create( $zoneId, $layoutId, $definitionIdentifier, $name = '' )
    {
        $row = array(
            'zone_id' => $zoneId,
            'layout_id' => $layoutId,
            'definition_identifier' => $definitionIdentifier,
            'name' => $name,
            'status' => 1,
            'position' => 0,
            'view_type' => 'default',
        );
        if ( self::hasUuidColumn() )
            $row['uuid'] = self::newUuid();
        if ( self::hasExtraColumns() )
            $row += array( 'config' => '{}', 'always_available' => 1, 'translatable' => 1 );
        return new self( $row );
    }

    function parameters()
    {
        $params = array();
        foreach ( expLayoutsBlockParameter::fetchByBlock( $this->attribute( 'id' ) ) as $p )
        {
            $params[$p->attribute( 'name' )] = $p->attribute( 'value' );
        }
        return expLayoutsExtraFields::withoutReserved( $params );
    }

    function children()
    {
        return self::fetchChildren( $this->attribute( 'id' ) );
    }

    /** Removing the block itself (no conditions) also removes its parameter translations. */
    function remove( $conditions = null, $extraConditions = null )
    {
        if ( $conditions === null && $extraConditions === null )
            expLayoutsBlockParameterTranslation::removeByBlock( (int)$this->attribute( 'id' ) );
        return parent::remove( $conditions, $extraConditions );
    }
}
