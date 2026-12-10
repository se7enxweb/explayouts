<?php
/**
 * Upgrades the database of an existing explayouts installation to the current schema: the table for block parameter
 * translations, the main language column of a layout, and the main language of the layouts that have none (the top
 * priority content language of the siteaccess the script runs with).
 *
 * Run it once per database, from the installation's root, before the new code serves requests:
 *
 *   php extension/explayouts/bin/php/upgrade.php -s <siteaccess> --dry-run
 *   php extension/explayouts/bin/php/upgrade.php -s <siteaccess>
 *
 * Running it again changes nothing. Afterwards, clear the caches:
 *
 *   php bin/php/ezcache.php --clear-all
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
require_once 'autoload.php';

\Exponential\Command\Extension\Explayouts\Upgrade::main( __FILE__ );
