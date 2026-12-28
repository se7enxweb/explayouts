<?php
/**
 * Which manual items of a list with a query are shown (expLayoutsDynamicCollection::reachablePositions()): an item
 * has a fixed position, and where the list ends before it the item is left out, as on the platform.
 *
 * Without the kernel. Run with:
 *   vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php extension/explayouts/tests/PinnedItemPositionsTest.php
 *
 * @license GPL-2.0-or-later
 */
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PinnedItemPositionsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if ( !class_exists( 'expLayoutsDynamicCollection', false ) )
            require_once __DIR__ . '/../classes/explayoutsdynamiccollection.php';
    }

    public static function lists()
    {
        return array(
            'nothing pinned' => array( array(), 3, array(), 3 ),
            'between the results' => array( array( 1 => false ), 3, array( 1 ), 4 ),
            'directly after the results' => array( array( 3 => false ), 3, array( 3 ), 4 ),
            'after a gap' => array( array( 5 => false ), 3, array(), 3 ),
            'one fills the gap of the next' => array( array( 4 => false, 3 => false ), 3, array( 3, 4 ), 5 ),
            'the gap ends the list' => array( array( 1 => false, 6 => false ), 3, array( 1 ), 4 ),
            'also a result, not counted twice' => array( array( 0 => true ), 3, array( 0 ), 3 ),
            'also a result, after a gap' => array( array( 5 => true ), 3, array(), 3 ),
            'no results' => array( array( 0 => false, 1 => false ), 0, array( 0, 1 ), 2 ),
            'no results, after a gap' => array( array( 5 => false ), 0, array(), 0 ),
        );
    }

    #[DataProvider( 'lists' )]
    public function testPinnedItemsAreShownUpToTheEndOfTheList( $pinned, $queryTotal, $shown, $total )
    {
        $this->assertSame( array( 'positions' => $shown, 'total' => $total ),
                           expLayoutsDynamicCollection::reachablePositions( $pinned, $queryTotal ) );
    }
}
