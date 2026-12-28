<?php
/**
 * Lets every server show a changed layout within seconds, whichever server or application changed it.
 *
 * A publish clears the layout caches of the server it runs on. Another server with a var directory of its own, or an
 * Exponential Platform that writes the layouts in the shared database, cannot reach the caches here. The change is
 * therefore noted in the database, in the kernel's table ezpending_actions, in the transaction of the change:
 *
 *   explayouts_change  the pages may look different: every server clears what a publish clears, once per batch of rows
 *   explayouts_once    a layout was published outside of Exponential: one server runs the publish hooks for it
 *                      (waiting rules, change events, GraphQL event); param is JSON, {"identifier": "..."}
 *
 * Every server looks for new rows at the start of a request, at most once per [ServerSyncSettings] CheckInterval; in
 * between a request costs one look at the time of a file. Nothing here compares the clocks of two servers and nothing
 * relies on the order in which rows become visible: a server knows the row IDs it has handled. A failure never stops
 * the page and is written to error.log once, not once per request.
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
class expLayoutsServerSync
{
    const CHANGE = 'explayouts_change';
    const ONCE = 'explayouts_once';
    const ONCE_CLAIMED = 'explayouts_once_claimed';

    /** The row of ezsite_data which says that somebody reads the rows; nothing is written before. */
    const READER = 'explayouts_server_sync';

    /** The row of ezsite_data with the settings another application needs that writes layouts, see shareSettings(). */
    const SHARED_SETTINGS = 'explayouts_shared_settings';

    /** Seconds until the next try after a failure. The first one may be over at once, a lock for example. */
    const RETRY_FIRST = 10;
    const RETRY = 300;
    /** A job another server has claimed is taken over when it is still there after so many seconds (own clock) */
    const CLAIM_TIMEOUT = 300;
    const CLAIM_ATTEMPTS = 3;

    /** The oldest rows are removed when there are more. A server which missed one finds a newer one and clears too. */
    const MAX_ROWS = 200;

    /** @var bool|null */
    private static $hasReader = null;
    /** @var bool the change event of a job is sent here, but the servers have a row for that change already */
    private static $running = false;

    /**
     * Whether a change has to be noted: the setting is on and a server reads the rows.
     */
    static function isActive(): bool
    {
        if ( self::$running || !class_exists( 'eZPendingActions' ) || !self::isEnabled() )
            return false;
        if ( self::$hasReader !== true )
            self::$hasReader = eZSiteData::fetchByName( self::READER ) instanceof eZSiteData;
        return self::$hasReader;
    }

    /**
     * Notes that published pages may look different, in the transaction of the change.
     */
    static function noteChange(): void
    {
        $row = new eZPendingActions( array( 'action' => self::CHANGE, 'created' => time(), 'param' => '' ) );
        $row->store();
    }

    /**
     * Listener of request/input: looks for changes made elsewhere when it is time to.
     */
    static function check(): void
    {
        try
        {
            if ( !self::isEnabled() || !class_exists( 'eZPendingActions' ) )
                return;
            $file = self::stateFile();
            if ( $file === null || !self::isDue( $file ) )
                return;
            self::checkNow( $file );
        }
        catch ( \Throwable $e )
        {
            eZDebug::writeError( get_class( $e ) . ': ' . $e->getMessage(), __METHOD__ );
        }
    }

    /** For tests and persistent processes: forgets what this process knows. */
    static function reset(): void
    {
        self::$hasReader = null;
        self::$running = false;
    }

    private static function isEnabled(): bool
    {
        return self::setting( 'CheckForChanges', 'enabled' ) === 'enabled';
    }

    private static function setting( string $name, string $default ): string
    {
        $ini = eZINI::instance( 'explayouts.ini' );
        return $ini->hasVariable( 'ServerSyncSettings', $name ) ? trim( (string)$ini->variable( 'ServerSyncSettings', $name ) ) : $default;
    }

    private static function interval(): int
    {
        return min( 60, max( 1, (int)self::setting( 'CheckInterval', '2' ) ) );
    }

    /**
     * The file this server keeps its state in. The var directory may be shared by several servers, and only the owner
     * of a file can set its time: the name has the server, the installation and the system user in it.
     */
    private static function stateFile(): ?string
    {
        $server = self::setting( 'ServerName', '' );
        if ( $server === '' )
            $server = (string)gethostname();
        $user = function_exists( 'posix_geteuid' ) ? posix_geteuid() : get_current_user();
        $varDir = eZINI::instance( 'site.ini' )->variable( 'FileSettings', 'VarDir' );
        $name = substr( preg_replace( '/[^A-Za-z0-9.-]+/', '-', $server ), 0, 60 )
              . '-' . substr( md5( $server . '|' . getcwd() . '|' . $varDir . '|' . $user ), 0, 10 ) . '.json';

        $dir = $varDir . '/explayouts/servers';
        if ( is_file( $dir . '/' . $name ) )
            return $dir . '/' . $name;
        if ( !is_dir( $dir ) )
            eZDir::mkdir( $dir, false, true );
        if ( is_dir( $dir ) && is_writable( $dir ) )
            return $dir . '/' . $name;

        // A var directory that cannot be written to must not lead to a query per request
        $dir = sys_get_temp_dir();
        return is_writable( $dir ) ? $dir . '/explayouts-' . $name : null;
    }

    /**
     * The time of the file is the time of the next check. One far ahead comes from a clock that was set back.
     */
    private static function isDue( string $file ): bool
    {
        clearstatcache( true, $file );
        $next = @filemtime( $file );
        $now = time();
        return $next === false || $next <= $now || $next > $now + 2 * self::RETRY;
    }

    private static function checkNow( string $file ): void
    {
        $handle = @fopen( $file, 'c+' );
        if ( !$handle )
            return;
        // One request looks, the others go on
        if ( !flock( $handle, LOCK_EX | LOCK_NB ) )
        {
            fclose( $handle );
            return;
        }
        try
        {
            if ( filesize( $file ) > 0 && !self::isDue( $file ) )
                return;
            // Also when the process dies on the way, the next request does not start over at once
            @touch( $file, time() + self::interval() );

            $state = json_decode( (string)stream_get_contents( $handle, 1048576 ), true );
            $state = is_array( $state ) ? $state : array();
            $before = $state;
            $wait = self::interval();
            try
            {
                $state = self::handle( $state );
                if ( isset( $state['failed'] ) && $state['failed'] > 1 )
                    self::log( 'works again.' );
                unset( $state['failed'] );
            }
            catch ( \Throwable $e )
            {
                $state['failed'] = isset( $state['failed'] ) ? min( 3, (int)$state['failed'] + 1 ) : 1;
                if ( $state['failed'] === 2 )
                    self::log( 'does not work: ' . $e->getMessage() . ' Pages are served as before; changes of layouts made on other servers'
                             . ' show when the caches expire. Next try every ' . self::RETRY . ' seconds, reported once.' );
                $wait = $state['failed'] === 1 ? self::RETRY_FIRST : self::RETRY;
            }

            if ( $state !== $before )
            {
                $json = (string)json_encode( $state );
                rewind( $handle );
                // Without space on the disk the file stays empty: that is a server which knows nothing, looked at rarely
                if ( !@ftruncate( $handle, 0 ) || @fwrite( $handle, $json ) !== strlen( $json ) || !@fflush( $handle ) )
                {
                    @ftruncate( $handle, 0 );
                    self::log( "cannot save its state in $file, is the disk full? Next try in " . self::RETRY . ' seconds.' );
                    $wait = self::RETRY;
                }
            }
            @touch( $file, time() + $wait );
        }
        finally
        {
            flock( $handle, LOCK_UN );
            fclose( $handle );
        }
    }

    /**
     * @param array $state seen: row IDs handled; claims: row ID => array( claim, time first seen ); registered: time
     * @return array the new state
     */
    private static function handle( array $state ): array
    {
        $rows = self::fetchRows();
        $changes = array();
        $jobs = array();
        foreach ( $rows as $row )
        {
            if ( $row['action'] === self::CHANGE )
                $changes[] = (int)$row['id'];
            else
                $jobs[] = $row;
        }
        sort( $changes );

        // A server that is new here (or lost its state) cannot know which rows its caches are older than
        $seen = isset( $state['seen'] ) ? $state['seen'] : array();
        if ( array_diff( $changes, $seen ) )
            self::clearCaches();
        $state['seen'] = $changes;

        $state['claims'] = self::runJobs( $jobs, isset( $state['claims'] ) ? $state['claims'] : array() );

        if ( count( $changes ) > self::MAX_ROWS )
        {
            $last = $changes[count( $changes ) - 1 - (int)( self::MAX_ROWS / 2 )];
            eZPersistentObject::removeObject( eZPendingActions::definition(), array( 'action' => self::CHANGE, 'id' => array( '<=', $last ) ) );
        }

        // Last, when everything it needs has worked. Looked at again every minute: the database may have been replaced
        // by an older one.
        $registered = isset( $state['registered'] ) ? (int)$state['registered'] : 0;
        if ( $registered <= time() - 60 || $registered > time() )
        {
            if ( !eZSiteData::fetchByName( self::READER ) instanceof eZSiteData )
            {
                try
                {
                    eZSiteData::create( self::READER, '1' )->store();
                }
                catch ( \Throwable $e )
                {
                    // another server was faster, or the table cannot be written: looked at next
                }
                if ( !eZSiteData::fetchByName( self::READER ) instanceof eZSiteData )
                    throw new RuntimeException( 'the table ezsite_data cannot be written.' );
            }
            self::shareSettings();
            $state['registered'] = time();
        }
        return $state;
    }

    /**
     * Tells an Exponential Platform on the same database what it cannot read from the INI files: how many old versions
     * of a layout are kept, and whether the copy of the display settings is still written. JSON,
     * {"keep_versions": 10, "older_servers": true}. The row is written only when it says something else.
     */
    static function shareSettings(): void
    {
        $value = json_encode( array( 'keep_versions' => expLayoutsHistory::keepVersions(), 'older_servers' => expLayoutsExtraFields::writesCopies() ) );
        $row = eZSiteData::fetchByName( self::SHARED_SETTINGS );
        if ( $row instanceof eZSiteData && (string)$row->attribute( 'value' ) === $value )
            return;
        try
        {
            eZSiteData::create( self::SHARED_SETTINGS, $value )->store();
        }
        catch ( \Throwable $e )
        {
            // another server was faster: looked at again in a minute
        }
    }

    private static function fetchRows(): array
    {
        $db = eZDB::instance();
        if ( !$db || !$db->isConnected() )
            throw new RuntimeException( 'there is no connection to the database.' );
        $rows = eZPersistentObject::fetchObjectList( eZPendingActions::definition(), array( 'id', 'action', 'created' ),
            array( 'action' => array( array( self::CHANGE, self::ONCE, self::ONCE_CLAIMED ) ) ), array( 'id' => 'asc' ), null, false );
        if ( !is_array( $rows ) || ( !$rows && (int)$db->errorNumber() !== 0 ) )
            throw new RuntimeException( 'the table ezpending_actions cannot be read.' );
        return $rows;
    }

    /**
     * What a publish in Exponential clears (expLayoutsCoreLayoutService): the resolved layouts and the layouts kept in
     * a cache block of a pagelayout. The content view cache stays, as it does there.
     */
    private static function clearCaches(): void
    {
        expLayoutsResolver::clearCache();
        eZContentObject::expireTemplateBlockCache();
    }

    private static function runJobs( array $jobs, array $claims ): array
    {
        $known = array();
        foreach ( $jobs as $row )
        {
            $id = (int)$row['id'];
            if ( $row['action'] === self::ONCE_CLAIMED )
            {
                $claim = (int)$row['created'];
                $since = isset( $claims[$id] ) && (int)$claims[$id][0] === $claim ? (int)$claims[$id][1] : time();
                if ( $since > time() - self::CLAIM_TIMEOUT && $since <= time() )
                {
                    $known[$id] = array( $claim, $since );
                    continue;
                }
            }
            self::runJob( $id, (string)$row['action'], (int)$row['created'] );
        }
        return $known;
    }

    private static function runJob( int $id, string $action, int $created ): void
    {
        $definition = eZPendingActions::definition();
        $row = eZPersistentObject::fetchObject( $definition, null, array( 'id' => $id ), false );
        if ( !$row )
            return;
        $job = json_decode( (string)$row['param'], true );
        $job = is_array( $job ) ? $job : array();
        $job['attempt'] = isset( $job['attempt'] ) ? (int)$job['attempt'] + 1 : 1;

        // The database lets only one of several servers change the row from the state all of them have read. "created"
        // holds a random number then, which says whose claim it is.
        $claim = random_int( 1, 2147483647 );
        eZPersistentObject::updateObjectList( array(
            'definition' => $definition,
            'update_fields' => array( 'action' => self::ONCE_CLAIMED, 'created' => $claim, 'param' => json_encode( $job ) ),
            'conditions' => array( 'id' => $id, 'action' => $action, 'created' => $created ) ) );
        $row = eZPersistentObject::fetchObject( $definition, null, array( 'id' => $id ), false );
        if ( !$row )
            return;
        if ( (int)$row['created'] !== $claim )
        {
            if ( $row['action'] === $action && (int)$row['created'] === $created )
                throw new RuntimeException( 'the table ezpending_actions cannot be written.' );
            return;
        }

        $identifier = isset( $job['identifier'] ) ? (string)$job['identifier'] : '';
        if ( $job['attempt'] > self::CLAIM_ATTEMPTS )
            self::log( "gives up the publish hooks of the layout '$identifier' after " . self::CLAIM_ATTEMPTS . ' attempts which did not end.' );
        else
            self::published( $identifier );
        eZPersistentObject::removeObject( $definition, array( 'id' => $id, 'created' => $claim ) );
    }

    /** What follows a publish in Exponential (expLayoutsCoreLayoutService::publish()). */
    private static function published( string $identifier ): void
    {
        $layout = $identifier !== '' ? expLayoutsLayout::fetchByIdentifier( $identifier, 2 ) : null;
        if ( !$layout instanceof expLayoutsLayout )
            return;
        $hadWaitingRules = (bool)expLayoutsRuleActivation::waitingRules( $identifier );
        self::$running = true;
        try
        {
            expLayoutsPublishHooks::published( $layout );
        }
        finally
        {
            self::$running = false;
        }
        // The servers may have cleared their caches before the rules were activated
        if ( $hadWaitingRules && self::isActive() )
            self::noteChange();
        if ( class_exists( 'expGraphQLLayoutsExtension' ) && method_exists( 'expGraphQLLayoutsExtension', 'layoutPublished' ) )
            expGraphQLLayoutsExtension::layoutPublished( $layout );
    }

    private static function log( string $message ): void
    {
        @eZLog::write( 'explayouts: the check for layout changes of other servers ' . $message, 'error.log' );
    }
}
