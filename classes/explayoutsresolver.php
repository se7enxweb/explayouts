<?php
class expLayoutsResolver
{
    /**
     * Cache entries this process has read or written, key => entry. Only a copy of the file entry: every request
     * checks it against the file once (see readCache()) before trusting it.
     */
    private static $resolvedCache = array();

    /** What the file of each remembered entry looked like (fileStamp()) when it was read or written, key => stamp */
    private static $resolvedStamps = array();

    /** Keys checked against their file in the current request, key => true */
    private static $resolvedChecked = array();

    /** The request $resolvedChecked and $adminMemo belong to ($_SERVER['REQUEST_TIME_FLOAT']), null before the first */
    private static $cacheRequest = null;

    /** What resolve() answered in this request, path => answer, for the debug bar's panel (pageResolution()) */
    private static $resolutions = array();

    /** Paths remembered at most: a list of nodes that each resolve their layout must not grow without end */
    const REMEMBERED_RESOLUTIONS = 100;

    /** The target types ruleMatches() knows; the rule forms and the importers store no others */
    const TARGET_TYPES = array( 'path', 'path_prefix', 'path_info_prefix', 'path_regex', 'node', 'subtree', 'route',
                                'module', 'module_view' );

    /**
     * The condition types conditionMatches() knows; content_type is the older name of class, ibexa_content_type the
     * name of the reference installation's rules (the media site data of expsite_data_media carries it)
     */
    const CONDITION_TYPES = array( 'siteaccess', 'class', 'content_type', 'ibexa_content_type', 'query_parameter',
                                   'route_parameter', 'time' );

    /**
     * Conditions whose answer is not given by the path and the siteaccess, the key of the resolver cache: the query
     * string and the clock (see isRequestDependent()). Once a rule that names the page has one of them:
     * - query_parameter: the answer is not cached, the rule is evaluated on every request (the same address answers
     *   with and without the parameter);
     * - time: the answer is cached until the next start or end of a time condition of those rules at the latest
     *   (nextConditionChange()), and a page cache (the HTTP page cache, Velocity's response cache) is told not to keep
     *   the page when that moment comes before its own lifetime ends (keepPageUntil()).
     */
    const REQUEST_CONDITION_TYPES = array( 'query_parameter', 'time' );

    /** Entries the resolver cache keeps at most ([ResolverSettings] CacheMaxEntries overrides it) */
    const CACHE_MAX_ENTRIES = 5000;

    /** Paths longer than this are resolved but not cached: no rule names such a path, every 404 robot sends one */
    const CACHE_MAX_PATH_LENGTH = 512;

    /** The request $resolutions belong to ($_SERVER['REQUEST_TIME_FLOAT']), null before the first one */
    private static $resolutionsRequest = null;

    private static $siteAccessOverride = null;

    /**
     * Forgets the resolutions of an earlier request. A persistent worker (Exponential Velocity with
     * ForkPerRequest=disabled) serves many requests with the same class statics, and the debug bar must not show
     * what another request resolved. The request is told apart by $_SERVER['REQUEST_TIME_FLOAT'], which the server
     * sets for each request; without it nothing is forgotten (one process per request).
     */
    static function forgetEarlierRequests()
    {
        $request = isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (string)$_SERVER['REQUEST_TIME_FLOAT'] : null;
        if ( $request === self::$resolutionsRequest )
            return;
        if ( self::$resolutionsRequest !== null )
            self::$resolutions = array();
        self::$resolutionsRequest = $request;
    }

    /**
     * What resolve() answered in this request for the page itself: for the path of the request, else for the URL
     * alias of the page's node (the pagelayouts resolve the layout of the node, whose alias the front page does not
     * have in its address). The answer is path, siteaccess, source (rule, cache, default or none), rule_id and
     * layout_id; null when neither was asked. A page also resolves the layouts of other nodes (menus, the summary
     * of a node's layout); those are not the page's. Read by expLayoutsDebugBarPanel, nothing else depends on it.
     *
     * @param int $nodeId the node the page shows, 0 for none
     * @return array|null
     */
    static function pageResolution( $nodeId = 0 )
    {
        self::forgetEarlierRequests();
        if ( !self::$resolutions )
            return null;
        $path = self::normalizedPath( false );
        if ( isset( self::$resolutions[$path] ) )
            return self::$resolutions[$path];
        if ( (int)$nodeId > 0 )
        {
            $node = eZContentObjectTreeNode::fetch( (int)$nodeId );
            if ( $node instanceof eZContentObjectTreeNode )
            {
                $path = self::normalizedPath( (string)$node->attribute( 'url_alias' ) );
                if ( isset( self::$resolutions[$path] ) )
                    return self::$resolutions[$path];
            }
        }
        return null;
    }

    private static function remember( $path, $siteAccessName, $source, $ruleId, $layoutId )
    {
        self::forgetEarlierRequests();
        // the request's own path always, whatever the page resolved before it
        if ( !isset( self::$resolutions[$path] ) && count( self::$resolutions ) >= self::REMEMBERED_RESOLUTIONS
             && $path !== self::normalizedPath( false ) )
            return;
        self::$resolutions[$path] = array( 'path' => $path, 'siteaccess' => $siteAccessName, 'source' => $source,
                                           'rule_id' => (int)$ruleId, 'layout_id' => (int)$layoutId );
    }

    /**
     * The path resolve() looks up: the request's URI for false, without the leading slash and index.php, "home" for
     * the front page.
     */
    private static function normalizedPath( $path )
    {
        if ( $path === false )
        {
            $uri = eZSys::requestURI();
            if ( ( $uri === '' || $uri === null ) && isset( $_SERVER['REQUEST_URI'] ) )
            {
                $uri = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
            }
            $path = $uri;
        }

        if ( $path === null )
            $path = '';

        $path = ltrim( $path, '/' );
        if ( stripos( $path, 'index.php/' ) === 0 )
            $path = substr( $path, 10 );
        if ( $path === '' )
            $path = 'home';
        return $path;
    }

    /**
     * Whether a layout may be drawn for a page of the site: a layout of the group site, never an admin or a mail
     * layout, whatever rule names it.
     *
     * @param expLayoutsLayout $layout
     * @return bool
     */
    static function isSiteLayout( $layout )
    {
        return expLayoutsLayoutType::getGroup( $layout->attribute( 'layout_type' ) ) === expLayoutsLayoutType::GROUP_SITE;
    }

