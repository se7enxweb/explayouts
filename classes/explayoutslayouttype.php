<?php
class expLayoutsLayoutType
{
    private static $iconMap = array(
        '1_column' => 'layout_1',
        '2_column' => 'layout_5',
        '3_column' => 'layout_3',
        '4_column' => 'layout_5',
        'hero' => 'layout_6',
        'sidebar_left' => 'layout_3',
        'sidebar_right' => 'layout_4',
        'featured' => 'layout_6',
        'mosaic' => 'layout_6',
        'layout_1' => 'layout_1',
        'layout_2' => 'layout_2',
        'layout_3' => 'layout_3',
        'layout_4' => 'layout_4',
        'layout_5' => 'layout_5',
        'layout_6' => 'layout_6',
    );

    const GROUP_SITE = 'site';
    const GROUP_ADMIN = 'admin';
    /** Layouts of mails (LayoutType_*: Group=mail): never resolved for a page, listed only when asked for */
    const GROUP_MAIL = 'mail';

    /**
     * The group a Group= value stands for: admin, mail, else site.
     *
     * @param mixed $value
     * @return string
     */
    static function groupOf( $value )
    {
        $value = is_string( $value ) ? $value : '';
        return $value === self::GROUP_ADMIN || $value === self::GROUP_MAIL ? $value : self::GROUP_SITE;
    }

    /**
     * The layout types, optionally of one group only.
     *
     * $group 'site' (the default) lists the types of the public site, 'admin'
     * the types of the administration interface (LayoutType_*: Group=admin),
     * 'mail' the types of mails (Group=mail), false every type. The default
     * keeps the admin and mail types out of every place that has always listed
     * "the layout types". A Group= the layouts do not know is a site type.
     */
    static function getAvailableTypes( $group = self::GROUP_SITE )
    {
        $ini = eZINI::instance( 'explayouts.ini' );
        $list = array();
        foreach ( $ini->groups() as $groupName => $vars )
        {
            if ( strpos( $groupName, 'LayoutType_' ) === 0 )
            {
                $identifier = substr( $groupName, strlen( 'LayoutType_' ) );
                $typeGroup = self::groupOf( isset( $vars['Group'] ) ? $vars['Group'] : '' );
                if ( $group !== false && $typeGroup !== $group )
                    continue;
                $name = isset( $vars['Name'] ) ? $vars['Name'] : $identifier;
                $list[] = array( 'identifier' => $identifier, 'name' => $name, 'group' => $typeGroup );
            }
        }
        return $list;
    }

    /**
     * 'site', 'admin' or 'mail'. An unknown type is a site type.
     */
    static function getGroup( $identifier )
    {
        static $memo = array();
        $identifier = (string)$identifier;
        if ( !isset( $memo[$identifier] ) )
        {
            $ini = eZINI::instance( 'explayouts.ini' );
            $group = 'LayoutType_' . $identifier;
            $value = $ini->hasGroup( $group ) && $ini->hasVariable( $group, 'Group' ) ? $ini->variable( $group, 'Group' ) : '';
            $memo[$identifier] = self::groupOf( $value );
        }
        return $memo[$identifier];
    }

    static function isAdminType( $identifier )
    {
        return self::getGroup( $identifier ) === self::GROUP_ADMIN;
    }

    static function isMailType( $identifier )
    {
        return self::getGroup( $identifier ) === self::GROUP_MAIL;
    }

    static function getTypeInfo( $identifier )
    {
        $ini = eZINI::instance( 'explayouts.ini' );
        $group = 'LayoutType_' . $identifier;
        if ( !$ini->hasGroup( $group ) )
            return false;

        $name = $ini->variable( $group, 'Name' );
        $zones = $ini->variable( $group, 'Zones' );
        if ( !is_array( $zones ) )
            $zones = array();

        $icon = isset( self::$iconMap[$identifier] ) ? self::$iconMap[$identifier] : 'layout_1';

        return array(
            'identifier' => $identifier,
            'name' => $name,
            'zones' => $zones,
            'icon' => $icon,
            'group' => self::getGroup( $identifier ),
        );
    }

    static function getZones( $identifier )
    {
        $info = self::getTypeInfo( $identifier );
        return $info ? $info['zones'] : array();
    }
}
