<?php
/**
 * expLayoutsRule::preloadRelations() and its use by expLayoutsResolver, without the kernel: eZPersistentObject is a
 * stand-in that serves three in-memory tables and counts the queries; the rule, target and condition classes are the
 * real ones.
 *
 * Run directly with:
 *   php tests/explayoutsrulepreloadtest.php
 *
 *  RP-01 - preloadRelations() reads the targets and conditions of all rules in two queries (rule_id IN (...)), and
 *          targets() / conditions() then answer each rule's own rows without a query, an empty list for a rule
 *          without any
 *  RP-02 - a rule object that was not preloaded reads its targets and conditions on every call, as before (the
 *          editor and the admin see their own changes)
 *  RP-03 - a failed query preloads nothing: the rules read their own as before
 *  RP-04 - a resolver cache miss over 24 rules costs three queries (the rules, their targets, their conditions)
 *          instead of one per rule for its targets and two for its conditions, with the same answer; the cache hit
 *          that follows costs none
 */

$failures = 0;
function rpCheck( $ok, $message )
{
    global $failures;
    echo ( $ok ? 'PASS' : 'FAIL' ), ": $message\n";
    if ( !$ok )
        $failures++;
}

class eZPersistentObject
{
    /** table name => list of rows */
    public static $tables = array();
    /** every fetchObjectList() call: table and conditions */
    public static $queries = array();
    /** when true, every query fails (returns null) */
    public static $fail = false;

    public $values;
    public function __construct( $row = array() ) { $this->values = $row; }
    public function attribute( $name ) { return isset( $this->values[$name] ) ? $this->values[$name] : null; }

    public static function fetchObjectList( $def, $fieldFilters = null, $conds = null, $sorts = null, $limit = null, $asObject = true )
    {
        self::$queries[] = array( 'table' => $def['name'], 'conds' => $conds );
        if ( self::$fail )
            return null;
        $rows = array();
        foreach ( isset( self::$tables[$def['name']] ) ? self::$tables[$def['name']] : array() as $row )
        {
            $match = true;
            foreach ( (array)$conds as $field => $value )
            {
                // array( array( 1, 2 ) ) is IN ( 1, 2 ), as in the kernel
                if ( is_array( $value ) && isset( $value[0] ) && is_array( $value[0] ) )
                    $match = $match && in_array( (int)$row[$field], array_map( 'intval', $value[0] ), true );
                else
                    $match = $match && (string)$row[$field] === (string)$value;
            }
            if ( $match )
                $rows[] = $row;
        }
        if ( isset( $sorts['id'] ) )
            usort( $rows, function( $a, $b ) { return $a['id'] <=> $b['id']; } );
        if ( isset( $sorts['priority'] ) )
            usort( $rows, function( $a, $b ) { return [ $b['priority'], $b['id'] ] <=> [ $a['priority'], $a['id'] ]; } );
        if ( !$asObject )
            return $rows;
        $class = $def['class_name'];
        return array_map( function( $row ) use ( $class ) { return new $class( $row ); }, $rows );
    }

    public static function fetchObject( $def, $fieldFilters = null, $conds = null, $asObject = true )
    {
        $list = self::fetchObjectList( $def, $fieldFilters, $conds, null, null, $asObject );
        return $list ? $list[0] : null;
    }
}