    static function resolve( $path = false )
    {
        // A database that has not been upgraded yet cannot be read through the layout definition: no layout
        // rather than an SQL error on every page (nothing is cached for the answer).
        if ( expLayoutsSchemaUpgrade::isPending() )
            return false;

        $path = self::normalizedPath( $path );

        $siteAccessName = self::siteAccessName();

        $cached = self::readCache( $path, $siteAccessName );
        if ( $cached !== false )
        {
            // the answer changes at a start or end of a time condition: no page cache may keep the page past it
            if ( !empty( $cached['changes'] ) )
                self::keepPageUntil( (int)$cached['changes'] );
            if ( (int)$cached['layout_id'] > 0 )
            {
                $layout = expLayoutsLayout::fetch( $cached['layout_id'] );
                if ( $layout && (int)$layout->attribute( 'status' ) === 2 && self::isSiteLayout( $layout ) )
                {
                    eZDebug::writeDebug( "Cache hit for path '$path', layout=" . $layout->attribute( 'identifier' ), 'expLayoutsResolver' );
                    self::remember( $path, $siteAccessName, 'cache', isset( $cached['rule_id'] ) ? $cached['rule_id'] : 0, $layout->attribute( 'id' ) );
                    return $layout;
                }
            }
            else
            {
                eZDebug::writeDebug( "Cache hit for path '$path', no match", 'expLayoutsResolver' );
                self::remember( $path, $siteAccessName, 'cache', 0, 0 );
                return false;
            }
        }

        $rules = expLayoutsRule::fetchEnabled();
        self::preloadRuleRelations( $rules );
        // The cache is keyed by path and siteaccess. Once a rule with a condition on the query string has been looked
        // at, the answer depends on more than that, whether the rule matched or not (a request without ?preview would
        // otherwise fix the answer for the requests with it), and nothing is cached. A condition on the clock changes
        // its answer at known moments: the answer is cached until the first of them ($changes).
        $requestDependent = false;
        $changes = null;
        $now = time();
        foreach ( $rules as $rule )
        {
            // only a rule that names this page can make its answer depend on the request
            if ( self::isRequestDependent( $rule ) && self::targetsMatch( $rule, $path ) )
            {
                if ( self::isQueryDependent( $rule ) )
                    $requestDependent = true;
                $next = self::nextConditionChange( $rule, $now );
                if ( $next !== null && ( $changes === null || $next < $changes ) )
                    $changes = $next;
            }
            if ( self::ruleMatches( $rule, $path ) )
            {
                $layout = expLayoutsLayout::fetch( $rule->attribute( 'layout_id' ) );
                // Admin and mail layouts never reach the public site.
                if ( $layout && (int)$layout->attribute( 'status' ) === 2 && self::isSiteLayout( $layout ) )
                {
                    if ( $changes !== null )
                        self::keepPageUntil( $changes );
                    if ( !$requestDependent )
                        self::writeCache( $path, $siteAccessName, (int)$rule->attribute( 'id' ), (int)$layout->attribute( 'id' ), $changes );
                    eZDebug::writeDebug( 'Matched rule ' . $rule->attribute( 'id' ) . " for path '$path', layout=" . $layout->attribute( 'identifier' ), 'expLayoutsResolver' );
                    self::remember( $path, $siteAccessName, 'rule', $rule->attribute( 'id' ), $layout->attribute( 'id' ) );
                    return $layout;
                }
            }
        }
        eZDebug::writeDebug( "No rule matched for path '$path'", 'expLayoutsResolver' );
        if ( $changes !== null )
            self::keepPageUntil( $changes );

        $ini = eZINI::instance( 'explayouts.ini' );
        $default = $ini->variable( 'ResolverSettings', 'DefaultLayout' );
        if ( $default )
        {
            $layout = expLayoutsLayout::fetchByIdentifier( $default, 2 );
            if ( $layout && self::isSiteLayout( $layout ) )
            {
                if ( !$requestDependent )
                    self::writeCache( $path, $siteAccessName, 0, (int)$layout->attribute( 'id' ), $changes );
                self::remember( $path, $siteAccessName, 'default', 0, $layout->attribute( 'id' ) );
                return $layout;
            }
        }

        if ( !$requestDependent )
            self::writeCache( $path, $siteAccessName, 0, 0, $changes );
        self::remember( $path, $siteAccessName, 'none', 0, 0 );
        return false;
    }

    /**
     * Reads the targets and conditions of the rules about to be looked at in two queries instead of about three per
     * rule (expLayoutsRule::preloadRelations()). A rule class without it reads them rule by rule as before.
     *
     * @param array $rules
     */
    private static function preloadRuleRelations( $rules )
    {
        if ( is_array( $rules ) && $rules && method_exists( 'expLayoutsRule', 'preloadRelations' ) )
            expLayoutsRule::preloadRelations( $rules );
    }

    /**
     * Whether a rule has a condition the path and the siteaccess do not decide (REQUEST_CONDITION_TYPES).
     *
     * @param expLayoutsRule $rule
     * @return bool
     */
    static function isRequestDependent( $rule )
    {
        foreach ( $rule->conditions() as $condition )
        {
            if ( in_array( (string)$condition->attribute( 'condition_type' ), self::REQUEST_CONDITION_TYPES, true ) )
                return true;
        }
        return false;
    }

    /**
     * Whether a rule has a query_parameter condition: its answer depends on the query string, which the resolver
     * cache does not key.
     *
     * @param expLayoutsRule $rule
     * @return bool
     */
    static function isQueryDependent( $rule )
    {
        foreach ( $rule->conditions() as $condition )
        {
            if ( (string)$condition->attribute( 'condition_type' ) === 'query_parameter' )
                return true;
        }
        return false;
    }

