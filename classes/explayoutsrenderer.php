<?php
class expLayoutsRenderer
{
    /** The layouts prepareLayout() prepared in this request, id => prepared, for the debug bar's panel (prepared()) */
    private static $prepared = array();

    /** The request $prepared belongs to ($_SERVER['REQUEST_TIME_FLOAT']), null before the first one */
    private static $preparedRequest = null;

    /**
     * Forgets the layouts an earlier request prepared: a persistent worker (Exponential Velocity with
     * ForkPerRequest=disabled) keeps class statics from one request to the next. See
     * expLayoutsResolver::forgetEarlierRequests().
     */
    static function forgetEarlierRequests()
    {
        $request = isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (string)$_SERVER['REQUEST_TIME_FLOAT'] : null;
        if ( $request === self::$preparedRequest )
            return;
        if ( self::$preparedRequest !== null )
            self::$prepared = array();
        self::$preparedRequest = $request;
    }

    /**
     * The layout $layoutId as prepareLayout() prepared it in this request, or null when it was not prepared. Read by
     * expLayoutsDebugBarPanel, nothing else depends on it.
     *
     * @param int $layoutId
     * @return array|null
     */
    static function prepared( $layoutId )
    {
        self::forgetEarlierRequests();
        return isset( self::$prepared[(int)$layoutId] ) ? self::$prepared[(int)$layoutId] : null;
    }

    /**
     * Translation rows read while prepareLayout() runs, "layoutId:status" => array( main language, language,
     * rows ), so that every layout costs one query; null outside prepareLayout(), where each block reads its own.
     */
    private static $translationCache = null;

    /** The language prepareLayout() was asked to show, null for the current locale; only set while it runs */
    private static $languageOverride = null;

    /**
     * The layout with its zones and blocks, ready for design:explayouts/layout.tpl.
     *
     * With $withValues false the blocks carry their parameters but no values: the block handlers (collection
     * queries, node loads, link lookups) do not run, and 'values' is an empty array. That is what a page needs
     * to decide whether it has a layout and to build the key of the cache-block that holds the rendered layout;
     * the values are only needed when that cache-block is generated. A layout prepared without values is kept
     * for the debug bar only when no full one was prepared in this request.
     *
     * @param expLayoutsLayout $layout
     * @param int $status
     * @param bool $withValues
     * @param string|null $languageCode shown instead of the current locale in the translation overlay
     * @return array|false
     */
    static function prepareLayout( $layout, $status = 2, $withValues = true, $languageCode = null )
    {
        if ( !$layout instanceof expLayoutsLayout || expLayoutsSchemaUpgrade::isPending() )
            return false;

        $outerCache = self::$translationCache;
        $outerLanguage = self::$languageOverride;
        self::$translationCache = array();
        self::$languageOverride = ( $languageCode !== null && $languageCode !== '' ) ? (string)$languageCode : null;
        try
        {
            $zones = expLayoutsZone::fetchByLayout( $layout->attribute( 'id' ), $status );
            $preparedZones = array();
            foreach ( $zones as $zone )
            {
                $preparedZones[] = self::prepareZone( $zone, $status, $withValues );
            }
        }
        finally
        {
            self::$translationCache = $outerCache;
            self::$languageOverride = $outerLanguage;
        }
        $blockCount = 0;

        foreach ( $preparedZones as $preparedZone )
        {
            $blockCount += count( $preparedZone['blocks'] );
        }

        $prepared = array(
            'id' => $layout->attribute( 'id' ),
            'identifier' => $layout->attribute( 'identifier' ),
            'name' => $layout->attribute( 'name' ),
            'layout_type' => $layout->attribute( 'layout_type' ),
            'zones' => $preparedZones,
            'block_count' => $blockCount,
        );
        self::forgetEarlierRequests();
        if ( $withValues || !isset( self::$prepared[(int)$prepared['id']] ) )
            self::$prepared[(int)$prepared['id']] = $prepared;
        return $prepared;
    }

