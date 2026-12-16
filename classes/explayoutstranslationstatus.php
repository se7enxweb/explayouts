<?php
/**
 * The translation status of block parameters and layouts, computed on read from the stored source hash.
 *
 * A translated field is "missing" when there is no row or an empty value although the main text is not empty,
 * "outdated" when the row is flagged or the main text no longer matches the hash stored with the translation, and
 * "complete" otherwise. A layout's status in a language is the worst status of its translatable fields.
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
class expLayoutsTranslationStatus
{
    const COMPLETE = 'complete';
    const OUTDATED = 'outdated';
    const MISSING = 'missing';

    /** The hash stored with a translation of a main-language value. */
    static function hashOf( ?string $mainValue ): string
    {
        return sha1( (string)$mainValue );
    }

    /** @return string[] worst first */
    private static function ranking(): array
    {
        return array( self::MISSING, self::OUTDATED, self::COMPLETE );
    }

    /** The worse of two statuses. */
    static function worst( string $a, string $b ): string
    {
        $rank = array_flip( self::ranking() );
        return $rank[$a] <= $rank[$b] ? $a : $b;
    }

    /** @return string|null null when the main text is empty: there is nothing to translate */
    static function fieldStatus( ?string $mainValue, ?expLayoutsBlockParameterTranslation $row ): ?string
    {
        if ( trim( (string)$mainValue ) === '' )
            return null;
        if ( $row === null || (string)$row->attribute( 'value' ) === '' )
            return self::MISSING;
        if ( (int)$row->attribute( 'outdated' ) === 1 || (string)$row->attribute( 'source_hash' ) !== self::hashOf( $mainValue ) )
            return self::OUTDATED;
        return self::COMPLETE;
    }

    /**
     * The status of every translatable field of the blocks of a layout in one status (draft or published) in one
     * language. A layout without translatable text is complete.
     *
     * @return array array( 'status' => string, 'fields' => array of array( block_id, name, status ) for each field
     *         that is not complete )
     */
    static function layoutStatus( expLayoutsLayout $layout, int $status, string $languageCode ): array
    {
        $layoutId = (int)$layout->attribute( 'id' );
        $db = eZDB::instance();
        $blocks = $db->arrayQuery( "SELECT id, definition_identifier FROM explayouts_block WHERE layout_id = $layoutId AND status = " . (int)$status . " ORDER BY id" );
        $rows = expLayoutsBlockParameterTranslation::fetchByLayout( $layoutId, $status, $languageCode );

        $overall = self::COMPLETE;
        $fields = array();
        foreach ( is_array( $blocks ) ? $blocks : array() as $block )
        {
            $blockId = (int)$block['id'];
            $info = expLayoutsBlockHandlerFactory::getBlockInfo( $block['definition_identifier'] );
            if ( !is_array( $info ) || !$info['translatable_parameters'] )
                continue;
            foreach ( $info['translatable_parameters'] as $path )
            {
                $fieldStatus = self::fieldStatus( self::mainValue( $blockId, $path ), $rows[$blockId][$path] ?? null );
                if ( $fieldStatus === null || $fieldStatus === self::COMPLETE )
                    continue;
                $fields[] = array( 'block_id' => $blockId, 'name' => $path, 'status' => $fieldStatus );
                $overall = self::worst( $overall, $fieldStatus );
            }
        }
        return array( 'status' => $overall, 'fields' => $fields );
    }

    /** The main-language value of a translatable path; for "<list>.<field>" the value of the whole list parameter. */
    static function mainValue( int $blockId, string $path ): ?string
    {
        $dot = strpos( $path, '.' );
        $name = $dot === false ? $path : substr( $path, 0, $dot );
        foreach ( expLayoutsBlockParameter::fetchByBlock( $blockId ) as $param )
            if ( $param->attribute( 'name' ) === $name )
                return (string)$param->attribute( 'value' );
        return null;
    }

    /**
     * Confirms that a translation still stands although the main text changed: the stored hash is rewritten to the
     * current main text and the outdated flag is cleared, the translated value is left as it is.
     *
     * @return bool false when there is no non-empty translation to confirm
     */
    static function confirm( int $blockId, string $path, string $languageCode ): bool
    {
        $rows = expLayoutsBlockParameterTranslation::fetchByBlockAndLanguage( $blockId, $languageCode );
        if ( !isset( $rows[$path] ) || (string)$rows[$path]->attribute( 'value' ) === '' )
            return false;
        $row = $rows[$path];
        $row->setAttribute( 'source_hash', self::hashOf( self::mainValue( $blockId, $path ) ) );
        $row->setAttribute( 'outdated', 0 );
        $row->store();
        return true;
    }
}
