<?php
/**
 * expLayoutsServerSync without the kernel: the tables are arrays that all "servers" of this test share, a server is a
 * name ([ServerSyncSettings] ServerName) with a var directory.
 *
 * Run directly with:
 *   php tests/explayoutsserversynctest.php
 *
 *  SS-01 - a server that starts registers the reader; before that no change is noted
 *  SS-02 - a change is handled once by every server, on one shared var directory and on separate ones
 *  SS-03 - many changes clear the caches once; between two checks nothing is read
 *  SS-04 - a row that becomes visible late, with a lower ID, is handled; nothing depends on the time in the row
 *  SS-05 - the publish hooks of a job run on one server only, also when two servers read the row at the same time
 *  SS-06 - a job whose server died is taken over, and given up after some attempts
 *  SS-07 - a failure is logged once, does not reach the page and is not tried with every request
 *  SS-08 - old rows are removed, and a server that missed them clears its caches
 *  SS-09 - rows of others in the table are neither read nor changed
 *  SS-10 - switched off nothing is read or written
 *  SS-11 - the reader is registered again when the database was replaced by an older one, also by two servers at once
 *  SS-12 - the settings another application needs are in the database, and written again only when they changed
 */

$failures = 0;
function ssCheck( $ok, $message )
{
    global $failures;
    echo ( $ok ? 'PASS' : 'FAIL' ), ": $message\n";
    if ( !$ok )
        $failures++;
}

class eZPersistentObject
{
    public static $rows = array();
    public static $nextId = 1;
    public static $queries = 0;
    public static $fail = '';
    public static $readOnly = false;
    /** @var callable|null called before an update */
    public static $beforeUpdate = null;
    public $values;
    public function __construct( $row = array() ) { $this->values = $row; }
    public function store()
    {
        self::$queries++;
        if ( self::$readOnly )
            return;
        $this->values['id'] = self::$nextId++;
        self::$rows[$this->values['id']] = $this->values;
    }
    private static function matches( array $row, array $conds )
    {
        foreach ( $conds as $field => $value )
        {
            if ( is_array( $value ) && $value[0] === '<=' ? $row[$field] > $value[1]
                 : !in_array( (string)$row[$field], array_map( 'strval', is_array( $value ) ? $value[0] : array( $value ) ), true ) )
                return false;
        }
        return true;
    }
    public static function fetchObjectList( $def, $fields = null, $conds = null, $sorts = null, $limit = null, $asObject = true )
    {
        self::$queries++;
        if ( self::$fail )
            throw new RuntimeException( self::$fail );
        ksort( self::$rows );
        return array_values( array_filter( self::$rows, function( $row ) use ( $conds ) { return self::matches( $row, $conds ); } ) );
    }
    public static function fetchObject( $def, $fields = null, $conds = null, $asObject = true )
    {
        $rows = self::fetchObjectList( $def, null, $conds );
        return $rows ? $rows[0] : null;
    }
    public static function updateObjectList( $p )
    {
        self::$queries++;
        if ( self::$beforeUpdate )
        {
            $call = self::$beforeUpdate;
            self::$beforeUpdate = null;
            $call();
        }
        if ( self::$readOnly )
            return;
        foreach ( self::$rows as $id => $row )
            if ( self::matches( $row, $p['conditions'] ) )
                self::$rows[$id] = $p['update_fields'] + $row;
    }
    public static function removeObject( $def, $conds = null )
    {
        self::$queries++;
        foreach ( self::$rows as $id => $row )
            if ( self::matches( $row, $conds ) )
                unset( self::$rows[$id] );
    }
}
class eZPendingActions extends eZPersistentObject
{
    public static function definition() { return array( 'name' => 'ezpending_actions' ); }
}
class eZSiteData
{
    /** @var bool another server stores the row between the look and the insert */
    public static $race = false;
    public static $data = array();
    private $row;
    public static function fetchByName( $name ) { eZPersistentObject::$queries++; return isset( self::$data[$name] ) ? self::create( $name, self::$data[$name] ) : null; }
    public function attribute( $name ) { return $this->row[$name === 'value' ? 1 : 0]; }
    public static function create( $name, $value ) { $o = new self(); $o->row = array( $name, $value ); return $o; }
    public static $stored = array();
    public function store()
    {
        self::$stored[] = $this->row[0];
        if ( self::$race )
        {
            self::$race = false;
            self::$data[$this->row[0]] = $this->row[1];
            throw new RuntimeException( 'Duplicate entry' );
        }
        if ( !eZPersistentObject::$readOnly ) self::$data[$this->row[0]] = $this->row[1];
    }
}
class eZDB
{
    public static function instance() { return new self(); }
    public function isConnected() { return true; }
    public function errorNumber() { return 0; }
}
class eZINI
{
    public static $values = array();
    public static function instance( $file = '' ) { return new self(); }
    public function hasVariable( $block, $name ) { return isset( self::$values[$name] ); }
    public function variable( $block, $name ) { return self::$values[$name]; }
}
class eZDir { public static function mkdir( $dir, $perm = false, $parents = false ) { return @mkdir( $dir, 0777, $parents ); } }
class eZLog { public static $lines = array(); public static function write( $m, $f = '' ) { self::$lines[] = $m; } }
class eZDebug { public static function writeError( $m, $l = '' ) { eZLog::$lines[] = 'debug: ' . $m; } }
class eZContentObject { public static $cleared = 0; public static function expireTemplateBlockCache() { self::$cleared++; } }
class expLayoutsHistory { public static $keep = 10; public static function keepVersions(): int { return self::$keep; } }
class expLayoutsExtraFields { public static $copies = true; public static function writesCopies(): bool { return self::$copies; } }
class expLayoutsResolver { public static $cleared = 0; public static function clearCache() { self::$cleared++; } }
class expLayoutsLayout
{
    public $identifier;
    public static function fetchByIdentifier( $identifier, $status = 2 )
    {
        if ( $identifier === 'gone' )
            return null;
        $o = new self();
        $o->identifier = $identifier;
        return $o;
    }
}
class expLayoutsRuleActivation
{
    public static $waiting = array();
    public static function waitingRules( $identifier ) { return self::$waiting; }
}
class expLayoutsPublishHooks
{
    public static $published = array();
    public static $noted = array();
    public static function published( $layout )
    {
        self::$published[] = $layout->identifier;
        self::$noted[] = expLayoutsServerSync::isActive();
    }
}

