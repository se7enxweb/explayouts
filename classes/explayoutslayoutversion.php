<?php
/**
 * One replaced version of a layout: a row of explayouts_layout_version, written when a publish replaces the published
 * layout (expLayoutsHistory).
 *
 * version counts per layout identifier from 1. layout_identifier and layout_created (the creation time of the layout,
 * which its draft and every publish keep) name the layout, so a later layout that takes the identifier of a deleted one
 * does not get its versions. published is when the version went live, archived when it was replaced. data is the content
 * as JSON, see expLayoutsHistory::document().
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
class expLayoutsLayoutVersion extends eZPersistentObject
{
    static function definition()
    {
        return array(
            'fields' => array(
                'id' => array( 'name' => 'ID', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                'layout_identifier' => array( 'name' => 'LayoutIdentifier', 'datatype' => 'string', 'default' => '', 'required' => true ),
                'layout_created' => array( 'name' => 'LayoutCreated', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                'version' => array( 'name' => 'Version', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                'layout_id' => array( 'name' => 'LayoutID', 'datatype' => 'integer', 'default' => 0, 'required' => false ),
                'name' => array( 'name' => 'Name', 'datatype' => 'string', 'default' => '', 'required' => false ),
                'published' => array( 'name' => 'Published', 'datatype' => 'integer', 'default' => 0, 'required' => false ),
                'archived' => array( 'name' => 'Archived', 'datatype' => 'integer', 'default' => 0, 'required' => false ),
                'data' => array( 'name' => 'Data', 'datatype' => 'text', 'default' => '', 'required' => false ),
            ),
            'keys' => array( 'id' ),
            'increment_key' => 'id',
            'sort' => array( 'version' => 'desc' ),
            'class_name' => 'expLayoutsLayoutVersion',
            'name' => 'explayouts_layout_version',
        );
    }

    /** @return expLayoutsLayoutVersion|null */
    static function fetch( $id )
    {
        return eZPersistentObject::fetchObject( self::definition(), null, array( 'id' => (int)$id ), true );
    }

    /**
     * The versions of a layout without their content, newest first.
     *
     * @return expLayoutsLayoutVersion[]
     */
    static function fetchByLayout( expLayoutsLayout $layout )
    {
        $fields = array_values( array_diff( array_keys( self::definition()['fields'] ), array( 'data' ) ) );
        $list = eZPersistentObject::fetchObjectList( self::definition(), $fields,
            array( 'layout_identifier' => (string)$layout->attribute( 'identifier' ), 'layout_created' => (int)$layout->attribute( 'created' ) ),
            array( 'version' => 'desc' ), null, true );
        return is_array( $list ) ? $list : array();
    }

    /** The highest version number an identifier has, 0 when it has none. */
    static function lastVersion( $identifier )
    {
        $list = eZPersistentObject::fetchObjectList( self::definition(), array( 'version' ), array( 'layout_identifier' => (string)$identifier ),
            array( 'version' => 'desc' ), array( 'offset' => 0, 'length' => 1 ), false );
        return is_array( $list ) && isset( $list[0]['version'] ) ? (int)$list[0]['version'] : 0;
    }

    /** Whether this is a version of the layout. */
    function belongsTo( expLayoutsLayout $layout )
    {
        return (string)$this->attribute( 'layout_identifier' ) === (string)$layout->attribute( 'identifier' )
            && (int)$this->attribute( 'layout_created' ) === (int)$layout->attribute( 'created' );
    }
}
