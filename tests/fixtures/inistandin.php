<?php
/**
 * eZINI without the kernel, for the tests that read explayouts.ini: the settings are INI texts merged in load order
 * as eZINI merges the files of the extensions ("Name[]=" adds, "Name[]" empties the list, "Name[key]=" sets a key,
 * "Name=" sets a value). eZINI::load() replaces the settings; eZINI::$merged holds them.
 *
 * @license GPL-2.0-or-later
 */
class eZINI
{
    public static $merged = array();

    public static function instance( $name = 'site.ini' ) { return new self(); }

    /** The settings of these INI texts, the later one on top of the earlier. */
    public static function load( array $texts )
    {
        self::$merged = array();
        foreach ( $texts as $text )
            self::$merged = self::merge( $text, self::$merged );
    }

    public static function merge( $text, array $into )
    {
        $group = null;
        foreach ( preg_split( '/\R/', (string)$text ) as $line )
        {
            $line = trim( $line );
            if ( $line === '' || $line[0] === '#' || strpos( $line, '<?php' ) === 0 || $line === '*/ ?>' || $line === '/*' )
                continue;
            if ( preg_match( '/^\[(.+)\]$/', $line, $m ) )
            {
                $group = $m[1];
                if ( !isset( $into[$group] ) )
                    $into[$group] = array();
                continue;
            }
            if ( $group === null )
                continue;
            if ( preg_match( '/^([A-Za-z0-9_]+)\[\]$/', $line, $m ) )
                $into[$group][$m[1]] = array();
            elseif ( preg_match( '/^([A-Za-z0-9_]+)\[\]=(.*)$/', $line, $m ) )
            {
                if ( !isset( $into[$group][$m[1]] ) || !is_array( $into[$group][$m[1]] ) )
                    $into[$group][$m[1]] = array();
                $into[$group][$m[1]][] = $m[2];
            }
            elseif ( preg_match( '/^([A-Za-z0-9_]+)\[([^\]]+)\]=(.*)$/', $line, $m ) )
            {
                if ( !isset( $into[$group][$m[1]] ) || !is_array( $into[$group][$m[1]] ) )
                    $into[$group][$m[1]] = array();
                $into[$group][$m[1]][$m[2]] = $m[3];
            }
            elseif ( preg_match( '/^([A-Za-z0-9_]+)=(.*)$/', $line, $m ) )
                $into[$group][$m[1]] = $m[2];
        }
        return $into;
    }

    public function groups() { return self::$merged; }
    public function hasGroup( $group ) { return isset( self::$merged[$group] ); }
    public function hasVariable( $group, $name ) { return isset( self::$merged[$group][$name] ); }
    public function variable( $group, $name ) { return isset( self::$merged[$group][$name] ) ? self::$merged[$group][$name] : false; }
}