    /**
     * The next moment after $now at which a time condition of the rule starts or ends (its from or to), or null
     * when none lies ahead: until then the answer of the condition stays what it is now.
     *
     * @param expLayoutsRule $rule
     * @param int $now
     * @return int|null
     */
    static function nextConditionChange( $rule, $now )
    {
        $next = null;
        foreach ( $rule->conditions() as $condition )
        {
            if ( (string)$condition->attribute( 'condition_type' ) !== 'time' )
                continue;
            $range = json_decode( (string)$condition->attribute( 'condition_value' ), true );
            if ( !is_array( $range ) )
                continue;
            foreach ( array( 'from', 'to' ) as $end )
            {
                $timestamp = self::conditionTimeToTimestamp( isset( $range[$end] ) ? $range[$end] : null );
                // "to" is inclusive (conditionMatches() compares $now > $to): the answer changes a second after it
                if ( $timestamp !== null && $end === 'to' )
                    $timestamp++;
                if ( $timestamp !== null && $timestamp > $now && ( $next === null || $timestamp < $next ) )
                    $next = $timestamp;
            }
        }
        return $next;
    }

    /**
     * Keeps the page being rendered out of the page caches when it may only be kept until $until (the next start or
     * end of a time condition) and a cache would keep it longer: the HTTP page cache keeps a page up to
     * [HttpCacheSettings] MaxAge seconds, Velocity's response cache as long as Cache-Control allows. Pages whose next
     * change is further away than that are cached as before. Does nothing without the kernel's request rules
     * (ezpRequestRuleKernel::keepOutOfSharedCaches(), which also sends Cache-Control: private, no-store).
     *
     * @param int $until
     */
    static function keepPageUntil( $until )
    {
        $maxAge = 3600;
        if ( class_exists( 'eZINI' ) && method_exists( 'eZINI', 'exists' ) && eZINI::exists( 'httpcache.ini' ) )
        {
            $httpCacheIni = eZINI::instance( 'httpcache.ini' );
            if ( $httpCacheIni->hasVariable( 'HttpCacheSettings', 'MaxAge' ) && (int)$httpCacheIni->variable( 'HttpCacheSettings', 'MaxAge' ) > 0 )
                $maxAge = (int)$httpCacheIni->variable( 'HttpCacheSettings', 'MaxAge' );
        }
        if ( (int)$until - time() > $maxAge )
            return;
        if ( class_exists( 'ezpRequestRuleKernel' ) && method_exists( 'ezpRequestRuleKernel', 'keepOutOfSharedCaches' ) )
            ezpRequestRuleKernel::keepOutOfSharedCaches();
    }

    private static function cacheKey( $path, $siteAccessName )
    {
        return md5( $path . '|' . $siteAccessName );
    }

    private static function cacheDir()
    {
        $varDir = eZINI::instance( 'site.ini' )->variable( 'FileSettings', 'VarDir' );
        return $varDir . '/cache/explayouts/resolver';
    }

    private static function cacheFile( $key )
    {
        return self::cacheDir() . '/' . $key . '.php';
    }

    /**
     * Starts the per-request state over when a new request began. A persistent worker (Exponential Velocity with
     * ForkPerRequest=disabled, or any server that keeps a process for many requests) keeps class statics from one
     * request to the next; what it remembers must then be checked against the cache files again, because another
     * process may have cleared or rewritten them in between. The request is told apart by
     * $_SERVER['REQUEST_TIME_FLOAT']; without it (one process per request, the command line) nothing is started over
     * and an entry is checked once per process.
     */
    private static function startRequest()
    {
        $request = isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (string)$_SERVER['REQUEST_TIME_FLOAT'] : null;
        if ( $request === self::$cacheRequest )
            return;
        self::$cacheRequest = $request;
        self::$resolvedChecked = array();
        self::$adminMemo = array();
    }

    /**
     * What a cache file looks like now: inode, modification time and size, or false when there is none. A rewrite
     * goes through a new file renamed over the old one (eZFile::create() atomic), so it changes the inode even
     * within the same second. One stat, past PHP's and the server's stat caches.
     */
    private static function fileStamp( $file )
    {
        clearstatcache( true, $file );
        $stat = @stat( $file );
        if ( $stat === false )
            return false;
        return $stat['ino'] . ':' . $stat['mtime'] . ':' . $stat['size'];
    }

    private static function forget( $key )
    {
        unset( self::$resolvedCache[$key], self::$resolvedStamps[$key], self::$resolvedChecked[$key] );
    }

    /**
     * The cache entry for a path, or false. An entry this process remembers is used only while it has not expired
     * and its file is still the one it was read from or written to: checked once per request with one stat, so a
     * clear, a publish or a rule change made by any process (Apache, another worker, the command line) is seen by the
     * next request. No database query.
     */
    private static function readCache( $path, $siteAccessName )
    {
        self::startRequest();
        $key = self::cacheKey( $path, $siteAccessName );
        $file = self::cacheFile( $key );
        $now = time();
        $stamp = null;
        $changed = false;

        if ( isset( self::$resolvedCache[$key] ) )
        {
            $data = self::$resolvedCache[$key];
            $fresh = isset( $data['expires'] ) && $data['expires'] > $now;
            if ( $fresh && isset( self::$resolvedChecked[$key] ) )
                return $data;
            $stamp = self::fileStamp( $file );
            if ( $fresh && $stamp !== false && isset( self::$resolvedStamps[$key] ) && self::$resolvedStamps[$key] === $stamp )
            {
                self::$resolvedChecked[$key] = true;
                return $data;
            }
            $changed = $stamp !== false && ( !isset( self::$resolvedStamps[$key] ) || self::$resolvedStamps[$key] !== $stamp );
            self::forget( $key );
        }

        if ( $stamp === null )
            $stamp = self::fileStamp( $file );
        if ( $stamp === false )
            return false;

        // The file changed under a compile the opcode cache may still hold (it revalidates by mtime, at most every
        // opcache.revalidate_freq seconds): read what is on disk now.
        if ( $changed && function_exists( 'opcache_invalidate' ) )
            @opcache_invalidate( $file, true );

        $data = @include( $file );
        if ( is_array( $data ) && isset( $data['expires'] ) && $data['expires'] > $now )
        {
            self::$resolvedCache[$key] = $data;
            self::$resolvedStamps[$key] = $stamp;
            self::$resolvedChecked[$key] = true;
            return $data;
        }
        @unlink( $file );

        return false;
    }

