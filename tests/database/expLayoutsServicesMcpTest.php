<?php
/**
 * The services of the layouts domain reach an MCP client as generated tools: the reads always, the writes only when
 * the server's write gate is open and the service is listed in [Services] AllowedWriteServices[].
 *
 * Run: EXP_TEST_DB_USER=... EXP_TEST_DB_PASSWORD=... php vendor/bin/phpunit --no-coverage --group database extension/explayouts/tests/database/expLayoutsServicesMcpTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/../fixtures/explayoutsdatabasetestcase.php';

#[Group( 'database' )]
class expLayoutsServicesMcpTest extends expLayoutsDatabaseTestCase
{
    const READS = array(
        'exp_svc_layouts_types',
        'exp_svc_layouts_block_definitions',
        'exp_svc_layouts_layout',
        'exp_svc_layouts_translation_status',
    );
    const WRITES = array(
        'exp_svc_layouts_create_draft_from_plan',
        'exp_svc_layouts_update_draft',
        'exp_svc_layouts_create_draft_of',
        'exp_svc_layouts_attach_to_node',
    );

    private array $saved = array();

    protected function setUp(): void
    {
        parent::setUp();
        if ( !class_exists( 'expMcpServiceCatalog' ) || !expMcpServiceCatalog::available() )
            $this->markTestSkipped( 'needs the expmcp and expservices extensions' );
        $ini = eZINI::instance( 'expmcp.ini' );
        foreach ( array( 'AllowedWriteServices', 'AllowedReadDomains' ) as $key )
            $this->saved[$key] = $ini->hasVariable( 'Services', $key ) ? $ini->variable( 'Services', $key ) : array();
    }

    protected function tearDown(): void
    {
        $ini = eZINI::instance( 'expmcp.ini' );
        foreach ( $this->saved as $key => $value )
            $ini->setVariable( 'Services', $key, $value );
        parent::tearDown();
    }

    private function tools( bool $writeOpen, array $writeServices ): array
    {
        $ini = eZINI::instance( 'expmcp.ini' );
        $ini->setVariable( 'Services', 'AllowedReadDomains', array( 'layouts' ) );
        $ini->setVariable( 'Services', 'AllowedWriteServices', $writeServices );
        $tools = expMcpServiceCatalog::forServer( $ini, $writeOpen );
        foreach ( array_merge( self::READS, self::WRITES ) as $name )
            $this->assertArrayHasKey( $name, $tools, "no generated tool $name" );
        return $tools;
    }

    public function testReadToolsWithoutWriteGate(): void
    {
        $tools = $this->tools( false, array( 'layouts::createDraftFromPlan' ) );
        foreach ( self::READS as $name )
            $this->assertTrue( $tools[$name]['allowed'], $name );
        foreach ( self::WRITES as $name )
        {
            $this->assertFalse( $tools[$name]['allowed'], $name );
            $this->assertSame( 'write gate closed', $tools[$name]['reason'], $name );
        }
    }

    public function testWriteToolsNeedAllowedWriteServices(): void
    {
        $tools = $this->tools( true, array() );
        foreach ( self::WRITES as $name )
        {
            $this->assertFalse( $tools[$name]['allowed'], $name );
            $this->assertSame( 'not in [Services] AllowedWriteServices[]', $tools[$name]['reason'], $name );
        }

        $tools = $this->tools( true, array( 'layouts::createDraftFromPlan' ) );
        foreach ( self::WRITES as $name )
            $this->assertSame( $name === 'exp_svc_layouts_create_draft_from_plan', $tools[$name]['allowed'], $name );
        foreach ( self::READS as $name )
            $this->assertTrue( $tools[$name]['allowed'], $name );
    }

    public function testClassificationMatchesTheDeclarations(): void
    {
        $tools = $this->tools( true, array() );
        foreach ( self::WRITES as $name )
            $this->assertTrue( $tools[$name]['write'], $name );
        foreach ( self::READS as $name )
            $this->assertFalse( $tools[$name]['write'], $name );
        foreach ( expLayoutsServices::$services as $method => $decl )
            $this->assertSame( !empty( $decl['write'] ), expMcpServiceCatalog::isWrite( $method, $decl ), $method );
    }
}
