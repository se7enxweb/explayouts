<?php
/**
 * Changes the main language of a layout by swapping values: the main text of every translatable parameter becomes the
 * translation in the old main language and the translation in the new language becomes the main text.
 *
 * The change is refused, and nothing is written, while a translatable field that has main text lacks a translation in
 * the new language. A translation that is outdated does not block: its value is taken over as it is. Only the blocks of
 * the given layout row (its own status) are changed.
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
class expLayoutsMainLanguageChange
{
    /**
     * @return array array( 'changed' => bool, 'missing' => array of array( block_id, name ) for each field without a
     *         translation, 'error' => '' or 'unknown_language' or 'incomplete' )
     */
    static function change( expLayoutsLayout $layout, string $languageCode ): array
    {
        $result = array( 'changed' => false, 'missing' => array(), 'error' => '' );
        $old = $layout->mainLanguageCode();
        if ( $languageCode === $old )
            return $result;
        if ( !expLayoutsBlockParameterTranslation::isValidLanguageCode( $languageCode ) || !eZContentLanguage::fetchByLocale( $languageCode ) )
        {
            $result['error'] = 'unknown_language';
            return $result;
        }

        $steps = array();
        foreach ( self::blocks( $layout ) as $block )
        {
            $blockId = (int)$block['id'];
            $info = expLayoutsBlockHandlerFactory::getBlockInfo( $block['definition_identifier'] );
            if ( !is_array( $info ) || !$info['translatable_parameters'] )
                continue;
            $rows = expLayoutsBlockParameterTranslation::fetchByBlockAndLanguage( $blockId, $languageCode );
            foreach ( self::groupByParameter( $info['translatable_parameters'] ) as $name => $paths )
            {
                $step = self::plan( $blockId, $name, $paths, $rows, $result['missing'] );
                if ( $step !== null )
                    $steps[] = $step;
            }
        }
        if ( $result['missing'] )
        {
            $result['error'] = 'incomplete';
            return $result;
        }

        $db = eZDB::instance();
        $db->begin();
        try
        {
            foreach ( $steps as $step )
                self::apply( $step, $old, $languageCode );
            $layout->setAttribute( 'main_language_code', $languageCode );
            $layout->store();
            $db->commit();
        }
        catch ( Throwable $e )
        {
            $db->rollback();
            throw $e;
        }
        $result['changed'] = true;
        return $result;
    }

    private static function blocks( expLayoutsLayout $layout ): array
    {
        $blocks = eZDB::instance()->arrayQuery( 'SELECT id, definition_identifier FROM explayouts_block WHERE layout_id = '
            . (int)$layout->attribute( 'id' ) . ' AND status = ' . (int)$layout->attribute( 'status' ) . ' ORDER BY id' );
        return is_array( $blocks ) ? $blocks : array();
    }

    /** @return array parameter name => list of translatable paths of it ("name" or "name.field") */
    private static function groupByParameter( array $paths ): array
    {
        $groups = array();
        foreach ( $paths as $path )
        {
            $dot = strpos( $path, '.' );
            $groups[$dot === false ? $path : substr( $path, 0, $dot )][] = $path;
        }
        return $groups;
    }

    /**
     * What to write for one parameter of one block, or null when there is nothing to swap. Fields that need a
     * translation and have none are added to $missing.
     */
    private static function plan( int $blockId, string $name, array $paths, array $rows, array &$missing ): ?array
    {
        $main = (string)expLayoutsTranslationStatus::mainValue( $blockId, $name );
        $hasMain = trim( $main ) !== '';
        $isList = $paths !== array( $name );
        if ( $isList && !$hasMain )
            return null;

        $newMain = $main;
        $oldRows = array();
        $removePaths = array();
        $listValues = array();
        foreach ( $paths as $path )
        {
            $value = isset( $rows[$path] ) ? (string)$rows[$path]->attribute( 'value' ) : '';
            if ( $isList )
            {
                $field = substr( $path, strlen( $name ) + 1 );
                if ( $hasMain && !self::listHasPart( $main, $field ) )
                    continue;
                $decoded = json_decode( $value, true );
                if ( $hasMain && !is_array( $decoded ) )
                {
                    $missing[] = array( 'block_id' => $blockId, 'name' => $path );
                    continue;
                }
                $listValues[$field] = is_array( $decoded ) ? array_values( $decoded ) : array();
                $removePaths[] = $path;
            }
            else
            {
                if ( $hasMain && $value === '' )
                {
                    $missing[] = array( 'block_id' => $blockId, 'name' => $path );
                    continue;
                }
                $removePaths[] = $path;
                $oldRows[$path] = $main;
                $newMain = $value;
            }
        }
        if ( !$hasMain && !$removePaths )
            return null;
        if ( $isList && $listValues )
        {
            list( $newMain, $oldValues ) = self::swapList( $main, $listValues );
            foreach ( $oldValues as $field => $values )
                $oldRows[$name . '.' . $field] = json_encode( $values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
        }
        return array( 'block_id' => $blockId, 'name' => $name, 'main' => $newMain, 'old_rows' => $oldRows, 'remove' => $removePaths );
    }

    private static function apply( array $step, string $oldLanguage, string $newLanguage ): void
    {
        $blockId = $step['block_id'];
        $hash = expLayoutsTranslationStatus::hashOf( $step['main'] );
        expLayoutsBlockParameter::set( $blockId, $step['name'], $step['main'] );
        foreach ( $step['old_rows'] as $path => $value )
        {
            if ( trim( (string)$value ) === '' )
                continue;
            expLayoutsBlockParameterTranslation::set( $blockId, $path, $oldLanguage, $value, $hash );
        }
        foreach ( $step['remove'] as $path )
        {
            $row = expLayoutsBlockParameterTranslation::fetchByBlockAndLanguage( $blockId, $newLanguage )[$path] ?? null;
            if ( $row )
                $row->remove();
        }
    }

    /**
     * The list with the translated parts put in and the parts that were replaced. The translation of a sub-field is a
     * list of the values of the non-empty lines; an empty entry keeps the old text.
     *
     * @return array array( new list text, field => list of the old parts per non-empty line )
     */
    private static function swapList( string $raw, array $fields ): array
    {
        $lines = preg_split( '/(\r\n|\r|\n)/', $raw, -1, PREG_SPLIT_DELIM_CAPTURE );
        $oldValues = array();
        $index = 0;
        foreach ( $lines as $i => $line )
        {
            if ( $i % 2 === 1 || trim( $line ) === '' )
                continue;
            $parts = explode( '|', $line, 2 );
            foreach ( $fields as $field => $values )
            {
                $part = $field === 'title' ? 0 : 1;
                $oldValues[$field][$index] = $parts[$part] ?? '';
                if ( !isset( $values[$index] ) || !is_string( $values[$index] ) || trim( $values[$index] ) === '' )
                    continue;
                if ( $part === 1 && count( $parts ) === 1 )
                    $parts[1] = '';
                $parts[$part] = $values[$index];
            }
            $lines[$i] = implode( '|', $parts );
            $index++;
        }
        return array( implode( '', $lines ), $oldValues );
    }

    /** Whether a non-empty line of a "Title|Text" list has the given sub-field ("title" is always there). */
    private static function listHasPart( string $raw, string $field ): bool
    {
        foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line )
        {
            if ( trim( $line ) === '' )
                continue;
            if ( $field === 'title' )
                return true;
            $parts = explode( '|', $line, 2 );
            if ( isset( $parts[1] ) && trim( $parts[1] ) !== '' )
                return true;
        }
        return false;
    }
}
