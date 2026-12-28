<?php
/**
 * The translation of one block parameter into one language. The block parameter itself holds the main language.
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
class expLayoutsBlockParameterTranslation extends eZPersistentObject
{
    static function definition()
    {
        return array(
            "fields" => array(
                "id" => array( 'name' => 'ID', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                "block_id" => array( 'name' => 'BlockID', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                "name" => array( 'name' => 'Name', 'datatype' => 'string', 'default' => '', 'required' => true ),
                "language_code" => array( 'name' => 'LanguageCode', 'datatype' => 'string', 'default' => '', 'required' => true ),
                "value" => array( 'name' => 'Value', 'datatype' => 'text', 'default' => '', 'required' => false ),
                "source_hash" => array( 'name' => 'SourceHash', 'datatype' => 'string', 'default' => '', 'required' => false ),
                "outdated" => array( 'name' => 'Outdated', 'datatype' => 'integer', 'default' => 0, 'required' => false ),
                "modified" => array( 'name' => 'Modified', 'datatype' => 'integer', 'default' => 0, 'required' => false ),
            ),
            "keys" => array( "id" ),
            "increment_key" => "id",
            "sort" => array( "language_code" => "asc", "name" => "asc" ),
            "class_name" => "expLayoutsBlockParameterTranslation",
            "name" => "explayouts_block_parameter_translation"
        );
    }

    /** A language code is 1 to 20 characters of letters, digits, '@', '_' and '-'. */
    static function isValidLanguageCode( string $code ): bool
    {
        return preg_match( '/^[A-Za-z0-9@_-]{1,20}$/D', $code ) === 1;
    }

    /** Inserts or updates the row of (block, name, language); the row counts as current afterwards. */
    static function set( int $blockId, string $name, string $languageCode, ?string $value, string $sourceHash ): self
    {
        if ( $blockId <= 0 )
            throw new InvalidArgumentException( 'Invalid block id' );
        if ( $name === '' )
            throw new InvalidArgumentException( 'Empty parameter name' );
        if ( !self::isValidLanguageCode( $languageCode ) )
            throw new InvalidArgumentException( 'Invalid language code' );

        $existing = eZPersistentObject::fetchObjectList( self::definition(), null,
            array( 'block_id' => $blockId, 'name' => $name, 'language_code' => $languageCode ), null, array( 'limit' => 1 ), true );
        if ( is_array( $existing ) && count( $existing ) > 0 )
            $obj = $existing[0];
        else
            $obj = new self( array( 'block_id' => $blockId, 'name' => $name, 'language_code' => $languageCode ) );

        $obj->setAttribute( 'value', $value === null ? '' : $value );
        $obj->setAttribute( 'source_hash', $sourceHash );
        $obj->setAttribute( 'outdated', 0 );
        $obj->setAttribute( 'modified', time() );
        $obj->store();
        return $obj;
    }

    /** @return self[] all languages, ordered by language code and name */
    static function fetchByBlock( int $blockId ): array
    {
        if ( expLayoutsVersionRows::isId( $blockId ) )
            return expLayoutsVersionRows::fetch( 'expLayoutsBlockParameterTranslation', 'block_id', $blockId );
        $rows = eZPersistentObject::fetchObjectList( self::definition(), null,
            array( 'block_id' => $blockId ), null, null, true );
        return is_array( $rows ) ? $rows : array();
    }

    /** @return array name => self */
    static function fetchByBlockAndLanguage( int $blockId, string $languageCode ): array
    {
        $rows = eZPersistentObject::fetchObjectList( self::definition(), null,
            array( 'block_id' => $blockId, 'language_code' => $languageCode ), null, null, true );
        $result = array();
        if ( is_array( $rows ) )
            foreach ( $rows as $row )
                $result[$row->attribute( 'name' )] = $row;
        return $result;
    }

    /**
     * All rows of one language for the blocks of a layout in one status, in one query.
     *
     * @return array blockId => name => self
     */
    static function fetchByLayout( int $layoutId, int $status, string $languageCode ): array
    {
        if ( expLayoutsVersionRows::isId( $layoutId ) )
        {
            $result = array();
            foreach ( expLayoutsVersionRows::fetch( 'expLayoutsBlock', 'layout_id', $layoutId ) as $block )
                foreach ( self::fetchByBlock( (int)$block->attribute( 'id' ) ) as $row )
                    if ( (string)$row->attribute( 'language_code' ) === $languageCode )
                        $result[(int)$row->attribute( 'block_id' )][$row->attribute( 'name' )] = $row;
            return $result;
        }
        $db = eZDB::instance();
        $lang = $db->escapeString( $languageCode );
        $rows = $db->arrayQuery(
            "SELECT t.* FROM explayouts_block_parameter_translation t " .
            "INNER JOIN explayouts_block b ON b.id = t.block_id " .
            "WHERE b.layout_id = " . (int)$layoutId . " AND b.status = " . (int)$status .
            " AND t.language_code = '$lang' ORDER BY t.block_id, t.name" );
        $result = array();
        if ( is_array( $rows ) )
            foreach ( $rows as $row )
                $result[(int)$row['block_id']][$row['name']] = new self( $row );
        return $result;
    }

    static function removeByBlock( int $blockId ): void
    {
        eZDB::instance()->query( "DELETE FROM explayouts_block_parameter_translation WHERE block_id = " . (int)$blockId );
    }

    /** Copies every row to the target block, replacing what the target already has. @return int rows copied */
    static function copyByBlock( int $sourceBlockId, int $targetBlockId ): int
    {
        $rows = self::fetchByBlock( $sourceBlockId );
        self::removeByBlock( $targetBlockId );
        foreach ( $rows as $row )
        {
            $copy = new self( array(
                'block_id' => $targetBlockId,
                'name' => $row->attribute( 'name' ),
                'language_code' => $row->attribute( 'language_code' ),
                'value' => $row->attribute( 'value' ),
                'source_hash' => $row->attribute( 'source_hash' ),
                'outdated' => (int)$row->attribute( 'outdated' ),
                'modified' => (int)$row->attribute( 'modified' ),
            ) );
            $copy->store();
        }
        return count( $rows );
    }
}
