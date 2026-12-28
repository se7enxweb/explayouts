<?php
class expLayoutsLayout extends eZPersistentObject
{
    static function definition()
    {
        $definition = self::fullDefinition();
        if ( !expLayoutsBlock::hasExtraColumns() )
            unset( $definition['fields']['description'] );
        return $definition;
    }

    protected static function fullDefinition()
    {
        return array(
            "fields" => array(
                "id" => array( 'name' => 'ID', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                "identifier" => array( 'name' => 'Identifier', 'datatype' => 'string', 'default' => '', 'required' => true ),
                "name" => array( 'name' => 'Name', 'datatype' => 'string', 'default' => '', 'required' => false ),
                "layout_type" => array( 'name' => 'LayoutType', 'datatype' => 'string', 'default' => '', 'required' => false ),
                "main_language_code" => array( 'name' => 'MainLanguageCode', 'datatype' => 'string', 'default' => '', 'required' => false ),
                "shared" => array( 'name' => 'Shared', 'datatype' => 'integer', 'default' => 0, 'required' => false ),
                "status" => array( 'name' => 'Status', 'datatype' => 'integer', 'default' => 1, 'required' => true ),
                "created" => array( 'name' => 'Created', 'datatype' => 'integer', 'default' => 0, 'required' => false ),
                "modified" => array( 'name' => 'Modified', 'datatype' => 'integer', 'default' => 0, 'required' => false ),
                // NULL when code without this column wrote the row, see expLayoutsExtraFields
                "description" => array( 'name' => 'Description', 'datatype' => 'text', 'default' => null, 'required' => false ),
            ),
            "keys" => array( "id" ),
            "increment_key" => "id",
            "sort" => array( "id" => "asc" ),
            "class_name" => "expLayoutsLayout",
            "name" => "explayouts_layout"
        );
    }

    static function create( $identifier, $name = '', $layoutType = '' )
    {
        $row = array(
            'identifier' => $identifier,
            'name' => $name,
            'layout_type' => $layoutType,
            'main_language_code' => self::siteMainLanguageCode(),
            'shared' => 0,
            'status' => 1,
            'created' => time(),
            'modified' => time(),
        );
        $layout = new self( $row );
        expLayoutsExtraFields::setDescription( $layout, '' );
        return $layout;
    }

    /** The locale of the site's top priority content language, '' when there is none. */
    static function siteMainLanguageCode(): string
    {
        $language = eZContentLanguage::topPriorityLanguage();
        return $language ? (string)$language->attribute( 'locale' ) : '';
    }

    /** The stored main language, else the site default content language. */
    function mainLanguageCode(): string
    {
        return $this->hasStoredMainLanguage() ? (string)$this->attribute( 'main_language_code' ) : self::siteMainLanguageCode();
    }

    function hasStoredMainLanguage(): bool
    {
        return (string)$this->attribute( 'main_language_code' ) !== '';
    }

    static function fetch( $id, $asObject = true )
    {
        if ( expLayoutsVersionRows::isId( $id ) )
            return expLayoutsVersionRows::fetchOne( 'expLayoutsLayout', 'id', $id, $asObject, null );
        return eZPersistentObject::fetchObject( self::definition(), null, array( 'id' => (int)$id ), $asObject );
    }

    static function fetchByIdentifier( $identifier, $status = 2, $asObject = true )
    {
        $list = eZPersistentObject::fetchObjectList( self::definition(), null,
            array( 'identifier' => $identifier, 'status' => $status ),
            null, array( 'limit' => 1 ), $asObject );
        if ( is_array( $list ) && count( $list ) > 0 )
            return $list[0];
        return false;
    }

    static function fetchList( $status = false, $asObject = true )
    {
        $conds = array();
        if ( $status !== false )
            $conds['status'] = $status;
        return eZPersistentObject::fetchObjectList( self::definition(), null, $conds,
            array( 'id' => 'desc' ), null, $asObject );
    }

    /**
     * The layouts other layouts may link a zone to. A shared layout is a
     * layout in its own right; it is only ever offered as a link target and
     * never links anything itself.
     */
    static function fetchShared( $status = 2, $asObject = true )
    {
        $conds = array( 'shared' => 1 );
        if ( $status !== false && $status !== null )
            $conds['status'] = (int)$status;

        return eZPersistentObject::fetchObjectList( self::definition(), null, $conds,
            array( 'name' => 'asc', 'id' => 'asc' ), null, $asObject );
    }

    function isShared()
    {
        return (int)$this->attribute( 'shared' ) === 1;
    }

    static function removeDraft( $identifier, $excludeId = false )
    {
        $db = eZDB::instance();
        $sql = "DELETE FROM explayouts_layout WHERE identifier = '" . $db->escapeString( $identifier ) . "' AND status = 1";
        if ( $excludeId !== false )
            $sql .= " AND id != " . (int)$excludeId;
        $db->query( $sql );
    }

    /** The published row is being turned into something else: the pages lose the layout when it is stored */
    private $leavesPublished = false;

    function setAttribute( $attr, $val )
    {
        if ( $attr === 'status' )
            $this->leavesPublished = (int)$val !== 2 && ( $this->leavesPublished || (int)$this->attribute( 'status' ) === 2 );
        parent::setAttribute( $attr, $val );
    }

    function store( $fieldFilters = null )
    {
        parent::store( $fieldFilters );
        if ( $this->leavesPublished )
        {
            $this->leavesPublished = false;
            expLayoutsChangeEvents::layout( $this, 'unpublished' );
        }
    }

    /**
     * Publishes this draft row in place of the published one, which becomes an old version (expLayoutsHistory). One
     * transaction: when the old version cannot be kept, nothing is published.
     */
    function publish()
    {
        if ( $this->attribute( 'status' ) == 2 )
            return;

        $published = self::fetchByIdentifier( $this->attribute( 'identifier' ), 2 );
        $db = eZDB::instance();
        $db->begin();
        try
        {
            if ( $published )
                expLayoutsHistory::lock( (int)$published->attribute( 'id' ) );
            $this->publishInTransaction();
        }
        catch ( Throwable $e )
        {
            $db->rollback();
            throw $e;
        }
        $db->commit();
        expLayoutsHistory::prune( $this );
    }

    private function publishInTransaction()
    {
        $identifier = $this->attribute( 'identifier' );
        $published = self::fetchByIdentifier( $identifier, 2 );
        $publishedId = $published ? (int)$published->attribute( 'id' ) : 0;
        if ( $published )
        {
            expLayoutsHistory::keep( $published );
            // the versions belong to the layout by identifier and creation time
            $this->setAttribute( 'created', (int)$published->attribute( 'created' ) );
            // its content went with no layout row to it until 1.6
            expLayoutsHistory::removeContent( $published );
            $published->remove();
        }
        self::removeDraft( $identifier, (int)$this->attribute( 'id' ) );

        $this->setAttribute( 'status', 2 );
        $this->setAttribute( 'modified', time() );
        $this->store();

        if ( $publishedId > 0 )
        {
            eZDB::instance()->query( 'UPDATE explayouts_rule SET layout_id = ' . (int)$this->attribute( 'id' ) . ' WHERE layout_id = ' . $publishedId );
            // This path promotes the draft row, so the published layout comes
            // out with a new id. Zones elsewhere that link to this layout are
            // addressed by that id and would be left pointing at a row that
            // has just been removed.
            eZDB::instance()->query( 'UPDATE explayouts_zone SET linked_layout_id = ' . (int)$this->attribute( 'id' ) . ' WHERE linked_layout_id = ' . $publishedId );
        }

        // Zones and blocks have no modification time of their own (explayouts_zone and explayouts_block carry
        // no such column): the layout's 'modified' above is the one that changes.
        foreach ( expLayoutsZone::fetchByLayout( (int)$this->attribute( 'id' ), null ) as $zone )
        {
            $zone->setAttribute( 'status', 2 );
            $zone->store();
            foreach ( expLayoutsBlock::fetchByZone( (int)$zone->attribute( 'id' ), null ) as $block )
            {
                $block->setAttribute( 'status', 2 );
                $block->store();
            }
        }

        if ( $publishedId === 0 )
            expLayoutsChangeEvents::rulesOf( (int)$this->attribute( 'id' ) );
        expLayoutsPublishHooks::published( $this );
    }
}