    /**
     * Whether the database answered the lookups just made.
     *
     * A failed query reads as "no rows", which reads as "no rule matched".
     * Cached, that turned a passing database fault into pages rendered
     * without their layout for the whole cache lifetime, on every web server
     * sharing var/: on 2026-09-24 a broken connection wrote "layout 0" for
     * /healthy-eating, /workout and others, and they stayed blank after the
     * database was fine again.
     */
    private static function databaseAnswered()
    {
        $db = eZDB::instance();
        if ( !$db || !$db->isConnected() )
            return false;
        return (int)$db->errorNumber() === 0;
    }

    /**
     * @param string $path
     * @param string $siteAccessName
     * @param int $ruleId
     * @param int $layoutId
     * @param int|null $changes the next start or end of a time condition of the rules that name the path: the entry
     *        expires then at the latest, and every hit tells the page caches (keepPageUntil())
     */
    private static function writeCache( $path, $siteAccessName, $ruleId, $layoutId, $changes = null )
    {
        $ini = eZINI::instance( 'explayouts.ini' );
        $ttl = (int)$ini->variable( 'ResolverSettings', 'CacheTTL' );
        if ( $ttl <= 0 )
            $ttl = 3600;

        // "No rule matched" and the default layout are both what a failed
        // lookup looks like. Not remembered unless the database answered, and
        // then only briefly, so a wrong answer corrects itself within minutes.
        if ( (int)$ruleId === 0 )
        {
            if ( !self::databaseAnswered() )
            {
                eZDebug::writeWarning( "Not caching a non-match for '$path': the database did not answer", 'expLayoutsResolver' );
                return;
            }
            $ttl = min( $ttl, 300 );
        }

        $key = self::cacheKey( $path, $siteAccessName );
        $data = array(
            'path' => $path,
            'siteaccess' => $siteAccessName,
            'rule_id' => $ruleId,
            'layout_id' => $layoutId,
            'expires' => time() + $ttl,
        );
        if ( $changes !== null )
        {
            $data['expires'] = min( $data['expires'], (int)$changes );
            $data['changes'] = (int)$changes;
        }
        if ( $data['expires'] <= time() )
            return;

        // Every path asked for gets a file, also the made-up ones of a robot. A path no rule could name is not
        // written, and the directory is pruned now and then (pruneCache()).
        if ( strlen( $path ) > self::CACHE_MAX_PATH_LENGTH )
            return;
        self::storeEntry( $key, $data );
        if ( mt_rand( 1, 50 ) === 1 )
            self::pruneCache();
    }

    /**
     * Writes a cache entry and remembers it with the stamp of the file written. When the file could not be written
     * the entry still serves the rest of this request, and the next one resolves again.
     */
    private static function storeEntry( $key, $data )
    {
        self::startRequest();
        eZFile::create( $key . '.php', self::cacheDir(), '<?php return ' . var_export( $data, true ) . ';', true );
        $stamp = self::fileStamp( self::cacheFile( $key ) );
        self::$resolvedCache[$key] = $data;
        self::$resolvedChecked[$key] = true;
        if ( $stamp !== false )
            self::$resolvedStamps[$key] = $stamp;
        else
            unset( self::$resolvedStamps[$key] );
    }

    /**
     * Keeps the resolver cache below [ResolverSettings] CacheMaxEntries files (CACHE_MAX_ENTRIES without it). Once
     * over the limit, files older than the longest cache lifetime ([ResolverSettings] / [AdminLayoutSettings]
     * CacheTTL) go first, read from their modification time without opening them; then the oldest, until 80 % of the
     * limit is left, so the next write does not prune again. Returns the number of files removed.
     *
     * @param int|null $maxEntries
     * @param int|null $ttl seconds a file stays valid
     * @return int
     */
    public static function pruneCache( $maxEntries = null, $ttl = null )
    {
        $ini = eZINI::instance( 'explayouts.ini' );
        if ( $maxEntries === null )
        {
            $maxEntries = $ini->hasVariable( 'ResolverSettings', 'CacheMaxEntries' )
                ? (int)$ini->variable( 'ResolverSettings', 'CacheMaxEntries' ) : self::CACHE_MAX_ENTRIES;
            if ( $maxEntries <= 0 )
                $maxEntries = self::CACHE_MAX_ENTRIES;
        }
        if ( $ttl === null )
        {
            $ttl = 3600;
            foreach ( array( 'ResolverSettings', 'AdminLayoutSettings' ) as $group )
            {
                if ( $ini->hasVariable( $group, 'CacheTTL' ) )
                    $ttl = max( $ttl, (int)$ini->variable( $group, 'CacheTTL' ) );
            }
        }
        $files = glob( self::cacheDir() . '/*.php' );
        if ( !is_array( $files ) || count( $files ) <= $maxEntries )
            return 0;

        $removed = 0;
        $now = time();
        $kept = array();
        foreach ( $files as $file )
        {
            $modified = (int)@filemtime( $file );
            if ( $modified + $ttl < $now )
            {
                if ( @unlink( $file ) )
                    $removed++;
                continue;
            }
            $kept[$file] = $modified;
        }
        $target = (int)floor( $maxEntries * 0.8 );
        if ( count( $kept ) > $target )
        {
            asort( $kept );
            foreach ( array_slice( array_keys( $kept ), 0, count( $kept ) - $target ) as $file )
            {
                if ( @unlink( $file ) )
                    $removed++;
            }
        }
        return $removed;
    }

    public static function clearCache()
    {
        self::$resolvedCache = array();
        self::$resolvedStamps = array();
        self::$resolvedChecked = array();
        self::$adminMemo = array();
        self::bumpAdminGeneration();
        // the GraphQL API keeps the layout of a page (layout(urlAlias:)) in its response cache: a rule or layout change
        // must reach the front ends that read it there (a publish of content or of a layout expires it already)
        if ( class_exists( 'expGraphQLResponseCache' ) && method_exists( 'expGraphQLResponseCache', 'expireIfAvailable' ) )
            expGraphQLResponseCache::expireIfAvailable();

        $dir = self::cacheDir();
        if ( !is_dir( $dir ) )
            return;

        $files = glob( $dir . '/*.php' );
        if ( $files !== false )
        {
            foreach ( $files as $file )
            {
                @unlink( $file );
            }
        }
    }

