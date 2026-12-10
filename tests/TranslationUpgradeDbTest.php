<?php
/**
 * The upgrade of an existing explayouts database to the schema with block parameter translations and a main language
 * per layout, on a throwaway database.
 *
 * Run: EXP_TEST_DB_USER=... EXP_TEST_DB_PASSWORD=... php vendor/bin/phpunit --no-coverage --group database extension/explayouts/tests/TranslationUpgradeDbTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/fixtures/explayoutsdatabasetestcase.php';

#[Group( 'database' )]
class TranslationUpgradeDbTest extends expLayoutsDatabaseTestCase
{
    private function insertLayout( string $identifier, int $status = 2 ): int
    {
        $db = eZDB::instance();
        $db->query( "INSERT INTO explayouts_layout ( identifier, name, layout_type, shared, status, created, modified ) VALUES ( '$identifier', 'Test', 'page', 0, $status, 1, 1 )" );
        return (int)$db->lastSerialID( 'explayouts_layout', 'id' );
    }

    private function insertBlock( int $layoutId ): int
    {
        $db = eZDB::instance();
        $db->query( "INSERT INTO explayouts_block ( definition_identifier, item_view_type, layout_id, name, parent_id, placeholder, position, status, view_type, zone_id ) VALUES ( 'hero', '', $layoutId, 'Hero', 0, '', 0, 2, 'default', 0 )" );
        return (int)$db->lastSerialID( 'explayouts_block', 'id' );
    }

    private function parameters( int $blockId ): array
    {
        return eZDB::instance()->arrayQuery( "SELECT name, value FROM explayouts_block_parameter WHERE block_id = $blockId ORDER BY name" );
    }

    public function testFreshInstallHasTableAndColumn(): void
    {
        $db = eZDB::instance();
        foreach ( $db->relationList( eZDBInterface::RELATION_TABLE ) as $table )
            if ( strpos( $table, 'explayouts_' ) === 0 )
                $db->query( "DROP TABLE `$table`" );

        $result = expLayoutsInstall::runSqlFile( 'extension/explayouts/sql/mysql/schema.sql' );
        $this->assertArrayNotHasKey( 'error', $result );
        $this->assertTrue( expLayoutsSchemaUpgrade::tableExists( $db, 'explayouts_block_parameter_translation' ) );
        $this->assertTrue( expLayoutsSchemaUpgrade::columnExists( $db, 'explayouts_layout', 'main_language_code' ) );
        $this->assertFalse( expLayoutsSchemaUpgrade::columnExists( $db, 'explayouts_layout', 'no_such_column' ) );
    }

    public function testDryRunNamesPendingObjects(): void
    {
        $this->oldSchema();
        $db = eZDB::instance();

        $result = expLayoutsSchemaUpgrade::run( $db, 'ger-DE', true );

        $this->assertSame( array(), $result['errors'] );
        $this->assertSame( 0, $result['executed'] );
        $joined = implode( "\n", $result['pending'] );
        $this->assertStringContainsString( 'CREATE TABLE explayouts_block_parameter_translation', $joined );
        $this->assertStringContainsString( 'ALTER TABLE explayouts_layout', $joined );
        $this->assertFalse( expLayoutsSchemaUpgrade::tableExists( $db, 'explayouts_block_parameter_translation' ) );
        $this->assertFalse( expLayoutsSchemaUpgrade::columnExists( $db, 'explayouts_layout', 'main_language_code' ) );
    }

    public function testExistingLayoutAfterTheUpgrade(): void
    {
        $this->oldSchema();
        $db = eZDB::instance();
        $layoutId = $this->insertLayout( 'upgrade_existing' );
        $blockId = $this->insertBlock( $layoutId );
        $db->query( "INSERT INTO explayouts_block_parameter ( block_id, name, value ) VALUES ( $blockId, 'title', 'Der Königstuhl' ), ( $blockId, 'image_url', '/img/k.jpg' )" );
        $before = $this->parameters( $blockId );

        $result = expLayoutsSchemaUpgrade::run( $db, 'ger-DE', false );

        $this->assertSame( array(), $result['errors'] );
        $this->assertSame( 1, $result['layouts'] );
        $rows = $db->arrayQuery( "SELECT main_language_code FROM explayouts_layout WHERE id = $layoutId" );
        $this->assertSame( 'ger-DE', $rows[0]['main_language_code'] );
        $this->assertSame( $before, $this->parameters( $blockId ) );
        $this->assertSame( 'Der Königstuhl', $before[1]['value'] );
        $count = $db->arrayQuery( 'SELECT COUNT(*) AS n FROM explayouts_block_parameter_translation' );
        $this->assertSame( 0, (int)$count[0]['n'] );
    }

    public function testSecondRunChangesNothing(): void
    {
        $this->oldSchema();
        $db = eZDB::instance();
        $this->insertLayout( 'upgrade_twice' );

        $first = expLayoutsSchemaUpgrade::run( $db, 'ger-DE', false );
        $second = expLayoutsSchemaUpgrade::run( $db, 'eng-GB', false );

        $this->assertSame( array(), $first['errors'] );
        $this->assertGreaterThan( 0, $first['executed'] );
        $this->assertSame( array(), $second['pending'] );
        $this->assertSame( 0, $second['executed'] );
        $this->assertSame( 0, $second['layouts'] );
        $this->assertSame( array(), $second['errors'] );
    }

    public function testColumnAddedByHandIsNotAddedAgain(): void
    {
        $this->oldSchema();
        $db = eZDB::instance();
        $db->query( "ALTER TABLE explayouts_layout ADD COLUMN main_language_code varchar(20) NOT NULL DEFAULT '' AFTER layout_type" );

        $result = expLayoutsSchemaUpgrade::run( $db, 'ger-DE', false );

        $this->assertSame( array(), $result['errors'] );
        $joined = implode( "\n", $result['pending'] );
        $this->assertStringContainsString( 'CREATE TABLE explayouts_block_parameter_translation', $joined );
        $this->assertStringNotContainsString( 'ALTER TABLE explayouts_layout', $joined );
        $this->assertTrue( expLayoutsSchemaUpgrade::tableExists( $db, 'explayouts_block_parameter_translation' ) );
    }

    public function testOldSchemaShowsUpgradePending(): void
    {
        $this->oldSchema();
        $db = eZDB::instance();
        $layoutId = $this->insertLayout( 'pending_layout' );
        $this->assertTrue( expLayoutsSchemaUpgrade::isPending() );
        $notice = expLayoutsSchemaUpgrade::pendingNotice();
        $this->assertStringContainsString( 'bin/php/upgrade.php', $notice );

        // no query names the missing column: the frontend resolver and the renderer return no layout
        $this->assertFalse( expLayoutsResolver::resolve( '/pending-schema-test' ) );
        $this->assertFalse( expLayoutsRenderer::prepareLayout( new expLayoutsLayout( array( 'id' => $layoutId, 'identifier' => 'pending_layout' ) ) ) );

        // the four views hand the notice to their templates and read no layout
        foreach ( array(
            'extension/explayouts/classes/runnable/views/explayouts/setup.php',
            'extension/explayouts/classes/runnable/views/explayouts/dashboard.php',
            'extension/explayouts_ui/classes/runnable/views/explayouts_ui/setup.php',
            'extension/explayouts_ui/classes/runnable/views/explayouts_ui/dashboard.php',
        ) as $view )
            $this->assertStringContainsString( "'schema_upgrade_notice'", file_get_contents( eZSys::rootDir() . '/' . $view ), $view );

        // the templates show it
        foreach ( array(
            'extension/explayouts/design/admin/templates/explayouts/setup.tpl',
            'extension/explayouts/design/admin4/templates/explayouts/setup.tpl',
            'extension/explayouts/design/admin/templates/explayouts/dashboard.tpl',
            'extension/explayouts/design/admin4/templates/explayouts/dashboard.tpl',
            'extension/explayouts_ui/design/admin/templates/explayouts_ui/setup.tpl',
            'extension/explayouts_ui/design/admin4/templates/explayouts_ui/setup.tpl',
            'extension/explayouts_ui/design/admin/templates/explayouts_ui/dashboard.tpl',
            'extension/explayouts_ui/design/admin4/templates/explayouts_ui/dashboard.tpl',
        ) as $template )
            $this->assertStringContainsString( '$schema_upgrade_notice', file_get_contents( eZSys::rootDir() . '/' . $template ), $template );

        // after the upgrade the notice is gone
        expLayoutsSchemaUpgrade::run( $db, 'ger-DE', false );
        $this->assertFalse( expLayoutsSchemaUpgrade::isPending() );
    }

    public function testDialectMapping(): void
    {
        $this->assertSame( 'mysql', expLayoutsSchemaUpgrade::dialect( 'mysql' ) );
        $this->assertSame( 'mysql', expLayoutsSchemaUpgrade::dialect( 'pdo_mysql' ) );
        $this->assertSame( 'postgresql', expLayoutsSchemaUpgrade::dialect( 'postgresql' ) );
        $this->assertSame( 'postgresql', expLayoutsSchemaUpgrade::dialect( 'pdo_pgsql' ) );
        $this->assertSame( 'sqlite', expLayoutsSchemaUpgrade::dialect( 'sqlite' ) );
        $this->assertSame( 'sqlite', expLayoutsSchemaUpgrade::dialect( 'pdo_sqlite' ) );
        $this->assertSame( 'oracle', expLayoutsSchemaUpgrade::dialect( 'oracle' ) );
        $this->assertSame( 'mongo', expLayoutsSchemaUpgrade::dialect( 'mongo' ) );
        $this->assertFalse( expLayoutsSchemaUpgrade::dialect( 'null' ) );
    }
}
