<?php
/**
 * The events of expLayoutsChangeEvents, without the kernel: eZPersistentObject and ezpEvent are stand-ins on in-memory
 * tables, the layout, zone, rule, target and condition classes are the real ones.
 *
 * Run directly with:
 *   php tests/explayoutschangeeventstest.php
 *
 *  CE-01 - publishing a layout announces it once, with its identifier; a draft that is stored or removed is silent
 *  CE-02 - a shared layout names every published layout linking to it, through a chain and a cycle, and no draft
 *  CE-03 - unpublishing and deleting are announced, replacing the published row while publishing is not a deletion
 *  CE-04 - a rule is announced when it is added, changed, disabled, enabled or removed; a disabled one is not
 *  CE-05 - targets and conditions announce their rule when it is enabled
 *  CE-06 - the first publish of a layout enabled rules already point to announces the rules too
 *  CE-07 - without a listener nothing is read; a failing listener does not stop the change
 *  CE-08 - a form sent for a published layout announces it, one for a draft does not
 */

$failures = 0;
function ceCheck( $ok, $message )
{
    global $failures;
    echo ( $ok ? 'PASS' : 'FAIL' ), ": $message\n";
    if ( !$ok )
        $failures++;
}

class eZPersistentObject
{
    public static $tables = array();
    public static $queries = 0;
    public $values;
    public function __construct( $row = array() )
    {
        $this->values = array();
        foreach ( static::definition()['fields'] as $name => $field )
            $this->values[$name] = isset( $row[$name] ) ? $row[$name] : $field['default'];
    }
    public function attribute( $name ) { return isset( $this->values[$name] ) ? $this->values[$name] : null; }
    public function setAttribute( $name, $value ) { $this->values[$name] = $value; }
    public function store( $fieldFilters = null )
    {
        $table = static::definition()['name'];
        if ( (int)$this->values['id'] === 0 )
            $this->values['id'] = empty( self::$tables[$table] ) ? 1 : max( array_keys( self::$tables[$table] ) ) + 1;
        self::$tables[$table][$this->values['id']] = $this->values;
    }
    public function remove( $conditions = null, $extraConditions = null )
    {
        unset( self::$tables[static::definition()['name']][$this->values['id']] );
    }
    public static function fetchObjectList( $def, $fieldFilters = null, $conds = null, $sorts = null, $limit = null, $asObject = true )
    {
        self::$queries++;
        $list = array();
        foreach ( isset( self::$tables[$def['name']] ) ? self::$tables[$def['name']] : array() as $row )
        {
            foreach ( (array)$conds as $field => $value )
            {
                // array( array( 1, 2 ) ) is IN ( 1, 2 ), as in the kernel
                $in = is_array( $value ) ? $value[0] : array( $value );
                if ( !in_array( (string)$row[$field], array_map( 'strval', $in ), true ) )
                    continue 2;
            }
            $list[] = new $def['class_name']( $row );
        }
        return isset( $limit['limit'] ) ? array_slice( $list, 0, $limit['limit'] ) : $list;
    }
    public static function fetchObject( $def, $fieldFilters = null, $conds = null, $asObject = true )
    {
        $list = self::fetchObjectList( $def, null, $conds );
        return $list ? $list[0] : null;
    }
}
class ezpEvent
{
    private static $instance;
    public $listeners = array();
    public static function getInstance() { return self::$instance ?: self::$instance = new self(); }
    public function hasListeners( $name ) { return !empty( $this->listeners[$name] ); }
    public function notify( $name, array $params = array() )
    {
        foreach ( isset( $this->listeners[$name] ) ? $this->listeners[$name] : array() as $listener )
            call_user_func_array( $listener, array_values( $params ) );
    }
}
class eZDB
{
    public static function instance() { return new self(); }
    public function escapeString( $s ) { return $s; }
    public function begin() {}
    public function commit() { return true; }
    public function rollback() {}
    /** The three statements of expLayoutsLayout::publish() */
    public function query( $sql )
    {
        $tables = &eZPersistentObject::$tables;
        if ( preg_match( "/^DELETE FROM explayouts_layout WHERE identifier = '(.*)' AND status = 1 AND id != (\\d+)$/", $sql, $m ) )
        {
            foreach ( $tables['explayouts_layout'] as $id => $row )
                if ( $row['identifier'] === $m[1] && (int)$row['status'] === 1 && $id !== (int)$m[2] )
                    unset( $tables['explayouts_layout'][$id] );
        }
        elseif ( preg_match( '/^UPDATE (\w+) SET (\w+) = (\d+) WHERE \2 = (\d+)$/', $sql, $m ) )
        {
            foreach ( isset( $tables[$m[1]] ) ? $tables[$m[1]] : array() as $id => $row )
                if ( (int)$row[$m[2]] === (int)$m[4] )
                    $tables[$m[1]][$id][$m[2]] = (int)$m[3];
        }
        else
            throw new Exception( "unexpected statement: $sql" );
        return true;
    }
}
class eZDebug
{
    public static $errors = array();
    public static function writeError( $message, $label = '' ) { self::$errors[] = $message; }
    public static function writeWarning( $message, $label = '' ) {}
}
class expLayoutsBlock
{
    public static function fetchByZone( $id, $status = 2 ) { return array(); }
    public static function hasExtraColumns() { return false; }
}
/** The display settings have their own tests (HistorySqliteTest) */
class expLayoutsExtraFields
{
    public static function publishDescription( $draft, $published ) {}
}
/** The history of replaced versions has its own tests (HistorySqliteTest) */
class expLayoutsHistory
{
    public static function lock( $id ) {}
    public static function keep( $layout ) {}
    public static function prune( $layout ) {}
    public static function removeContent( $layout ) {}
    public static function removeByIdentifier( $identifier ) {}
}
/** The history of replaced versions has its own tests (HistorySqliteTest) */
class expLayoutsHistory
{
    public static function lock( $id ) {}
    public static function keep( $layout ) {}
    public static function prune( $layout ) {}
    public static function removeContent( $layout ) {}
    public static function removeByIdentifier( $identifier ) {}
}