    // ------------------------------------------------------------------
    // Admin layouts: resolved by module and view, kept apart from the site.
    // ------------------------------------------------------------------

    private static $adminMemo = array();

    /**
     * The safety switch: [AdminLayoutSettings] Enabled=enabled|disabled.
     * Disabled returns every admin page to plain admin4.
     */
    static function adminLayoutsEnabled()
    {
        $ini = eZINI::instance( 'explayouts.ini' );
        if ( !$ini->hasVariable( 'AdminLayoutSettings', 'Enabled' ) )
            return false;
        return $ini->variable( 'AdminLayoutSettings', 'Enabled' ) === 'enabled';
    }

    /**
     * Whether the current siteaccess is one the admin layouts apply to
     * ([AdminLayoutSettings] SiteAccessMatch, fnmatch patterns).
     */
    static function isAdminSiteAccess( $name = false )
    {
        if ( $name === false )
        {
            $current = eZSiteAccess::current();
            $name = ( is_array( $current ) && isset( $current['name'] ) ) ? $current['name'] : '';
        }
        $ini = eZINI::instance( 'explayouts.ini' );
        if ( $name === '' || !$ini->hasVariable( 'AdminLayoutSettings', 'SiteAccessMatch' ) )
            return false;
        foreach ( (array)$ini->variable( 'AdminLayoutSettings', 'SiteAccessMatch' ) as $pattern )
        {
            if ( $pattern !== '' && fnmatch( $pattern, $name ) )
                return true;
        }
        return false;
    }

    /**
     * The module and view of the request being served, as the kernel records
     * them (eZRequestedModuleParams), or false.
     */
    static function requestedModuleView()
    {
        if ( empty( $GLOBALS['eZRequestedModuleParams']['module_name'] ) )
            return false;
        $params = $GLOBALS['eZRequestedModuleParams'];
        return array( (string)$params['module_name'], isset( $params['function_name'] ) ? (string)$params['function_name'] : '' );
    }

    private static function adminGenerationFile()
    {
        $varDir = eZINI::instance( 'site.ini' )->variable( 'FileSettings', 'VarDir' );
        return $varDir . '/cache/explayouts/admin_generation';
    }

    /**
     * Token that changes whenever an admin layout is published or a rule
     * changes. It is part of every admin cache key, so every cached answer
     * and rendered zone made before the change stops being found.
     */
    static function adminGeneration()
    {
        $file = self::adminGenerationFile();
        $token = is_file( $file ) ? trim( (string)@file_get_contents( $file ) ) : '';
        if ( $token === '' )
            $token = self::bumpAdminGeneration();
        return $token;
    }

    private static function bumpAdminGeneration()
    {
        $token = dechex( time() ) . bin2hex( random_bytes( 3 ) );
        eZFile::create( 'admin_generation', dirname( self::adminGenerationFile() ), $token, true );
        return $token;
    }

    /**
     * The same hash the admin pagelayout uses for "this user's permissions".
     */
    static function adminUserHash()
    {
        $user = eZUser::currentUser();
        return implode( ',', $user->roleIDList() ) . ',' . implode( ',', $user->limitValueList() );
    }

    /**
     * Values for a cache-block keys= list: everything the resolved admin
     * layout depends on. Siteaccess, module, view, user permissions and the
     * generation (changes on publish / rule change).
     */
    static function adminCacheKey( $module = false, $view = false )
    {
        if ( $module === false || $module === '' )
        {
            $mv = self::requestedModuleView();
            $module = $mv ? $mv[0] : '';
            $view = $mv ? $mv[1] : '';
        }
        $current = eZSiteAccess::current();
        return array(
            self::adminGeneration(),
            ( is_array( $current ) && isset( $current['name'] ) ) ? $current['name'] : '',
            (string)$module,
            (string)$view,
            self::adminUserHash(),
        );
    }

    /**
     * The published admin layout for a module and view, or false (plain admin4).
     *
     * False when the admin layouts are disabled, when the siteaccess is not an
     * admin one, or when nothing resolves. Only rules whose layout is of an
     * admin type are looked at; the first match by priority wins, then the
     * DefaultLayout setting.
     */
    static function resolveAdmin( $module = false, $view = false )
    {
        if ( expLayoutsSchemaUpgrade::isPending() )
            return false;

        if ( !self::adminLayoutsEnabled() || !self::isAdminSiteAccess() )
            return false;

        if ( $module === false || $module === '' )
        {
            $mv = self::requestedModuleView();
            if ( !$mv )
                return false;
            $module = $mv[0];
            $view = $mv[1];
        }
        $module = (string)$module;
        $view = (string)$view;

        $current = eZSiteAccess::current();
        $siteAccessName = ( is_array( $current ) && isset( $current['name'] ) ) ? $current['name'] : 'default';
        self::startRequest();
        $generation = self::adminGeneration();
        $memoKey =$generation . '|' . $siteAccessName . '|' . $module . '|' . $view;
        if ( array_key_exists( $memoKey, self::$adminMemo ) )
            return self::$adminMemo[$memoKey];

        $cached = self::readCache( 'admin|' . $module . '|' . $view, $siteAccessName );
        if ( $cached !== false && isset( $cached['generation'] ) && $cached['generation'] === $generation )
        {
            $layout = (int)$cached['layout_id'] > 0 ? expLayoutsLayout::fetch( $cached['layout_id'] ) : false;
            if ( $layout && (int)$layout->attribute( 'status' ) === 2 )
                return self::$adminMemo[$memoKey] = $layout;
            if ( (int)$cached['layout_id'] === 0 )
                return self::$adminMemo[$memoKey] = false;
        }

        $context = array( 'module' => $module, 'view' => $view );
        $path = $module . '/' . $view;
        $found = false;
        $ruleId = 0;
        // as for the site: once a rule with a condition on the query string or the clock was looked at, the answer
        // is not one for the module and view alone and is not written to the cache
        $requestDependent = false;
        $rules = expLayoutsRule::fetchEnabled();
        self::preloadRuleRelations( $rules );
        foreach ( $rules as $rule )
        {
            $layout = expLayoutsLayout::fetch( $rule->attribute( 'layout_id' ) );
            if ( !$layout || (int)$layout->attribute( 'status' ) !== 2
                || !expLayoutsLayoutType::isAdminType( $layout->attribute( 'layout_type' ) ) )
                continue;
            if ( self::isRequestDependent( $rule ) && self::targetsMatch( $rule, $path, $context ) )
                $requestDependent = true;
            if ( self::ruleMatches( $rule, $path, $context ) )
            {
                $found = $layout;
                $ruleId = (int)$rule->attribute( 'id' );
                break;
            }
        }

        if ( !$found )
        {
            $default = eZINI::instance( 'explayouts.ini' )->variable( 'AdminLayoutSettings', 'DefaultLayout' );
            if ( $default )
            {
                $layout = expLayoutsLayout::fetchByIdentifier( $default, 2 );
                if ( $layout && expLayoutsLayoutType::isAdminType( $layout->attribute( 'layout_type' ) ) )
                    $found = $layout;
            }
        }

        if ( $requestDependent )
            return $found;
        self::writeAdminCache( $module, $view, $siteAccessName, $generation, $ruleId, $found ? (int)$found->attribute( 'id' ) : 0 );
        return self::$adminMemo[$memoKey] = $found;
    }