require_once dirname( __DIR__ ) . '/classes/explayoutsserversync.php';

$sandbox = ( getenv( 'EXPLAYOUTS_TEST_TMP' ) ?: sys_get_temp_dir() ) . '/explayouts_sync_' . bin2hex( random_bytes( 4 ) );
mkdir( $sandbox );

/** A request on a server, $due: the time for the next check has come. Returns how often the caches were cleared. */
$request = function( $server, $var = 'shared', $due = true ) use ( $sandbox )
{
    expLayoutsServerSync::reset();
    eZINI::$values['ServerName'] = $server;
    eZINI::$values['VarDir'] = "$sandbox/$var";
    if ( $due )
        foreach ( glob( "$sandbox/$var/explayouts/servers/$server-*" ) as $file )
            touch( $file, time() - 1 );
    $before = expLayoutsResolver::$cleared;
    expLayoutsServerSync::check();
    clearstatcache();
    return expLayoutsResolver::$cleared - $before;
};
$change = function( $created = 0 )
{
    ( new eZPendingActions( array( 'action' => 'explayouts_change', 'created' => $created, 'param' => '' ) ) )->store();
};
$job = function( $identifier )
{
    ( new eZPendingActions( array( 'action' => 'explayouts_once', 'created' => 5, 'param' => json_encode( array( 'identifier' => $identifier ) ) ) ) )->store();
};
$actions = function() { return array_values( array_column( eZPersistentObject::$rows, 'action' ) ); };
$state = function( $server, $var = 'shared' ) use ( $sandbox ) { return glob( "$sandbox/$var/explayouts/servers/$server-*" )[0]; };

// SS-01
ssCheck( !expLayoutsServerSync::isActive(), 'SS-01 nothing is noted before a server reads it' );
ssCheck( $request( 'one' ) === 0 && isset( eZSiteData::$data['explayouts_server_sync'] ), 'SS-01 the first check registers the reader and clears nothing' );
expLayoutsServerSync::reset();
ssCheck( expLayoutsServerSync::isActive(), 'SS-01 changes are noted from then on' );