    /**
     * What a layout is made of, without what it shows: the same id, identifier,
     * name, layout_type, zones and block_count as prepareLayout(), where each
     * zone carries its identifier, link and block_count only. One query for the
     * zones and one count per zone, instead of every block with its parameters,
     * collections and items, so a page that only names the layout (the Layouts
     * tab of the admin node view) does not load what a visitor sees.
     */
    static function summarizeLayout( $layout, $status = 2 )
    {
        if ( !$layout instanceof expLayoutsLayout )
            return false;

        $zones = array();
        $blockCount = 0;
        foreach ( expLayoutsZone::fetchByLayout( $layout->attribute( 'id' ), $status ) as $zone )
        {
            $sourceZone = expLayoutsZone::resolveSource( $zone );
            $blockStatus = $sourceZone === $zone ? $status : (int)$sourceZone->attribute( 'status' );
            $conditions = array( 'zone_id' => (int)$sourceZone->attribute( 'id' ) );
            if ( $blockStatus !== null )
                $conditions['status'] = $blockStatus;
            $count = (int)eZPersistentObject::count( expLayoutsBlock::definition(), $conditions );
            $blockCount += $count;
            $zones[] = array(
                'id' => $zone->attribute( 'id' ),
                'identifier' => $zone->attribute( 'identifier' ),
                'linked_layout_id' => $zone->isLinked() ? (int)$zone->attribute( 'linked_layout_id' ) : null,
                'linked_zone_identifier' => $zone->isLinked() ? (string)$zone->attribute( 'linked_zone_identifier' ) : null,
                'block_count' => $count,
            );
        }

        return array(
            'id' => $layout->attribute( 'id' ),
            'identifier' => $layout->attribute( 'identifier' ),
            'name' => $layout->attribute( 'name' ),
            'layout_type' => $layout->attribute( 'layout_type' ),
            'zones' => $zones,
            'block_count' => $blockCount,
        );
    }

    static function prepareZone( $zone, $status = 2, $withValues = true )
    {
        // Linked zones (zone linking): header/footer link to the shared
        // "Header / Footer" layout, pre_footer links to "Prefooter". Render
        // the linked layout's zone blocks instead of our own. The link names
        // its target zone, so nothing here has to guess which one it is.
        $sourceZone = expLayoutsZone::resolveSource( $zone );
        $blockStatus = $sourceZone === $zone ? $status : (int)$sourceZone->attribute( 'status' );

        $blocks = expLayoutsBlock::fetchByZone( $sourceZone->attribute( 'id' ), $blockStatus );
        $preparedBlocks = array();
        $blocksById = array();
        // The parameters of every block of the zone in one query
        $blockIds = array();
        foreach ( $blocks as $block )
            $blockIds[] = (int)$block->attribute( 'id' );
        $parameters = expLayoutsBlockParameter::fetchValuesByBlocks( $blockIds );
        $candidates = array();
        $hiddenIds = array();
        foreach ( $blocks as $block )
        {
            // A block without its translation is dropped with everything inside it
            $preparedBlock = self::prepareBlock( $block, $withValues, $parameters[(int)$block->attribute( 'id' )] );
            $preparedBlock['parent_id'] = (int)$block->attribute( 'parent_id' );
            $preparedBlock['placeholder'] = $block->attribute( 'placeholder' );
            $preparedBlock['children'] = array();
            $candidates[] = $preparedBlock;
        }

        // A hidden two_columns block takes its column markers and their content along: those are siblings in
        // sequence, grouped only by buildZoneItems().
        $inHiddenGroup = false;
        $markers = 0;
        foreach ( $candidates as $candidate )
        {
            $identifier = $candidate['definition_identifier'];
            if ( $identifier == 'two_columns' )
            {
                $inHiddenGroup = !empty( $candidate['hidden'] );
                $markers = 0;
            }
            elseif ( $inHiddenGroup )
            {
                $hiddenIds[$candidate['id']] = true;
                if ( $identifier == 'column' && ++$markers > 1 )
                    $inHiddenGroup = false;
            }
        }
        foreach ( $candidates as $candidate )
        {
            if ( !empty( $candidate['hidden'] ) )
                $hiddenIds[$candidate['id']] = true;
        }
        // Hiding follows the parent chain whatever order the blocks come in
        do
        {
            $grew = false;
            foreach ( $candidates as $candidate )
            {
                if ( !isset( $hiddenIds[$candidate['id']] ) && $candidate['parent_id'] > 0 && isset( $hiddenIds[$candidate['parent_id']] ) )
                {
                    $hiddenIds[$candidate['id']] = true;
                    $grew = true;
                }
            }
        } while ( $grew );

        foreach ( $candidates as $candidate )
        {
            // What the block means for how long the page may be kept: a hidden one its next change, a shown one also its
            // cache settings; a block inside a hidden one nothing.
            $parentId = $candidate['parent_id'];
            if ( $parentId <= 0 || !isset( $hiddenIds[$parentId] ) )
                expLayoutsExtraFields::limitPage( $candidate['id'], isset( $hiddenIds[$candidate['id']] ) ? array() : $candidate['config'], $candidate['next_change'] );
            if ( isset( $hiddenIds[$candidate['id']] ) )
                continue;
            $preparedBlocks[] = $candidate;
            $blocksById[$candidate['id']] = &$preparedBlocks[count( $preparedBlocks ) - 1];
        }
        unset( $candidate );

        foreach ( $preparedBlocks as $key => $preparedBlock )
        {
            if ( $preparedBlock['parent_id'] > 0 && isset( $blocksById[$preparedBlock['parent_id']] ) )
            {
                $preparedBlocks[$key]['parent_id'] = $preparedBlock['parent_id'];
                $blocksById[$preparedBlock['parent_id']]['children'][] = $preparedBlocks[$key];
            }
        }

        return array(
            'id' => $zone->attribute( 'id' ),
            'identifier' => $zone->attribute( 'identifier' ),
            'linked_layout_id' => $zone->isLinked() ? (int)$zone->attribute( 'linked_layout_id' ) : null,
            'linked_zone_identifier' => $zone->isLinked() ? (string)$zone->attribute( 'linked_zone_identifier' ) : null,
            'blocks' => $preparedBlocks,
            'items' => self::buildZoneItems( $preparedBlocks ),
        );
    }

