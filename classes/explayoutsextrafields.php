<?php
/**
 * The settings a block, a collection item and a layout have besides their parameters: the visibility of a block or an
 * item (shown, hidden, shown between two times), how long a page with a block may be cached, whether a block is
 * translated and shown in every language, the view type of a single item and the description of a layout. They are
 * columns of explayouts 1.6; the Exponential Platform reads and writes the same ones.
 *
 * config of a block or an item is a JSON object; a key that is missing has its default, a key that is not known is kept:
 *
 *   {"visibility": {"visibility_status": "visible" | "hidden" | "scheduled",
 *                   "visible_from": null | {"datetime": "2027-01-01 08:00:00.000000", "timezone": "Europe/Berlin"},
 *                   "visible_to": null | the same},
 *    "http_cache": {"use_http_cache": true | false, "shared_max_age": null | seconds}}      (blocks only)
 *
 * Servers that are not updated yet. Older code does not know the columns: the rows it writes have config NULL, which
 * this class never writes ("{}" says: no settings). So that a publish by such a server loses nothing, a block with
 * settings has a copy of them in the block parameter _exp_fields, which older code copies like any parameter. The copy
 * is read only for a block whose config is NULL; in every other case the columns count. It is no parameter of the
 * block: the readers leave it out (withoutReserved()). [ExtraFieldSettings] OlderServers=disabled ends it, and
 * bin/php/upgrade.php --remove-copies removes the copies.
 *
 * Without the columns (the database update of 1.6 has not run) every value is its default and nothing is written.
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
class expLayoutsExtraFields
{
    /** The block parameter that carries the settings past servers that do not know the columns */
    const PARAMETER = '_exp_fields';

    const VISIBLE = 'visible';
    const HIDDEN = 'hidden';
    const SCHEDULED = 'scheduled';

    /** [ExtraFieldSettings] MinimumLifetime when it is not set, in seconds */
    const DEFAULT_MINIMUM_LIFETIME = 60;

    /** @var array block id => entries of _exp_fields.items, for blocks whose config is NULL */
    private static $itemCopies = array();

    /** @var array collection id => value id => view types of its shown items, for collections that have any */
    private static $itemTypes = array();

    /** @var string|null the request the two lists above belong to */
    private static $request = null;

    /** Whether the database has the columns. */
    static function isAvailable(): bool
    {
        return expLayoutsBlock::hasExtraColumns();
    }

    /** What a block without settings has. */
    static function defaults(): array
    {
        return array( 'config' => array(), 'always_available' => true, 'translatable' => true );
    }

    /**
     * The settings of a block: array( 'config' => array, 'always_available' => bool, 'translatable' => bool ).
     *
     * @param array|null $parameters the block's parameters (name => value) when the caller has them
     */
    static function ofBlock( expLayoutsBlock $block, $parameters = null ): array
    {
        if ( !self::isAvailable() )
            return self::defaults();
        $config = $block->attribute( 'config' );
        if ( $config !== null )
        {
            // an item can be written by older code in a block that is not
            if ( is_array( $parameters ) )
                self::rememberItems( (int)$block->attribute( 'id' ), self::itemsOf( self::copyOf( $block, $parameters ) ) );
            return array(
                'config' => self::decode( $config ),
                'always_available' => (int)$block->attribute( 'always_available' ) === 1,
                'translatable' => (int)$block->attribute( 'translatable' ) === 1,
            );
        }

        // written by code that does not know the columns
        $copy = self::copyOf( $block, $parameters );
        self::rememberItems( (int)$block->attribute( 'id' ), self::itemsOf( $copy ) );
        return array(
            'config' => isset( $copy['config'] ) && is_array( $copy['config'] ) ? $copy['config'] : array(),
            'always_available' => !isset( $copy['always_available'] ) || (int)$copy['always_available'] === 1,
            'translatable' => !isset( $copy['translatable'] ) || (int)$copy['translatable'] === 1,
        );
    }

    /**
     * Sets settings of a block and stores it; settings that are not named stay as they are.
     *
     * @param array $settings config (the whole object), always_available, translatable
     */
    static function setBlock( expLayoutsBlock $block, array $settings ): void
    {
        if ( !self::isAvailable() )
            return;
        self::adopt( $block );
        self::apply( $block, $settings + self::ofBlock( $block ) );
        $block->store();
        self::writeCopy( $block );
    }

    /** Puts settings into the attributes of a block that the caller stores. */
    static function apply( expLayoutsBlock $block, array $settings ): void
    {
        if ( !self::isAvailable() )
            return;
        $block->setAttribute( 'config', self::encode( isset( $settings['config'] ) && is_array( $settings['config'] ) ? $settings['config'] : array() ) );
        foreach ( array( 'always_available', 'translatable' ) as $flag )
            $block->setAttribute( $flag, !array_key_exists( $flag, $settings ) || $settings[$flag] ? 1 : 0 );
    }

    /**
     * The settings of an item: array( 'view_type' => string, 'config' => array ). An item of a block that older code
     * wrote has them after ofBlock() was asked for the block.
     */
    static function ofItem( expLayoutsCollectionItem $item ): array
    {
        if ( !self::isAvailable() )
            return array( 'view_type' => '', 'config' => array() );
        return array( 'view_type' => trim( (string)$item->attribute( 'view_type' ) ), 'config' => self::decode( $item->attribute( 'config' ) ) );
    }

    /** Puts settings into the attributes of an item that the caller stores. */
    static function applyItem( expLayoutsCollectionItem $item, array $settings ): void
    {
        if ( !self::isAvailable() )
            return;
        $item->setAttribute( 'view_type', isset( $settings['view_type'] ) && is_string( $settings['view_type'] ) ? trim( $settings['view_type'] ) : '' );
        $item->setAttribute( 'config', self::encode( isset( $settings['config'] ) && is_array( $settings['config'] ) ? $settings['config'] : array() ) );
    }

    /**
     * Gives the items of a collection the settings that only the copy has. Costs nothing unless a block of this
     * request was written by older code and has settings for items.
     *
     * @param expLayoutsCollectionItem[] $items in the order of position and id
     * @return expLayoutsCollectionItem[]
     */
    static function withCopies( $collectionId, array $items ): array
    {
        self::startRequest();
        if ( !self::$itemCopies || !$items )
            return $items;
        $collection = expLayoutsCollection::fetch( (int)$collectionId );
        $blockId = $collection instanceof expLayoutsCollection ? (int)$collection->attribute( 'block_id' ) : 0;
        if ( !isset( self::$itemCopies[$blockId] ) )
            return $items;

        $copies = self::byContent( self::$itemCopies[$blockId] );
        foreach ( $items as $item )
        {
            $entry = self::nextCopy( $copies, $item->attribute( 'value_id' ), $item->attribute( 'value_type' ) );
            if ( $entry !== null && $item->attribute( 'config' ) === null )
                self::applyItem( $item, $entry );
        }
        return $items;
    }

    /**
     * The items of a collection that are shown now, in the order of position and id. The page is kept no longer than
     * until the next item appears or disappears.
     *
     * @param expLayoutsCollectionItem[]|null $items when the caller has them
     * @return expLayoutsCollectionItem[]
     */
    static function shownItems( $collectionId, $items = null ): array
    {
        if ( $items === null )
            $items = expLayoutsCollectionItem::fetchByCollection( (int)$collectionId );
        if ( !self::isAvailable() )
            return $items;
        $shown = array();
        $types = array();
        $any = false;
        foreach ( self::withCopies( $collectionId, $items ) as $item )
        {
            $config = $item->attribute( 'config' );
            if ( $config !== null && $config !== '' && $config !== '{}' )
            {
                list( $visible, $change ) = self::visibility( self::decode( $config ) );
                if ( $change !== null )
                    self::keepPageUntil( $change, 'item ' . (int)$item->attribute( 'id' ) );
                if ( !$visible )
                    continue;
            }
            $shown[] = $item;
            // the name of a template: the characters of an identifier, nothing that leaves its directory
            $type = trim( (string)$item->attribute( 'view_type' ) );
            $type = preg_match( '/^[A-Za-z0-9_-]+$/D', $type ) ? $type : '';
            $any = $any || $type !== '';
            $types[(int)$item->attribute( 'value_id' )][] = $type;
        }
        self::startRequest();
        unset( self::$itemTypes[(int)$collectionId] );
        if ( $any )
            self::$itemTypes[(int)$collectionId] = $types;
        return $shown;
    }

    /**
     * The view types of single items, for the templates: for each item of a block's values that has a view type of its
     * own, its place in the list => array( 'view' => the item view to draw, 'label' => the view type, 'with_intro' ).
     * The values were read through shownItems(), so a page without such items costs no query.
     *
     * @param array $values the items as the block handler returns them: nodes, arrays with node_id, or arrays with a node
     */
    static function itemViews( $blockId, array $values ): array
    {
        self::startRequest();
        if ( !$values || !self::$itemTypes )
            return array();
        $collection = expLayoutsCollection::fetchByBlock( (int)$blockId );
        if ( !$collection instanceof expLayoutsCollection || !isset( self::$itemTypes[(int)$collection->attribute( 'id' )] ) )
            return array();
        $types = self::$itemTypes[(int)$collection->attribute( 'id' )];

        $views = array();
        foreach ( array_values( $values ) as $index => $value )
        {
            // a gallery has its nodes in 'node'
            $node = is_array( $value ) && isset( $value['node'] ) ? $value['node'] : $value;
            $nodeId = is_object( $node ) ? (int)$node->attribute( 'node_id' ) : ( is_array( $node ) && isset( $node['node_id'] ) ? (int)$node['node_id'] : 0 );
            $type = !empty( $types[$nodeId] ) ? array_shift( $types[$nodeId] ) : '';
            if ( $type === '' )
                continue;
            $withIntro = in_array( $type, array( 'standard_with_intro', 'listitem_with_intro', 'line_with_intro' ), true );
            $views[$index] = array( 'view' => $withIntro ? substr( $type, 0, -strlen( '_with_intro' ) ) : $type, 'label' => $type, 'with_intro' => $withIntro ? 1 : 0 );
        }
        return $views;
    }

    /**
     * Whether something with this config is shown at $now, and when that changes next.
     *
     * @return array array( bool shown, int|null time of the next change )
     */
    static function visibility( array $config, $now = null ): array
    {
        $visibility = isset( $config['visibility'] ) && is_array( $config['visibility'] ) ? $config['visibility'] : array();
        $status = isset( $visibility['visibility_status'] ) ? (string)$visibility['visibility_status'] : self::VISIBLE;
        if ( $status === self::HIDDEN )
            return array( false, null );
        if ( $status !== self::SCHEDULED )
            return array( true, null );

        $now = $now === null ? time() : (int)$now;
        $from = self::timestamp( isset( $visibility['visible_from'] ) ? $visibility['visible_from'] : null );
        $to = self::timestamp( isset( $visibility['visible_to'] ) ? $visibility['visible_to'] : null );
        $shown = ( $from === null || $now >= $from ) && ( $to === null || $now <= $to );
        $change = null;
        // the end is included, so what is shown changes a second after it
        foreach ( array( $from, $to === null ? null : $to + 1 ) as $time )
            if ( $time !== null && $time > $now && ( $change === null || $time < $change ) )
                $change = $time;
        return array( $shown, $change );
    }

    /** @param mixed $value array( 'datetime' =>, 'timezone' => ) or a text PHP reads as a time; null for anything else */
    static function timestamp( $value )
    {
        $text = is_array( $value ) ? ( isset( $value['datetime'] ) ? $value['datetime'] : '' ) : $value;
        if ( !is_string( $text ) || trim( $text ) === '' )
            return null;
        try
        {
            $zone = is_array( $value ) && !empty( $value['timezone'] ) && is_string( $value['timezone'] ) ? new DateTimeZone( $value['timezone'] ) : null;
            return ( new DateTimeImmutable( $text, $zone ) )->getTimestamp();
        }
        catch ( Throwable $e )
        {
            return null;
        }
    }

    /**
     * How long the page may be kept because of the cache settings of a block it shows: null for no limit, 0 for not at
     * all. Exponential caches whole pages, so the settings of one block count for the page. Not at all is only what an
     * editor chose explicitly; a missing or odd value is no limit, and a short lifetime is raised to the minimum.
     *
     * @return int|null seconds
     */
    static function pageLifetime( array $config )
    {
        $cache = isset( $config['http_cache'] ) && is_array( $config['http_cache'] ) ? $config['http_cache'] : array();
        if ( isset( $cache['use_http_cache'] ) && $cache['use_http_cache'] === false )
            return 0;
        if ( isset( $cache['shared_max_age'] ) && is_numeric( $cache['shared_max_age'] ) )
            return max( self::minimumLifetime(), (int)$cache['shared_max_age'] );
        return null;
    }

    /** explayouts.ini [ExtraFieldSettings] MinimumLifetime, at least 1 */
    static function minimumLifetime(): int
    {
        $value = self::setting( 'MinimumLifetime' );
        return ctype_digit( $value ) && (int)$value > 0 ? (int)$value : self::DEFAULT_MINIMUM_LIFETIME;
    }

    /** Applies the cache settings and the next change of a block that is part of the page. */
    static function limitPage( $blockId, array $config, $change ): void
    {
        $source = 'layout block ' . (int)$blockId;
        if ( $change !== null )
            self::keepPageUntil( $change, $source );
        $lifetime = self::pageLifetime( $config );
        if ( $lifetime !== null )
            self::keepPageUntil( $lifetime === 0 ? 0 : time() + $lifetime, $source );
    }

    /**
     * Keeps the page no longer than $until in the content view cache, the template-block cache and the page caches.
     * Before Exponential 6.0.15 only the page caches can be told.
     */
    static function keepPageUntil( $until, $source ): void
    {
        if ( class_exists( 'expCacheUntil' ) )
            expCacheUntil::limit( (int)$until, $source );
        else
            expLayoutsResolver::keepPageUntil( (int)$until );
    }

    /** The parameters of a block (name => value) without the copy of its settings. */
    static function withoutReserved( array $parameters ): array
    {
        unset( $parameters[self::PARAMETER] );
        return $parameters;
    }

    static function isReserved( $name ): bool
    {
        return (string)$name === self::PARAMETER;
    }

    /**
     * Writes what only the copy has into the columns of a block that older code wrote, and of the items older code
     * wrote. To be called before the settings or the items of a block change.
     */
    static function adopt( expLayoutsBlock $block ): void
    {
        $blockId = (int)$block->attribute( 'id' );
        if ( !self::isAvailable() || $blockId <= 0 )
            return;
        $settings = self::ofBlock( $block, self::rawParameters( $blockId ) );
        if ( isset( self::$itemCopies[$blockId] ) )
        {
            foreach ( self::collections( $block ) as $collection )
            {
                $collectionId = (int)$collection->attribute( 'id' );
                $items = array();
                foreach ( expLayoutsCollectionItem::fetchByCollection( $collectionId ) as $item )
                    $items[] = array( $item->attribute( 'config' ) === null, $item );
                self::withCopies( $collectionId, array_column( $items, 1 ) );
                foreach ( $items as $pair )
                    if ( $pair[0] && $pair[1]->attribute( 'config' ) !== null )
                        $pair[1]->store();
            }
            self::rememberItems( $blockId, array() );
        }
        if ( $block->attribute( 'config' ) === null )
        {
            self::apply( $block, $settings );
            $block->store();
        }
    }

    /** adopt() for the block of a collection, before its items change. */
    static function adoptCollection( $collectionId ): void
    {
        $block = self::blockOfCollection( $collectionId );
        if ( $block )
            self::adopt( $block );
    }

    /**
     * Writes the copy of the settings of a block and its items, or removes it when there are none. To be called after
     * the settings, the items or their order changed.
     *
     * @param bool $isNew the block was made just now and has no copy yet
     */
    static function writeCopy( expLayoutsBlock $block, $isNew = false ): void
    {
        if ( !self::isAvailable() )
            return;
        $blockId = (int)$block->attribute( 'id' );
        $data = self::writesCopies() ? self::copyData( $block ) : null;
        if ( $data !== null )
            expLayoutsBlockParameter::set( $blockId, self::PARAMETER, json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
        elseif ( !$isNew )
            eZPersistentObject::removeObject( expLayoutsBlockParameter::definition(), array( 'block_id' => $blockId, 'name' => self::PARAMETER ) );
    }

    /** writeCopy() for the block of a collection whose items changed. */
    static function itemsChanged( $collectionId ): void
    {
        $block = self::blockOfCollection( $collectionId );
        if ( !$block )
            return;
        self::adopt( $block );
        self::writeCopy( $block );
    }

    /**
     * The settings of a block for an export: config, always_available and translatable, each only when it is not the
     * default, so a file of a block without settings is what it was before. Its items follow with exportItem().
     */
    static function exportBlock( expLayoutsBlock $block, $parameters = null ): array
    {
        $settings = self::ofBlock( $block, is_array( $parameters ) ? $parameters : self::rawParameters( (int)$block->attribute( 'id' ) ) );
        $export = $settings['config'] ? array( 'config' => $settings['config'] ) : array();
        foreach ( array( 'always_available', 'translatable' ) as $flag )
            if ( !$settings[$flag] )
                $export[$flag] = false;
        return $export;
    }

    /** The settings of an item for an export, only those that are not the default. */
    static function exportItem( expLayoutsCollectionItem $item ): array
    {
        return array_filter( self::ofItem( $item ) );
    }

    /**
     * A block of an export, ready to import: a copy of the settings that an older server exported as a parameter
     * becomes settings, unless the export has its own. "parameters" is a map or a list of name and value, the items
     * are in "collection" or in "collections".
     */
    static function importData( array $data ): array
    {
        $copy = null;
        foreach ( isset( $data['parameters'] ) && is_array( $data['parameters'] ) ? $data['parameters'] : array() as $key => $value )
        {
            $isPair = is_array( $value ) && isset( $value['name'] );
            if ( !self::isReserved( $isPair ? ( is_scalar( $value['name'] ) ? $value['name'] : '' ) : $key ) )
                continue;
            $copy = self::decode( $isPair ? ( isset( $value['value'] ) ? $value['value'] : null ) : $value );
            unset( $data['parameters'][$key] );
        }
        if ( !$copy )
            return $data;
        if ( !array_intersect_key( array_filter( $data, 'is_scalar' ) + array_filter( $data, 'is_array' ), array( 'config' => 1, 'always_available' => 1, 'translatable' => 1 ) ) )
            foreach ( array( 'config', 'always_available', 'translatable' ) as $key )
                if ( isset( $copy[$key] ) )
                    $data[$key] = $copy[$key];
        $copies = self::byContent( self::itemsOf( $copy ) );
        if ( $copies && isset( $data['collection']['items'] ) && is_array( $data['collection']['items'] ) )
            self::importItems( $data['collection']['items'], $copies );
        if ( $copies && isset( $data['collections'] ) && is_array( $data['collections'] ) )
            foreach ( $data['collections'] as $index => $collection )
                if ( isset( $collection['items'] ) && is_array( $collection['items'] ) )
                    self::importItems( $data['collections'][$index]['items'], $copies );
        return $data;
    }

    /** Puts the settings of an exported block (importData()) into the attributes of a block that the caller stores. */
    static function importBlock( expLayoutsBlock $block, array $data ): void
    {
        self::apply( $block, self::imported( $data ) );
    }

    /** Puts the settings of an exported item into the attributes of an item that the caller stores. */
    static function importItem( expLayoutsCollectionItem $item, array $data ): void
    {
        self::applyItem( $item, self::imported( $data ) );
    }

    /** Whether copies are written for servers that do not know the columns. */
    static function writesCopies(): bool
    {
        return self::setting( 'OlderServers' ) !== 'disabled';
    }

    /**
     * Ends the copies, once every server that uses the database is updated: writes what only a copy has into the
     * columns, then removes the copies. Refused while copies are still written.
     *
     * @return array array( 'copies' => int, 'adopted' => int blocks older code wrote )
     * @throws RuntimeException
     */
    static function removeCopies( $dryRun = false ): array
    {
        if ( !self::isAvailable() )
            return array( 'copies' => 0, 'adopted' => 0 );
        if ( self::writesCopies() && !$dryRun )
            throw new RuntimeException( 'Set explayouts.ini [ExtraFieldSettings] OlderServers=disabled first; the copies would be written again.' );
        $result = array( 'copies' => 0, 'adopted' => 0 );
        $definition = expLayoutsBlockParameter::definition();
        $copies = eZPersistentObject::fetchObjectList( $definition, null, array( 'name' => self::PARAMETER ), array( 'id' => 'asc' ) );
        foreach ( (array)$copies as $copy )
        {
            $result['copies']++;
            $block = expLayoutsBlock::fetch( (int)$copy->attribute( 'block_id' ) );
            $adopt = $block instanceof expLayoutsBlock && $block->attribute( 'config' ) === null;
            $result['adopted'] += $adopt ? 1 : 0;
            if ( $dryRun )
                continue;
            $db = eZDB::instance();
            $db->begin();
            if ( $adopt )
                self::adopt( $block );
            $copy->remove();
            $db->commit();
        }
        return $result;
    }

    /** The description of a layout, '' when it has none. */
    static function description( expLayoutsLayout $layout ): string
    {
        return self::isAvailable() ? trim( (string)$layout->attribute( 'description' ) ) : '';
    }

    /** Puts a description into the attributes of a layout that the caller stores. */
    static function setDescription( expLayoutsLayout $layout, $text ): void
    {
        if ( !self::isAvailable() )
            return;
        $text = trim( (string)$text );
        // Oracle keeps '' as NULL, which would say that older code wrote the row
        if ( $text === '' && expLayoutsSchemaUpgrade::dialect( eZDB::instance()->databaseName() ) === 'oracle' )
            $text = ' ';
        $layout->setAttribute( 'description', $text );
    }

    /** The description a draft brings to the published layout: a draft of older code (NULL) changes nothing. */
    static function publishDescription( expLayoutsLayout $draft, expLayoutsLayout $published ): void
    {
        if ( self::isAvailable() && $draft->attribute( 'description' ) !== null )
            self::setDescription( $published, $draft->attribute( 'description' ) );
    }

    /** @return array the object in a JSON text; an unreadable one counts as empty */
    static function decode( $json ): array
    {
        $data = is_string( $json ) && trim( $json ) !== '' ? json_decode( $json, true ) : null;
        return is_array( $data ) ? $data : array();
    }

    static function encode( array $config ): string
    {
        return $config ? (string)json_encode( $config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE ) : '{}';
    }

    private static function setting( $name ): string
    {
        $ini = eZINI::instance( 'explayouts.ini' );
        return $ini->hasVariable( 'ExtraFieldSettings', $name ) ? trim( (string)$ini->variable( 'ExtraFieldSettings', $name ) ) : '';
    }

    /** The decoded _exp_fields of a block, array() without. */
    private static function copyOf( expLayoutsBlock $block, $parameters ): array
    {
        if ( !is_array( $parameters ) )
            $parameters = self::rawParameters( (int)$block->attribute( 'id' ) );
        return isset( $parameters[self::PARAMETER] ) ? self::decode( $parameters[self::PARAMETER] ) : array();
    }

    /** The parameters of a block (name => value) with the copy of the settings. */
    private static function rawParameters( $blockId ): array
    {
        $parameters = array();
        foreach ( (array)expLayoutsBlockParameter::fetchByBlock( (int)$blockId ) as $parameter )
            $parameters[(string)$parameter->attribute( 'name' )] = $parameter->attribute( 'value' );
        return $parameters;
    }

    private static function itemsOf( array $copy ): array
    {
        return isset( $copy['items'] ) && is_array( $copy['items'] ) ? $copy['items'] : array();
    }

    /** The entries of a copy by content; the same content twice keeps its order. */
    private static function byContent( array $entries ): array
    {
        $copies = array();
        foreach ( $entries as $entry )
            if ( is_array( $entry ) && isset( $entry['value_id'] ) )
                $copies[(int)$entry['value_id'] . ':' . ( isset( $entry['value_type'] ) ? (string)$entry['value_type'] : '' )][] = $entry;
        return $copies;
    }

    private static function nextCopy( array &$copies, $valueId, $valueType )
    {
        $key = (int)$valueId . ':' . (string)$valueType;
        return !empty( $copies[$key] ) ? array_shift( $copies[$key] ) : null;
    }

    private static function importItems( array &$items, array &$copies ): void
    {
        foreach ( $items as $index => $item )
        {
            $entry = is_array( $item ) && isset( $item['value_id'], $item['value_type'] ) && is_scalar( $item['value_type'] )
                ? self::nextCopy( $copies, $item['value_id'], $item['value_type'] ) : null;
            if ( $entry !== null && !isset( $item['view_type'] ) && !isset( $item['config'] ) )
                $items[$index] += array_intersect_key( $entry, array( 'view_type' => 1, 'config' => 1 ) );
        }
    }

    /** A config of an export is an object or its JSON text. */
    private static function imported( array $data ): array
    {
        if ( isset( $data['config'] ) && is_string( $data['config'] ) )
            $data['config'] = self::decode( $data['config'] );
        return $data;
    }

    private static function blockOfCollection( $collectionId )
    {
        if ( !self::isAvailable() )
            return null;
        $collection = expLayoutsCollection::fetch( (int)$collectionId );
        $block = $collection instanceof expLayoutsCollection ? expLayoutsBlock::fetch( (int)$collection->attribute( 'block_id' ) ) : null;
        return $block instanceof expLayoutsBlock ? $block : null;
    }

    /** What _exp_fields has to say about a block, null when all is default. */
    private static function copyData( expLayoutsBlock $block )
    {
        $settings = self::ofBlock( $block, self::rawParameters( (int)$block->attribute( 'id' ) ) );
        $items = array();
        $any = false;
        foreach ( self::collections( $block ) as $collection )
        {
            $collectionId = (int)$collection->attribute( 'id' );
            foreach ( self::withCopies( $collectionId, expLayoutsCollectionItem::fetchByCollection( $collectionId ) ) as $item )
            {
                $own = self::ofItem( $item );
                $any = $any || $own['view_type'] !== '' || $own['config'];
                // every item, also those without settings: the same content can be there twice, and only the order tells
                // the two apart
                $items[] = array( 'value_id' => (int)$item->attribute( 'value_id' ), 'value_type' => (string)$item->attribute( 'value_type' ),
                                  'view_type' => $own['view_type'], 'config' => (object)$own['config'] );
            }
        }
        if ( !$any && !$settings['config'] && $settings['always_available'] && $settings['translatable'] )
            return null;
        return array( 'config' => (object)$settings['config'], 'always_available' => $settings['always_available'] ? 1 : 0,
                      'translatable' => $settings['translatable'] ? 1 : 0, 'items' => $any ? $items : array() );
    }

    /** @return expLayoutsCollection[] */
    private static function collections( expLayoutsBlock $block ): array
    {
        return (array)eZPersistentObject::fetchObjectList( expLayoutsCollection::definition(), null,
            array( 'block_id' => (int)$block->attribute( 'id' ) ), array( 'id' => 'asc' ) );
    }

    private static function rememberItems( $blockId, array $items ): void
    {
        self::startRequest();
        if ( $items )
            self::$itemCopies[$blockId] = $items;
        else
            unset( self::$itemCopies[$blockId] );
    }

    /** A persistent worker keeps statics from one request to the next. */
    private static function startRequest(): void
    {
        $request = isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (string)$_SERVER['REQUEST_TIME_FLOAT'] : '';
        if ( self::$request !== $request )
        {
            self::$itemCopies = array();
            self::$itemTypes = array();
        }
        self::$request = $request;
    }
}
