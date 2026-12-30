<?php
/**
 * Creates the collections and indexes of sql/mongodb/schema.json in the site's own database.
 *
 * Rows are never changed or removed: where existing rows stand against a unique index, the index is left out and the
 * rows are named, for a person to correct. The next run then makes the index.
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
class expLayoutsMongoInstaller
{
    /** How many groups of rows with the same values are named for one index */
    const NAMED_GROUPS = 20;

    /** How many rows of one group are named by their id */
    const NAMED_ROWS = 20;

    /**
     * @param string $schemaFile
     * @return array success (bool), created (int), indexes (int), error (string: errors and duplicates, for a page),
     *               errors (string[]), duplicates (string[], see duplicates())
     */
    static function install( $schemaFile )
    {
        $schema = self::schema( $schemaFile );
        if ( is_string( $schema ) )
            return self::result( 0, 0, array( $schema ), array() );

        $db = eZDB::instance();
        // collections and indexes are made outside a transaction
        if ( method_exists( $db, 'commitForDefinition' ) )
            $db->commitForDefinition();
        $database = $db->getClient()->selectDatabase( $db->DB );

        $existing = array();
        foreach ( $database->listCollections() as $info )
            $existing[$info->getName()] = true;

        $created = 0;
        $indexes = 0;
        $errors = array();
        $duplicates = array();
        foreach ( $schema['collections'] as $collectionDef )
        {
            $name = $collectionDef['name'];
            try
            {
                if ( !isset( $existing[$name] ) )
                {
                    $database->createCollection( $name );
                    $created++;
                }
                $collection = $database->selectCollection( $name );
                $present = self::presentIndexes( $collection );
            }
            catch ( Exception $e )
            {
                $errors[] = $name . ': ' . $e->getMessage();
                continue;
            }

            foreach ( self::indexes( $collectionDef ) as $index )
            {
                // The kernel makes the same indexes from share/db_schema.dba, under other names
                if ( self::isPresent( $index, $present ) )
                    continue;
                try
                {
                    $rows = $index['unique'] ? self::duplicateRows( $collection, $name, $index ) : array();
                    if ( $rows )
                    {
                        $duplicates = array_merge( $duplicates, $rows );
                        continue;
                    }
                    $collection->createIndex( $index['keys'], $index['options'] );
                    $indexes++;
                }
                catch ( Exception $e )
                {
                    $errors[] = $name . ' index: ' . $e->getMessage();
                }
            }
        }
        return self::result( $created, $indexes, $errors, $duplicates );
    }

    /**
     * The rows that stand against the unique indexes that are missing. Reads only.
     *
     * @param string $schemaFile
     * @return string[] one text for each group of rows with the same values, with their ids and without the values
     */
    static function duplicates( $schemaFile )
    {
        $schema = self::schema( $schemaFile );
        if ( is_string( $schema ) )
            return array();
        $db = eZDB::instance();
        $database = $db->getClient()->selectDatabase( $db->DB );
        $duplicates = array();
        foreach ( $schema['collections'] as $collectionDef )
        {
            $collection = $database->selectCollection( $collectionDef['name'] );
            $present = self::presentIndexes( $collection );
            foreach ( self::indexes( $collectionDef ) as $index )
                if ( $index['unique'] && !self::isPresent( $index, $present ) )
                    $duplicates = array_merge( $duplicates, self::duplicateRows( $collection, $collectionDef['name'], $index ) );
        }
        return $duplicates;
    }

    /**
     * @param string $schemaFile
     * @return array|string the schema, or why it cannot be installed
     */
    private static function schema( $schemaFile )
    {
        if ( !class_exists( 'MongoDB\Client' ) )
            return 'MongoDB PHP extension (mongodb) is not available.';
        $schema = json_decode( (string)file_get_contents( $schemaFile ), true );
        if ( !is_array( $schema ) || !isset( $schema['collections'] ) )
            return 'Invalid schema.json';
        if ( !method_exists( eZDB::instance(), 'getClient' ) )
            return 'Active database driver does not expose MongoDB client.';
        return $schema;
    }

    private static function result( $created, $indexes, array $errors, array $duplicates )
    {
        return array(
            'success' => !$errors && !$duplicates,
            'created' => $created,
            'indexes' => $indexes,
            'error' => implode( '; ', array_merge( $errors, $duplicates ) ),
            'errors' => $errors,
            'duplicates' => $duplicates,
        );
    }

    /**
     * @param array $collectionDef
     * @return array[] keys, options, unique
     */
    private static function indexes( array $collectionDef )
    {
        $indexes = array();
        foreach ( isset( $collectionDef['indexes'] ) && is_array( $collectionDef['indexes'] ) ? $collectionDef['indexes'] : array() as $indexDef )
        {
            if ( empty( $indexDef['keys'] ) || !is_array( $indexDef['keys'] ) )
                continue;
            $options = isset( $indexDef['options'] ) ? $indexDef['options'] : array();
            $indexes[] = array( 'keys' => $indexDef['keys'], 'options' => $options, 'unique' => !empty( $options['unique'] ) );
        }
        return $indexes;
    }

    /**
     * @param MongoDB\Collection $collection
     * @return array the keys of an index as text => whether one on them is unique
     */
    private static function presentIndexes( $collection )
    {
        $present = array();
        foreach ( $collection->listIndexes() as $index )
        {
            $keys = json_encode( $index->getKey() );
            $present[$keys] = !empty( $present[$keys] ) || $index->isUnique();
        }
        return $present;
    }

    /** An index on the same columns is enough whatever its name; for a unique one it has to be unique too. */
    private static function isPresent( array $index, array $present )
    {
        $keys = json_encode( $index['keys'] );
        return isset( $present[$keys] ) && ( $present[$keys] || !$index['unique'] );
    }

    /**
     * @param MongoDB\Collection $collection
     * @param string $name
     * @param array $index
     * @return string[]
     */
    private static function duplicateRows( $collection, $name, array $index )
    {
        $columns = array_keys( $index['keys'] );
        // a unique index takes a missing value for NULL
        $values = array();
        foreach ( $columns as $column )
            $values[$column] = array( '$ifNull' => array( '$' . $column, null ) );
        $groups = $collection->aggregate( array(
            array( '$sort' => array( 'id' => 1 ) ),
            array( '$group' => array( '_id' => $values, 'ids' => array( '$push' => '$id' ), 'number' => array( '$sum' => 1 ) ) ),
            array( '$match' => array( 'number' => array( '$gt' => 1 ) ) ),
            array( '$project' => array( 'number' => 1, 'ids' => array( '$slice' => array( '$ids', self::NAMED_ROWS ) ) ) ),
            array( '$sort' => array( 'ids' => 1 ) ),
        ), array( 'allowDiskUse' => true ) );

        $texts = array();
        $more = 0;
        foreach ( $groups as $group )
        {
            if ( count( $texts ) >= self::NAMED_GROUPS )
            {
                $more++;
                continue;
            }
            $ids = array();
            foreach ( $group['ids'] as $id )
                $ids[] = (string)$id;
            $unnamed = $group['number'] - count( $ids );
            $texts[] = "$name: {$group['number']} rows have the same " . implode( ', ', $columns ) . ' (id ' . implode( ', ', $ids )
                     . ( $unnamed > 0 ? " and $unnamed more" : '' ) . '). Nothing was removed; correct them and run this again, the unique index is missing until then';
        }
        if ( $more )
            $texts[] = "$name: $more more groups of rows have the same " . implode( ', ', $columns );
        return $texts;
    }
}
