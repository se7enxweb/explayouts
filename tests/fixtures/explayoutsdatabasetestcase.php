<?php
/**
 * Base class of the explayouts tests that need a database: a throwaway database (ezpDatabaseTestCase) that has the
 * explayouts tables.
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
abstract class expLayoutsDatabaseTestCase extends ezpDatabaseTestCase
{
    protected function setUp(): void
    {
        // tests/runtests.php reads tests/settings instead of settings/override: the block definitions and the layout
        // types come from the settings of the extension, which has to be active before the database is chosen
        ezpExtensionHelper::load( 'explayouts' );
        parent::setUp();
        // the languages of the database of the test before: one of them would not be added to this database
        eZContentLanguage::expireCache();
        $db = eZDB::instance();
        if ( !expLayoutsSchemaUpgrade::tableExists( $db, 'explayouts_layout' ) )
        {
            $result = expLayoutsInstall::runSqlFile( 'extension/explayouts/sql/mysql/schema.sql' );
            if ( isset( $result['error'] ) )
                $this->fail( $result['error'] );
        }
        expLayoutsSchemaUpgrade::forgetPending();
    }

    /** The schema of the version before translations: no translation table, no main language column, no waiting rules. */
    protected function oldSchema(): void
    {
        $db = eZDB::instance();
        $db->query( 'DROP TABLE IF EXISTS explayouts_block_parameter_translation' );
        if ( expLayoutsSchemaUpgrade::columnExists( $db, 'explayouts_layout', 'main_language_code' ) )
            $db->query( 'ALTER TABLE explayouts_layout DROP COLUMN main_language_code' );
        if ( expLayoutsSchemaUpgrade::columnExists( $db, 'explayouts_rule', 'activate_with_layout' ) )
            $db->query( 'ALTER TABLE explayouts_rule DROP COLUMN activate_with_layout' );
        expLayoutsSchemaUpgrade::forgetPending();
    }
}
