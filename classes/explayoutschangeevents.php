<?php
/**
 * Tells the rest of the installation, through the kernel's events (ezpEvent), that the layout of pages changed.
 *
 * explayouts/layout/change ( string $action, string $identifier, bool $shared, string[] $linkedIdentifiers )
 *     a published layout changed. $action is published, updated (a published layout edited in place), unpublished or
 *     deleted; $identifier is the layout's identifier, which stays the same when it is published again (its id may
 *     not). $linkedIdentifiers are the published layouts showing a zone of this one, directly or through another shared
 *     layout. For a deleted shared layout the links may be removed before the event is sent: the list can then be
 *     empty although other layouts showed it.
 * explayouts/rule/change ( int $ruleId )
 *     which layout a page gets may have changed: an enabled rule was added, changed (layout, priority, targets,
 *     conditions), enabled, disabled or removed. One edit may send it several times, once per stored row.
 *
 * Both are sent while the change is written, perhaps inside a database transaction: a listener collects what it has to
 * do and does it at the end of the request. Changes of drafts and of disabled rules are not announced, no page shows
 * them. Without a listener, and without a server that looks for changes, nothing is read from the database.
 *
 * The change is also noted in the database for the other servers (expLayoutsServerSync).
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
class expLayoutsChangeEvents
{
    const LAYOUT_CHANGE = 'explayouts/layout/change';
    const RULE_CHANGE = 'explayouts/rule/change';

    /** @param string $action published, updated, unpublished or deleted */
    static function layout( expLayoutsLayout $layout, string $action ): void
    {
        self::send( self::LAYOUT_CHANGE, function () use ( $layout, $action ) {
            $identifier = (string)$layout->attribute( 'identifier' );
            if ( $identifier === '' )
                return null;
            return array( $action, $identifier, $layout->isShared(), self::linkedIdentifiers( (int)$layout->attribute( 'id' ), $identifier ) );
        } );
    }

    /** A form of the classic layout or block editor was sent: on a published layout it changes the pages at once. */
    static function edited( $layout ): void
    {
        if ( $layout instanceof expLayoutsLayout && (int)$layout->attribute( 'status' ) === 2
             && isset( $_SERVER['REQUEST_METHOD'] ) && $_SERVER['REQUEST_METHOD'] === 'POST' )
            self::layout( $layout, 'updated' );
    }

    static function rule( int $ruleId ): void
    {
        self::send( self::RULE_CHANGE, function () use ( $ruleId ) { return array( $ruleId ); } );
    }

    /** A target or condition of a rule was stored or removed: it changes pages only when the rule is enabled. */
    static function rulePart( int $ruleId ): void
    {
        self::send( self::RULE_CHANGE, function () use ( $ruleId ) {
            $rule = expLayoutsRule::fetch( $ruleId );
            return $rule instanceof expLayoutsRule && (int)$rule->attribute( 'enabled' ) === 1 ? array( $ruleId ) : null;
        } );
    }

    /** A layout is published for the first time: the enabled rules that already point to it start to work. */
    static function rulesOf( int $layoutId ): void
    {
        self::send( self::RULE_CHANGE, function () use ( $layoutId ) {
            $rules = eZPersistentObject::fetchObjectList( expLayoutsRule::definition(), null,
                array( 'layout_id' => $layoutId, 'enabled' => 1 ), array( 'id' => 'asc' ), array( 'limit' => 1 ), true );
            return $rules ? array( (int)$rules[0]->attribute( 'id' ) ) : null;
        } );
    }

    /**
     * The identifiers of the published layouts with a zone linked to the layout, also through other shared layouts.
     *
     * @return string[]
     */
    private static function linkedIdentifiers( int $layoutId, string $identifier ): array
    {
        $found = array();
        $seen = array( $layoutId => true );
        $ids = array( $layoutId );
        while ( $ids )
        {
            $zones = eZPersistentObject::fetchObjectList( expLayoutsZone::definition(), null,
                array( 'linked_layout_id' => array( $ids ), 'status' => 2 ), array( 'id' => 'asc' ), null, true );
            $ids = array();
            foreach ( is_array( $zones ) ? $zones : array() as $zone )
            {
                $id = (int)$zone->attribute( 'layout_id' );
                if ( !$zone->isLinked() || isset( $seen[$id] ) )
                    continue;
                $seen[$id] = true;
                $ids[] = $id;
                $layout = expLayoutsLayout::fetch( $id );
                if ( $layout instanceof expLayoutsLayout && (string)$layout->attribute( 'identifier' ) !== $identifier )
                    $found[(string)$layout->attribute( 'identifier' )] = true;
            }
        }
        return array_map( 'strval', array_keys( $found ) );
    }

    /**
     * Sends the event with what $arguments returns (null: nothing to announce), and notes the change for the other
     * servers. A failing listener or query must not undo or stop the change itself.
     */
    private static function send( string $event, callable $arguments ): void
    {
        try
        {
            $events = class_exists( 'ezpEvent' ) ? ezpEvent::getInstance() : null;
            // hasListeners() is newer than some kernels this extension runs on
            if ( $events && method_exists( $events, 'hasListeners' ) && !$events->hasListeners( $event ) )
                $events = null;
            $sync = class_exists( 'expLayoutsServerSync' ) && expLayoutsServerSync::isActive();
            if ( !$events && !$sync )
                return;
            $values = $arguments();
            if ( $values === null )
                return;
            if ( $sync )
                expLayoutsServerSync::noteChange();
            if ( $events )
                $events->notify( $event, $values );
        }
        catch ( \Throwable $e )
        {
            eZDebug::writeError( get_class( $e ) . ': ' . $e->getMessage(), __METHOD__ );
        }
    }
}
