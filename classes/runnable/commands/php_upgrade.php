<?php
/**
 * Brings the database of an existing explayouts installation to the current schema: creates the table for block
 * parameter translations and the main language column of a layout when they are missing, then sets the main language
 * of the layouts that have none.
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @description Upgrade the explayouts database schema (once per database)
 */

namespace Exponential\Command\Extension\Explayouts
{

class Upgrade extends \Exponential\Runnable\Command
{
    public function run()
    {
        $cli = $this->cli();
        $script = $this->script( array(
            'description' => 'Upgrades the explayouts database schema: the translation table, the main language column, the main language of existing layouts, the table of replaced layout versions and the display settings of blocks and items.',
            'use-session' => false,
            'use-modules' => false,
            'use-extensions' => true,
        ) );
        $options = $this->startup( '[dry-run][remove-copies]', '', array(
            'dry-run' => 'Print what would be done, change nothing.',
            'remove-copies' => 'Remove the copies of the display settings that servers with an explayouts before 1.6 need ([ExtraFieldSettings] OlderServers=disabled).',
        ) );
        $dryRun = (bool)$options['dry-run'];

        $language = \eZContentLanguage::topPriorityLanguage();
        if ( !$language )
        {
            $cli->error( 'FAIL no content language is set up for this siteaccess' );
            $script->shutdown( 1 );
            return;
        }
        $locale = (string)$language->attribute( 'locale' );

        $siteAccess = \eZSiteAccess::current();
        $cli->output( 'Siteaccess: ' . ( is_array( $siteAccess ) && isset( $siteAccess['name'] ) ? $siteAccess['name'] : '-' ) );

        $db = \eZDB::instance();
        $result = \expLayoutsSchemaUpgrade::run( $db, $locale, $dryRun );

        $cli->output( 'Database: ' . $result['database'] );
        if ( !$result['pending'] )
            $cli->output( 'Nothing to change in the schema.' );
        foreach ( $result['pending'] as $statement )
            $cli->output( ( $dryRun ? 'Would run: ' : 'Ran: ' ) . strtok( $statement, "\n" ) );
        $cli->output( 'Main language for ' . $result['layouts'] . ' layouts: ' . $result['language'] );
        $cli->output( 'Other databases were not looked at: run again with -s for a siteaccess of each.' );

        if ( $options['remove-copies'] && !$result['errors'] )
        {
            try
            {
                $copies = \expLayoutsExtraFields::removeCopies( $dryRun );
                $cli->output( ( $dryRun ? 'Copies of display settings that would be removed: ' : 'Removed copies of display settings: ' ) . $copies['copies']
                              . ' (' . $copies['adopted'] . ' of them written by an older server and taken over)' );
            }
            catch ( \Throwable $e )
            {
                $result['errors'][] = $e->getMessage();
            }
        }

        foreach ( $result['notices'] as $notice )
            $cli->warning( 'NOTICE ' . $notice );
        foreach ( $result['errors'] as $error )
            $cli->error( 'FAIL ' . $error );
        if ( $result['errors'] )
        {
            $script->shutdown( 1 );
            return;
        }

        if ( $dryRun )
            $cli->output( 'Dry run: nothing was changed.' );
        else
            $cli->output( 'Done. Clear the caches now: php bin/php/ezcache.php --clear-all' );
        $script->shutdown( 0 );
    }
}

}