// SS-02
$request( 'two' );
$request( 'far', 'own' );
expLayoutsServerSync::noteChange();
ssCheck( $request( 'one' ) === 1 && $request( 'two' ) === 1 && $request( 'far', 'own' ) === 1, 'SS-02 each server clears its caches, also two on one var directory' );
ssCheck( $request( 'one' ) === 0 && $request( 'two' ) === 0 && $request( 'far', 'own' ) === 0, 'SS-02 and only once' );
ssCheck( eZContentObject::$cleared === expLayoutsResolver::$cleared, 'SS-02 cache blocks expire with the resolved layouts' );

// SS-03
for ( $i = 0; $i < 50; $i++ )
    $change();
ssCheck( $request( 'one' ) === 1, 'SS-03 fifty changes clear the caches once' );
$change();
$queries = eZPersistentObject::$queries;
$cleared = 0;
for ( $i = 0; $i < 20; $i++ )
    $cleared += $request( 'one', 'shared', false );
ssCheck( $cleared === 0 && eZPersistentObject::$queries === $queries, 'SS-03 between two checks a request reads nothing from the database' );
ssCheck( $request( 'one' ) === 1, 'SS-03 the change is seen at the next check' );

// SS-04
$late = eZPersistentObject::$nextId++;
$change( 99999999999 );
$request( 'one' );
eZPersistentObject::$rows[$late] = array( 'id' => $late, 'action' => 'explayouts_change', 'created' => 1, 'param' => '' );
ssCheck( $request( 'one' ) === 1, 'SS-04 a row with a lower ID that is committed later is handled, whatever its time says' );
ssCheck( $request( 'one' ) === 0, 'SS-04 once' );

// SS-05
$job( 'aaa' );
$request( 'one' );
$request( 'two' );
ssCheck( expLayoutsPublishHooks::$published === array( 'aaa' ) && !in_array( 'explayouts_once', $actions(), true ), 'SS-05 one server runs the hooks, the job is gone' );
ssCheck( expLayoutsPublishHooks::$noted === array( false ), 'SS-05 the events of a job are not noted as another change' );
expLayoutsPublishHooks::$published = array();
$job( 'bbb' );
// both servers have read the row; the other one is faster
eZPersistentObject::$beforeUpdate = function() use ( $request ) { $request( 'two' ); };
$request( 'one' );
ssCheck( expLayoutsPublishHooks::$published === array( 'bbb' ), 'SS-05 of two servers at the same time one runs the hooks' );
$job( 'gone' );
$request( 'one' );
ssCheck( expLayoutsPublishHooks::$published === array( 'bbb' ) && !in_array( 'explayouts_once_claimed', $actions(), true ), 'SS-05 a layout that is gone by then ends the job' );
expLayoutsRuleActivation::$waiting = array( 1 );
$job( 'ccc' );
$request( 'one' );
expLayoutsRuleActivation::$waiting = array();
ssCheck( $request( 'two' ) === 1, 'SS-05 activated rules are a change for every server' );
$request( 'one' );

// SS-06
expLayoutsPublishHooks::$published = array();
$dead = eZPersistentObject::$nextId++;
eZPersistentObject::$rows[$dead] = array( 'id' => $dead, 'action' => 'explayouts_once_claimed', 'created' => 77, 'param' => '{"identifier":"ddd","attempt":1}' );
$request( 'one' );
ssCheck( expLayoutsPublishHooks::$published === array(), 'SS-06 a claimed job is left to its server' );
$older = function( $file ) use ( $dead )
{
    $data = json_decode( file_get_contents( $file ), true );
    $data['claims'][$dead][1] -= 301;
    file_put_contents( $file, json_encode( $data ) );
};
$older( $state( 'one' ) );
$request( 'one' );
ssCheck( expLayoutsPublishHooks::$published === array( 'ddd' ) && !isset( eZPersistentObject::$rows[$dead] ), 'SS-06 after five minutes on the own clock it is taken over' );
eZPersistentObject::$rows[$dead] = array( 'id' => $dead, 'action' => 'explayouts_once_claimed', 'created' => 78, 'param' => '{"identifier":"ddd","attempt":3}' );
$request( 'one' );
$older( $state( 'one' ) );
eZLog::$lines = array();
$request( 'one' );
ssCheck( count( expLayoutsPublishHooks::$published ) === 1 && !isset( eZPersistentObject::$rows[$dead] ) && count( eZLog::$lines ) === 1, 'SS-06 a job that never ends is given up with a line in the log' );

