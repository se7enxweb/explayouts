<?php
/**
 * The layout history on PostgreSQL, in a schema of its own that is dropped after each case. It runs when the server is
 * named: EXP_TEST_PGSQL_HOST, _PORT (5432), _USER (postgres), _PASSWORD (empty) and _DATABASE, a database whose name
 * has "test" in it.
 *
 * @group database
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
require_once __DIR__ . '/fixtures/explayoutshistorycases.php';
require_once __DIR__ . '/fixtures/explayoutsextrafieldscases.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class HistoryPostgresqlTest extends ezpTestCase
{
    use expLayoutsHistoryCases, expLayoutsExtraFieldsCases;

    private $previous;
    private string $schema = '';

    protected function setUp(): void
    {
        parent::setUp();
        $host = (string)getenv( 'EXP_TEST_PGSQL_HOST' );
        $database = (string)getenv( 'EXP_TEST_PGSQL_DATABASE' );
        if ( $host === '' || strpos( $database, 'test' ) === false )
            $this->markTestSkipped( 'EXP_TEST_PGSQL_HOST and EXP_TEST_PGSQL_DATABASE (a name with "test") are not set.' );
        $this->previous = $GLOBALS['eZDBGlobalInstance'] ?? null;
        $db = eZDB::instance( 'postgresql', array( 'server' => $host, 'port' => getenv( 'EXP_TEST_PGSQL_PORT' ) ?: 5432,
            'user' => getenv( 'EXP_TEST_PGSQL_USER' ) ?: 'postgres', 'password' => (string)getenv( 'EXP_TEST_PGSQL_PASSWORD' ), 'database' => $database ), true );
        $this->assertTrue( $db->isConnected(), 'no connection to PostgreSQL' );
        eZDB::setInstance( $db );
        $this->schema = 'explayouts_test_' . getmypid() . '_' . bin2hex( random_bytes( 4 ) );
        $db->query( "CREATE SCHEMA {$this->schema}" );
        $db->query( "SET search_path TO {$this->schema}" );
        foreach ( expLayoutsInstall::ownStatements( (string)file_get_contents( dirname( __DIR__ ) . '/sql/postgresql/schema.sql' ) ) as $statement )
            $this->assertNotFalse( $db->query( $statement ), strtok( $statement, "\n" ) );
        // A table of the kernel, read when a layout is published
        $this->assertNotFalse( $db->query( "CREATE TABLE ezsite_data ( name character varying(60) DEFAULT '' NOT NULL PRIMARY KEY, value text NOT NULL )" ) );
        $this->startHistory();
    }

    protected function tearDown(): void
    {
        if ( $this->schema !== '' )
        {
            eZDB::instance()->query( "DROP SCHEMA {$this->schema} CASCADE" );
            eZDB::setInstance( $this->previous );
        }
        parent::tearDown();
    }
}
