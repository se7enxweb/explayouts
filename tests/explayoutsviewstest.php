<?php
/**
 * The views of the classic layouts administration (explayouts/rule_edit, rule_list, layout_edit, block_edit, layout_list),
 * the Layouts tab of the node view and the scripts under bin/php, without the kernel: the kernel classes and the
 * layout classes are stand-ins that record what is written; the resolver is the real one on a sandbox directory.
 *
 * Run directly with:
 *   php tests/explayoutsviewstest.php
 *
 *  VW-01 - every write of rule_edit, rule_list, layout_edit (Publish) and layout_list (Delete) empties the resolver
 *          cache (expLayoutsResolver::clearCache(), which renews the admin generation)
 *  VW-02 - rule_edit saves nothing when a target or condition type is unknown or an enabled rule has no target (and
 *          says why), saves rule, targets and conditions in one transaction otherwise, takes a posted value that is not a
 *          list without a TypeError, and says what it left out; a saved rule no longer waits for a layout to be published
 *  VW-03 - rule_list lists the disabled rules too
 *  VW-04 - layout_edit adds only blocks of the settings and saves no draft with an unknown layout type; block_edit
 *          saves nothing (no "saved" beside the error) for an unknown view type or a parameter posted as a list;
 *          block_edit keeps the view type unless the posted one is one of the block's
 *  VW-05 - the Layouts tab of the node view is drawn and filled only for users with explayouts/read
 *  VW-06 - the scripts under bin/php read their argument when run through bin/php/ezexec.php
 *  VW-08 - layout_edit offers and accepts the blocks and layout types of the layout's group (a mail layout only mail
 *          blocks, a site layout no mail-only block); rule_list names the rules whose layout is a mail layout
 *  VW-07 - every block of the site (BlockDefinition_*, not admin_*) has a template in the standard design, also the
 *          content components exp_component_* (a layout with one failed on the missing template)
 *  VW-08 - an explayouts/edit policy limited by Language (expLayoutsLanguageAccess): structure (layout_edit,
 *          block_edit, layout_list) only in the layout's main language, rules only without the limitation
 *  VW-10 - block_edit checks the main language of the row it writes, not that of the draft of its layout
 *  VW-09 - block_edit in another language than the layout's main one: the language switch lists the site's
 *          languages with their status, a translation is saved into translation rows only (never the block, its view
 *          type or its parameters), a text or a list of entries per translatable parameter, "Confirm" renews the stored
 *          hash, a language right limited to another language refuses, the main-language view is unchanged
 */

$failures = 0;
function vwCheck( $ok, $message )
{
    global $failures;
    echo ( $ok ? 'PASS' : 'FAIL' ), ": $message\n";
    if ( !$ok )
        $failures++;
}

$root = dirname( __DIR__ );

/** what the stand-ins were asked to do */
class vwLog
{
    public static $writes = array();
    public static $generationBumps = 0;
}

eval( 'namespace Exponential\\Runnable; abstract class ModuleView { abstract public function run( array $scope ); protected function viewResult( $result, $returned ) { return empty( $result ) ? $returned : $result; } }' );

class eZINI
{
    public static $values = array();
    public static function instance( $name = 'site.ini' ) { return new self(); }
    public function variable( $group, $name ) { return isset( self::$values[$group][$name] ) ? self::$values[$group][$name] : false; }
    public function hasVariable( $group, $name ) { return isset( self::$values[$group][$name] ); }
}
class eZDB
{
    public static $log = array();
    public static function instance() { return new self(); }
    public static $blocks = array();
    public function begin() { self::$log[] = 'begin'; }
    public function arrayQuery( $sql ) { return self::$blocks; }
    public function commit() { self::$log[] = 'commit'; return true; }
    public function rollback() { self::$log[] = 'rollback'; }
}
class eZFile
{
    public static function create( $file, $dir, $data, $atomic = false )
    {
        if ( $file === 'admin_generation' )
            vwLog::$generationBumps++;
        if ( !is_dir( $dir ) )
            mkdir( $dir, 0777, true );
        file_put_contents( $dir . '/' . $file, $data );
    }
}
class eZHTTPTool
{
    public static $post = array();
    public static function instance() { return new self(); }
    public function hasPostVariable( $name ) { return array_key_exists( $name, self::$post ); }
    public function postVariable( $name ) { return array_key_exists( $name, self::$post ) ? self::$post[$name] : null; }
}
class eZUser
{
    /** the answer for explayouts/edit */
    public static $edit = array( 'accessWord' => 'yes' );
    public static function currentUser() { return new self(); }
    public function hasAccessTo( $module, $function = false ) { return $function === 'edit' ? self::$edit : array( 'accessWord' => 'yes' ); }
}
class eZContentLanguage
{
    public $locale;
    public function __construct( $locale ) { $this->locale = $locale; }
    public function attribute( $name ) { return $name === 'locale' ? $this->locale : null; }
    public static function fetchList() { return array( new self( 'ger-DE' ), new self( 'eng-GB' ), new self( 'fre-FR' ) ); }
    public static function fetchByLocale( $locale ) { return in_array( $locale, array( 'ger-DE', 'eng-GB', 'fre-FR' ), true ) ? new self( $locale ) : false; }
}
class eZError { const KERNEL_ACCESS_DENIED = 1; const KERNEL_NOT_FOUND = 2; }
class ezpI18n
{
    public static function tr( $context, $source, $comment = null, $arguments = null ) { return strtr( $source, (array)$arguments ); }
}
class eZTemplate
{
    public static $last = array();
    public static function factory() { self::$last = array(); return new self(); }
    public function setVariable( $name, $value ) { self::$last[$name] = $value; }
    public function fetch( $uri ) { return ''; }
}
class vwModule
{
    public function handleError( $code, $kind ) { return array( 'error' => $code ); }
    public function redirectTo( $uri ) { return array( 'redirect' => $uri ); }
}