$base = dirname( __DIR__ ) . '/classes/';
foreach ( array( 'changeevents', 'versionrows', 'layout', 'zone', 'rule', 'ruletarget', 'rulecondition', 'ruleactivation', 'publishhooks' ) as $name )
    require_once $base . 'explayouts' . $name . '.php';

$sent = array();
$listen = function() use ( &$sent )
{
    $sent = array();
    ezpEvent::getInstance()->listeners = array(
        'explayouts/layout/change' => array( function( $action, $identifier, $shared, $linked ) use ( &$sent ) { $sent[] = array( $action, $identifier, $shared, $linked ); } ),
        'explayouts/rule/change' => array( function( $ruleId ) use ( &$sent ) { $sent[] = $ruleId; } ),
    );
};
$layoutRow = function( $id, $identifier, $status = 2, $shared = 0 )
{
    return array( 'id' => $id, 'identifier' => $identifier, 'name' => '', 'layout_type' => 'layout_1', 'main_language_code' => '',
                  'shared' => $shared, 'status' => $status, 'created' => 0, 'modified' => 0 );
};
$zoneRow = function( $id, $layoutId, $linkedId = null, $linkedZone = null, $status = 2 )
{
    return array( 'id' => $id, 'layout_id' => $layoutId, 'identifier' => 'top', 'linked_layout_id' => $linkedId,
                  'linked_zone_identifier' => $linkedZone, 'status' => $status, 'position' => 0 );
};
$reset = function( array $tables ) use ( $listen )
{
    eZPersistentObject::$tables = array();
    foreach ( $tables as $table => $rows )
        foreach ( $rows as $row )
            eZPersistentObject::$tables[$table][$row['id']] = $row;
    $listen();
};

// CE-01, CE-03
$reset( array( 'explayouts_layout' => array( $layoutRow( 1, 'aaa' ), $layoutRow( 2, 'aaa', 1 ) ),
               'explayouts_rule' => array( array( 'id' => 4, 'layout_id' => 1, 'priority' => 1, 'enabled' => 1, 'activate_with_layout' => '' ) ) ) );
expLayoutsLayout::fetch( 2 )->store();
ceCheck( $sent === array(), 'CE-01 a stored draft is not announced' );
expLayoutsLayout::fetch( 2 )->publish();
ceCheck( $sent === array( array( 'published', 'aaa', false, array() ) ), 'CE-01 CE-03 a publish over the published layout is announced once, as published' );
$sent = array();
expLayoutsPublishHooks::deleted( new expLayoutsLayout( $layoutRow( 9, 'aaa', 1 ) ) );
ceCheck( $sent === array(), 'CE-01 a removed draft is not announced' );

// CE-02
$reset( array( 'explayouts_layout' => array( $layoutRow( 1, 'shared', 2, 1 ), $layoutRow( 2, 'direct' ), $layoutRow( 3, 'middle', 2, 1 ), $layoutRow( 4, '1234' ), $layoutRow( 5, 'draft', 1 ), $layoutRow( 6, 'half' ) ),
               'explayouts_zone' => array( $zoneRow( 1, 1, 3, 'top' ), $zoneRow( 2, 2, 1, 'top' ), $zoneRow( 3, 3, 1, 'top' ), $zoneRow( 4, 4, 3, 'top' ), $zoneRow( 5, 5, 1, 'top', 1 ), $zoneRow( 6, 6, 1, '' ) ) ) );
