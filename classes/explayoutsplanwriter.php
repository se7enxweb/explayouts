<?php
/**
 * Writes a page plan, or the changes to one block, into a layout draft through the services of explayouts_core and
 * the translation rows. It never validates: the caller checks the plan with expLayoutsPlanValidator first and runs
 * the writes in one transaction.
 *
 * A manual collection item names an object: an object with a main node is stored as that node (ez_content), an
 * object without a location yet as a pending item (expLayoutsPlanValidator::PENDING, the object id), which the
 * manual query handler skips. A query collection is stored as the block parameters query_type and the query's
 * parameters, which the content block handlers read.
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
class expLayoutsPlanWriter
{
    const DRAFT = 1;

    /**
     * Creates the layout draft of a valid plan.
     *
     * @param array $plan a plan expLayoutsPlanValidator::validate() found no problem in
     * @param array $refs map "item:<n>" => object id
     * @throws RuntimeException when a write of the core services fails
     */
    static function create( array $plan, array $refs ): expLayoutsLayout
    {
        $layouts = new expLayoutsCoreLayoutService();
        $blocks = new expLayoutsCoreBlockService();
        $mainLanguage = (string)$plan['main_language'];

        $layout = $layouts->create( self::freeIdentifier( (string)$plan['name'] ), trim( (string)$plan['name'] ), (string)$plan['layout_type'] );
        if ( !$layout instanceof expLayoutsLayout || (int)$layout->attribute( 'status' ) !== self::DRAFT )
            throw new RuntimeException( 'The layout draft could not be created.' );
        $layout->setAttribute( 'main_language_code', $mainLanguage );
        $layout->store();
        $layoutId = (int)$layout->attribute( 'id' );

        $zones = array();
        foreach ( expLayoutsZone::fetchByLayout( $layoutId, self::DRAFT ) as $zone )
            $zones[(string)$zone->attribute( 'identifier' )] = (int)$zone->attribute( 'id' );

        foreach ( $plan['zones'] as $zoneName => $zoneBlocks )
        {
            if ( !isset( $zones[(string)$zoneName] ) )
                throw new RuntimeException( 'The layout draft has no zone "' . $zoneName . '".' );
            foreach ( array_values( $zoneBlocks ) as $position => $data )
            {
                $definition = (string)$data['definition'];
                $viewType = isset( $data['view_type'] ) ? (string)$data['view_type'] : 'default';
                $block = $blocks->create( $zones[(string)$zoneName], $layoutId, $definition, $definition, $viewType );
                if ( !$block instanceof expLayoutsBlock )
                    throw new RuntimeException( 'A block of the layout draft could not be created.' );
                $data['position'] = $position;
                self::writeBlock( $block, $data, $refs, $mainLanguage );
            }
        }
        return $layout;
    }

    /**
     * Writes parameters, position, collection and translations of one block of a draft; keys not in $data stay.
     * Translations are written after the parameters, so their source hash is the one of the new main text.
     *
     * @param array $data parameters, position, collection, translations (as in a plan block)
     * @param array $refs map "item:<n>" => object id
     * @param string $mainLanguage translations in this language are not stored: the parameters hold it
     * @throws RuntimeException for a block that is not a draft, or a write the core services refuse
     */
    static function writeBlock( expLayoutsBlock $block, array $data, array $refs, $mainLanguage ): void
    {
        if ( (int)$block->attribute( 'status' ) !== self::DRAFT )
            throw new RuntimeException( 'Only a block of a draft is written.' );
        $blockId = (int)$block->attribute( 'id' );
        $blocks = new expLayoutsCoreBlockService();

        if ( !empty( $data['parameters'] ) )
            self::check( $blocks->setParameters( $blockId, self::strings( $data['parameters'] ) ), "The parameters of the block $blockId could not be written." );

        if ( isset( $data['position'] ) )
            self::check( $blocks->update( $blockId, array( 'position' => (int)$data['position'] ) ), "The position of the block $blockId could not be written." );

        if ( isset( $data['collection'] ) && is_array( $data['collection'] ) )
            self::writeCollection( $blockId, $data['collection'], $refs );

        if ( !empty( $data['translations'] ) )
            self::writeTranslations( $block, $data['translations'], (string)$mainLanguage );
    }

    /** An identifier from the name that neither a draft nor a published layout has. */
    private static function freeIdentifier( string $name ): string
    {
        $base = class_exists( 'eZCharTransform' ) ? (string)eZCharTransform::instance()->transformByGroup( $name, 'identifier' ) : '';
        $base = trim( substr( preg_replace( '/[^a-z0-9_]+/', '_', strtolower( $base ) ), 0, 200 ), '_' );
        if ( $base === '' )
            $base = 'layout';
        $identifier = $base;
        for ( $counter = 2; expLayoutsLayout::fetchByIdentifier( $identifier, 1 ) || expLayoutsLayout::fetchByIdentifier( $identifier, 2 ); $counter++ )
            $identifier = $base . '_' . $counter;
        return $identifier;
    }

    private static function writeCollection( int $blockId, array $collection, array $refs ): void
    {
        $blocks = new expLayoutsCoreBlockService();
        if ( $collection['type'] === 'manual' )
        {
            $items = array();
            foreach ( array_values( isset( $collection['items'] ) ? $collection['items'] : array() ) as $position => $item )
                $items[] = self::item( $item['object'], $refs ) + array( 'position' => $position, 'item_type' => 'manual' );

            $row = $blocks->setCollection( $blockId, 'manual' );
            if ( !$row instanceof expLayoutsCollection )
                throw new RuntimeException( 'The collection of a block could not be created.' );
            if ( $row->attribute( 'collection_type' ) !== 'manual' )
                self::check( ( new expLayoutsCoreCollectionService() )->update( (int)$row->attribute( 'id' ), array( 'collection_type' => 'manual' ) ),
                    "The collection of the block $blockId could not be written." );
            self::check( ( new expLayoutsCoreCollectionService() )->setItems( (int)$row->attribute( 'id' ), $items ),
                "The collection items of the block $blockId could not be written." );

            // a query type left from before would win over the manual items
            $parameters = expLayoutsBlockParameter::fetchByBlock( $blockId );
            foreach ( is_array( $parameters ) ? $parameters : array() as $parameter )
                if ( $parameter->attribute( 'name' ) === 'query_type' )
                    self::check( $blocks->setParameters( $blockId, array( 'query_type' => '' ) ), "The query of the block $blockId could not be cleared." );
            return;
        }

        $query = $collection['query'];
        $parameters = isset( $query['parameters'] ) && is_array( $query['parameters'] ) ? self::strings( $query['parameters'] ) : array();
        self::check( $blocks->setParameters( $blockId, array( 'query_type' => (string)$query['type'] ) + $parameters ),
            "The query of the block $blockId could not be written." );
    }

    /** @throws RuntimeException when a core service answered false, so the caller's transaction rolls back */
    private static function check( $result, string $message ): void
    {
        if ( $result === false )
            throw new RuntimeException( $message );
    }

    /** @return array value_id and value_type of the collection item of an object id or "item:<n>" reference */
    private static function item( $object, array $refs ): array
    {
        $objectId = is_string( $object ) && isset( $refs[$object] ) ? (int)$refs[$object] : (int)$object;
        $contentObject = eZContentObject::fetch( $objectId );
        if ( !$contentObject instanceof eZContentObject )
            throw new RuntimeException( "The object $objectId does not exist." );
        $mainNodeId = (int)$contentObject->attribute( 'main_node_id' );
        if ( $mainNodeId > 0 )
            return array( 'value_id' => $mainNodeId, 'value_type' => 'ez_content' );
        return array( 'value_id' => $objectId, 'value_type' => expLayoutsPlanValidator::PENDING );
    }

    /**
     * A plain translation is stored under its parameter name. A list parameter ("items") takes either a map of field
     * to list of values or a list of item maps; each translatable field is stored as "items.<field>", a JSON list.
     */
    private static function writeTranslations( expLayoutsBlock $block, array $translations, string $mainLanguage ): void
    {
        $blockId = (int)$block->attribute( 'id' );
        $info = expLayoutsBlockHandlerFactory::getBlockInfo( (string)$block->attribute( 'definition_identifier' ) );
        $translatable = is_array( $info ) ? $info['translatable_parameters'] : array();

        foreach ( $translations as $language => $values )
        {
            $language = (string)$language;
            if ( $language === $mainLanguage )
                continue;
            foreach ( $values as $name => $value )
            {
                $name = (string)$name;
                if ( !is_array( $value ) )
                {
                    self::storeTranslation( $blockId, $name, $language, $value === null ? '' : (string)$value );
                    continue;
                }
                foreach ( $translatable as $path )
                {
                    if ( strpos( $path, $name . '.' ) !== 0 )
                        continue;
                    $field = substr( $path, strlen( $name ) + 1 );
                    $list = self::listField( $value, $field );
                    if ( $list !== null )
                        self::storeTranslation( $blockId, $path, $language, json_encode( $list, JSON_UNESCAPED_UNICODE ) );
                }
            }
        }
    }

    /** @return array|null the values of one field of a list translation, null when the translation has none */
    private static function listField( array $value, string $field ): ?array
    {
        if ( isset( $value[$field] ) && is_array( $value[$field] ) )
            return array_values( array_map( 'strval', array_filter( $value[$field], 'is_scalar' ) ) );
        if ( $value !== array_values( $value ) )
            return null;
        $list = array();
        $found = false;
        foreach ( $value as $item )
        {
            $text = is_array( $item ) && isset( $item[$field] ) && is_scalar( $item[$field] ) ? (string)$item[$field] : '';
            $found = $found || $text !== '';
            $list[] = $text;
        }
        return $found ? $list : null;
    }

    private static function storeTranslation( int $blockId, string $path, string $language, string $value ): void
    {
        expLayoutsBlockParameterTranslation::set( $blockId, $path, $language, $value,
            expLayoutsTranslationStatus::hashOf( expLayoutsTranslationStatus::mainValue( $blockId, $path ) ) );
    }

    /** @return array name => string; booleans as 1 and 0 */
    private static function strings( array $values ): array
    {
        $out = array();
        foreach ( $values as $name => $value )
            $out[(string)$name] = is_bool( $value ) ? ( $value ? '1' : '0' ) : ( $value === null ? '' : (string)$value );
        return $out;
    }
}
