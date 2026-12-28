<?php
/**
 * The layout history on MySQL or MariaDB, in a throwaway database (expLayoutsDatabaseTestCase).
 *
 * @group database
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
require_once __DIR__ . '/fixtures/explayoutsdatabasetestcase.php';
require_once __DIR__ . '/fixtures/explayoutshistorycases.php';
require_once __DIR__ . '/fixtures/explayoutsextrafieldscases.php';

#[\PHPUnit\Framework\Attributes\Group( 'database' )]
class HistoryDbTest extends expLayoutsDatabaseTestCase
{
    use expLayoutsHistoryCases, expLayoutsExtraFieldsCases;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startHistory();
    }
}
