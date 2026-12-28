<?php
/**
 * The schema files, the update files and the database description of explayouts describe the table for block
 * parameter translations and the main language column of a layout, and the SQLite update file produces the same
 * schema as a fresh install.
 *
 * Run: php vendor/bin/phpunit --no-coverage extension/explayouts/tests/TranslationSchemaFilesTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
use PHPUnit\Framework\TestCase;

class TranslationSchemaFilesTest extends TestCase
{
    const TABLE = 'explayouts_block_parameter_translation';
    const UPDATE = '1.5/dbupdate-1.4.43-1.5.0.sql';
    const UPDATE_16 = '1.6/dbupdate-1.5.2-1.6.0.sql';

    private static function root(): string
    {
        return dirname( __DIR__ );
    }

    private static function read( string $relative ): string
    {
        $path = self::root() . '/' . $relative;
        self::assertFileExists( $path );
        return (string)file_get_contents( $path );
    }

    private static function schemaFiles(): array
    {
        return array( 'mysql', 'pgsql', 'postgresql', 'sqlite', 'oracle' );
    }

    private static function updateDialects(): array
    {
        return array( 'mysql', 'postgresql', 'sqlite', 'oracle' );
    }

    private static function layoutBlock( string $sql ): string
    {
        $this_ = preg_match( '/CREATE TABLE (IF NOT EXISTS )?explayouts_layout\s*\((.*?)\n\)/s', $sql, $m );
        self::assertSame( 1, $this_, 'explayouts_layout table not found' );
        return $m[2];
    }

    public function testEverySchemaFileCreatesTheTranslationTable(): void
    {
        foreach ( self::schemaFiles() as $dialect )
        {
            $sql = self::read( "sql/$dialect/schema.sql" );
            $this->assertMatchesRegularExpression( '/CREATE TABLE (IF NOT EXISTS )?' . self::TABLE . '\b/', $sql, $dialect );
            foreach ( array( 'block_id', 'name', 'language_code', 'value', 'source_hash', 'outdated', 'modified' ) as $column )
                $this->assertMatchesRegularExpression( '/\b' . $column . '\b/', $this->tableBlock( $sql ), "$dialect $column" );
        }
    }

    /**
     * A content language is one bit of a 64 bit number: the copies of the tag tables hold it as eztags does.
     */
    public function testTheLanguageColumnsOfTheTagsHoldSixtyFourBits(): void
    {
        $columns = array( 'eztags' => array( 'main_language_id', 'language_mask' ), 'eztags_keyword' => array( 'language_id' ) );
        $schema = null;
        include self::root() . '/share/db_schema.dba';
        foreach ( $columns as $table => $names )
        {
            foreach ( $names as $name )
            {
                $this->assertSame( 'bigint', $schema[$table]['fields'][$name]['type'], "share/db_schema.dba $table.$name" );
                foreach ( array( 'mysql', 'pgsql', 'postgresql' ) as $dialect )
                {
                    $found = preg_match( '/CREATE TABLE (?:IF NOT EXISTS )?' . $table . ' \((.*?)\n\)/s', self::read( "sql/$dialect/schema.sql" ), $m );
                    $this->assertSame( 1, $found, "$dialect $table" );
                    $this->assertMatchesRegularExpression( '/^\s*' . $name . ' bigint\b/m', $m[1], "$dialect $table.$name" );
                }
            }
        }
    }

    private function tableBlock( string $sql ): string
    {
        $this->assertSame( 1, preg_match( '/CREATE TABLE (IF NOT EXISTS )?' . self::TABLE . '\s*\((.*?)\n\)/s', $sql, $m ) );
        return $m[2];
    }

    public function testEverySchemaFileHasTheMainLanguageColumn(): void
    {
        foreach ( self::schemaFiles() as $dialect )
            $this->assertStringContainsString( 'main_language_code', self::layoutBlock( self::read( "sql/$dialect/schema.sql" ) ), $dialect );
    }

    public function testEverySchemaAndUpdateFileHasTheWaitingRuleColumn(): void
    {
        foreach ( self::schemaFiles() as $dialect )
        {
            $sql = self::read( "sql/$dialect/schema.sql" );
            $this->assertSame( 1, preg_match( '/CREATE TABLE (IF NOT EXISTS )?explayouts_rule\s*\((.*?)\n\)/s', $sql, $m ), $dialect );
            $this->assertStringContainsString( 'activate_with_layout', $m[2], $dialect );
        }
        foreach ( self::updateDialects() as $dialect )
            $this->assertMatchesRegularExpression( '/ALTER TABLE explayouts_rule ADD .*activate_with_layout/', self::read( "update/database/$dialect/" . self::UPDATE ), $dialect );
    }

    /** The update of 1.6 creates in an older database what a new installation gets from the schema file. */
    public function testTheUpdateOf16IsPartOfEverySchemaFile(): void
    {
        require_once self::root() . '/classes/explayoutsinstall.php';
        foreach ( self::updateDialects() as $dialect )
        {
            $schema = expLayoutsInstall::ownStatements( self::read( "sql/$dialect/schema.sql" ) );
            foreach ( expLayoutsInstall::ownStatements( self::read( "update/database/$dialect/" . self::UPDATE_16 ) ) as $statement )
                if ( strpos( $statement, 'explayouts_layout_version' ) !== false )
                    $this->assertContains( $statement, $schema, "$dialect: " . strtok( $statement, "\n" ) );
        }
    }

    /** The columns of the display settings are in every file that describes the tables. */
    public function testEverySchemaAndUpdateFileHasTheColumnsOfTheDisplaySettings(): void
    {
        $schema = array();
        include self::root() . '/share/db_schema.dba';
        foreach ( array( 'explayouts_layout' => array( 'description' ), 'explayouts_block' => array( 'config', 'always_available', 'translatable' ),
                         'explayouts_collection_item' => array( 'view_type', 'config' ) ) as $table => $columns )
        {
            foreach ( $columns as $column )
            {
                $this->assertArrayHasKey( $column, $schema[$table]['fields'], "share/db_schema.dba $table" );
                foreach ( self::schemaFiles() as $dialect )
                {
                    $this->assertSame( 1, preg_match( '/CREATE TABLE (IF NOT EXISTS )?' . $table . '\s*\((.*?)\n\)/s', self::read( "sql/$dialect/schema.sql" ), $m ), "$dialect $table" );
                    $this->assertMatchesRegularExpression( '/^\s*[`"]?' . $column . '[`"]? /m', $m[2], "$dialect $table" );
                }
                foreach ( self::updateDialects() as $dialect )
                    $this->assertMatchesRegularExpression( "/ALTER TABLE $table ADD (COLUMN )?(IF NOT EXISTS )?[(`\"]*$column\\b/", self::read( "update/database/$dialect/" . self::UPDATE_16 ), "$dialect $table" );
            }
        }
    }

    public function testPostgresqlCopiesAreIdentical(): void
    {
        $strip = static function ( string $sql ): string
        {
            return implode( "\n", array_filter( explode( "\n", $sql ), static function ( $line ) { return strncmp( ltrim( $line ), '--', 2 ) !== 0; } ) );
        };
        $this->assertSame( $strip( self::read( 'sql/pgsql/schema.sql' ) ), $strip( self::read( 'sql/postgresql/schema.sql' ) ) );
    }

    public function testOracleNames(): void
    {
        foreach ( array( 'sql/oracle/schema.sql', 'update/database/oracle/' . self::UPDATE ) as $file )
        {
            $sql = self::read( $file );
            $this->assertStringContainsString( 'se_explayouts_block_parameter_', $sql, $file );
            $this->assertStringContainsString( 'explayouts_block_para_4c5ae_tr', $sql, $file );
            foreach ( explode( "\n", $sql ) as $line )
                if ( stripos( $line, 'CREATE OR REPLACE TRIGGER' ) !== false )
                    $this->assertStringEndsWith( 'END;;', rtrim( $line ), "$file trigger line" );
        }
    }

    public function testMongoDescription(): void
    {
        $data = json_decode( self::read( 'sql/mongodb/schema.json' ), true );
        $this->assertIsArray( $data );
        $found = null;
        foreach ( $data['collections'] as $collection )
            if ( $collection['name'] === self::TABLE )
                $found = $collection;
        $this->assertNotNull( $found, 'collection missing' );
        $unique = false;
        foreach ( $found['indexes'] as $index )
            if ( array_keys( $index['keys'] ) === array( 'block_id', 'name', 'language_code' ) && !empty( $index['options']['unique'] ) )
                $unique = true;
        $this->assertTrue( $unique, 'unique index on block_id, name, language_code' );
    }

    /**
     * Every explayouts table of share/db_schema.dba is a collection of the MongoDB description, and the uuid index
     * belongs to the blocks, whose column it is (it was on the zones, which have no uuid).
     */
    public function testMongoDescriptionCoversEveryTable(): void
    {
        $schema = ( static function ( string $file )
        {
            include $file;
            return $schema;
        } )( self::root() . '/share/db_schema.dba' );
        $data = json_decode( self::read( 'sql/mongodb/schema.json' ), true );
        $collections = array();
        foreach ( $data['collections'] as $collection )
            $collections[$collection['name']] = $collection;
        foreach ( array_keys( $schema ) as $table )
            if ( strpos( $table, 'explayouts_' ) === 0 )
                $this->assertArrayHasKey( $table, $collections, "collection $table" );
        $uuidOn = array();
        foreach ( $collections as $name => $collection )
            foreach ( $collection['indexes'] as $index )
                if ( array_keys( $index['keys'] ) === array( 'uuid' ) )
                    $uuidOn[] = $name;
        $this->assertSame( array( 'explayouts_block' ), $uuidOn );
    }

    public function testDbaMatchesMysql(): void
    {
        $schema = ( static function ( string $file )
        {
            include $file;
            return $schema;
        } )( self::root() . '/share/db_schema.dba' );

        $this->assertArrayHasKey( self::TABLE, $schema );
        $fields = $schema[self::TABLE]['fields'];
        $expected = array(
            'block_id' => array( 'int', 11 ), 'id' => array( 'auto_increment', null ),
            'language_code' => array( 'varchar', 20 ), 'modified' => array( 'int', 11 ),
            'name' => array( 'varchar', 255 ), 'outdated' => array( 'int', 11 ),
            'source_hash' => array( 'char', 40 ), 'value' => array( 'text', null ),
        );
        $this->assertSame( array_keys( $expected ), array_keys( $fields ) );
        foreach ( $expected as $name => $spec )
        {
            $this->assertSame( $spec[0], $fields[$name]['type'], $name );
            if ( $spec[1] !== null )
                $this->assertSame( $spec[1], $fields[$name]['length'], $name );
        }
        $this->assertSame( array( 'PRIMARY', 'idx_block_parameter_translation_block', 'idx_block_parameter_translation_block_name_language' ),
                           array_keys( $schema[self::TABLE]['indexes'] ) );
        $layout = $schema['explayouts_layout']['fields']['main_language_code'];
        $this->assertSame( 'varchar', $layout['type'] );
        $this->assertSame( 20, $layout['length'] );
        $this->assertSame( '1', (string)$layout['not_null'] );
        $this->assertSame( '', $layout['default'] );
        $waiting = $schema['explayouts_rule']['fields']['activate_with_layout'];
        $this->assertSame( 'varchar', $waiting['type'] );
        $this->assertSame( 255, $waiting['length'] );
        $this->assertSame( '', $waiting['default'] );
    }

    private static function describe( PDO $pdo, string $table ): array
    {
        $columns = array();
        foreach ( $pdo->query( "PRAGMA table_info($table)" )->fetchAll( PDO::FETCH_ASSOC ) as $row )
            $columns[$row['name']] = array( $row['type'], $row['notnull'], $row['dflt_value'], $row['pk'] );
        ksort( $columns );
        return $columns;
    }

    private static function indexNames( PDO $pdo, string $table ): array
    {
        $names = array_column( $pdo->query( "PRAGMA index_list($table)" )->fetchAll( PDO::FETCH_ASSOC ), 'name' );
        sort( $names );
        return $names;
    }

    public function testSqliteUpgradeEqualsFreshInstall(): void
    {
        if ( !in_array( 'sqlite', PDO::getAvailableDrivers(), true ) )
            $this->markTestSkipped( 'pdo_sqlite is not available' );

        $old = new PDO( 'sqlite::memory:' );
        $old->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
        $old->exec( self::read( 'tests/fixtures/schema-1.4.43-sqlite.sql' ) );
        $old->exec( self::read( 'update/database/sqlite/' . self::UPDATE ) );
        $old->exec( self::read( 'update/database/sqlite/' . self::UPDATE_16 ) );

        $fresh = new PDO( 'sqlite::memory:' );
        $fresh->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
        $fresh->exec( self::read( 'sql/sqlite/schema.sql' ) );

        foreach ( array( self::TABLE, 'explayouts_layout', 'explayouts_rule', 'explayouts_layout_version', 'explayouts_block', 'explayouts_collection_item' ) as $table )
        {
            $this->assertNotSame( array(), self::describe( $fresh, $table ), $table );
            // uuid of a block came between the fixture and 1.5 and has an update of its own
            $columns = self::describe( $fresh, $table );
            if ( $table === 'explayouts_block' )
                unset( $columns['uuid'] );
            $this->assertEquals( $columns, self::describe( $old, $table ), "columns of $table" );
            $this->assertSame( array_values( array_diff( self::indexNames( $fresh, $table ), array( 'idx_block_uuid' ) ) ), self::indexNames( $old, $table ), "indexes of $table" );
        }
    }

    public function testEveryUpdateFileOnlyTouchesOwnTables(): void
    {
        require_once self::root() . '/classes/explayoutsinstall.php';
        foreach ( self::updateDialects() as $dialect )
        foreach ( array( self::UPDATE, self::UPDATE_16 ) as $update )
        {
            $sql = self::read( "update/database/$dialect/$update" );
            $own = expLayoutsInstall::ownStatements( $sql );
            $this->assertGreaterThan( 0, count( $own ), $dialect );

            $all = array();
            foreach ( preg_split( '/;[\s]*$/m', $sql ) as $query )
            {
                $query = trim( preg_replace( '/^(\s*--[^\n]*\n?)+/', '', trim( $query ) . "\n" ) );
                if ( $query !== '' )
                    $all[] = $query;
            }
            $this->assertSame( $own, $all, "$dialect: every statement is an own statement" );
        }
    }
}
