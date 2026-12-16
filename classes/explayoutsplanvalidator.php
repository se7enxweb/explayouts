<?php
/**
 * Checks a page plan, or one block of it, against what the site has: block definitions, view types, zones,
 * parameters, translatable parameters, languages, objects the caller may read, query types.
 *
 * A plan is a versioned array: plan (1), name, layout_type, main_language and zones, a map of zone name to a list of
 * blocks. A block has a definition, and optionally view_type, parameters (name => scalar), translations
 * (language => name => value) and collection: array( 'type' => 'manual', 'items' => array( array( 'object' => id
 * or "item:<n>" ) ) ) or array( 'type' => 'query', 'query' => array( 'type' => ..., 'parameters' => array() ) ).
 * An "item:<n>" is resolved through the refs map (reference => object id) the caller passes in.
 *
 * Every problem found is returned, never only the first: array( array( 'path' => 'zones.main.2.definition',
 * 'message' => '...' ), ... ). An empty list means the plan is valid. Nothing is written.
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
class expLayoutsPlanValidator
{
    const VERSION = 1;

    /** value_type of a collection item whose object has no location yet. */
    const PENDING = 'ez_object_pending';

    /** Block or query parameters that name a node: the caller must be able to read it. */
    const QUERY_NODE_PARAMETERS = array( 'parent_node_id', 'node_id', 'parent_location_id', 'location_id' );

    /** Block or query parameters that name a content object: the caller must be able to read it. */
    const QUERY_OBJECT_PARAMETERS = array( 'topic_content_id' );

    /**
     * Parameters the query handlers of the package read in fetch() without declaring them in getParameters(), by
     * handler class (lower case). A handler not listed here takes the names of its getParameters() only.
     */
    const HANDLER_PARAMETERS = array(
        'explayoutschildrenqueryhandler' => array( 'parent_node_id', 'limit', 'offset', 'sort', 'class_filter', 'class_filter_type' ),
        'explayoutssubtreequeryhandler' => array( 'parent_node_id', 'limit', 'offset', 'sort', 'class_filter', 'class_filter_type' ),
        'explayoutsparentqueryhandler' => array( 'node_id' ),
        'explayoutssiblingsqueryhandler' => array( 'node_id', 'limit', 'offset' ),
        'explayoutslatestqueryhandler' => array( 'parent_node_id', 'limit', 'offset', 'class_filter' ),
        'explayoutsrandomqueryhandler' => array( 'parent_node_id', 'limit' ),
        'explayoutsmanualqueryhandler' => array(),
        'explayoutsexponentialcontentsearchqueryhandler' => array( 'parent_node_id', 'node_id', 'limit', 'offset' ),
        'explayoutscontentbytopicqueryhandler' => array( 'parent_node_id', 'node_id', 'limit', 'offset' ),
    );

    /**
     * @param mixed $plan
     * @param array $refs map "item:<n>" => object id
     * @return array[] problems, each array( 'path' => string, 'message' => string )
     */
    static function validate( $plan, array $refs = array() ): array
    {
        if ( !is_array( $plan ) )
            return array( self::problem( '', 'The plan must be an object.' ) );

        $problems = array();
        if ( !isset( $plan['plan'] ) || $plan['plan'] !== self::VERSION )
            $problems[] = self::problem( 'plan', 'Unsupported plan version, expected ' . self::VERSION . '.' );

        if ( !isset( $plan['name'] ) || !is_string( $plan['name'] ) || trim( $plan['name'] ) === '' )
            $problems[] = self::problem( 'name', 'The plan needs a name.' );

        $languages = self::siteLanguages();
        if ( !isset( $plan['main_language'] ) || !in_array( $plan['main_language'], $languages, true ) )
            $problems[] = self::problem( 'main_language', 'The site does not have this language. Languages: ' . implode( ', ', $languages ) . '.' );

        $zoneNames = null;
        $type = isset( $plan['layout_type'] ) && is_string( $plan['layout_type'] ) ? $plan['layout_type'] : '';
        $types = array();
        foreach ( expLayoutsLayoutType::getAvailableTypes() as $entry )
            $types[] = $entry['identifier'];
        if ( !in_array( $type, $types, true ) )
            $problems[] = self::problem( 'layout_type', 'Unknown layout type "' . $type . '". Layout types: ' . implode( ', ', $types ) . '.' );
        else
            $zoneNames = expLayoutsLayoutType::getZones( $type );

        if ( !isset( $plan['zones'] ) || !is_array( $plan['zones'] ) )
        {
            $problems[] = self::problem( 'zones', 'The plan needs zones, a map of zone name to a list of blocks.' );
            return $problems;
        }

        $count = 0;
        foreach ( $plan['zones'] as $zone => $blocks )
            $count += is_array( $blocks ) ? count( $blocks ) : 0;
        $max = self::maxBlocks();
        if ( $max > 0 && $count > $max )
            $problems[] = self::problem( 'zones', "The plan has $count blocks, at most $max are allowed." );

        foreach ( $plan['zones'] as $zone => $blocks )
        {
            $zonePath = 'zones.' . $zone;
            if ( $zoneNames !== null && !in_array( (string)$zone, $zoneNames, true ) )
                $problems[] = self::problem( $zonePath, 'The layout type "' . $type . '" has no zone "' . $zone . '". Zones: ' . implode( ', ', $zoneNames ) . '.' );
            if ( !is_array( $blocks ) )
            {
                $problems[] = self::problem( $zonePath, 'A zone holds a list of blocks.' );
                continue;
            }
            foreach ( array_values( $blocks ) as $index => $block )
            {
                $blockPath = $zonePath . '.' . $index;
                if ( !is_array( $block ) )
                {
                    $problems[] = self::problem( $blockPath, 'A block is an object.' );
                    continue;
                }
                $definition = isset( $block['definition'] ) && is_string( $block['definition'] ) ? $block['definition'] : '';
                $problems = array_merge( $problems, self::validateBlock( $definition, $block, $blockPath, $refs ) );
            }
        }
        return $problems;
    }

    /**
     * One block: its definition and everything the plan says about it.
     *
     * @param string $definition block definition identifier
     * @param array $block view_type, parameters, translations and collection of the block
     * @param string $path path prefix of the problems, e.g. zones.main.0
     * @param array $refs map "item:<n>" => object id
     * @return array[] problems
     */
    static function validateBlock( $definition, array $block, $path, array $refs ): array
    {
        $definition = (string)$definition;
        $info = in_array( $definition, expLayoutsBlockHandlerFactory::getAvailableBlocks(), true )
            ? expLayoutsBlockHandlerFactory::getBlockInfo( $definition ) : false;
        if ( !$info )
        {
            return array( self::problem( $path . '.definition', 'Unknown block definition "' . $definition . '". Definitions: '
                . implode( ', ', expLayoutsBlockHandlerFactory::getAvailableBlocks() ) . '.' ) );
        }

        $problems = array();
        if ( isset( $block['view_type'] ) && ( !is_string( $block['view_type'] ) || !in_array( $block['view_type'], $info['view_types'], true ) ) )
            $problems[] = self::problem( $path . '.view_type', 'Unknown view type for "' . $definition . '". View types: ' . implode( ', ', $info['view_types'] ) . '.' );

        $handler = expLayoutsBlockHandlerFactory::get( $definition );
        $known = $handler ? array_keys( $handler->getParameters() ) : array();
        if ( isset( $block['parameters'] ) )
        {
            if ( !is_array( $block['parameters'] ) )
                $problems[] = self::problem( $path . '.parameters', 'Parameters are a map of name to value.' );
            else
            {
                foreach ( $block['parameters'] as $name => $value )
                {
                    if ( !in_array( (string)$name, $known, true ) )
                        $problems[] = self::problem( $path . '.parameters.' . $name, 'Unknown parameter "' . $name . '" for "' . $definition . '". Parameters: ' . implode( ', ', $known ) . '.' );
                    elseif ( !is_scalar( $value ) && $value !== null )
                        $problems[] = self::problem( $path . '.parameters.' . $name, 'A parameter value is a string, a number or a boolean.' );
                    elseif ( ( $problem = self::referenceProblem( (string)$name, $value ) ) !== '' )
                        $problems[] = self::problem( $path . '.parameters.' . $name, $problem );
                }
            }
        }

        if ( isset( $block['translations'] ) )
            $problems = array_merge( $problems, self::validateTranslations( $definition, $info, $block['translations'], $path . '.translations' ) );

        if ( isset( $block['collection'] ) )
            $problems = array_merge( $problems, self::validateCollection( $info, $block['collection'], $path . '.collection', $refs ) );

        return $problems;
    }

    /**
     * Everything createDraftFromPlan checks before it writes: the refs map, the plan, and that no block translates
     * into the main language. Nothing is written.
     *
     * @param mixed $plan
     * @param mixed $refs the refs map as given ("item:<n>" => object id)
     * @param array|null $validRefs gets the valid entries of $refs
     * @return array[] problems, in the order the service reports them
     */
    static function checkPlan( $plan, $refs, ?array &$validRefs = null ): array
    {
        $problems = array();
        $validRefs = self::refs( $refs, 'refs', $problems );
        $problems = array_merge( $problems, self::validate( $plan, $validRefs ) );
        if ( is_array( $plan ) && isset( $plan['zones'] ) && is_array( $plan['zones'] ) && isset( $plan['main_language'] ) && is_string( $plan['main_language'] ) )
        {
            foreach ( $plan['zones'] as $zone => $blocks )
                foreach ( is_array( $blocks ) ? array_values( $blocks ) : array() as $index => $block )
                    if ( is_array( $block ) )
                        $problems = array_merge( $problems, self::mainLanguageProblems( $block, $plan['main_language'], 'zones.' . $zone . '.' . $index ) );
        }
        return $problems;
    }

    /**
     * Everything updateDraft checks before it writes, for a layout draft: the keys of the patch, the refs, and each
     * block (a block of this draft, its keys, position, parameters, translations, collection). Nothing is written.
     *
     * @param mixed $patch
     * @param array|null $blocks gets the blocks to write: list of array( expLayoutsBlock, changes )
     * @param array|null $validRefs gets the valid entries of the patch's refs
     * @return array[] problems, in the order the service reports them
     */
    static function checkPatch( expLayoutsLayout $layout, $patch, ?array &$blocks = null, ?array &$validRefs = null ): array
    {
        $id = (int)$layout->attribute( 'id' );
        $problems = array();
        $blocks = array();
        if ( !is_array( $patch ) || !isset( $patch['blocks'] ) || !is_array( $patch['blocks'] ) || !$patch['blocks'] )
            $problems[] = self::problem( 'blocks', 'The patch needs blocks, a map of block id to the changes of that block.' );
        foreach ( is_array( $patch ) ? array_diff( array_keys( $patch ), array( 'blocks', 'refs' ) ) : array() as $key )
            $problems[] = self::problem( (string)$key, 'Unknown key "' . $key . '"; a patch has blocks and refs.' );
        $validRefs = self::refs( is_array( $patch ) && isset( $patch['refs'] ) ? $patch['refs'] : array(), 'refs', $problems );
        $mainLanguage = $layout->mainLanguageCode();

        foreach ( is_array( $patch ) && isset( $patch['blocks'] ) && is_array( $patch['blocks'] ) ? $patch['blocks'] : array() as $blockId => $data )
        {
            $path = 'blocks.' . $blockId;
            $block = ctype_digit( (string)$blockId ) ? expLayoutsBlock::fetch( (int)$blockId ) : null;
            if ( !$block instanceof expLayoutsBlock || (int)$block->attribute( 'layout_id' ) !== $id
                 || (int)$block->attribute( 'status' ) !== expLayoutsPlanWriter::DRAFT )
            {
                $problems[] = self::problem( $path, "No block $blockId in the layout draft $id." );
                continue;
            }
            if ( !is_array( $data ) || !$data )
            {
                $problems[] = self::problem( $path, 'The changes of a block are an object with parameters, translations, position or collection.' );
                continue;
            }
            foreach ( array_diff( array_keys( $data ), array( 'parameters', 'translations', 'position', 'collection' ) ) as $key )
                $problems[] = self::problem( $path . '.' . $key, 'Unknown key "' . $key . '"; a block takes parameters, translations, position and collection.' );
            if ( isset( $data['position'] ) && ( !is_int( $data['position'] ) || $data['position'] < 0 ) )
                $problems[] = self::problem( $path . '.position', 'The position is an integer, 0 or more.' );
            $check = array_intersect_key( $data, array( 'parameters' => true, 'translations' => true, 'collection' => true ) );
            $problems = array_merge( $problems,
                self::validateBlock( (string)$block->attribute( 'definition_identifier' ), $check, $path, $validRefs ),
                self::mainLanguageProblems( $check, $mainLanguage, $path ) );
            $blocks[] = array( $block, $data );
        }
        return $problems;
    }

    /**
     * @param array $problems gets a problem for refs that are not a map and for each entry that is not valid
     * @return array the valid entries, "item:<n>" => object id
     */
    static function refs( $refs, string $what, array &$problems ): array
    {
        if ( $refs === null || $refs === array() )
            return array();
        if ( !is_array( $refs ) )
        {
            $problems[] = self::problem( $what, "$what is a map of \"item:<n>\" to an object id." );
            return array();
        }
        $valid = array();
        foreach ( $refs as $key => $value )
        {
            if ( !preg_match( '/^item:[1-9]\d*$/', (string)$key ) || !( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ) )
                $problems[] = self::problem( $what . '.' . $key, "$what is a map of \"item:<n>\" to an object id." );
            else
                $valid[$key] = $value;
        }
        return $valid;
    }

    /** @return array[] a problem when the block translates into the main language: the parameters hold the main language */
    static function mainLanguageProblems( array $block, string $mainLanguage, string $path ): array
    {
        if ( $mainLanguage === '' || !isset( $block['translations'][$mainLanguage] ) )
            return array();
        return array( self::problem( $path . '.translations.' . $mainLanguage,
            "$mainLanguage is the main language of the layout: its text goes into the parameters." ) );
    }

    /** @return string[] locales of the languages of the site */
    static function siteLanguages(): array
    {
        return array_values( eZContentLanguage::fetchLocaleList() );
    }

    /**
     * The parameter names a query type reads: those its handler reads in fetch() and those of its getParameters().
     * query_type is never one of them, it is the query type itself.
     *
     * @return string[]
     */
    static function queryParameterNames( string $queryType ): array
    {
        $ini = eZINI::instance( 'explayouts.ini' );
        $section = 'QueryType_' . $queryType;
        $class = $ini->hasVariable( $section, 'Handler' ) ? (string)$ini->variable( $section, 'Handler' ) : '';
        $names = isset( self::HANDLER_PARAMETERS[strtolower( $class )] ) ? self::HANDLER_PARAMETERS[strtolower( $class )] : array();
        if ( $class !== '' && class_exists( $class ) && method_exists( $class, 'getParameters' ) )
        {
            $declared = ( new ReflectionMethod( $class, 'getParameters' ) )->isStatic() ? $class::getParameters() : ( new $class() )->getParameters();
            if ( is_array( $declared ) )
                $names = array_merge( $names, array_map( 'strval', array_keys( $declared ) ) );
        }
        return array_values( array_diff( array_unique( $names ), array( 'query_type' ) ) );
    }

    private static function validateTranslations( string $definition, array $info, $translations, string $path ): array
    {
        if ( !is_array( $translations ) )
            return array( self::problem( $path, 'Translations are a map of language to a map of parameter name to value.' ) );

        $problems = array();
        $languages = self::siteLanguages();
        $translatable = $info['translatable_parameters'];
        $listParents = array();
        foreach ( $translatable as $entry )
        {
            if ( ( $dot = strpos( $entry, '.' ) ) !== false )
                $listParents[substr( $entry, 0, $dot )] = true;
        }

        foreach ( $translations as $language => $values )
        {
            $languagePath = $path . '.' . $language;
            if ( !in_array( (string)$language, $languages, true ) )
            {
                $problems[] = self::problem( $languagePath, 'The site does not have the language "' . $language . '". Languages: ' . implode( ', ', $languages ) . '.' );
                continue;
            }
            if ( !is_array( $values ) )
            {
                $problems[] = self::problem( $languagePath, 'A translation is a map of parameter name to value.' );
                continue;
            }
            foreach ( $values as $name => $value )
            {
                $namePath = $languagePath . '.' . $name;
                if ( isset( $listParents[$name] ) )
                {
                    if ( !is_array( $value ) )
                        $problems[] = self::problem( $namePath, 'The parameter "' . $name . '" takes a list.' );
                }
                elseif ( !in_array( (string)$name, $translatable, true ) )
                    $problems[] = self::problem( $namePath, '"' . $name . '" cannot be translated in "' . $definition . '". Translatable: ' . ( $translatable ? implode( ', ', $translatable ) : 'none' ) . '.' );
                elseif ( !is_scalar( $value ) && $value !== null )
                    $problems[] = self::problem( $namePath, 'A translation is a string.' );
            }
        }
        return $problems;
    }

    private static function validateCollection( array $info, $collection, string $path, array $refs ): array
    {
        if ( !is_array( $collection ) )
            return array( self::problem( $path, 'A collection is an object with a type.' ) );
        if ( !$info['has_collection'] )
            return array( self::problem( $path, 'The block "' . $info['identifier'] . '" has no collection.' ) );

        $type = isset( $collection['type'] ) ? $collection['type'] : '';
        if ( $type === 'manual' )
        {
            $items = isset( $collection['items'] ) ? $collection['items'] : array();
            if ( !is_array( $items ) )
                return array( self::problem( $path . '.items', 'Items are a list.' ) );
            $problems = array();
            foreach ( array_values( $items ) as $index => $item )
            {
                $itemPath = $path . '.items.' . $index . '.object';
                $problem = is_array( $item ) && isset( $item['object'] ) ? self::objectProblem( $item['object'], $refs ) : 'An item names an object.';
                if ( $problem !== '' )
                    $problems[] = self::problem( $itemPath, $problem );
            }
            return $problems;
        }

        if ( $type === 'query' )
        {
            $query = isset( $collection['query'] ) && is_array( $collection['query'] ) ? $collection['query'] : array();
            $queryType = isset( $query['type'] ) && is_string( $query['type'] ) ? $query['type'] : '';
            $available = (array)eZINI::instance( 'explayouts.ini' )->variable( 'QuerySettings', 'AvailableQueries' );
            $problems = array();
            $names = null;
            if ( !in_array( $queryType, $available, true ) )
                $problems[] = self::problem( $path . '.query.type', 'Unknown query type "' . $queryType . '". Query types: ' . implode( ', ', $available ) . '.' );
            else
                $names = self::queryParameterNames( $queryType );
            if ( isset( $query['parameters'] ) )
            {
                if ( !is_array( $query['parameters'] ) )
                    $problems[] = self::problem( $path . '.query.parameters', 'Query parameters are a map of name to value.' );
                else
                {
                    foreach ( $query['parameters'] as $name => $value )
                    {
                        $name = (string)$name;
                        $namePath = $path . '.query.parameters.' . $name;
                        // the query parameters are stored as block parameters: a name the handler does not read would
                        // overwrite a parameter of the block
                        if ( $name === 'query_type' )
                            $problems[] = self::problem( $namePath, 'The query type is given as query.type, not as a parameter.' );
                        elseif ( $names !== null && !in_array( $name, $names, true ) )
                            $problems[] = self::problem( $namePath, 'The query type "' . $queryType . '" has no parameter "' . $name . '". Parameters: ' . ( $names ? implode( ', ', $names ) : 'none' ) . '.' );
                        elseif ( !is_scalar( $value ) && $value !== null )
                            $problems[] = self::problem( $namePath, 'A query parameter value is a string, a number or a boolean.' );
                        elseif ( ( $problem = self::referenceProblem( $name, $value ) ) !== '' )
                            $problems[] = self::problem( $namePath, $problem );
                    }
                }
            }
            return $problems;
        }

        return array( self::problem( $path . '.type', 'The collection type is "manual" or "query".' ) );
    }

    /** @return string the problem, empty when the caller may read the object */
    private static function objectProblem( $object, array $refs ): string
    {
        $id = $object;
        if ( is_string( $object ) && preg_match( '/^item:[1-9]\d*$/', $object ) )
        {
            if ( !isset( $refs[$object] ) )
                return 'The reference "' . $object . '" is not resolved to an object.';
            $id = $refs[$object];
        }
        elseif ( is_string( $object ) && strncmp( $object, 'item:', 5 ) === 0 )
            return 'Not a valid reference: "' . $object . '".';

        if ( ( !is_int( $id ) && !( is_string( $id ) && ctype_digit( $id ) ) ) || (int)$id < 1 )
            return 'An object is an object id or an "item:<n>" reference.';

        $contentObject = eZContentObject::fetch( (int)$id );
        if ( !$contentObject instanceof eZContentObject )
            return 'The object ' . (int)$id . ' does not exist.';
        if ( !$contentObject->canRead() )
            return 'The object ' . (int)$id . ' cannot be read by the current user.';
        return '';
    }

    /** @return string the problem with the node or object a block or query parameter names, empty when it names none or the caller may read it */
    private static function referenceProblem( string $name, $value ): string
    {
        if ( in_array( $name, self::QUERY_NODE_PARAMETERS, true ) )
            return self::nodeProblem( $value );
        if ( in_array( $name, self::QUERY_OBJECT_PARAMETERS, true ) && $value !== null && $value !== '' && $value !== 0 && $value !== '0' )
            return self::objectProblem( $value, array() );
        return '';
    }

    /** @return string the problem with a node a block or query starts from, empty when there is none or the caller may read it */
    private static function nodeProblem( $value ): string
    {
        if ( $value === null || $value === '' || $value === 0 || $value === '0' )
            return '';
        if ( ( !is_int( $value ) && !( is_string( $value ) && ctype_digit( $value ) ) ) || (int)$value < 1 )
            return 'A node is a node id.';
        $node = eZContentObjectTreeNode::fetch( (int)$value );
        if ( !$node instanceof eZContentObjectTreeNode )
            return 'The node ' . (int)$value . ' does not exist.';
        if ( !$node->canRead() )
            return 'The node ' . (int)$value . ' cannot be read by the current user.';
        return '';
    }

    private static function maxBlocks(): int
    {
        $ini = eZINI::instance( 'explayouts.ini' );
        return $ini->hasVariable( 'ServiceSettings', 'MaxBlocksPerPlan' ) ? (int)$ini->variable( 'ServiceSettings', 'MaxBlocksPerPlan' ) : 0;
    }

    private static function problem( string $path, string $message ): array
    {
        return array( 'path' => $path, 'message' => $message );
    }
}