/** a persistent object stand-in */
class vwObject
{
    public $values;
    public function __construct( array $values = array() ) { $this->values = $values; }
    public function attribute( $name ) { return isset( $this->values[$name] ) ? $this->values[$name] : null; }
    public function setAttribute( $name, $value ) { $this->values[$name] = $value; }
    public function store() { if ( !isset( $this->values['id'] ) ) $this->values['id'] = 900 + count( vwLog::$writes ); vwLog::$writes[] = 'store ' . static::class; }
    public function remove() { vwLog::$writes[] = 'remove ' . static::class; }
}
class expLayoutsRuleTarget extends vwObject
{
    public static $stored = array();
    public function store() { parent::store(); self::$stored[] = $this->values; }
    public static function create( $ruleId, $type, $value ) { return new self( array( 'rule_id' => $ruleId, 'target_type' => $type, 'target_value' => $value ) ); }
}
class expLayoutsRuleCondition extends vwObject
{
    public static $stored = array();
    public function store() { parent::store(); self::$stored[] = $this->values; }
    public static function create( $ruleId, $type, $value ) { return new self( array( 'rule_id' => $ruleId, 'condition_type' => $type, 'condition_value' => $value ) ); }
}
class expLayoutsRule extends vwObject
{
    public static $all = array();
    public static function fetch( $id ) { foreach ( self::$all as $r ) if ( (int)$r->attribute( 'id' ) === (int)$id ) return $r; return false; }
    public static function create( $layoutId ) { return new self( array( 'layout_id' => $layoutId, 'priority' => 0, 'enabled' => 1 ) ); }
    public static function fetchAll() { return self::$all; }
    public static function fetchEnabled() { return array_values( array_filter( self::$all, function( $r ) { return (int)$r->attribute( 'enabled' ) === 1; } ) ); }
    public function targets() { return array(); }
    public function conditions() { return array(); }
}
class expLayoutsLayout extends vwObject
{
    public static $layouts = array();
    public static function fetch( $id ) { return isset( self::$layouts[$id] ) ? self::$layouts[$id] : false; }
    public static function fetchList( $status ) { return array(); }
    public static function create( $identifier ) { return new self( array( 'identifier' => $identifier, 'status' => 0, 'layout_type' => '' ) ); }
    public function publish() { $this->values['status'] = 2; vwLog::$writes[] = 'publish'; }
    public function mainLanguageCode() { return (string)$this->attribute( 'main_language_code' ); }
    public static $byIdentifier = array();
    public static function fetchByIdentifier( $identifier, $status = 2 ) { return isset( self::$byIdentifier[$identifier . '|' . $status] ) ? self::$byIdentifier[$identifier . '|' . $status] : false; }
}
class expLayoutsRuleActivation
{
    public static function waitingRules( $identifier ) { return array(); }
}
class expLayoutsZone extends vwObject
{
    public static $zones = array();
    public static function fetchByLayout( $layoutId, $status = null ) { return array_values( array_filter( self::$zones, function( $z ) use ( $layoutId ) { return (int)$z->attribute( 'layout_id' ) === (int)$layoutId; } ) ); }
    public static function fetch( $id ) { foreach ( self::$zones as $z ) if ( (int)$z->attribute( 'id' ) === (int)$id ) return $z; return false; }
    public static function create( $layoutId, $identifier, $status = 1 ) { return new self( array( 'layout_id' => $layoutId, 'identifier' => $identifier, 'status' => $status ) ); }
}
class expLayoutsBlock extends vwObject
{
    public static $created = array();
    public static $blocks = array();
    public static function fetchByZone( $zoneId, $status = null ) { return array(); }
    public static function fetch( $id ) { return isset( self::$blocks[$id] ) ? self::$blocks[$id] : false; }
    public static function create( $zoneId, $layoutId, $definition, $name = '' ) { self::$created[] = $definition; return new self( array( 'zone_id' => $zoneId, 'layout_id' => $layoutId, 'definition_identifier' => $definition ) ); }
}
class expLayoutsBlockParameter
{
    /** blockId => array of vwObject( name, value ) */
    public static $params = array();
    public static function fetchByBlock( $id ) { return isset( self::$params[$id] ) ? self::$params[$id] : array(); }
    public static function set( $blockId, $name, $value ) { vwLog::$writes[] = "parameter $blockId $name"; }
}
class expLayoutsBlockParameterTranslation extends vwObject
{
    /** blockId => language => name => row */
    public static $rows = array();
    public static function isValidLanguageCode( $code ) { return preg_match( '/^[A-Za-z0-9@_-]{1,20}$/D', $code ) === 1; }
    public static function fetchByBlockAndLanguage( $blockId, $language ) { return isset( self::$rows[$blockId][$language] ) ? self::$rows[$blockId][$language] : array(); }
    public static function fetchByLayout( $layoutId, $status, $language )
    {
        $result = array();
        foreach ( self::$rows as $blockId => $languages )
            if ( isset( $languages[$language] ) )
                $result[$blockId] = $languages[$language];
        return $result;
    }
    public static function set( $blockId, $name, $language, $value, $hash )
    {
        $row = new self( array( 'block_id' => $blockId, 'name' => $name, 'language_code' => $language, 'value' => $value, 'source_hash' => $hash, 'outdated' => 0 ) );
        self::$rows[$blockId][$language][$name] = $row;
        vwLog::$writes[] = "translation $blockId $language $name";
        return $row;
    }
}
class expLayoutsCollection
{
    public static function fetchByBlock( $id ) { return false; }
}
class expLayoutsBlockHandlerFactory
{
    public static function getAvailableBlocks() { return array( 'title' ); }
    // mail layouts offer only mailtext, a block for mail only
    public static function blocksForGroup( $group ) { return $group === 'mail' ? array( 'mailtext' ) : array( 'title' ); }
    public static function allowedInGroup( $identifier, $group ) { return $group === 'mail' ? $identifier === 'mailtext' : $identifier !== 'mailtext'; }
    public static function get( $identifier )
    {
        if ( $identifier === 'cards' )
            return new class { public function getParameters() { return array( 'heading' => array( 'type' => 'string', 'name' => 'Heading' ), 'items' => array( 'type' => 'textarea', 'name' => 'Items' ), 'icon' => array( 'type' => 'string', 'name' => 'Icon' ) ); } };
        return $identifier === 'title' ? new class { public function getParameters() { return array( 'title' => array( 'type' => 'string' ) ); } } : false;
    }
    public static function getBlockInfo( $identifier )
    {
        if ( $identifier === 'mailtext' )
            return array( 'identifier' => 'mailtext', 'name' => 'Mail text', 'view_types' => array( 'default' ), 'has_collection' => false );
        if ( $identifier === 'cards' )
            return array( 'identifier' => 'cards', 'name' => 'Cards', 'view_types' => array( 'default', 'wide' ), 'has_collection' => false, 'translatable_parameters' => array( 'heading', 'items.title' ) );
        return $identifier === 'title' ? array( 'identifier' => 'title', 'name' => 'Title', 'view_types' => array( 'title', 'title_big' ), 'has_collection' => false, 'translatable_parameters' => array( 'title' ) ) : false;
    }
}
class expLayoutsLayoutType
{
    public static function getTypeInfo( $identifier ) { return in_array( $identifier, array( 'layout_1', 'layout_2', 'mail_1' ), true ) ? array( 'zones' => array() ) : false; }
    public static function getZones( $identifier ) { return array(); }
    public static function getAvailableTypes( $group = 'site' ) { return array( array( 'identifier' => $group === 'mail' ? 'mail_1' : 'layout_1' ) ); }
    public static function getGroup( $identifier ) { return $identifier === 'mail_1' ? 'mail' : 'site'; }
    public static function isAdminType( $identifier ) { return false; }
}
class expLayoutsCoreLayoutService
{
    public static $loaded = array();
    public function load( $id ) { self::$loaded[] = $id; return false; }
    public function listAll() { return array(); }
}
class expLayoutsCoreRuleService
{
    public static $asked = array();
    public function listByLayout( $id ) { self::$asked[] = $id; return array(); }
}