expLayoutsPublishHooks::published( expLayoutsLayout::fetch( 1 ) );
ceCheck( $sent === array( array( 'published', 'shared', true, array( 'direct', 'middle', '1234' ) ) ), 'CE-02 the linking layouts, through a chain that is a cycle, without drafts and half links' );

// CE-03
$sent = array();
$layout = expLayoutsLayout::fetch( 2 );
$layout->setAttribute( 'status', 1 );
ceCheck( $sent === array(), 'CE-03 nothing is announced before the layout is stored' );
$layout->store();
$layout->store();
ceCheck( $sent === array( array( 'unpublished', 'direct', false, array() ) ), 'CE-03 unpublishing is announced once' );
$sent = array();
$layout = expLayoutsLayout::fetch( 4 );
$layout->remove();
expLayoutsPublishHooks::deleted( $layout );
ceCheck( $sent === array( array( 'deleted', '1234', false, array() ) ), 'CE-03 deleting is announced' );

// CE-04
$sent = array();
$rule = expLayoutsRule::create( 1, 5 );
$rule->store();
$id = $rule->attribute( 'id' );
$rule->setAttribute( 'priority', 7 );
$rule->store();
$rule->setAttribute( 'enabled', 0 );
$rule->store();
ceCheck( $sent === array( $id, $id, $id ), 'CE-04 adding, changing and disabling a rule are announced' );
$sent = array();
$rule->setAttribute( 'priority', 9 );
$rule->store();
$new = new expLayoutsRule( array( 'layout_id' => 1, 'enabled' => 1 ) );
$new->setAttribute( 'enabled', 0 );
$new->store();
$new->remove();
ceCheck( $sent === array(), 'CE-04 a disabled rule is silent' );
$rule->setAttribute( 'enabled', 1 );
$rule->store();
ceCheck( $sent === array( $id ), 'CE-04 enabling is announced' );

// CE-05
foreach ( array( 'expLayoutsRuleTarget', 'expLayoutsRuleCondition' ) as $class )
{
    $sent = array();
    $part = $class::create( $id, 'node', '2' );
    $part->store();
    $part->remove();
    ceCheck( $sent === array( $id, $id ), "CE-05 $class of an enabled rule" );
    $rule->setAttribute( 'enabled', 0 );
    $rule->store();
    $sent = array();
    $part->store();
    ceCheck( $sent === array(), "CE-05 $class of a disabled rule" );
    $rule->setAttribute( 'enabled', 1 );
    $rule->store();
}
$sent = array();
$rule->remove();
ceCheck( $sent === array( $id ), 'CE-04 removing an enabled rule is announced' );

// CE-06
$reset( array( 'explayouts_layout' => array( $layoutRow( 1, 'new', 1 ) ),
               'explayouts_rule' => array( array( 'id' => 4, 'layout_id' => 1, 'priority' => 1, 'enabled' => 1, 'activate_with_layout' => '' ) ) ) );
expLayoutsLayout::fetch( 1 )->publish();
ceCheck( $sent === array( 4, array( 'published', 'new', false, array() ) ), 'CE-06 the first publish announces the rules of the layout too' );

// CE-08
$_SERVER['REQUEST_METHOD'] = 'GET';
$sent = array();
expLayoutsChangeEvents::edited( expLayoutsLayout::fetch( 1 ) );
$_SERVER['REQUEST_METHOD'] = 'POST';
expLayoutsChangeEvents::edited( new expLayoutsLayout( $layoutRow( 8, 'd', 1 ) ) );
expLayoutsChangeEvents::edited( null );
ceCheck( $sent === array(), 'CE-08 viewing a published layout or editing a draft is silent' );
expLayoutsChangeEvents::edited( expLayoutsLayout::fetch( 1 ) );
ceCheck( $sent === array( array( 'updated', 'new', false, array() ) ), 'CE-08 a form for the published layout is announced' );

// CE-07
ezpEvent::getInstance()->listeners = array();
$layout = expLayoutsLayout::fetch( 1 );
eZPersistentObject::$queries = 0;
expLayoutsChangeEvents::layout( $layout, 'published' );
expLayoutsChangeEvents::rulePart( 4 );
ceCheck( eZPersistentObject::$queries === 0, 'CE-07 without a listener nothing is read' );
ezpEvent::getInstance()->listeners['explayouts/rule/change'][] = function() { throw new RuntimeException( 'boom' ); };
$rule = expLayoutsRule::fetch( 4 );
$rule->store();
ceCheck( count( eZDebug::$errors ) === 1 && strpos( eZDebug::$errors[0], 'boom' ) !== false, 'CE-07 a failing listener is logged and the rule stays stored' );

echo $failures ? "$failures failed\n" : "all passed\n";
exit( $failures ? 1 : 0 );