// stand-ins for what the resolver needs besides the rules (as in explayoutsresolvertest.php)
class eZINI
{
    public static $values = array();
    public static function instance( $name = 'site.ini' ) { return new self(); }
    public static function exists( $name ) { return false; }
    public function variable( $group, $name ) { return isset( self::$values[$group][$name] ) ? self::$values[$group][$name] : false; }
    public function hasVariable( $group, $name ) { return isset( self::$values[$group][$name] ); }
}
class eZSiteAccess
{
    public static function current() { return array( 'name' => 'site' ); }
}
class eZURLAliasML
{
    public static function translate( &$uri ) { return false; }
}
class ezpRequestRuleKernel
{
    public static function keepOutOfSharedCaches() {}
}
class eZSys
{
    public static function requestURI() { return ''; }
}
class eZDebug
{
    public static function writeDebug( $message, $label = '' ) {}
    public static function writeWarning( $message, $label = '' ) {}
}
class eZDB
{
    public static function instance() { return new self(); }
    public function isConnected() { return true; }
    public function errorNumber() { return 0; }
}
class eZFile
{
    public static function create( $file, $dir, $data, $atomic = false )
    {
        if ( !is_dir( $dir ) )
            mkdir( $dir, 0777, true );
        file_put_contents( $dir . '/' . $file, $data );
    }
}
// explayouts 1.5.0: the resolver draws nothing while the database upgrade is pending; this test has an upgraded one.
class expLayoutsSchemaUpgrade
{
    public static function isPending() { return false; }
}
class expLayoutsLayoutType
{
    const GROUP_SITE = 'site';
    public static function getGroup( $type ) { return 'site'; }
    public static function isAdminType( $type ) { return false; }
}
class expLayoutsLayout
{
    public $id;
    public function __construct( $id ) { $this->id = $id; }
    public static function fetch( $id ) { return $id > 0 ? new self( (int)$id ) : false; }
    public static function fetchByIdentifier( $identifier, $status ) { return false; }
    public function attribute( $name )
    {
        if ( $name === 'status' ) return 2;
        if ( $name === 'layout_type' ) return 'layout_1';
        if ( $name === 'identifier' ) return 'layout' . $this->id;
        return $this->id;
    }
}

$base = dirname( __DIR__ ) . '/classes/';
require_once $base . 'explayoutsrule.php';
require_once $base . 'explayoutsruletarget.php';
require_once $base . 'explayoutsrulecondition.php';
require_once $base . 'explayoutsresolver.php';

$countQueries = function( $table = null )
{
    $n = 0;
    foreach ( eZPersistentObject::$queries as $q )
    {
        if ( $table === null || $q['table'] === $table )
            $n++;
    }
    return $n;
};
$values = function( $items, $field ) { return array_map( function( $i ) use ( $field ) { return $i->attribute( $field ); }, $items ); };

$sandbox = ( getenv( 'EXPLAYOUTS_TEST_TMP' ) ?: sys_get_temp_dir() ) . '/explayouts_rule_preload_' . bin2hex( random_bytes( 4 ) );
mkdir( $sandbox, 0777, true );
eZINI::$values = array( 'FileSettings' => array( 'VarDir' => $sandbox ), 'ResolverSettings' => array( 'CacheTTL' => 3600 ) );

