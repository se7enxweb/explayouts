<?php
/**
 * What the layout transfer formats share for translations: reading the translations of a block into the form the
 * files carry, checking that form, and writing it back.
 *
 * A file carries "main_language" on a layout and "translations" on a block:
 *
 *   { "<language>": { "<name>": { "value": "...", "source_hash": "...", "outdated": false } } }
 *
 * A file without them (written by an older version) imports as before: the layout gets the site's main language and
 * the blocks have no translations. A language the site does not have is stored all the same and handed back to the
 * caller, which names it in its import report.
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
class expLayoutsTranslationTransfer
{
    /** The pattern of a language code in a file (the one of expLayoutsBlockParameterTranslation::isValidLanguageCode()). */
    const LANGUAGE_PATTERN = '/^[A-Za-z0-9@_-]{1,20}$/D';

    /**
     * The translations of a block as a file carries them; an empty list when it has none.
     *
     * @return array language => name => array( value, source_hash, outdated )
     */
    static function exportBlock( int $blockId ): array
    {
        $result = array();
        foreach ( expLayoutsBlockParameterTranslation::fetchByBlock( $blockId ) as $row )
        {
            $result[(string)$row->attribute( 'language_code' )][(string)$row->attribute( 'name' )] = array(
                'value' => (string)$row->attribute( 'value' ),
                'source_hash' => (string)$row->attribute( 'source_hash' ),
                'outdated' => (int)$row->attribute( 'outdated' ) !== 0,
            );
        }
        return $result;
    }

    /** The problem with the main language of a layout in a file, or '' when there is none. */
    static function mainLanguageProblem( $data ): string
    {
        if ( !is_array( $data ) || !array_key_exists( 'main_language', $data ) || $data['main_language'] === null )
            return '';
        if ( !is_string( $data['main_language'] ) || preg_match( self::LANGUAGE_PATTERN, $data['main_language'] ) !== 1 )
            return 'Invalid field: main_language';
        return '';
    }

    /** The problem with the translations of a block in a file, or '' when there is none. */
    static function translationsProblem( $translations ): string
    {
        if ( $translations === null )
            return '';
        $problem = 'Invalid block field: translations';
        if ( !is_array( $translations ) )
            return $problem;
        foreach ( $translations as $language => $fields )
        {
            if ( preg_match( self::LANGUAGE_PATTERN, (string)$language ) !== 1 || !is_array( $fields ) )
                return $problem;
            foreach ( $fields as $name => $entry )
            {
                if ( ( !is_string( $name ) && !is_int( $name ) ) || (string)$name === '' || !is_array( $entry ) )
                    return $problem;
                // the columns are 255 and 40 bytes wide
                if ( strlen( (string)$name ) > 255 || ( isset( $entry['source_hash'] ) && strlen( (string)$entry['source_hash'] ) > 40 ) )
                    return $problem;
                foreach ( array( 'value', 'source_hash' ) as $key )
                    if ( isset( $entry[$key] ) && !is_scalar( $entry[$key] ) )
                        return $problem;
            }
        }
        return '';
    }

    /**
     * Sets the main language the file names on the layout (the caller stores it). A file that names none leaves the
     * layout as it is: a new layout has the site's main language already.
     */
    static function applyMainLanguage( expLayoutsLayout $layout, $data, array &$unknownLanguages ): void
    {
        if ( self::mainLanguageProblem( $data ) !== '' || !isset( $data['main_language'] ) )
            return;
        $layout->setAttribute( 'main_language_code', $data['main_language'] );
        self::noteLanguage( $data['main_language'], $unknownLanguages );
    }

    /**
     * Writes the translations of a file to a block, status and hash as the file has them.
     *
     * @param mixed $translations the "translations" of the file's block
     * @param string[] &$unknownLanguages gets each language the site does not have
     * @return int rows written
     */
    static function importBlock( int $blockId, $translations, array &$unknownLanguages ): int
    {
        if ( self::translationsProblem( $translations ) !== '' || !$translations )
            return 0;
        $written = 0;
        foreach ( $translations as $language => $fields )
        {
            $language = (string)$language;
            foreach ( $fields as $name => $entry )
            {
                $value = isset( $entry['value'] ) ? (string)$entry['value'] : '';
                $hash = isset( $entry['source_hash'] ) ? (string)$entry['source_hash'] : '';
                $row = expLayoutsBlockParameterTranslation::set( $blockId, (string)$name, $language, $value, $hash );
                if ( !empty( $entry['outdated'] ) )
                {
                    $row->setAttribute( 'outdated', 1 );
                    $row->store();
                }
                $written++;
            }
            self::noteLanguage( $language, $unknownLanguages );
        }
        return $written;
    }

    /** Adds the language to the list when the site has no content language of that code. */
    static function noteLanguage( string $languageCode, array &$unknownLanguages ): void
    {
        if ( !in_array( $languageCode, $unknownLanguages, true ) && !eZContentLanguage::fetchByLocale( $languageCode ) )
        {
            $unknownLanguages[] = $languageCode;
            sort( $unknownLanguages );
        }
    }
}