    private static function writeAdminCache( $module, $view, $siteAccessName, $generation, $ruleId, $layoutId )
    {
        // As for the site: a non-match is only remembered when the database answered.
        if ( $layoutId === 0 && !self::databaseAnswered() )
            return;

        $ttl = (int)eZINI::instance( 'explayouts.ini' )->variable( 'AdminLayoutSettings', 'CacheTTL' );
        if ( $ttl <= 0 )
            $ttl = 3600;
        if ( $layoutId === 0 )
            $ttl = min( $ttl, 300 );

        $path = 'admin|' . $module . '|' . $view;
        $key = self::cacheKey( $path, $siteAccessName );
        $data = array(
            'path' => $path,
            'siteaccess' => $siteAccessName,
            'rule_id' => $ruleId,
            'layout_id' => $layoutId,
            'generation' => $generation,
            'expires' => time() + $ttl,
        );
        self::storeEntry( $key, $data );
    }

    static function ruleMatches( $rule, $path, $context = false )
    {
        $targets = $rule->targets();
        $conditions = $rule->conditions();

        foreach ( $conditions as $condition )
        {
            if ( !self::conditionMatches( $condition, $path ) )
                return false;
        }

        return self::targetsMatch( $rule, $path, $context, $targets );
    }

    /**
     * Whether one of the rule's targets names the path (conditions aside). A rule without a target names no page.
     * It used to match every one, so a rule saved before its targets, or whose targets were all left out as unknown,
     * took over the whole site. The catch-all is a target of its own (path_info_prefix "/").
     *
     * @param expLayoutsRule $rule
     * @param string $path
     * @param array|false $context
     * @param array|null $targets the rule's targets when already fetched
     * @return bool
     */
    static function targetsMatch( $rule, $path, $context = false, $targets = null )
    {
        if ( $targets === null )
            $targets = $rule->targets();
        if ( count( $targets ) === 0 )
            return false;

        foreach ( $targets as $target )
        {
            if ( self::targetMatches( $target, $path, $context ) )
                return true;
        }
        return false;
    }

    /**
     * Whether a module/view pattern matches. "*" is everything, "content/*"
     * every view of a module, "content/view" one view, "content" a module.
     */
    static function moduleViewMatches( $pattern, $module, $view )
    {
        $pattern = trim( (string)$pattern );
        if ( $pattern === '*' )
            return true;
        $parts = explode( '/', $pattern, 2 );
        if ( $parts[0] !== '*' && $parts[0] !== $module )
            return false;
        if ( !isset( $parts[1] ) || $parts[1] === '*' )
            return true;
        return $parts[1] === $view;
    }

    static function targetMatches( $target, $path, $context = false )
    {
        $type = $target->attribute( 'target_type' );
        $value = $target->attribute( 'target_value' );

        // Module/view targets belong to the admin layouts and need a request
        // context; the public site never supplies one, so they never match there.
        if ( $type === 'module' || $type === 'module_view' )
        {
            if ( !is_array( $context ) )
                return false;
            return self::moduleViewMatches( $value, $context['module'], $context['view'] );
        }
        if ( is_array( $context ) )
            return false;

        switch ( $type )
        {
            case 'path_prefix':
                return strpos( $path, $value ) === 0;
            case 'path_info_prefix':
                return strpos( '/' . ltrim( $path, '/' ), $value ) === 0;
            case 'path':
                return $path === $value;
            case 'path_regex':
                return self::pathRegexMatches( $value, $path );
            case 'node':
                return self::contentNodeMatches( $path, $value );
            case 'subtree':
                return self::subtreeMatches( $path, $value );
            case 'route':
                return self::routeMatches( $value, $path );
            default:
                return false;
        }
    }

    /**
     * Whether a route target names the page. Exponential's routes are its module views: the value is a module/view
     * pattern as moduleViewMatches() reads it ("content/search", "user/*", "content/view" for every content page,
     * "*"), with or without a leading slash. The route of a path is the module view the path addresses (routeOfPath()),
     * so the answer is decided by the path alone and may be cached.
     *
     * @param string $value
     * @param string $path
     * @return bool
     */
    static function routeMatches( $value, $path )
    {
        $pattern = trim( (string)$value );
        if ( $pattern !== '*' )
            $pattern = trim( $pattern, '/' );
        if ( $pattern === '' )
            return false;
        $route = self::routeOfPath( $path );
        if ( $route === false )
            return false;
        return self::moduleViewMatches( $pattern, $route[0], $route[1] );
    }

