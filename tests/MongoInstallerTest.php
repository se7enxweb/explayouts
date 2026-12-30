<?php
/**
 * The collections and indexes on MongoDB, in a database of its own that is dropped after each case. It runs when the
 * server is named: EXP_TEST_MONGO_URI (a mongodb:// address).
 *
 * @group database
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class MongoInstallerTest extends ezpTestCase
{
    /** Every unique index of sql/mysql/schema.sql but the ids */
    const UNIQUE = array(
        'explayouts_block_parameter' => array( 'block_id', 'name' ),
        'explayouts_block_parameter_translation' => array( 'block_id', 'name', 'language_code' ),
        'explayouts_collection' => array( 'block_id' ),
        'explayouts_collection_query' => array( 'collection_id' ),
        'explayouts_layout' => array( 'identifier', 'status' ),
        'explayouts_layout_version' => array( 'layout_identifier', 'version' ),
        'explayouts_share' => array( 'token' ),
    );

    private $previous;

    /** @var expMongoDB|null */
    private $db = null;

    /** @var string[] */
    private $databases = array();

    protected function setUp(): void
    {
        parent::setUp();
        $uri = (string)getenv( 'EXP_TEST_MONGO_URI' );
        if ( !extension_loaded( 'mongodb' ) || !class_exists( 'MongoDB\Client' ) || $uri === '' )
            $this->markTestSkipped( 'The PHP extension mongodb, the library mongodb/mongodb and EXP_TEST_MONGO_URI are needed.' );
        $parts = parse_url( $uri );
        $this->previous = isset( $GLOBALS['eZDBGlobalInstance'] ) ? $GLOBALS['eZDBGlobalInstance'] : null;
        $this->db = new expMongoDB( array( 'server' => $parts['host'], 'port' => isset( $parts['port'] ) ? $parts['port'] : 27017,
            'user' => isset( $parts['user'] ) ? rawurldecode( $parts['user'] ) : '', 'password' => isset( $parts['pass'] ) ? rawurldecode( $parts['pass'] ) : '',
            'database' => 'site_test_' . getmypid() . '_' . bin2hex( random_bytes( 4 ) ),
            'use_slave_server' => false, 'slave_server' => '', 'slave_port' => false, 'slave_user' => '', 'slave_password' => '', 'slave_database' => '',
            'socket' => false, 'charset' => 'utf-8', 'is_internal_charset' => false, 'builtin_encoding' => false, 'connect_retries' => 1,
            'use_persistent_connection' => false, 'show_errors' => false ) );
        $this->assertTrue( $this->db->isConnected(), 'no connection to MongoDB' );
        eZDB::setInstance( $this->db );
        $this->databases = $this->databaseNames();
    }

    protected function tearDown(): void
    {
        if ( $this->db )
        {
            $this->db->getClient()->dropDatabase( $this->db->DB );
            eZDB::setInstance( $this->previous );
        }
        parent::tearDown();
    }

    public function testEverythingIsInTheDatabaseOfTheSite(): void
    {
        $result = expLayoutsMongoInstaller::install( $this->schemaFile() );

        $this->assertSame( '', $result['error'] );
        $this->assertTrue( $result['success'] );
        $this->assertSame( 13, $result['created'] );
        foreach ( self::UNIQUE as $table => $columns )
            $this->assertSame( array( $columns ), $this->uniqueIndexes( $table ), $table );
        $this->assertSame( array( $this->db->DB ), array_values( array_diff( $this->databaseNames(), $this->databases ) ) );

        $again = expLayoutsMongoInstaller::install( $this->schemaFile() );
        $this->assertSame( array( true, 0, 0 ), array( $again['success'], $again['created'], $again['indexes'] ) );
    }

    public function testADatabaseNamedInTheFileIsNotUsed(): void
    {
        $schema = json_decode( (string)file_get_contents( $this->schemaFile() ), true );
        $this->assertArrayNotHasKey( 'database', $schema );
        $other = $this->db->DB . '_other';
        $file = tempnam( sys_get_temp_dir(), 'explayouts' );
        file_put_contents( $file, json_encode( array( 'database' => $other ) + $schema ) );
        $result = expLayoutsMongoInstaller::install( $file );
        unlink( $file );

        $this->assertTrue( $result['success'], $result['error'] );
        $this->assertNotContains( $other, $this->databaseNames() );
        $this->assertSame( array( array( 'identifier', 'status' ) ), $this->uniqueIndexes( 'explayouts_layout' ) );
    }

    /** The kernel makes the collections of an extension from share/db_schema.dba; its indexes have other names. */
    public function testIndexesOfTheKernelStay(): void
    {
        $schema = eZDbSchema::read( dirname( __DIR__ ) . '/share/db_schema.dba', true );
        $schema['instance'] = $this->db;
        $this->assertTrue( ( new expMongoSchema( $schema ) )->insertSchema( array( 'schema' => true, 'data' => false ) ) );
        $before = $this->uniqueIndexes( 'explayouts_layout' );
        $this->assertContains( array( 'identifier', 'status' ), $before );

        $result = expLayoutsMongoInstaller::install( $this->schemaFile() );

        $this->assertTrue( $result['success'], $result['error'] );
        $this->assertSame( $before, $this->uniqueIndexes( 'explayouts_layout' ) );
    }

    public function testRowsWithTheSameValuesAreNamedAndStay(): void
    {
        $this->layout( 3, 'front' );
        $this->layout( 9, 'front' );
        $this->layout( 10, 'front', 1 );
        // a missing value counts as NULL in a unique index
        $this->row( 'explayouts_collection', array( 'id' => 1, 'block_id' => null ) );
        $this->row( 'explayouts_collection', array( 'id' => 2 ) );
        $expected = array( 'explayouts_layout: 2 rows have the same identifier, status (id 3, 9)', 'explayouts_collection: 2 rows have the same block_id (id 1, 2)' );

        $named = expLayoutsMongoInstaller::duplicates( $this->schemaFile() );
        $result = expLayoutsMongoInstaller::install( $this->schemaFile() );

        $this->assertSame( $named, $result['duplicates'] );
        $this->assertCount( 2, $named );
        foreach ( $expected as $i => $text )
            $this->assertStringStartsWith( $text, $named[$i] );
        $this->assertSame( array(), $result['errors'] );
        $this->assertFalse( $result['success'] );
        $this->assertSame( 3, $this->rows( 'explayouts_layout' ) );
        $this->assertSame( 2, $this->rows( 'explayouts_collection' ) );
        $this->assertSame( array(), $this->uniqueIndexes( 'explayouts_layout' ) );
        $this->assertSame( array( array( 'token' ) ), $this->uniqueIndexes( 'explayouts_share' ) );

        $this->collection( 'explayouts_layout' )->updateOne( array( 'id' => 9 ), array( '$set' => array( 'identifier' => 'front_2' ) ) );
        $this->collection( 'explayouts_collection' )->updateOne( array( 'id' => 2 ), array( '$set' => array( 'block_id' => 5 ) ) );
        $this->assertTrue( expLayoutsMongoInstaller::install( $this->schemaFile() )['success'] );
        $this->assertSame( array( array( 'identifier', 'status' ) ), $this->uniqueIndexes( 'explayouts_layout' ) );
    }

    public function testOfManyRowsTheFirstAreNamed(): void
    {
        for ( $id = 25; $id > 0; $id-- )
            $this->row( 'explayouts_collection', array( 'id' => $id, 'block_id' => 7 ) );

        $named = expLayoutsMongoInstaller::duplicates( $this->schemaFile() );

        $this->assertCount( 1, $named );
        $this->assertStringStartsWith( 'explayouts_collection: 25 rows have the same block_id (id ' . implode( ', ', range( 1, 20 ) ) . ' and 5 more). ', $named[0] );
    }

    public function testTheUpgradeGoesOnAndNamesThem(): void
    {
        $this->layout( 3, 'front' );
        $this->layout( 9, 'front' );

        $dryRun = expLayoutsSchemaUpgrade::run( $this->db, 'ger-DE', true );
        $this->assertCount( 1, $dryRun['notices'] );
        $this->assertSame( 2, $dryRun['layouts'] );
        $this->assertSame( array(), $this->uniqueIndexes( 'explayouts_share' ) );

        $result = expLayoutsSchemaUpgrade::run( $this->db, 'ger-DE', false );
        $this->assertSame( array(), $result['errors'] );
        $this->assertSame( $dryRun['notices'], $result['notices'] );
        $this->assertSame( 2, $result['layouts'] );
        $this->assertSame( 2, $this->collection( 'explayouts_layout' )->countDocuments( array( 'main_language_code' => 'ger-DE' ) ) );
        $this->assertSame( array( array( 'token' ) ), $this->uniqueIndexes( 'explayouts_share' ) );
    }

    private function schemaFile(): string
    {
        return dirname( __DIR__ ) . '/sql/mongodb/schema.json';
    }

    private function layout( int $id, string $identifier, int $status = 2 ): void
    {
        $this->row( 'explayouts_layout', array( 'id' => $id, 'identifier' => $identifier, 'name' => 'Test', 'layout_type' => 'page', 'shared' => 0,
                                                'status' => $status, 'created' => 1, 'modified' => 1, 'main_language_code' => '' ) );
    }

    private function row( string $table, array $row ): void
    {
        $this->collection( $table )->insertOne( $row );
    }

    private function rows( string $table ): int
    {
        return $this->collection( $table )->countDocuments();
    }

    private function collection( string $table )
    {
        return $this->db->getClient()->selectCollection( $this->db->DB, $table );
    }

    private function databaseNames(): array
    {
        return iterator_to_array( $this->db->getClient()->listDatabaseNames(), false );
    }

    /** @return array[] the columns of each unique index but those on the id */
    private function uniqueIndexes( string $table ): array
    {
        $indexes = array();
        foreach ( $this->collection( $table )->listIndexes() as $index )
            if ( $index->isUnique() && array_keys( $index->getKey() ) !== array( 'id' ) )
                $indexes[] = array_keys( $index->getKey() );
        return $indexes;
    }
}