try
{
    eZPersistentObject::$tables = array(
        'explayouts_rule' => array(
            array( 'id' => 1, 'layout_id' => 10, 'priority' => 10, 'enabled' => 1 ),
            array( 'id' => 2, 'layout_id' => 20, 'priority' => 20, 'enabled' => 1 ),
            array( 'id' => 3, 'layout_id' => 30, 'priority' => 30, 'enabled' => 1 ),
        ),
        'explayouts_rule_target' => array(
            array( 'id' => 5, 'rule_id' => 2, 'target_type' => 'path', 'target_value' => 'b' ),
            array( 'id' => 1, 'rule_id' => 1, 'target_type' => 'path', 'target_value' => 'a' ),
            array( 'id' => 2, 'rule_id' => 1, 'target_type' => 'path_prefix', 'target_value' => 'a/' ),
        ),
        'explayouts_rule_condition' => array(
            array( 'id' => 1, 'rule_id' => 2, 'condition_type' => 'siteaccess', 'condition_value' => '["site"]' ),
        ),
    );

    // RP-01
    $rules = expLayoutsRule::fetchEnabled();
    eZPersistentObject::$queries = array();
    rpCheck( expLayoutsRule::preloadRelations( $rules ) === true, 'RP-01 preloadRelations() reports the preload' );
    rpCheck( $countQueries() === 2, 'RP-01 two queries for the targets and conditions of three rules (' . $countQueries() . ')' );
    $in = eZPersistentObject::$queries[0]['conds']['rule_id'];
    rpCheck( is_array( $in ) && is_array( $in[0] ) && array_values( array_map( 'intval', $in[0] ) ) == array( 3, 2, 1 ),
             'RP-01 the query names the rules with rule_id IN (...)' );
    eZPersistentObject::$queries = array();
    $byId = array();
    foreach ( $rules as $rule )
        $byId[(int)$rule->attribute( 'id' )] = $rule;
    rpCheck( $values( $byId[1]->targets(), 'id' ) == array( 1, 2 ) && $values( $byId[2]->targets(), 'id' ) == array( 5 ),
             'RP-01 each rule gets its own targets' );
    rpCheck( $byId[3]->targets() === array() && $byId[1]->conditions() === array(), 'RP-01 a rule without any gets an empty list' );
    rpCheck( $values( $byId[2]->conditions(), 'condition_type' ) == array( 'siteaccess' ), 'RP-01 each rule gets its own conditions' );
    $byId[2]->conditions();
    rpCheck( $countQueries() === 0, 'RP-01 targets() and conditions() then answer without a query' );

    // RP-02
    $rule = expLayoutsRule::fetch( 1 );
    eZPersistentObject::$queries = array();
    $rule->targets();
    $rule->targets();
    $rule->conditions();
    rpCheck( $countQueries() === 3, 'RP-02 a rule that was not preloaded reads its targets and conditions on every call' );
    eZPersistentObject::$tables['explayouts_rule_target'][] = array( 'id' => 9, 'rule_id' => 1, 'target_type' => 'path', 'target_value' => 'c' );
    rpCheck( count( $rule->targets() ) === 3, 'RP-02 and sees a target added since' );
    array_pop( eZPersistentObject::$tables['explayouts_rule_target'] );

    // RP-03
    $rules = expLayoutsRule::fetchEnabled();
    eZPersistentObject::$fail = true;
    $preloaded = expLayoutsRule::preloadRelations( $rules );
    eZPersistentObject::$fail = false;
    eZPersistentObject::$queries = array();
    $first = $rules[count( $rules ) - 1];
    rpCheck( $preloaded === false && $values( $first->targets(), 'id' ) == array( 1, 2 ) && $countQueries() === 1,
             'RP-03 a failed query preloads nothing; the rule reads its own targets' );
    rpCheck( expLayoutsRule::preloadRelations( array() ) === false, 'RP-03 no rules, no query' );

    // RP-04
    $ruleRows = $targetRows = $conditionRows = array();
    for ( $i = 1; $i <= 24; $i++ )
    {
        $ruleRows[] = array( 'id' => $i, 'layout_id' => 100 + $i, 'priority' => $i, 'enabled' => 1 );
        $targetRows[] = array( 'id' => $i, 'rule_id' => $i, 'target_type' => 'path', 'target_value' => 'page' . $i );
        $conditionRows[] = array( 'id' => $i, 'rule_id' => $i, 'condition_type' => 'siteaccess', 'condition_value' => '["site"]' );
    }
    eZPersistentObject::$tables = array(
        'explayouts_rule' => $ruleRows,
        'explayouts_rule_target' => $targetRows,
        'explayouts_rule_condition' => $conditionRows,
    );
    expLayoutsResolver::clearCache();
    eZPersistentObject::$queries = array();
    $layout = expLayoutsResolver::resolve( 'page3' );
    rpCheck( $layout && $layout->id === 103, 'RP-04 the resolver still finds the rule naming the page' );
    rpCheck( $countQueries() === 3, 'RP-04 a cache miss over 24 rules costs three queries (' . $countQueries() . ')' );
    eZPersistentObject::$queries = array();
    rpCheck( expLayoutsResolver::resolve( 'no-such-page' ) === false && $countQueries() === 3,
             'RP-04 a page no rule names: three queries as well (' . $countQueries() . ')' );
    expLayoutsResolver::forgetEarlierRequests();
    eZPersistentObject::$queries = array();
    $again = expLayoutsResolver::resolve( 'page3' );
    rpCheck( $again && $again->id === 103 && $countQueries( 'explayouts_rule_target' ) === 0 && $countQueries( 'explayouts_rule_condition' ) === 0,
             'RP-04 the cache hit that follows reads no target or condition' );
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