    /**
     * The module and view a path addresses: a URL alias is translated to its system URL (content/view/full/N), the
     * front page ("" or "home") is the IndexPage, a leading siteaccess segment is dropped. False when the path names
     * no module.
     *
     * @param string $path
     * @return array|false array( module, view )
     */
    static function routeOfPath( $path )
    {
        $path = self::withoutSiteAccessSegment( ltrim( (string)$path, '/' ) );
        if ( $path === '' || $path === 'home' )
        {
            $uri = trim( (string)eZINI::instance( 'site.ini' )->variable( 'SiteSettings', 'IndexPage' ), '/' );
        }
        else
        {
            $uri = $path;
            if ( class_exists( 'eZURLAliasML' ) )
                eZURLAliasML::translate( $uri );
            if ( !is_string( $uri ) )
                $uri = $path;
        }
        $parts = explode( '/', trim( explode( '?', $uri, 2 )[0], '/' ) );
        if ( !isset( $parts[0] ) || $parts[0] === '' )
            return false;
        return array( $parts[0], isset( $parts[1] ) ? $parts[1] : '' );
    }

    /**
     * The path without a leading segment that names a declared siteaccess (MatchOrder "uri" reaches the same page as
     * /running and as /site/running). A real path that starts with a similar word is left alone.
     *
     * @param string $path without the leading slash
     * @return string
     */
    private static function withoutSiteAccessSegment( $path )
    {
        if ( $path === '' )
            return $path;
        $first = strtok( $path, '/' );
        $siteAccessList = eZINI::instance( 'site.ini' )->variable( 'SiteAccessSettings', 'AvailableSiteAccessList' );
        if ( is_array( $siteAccessList ) && in_array( $first, $siteAccessList, true ) )
            return ltrim( (string)substr( $path, strlen( $first ) ), '/' );
        return $path;
    }

    /**
     * Whether a path_regex target matches. The value is the pattern without delimiters, as the rule forms take it
     * ("^news/\d+"). It is wrapped in the first delimiter it does not contain, so a pattern keeps its own escapes:
     * replacing every "/" by "\/" made an escaped "\/" into "\\/", an escaped backslash and the end of the pattern.
     * A pattern PCRE refuses matches nothing, without a PHP warning on every request (one debug line instead).
     *
     * @param string $pattern
     * @param string $path
     * @return bool
     */
    static function pathRegexMatches( $pattern, $path )
    {
        $pattern = (string)$pattern;
        if ( $pattern === '' )
            return false;
        $delimiter = null;
        foreach ( array( '#', '~', '%', '@', '!', ';', '`' ) as $candidate )
        {
            if ( strpos( $pattern, $candidate ) === false )
            {
                $delimiter = $candidate;
                break;
            }
        }
        if ( $delimiter === null )
            return false;

        set_error_handler( function() { return true; } );
        try
        {
            $result = preg_match( $delimiter . $pattern . $delimiter, (string)$path );
        }
        finally
        {
            restore_error_handler();
        }
        if ( $result === false )
        {
            if ( class_exists( 'eZDebug', false ) )
                eZDebug::writeDebug( "Invalid path_regex target '$pattern'", 'expLayoutsResolver' );
            return false;
        }
        return $result === 1;
    }

    /**
     * Resolve the request path to its content node (url alias, /view/full/N,
     * or the site index page for the root path).
     */
    static function nodeFromPath( $path )
    {
        $path = ltrim( (string)$path, '/' );

        // Drop a leading siteaccess segment.
        //
        // MatchOrder here is "uri;host", so the same page is reachable as
        // /running with a matching host and as /site/running without one. In
        // the second form the request URI still carries the siteaccess name,
        // and a path of "site/running" translates to nothing -- so anything
        // resolving the current node this way got false, and every dynamic
        // collection that asks "what is the current page about" returned an
        // empty list. The page rendered, with its lists silently empty.
        //
        // Only a segment that names a declared siteaccess is removed, so a
        // real content path that happens to start with a similar word is
        // left alone.
        if ( $path !== '' )
        {
            $first = strtok( $path, '/' );
            $siteAccessList = eZINI::instance( 'site.ini' )
                ->variable( 'SiteAccessSettings', 'AvailableSiteAccessList' );

            if ( is_array( $siteAccessList ) && in_array( $first, $siteAccessList, true ) )
            {
                $rest = substr( $path, strlen( $first ) );
                $path = ltrim( (string)$rest, '/' );
            }
        }

        if ( $path === '' || $path === 'home' )
        {
            $homePage = eZINI::instance( 'site.ini' )->variable( 'SiteSettings', 'IndexPage' );
            $homeNodeId = 2;
            if ( preg_match( '#/view/full/(\d+)#', $homePage, $m ) )
                $homeNodeId = (int)$m[1];
            return eZContentObjectTreeNode::fetch( $homeNodeId );
        }

        if ( preg_match( '#/view/full/(\d+)#', $path, $m ) )
            return eZContentObjectTreeNode::fetch( (int)$m[1] );

        // translate() resolves multi-level aliases case-insensitively;
        // fetchByPath() only matches single stored rows and misses most paths.
        $uri = $path;
        eZURLAliasML::translate( $uri );
        if ( preg_match( '#content/view/full/(\d+)#', $uri, $m ) )
            return eZContentObjectTreeNode::fetch( (int)$m[1] );

        $alias = eZURLAliasML::fetchByPath( $path, false );
        if ( $alias && is_object( $alias ) )
        {
            $action = $alias->attribute( 'action' );
            if ( preg_match( '#^eznode:(\d+)$#', $action, $m ) )
                return eZContentObjectTreeNode::fetch( (int)$m[1] );
        }
        return false;
    }

    static function subtreeMatches( $path, $value )
    {
        $node = self::nodeFromPath( $path );
        if ( !$node )
            return false;
        $pathArray = $node->attribute( 'path_array' );
        if ( !is_array( $pathArray ) )
            return false;
        return in_array( (int)$value, array_map( 'intval', $pathArray ) );
    }

