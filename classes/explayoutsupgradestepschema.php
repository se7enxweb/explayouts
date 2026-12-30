<?php
/**
 * The database update of explayouts in ./console exp:upgrade: what bin/php/upgrade.php does. Listed in
 * extension/explayouts/settings/upgrade.ini.append.php; a kernel without exp:upgrade never loads this class.
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
class expLayoutsUpgradeStepSchema extends expUpgradeBaseStep
{
    public function id()
    {
        return '6.0.15-explayouts-schema';
    }

    public function stage()
    {
        return 'database';
    }

    public function description()
    {
        return 'The tables and columns of the layouts (extension explayouts)';
    }

    /** What is missing, null when it cannot be told. */
    private static function missing( expUpgradeContext $context )
    {
        $db = $context->db();
        if ( !$db || !$db->isConnected() )
            return null;
        if ( !expLayoutsSchemaUpgrade::tableExists( $db, expLayoutsSchemaUpgrade::LAYOUT_TABLE ) )
            return array();
        $missing = expLayoutsSchemaUpgrade::missingFeatures();
        if ( expLayoutsSchemaUpgrade::isPending() )
            $missing[] = 'the columns of explayouts 1.5';
        return $missing;
    }

    public function detect( expUpgradeContext $context )
    {
        $missing = self::missing( $context );
        if ( $missing === null )
            return self::effect( self::UNKNOWN, 'cannot tell what the layout tables have' );
        return $missing ? self::effect( self::MISSING, 'missing: ' . implode( ', ', $missing ) ) : self::effect( self::PRESENT, 'the layout tables are current' );
    }

    public function plan( expUpgradeContext $context )
    {
        $plan = array();
        foreach ( (array)self::missing( $context ) as $name )
            $plan[] = 'create ' . $name;
        return $plan;
    }

    public function apply( expUpgradeContext $context )
    {
        $language = eZContentLanguage::topPriorityLanguage();
        if ( !$language )
            throw new RuntimeException( 'no content language is set up' );
        $result = expLayoutsSchemaUpgrade::run( $context->db(), (string)$language->attribute( 'locale' ), false );
        if ( $result['errors'] )
            throw new RuntimeException( implode( '; ', $result['errors'] ) );
        return array_merge( array_map( static function ( $statement ) { return strtok( $statement, "\n" ); }, $result['pending'] ), $result['notices'] );
    }
}