/** The history of replaced versions has its own tests (HistorySqliteTest) */
class expLayoutsHistory
{
    public static function removeByIdentifier( $identifier ) {}
}
require_once $root . '/classes/explayoutspublishhooks.php';
require_once $root . '/classes/explayoutschangeevents.php';
require_once $root . '/classes/explayoutsresolver.php';
require_once $root . '/classes/explayoutslanguageaccess.php';
require_once $root . '/classes/explayoutstranslationstatus.php';
foreach ( array( 'rule_edit', 'rule_list', 'layout_edit', 'block_edit', 'layout_list' ) as $view )
    require_once $root . '/classes/runnable/views/explayouts/' . $view . '.php';

$sandbox = ( getenv( 'EXPLAYOUTS_TEST_TMP' ) ?: sys_get_temp_dir() ) . '/explayouts_views_' . bin2hex( random_bytes( 4 ) );
mkdir( $sandbox, 0777, true );
eZINI::$values = array( 'FileSettings' => array( 'VarDir' => $sandbox ) );

$run = function( $class, array $params, array $post )
{
    eZHTTPTool::$post = $post;
    vwLog::$writes = array();
    vwLog::$generationBumps = 0;
    $params['Module'] = new vwModule();
    $view = new $class();
    return $view->run( array( 'Params' => $params ) );
};
$ns = '\\Exponential\\View\\Extension\\Explayouts\\Explayouts\\';