    static function contentNodeMatches( $path, $value )
    {
        if ( $path === null )
            $path = '';

        $path = ltrim( $path, '/' );

        if ( is_numeric( $value ) )
        {
            $node = eZContentObjectTreeNode::fetch( (int)$value );
            // If fetch by node_id fails, try by object_id (handles data sync offsets)
            if ( !$node )
            {
                $object = eZContentObject::fetch( (int)$value );
                if ( $object )
                {
                    $nodeList = $object->attribute( 'assigned_nodes' );
                    $node = !empty( $nodeList ) ? $nodeList[0] : false;
                }
                if ( !$node )
                    return false;
            }
            if ( !$node )
                return false;
            if ( $path === '' || $path === 'home' )
            {
                $homePage = eZINI::instance( 'site.ini' )->variable( 'SiteSettings', 'IndexPage' );
                $homeNodeId = 2;
                if ( preg_match( '#/view/full/(\d+)#', $homePage, $m ) )
                    $homeNodeId = (int)$m[1];
                return (int)$value === $homeNodeId;
            }
            if ( preg_match( '#/view/full/' . (int)$value . '($|/)#', $path ) )
                return true;

            // Resolve the request path to its node and compare ids; also treat
            // the target as matched when it stores the node's object id.
            $pathNode = self::nodeFromPath( $path );
            if ( $pathNode )
            {
                if ( (int)$pathNode->attribute( 'node_id' ) === (int)$value )
                    return true;
                if ( (int)$pathNode->attribute( 'contentobject_id' ) === (int)$value && !eZContentObjectTreeNode::fetch( (int)$value ) )
                    return true;
            }
            return false;
        }

        $node = eZContentObjectTreeNode::fetchByURLPath( $path, false );
        if ( !$node )
            return false;
        return isset( $node['url_alias'] ) && $node['url_alias'] === $value;
    }

    private static function siteAccessName()
    {
        if ( self::$siteAccessOverride !== null )
            return self::$siteAccessOverride;
        $current = eZSiteAccess::current();
        return ( is_array( $current ) && isset( $current['name'] ) ) ? $current['name'] : 'default';
    }

    static function resolveForSiteAccess( $path, $siteAccessName )
    {
        $previous = self::$siteAccessOverride;
        self::$siteAccessOverride = (string)$siteAccessName;
        try
        {
            return self::resolve( $path );
        }
        finally
        {
            self::$siteAccessOverride = $previous;
        }
    }

    static function conditionMatches( $condition, $path = '' )
    {
        $type = $condition->attribute( 'condition_type' );
        $value = $condition->attribute( 'condition_value' );

        switch ( $type )
        {
            case 'siteaccess':
            {
                $siteAccesses = json_decode( $value, true );
                if ( !is_array( $siteAccesses ) )
                    $siteAccesses = array( (string)$value );

                if ( self::$siteAccessOverride !== null )
                    return in_array( self::$siteAccessOverride, $siteAccesses );

                $current = eZSiteAccess::current();
                if ( !is_array( $current ) || !isset( $current['name'] ) )
                    return false;

                return in_array( $current['name'], $siteAccesses );
            }
            case 'content_type':
            case 'ibexa_content_type':
            case 'class':
            {
                $classes = json_decode( $value, true );
                if ( !is_array( $classes ) )
                    $classes = array( (string)$value );
                $node = self::nodeFromPath( $path );
                if ( !$node )
                    return false;
                return in_array( $node->attribute( 'class_identifier' ), $classes );
            }
            case 'query_parameter':
            {
                $params = json_decode( $value, true );
                if ( !is_array( $params ) )
                    $params = array( 'parameter_name' => (string)$value );

                $name = isset( $params['parameter_name'] ) ? trim( $params['parameter_name'] ) : '';
                if ( $name === '' )
                    return false;

                if ( !isset( $_GET[$name] ) )
                    return false;

                $paramValue = trim( (string)$_GET[$name] );
                $paramValues = isset( $params['parameter_values'] ) ? $params['parameter_values'] : array();
                if ( !is_array( $paramValues ) )
                    $paramValues = array( (string)$paramValues );

                if ( count( $paramValues ) === 0 )
                    return true;

                foreach ( $paramValues as $v )
                {
                    if ( trim( (string)$v ) === $paramValue )
                        return true;
                }

                return false;
            }
            case 'route_parameter':
            {
                $params = json_decode( $value, true );
                if ( !is_array( $params ) )
                    $params = array( 'parameter_name' => (string)$value );

                $name = isset( $params['parameter_name'] ) ? trim( $params['parameter_name'] ) : '';
                if ( $name === '' )
                    return false;

                $uri = eZURI::instance( $path );
                $routeParams = $uri ? $uri->userParameters() : array();
                if ( !isset( $routeParams[$name] ) )
                    return false;

                $paramValue = trim( (string)$routeParams[$name] );
                $paramValues = isset( $params['parameter_values'] ) ? $params['parameter_values'] : array();
                if ( !is_array( $paramValues ) )
                    $paramValues = array( (string)$paramValues );

                if ( count( $paramValues ) === 0 )
                    return true;

                foreach ( $paramValues as $v )
                {
                    if ( trim( (string)$v ) === $paramValue )
                        return true;
                }

                return false;
            }
            case 'time':
            {
                $range = json_decode( $value, true );
                if ( !is_array( $range ) )
                    return false;

                $from = isset( $range['from'] ) ? $range['from'] : null;
                $to = isset( $range['to'] ) ? $range['to'] : null;

                if ( empty( $from ) && empty( $to ) )
                    return true;

                $fromTs = self::conditionTimeToTimestamp( $from );
                $toTs = self::conditionTimeToTimestamp( $to );
                $now = time();

                if ( $fromTs !== null && $now < $fromTs )
                    return false;
                if ( $toTs !== null && $now > $toTs )
                    return false;

                return true;
            }
            default:
                // A condition the resolver does not know cannot be met: a rule restricted by it must not apply
                // everywhere (it did, so a mistyped condition turned a narrow rule into a catch-all).
                return false;
        }
    }

    private static function conditionTimeToTimestamp( $value )
    {
        if ( empty( $value ) )
            return null;

        if ( is_array( $value ) )
        {
            $year = isset( $value['year'] ) ? (int)$value['year'] : 0;
            $month = isset( $value['month'] ) ? (int)$value['month'] : 0;
            $day = isset( $value['day'] ) ? (int)$value['day'] : 0;
            $hour = isset( $value['hour'] ) ? (int)$value['hour'] : 0;
            $minute = isset( $value['minute'] ) ? (int)$value['minute'] : 0;
            $second = isset( $value['second'] ) ? (int)$value['second'] : 0;

            if ( $year > 0 && $month > 0 && $day > 0 )
                return mktime( $hour, $minute, $second, $month, $day, $year );

            return null;
        }

        $timestamp = strtotime( (string)$value );
        return $timestamp !== false ? $timestamp : null;
    }
}
