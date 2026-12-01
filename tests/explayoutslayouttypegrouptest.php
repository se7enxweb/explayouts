<?php
/**
 * The groups of layout types (expLayoutsLayoutType): site, admin and mail, without the kernel (eZINI is a stand-in,
 * tests/fixtures/inistandin.php).
 *
 * Run directly with:
 *   php tests/explayoutslayouttypegrouptest.php
 *
 *  LG-01 - a type with Group=mail is a mail type: listed for the group mail only, not in the default list
 *  LG-02 - a type without a group, or with a group the layouts do not know, is a site type
 *  LG-03 - the default list (site) is unchanged: no admin type, no mail type
 *  LG-04 - getTypeInfo() names the group; false lists every type with its group
 *  LG-05 - the layout edit view of the administration offers the blocks and types of the layout's group and refuses
 *          another block; the rule lists mark a rule whose layout is a mail layout
 *
 * @license GPL-2.0-or-later
 */

$failures = 0;
function lgCheck( $ok, $message )
{
    global $failures;
    echo ( $ok ? 'PASS' : 'FAIL' ), ": $message\n";
    if ( !$ok )
        $failures++;
}

$root = dirname( __DIR__ );
require_once $root . '/tests/fixtures/inistandin.php';
require_once $root . '/classes/explayoutslayouttype.php';

eZINI::load( array( '
[LayoutType_s]
Name=Site
Zones[]=main
[LayoutType_a]
Name=Admin
Group=admin
Zones[]=top
[LayoutType_m1]
Name=Mail
Group=mail
Zones[]=main
[LayoutType_x]
Name=Unknown group
Group=foo
Zones[]=main
' ) );

$ids = function ( $group = 'site' ) {
    $list = func_num_args() ? expLayoutsLayoutType::getAvailableTypes( $group ) : expLayoutsLayoutType::getAvailableTypes();
    return array_map( function ( $type ) { return $type['identifier']; }, $list );
};

// LG-01
lgCheck( defined( 'expLayoutsLayoutType::GROUP_MAIL' ) && expLayoutsLayoutType::GROUP_MAIL === 'mail', 'LG-01 the group constant GROUP_MAIL is "mail"' );
lgCheck( $ids( 'mail' ) === array( 'm1' ), 'LG-01 the mail list holds the mail type only (' . implode( ',', $ids( 'mail' ) ) . ')' );
lgCheck( expLayoutsLayoutType::getGroup( 'm1' ) === 'mail', 'LG-01 getGroup() of the mail type is mail' );
lgCheck( method_exists( 'expLayoutsLayoutType', 'isMailType' ) && expLayoutsLayoutType::isMailType( 'm1' ) && !expLayoutsLayoutType::isMailType( 's' ),
         'LG-01 isMailType() tells a mail type' );
lgCheck( !expLayoutsLayoutType::isAdminType( 'm1' ), 'LG-01 a mail type is no admin type' );

// LG-02
lgCheck( expLayoutsLayoutType::getGroup( 'x' ) === 'site' && expLayoutsLayoutType::getGroup( 's' ) === 'site', 'LG-02 an unknown group and no group are site' );
lgCheck( expLayoutsLayoutType::getGroup( 'missing' ) === 'site', 'LG-02 an unknown type is a site type' );

// LG-03
lgCheck( $ids() === array( 's', 'x' ), 'LG-03 the default list holds the site types (' . implode( ',', $ids() ) . ')' );
lgCheck( $ids( 'admin' ) === array( 'a' ), 'LG-03 the admin list is unchanged' );

// LG-04
$info = expLayoutsLayoutType::getTypeInfo( 'm1' );
lgCheck( is_array( $info ) && $info['group'] === 'mail' && $info['zones'] === array( 'main' ), 'LG-04 getTypeInfo() of the mail type names group and zones' );
$all = array();
foreach ( expLayoutsLayoutType::getAvailableTypes( false ) as $type )
    $all[$type['identifier']] = $type['group'];
lgCheck( $all === array( 's' => 'site', 'a' => 'admin', 'm1' => 'mail', 'x' => 'site' ), 'LG-04 every type with its group (' . json_encode( $all ) . ')' );

// LG-05
$view = file_get_contents( $root . '/classes/runnable/views/explayouts/layout_edit.php' );
lgCheck( strpos( $view, 'blocksForGroup( $layoutGroup )' ) !== false && strpos( $view, 'getAvailableTypes( $layoutGroup )' ) !== false
         && strpos( $view, 'allowedInGroup( $definition' ) !== false, 'LG-05 the layout edit view offers and accepts the blocks and types of the layout\'s group' );
$ruleView = file_get_contents( $root . '/classes/runnable/views/explayouts/rule_list.php' );
lgCheck( strpos( $ruleView, "setVariable( 'mail_rule_ids'" ) !== false, 'LG-05 the rule list view names the rules of mail layouts' );
foreach ( array( 'admin', 'admin4' ) as $design )
    lgCheck( strpos( file_get_contents( $root . "/design/$design/templates/explayouts/rule_list.tpl" ), '$mail_rule_ids|contains( $rule.id )' ) !== false,
             "LG-05 the rule list of $design marks them" );
foreach ( array( 'ger-DE', 'untranslated' ) as $language )
{
    $ts = file_get_contents( $root . "/translations/$language/translation.ts" );
    lgCheck( strpos( $ts, '<source>Mail layout: not applied to pages</source>' ) !== false
             && strpos( $ts, '<source>This block type is not offered in this layout.</source>' ) !== false, "LG-05 the new texts are in $language" );
}

echo $failures ? "$failures failed\n" : "all passed\n";
exit( $failures ? 1 : 0 );
