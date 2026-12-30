<?php
/**
 * Brings the database of an existing explayouts installation to the current schema: the table for block parameter
 * translations, the main language column of a layout, the column of a rule that waits for a layout and the table of
 * replaced layout versions. The package
 * keeps no schema version, so a statement of the update file is pending when the object it creates is missing, and
 * running the upgrade a second time changes nothing.
 * bin/php/upgrade.php is the command line front end.
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
class expLayoutsSchemaUpgrade
{
    /** The update file of 1.5, relative to extension/explayouts/update/database/<dialect>/ */
    const UPDATE_FILE = '1.5/dbupdate-1.4.43-1.5.0.sql';

    /** The update file of 1.6. Layouts are shown, edited and published without it, so it is no part of isPending(). */
    const FEATURE_FILE = '1.6/dbupdate-1.5.2-1.6.0.sql';

    const TRANSLATION_TABLE = 'explayouts_block_parameter_translation';
    const LAYOUT_TABLE = 'explayouts_layout';
    const MAIN_LANGUAGE_COLUMN = 'main_language_code';
    const RULE_TABLE = 'explayouts_rule';
    const WAITING_COLUMN = 'activate_with_layout';

    /** @var bool|null answer of isPending() in this request */
    private static $pending = null;

    /** @var string|null the request $pending belongs to */
    private static $pendingRequest = null;

    /**
     * The kind of SQL a database driver speaks.
     *
     * @param string $databaseName eZDBInterface::databaseName()
     * @return string|false mysql, postgresql, sqlite, oracle or mongo; false when the driver is not known
     */
    static function dialect( $databaseName )
    {
        switch ( strtolower( (string)$databaseName ) )
        {
            case 'mysql':
            case 'mysqli':
            case 'pdo_mysql':
                return 'mysql';
            case 'postgresql':
            case 'pgsql':
            case 'pdo_pgsql':
                return 'postgresql';
            case 'sqlite':
            case 'sqlite3':
            case 'pdo_sqlite':
                return 'sqlite';
            case 'oracle':
                return 'oracle';
            case 'mongo':
            case 'mongodb':
                return 'mongo';
        }
        return false;
    }

    /**
     * Whether a table exists. eZDBInterface::eZTableList() lists tables whose name starts with "ez" only, which leaves
     * out explayouts_*, so the list of all relations is read.
     *
     * @param eZDBInterface $db
     * @param string $table
     * @return bool
     */
    static function tableExists( $db, $table )
    {
        if ( self::dialect( $db->databaseName() ) === 'sqlite' )
        {
            // the kernel's list for SQLite names the ez* tables only
            $rows = $db->arrayQuery( "SELECT name FROM sqlite_master WHERE type = 'table' AND lower( name ) = '" . $db->escapeString( strtolower( $table ) ) . "'" );
            return is_array( $rows ) && count( $rows ) > 0;
        }
        $tables = $db->relationList( eZDBInterface::RELATION_TABLE );
        if ( !is_array( $tables ) )
            return false;
        foreach ( $tables as $key => $name )
        {
            // a list of names, or name => type
            $name = is_string( $name ) ? $name : $key;
            if ( strcasecmp( (string)$name, $table ) === 0 )
                return true;
        }
        return false;
    }

    /**
     * @param eZDBInterface $db
     * @param string $table
     * @param string $column
     * @return bool
     */
    static function columnExists( $db, $table, $column )
    {
        $table = $db->escapeString( $table );
        $column = $db->escapeString( $column );
        switch ( self::dialect( $db->databaseName() ) )
        {
            case 'mysql':
                $rows = $db->arrayQuery( "SHOW COLUMNS FROM `$table` LIKE '" . addcslashes( $column, '_%' ) . "'" );
                return is_array( $rows ) && count( $rows ) > 0;
            case 'sqlite':
                $rows = $db->arrayQuery( "PRAGMA table_info($table)" );
                if ( is_array( $rows ) )
                    foreach ( $rows as $row )
                        if ( isset( $row['name'] ) && strtolower( $row['name'] ) === strtolower( $column ) )
                            return true;
                return false;
            case 'postgresql':
                $rows = $db->arrayQuery( "SELECT column_name FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = '$table' AND column_name = '$column'" );
                return is_array( $rows ) && count( $rows ) > 0;
            case 'oracle':
                $rows = $db->arrayQuery( "SELECT column_name FROM user_tab_columns WHERE table_name = '" . strtoupper( $table ) . "' AND column_name = '" . strtoupper( $column ) . "'" );
                return is_array( $rows ) && count( $rows ) > 0;
        }
        return false;
    }

    /**
     * The statements of an update file that still have to run: one that names the waiting column when that column is
     * missing from explayouts_rule, one that names the main language column when that column is missing from
     * explayouts_layout, and every other one when the translation table is missing. All are looked at once, before
     * anything runs.
     *
     * @param eZDBInterface $db
     * @param string $sql contents of the update file
     * @return string[]
     */
    static function pendingStatements( $db, $sql )
    {
        $tableMissing = !self::tableExists( $db, self::TRANSLATION_TABLE );
        $columnMissing = !self::columnExists( $db, self::LAYOUT_TABLE, self::MAIN_LANGUAGE_COLUMN );
        $waitingMissing = !self::columnExists( $db, self::RULE_TABLE, self::WAITING_COLUMN );

        $pending = array();
        foreach ( expLayoutsInstall::ownStatements( $sql ) as $statement )
        {
            if ( stripos( $statement, self::WAITING_COLUMN ) !== false )
                $isPending = $waitingMissing;
            else
                $isPending = stripos( $statement, self::MAIN_LANGUAGE_COLUMN ) !== false ? $columnMissing : $tableMissing;
            if ( $isPending )
                $pending[] = $statement;
        }
        return $pending;
    }

    /**
     * The statements of the update file of 1.6 that still have to run: ALTER TABLE for a column that is missing, the
     * others when the table of replaced layout versions is missing.
     *
     * @param eZDBInterface $db
     * @param string $sql contents of the update file
     * @return string[]
     */
    static function pendingFeatureStatements( $db, $sql )
    {
        $tableMissing = !self::tableExists( $db, expLayoutsHistory::TABLE );
        $pending = array();
        foreach ( expLayoutsInstall::ownStatements( $sql ) as $statement )
        {
            $isPending = preg_match( '/^ALTER TABLE (explayouts_(?:layout|block|collection_item)) ADD (?:COLUMN )?\(?(\w+)/i', trim( $statement ), $match )
                ? !self::columnExists( $db, $match[1], $match[2] )
                : $tableMissing;
            if ( $isPending )
                $pending[] = $statement;
        }
        return $pending;
    }

    /**
     * What the features of 1.6 miss in the database, for a notice; the site, the editor and publishing work without.
     *
     * @return string[] names of tables and columns
     */
    static function missingFeatures()
    {
        try
        {
            $db = eZDB::instance();
            if ( !$db || !$db->isConnected() || !self::tableExists( $db, self::LAYOUT_TABLE ) )
                return array();
            $missing = self::tableExists( $db, expLayoutsHistory::TABLE ) ? array() : array( expLayoutsHistory::TABLE );
            if ( !expLayoutsBlock::hasExtraColumns() )
                $missing[] = 'explayouts_block.config';
            return $missing;
        }
        catch ( Throwable $e )
        {
            return array();
        }
    }

    /**
     * Whether the database still has the schema of an earlier version: explayouts_layout exists but has no main
     * language column, or explayouts_rule has no waiting column. Looked at once per request. A database without the
     * table (nothing installed yet), a driver that has no columns (MongoDB) and a database that cannot be read are not
     * pending.
     *
     * @return bool
     */
    static function isPending()
    {
        $request = isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (string)$_SERVER['REQUEST_TIME_FLOAT'] : null;
        if ( self::$pending !== null && $request === self::$pendingRequest )
            return self::$pending;

        self::$pendingRequest = $request;
        self::$pending = false;
        try
        {
            $db = eZDB::instance();
            if ( $db && $db->isConnected()
                && in_array( self::dialect( $db->databaseName() ), array( 'mysql', 'postgresql', 'sqlite', 'oracle' ), true )
                && self::tableExists( $db, self::LAYOUT_TABLE ) )
            {
                self::$pending = !self::columnExists( $db, self::LAYOUT_TABLE, self::MAIN_LANGUAGE_COLUMN )
                    || ( self::tableExists( $db, self::RULE_TABLE ) && !self::columnExists( $db, self::RULE_TABLE, self::WAITING_COLUMN ) );
            }
        }
        catch ( Throwable $e )
        {
            self::$pending = false;
        }
        return self::$pending;
    }

    /** Forgets the answer of isPending(), for a caller that has changed the schema. */
    static function forgetPending()
    {
        self::$pending = null;
        self::$pendingRequest = null;
    }

    /**
     * The notice the setup and dashboard views show while the upgrade is pending, '' when nothing is.
     *
     * @return string
     */
    static function pendingNotice()
    {
        if ( !self::isPending() )
            return self::missingFeatures() ? ezpI18n::tr( 'explayouts/schema', 'The database of the layouts has no place for layout versions and for the display settings of blocks yet, so publishing keeps no old versions and those settings cannot be made. Everything else works. Run "php extension/explayouts/bin/php/upgrade.php -s <siteaccess> --dry-run" and then without --dry-run once for each database.' ) : '';
        return ezpI18n::tr( 'explayouts/schema', 'The database of the layouts has the schema of an earlier version. Run "php extension/explayouts/bin/php/upgrade.php -s <siteaccess> --dry-run" and then without --dry-run once for each database. Layouts are not shown on the site until then.' );
    }

    /**
     * Sets the main language of the layouts that have none, in every status, through expLayoutsLayout objects so that
     * every database driver is served.
     *
     * @param string $languageCode locale, e.g. ger-DE
     * @param bool $dryRun count only
     * @return int the number of layouts
     */
    static function fillMainLanguage( $languageCode, $dryRun )
    {
        $layouts = expLayoutsLayout::fetchList( false, true );
        $count = 0;
        if ( !is_array( $layouts ) )
            return 0;
        foreach ( $layouts as $layout )
        {
            if ( (string)$layout->attribute( 'main_language_code' ) !== '' )
                continue;
            $count++;
            if ( !$dryRun )
            {
                $layout->setAttribute( 'main_language_code', $languageCode );
                $layout->store();
            }
        }
        return $count;
    }

    /**
     * Runs the pending statements of the update file in file order, then the data step. The first failing statement
     * stops the run.
     *
     * @param eZDBInterface $db
     * @param string $languageCode main language for layouts that have none
     * @param bool $dryRun report only, change nothing
     * @return array database, dialect, pending (string[]), executed (int), language, layouts (int), errors (string[]),
     *               notices (string[]: what needs a person and stopped nothing)
     */
    static function run( $db, $languageCode, $dryRun )
    {
        $result = array(
            'database' => $db->DB,
            'dialect' => self::dialect( $db->databaseName() ),
            'pending' => array(),
            'executed' => 0,
            'language' => $languageCode,
            'layouts' => 0,
            'errors' => array(),
            'notices' => array(),
        );

        if ( $result['dialect'] === false )
        {
            $result['errors'][] = 'The database type ' . $db->databaseName() . ' is not known.';
            return $result;
        }

        if ( $result['dialect'] === 'mongo' )
        {
            $schemaFile = dirname( __DIR__ ) . '/sql/mongodb/schema.json';
            if ( $dryRun )
            {
                $result['notices'] = expLayoutsMongoInstaller::duplicates( $schemaFile );
            }
            else
            {
                $install = expLayoutsMongoInstaller::install( $schemaFile );
                $result['notices'] = $install['duplicates'];
                if ( $install['errors'] )
                {
                    $result['errors'] = $install['errors'];
                    return $result;
                }
            }
            $result['layouts'] = self::fillMainLanguage( $languageCode, $dryRun );
            return $result;
        }

        $file = eZSys::rootDir() . '/extension/explayouts/update/database/' . $result['dialect'] . '/' . self::UPDATE_FILE;
        if ( !is_file( $file ) )
        {
            $result['errors'][] = 'The update file ' . $file . ' is missing.';
            return $result;
        }

        $featureFile = eZSys::rootDir() . '/extension/explayouts/update/database/' . $result['dialect'] . '/' . self::FEATURE_FILE;
        if ( !is_file( $featureFile ) )
        {
            $result['errors'][] = 'The update file ' . $featureFile . ' is missing.';
            return $result;
        }

        $result['pending'] = array_merge(
            self::pendingStatements( $db, (string)file_get_contents( $file ) ),
            self::pendingFeatureStatements( $db, (string)file_get_contents( $featureFile ) ) );

        if ( !$dryRun )
        {
            foreach ( $result['pending'] as $statement )
            {
                if ( $db->query( $statement ) === false )
                {
                    $error = $db->errorMessage();
                    $result['errors'][] = strtok( $statement, "\n" ) . ': ' . ( $error ? $error : 'unknown error' );
                    return $result;
                }
                $result['executed']++;
            }
            self::forgetPending();
            expLayoutsHistory::forgetAvailable();
            expLayoutsBlock::resetUuidColumn();
        }

        // On a dry run the column may still be missing, and nothing can be read through it: count the rows instead
        if ( $dryRun && self::columnExists( $db, self::LAYOUT_TABLE, self::MAIN_LANGUAGE_COLUMN ) === false )
        {
            $rows = $db->arrayQuery( 'SELECT COUNT(*) AS layout_count FROM ' . self::LAYOUT_TABLE );
            $result['layouts'] = is_array( $rows ) && $rows ? (int)current( array_change_key_case( $rows[0], CASE_LOWER ) ) : 0;
        }
        else
        {
            $result['layouts'] = self::fillMainLanguage( $languageCode, $dryRun );
        }
        return $result;
    }
}
