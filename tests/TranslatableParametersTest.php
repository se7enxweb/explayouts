<?php
/**
 * TranslatableParameters[] of the shipped block definitions, without the kernel: every listed parameter is a
 * ContentParameters[] entry (a list parameter's field as <parameter>.<field>), no address, path, identifier or switch is
 * listed, and the block definition reader returns the list (an empty one when a definition declares none).
 *
 * Run: php vendor/bin/phpunit --no-coverage extension/explayouts/tests/TranslatableParametersTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
class TranslatableParametersTest extends TestCase
{
    const INI = 'settings/explayouts.ini.append.php';

    /** @return array<string,array<string,array>> section => key => values, for the [BlockDefinition_*] groups */
    public static function definitions(): array
    {
        $groups = array();
        $section = null;
        $path = dirname( __DIR__ ) . '/' . self::INI;
        self::assertFileExists( $path );
        foreach ( preg_split( '/\r\n|\r|\n/', (string)file_get_contents( $path ) ) as $line )
        {
            $line = trim( $line );
            if ( preg_match( '/^\[(BlockDefinition_\w+)\]$/', $line, $m ) )
            {
                $section = $m[1];
                $groups[$section] = array();
            }
            elseif ( preg_match( '/^\[/', $line ) )
                $section = null;
            elseif ( $section !== null && preg_match( '/^(\w+)(\[\])?=(.*)$/', $line, $m ) )
            {
                if ( $m[2] === '[]' )
                    $groups[$section][$m[1]][] = $m[3];
                else
                    $groups[$section][$m[1]] = $m[3];
            }
        }
        return $groups;
    }

    public function testEveryTranslatableParameterIsAContentParameter(): void
    {
        $listed = 0;
        foreach ( self::definitions() as $section => $values )
        {
            foreach ( $values['TranslatableParameters'] ?? array() as $name )
            {
                $listed++;
                $base = explode( '.', $name, 2 )[0];
                $this->assertContains( $base, $values['ContentParameters'] ?? array(), "$section: $name is not a content parameter" );
            }
        }
        $this->assertGreaterThan( 10, $listed );
    }

    public function testNoAddressPathIdentifierOrSwitchIsTranslatable(): void
    {
        $forbidden = '/(^|[._])(url|link|href|src|path|id|node_id|video_id|embed_url|image_url|service|map_type|zoom|value|'
            . 'latitude|longitude|style|color|use_link|block_name|show_marker)$|_url$|_id$/';
        foreach ( self::definitions() as $section => $values )
        {
            foreach ( $values['TranslatableParameters'] ?? array() as $name )
                $this->assertSame( 0, preg_match( $forbidden, $name ), "$section: $name is an address, identifier or switch" );
        }
    }

    public function testListFieldsAreWrittenAsParameterDotField(): void
    {
        $defs = self::definitions();
        foreach ( array( 'accordion', 'tabs' ) as $block )
            $this->assertSame( array( 'items.title', 'items.content' ), $defs['BlockDefinition_' . $block]['TranslatableParameters'] );
        $this->assertContains( 'items.text', $defs['BlockDefinition_features']['TranslatableParameters'] );
        $this->assertNotContains( 'items', $defs['BlockDefinition_features']['TranslatableParameters'] );
    }

    private function loadFactory( array $groups ): void
    {
        require_once dirname( __DIR__ ) . '/classes/explayoutsblockhandlerfactory.php';
        if ( !class_exists( 'eZINI', false ) )
        {
            eval( 'class eZINI {
                public static $groups = array();
                static function instance( $file ) { return new self(); }
                function hasGroup( $g ) { return isset( self::$groups[$g] ); }
                function hasVariable( $g, $v ) { return isset( self::$groups[$g][$v] ); }
                function variable( $g, $v ) { return self::$groups[$g][$v]; }
            }' );
        }
        eZINI::$groups = $groups;
    }

    public function testReaderReturnsTheListOfAShippedDefinition(): void
    {
        $defs = self::definitions();
        $this->loadFactory( $defs );
        $info = expLayoutsBlockHandlerFactory::getBlockInfo( 'quote' );
        $this->assertSame( array( 'quote', 'author', 'source' ), $info['translatable_parameters'] );
    }

    public function testReaderTrimsAndDropsEmptyEntries(): void
    {
        $this->loadFactory( array( 'BlockDefinition_x' => array( 'TranslatableParameters' => array( ' a ', '', 'items.title ' ) ) ) );
        $info = expLayoutsBlockHandlerFactory::getBlockInfo( 'x' );
        $this->assertSame( array( 'a', 'items.title' ), $info['translatable_parameters'] );
    }

    public function testDefinitionWithoutTheListStaysSingleLanguage(): void
    {
        $this->loadFactory( array( 'BlockDefinition_x' => array( 'Name' => 'X', 'ContentParameters' => array( 'title' ) ) ) );
        $this->assertSame( array(), expLayoutsBlockHandlerFactory::getBlockInfo( 'x' )['translatable_parameters'] );
    }

    public function testNonArrayValueReadsAsEmpty(): void
    {
        $this->loadFactory( array( 'BlockDefinition_x' => array( 'TranslatableParameters' => 'title' ) ) );
        $this->assertSame( array(), expLayoutsBlockHandlerFactory::getBlockInfo( 'x' )['translatable_parameters'] );
    }
}