    static function buildZoneItems( $preparedBlocks )
    {
        // Some imported two_columns groupings are broken; only nest the ones we trust.
        $flatIds = array( 398, 406 );

        $items = array();
        $i = 0;
        $n = count( $preparedBlocks );
        while ( $i < $n )
        {
            $block = $preparedBlocks[$i];
            if ( $block['definition_identifier'] == 'two_columns' && !in_array( $block['id'], $flatIds ) )
            {
                $start = $i;
                $columns = array( array(), array() );
                $currentCol = 0;
                $i++;
                while ( $i < $n && $preparedBlocks[$i]['definition_identifier'] != 'two_columns' )
                {
                    $next = $preparedBlocks[$i];
                    if ( $next['definition_identifier'] == 'column' )
                    {
                        if ( $currentCol === 1 )
                        {
                            // stray/ending column marker; stop consuming
                            $i++;
                            break;
                        }
                        $currentCol = 1;
                        $i++;
                        continue;
                    }
                    $columns[$currentCol][] = $next;
                    $i++;
                }
                $preparedBlocks[$start]['values']['columns'] = $columns;
                $items[] = array(
                    'type' => 'block',
                    'block' => $preparedBlocks[$start],
                );
                continue;
            }
            elseif ( $block['definition_identifier'] == 'column' || $block['definition_identifier'] == 'two_columns' )
            {
                $i++;
                continue;
            }

            $items[] = array(
                'type' => 'block',
                'block' => $block,
            );
            $i++;
        }
        return $items;
    }

    static function resolveBlockLink( $value )
    {
        if ( !is_string( $value ) || $value === '' )
            return $value;

        // A plain location reference (pre-JSON values): exp-remote-location://,
        // ezlocation:// or the deprecated ibexa-location:// of old data, see
        // expLayoutsLinkParameter::referencedNode()
        if ( expLayoutsLinkParameter::isLocationReference( $value ) )
        {
            $node = expLayoutsLinkParameter::referencedNode( $value );
            if ( $node )
                return $node->attribute( 'url_alias' );
            return $value;
        }

        if ( $value[0] !== '{' )
            return $value;

        $data = json_decode( $value, true );
        if ( !is_array( $data ) || empty( $data['link_type'] ) )
            return $value;

        $link = isset( $data['link'] ) ? $data['link'] : '';
        if ( $data['link_type'] === 'internal' && expLayoutsLinkParameter::isLocationReference( $link ) )
        {
            $node = expLayoutsLinkParameter::referencedNode( $link );
            if ( $node )
                return $node->attribute( 'url_alias' );
        }
        elseif ( $data['link_type'] === 'internal' && strpos( $link, 'ibexa-object://' ) === 0 )
        {
            $objectId = (int)substr( $link, 15 );
            $object = eZContentObject::fetch( $objectId );
            $node = $object ? $object->attribute( 'main_node' ) : false;
            if ( $node )
                return $node->attribute( 'url_alias' );
        }
        elseif ( $data['link_type'] === 'url' )
        {
            return $link;
        }

        return $value;
    }

