<?php
/**
 * [BlockDefinition_<identifier>] SiteDesigns[]: a block listed in AvailableBlocks[] is offered only in a siteaccess
 * whose design list (SiteDesign and AdditionalSiteDesignList[]) names one of those designs, in the current siteaccess
 * and in the one useSiteAccess() chose; everywhere without SiteDesigns[] or with an empty list; and in an
 * administration always.
 *
 * Without the kernel: eZINI and eZSiteAccess are stand-ins declared in each test's own process (setUp()), holding the
 * settings of each file as arrays.
 *
 * Run with:
 *   vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php extension/explayouts/tests/BlockSiteDesignsTest.php
 *
 * @license GPL-2.0-or-later
 */
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

function blockSiteDesignsTestStandIns()
{
    if ( !class_exists( 'eZINI', false ) )
    {
        class eZINI
        {
            /** settings of the current siteaccess, as file => group => variable => value */
            public static $current = array();
            /** settings of other siteaccesses, as siteaccess => file => group => variable => value */
            public static $siteAccesses = array();
            /** how often a siteaccess's site.ini was read */
            public static $reads = 0;
            public $groups;
            public function __construct( array $groups ) { $this->groups = $groups; }
            public static function instance( $file = 'site.ini' ) { return new self( isset( self::$current[$file] ) ? self::$current[$file] : array() ); }
            public function hasGroup( $group ) { return isset( $this->groups[$group] ); }
            public function hasVariable( $group, $name ) { return isset( $this->groups[$group][$name] ); }
            public function variable( $group, $name ) { return $this->groups[$group][$name]; }
        }
    }
    if ( !class_exists( 'eZSiteAccess', false ) )
    {
        class eZSiteAccess
        {
            public static function current() { return array( 'name' => 'admin' ); }
            public static function getIni( $siteAccess, $file )
            {
                if ( $file === 'site.ini' )
                    eZINI::$reads++;
                return new eZINI( isset( eZINI::$siteAccesses[$siteAccess][$file] ) ? eZINI::$siteAccesses[$siteAccess][$file] : array() );
            }
        }
    }
    require_once dirname( __DIR__ ) . '/classes/explayoutsblockhandlerfactory.php';
}

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
#[RunTestsInSeparateProcesses]
class BlockSiteDesignsTest extends TestCase
{
    private static function blocks(): array
    {
        return array(
            'BlockSettings' => array( 'AvailableBlocks' => array( 'title', 'product_highlight', 'teaser', 'open', 'title' ) ),
            'BlockDefinition_title' => array( 'Name' => 'Title' ),
            'BlockDefinition_product_highlight' => array( 'Name' => 'Product highlight', 'SiteDesigns' => array( 'media' ) ),
            'BlockDefinition_teaser' => array( 'Name' => 'Teaser', 'SiteDesigns' => array( ' starter ', 'media' ) ),
            'BlockDefinition_open' => array( 'Name' => 'Open', 'SiteDesigns' => array( '', ' ' ) ),
        );
    }

    private static function site( string $design, array $additional = array() ): array
    {
        return array( 'DesignSettings' => array( 'SiteDesign' => $design, 'AdditionalSiteDesignList' => $additional ) );
    }

    protected function setUp(): void
    {
        blockSiteDesignsTestStandIns();
        eZINI::$siteAccesses = array(
            'site' => array( 'explayouts.ini' => self::blocks(), 'site.ini' => self::site( 'media', array( '', 'standard', 'base' ) ) ),
            'starter' => array( 'explayouts.ini' => self::blocks(), 'site.ini' => self::site( 'starter', array( '', 'standard' ) ) ),
            'plain' => array( 'explayouts.ini' => self::blocks(), 'site.ini' => self::site( 'simple', array( 'standard', 'media' ) ) ),
        );
        eZINI::$current = array( 'explayouts.ini' => self::blocks(), 'site.ini' => self::site( 'starter', array( 'standard' ) ) );
        eZINI::$reads = 0;
    }

    public function testTheCurrentSiteaccessGetsTheBlocksOfItsDesignOnly(): void
    {
        $this->assertSame( array( 'title', 'teaser', 'open' ), expLayoutsBlockHandlerFactory::getAvailableBlocks() );
        $this->assertFalse( expLayoutsBlockHandlerFactory::isInSiteDesigns( 'product_highlight' ) );
        $this->assertTrue( expLayoutsBlockHandlerFactory::isInSiteDesigns( 'title' ) );
    }

    public function testTheSiteaccessUseSiteAccessChoseDecides(): void
    {
        expLayoutsBlockHandlerFactory::useSiteAccess( 'site' );
        $this->assertSame( array( 'title', 'product_highlight', 'teaser', 'open' ), expLayoutsBlockHandlerFactory::getAvailableBlocks() );
        expLayoutsBlockHandlerFactory::useSiteAccess( 'starter' );
        $this->assertSame( array( 'title', 'teaser', 'open' ), expLayoutsBlockHandlerFactory::getAvailableBlocks() );
        expLayoutsBlockHandlerFactory::useSiteAccess( false );
        $this->assertSame( array( 'title', 'teaser', 'open' ), expLayoutsBlockHandlerFactory::getAvailableBlocks() );
    }

    public function testAnAdditionalDesignCounts(): void
    {
        expLayoutsBlockHandlerFactory::useSiteAccess( 'plain' );
        $this->assertContains( 'product_highlight', expLayoutsBlockHandlerFactory::getAvailableBlocks() );
        $this->assertContains( 'teaser', expLayoutsBlockHandlerFactory::getAvailableBlocks() );
    }

    public function testAnAdministrationKeepsEveryBlock(): void
    {
        eZINI::$current['site.ini'] = self::site( 'admin4l', array( 'admin4', 'admin' ) );
        $this->assertSame( array( 'title', 'product_highlight', 'teaser', 'open' ), expLayoutsBlockHandlerFactory::getAvailableBlocks() );
    }

    public function testTheSiteIniOfTheChosenSiteaccessIsReadOncePerChoice(): void
    {
        expLayoutsBlockHandlerFactory::useSiteAccess( 'site' );
        expLayoutsBlockHandlerFactory::getAvailableBlocks();
        expLayoutsBlockHandlerFactory::getAvailableBlocks();
        $this->assertSame( 1, eZINI::$reads );
        expLayoutsBlockHandlerFactory::useSiteAccess( 'starter' );
        $this->assertSame( array( 'title', 'teaser', 'open' ), expLayoutsBlockHandlerFactory::getAvailableBlocks() );
        $this->assertSame( 2, eZINI::$reads );
    }

    public function testTheShippedSettingsDocumentSiteDesigns(): void
    {
        $ini = file_get_contents( dirname( __DIR__ ) . '/settings/explayouts.ini.append.php' );
        $this->assertStringContainsString( 'SiteDesigns[]', $ini );
    }
}
