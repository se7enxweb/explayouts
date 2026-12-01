<?php
/**
 * The administration stylesheets of explayouts take their colours from the administration's palette: no bare colour
 * outside var(), every var() fallback and every colour of an own custom property a colour of the Tailwind CSS 3.4
 * default palette (plus white, black and the logo orange), and every own custom property has a dark value.
 *
 * Run: php vendor/bin/phpunit --no-coverage extension/explayouts/tests/Admin4PaletteTest.php
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
use PHPUnit\Framework\TestCase;

class Admin4PaletteTest extends TestCase
{
    const SHEETS = array(
        'design/admin/stylesheets/explayouts_admin.css',
        'design/admin/stylesheets/explayouts_template_editor.css',
    );

    const COLOUR = '/#[0-9a-f]{3,8}\b|\b(?:rgba?|hsla?)\([^)]*\)/i';

    private static function palette(): array
    {
        $data = json_decode( file_get_contents( __DIR__ . '/fixtures/tailwind-palette.json' ), true );
        $palette = array( '#ffffff', '#000000', '#f15a28' );
        foreach ( $data['colors'] as $steps )
            foreach ( $steps as $hex )
                $palette[] = strtolower( $hex );
        return $palette;
    }

    private static function normal( string $hex ): string
    {
        $hex = strtolower( $hex );
        return strlen( $hex ) === 4 ? '#' . $hex[1] . $hex[1] . $hex[2] . $hex[2] . $hex[3] . $hex[3] : $hex;
    }

    private static function css( string $sheet ): string
    {
        $file = dirname( __DIR__ ) . '/' . $sheet;
        self::assertFileExists( $file );
        return preg_replace( '#/\*.*?\*/#s', '', file_get_contents( $file ) );
    }

    /** The CSS with every var( ... ) taken out; fallbacks are checked separately */
    private static function withoutVar( string $css ): string
    {
        return preg_replace( '/var\((?:[^()]|\([^()]*\))*\)/', '', $css );
    }

    public function testSheetsExist()
    {
        foreach ( self::SHEETS as $sheet )
            $this->assertNotSame( '', trim( self::css( $sheet ) ), $sheet );
    }

    public function testNoBareColourOutsideVar()
    {
        foreach ( self::SHEETS as $sheet )
        {
            $css = self::css( $sheet );
            // own custom properties are checked in testOwnPropertiesArePaletteColours
            $css = preg_replace( '/--(?!a4-)[\w-]+\s*:[^;}]*[;}]?/', '', $css );
            $this->assertDoesNotMatchRegularExpression( self::COLOUR, self::withoutVar( $css ), "$sheet has a bare colour" );
        }
    }

    public function testFallbacksArePaletteColours()
    {
        $palette = self::palette();
        foreach ( self::SHEETS as $sheet )
        {
            preg_match_all( '/var\(\s*--[\w-]+\s*,((?:[^()]|\([^()]*\))*)\)/', self::css( $sheet ), $m );
            foreach ( $m[1] as $fallback )
            {
                $this->assertDoesNotMatchRegularExpression( '/\b(?:rgba?|hsla?)\(/i', $fallback, "$sheet fallback $fallback" );
                preg_match_all( self::COLOUR, $fallback, $colours );
                foreach ( $colours[0] as $colour )
                    $this->assertContains( self::normal( $colour ), $palette, "$sheet: fallback $colour is not a palette colour" );
            }
        }
    }

    public function testOwnPropertiesArePaletteColours()
    {
        $palette = self::palette();
        foreach ( self::SHEETS as $sheet )
        {
            preg_match_all( '/(--(?!a4-)[\w-]+)\s*:([^;}]*)/', self::css( $sheet ), $m, PREG_SET_ORDER );
            foreach ( $m as $definition )
            {
                $value = preg_replace( '/var\((?:[^()]|\([^()]*\))*\)/', '', $definition[2] );
                $this->assertDoesNotMatchRegularExpression( '/\b(?:rgba?|hsla?)\(/i', $value, "$sheet {$definition[1]}" );
                preg_match_all( self::COLOUR, $value, $colours );
                foreach ( $colours[0] as $colour )
                    $this->assertContains( self::normal( $colour ), $palette, "$sheet: {$definition[1]} is not a palette colour" );
            }
        }
    }

    public function testOwnPropertiesHaveADarkValue()
    {
        foreach ( self::SHEETS as $sheet )
        {
            $css = self::css( $sheet );
            preg_match_all( '/(--(?!a4-)[\w-]+)\s*:/', $css, $names );
            $dark = '';
            if ( preg_match_all( '/html\[data-a4-theme="dark"\][^{]*\{([^}]*)\}/', $css, $blocks ) )
                $dark = implode( "\n", $blocks[1] );
            foreach ( array_unique( $names[1] ) as $name )
                $this->assertMatchesRegularExpression( '/' . preg_quote( $name, '/' ) . '\s*:/', $dark, "$sheet: $name has no dark value" );
        }
    }

    public function testPaletteCopyIsComplete()
    {
        $this->assertCount( 3 + 242, self::palette() );
    }
}