    /**
     * The translation rows of the layout a block belongs to in the language shown, with the layout's main language.
     * Empty when the layout is shown in its main language: the translation table is not read then.
     *
     * @return array array( main language, language shown, rows blockId => name => expLayoutsBlockParameterTranslation )
     */
    private static function translationsFor( $block )
    {
        $layoutId = (int)$block->attribute( 'layout_id' );
        $status = (int)$block->attribute( 'status' );
        $language = self::$languageOverride !== null ? self::$languageOverride : eZLocale::currentLocaleCode();
        $key = $layoutId . ':' . $status . ':' . $language;
        if ( self::$translationCache !== null && isset( self::$translationCache[$key] ) )
            return self::$translationCache[$key];

        $layout = expLayoutsLayout::fetch( $layoutId );
        $main = $layout instanceof expLayoutsLayout ? $layout->mainLanguageCode() : '';
        $rows = array();
        if ( $main !== '' && $language !== '' && $language !== $main && !expLayoutsSchemaUpgrade::isPending() )
            $rows = expLayoutsBlockParameterTranslation::fetchByLayout( $layoutId, $status, $language );

        $result = array( $main, $language, $rows );
        if ( self::$translationCache !== null )
            self::$translationCache[$key] = $result;
        return $result;
    }

    /** Whether MissingTranslation is "hide"; anything else is "fallback". */
    private static function hidesMissingTranslations()
    {
        $ini = eZINI::instance( 'explayouts.ini' );
        return $ini->hasVariable( 'TranslationSettings', 'MissingTranslation' )
            && trim( (string)$ini->variable( 'TranslationSettings', 'MissingTranslation' ) ) === 'hide';
    }

    /**
     * The "name" of a list parameter of "Title|Text" lines with the translated sub-fields put in. The translation
     * of a sub-field is a JSON list of the values of the non-empty lines in the order of the main text; an entry
     * that is missing or empty keeps the main text, and the number of lines never changes.
     *
     * @param string $raw main-language lines
     * @param array $fields sub-field => list of translated values; the title is the first part of a line, "text" or
     *        "content" the second
     * @return string
     */
    private static function translateList( $raw, array $fields )
    {
        $lines = preg_split( '/(\r\n|\r|\n)/', $raw, -1, PREG_SPLIT_DELIM_CAPTURE );
        $index = 0;
        foreach ( $lines as $i => $line )
        {
            if ( $i % 2 === 1 || trim( $line ) === '' )
                continue;
            $parts = explode( '|', $line, 2 );
            foreach ( $fields as $field => $values )
            {
                $part = $field === 'title' ? 0 : 1;
                if ( !isset( $values[$index] ) || !is_string( $values[$index] ) || trim( $values[$index] ) === '' )
                    continue;
                if ( $part === 1 && count( $parts ) === 1 )
                    $parts[1] = '';
                // one line per item, one separator per line: a translation can neither add items nor shift cells
                $clean = preg_replace( '/\r\n|\r|\n/', ' ', $values[$index] );
                if ( $part === 0 )
                    $clean = str_replace( '|', ' ', $clean );
                $parts[$part] = $clean;
            }
            $lines[$i] = implode( '|', $parts );
            $index++;
        }
        return implode( '', $lines );
    }

    /** Whether a non-empty line of a "Title|Text" list has the given sub-field ("title" is always there). */
    private static function listHasPart( $raw, $field )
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