try
{
    // VW-01, VW-02: rule_edit
    expLayoutsRule::$all = array( new expLayoutsRule( array( 'id' => 7, 'layout_id' => 3, 'priority' => 10, 'enabled' => 1, 'activate_with_layout' => 'landing' ) ) );
    $run( $ns . 'RuleEdit', array( 'RuleID' => 7 ), array( 'SaveRule' => 1, 'LayoutID' => 3, 'Priority' => 10, 'Enabled' => 1,
        'TargetType' => array( 'path', 'evil', 'path_regex' ), 'TargetValue' => array( 'news', 'x', '^a/b' ),
        'ConditionType' => array( 'siteaccess', 'sitacess' ), 'ConditionValue' => array( '["site"]', '["site"]' ) ) );
    vwCheck( vwLog::$writes === array() && expLayoutsRuleTarget::$stored === array() && vwLog::$generationBumps === 0,
             'VW-02 with an unknown type nothing is saved or removed' );
    vwCheck( strpos( (string)eZTemplate::$last['error'], 'evil' ) !== false && strpos( (string)eZTemplate::$last['error'], 'sitacess' ) !== false
             && (string)eZTemplate::$last['message'] === '', 'VW-02 the refused types are named, no "saved"' );
    $run( $ns . 'RuleEdit', array( 'RuleID' => 7 ), array( 'SaveRule' => 1, 'LayoutID' => 3, 'Priority' => 10, 'Enabled' => 1 ) );
    vwCheck( vwLog::$writes === array() && strpos( (string)eZTemplate::$last['error'], 'without a target' ) !== false, 'VW-02 an enabled rule without a target is not saved' );
    eZDB::$log = array();
    $run( $ns . 'RuleEdit', array( 'RuleID' => 7 ), array( 'SaveRule' => 1, 'LayoutID' => 3, 'Priority' => 10, 'Enabled' => 1,
        'TargetType' => array( 'path', 'path_regex' ), 'TargetValue' => array( 'news', '^a/b' ),
        'ConditionType' => array( 'siteaccess' ), 'ConditionValue' => array( '["site"]' ) ) );
    vwCheck( vwLog::$generationBumps === 1, 'VW-01 rule_edit Save empties the resolver cache' );
    vwCheck( expLayoutsRule::fetch( 7 )->attribute( 'activate_with_layout' ) === '', 'VW-02 a saved rule no longer waits for a layout' );
    $types = array_map( function( $t ) { return $t['target_type']; }, expLayoutsRuleTarget::$stored );
    $conditionTypes = array_map( function( $c ) { return $c['condition_type']; }, expLayoutsRuleCondition::$stored );
    vwCheck( $types === array( 'path', 'path_regex' ) && $conditionTypes === array( 'siteaccess' ) && eZDB::$log === array( 'begin', 'commit' ),
             'VW-02 a valid form is saved in one transaction' );
    expLayoutsRuleTarget::$stored = array();
    $thrown = null;
    try
    {
        $run( $ns . 'RuleEdit', array( 'RuleID' => 7 ), array( 'SaveRule' => 1, 'LayoutID' => 3, 'Priority' => 10, 'TargetType' => 'path', 'TargetValue' => 'x' ) );
    }
    catch ( Throwable $e )
    {
        $thrown = $e;
    }
    vwCheck( $thrown === null && expLayoutsRuleTarget::$stored === array(), 'VW-02 a type posted as a single value is no TypeError and stores nothing'
             . ( $thrown ? ' (' . get_class( $thrown ) . ': ' . $thrown->getMessage() . ')' : '' ) );

    // VW-01, VW-03: rule_list
    expLayoutsRule::$all = array( new expLayoutsRule( array( 'id' => 7, 'enabled' => 1 ) ), new expLayoutsRule( array( 'id' => 8, 'enabled' => 0 ) ) );
    $run( $ns . 'RuleList', array(), array() );
    vwCheck( count( eZTemplate::$last['rules'] ) === 2, 'VW-03 rule_list lists the disabled rule too' );
    $run( $ns . 'RuleList', array(), array( 'DeleteRule' => 1, 'DeleteRuleID' => 8 ) );
    vwCheck( vwLog::$generationBumps === 1, 'VW-01 rule_list Delete empties the resolver cache' );
    $run( $ns . 'RuleList', array(), array( 'CopyRule' => 1, 'CopyRuleID' => 7 ) );
    vwCheck( vwLog::$generationBumps === 1, 'VW-01 rule_list Copy empties the resolver cache' );

    // VW-01, VW-04: layout_edit
    expLayoutsLayout::$layouts = array( 3 => new expLayoutsLayout( array( 'id' => 3, 'identifier' => 'l3', 'status' => 1, 'layout_type' => 'layout_1' ) ) );
    expLayoutsZone::$zones = array( new expLayoutsZone( array( 'id' => 31, 'layout_id' => 3, 'identifier' => 'main' ) ) );
    $run( $ns . 'LayoutEdit', array( 'LayoutID' => 3 ), array( 'Publish' => 1 ) );
    vwCheck( vwLog::$generationBumps === 1, 'VW-01 layout_edit Publish empties the resolver cache' );
    expLayoutsBlock::$created = array();
    $run( $ns . 'LayoutEdit', array( 'LayoutID' => 3 ), array( 'AddBlock' => 1, 'ZoneID' => 31, 'DefinitionIdentifier' => '../../evil' ) );
    vwCheck( expLayoutsBlock::$created === array(), 'VW-04 layout_edit adds no block of an unknown definition' );
    $run( $ns . 'LayoutEdit', array( 'LayoutID' => 3 ), array( 'AddBlock' => 1, 'ZoneID' => 31, 'DefinitionIdentifier' => 'title' ) );
    vwCheck( expLayoutsBlock::$created === array( 'title' ), 'VW-04 layout_edit adds a block of the settings' );
    $run( $ns . 'LayoutEdit', array( 'LayoutID' => 3 ), array( 'SaveDraft' => 1, 'Identifier' => 'l3', 'Name' => 'L', 'LayoutType' => 'no_such_type' ) );
    vwCheck( expLayoutsLayout::$layouts[3]->attribute( 'layout_type' ) === 'layout_1' && vwLog::$writes === array()
             && (string)eZTemplate::$last['message'] === '', 'VW-04 layout_edit saves no draft with an unknown layout type' );
    $run( $ns . 'LayoutEdit', array( 'LayoutID' => 3 ), array( 'SaveDraft' => 1, 'Identifier' => 'l3', 'Name' => 'L', 'LayoutType' => 'layout_2' ) );
    vwCheck( expLayoutsLayout::$layouts[3]->attribute( 'layout_type' ) === 'layout_2', 'VW-04 layout_edit takes a known layout type' );
    // VW-08
    expLayoutsBlock::$created = array();
    $run( $ns . 'LayoutEdit', array( 'LayoutID' => 3 ), array( 'AddBlock' => 1, 'ZoneID' => 31, 'DefinitionIdentifier' => 'mailtext' ) );
    vwCheck( expLayoutsBlock::$created === array() && (string)eZTemplate::$last['error'] !== '', 'VW-08 a site layout takes no mail-only block' );
    vwCheck( array_column( eZTemplate::$last['available_blocks'], 'identifier' ) === array( 'title' )
             && array_column( eZTemplate::$last['available_types'], 'identifier' ) === array( 'layout_1' ), 'VW-08 a site layout offers the site blocks and types' );
    expLayoutsLayout::$layouts[4] = new expLayoutsLayout( array( 'id' => 4, 'identifier' => 'm4', 'status' => 1, 'layout_type' => 'mail_1' ) );
    expLayoutsZone::$zones[] = new expLayoutsZone( array( 'id' => 41, 'layout_id' => 4, 'identifier' => 'main' ) );
    $run( $ns . 'LayoutEdit', array( 'LayoutID' => 4 ), array( 'AddBlock' => 1, 'ZoneID' => 41, 'DefinitionIdentifier' => 'title' ) );
    vwCheck( expLayoutsBlock::$created === array(), 'VW-08 a mail layout takes no block without a mail rendering' );
    $run( $ns . 'LayoutEdit', array( 'LayoutID' => 4 ), array( 'AddBlock' => 1, 'ZoneID' => 41, 'DefinitionIdentifier' => 'mailtext' ) );
    vwCheck( expLayoutsBlock::$created === array( 'mailtext' ), 'VW-08 a mail layout takes a mail block' );
    vwCheck( array_column( eZTemplate::$last['available_blocks'], 'identifier' ) === array( 'mailtext' )
             && array_column( eZTemplate::$last['available_types'], 'identifier' ) === array( 'mail_1' ), 'VW-08 a mail layout offers the mail blocks and types' );
    expLayoutsRule::$all = array( new expLayoutsRule( array( 'id' => 9, 'enabled' => 1, 'layout_id' => 4 ) ), new expLayoutsRule( array( 'id' => 10, 'enabled' => 1, 'layout_id' => 3 ) ) );
    $run( $ns . 'RuleList', array(), array() );
    vwCheck( eZTemplate::$last['mail_rule_ids'] === array( 9 ), 'VW-08 rule_list names the rules of mail layouts' );

    // VW-04: block_edit
    expLayoutsBlock::$blocks = array( 5 => new expLayoutsBlock( array( 'id' => 5, 'definition_identifier' => 'title', 'view_type' => 'title' ) ) );
    $run( $ns . 'BlockEdit', array( 'BlockID' => 5 ), array( 'SaveBlock' => 1, 'Name' => 'B', 'ViewType' => '../../x' ) );
    vwCheck( expLayoutsBlock::$blocks[5]->attribute( 'view_type' ) === 'title' && vwLog::$writes === array()
             && (string)eZTemplate::$last['message'] === '', 'VW-04 block_edit saves nothing for an unknown view type' );
    $run( $ns . 'BlockEdit', array( 'BlockID' => 5 ), array( 'SaveBlock' => 1, 'Name' => 'Changed', 'ViewType' => 'title_big', 'Parameter_title' => array( 'x' ) ) );
    vwCheck( expLayoutsBlock::$blocks[5]->attribute( 'name' ) === null && vwLog::$writes === array() && (string)eZTemplate::$last['error'] !== '',
             'VW-04 block_edit saves nothing for a parameter posted as a list' );
    $run( $ns . 'BlockEdit', array( 'BlockID' => 5 ), array( 'SaveBlock' => 1, 'Name' => 'B', 'ViewType' => 'title_big' ) );
    vwCheck( expLayoutsBlock::$blocks[5]->attribute( 'view_type' ) === 'title_big', 'VW-04 block_edit takes a view type of the block' );

    // VW-01: layout_list
    $run( $ns . 'LayoutList', array(), array( 'DeleteLayout' => 1, 'DeleteLayoutID' => 3 ) );
    vwCheck( vwLog::$generationBumps === 1, 'VW-01 layout_list Delete empties the resolver cache' );

    // VW-08: a translator limited to English, layout 3 in German
    eZUser::$edit = array( 'accessWord' => 'limited', 'policies' => array( 'p1' => array( 'Language' => array( 'eng-GB' ) ) ) );
    expLayoutsLayout::$layouts = array( 3 => new expLayoutsLayout( array( 'id' => 3, 'identifier' => 'l3', 'status' => 1, 'layout_type' => 'layout_1', 'main_language_code' => 'ger-DE' ) ) );
    expLayoutsBlock::$blocks = array( 5 => new expLayoutsBlock( array( 'id' => 5, 'layout_id' => 3, 'definition_identifier' => 'title', 'view_type' => 'title' ) ) );
    $denied = $run( $ns . 'LayoutEdit', array( 'LayoutID' => 3 ), array( 'Publish' => 1 ) );
    vwCheck( $denied === array( 'error' => eZError::KERNEL_ACCESS_DENIED ) && vwLog::$writes === array(), 'VW-08 layout_edit refuses a layout in another main language' );
    $denied = $run( $ns . 'BlockEdit', array( 'BlockID' => 5 ), array( 'SaveBlock' => 1, 'Name' => 'B', 'ViewType' => 'title_big' ) );
    vwCheck( $denied === array( 'error' => eZError::KERNEL_ACCESS_DENIED ) && expLayoutsBlock::$blocks[5]->attribute( 'view_type' ) === 'title',
             'VW-08 block_edit refuses a block of a layout in another main language' );
    $denied = $run( $ns . 'LayoutList', array(), array( 'DeleteLayout' => 1, 'DeleteLayoutID' => 3 ) );
    vwCheck( $denied === array( 'error' => eZError::KERNEL_ACCESS_DENIED ) && vwLog::$writes === array(), 'VW-08 layout_list deletes no layout in another main language' );
    $denied = $run( $ns . 'RuleList', array(), array( 'DeleteRule' => 1, 'DeleteRuleID' => 7 ) );
    vwCheck( $denied === array( 'error' => eZError::KERNEL_ACCESS_DENIED ) && vwLog::$writes === array(), 'VW-08 rule_list changes no rule with a limited right' );
    $denied = $run( $ns . 'RuleEdit', array( 'RuleID' => 7 ), array() );
    vwCheck( $denied === array( 'error' => eZError::KERNEL_ACCESS_DENIED ), 'VW-08 rule_edit is closed to a limited right' );
    $denied = $run( $ns . 'LayoutList', array(), array( 'ImportLayout' => 1, 'ImportJson' => '{}' ) );
    vwCheck( $denied === array( 'error' => eZError::KERNEL_ACCESS_DENIED ), 'VW-08 layout_list imports nothing with a limited right' );
    eZUser::$edit = array( 'accessWord' => 'limited', 'policies' => array( 'p1' => array( 'Language' => array( 'ger-DE' ) ) ) );
    $run( $ns . 'LayoutEdit', array( 'LayoutID' => 3 ), array( 'Publish' => 1 ) );
    vwCheck( vwLog::$writes === array( 'publish' ), 'VW-08 layout_edit publishes for a right in the main language' );
    eZUser::$edit = array( 'accessWord' => 'no' );
    $denied = $run( $ns . 'LayoutList', array(), array( 'DeleteLayout' => 1, 'DeleteLayoutID' => 3 ) );
    vwCheck( $denied === array( 'error' => eZError::KERNEL_ACCESS_DENIED ) && vwLog::$writes === array(), 'VW-08 layout_list deletes nothing without the edit policy' );
    eZUser::$edit = array( 'accessWord' => 'yes' );

    // VW-10: the published layout is German, its draft English; a right limited to English reaches the draft, not
    // the published row that block_edit writes
    eZUser::$edit = array( 'accessWord' => 'limited', 'policies' => array( 'p1' => array( 'Language' => array( 'eng-GB' ) ) ) );
    $published = new expLayoutsLayout( array( 'id' => 4, 'identifier' => 'l4', 'status' => 2, 'layout_type' => 'layout_1', 'main_language_code' => 'ger-DE' ) );
    $draft = new expLayoutsLayout( array( 'id' => 5, 'identifier' => 'l4', 'status' => 1, 'layout_type' => 'layout_1', 'main_language_code' => 'eng-GB' ) );
    expLayoutsLayout::$layouts = array( 4 => $published, 5 => $draft );
    expLayoutsLayout::$byIdentifier = array( 'l4|1' => $draft );
    expLayoutsBlock::$blocks = array(
        8 => new expLayoutsBlock( array( 'id' => 8, 'layout_id' => 4, 'definition_identifier' => 'title', 'view_type' => 'title' ) ),
        9 => new expLayoutsBlock( array( 'id' => 9, 'layout_id' => 5, 'definition_identifier' => 'title', 'view_type' => 'title' ) ),
    );
    $denied = $run( $ns . 'BlockEdit', array( 'BlockID' => 8 ), array( 'SaveBlock' => 1, 'Name' => 'B', 'ViewType' => 'title_big' ) );
    vwCheck( $denied === array( 'error' => eZError::KERNEL_ACCESS_DENIED ) && expLayoutsBlock::$blocks[8]->attribute( 'view_type' ) === 'title',
             'VW-10 block_edit refuses to write the block of a published layout in a language the right does not name, although its draft is in that language' );
    $run( $ns . 'BlockEdit', array( 'BlockID' => 9 ), array( 'SaveBlock' => 1, 'Name' => 'B', 'ViewType' => 'title_big' ) );
    vwCheck( expLayoutsBlock::$blocks[9]->attribute( 'view_type' ) === 'title_big', 'VW-10 block_edit writes the block of the draft for a right in its language' );
    expLayoutsLayout::$byIdentifier = array();
    eZUser::$edit = array( 'accessWord' => 'yes' );

    // VW-09: layout 3 in German; block 5 (title) and block 6 (cards with a list parameter)
    $param = function( $name, $value ) { return new vwObject( array( 'name' => $name, 'value' => $value ) ); };
    expLayoutsLayout::$layouts = array( 3 => new expLayoutsLayout( array( 'id' => 3, 'identifier' => 'l3', 'status' => 1, 'layout_type' => 'layout_1', 'main_language_code' => 'ger-DE' ) ) );
    expLayoutsBlock::$blocks = array(
        5 => new expLayoutsBlock( array( 'id' => 5, 'layout_id' => 3, 'definition_identifier' => 'title', 'view_type' => 'title', 'name' => 'T' ) ),
        6 => new expLayoutsBlock( array( 'id' => 6, 'layout_id' => 3, 'definition_identifier' => 'cards', 'view_type' => 'default', 'name' => 'C' ) ),
    );
    $mainItems = "Eins|a\nZwei|b";
    expLayoutsBlockParameter::$params = array( 5 => array( $param( 'title', 'Hallo' ) ),
        6 => array( $param( 'heading', 'Karten' ), $param( 'items', $mainItems ), $param( 'icon', 'star' ) ) );
    expLayoutsBlockParameterTranslation::$rows = array();
    eZDB::$blocks = array( array( 'id' => 5, 'definition_identifier' => 'title' ), array( 'id' => 6, 'definition_identifier' => 'cards' ) );
    eZUser::$edit = array( 'accessWord' => 'yes' );

    $run( $ns . 'BlockEdit', array( 'BlockID' => 5 ), array() );
    vwCheck( eZTemplate::$last['translating'] === false && array_key_exists( 'parameters', eZTemplate::$last ) && eZTemplate::$last['parameters'] === array( 'title' => array( 'type' => 'string' ) ),
             'VW-09 the main-language view is the structure form, unchanged' );
    $switch = array();
    foreach ( eZTemplate::$last['languages'] as $entry )
        $switch[$entry['language']] = $entry;
    vwCheck( array_keys( $switch ) === array( 'ger-DE', 'eng-GB', 'fre-FR' ) && $switch['ger-DE']['is_main'] === true && $switch['ger-DE']['status'] === null
             && $switch['eng-GB']['status'] === expLayoutsTranslationStatus::MISSING && $switch['fre-FR']['editable'] === true,
             'VW-09 the switch lists the site languages, the main one without a status, the others with theirs' );

    $run( $ns . 'BlockEdit', array( 'BlockID' => 5, 'Language' => 'eng-GB' ), array() );
    $fields = eZTemplate::$last['translation_fields'];
    vwCheck( eZTemplate::$last['translating'] === true && count( $fields ) === 1 && $fields[0]['name'] === 'title' && $fields[0]['main'] === 'Hallo'
             && $fields[0]['status'] === expLayoutsTranslationStatus::MISSING && $fields[0]['is_list'] === false,
             'VW-09 a translation view shows the translatable fields with the main text and the status' );
    vwCheck( !array_key_exists( 'parameters', eZTemplate::$last ) || eZTemplate::$last['parameters'] === array(), 'VW-09 a translation view offers no structure parameters' );

    $run( $ns . 'BlockEdit', array( 'BlockID' => 5, 'Language' => 'eng-GB' ),
        array( 'SaveTranslation' => 1, 'Translation' => array( 'title' => 'Hello' ), 'Name' => 'Evil', 'ViewType' => 'title_big', 'Parameter_title' => 'Evil' ) );
    vwCheck( vwLog::$writes === array( 'translation 5 eng-GB title' ) && expLayoutsBlockParameterTranslation::$rows[5]['eng-GB']['title']->attribute( 'value' ) === 'Hello'
             && expLayoutsBlockParameterTranslation::$rows[5]['eng-GB']['title']->attribute( 'source_hash' ) === sha1( 'Hallo' )
             && expLayoutsBlock::$blocks[5]->attribute( 'view_type' ) === 'title' && expLayoutsBlock::$blocks[5]->attribute( 'name' ) === 'T',
             'VW-09 saving a translation writes translation rows only, not the block, view type or parameters' );
    vwCheck( eZTemplate::$last['translation_fields'][0]['status'] === expLayoutsTranslationStatus::COMPLETE && (string)eZTemplate::$last['message'] !== '',
             'VW-09 after saving the field is complete and the user is told' );

    $run( $ns . 'BlockEdit', array( 'BlockID' => 5, 'Language' => 'eng-GB' ), array( 'SaveBlock' => 1, 'Name' => 'Evil', 'ViewType' => 'title_big', 'Parameter_title' => 'Evil' ) );
    vwCheck( vwLog::$writes === array() && expLayoutsBlock::$blocks[5]->attribute( 'view_type' ) === 'title', 'VW-09 the structure form posted into a translation view saves nothing' );

    $run( $ns . 'BlockEdit', array( 'BlockID' => 5, 'Language' => 'eng-GB' ), array( 'SaveTranslation' => 1, 'Translation' => array( 'view_type' => 'x' ) ) );
    vwCheck( vwLog::$writes === array() && (string)eZTemplate::$last['error'] !== '', 'VW-09 a parameter that is not translatable is refused, nothing saved' );
    $run( $ns . 'BlockEdit', array( 'BlockID' => 5, 'Language' => 'eng-GB' ), array( 'SaveTranslation' => 1, 'Translation' => array( 'title' => array( 'x' ) ) ) );
    vwCheck( vwLog::$writes === array() && (string)eZTemplate::$last['error'] !== '', 'VW-09 a text posted as a list is refused, nothing saved' );
    $run( $ns . 'BlockEdit', array( 'BlockID' => 5, 'Language' => 'eng-GB' ), array( 'SaveTranslation' => 1, 'Translation' => 'x' ) );
    vwCheck( vwLog::$writes === array() && (string)eZTemplate::$last['error'] !== '', 'VW-09 a Translation posted as a single value is refused, no TypeError' );
    $result = $run( $ns . 'BlockEdit', array( 'BlockID' => 5, 'Language' => 'xx' ), array() );
    vwCheck( $result === array( 'error' => eZError::KERNEL_NOT_FOUND ), 'VW-09 a language the site does not have is not found' );

    // a text and a list field
    $run( $ns . 'BlockEdit', array( 'BlockID' => 6, 'Language' => 'fre-FR' ), array() );
    $byName = array();
    foreach ( eZTemplate::$last['translation_fields'] as $field )
        $byName[$field['name']] = $field;
    vwCheck( array_keys( $byName ) === array( 'heading', 'items.title' ) && $byName['items.title']['is_list'] === true && $byName['items.title']['main'] === array( 'Eins', 'Zwei' )
             && $byName['items.title']['value'] === array( '', '' ) && $byName['heading']['label'] === 'Heading',
             'VW-09 a list field is one entry per main item, the main entries read-only' );
    $run( $ns . 'BlockEdit', array( 'BlockID' => 6, 'Language' => 'fre-FR' ),
        array( 'SaveTranslation' => 1, 'Translation' => array( 'heading' => 'Cartes', 'items.title' => array( 'Un', 'Deux' ) ) ) );
    $saved = expLayoutsBlockParameterTranslation::$rows[6]['fre-FR'];
    vwCheck( $saved['items.title']->attribute( 'value' ) === '["Un","Deux"]' && $saved['heading']->attribute( 'value' ) === 'Cartes'
             && $saved['items.title']->attribute( 'source_hash' ) === sha1( $mainItems ), 'VW-09 a list field is stored as a JSON list of texts with the hash of the main list' );
    $run( $ns . 'BlockEdit', array( 'BlockID' => 6, 'Language' => 'fre-FR' ), array( 'SaveTranslation' => 1, 'Translation' => array( 'items.title' => 'Un' ) ) );
    vwCheck( (string)eZTemplate::$last['error'] !== '', 'VW-09 a list field posted as a single text is refused' );
    $run( $ns . 'BlockEdit', array( 'BlockID' => 6, 'Language' => 'fre-FR' ), array( 'SaveTranslation' => 1, 'Translation' => array( 'items.title' => array( 'Un', array( 'x' ) ) ) ) );
    vwCheck( (string)eZTemplate::$last['error'] !== '', 'VW-09 a list entry that is not a text is refused' );

    // an edit of one field leaves an outdated other field outdated; blank and miscounted lists
    expLayoutsBlockParameter::$params[6] = array( $param( 'heading', 'Karten neu' ), $param( 'items', $mainItems ), $param( 'icon', 'star' ) );
    eZDB::$log = array();
    $run( $ns . 'BlockEdit', array( 'BlockID' => 6, 'Language' => 'fre-FR' ),
        array( 'SaveTranslation' => 1, 'Translation' => array( 'heading' => 'Cartes', 'items.title' => array( 'Premier', 'Deux' ) ) ) );
    $saved = expLayoutsBlockParameterTranslation::$rows[6]['fre-FR'];
    vwCheck( vwLog::$writes === array( 'translation 6 fre-FR items.title' ) && $saved['heading']->attribute( 'source_hash' ) === sha1( 'Karten' )
             && eZDB::$log === array( 'begin', 'commit' ),
             'VW-09 saving one field leaves an unchanged outdated field outdated, in one transaction' );
    $byName = array();
    foreach ( eZTemplate::$last['translation_fields'] as $field )
        $byName[$field['name']] = $field;
    vwCheck( $byName['heading']['status'] === expLayoutsTranslationStatus::OUTDATED, 'VW-09 the untouched field is still outdated' );
    $run( $ns . 'BlockEdit', array( 'BlockID' => 6, 'Language' => 'fre-FR' ), array( 'SaveTranslation' => 1, 'Translation' => array( 'items.title' => array( '', '' ) ) ) );
    vwCheck( expLayoutsBlockParameterTranslation::$rows[6]['fre-FR']['items.title']->attribute( 'value' ) === ''
             && eZTemplate::$last['translation_fields'][1]['status'] === expLayoutsTranslationStatus::MISSING, 'VW-09 a blank list is stored empty and counts as missing' );
    $run( $ns . 'BlockEdit', array( 'BlockID' => 6, 'Language' => 'fre-FR' ), array( 'SaveTranslation' => 1, 'Translation' => array( 'items.title' => array( 'Un' ) ) ) );
    vwCheck( vwLog::$writes === array() && (string)eZTemplate::$last['error'] !== '', 'VW-09 a list with another entry count than the main list is refused, nothing saved' );

    // outdated and confirm
    expLayoutsBlockParameter::$params[5] = array( $param( 'title', 'Hallo Welt' ) );
    $run( $ns . 'BlockEdit', array( 'BlockID' => 5, 'Language' => 'eng-GB' ), array() );
    vwCheck( eZTemplate::$last['translation_fields'][0]['status'] === expLayoutsTranslationStatus::OUTDATED, 'VW-09 a changed main text makes the translation outdated' );
    $run( $ns . 'BlockEdit', array( 'BlockID' => 5, 'Language' => 'eng-GB' ), array( 'ConfirmTranslation' => 'title' ) );
    $row = expLayoutsBlockParameterTranslation::$rows[5]['eng-GB']['title'];
    vwCheck( $row->attribute( 'source_hash' ) === sha1( 'Hallo Welt' ) && $row->attribute( 'value' ) === 'Hello'
             && eZTemplate::$last['translation_fields'][0]['status'] === expLayoutsTranslationStatus::COMPLETE
             && vwLog::$writes === array( 'store expLayoutsBlockParameterTranslation' ),
             'VW-09 Confirm renews the hash, keeps the text, writes no structure' );
    $run( $ns . 'BlockEdit', array( 'BlockID' => 5, 'Language' => 'eng-GB' ), array( 'ConfirmTranslation' => 'view_type' ) );
    vwCheck( (string)eZTemplate::$last['error'] !== '', 'VW-09 Confirm of a parameter that is not translatable is refused' );

    // language right
    eZUser::$edit = array( 'accessWord' => 'limited', 'policies' => array( 'p1' => array( 'Language' => array( 'eng-GB' ) ) ) );
    expLayoutsBlockParameter::$params[5] = array( $param( 'title', 'Hallo' ) );
    $run( $ns . 'BlockEdit', array( 'BlockID' => 5, 'Language' => 'eng-GB' ), array( 'SaveTranslation' => 1, 'Translation' => array( 'title' => 'Hi' ) ) );
    vwCheck( vwLog::$writes === array( 'translation 5 eng-GB title' ), 'VW-09 a user limited to English saves the English translation of a German layout' );
    $denied = $run( $ns . 'BlockEdit', array( 'BlockID' => 5, 'Language' => 'fre-FR' ), array( 'SaveTranslation' => 1, 'Translation' => array( 'title' => 'Salut' ) ) );
    vwCheck( $denied === array( 'error' => eZError::KERNEL_ACCESS_DENIED ) && vwLog::$writes === array(), 'VW-09 a user limited to English cannot save the French translation' );
    $denied = $run( $ns . 'BlockEdit', array( 'BlockID' => 5, 'Language' => 'fre-FR' ), array( 'ConfirmTranslation' => 'title' ) );
    vwCheck( $denied === array( 'error' => eZError::KERNEL_ACCESS_DENIED ) && vwLog::$writes === array(), 'VW-09 a user limited to English cannot confirm the French translation' );
    eZUser::$edit = array( 'accessWord' => 'yes' );

    // VW-05
    $tabIni = (string)file_get_contents( $root . '/settings/admininterface.ini.append.php' );
    vwCheck( (bool)preg_match( '/\[AdditionalTab_layouts\][^\[]*HeaderTemplate=explayouts_header\.tpl/', $tabIni ), 'VW-05 the tab has a header template' );
    $header = (string)@file_get_contents( $root . '/design/admin/templates/tabs/explayouts_header.tpl' );
    $access = "fetch( 'user', 'has_access_to', hash( 'module', 'explayouts', 'function', 'read' ) )";
    vwCheck( strpos( $header, $access ) !== false && strpos( $header, '<li id="node-tab-{$tab}"' ) > strpos( $header, $access ),
             'VW-05 the header draws the tab only with explayouts/read' );
    foreach ( array( 'admin', 'admin4' ) as $design )
    {
        $tab = (string)file_get_contents( $root . "/design/$design/templates/tabs/explayouts.tpl" );
        vwCheck( strpos( $tab, $access ) !== false && strpos( $tab, $access ) < strpos( $tab, 'layout_summary_for_node' ),
                 "VW-05 the $design tab fetches nothing without explayouts/read" );
    }

    // VW-06
    foreach ( array( 'layout_info.php' => 'expLayoutsCoreLayoutService', 'rule_list.php' => 'expLayoutsCoreRuleService' ) as $scriptName => $service )
    {
        $vwScriptPath = $root . '/bin/php/' . $scriptName;
        $options = array( 'arguments' => array( $vwScriptPath, '42' ) );
        expLayoutsCoreLayoutService::$loaded = array();
        expLayoutsCoreRuleService::$asked = array();
        $runScript = function() use ( $vwScriptPath, $options ) { ob_start(); $result = include $vwScriptPath; return array( $result, ob_get_clean() ); };
        list( , $output ) = $runScript();
        $asked = $service === 'expLayoutsCoreLayoutService' ? expLayoutsCoreLayoutService::$loaded : expLayoutsCoreRuleService::$asked;
        vwCheck( $asked === array( 42 ) && strpos( $output, 'Usage' ) === false, "VW-06 $scriptName reads its argument under ezexec" );
    }
    $vwScriptPath = $root . '/bin/php/block_list.php';
    $options = array( 'arguments' => array( $vwScriptPath, '3' ) );
    $runScript = function() use ( $vwScriptPath, &$options ) { ob_start(); include $vwScriptPath; return ob_get_clean(); };
    vwCheck( strpos( $runScript(), 'Usage' ) === false, 'VW-06 block_list.php reads its argument under ezexec' );
    $options = array( 'arguments' => array( $vwScriptPath ) );
    vwCheck( strpos( $runScript(), 'Usage' ) !== false, 'VW-06 without an argument it says how to call it' );

    // VW-07
    preg_match_all( '/^\[BlockDefinition_([a-z0-9_]+)\]/m', (string)file_get_contents( $root . '/settings/explayouts.ini.append.php' ), $matches );
    $missing = array();
    foreach ( $matches[1] as $definition )
    {
        if ( strpos( $definition, 'admin_' ) !== 0 && !is_file( $root . '/design/standard/templates/explayouts/block/' . $definition . '.tpl' ) )
            $missing[] = $definition;
    }
    vwCheck( count( $matches[1] ) > 40 && $missing === array(), 'VW-07 every site block has a standard template' . ( $missing ? ' (missing: ' . implode( ', ', $missing ) . ')' : '' ) );
    $component = (string)@file_get_contents( $root . '/design/standard/templates/explayouts/block/exp_component.tpl' );
    vwCheck( strpos( $component, '{$block.definition_identifier|wash}' ) !== false && strpos( $component, '{$block.view_type|wash}' ) !== false,
             'VW-07 the component template prints only washed values' );
}
finally
{
    $it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $sandbox, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
    foreach ( $it as $file )
        $file->isDir() ? rmdir( $file->getPathname() ) : unlink( $file->getPathname() );
    rmdir( $sandbox );
}

echo $failures ? "$failures failed\n" : "all passed\n";
exit( $failures ? 1 : 0 );
