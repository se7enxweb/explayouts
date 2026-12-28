<?php
/**
 * The rows of an old version of a layout, held in memory for the time it is looked at. They get negative ids, which no
 * row of a table has: the fetch functions of the layout classes answer a negative id from here, so the renderer and the
 * block handlers show an old version like any other layout and nothing is written.
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
class expLayoutsVersionRows
{
    /** Columns that hold an id of a row of the document */
    const REFERENCES = array( 'id', 'layout_id', 'zone_id', 'parent_id', 'block_id', 'collection_id' );

    /** @var array class => rows */
    private static $rows = array();

    /** Takes the rows of a document (expLayoutsHistory::read()) in place of the ones held before. */
    static function load( array $document ): expLayoutsLayout
    {
        self::$rows = array( 'expLayoutsLayout' => array( self::negated( $document['layout'] ) ) );
        foreach ( expLayoutsHistory::PARTS as $part => list( $class ) )
        {
            $rows = $document[$part];
            usort( $rows, static function ( $a, $b ) {
                $position = ( isset( $a['position'] ) ? (int)$a['position'] : 0 ) <=> ( isset( $b['position'] ) ? (int)$b['position'] : 0 );
                return $position !== 0 ? $position : (int)$a['id'] <=> (int)$b['id'];
            } );
            self::$rows[$class] = array_map( array( __CLASS__, 'negated' ), $rows );
        }
        return new expLayoutsLayout( self::$rows['expLayoutsLayout'][0] );
    }

    private static function negated( array $row ): array
    {
        foreach ( self::REFERENCES as $column )
            if ( isset( $row[$column] ) )
                $row[$column] = -abs( (int)$row[$column] );
        return $row;
    }

    /** Whether an id is one of a row held here. */
    static function isId( $id ): bool
    {
        return is_numeric( $id ) && (int)$id < 0;
    }

    /**
     * The rows of a class whose column has the value, by position and id.
     *
     * @return array objects of the class, or rows
     */
    static function fetch( string $class, string $column, $value, $asObject = true ): array
    {
        $found = array();
        foreach ( isset( self::$rows[$class] ) ? self::$rows[$class] : array() as $row )
        {
            if ( isset( $row[$column] ) && (int)$row[$column] === (int)$value )
                $found[] = $asObject ? new $class( $row ) : $row;
        }
        return $found;
    }

    /** The first of fetch(), or $none. */
    static function fetchOne( string $class, string $column, $value, $asObject = true, $none = null )
    {
        $found = self::fetch( $class, $column, $value, $asObject );
        return $found ? $found[0] : $none;
    }
}
