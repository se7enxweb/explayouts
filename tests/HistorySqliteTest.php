<?php
/**
 * The layout history on SQLite, in a file of its own under var/tmp. Run it from an installation:
 * php vendor/bin/phpunit extension/explayouts/tests/HistorySqliteTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
require_once __DIR__ . '/fixtures/explayoutshistorycases.php';
require_once __DIR__ . '/fixtures/explayoutsextrafieldscases.php';

class HistorySqliteTest extends ezpTestCase
{
    use expLayoutsHistoryCases, expLayoutsExtraFieldsCases;

    private $previous;
    private string $file = '';

    protected function setUp(): void
    {
        parent::setUp();
        if ( !extension_loaded( 'sqlite3' ) )
            $this->markTestSkipped( 'PHP has no sqlite3.' );
        $this->previous = $GLOBALS['eZDBGlobalInstance'] ?? null;
        $name = 'explayouts_test_' . getmypid() . '_' . bin2hex( random_bytes( 4 ) ) . '.db';
        // A test run opens files of the installation in var/tmp only
        $this->file = eZSys::rootDir() . '/var/tmp/' . $name;
        eZDir::mkdir( dirname( $this->file ), false, true );
        $connection = new SQLite3( $this->file );
        $connection->enableExceptions( true );
        $connection->exec( (string)file_get_contents( dirname( __DIR__ ) . '/sql/sqlite/schema.sql' ) );
        // A table of the kernel, read when a layout is published
        $connection->exec( "CREATE TABLE ezsite_data ( name TEXT DEFAULT '' NOT NULL PRIMARY KEY, value TEXT NOT NULL )" );
        $connection->close();
        eZDB::setInstance( eZDB::instance( 'sqlite3', array( 'database' => $this->file, 'server' => '', 'user' => '', 'password' => '' ), true ) );
        $this->startHistory();
    }

    protected function tearDown(): void
    {
        if ( $this->file !== '' )
        {
            eZDB::instance()->close();
            eZDB::setInstance( $this->previous );
            foreach ( array( '', '-wal', '-shm', '-journal' ) as $suffix )
                if ( is_file( $this->file . $suffix ) )
                    unlink( $this->file . $suffix );
        }
        parent::tearDown();
    }
}