// SS-07
eZLog::$lines = array();
eZPersistentObject::$fail = 'no such table';
$request( 'one' );
ssCheck( eZLog::$lines === array() && filemtime( $state( 'one' ) ) > time() + 5, 'SS-07 the first failure is tried again soon, without a line in the log' );
$request( 'one' );
$queries = eZPersistentObject::$queries;
for ( $i = 0; $i < 20; $i++ )
    $request( 'one', 'shared', false );
ssCheck( eZPersistentObject::$queries === $queries, 'SS-07 a failure is not tried again with every request' );
ssCheck( filemtime( $state( 'one' ) ) > time() + 200, 'SS-07 the next try is minutes away' );
$request( 'one' );
$request( 'one' );
ssCheck( count( eZLog::$lines ) === 1 && strpos( eZLog::$lines[0], 'no such table' ) !== false, 'SS-07 the failure is logged once' );
eZPersistentObject::$fail = '';
$change();
ssCheck( $request( 'one' ) === 1 && count( eZLog::$lines ) === 2, 'SS-07 when it works again, the changes in between are handled' );
eZLog::$lines = array();
$job( 'eee' );
eZPersistentObject::$readOnly = true;
$request( 'one' );
$request( 'one' );
$request( 'one' );
ssCheck( count( eZLog::$lines ) === 1 && !in_array( 'eee', expLayoutsPublishHooks::$published, true ), 'SS-07 a database that cannot be written: one line, no hooks' );
eZPersistentObject::$readOnly = false;
$request( 'one' );
ssCheck( in_array( 'eee', expLayoutsPublishHooks::$published, true ), 'SS-07 the job waits until it can' );
// SS-08
$request( 'one' );
$request( 'two' );
for ( $i = 0; $i < 250; $i++ )
    $change();
$request( 'one' );
ssCheck( count( array_keys( $actions(), 'explayouts_change' ) ) === 100, 'SS-08 the oldest rows are removed' );
ssCheck( $request( 'two' ) === 1 && $request( 'one' ) === 0, 'SS-08 a server which missed the removed ones clears its caches' );

// SS-09
eZPersistentObject::$rows[9000] = array( 'id' => 9000, 'action' => 'index_object', 'created' => 1, 'param' => '12' );
eZPersistentObject::$nextId = 9001;
for ( $i = 0; $i < 250; $i++ )
    $change();
$request( 'one' );
ssCheck( eZPersistentObject::$rows[9000]['param'] === '12', 'SS-09 the row of another part of the system stays as it is' );

// SS-11
$request( 'one' );
eZSiteData::$data = array();
$data = json_decode( file_get_contents( $state( 'one' ) ), true );
$data['registered'] -= 61;
file_put_contents( $state( 'one' ), json_encode( $data ) );
eZSiteData::$race = true;
eZLog::$lines = array();
$request( 'one' );
ssCheck( isset( eZSiteData::$data['explayouts_server_sync'] ) && !eZLog::$lines, 'SS-11 in an older database the reader is registered again' );

// SS-12
$minuteLater = function() use ( $state, $request )
{
    $data = json_decode( file_get_contents( $state( 'one' ) ), true );
    $data['registered'] -= 61;
    file_put_contents( $state( 'one' ), json_encode( $data ) );
    eZSiteData::$stored = array();
    $request( 'one' );
    return eZSiteData::$stored;
};
ssCheck( eZSiteData::$data['explayouts_shared_settings'] === '{"keep_versions":10,"older_servers":true}', 'SS-12 the settings are shared' );
ssCheck( $minuteLater() === array(), 'SS-12 the same settings are not written again' );
expLayoutsHistory::$keep = 3;
expLayoutsExtraFields::$copies = false;
ssCheck( $minuteLater() === array( 'explayouts_shared_settings' ), 'SS-12 changed settings are written' );
ssCheck( eZSiteData::$data['explayouts_shared_settings'] === '{"keep_versions":3,"older_servers":false}', 'SS-12 the changed settings are shared' );

// SS-10
eZINI::$values['CheckForChanges'] = 'disabled';
$queries = eZPersistentObject::$queries;
ssCheck( $request( 'one' ) === 0 && !expLayoutsServerSync::isActive() && eZPersistentObject::$queries === $queries, 'SS-10 switched off nothing is read' );

foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $sandbox, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST ) as $entry )
    $entry->isDir() && !$entry->isLink() ? rmdir( $entry->getPathname() ) : unlink( $entry->getPathname() );
rmdir( $sandbox );

echo $failures ? "$failures failed\n" : "all passed\n";
exit( $failures ? 1 : 0 );
