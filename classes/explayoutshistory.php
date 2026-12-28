<?php
/**
 * The history of a layout: a publish that replaces the published layout keeps the replaced version, and an editor can
 * look at an old version and make it the draft again.
 *
 * Old versions are rows of a table of their own (explayouts_layout_version), one per version, with the content as JSON.
 * They are not rows of explayouts_layout with another status: the lists, the rule form, the resolver, the exports and
 * every other reader of the layout tables, also those of older versions of the extensions and of the Exponential
 * Platform on the same database, never see them.
 *
 * Without the table (the database update of 1.6 has not run) nothing is kept and everything else works as before.
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
class expLayoutsHistory
{
    const TABLE = 'explayouts_layout_version';

    /** The format of the content document; a document of another format is refused, never guessed. */
    const FORMAT = 1;

    /** [HistorySettings] KeepVersions when it is not set */
    const DEFAULT_KEEP = 10;

    /** Values of one IN ( ... ) list */
    const CHUNK = 500;

    /**
     * The tables of a layout's content: part of the document => class, the column that names the parent row, the part
     * the parent row is in. In the order in which rows can be inserted.
     */
    const PARTS = array(
        'zones' => array( 'expLayoutsZone', 'layout_id', 'layout' ),
        'blocks' => array( 'expLayoutsBlock', 'zone_id', 'zones' ),
        'block_parameters' => array( 'expLayoutsBlockParameter', 'block_id', 'blocks' ),
        'block_translations' => array( 'expLayoutsBlockParameterTranslation', 'block_id', 'blocks' ),
        'collections' => array( 'expLayoutsCollection', 'block_id', 'blocks' ),
        'items' => array( 'expLayoutsCollectionItem', 'collection_id', 'collections' ),
        'queries' => array( 'expLayoutsCollectionQuery', 'collection_id', 'collections' ),
    );

    /** @var bool|null answer of isAvailable() */
    private static $available = null;

    /** @var string|null the request $available belongs to */
    private static $availableRequest = null;

    /**
     * Whether the database has the table of old versions. Looked at once per request; an old schema is no error.
     */
    static function isAvailable(): bool
    {
        $request = isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (string)$_SERVER['REQUEST_TIME_FLOAT'] : '';
        if ( self::$available !== null && self::$availableRequest === $request )
            return self::$available;
        self::$availableRequest = $request;
        self::$available = false;
        try
        {
            $db = eZDB::instance();
            if ( $db && $db->isConnected() )
                self::$available = expLayoutsSchemaUpgrade::tableExists( $db, self::TABLE );
        }
        catch ( Throwable $e )
        {
            self::$available = false;
        }
        return self::$available;
    }

    /** Forgets the answer of isAvailable(), for a caller that has changed the schema. */
    static function forgetAvailable(): void
    {
        self::$available = null;
    }

    /** How many old versions of a layout are kept (explayouts.ini [HistorySettings] KeepVersions), 0 for none. */
    static function keepVersions(): int
    {
        $ini = eZINI::instance( 'explayouts.ini' );
        $value = $ini->hasVariable( 'HistorySettings', 'KeepVersions' ) ? trim( (string)$ini->variable( 'HistorySettings', 'KeepVersions' ) ) : '';
        return ctype_digit( $value ) ? (int)$value : self::DEFAULT_KEEP;
    }

    static function isEnabled(): bool
    {
        return self::keepVersions() > 0 && self::isAvailable();
    }

    /**
     * Holds back others who want to publish the same layout until the end of the transaction. The first statement of
     * the transaction: on MySQL and MariaDB a read before it would fix what the transaction sees.
     */
    static function lock( $layoutId ): void
    {
        $db = eZDB::instance();
        if ( expLayoutsSchemaUpgrade::dialect( $db->databaseName() ) !== 'mongo' )
            $db->query( 'UPDATE explayouts_layout SET modified = modified WHERE id = ' . (int)$layoutId );
    }

    /**
     * Keeps the published layout as an old version. Called before its content is replaced, in the transaction of the
     * publish: when the version cannot be stored, the publish fails and nothing changes.
     *
     * @return expLayoutsLayoutVersion|null null when nothing is kept
     */
    static function keep( expLayoutsLayout $published )
    {
        if ( (int)$published->attribute( 'status' ) !== 2 || !self::isEnabled() )
            return null;

        $identifier = (string)$published->attribute( 'identifier' );
        $data = json_encode( self::document( $published ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE );
        if ( $data === false )
            throw new RuntimeException( 'The published version of the layout ' . $identifier . ' cannot be kept: ' . json_last_error_msg() );

        $version = new expLayoutsLayoutVersion( array(
            'layout_identifier' => $identifier,
            'layout_created' => (int)$published->attribute( 'created' ),
            'version' => expLayoutsLayoutVersion::lastVersion( $identifier ) + 1,
            'layout_id' => (int)$published->attribute( 'id' ),
            'name' => (string)$published->attribute( 'name' ),
            'published' => (int)$published->attribute( 'modified' ),
            'archived' => time(),
            'data' => $data,
        ) );
        $version->store();
        // a failed insert is no exception in every driver
        if ( expLayoutsLayoutVersion::lastVersion( $identifier ) !== (int)$version->attribute( 'version' ) )
            throw new RuntimeException( 'The published version of the layout ' . $identifier . ' could not be stored.' );
        return $version;
    }

    /**
     * Removes the versions of a layout beyond the newest KeepVersions. Called after the publish is committed: a failure
     * is logged and never undoes the publish. Inside a transaction of the caller nothing is removed (a failing
     * statement would take the publish with it); the next publish does it.
     *
     * @return int versions removed
     */
    static function prune( expLayoutsLayout $layout ): int
    {
        $removed = 0;
        try
        {
            if ( !self::isAvailable() || eZDB::instance()->transactionCounter() > 0 )
                return 0;
            foreach ( array_slice( expLayoutsLayoutVersion::fetchByLayout( $layout ), self::keepVersions() ) as $version )
            {
                $version->remove();
                $removed++;
            }
        }
        catch ( Throwable $e )
        {
            eZDebug::writeError( get_class( $e ) . ': ' . $e->getMessage(), __METHOD__ );
        }
        return $removed;
    }

    /** Removes every version of an identifier, when its last layout row is gone. */
    static function removeByIdentifier( $identifier ): void
    {
        if ( (string)$identifier !== '' && self::isAvailable() )
            eZPersistentObject::removeObject( expLayoutsLayoutVersion::definition(), array( 'layout_identifier' => (string)$identifier ) );
    }

    /**
     * The versions of a layout, newest first, without their content. A layout that is not published has none that
     * could be restored, but they are listed.
     *
     * @return expLayoutsLayoutVersion[]
     */
    static function versions( expLayoutsLayout $layout ): array
    {
        return self::isAvailable() ? expLayoutsLayoutVersion::fetchByLayout( $layout ) : array();
    }

    /** The version $number of a layout, null when it has none of that number. */
    static function version( expLayoutsLayout $layout, $number )
    {
        foreach ( self::versions( $layout ) as $version )
            if ( (int)$version->attribute( 'version' ) === (int)$number )
                return expLayoutsLayoutVersion::fetch( (int)$version->attribute( 'id' ) );
        return null;
    }

    /**
     * Where a version of the layout can be looked at; the version number is appended. The page preview of explayouts_ui
     * where it knows versions, else the plain preview of this extension.
     */
    static function previewUrl( expLayoutsLayout $layout ): string
    {
        $module = 'explayouts';
        $ui = eZModule::exists( 'explayouts_ui' );
        if ( $ui instanceof eZModule )
        {
            $views = $ui->attribute( 'views' );
            if ( isset( $views['layout_preview']['unordered_params']['version'] ) )
                $module = 'explayouts_ui';
        }
        return $module . '/layout_preview/' . (int)$layout->attribute( 'id' ) . '/2/(version)/';
    }

    /**
     * The content of a layout row: array( 'format' => 1, 'layout' => row, <part of PARTS> => rows ). Rows are the table
     * rows with all of their columns, so a column added later is kept too, with their ids (the rows refer to each other
     * by them); every value is a string or null.
     */
    static function document( expLayoutsLayout $layout ): array
    {
        $layoutId = (int)$layout->attribute( 'id' );
        $status = (int)$layout->attribute( 'status' );
        $rows = self::select( 'expLayoutsLayout', 'id', array( $layoutId ) );
        if ( !$rows )
            throw new RuntimeException( "The layout $layoutId does not exist any more." );

        $document = array( 'format' => self::FORMAT, 'layout' => $rows[0] );
        $ids = array( 'layout' => array( $layoutId ) );
        foreach ( self::PARTS as $part => list( $class, $column, $parent ) )
        {
            $hasStatus = $part === 'zones' || $part === 'blocks';
            $document[$part] = array();
            foreach ( self::select( $class, $column, $ids[$parent] ) as $row )
            {
                if ( !$hasStatus || (int)$row['status'] === $status )
                    $document[$part][] = $row;
            }
            $ids[$part] = array_map( 'intval', array_column( $document[$part], 'id' ) );
        }
        return $document;
    }

    /**
     * The content of a version.
     *
     * @throws RuntimeException when it is not a document this version of the extension reads
     */
    static function read( expLayoutsLayoutVersion $version ): array
    {
        $document = json_decode( (string)$version->attribute( 'data' ), true );
        if ( !is_array( $document ) || !isset( $document['layout'] ) || !is_array( $document['layout'] ) )
            throw new RuntimeException( ezpI18n::tr( 'explayouts/history', 'This version cannot be read.' ) );
        if ( !isset( $document['format'] ) || (int)$document['format'] !== self::FORMAT )
            throw new RuntimeException( ezpI18n::tr( 'explayouts/history', 'This version was stored in a format this installation does not know.' ) );
        foreach ( array_keys( self::PARTS ) as $part )
            if ( !isset( $document[$part] ) || !is_array( $document[$part] ) )
                $document[$part] = array();
        return $document;
    }

    /**
     * Makes a version the draft of its layout, in place of the draft there is. Nothing is published, and the version
     * stays. The name and whether the layout is shared are those of the published layout, as other layouts can use it by
     * now. A zone linked to a layout that is gone, or not shared any more, comes back without its link.
     *
     * @param string[] $unlinked receives the identifiers of the zones whose link is gone
     * @return expLayoutsLayout the draft
     * @throws RuntimeException when the version cannot be restored; nothing is changed then
     */
    static function restore( expLayoutsLayoutVersion $version, &$unlinked = array() ): expLayoutsLayout
    {
        $unlinked = array();
        $document = self::read( $version );
        $identifier = (string)$version->attribute( 'layout_identifier' );
        $published = expLayoutsLayout::fetchByIdentifier( $identifier, 2 );
        if ( !$published instanceof expLayoutsLayout || !$version->belongsTo( $published ) )
            throw new RuntimeException( ezpI18n::tr( 'explayouts/history', 'Only a version of a published layout can be restored.' ) );

        $db = eZDB::instance();
        $db->begin();
        try
        {
            self::lock( (int)$published->attribute( 'id' ) );
            $draft = expLayoutsLayout::fetchByIdentifier( $identifier, 1 );
            if ( $draft instanceof expLayoutsLayout )
            {
                self::removeContent( $draft );
                $draft->remove();
            }
            $draft = self::insert( $document, $published, $unlinked );
        }
        catch ( Throwable $e )
        {
            $db->rollback();
            throw $e;
        }
        $db->commit();
        return $draft;
    }

    /** Inserts a document as a draft under new ids; the blocks keep their uuid. */
    private static function insert( array $document, expLayoutsLayout $published, array &$unlinked ): expLayoutsLayout
    {
        $row = $document['layout'];
        $oldId = isset( $row['id'] ) ? (int)$row['id'] : 0;
        unset( $row['id'] );
        $draft = new expLayoutsLayout( array(
            'identifier' => (string)$published->attribute( 'identifier' ),
            'name' => (string)$published->attribute( 'name' ),
            'shared' => (int)$published->attribute( 'shared' ),
            'created' => (int)$published->attribute( 'created' ),
            'modified' => time(),
            'status' => 1,
        ) + $row );
        $draft->store();

        $newIds = array( 'layout' => array( $oldId => (int)$draft->attribute( 'id' ) ) );
        foreach ( self::PARTS as $part => list( $class, $column, $parent ) )
        {
            $newIds[$part] = array();
            $rows = $part === 'blocks' ? self::parentsFirst( $document[$part] ) : $document[$part];
            foreach ( $rows as $row )
            {
                $id = (int)$row['id'];
                unset( $row['id'] );
                if ( !isset( $newIds[$parent][(int)$row[$column]] ) )
                    continue;
                $row[$column] = $newIds[$parent][(int)$row[$column]];
                if ( array_key_exists( 'layout_id', $row ) )
                    $row['layout_id'] = (int)$draft->attribute( 'id' );
                if ( array_key_exists( 'status', $row ) )
                    $row['status'] = 1;
                if ( $part === 'zones' && !self::linkExists( $row ) )
                {
                    $unlinked[] = (string)$row['identifier'];
                    $row['linked_layout_id'] = null;
                    $row['linked_zone_identifier'] = null;
                }
                if ( $part === 'blocks' && (int)$row['parent_id'] > 0 )
                {
                    if ( !isset( $newIds['blocks'][(int)$row['parent_id']] ) )
                        continue;
                    $row['parent_id'] = $newIds['blocks'][(int)$row['parent_id']];
                }
                $object = new $class( $row );
                $object->store();
                $newIds[$part][$id] = (int)$object->attribute( 'id' );
            }
        }
        return $draft;
    }

    /** Whether the link of a zone row leads to a zone of a published shared layout; true for a zone without a link. */
    private static function linkExists( array $row ): bool
    {
        $layoutId = isset( $row['linked_layout_id'] ) ? (int)$row['linked_layout_id'] : 0;
        $zone = isset( $row['linked_zone_identifier'] ) ? (string)$row['linked_zone_identifier'] : '';
        if ( $layoutId <= 0 || $zone === '' )
            return true;
        $layout = expLayoutsLayout::fetch( $layoutId );
        return $layout instanceof expLayoutsLayout && (int)$layout->attribute( 'status' ) === 2 && $layout->isShared()
            && expLayoutsZone::fetchByLayoutAndIdentifier( $layoutId, $zone, 2 ) instanceof expLayoutsZone;
    }

    /** The block rows with every container before the blocks in it; blocks in a circle or without their container last. */
    private static function parentsFirst( array $rows ): array
    {
        $sorted = array();
        $known = array();
        do
        {
            $found = false;
            foreach ( $rows as $key => $row )
            {
                if ( (int)$row['parent_id'] > 0 && !isset( $known[(int)$row['parent_id']] ) )
                    continue;
                $known[(int)$row['id']] = true;
                $sorted[] = $row;
                unset( $rows[$key] );
                $found = true;
            }
        } while ( $found && $rows );
        return array_merge( $sorted, array_values( $rows ) );
    }

    /**
     * Prepares a version for the page as expLayoutsRenderer::prepareLayout() does for a layout, without writing
     * anything: its rows are read from the document (expLayoutsVersionRows). Linked zones, contents and queries show
     * what they are today.
     *
     * @param string|null $languageCode
     * @return array|false
     */
    static function prepare( expLayoutsLayoutVersion $version, $languageCode = null )
    {
        $layout = expLayoutsVersionRows::load( self::read( $version ) );
        return expLayoutsRenderer::prepareLayout( $layout, (int)$layout->attribute( 'status' ), true, $languageCode );
    }

    /** Removes the zones of a layout row with everything in them, not the row itself. */
    static function removeContent( expLayoutsLayout $layout ): void
    {
        $status = (int)$layout->attribute( 'status' );
        $ids = array( 'layout' => array( (int)$layout->attribute( 'id' ) ) );
        foreach ( self::PARTS as $part => list( $class, $column, $parent ) )
        {
            $ids[$part] = array();
            foreach ( self::select( $class, $column, $ids[$parent] ) as $row )
            {
                if ( ( $part !== 'zones' && $part !== 'blocks' ) || (int)$row['status'] === $status )
                    $ids[$part][] = (int)$row['id'];
            }
        }
        $db = eZDB::instance();
        foreach ( array_reverse( array_keys( self::PARTS ) ) as $part )
        {
            $table = self::table( self::PARTS[$part][0] );
            foreach ( array_chunk( $ids[$part], self::CHUNK ) as $chunk )
                $db->query( "DELETE FROM $table WHERE id IN ( " . implode( ', ', $chunk ) . ' )' );
        }
    }

    private static function table( string $class ): string
    {
        return (string)$class::definition()['name'];
    }

    /**
     * The rows of a class's table whose column has one of the values, with all columns, by id.
     *
     * @param int[] $values
     * @return array[]
     */
    private static function select( string $class, string $column, array $values ): array
    {
        $db = eZDB::instance();
        $table = self::table( $class );
        $found = array();
        foreach ( array_chunk( array_map( 'intval', $values ), self::CHUNK ) as $chunk )
        {
            $rows = $db->arrayQuery( "SELECT * FROM $table WHERE $column IN ( " . implode( ', ', $chunk ) . ' ) ORDER BY id' );
            if ( !is_array( $rows ) )
                throw new RuntimeException( "The rows of $table could not be read." );
            foreach ( $rows as $row )
            {
                $row = array_change_key_case( $row, CASE_LOWER );
                unset( $row['_id'] );
                $found[] = array_map( static function ( $value ) { return $value === null ? null : (string)$value; }, $row );
            }
        }
        return $found;
    }
}