    /**
     * Puts the translations of the language shown over the main-language parameters of a block. A block that is not
     * translatable shows its main-language text everywhere; one that is not always available is hidden in a language it
     * has no translation in.
     *
     * @param array $settings expLayoutsExtraFields::ofBlock()
     * @return array array( parameters, language shown, whether main-language text stands in for a missing
     *         translation, whether the block is to be hidden )
     */
    private static function overlayTranslations( $block, array $params, array $settings )
    {
        list( $main, $language, $rows ) = self::translationsFor( $block );
        if ( $main === '' || $language === '' || $language === $main )
            return array( $params, $language !== '' ? $language : $main, false, false );
        if ( !$settings['translatable'] )
            return array( $params, $main, false, false );
        if ( !$settings['always_available'] && empty( $rows[(int)$block->attribute( 'id' )] ) )
            return array( $params, $main, true, true );

        $info = expLayoutsBlockHandlerFactory::getBlockInfo( $block->attribute( 'definition_identifier' ) );
        $translatable = is_array( $info ) ? $info['translatable_parameters'] : array();
        $blockRows = isset( $rows[(int)$block->attribute( 'id' )] ) ? $rows[(int)$block->attribute( 'id' )] : array();

        $missing = false;
        $translated = false;
        $lists = array();
        foreach ( $translatable as $path )
        {
            $dot = strpos( $path, '.' );
            $name = $dot === false ? $path : substr( $path, 0, $dot );
            if ( !isset( $params[$name] ) || trim( (string)$params[$name] ) === '' )
                continue;
            if ( $dot !== false && !self::listHasPart( (string)$params[$name], substr( $path, $dot + 1 ) ) )
                continue;
            $row = isset( $blockRows[$path] ) ? $blockRows[$path] : null;
            $value = $row ? (string)$row->attribute( 'value' ) : '';
            if ( $value === '' )
            {
                $missing = true;
                continue;
            }
            $translated = true;
            if ( $dot === false )
            {
                $params[$name] = $value;
                continue;
            }
            $values = json_decode( $value, true );
            if ( is_array( $values ) )
                $lists[$name][substr( $path, $dot + 1 )] = array_values( $values );
        }
        foreach ( $lists as $name => $fields )
            $params[$name] = self::translateList( (string)$params[$name], $fields );

        $hide = $missing && self::hidesMissingTranslations();
        return array( $params, $translated ? $language : $main, $missing, $hide );
    }

    /**
     * The values of a block with 'item_views', the view types of single items (expLayoutsExtraFields::itemViews()),
     * when there are any.
     *
     * @param int $blockId
     * @param mixed $values
     * @return mixed
     */
    static function withItemViews( $blockId, $values )
    {
        if ( is_array( $values ) && !empty( $values['items'] ) && is_array( $values['items'] ) )
        {
            $views = expLayoutsExtraFields::itemViews( $blockId, $values['items'] );
            if ( $views )
                $values['item_views'] = $views;
        }
        return $values;
    }

    /**
     * @param expLayoutsBlock $block
     * @param bool $withValues false: no handler values and no link lookup (see prepareLayout())
     * @param array|null $params the block's parameters (name => value) when the caller read them already
     *                           (expLayoutsBlockParameter::fetchValuesByBlocks()), null reads them here
     * @param bool $withHidden true gives a block that is hidden by its visibility its values as well (the layout editor)
     * @return array
     */
    static function prepareBlock( $block, $withValues = true, $params = null, $withHidden = false )
    {
        if ( !is_array( $params ) )
        {
            $params = array();
            foreach ( expLayoutsBlockParameter::fetchByBlock( $block->attribute( 'id' ) ) as $param )
            {
                $params[$param->attribute( 'name' )] = $param->attribute( 'value' );
            }
        }
        $settings = expLayoutsExtraFields::ofBlock( $block, $params );
        list( $shown, $change ) = expLayoutsExtraFields::visibility( $settings['config'] );
        $params = expLayoutsExtraFields::withoutReserved( $params );
        list( $params, $language, $isFallback, $hidden ) = self::overlayTranslations( $block, $params, $settings );

        if ( $withValues && isset( $params['link'] ) )
        {
            $params['link'] = self::resolveBlockLink( $params['link'] );
        }

        $blockArray = array(
            'id' => $block->attribute( 'id' ),
            'position' => (int)$block->attribute( 'position' ),
            'definition_identifier' => $block->attribute( 'definition_identifier' ),
            'view_type' => $block->attribute( 'view_type' ),
            // How each ITEM inside this block renders (overlay, listitem, line, mini,
            // standard_with_intro, standard) -- the reference drives item markup off
            // this, so it has to reach the templates alongside view_type.
            'item_view_type' => $block->attribute( 'item_view_type' ),
            'name' => $block->attribute( 'name' ),
            'parameters' => $params,
            // The language the texts are shown in, and whether main-language text stands in for a missing translation
            'language' => $language,
            'is_fallback' => $isFallback,
            // The cache settings and the next change of the visibility, for limitPage()
            'config' => $settings['config'],
            'next_change' => $change,
        );
        if ( $hidden || ( !$shown && !$withHidden ) )
        {
            $blockArray['hidden'] = true;
            $blockArray['values'] = array();
            return $blockArray;
        }
        $handler = $withValues ? expLayoutsBlockHandlerFactory::get( $blockArray['definition_identifier'] ) : null;
        if ( $handler )
        {
            $blockArray['values'] = $handler->getValues( $blockArray );
            $blockArray['values'] = self::withItemViews( $blockArray['id'], $blockArray['values'] );
        }
        else
        {
            $blockArray['values'] = array();
        }

        return $blockArray;
    }
}
