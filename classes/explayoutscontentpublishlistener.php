<?php
/**
 * Listener of the kernel event content/publish (site.ini [Event] Listeners[]): the layout attached to a page goes live
 * with the page. When an object is published, the collection items that wait for it get its main node, and, with
 * explayouts.ini [ServiceSettings] PublishWithContent=enabled, the layout draft of every rule that waits with a node
 * target on one of its visible nodes is published, which enables the rule. A node that is hidden, or lies below a
 * hidden node, leaves the draft waiting. The event is raised after the workflows of the publish, so a workflow that
 * holds the content publish holds the layout too. Nothing here ever stops the content publish. The listener of the
 * kernel event content/hide (shown()) publishes those drafts when a hidden page, or a node above it, is shown.
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
class expLayoutsContentPublishListener
{
    /**
     * @param int $objectId
     * @param int $version
     */
    static function published( $objectId, $version ): void
    {
        $objectId = (int)$objectId;
        if ( $objectId <= 0 )
            return;
        $inside = eZDB::instance()->transactionCounter() > 0;

        try
        {
            self::resolvePendingItems( $objectId );
        }
        catch ( \Throwable $e )
        {
            eZDebug::writeError( get_class( $e ) . ': ' . $e->getMessage(), __METHOD__ );
        }

        if ( self::contentPublishLost( $inside ) || !self::publishWithContent() )
            return;

        try
        {
            $object = eZContentObject::fetch( $objectId );
            if ( !$object instanceof eZContentObject )
                return;
            foreach ( $object->assignedNodes() as $node )
            {
                if ( (int)$node->attribute( 'is_invisible' ) !== 0 )
                    continue;
                self::publishWaitingDrafts( (int)$node->attribute( 'node_id' ), $objectId );
                if ( self::contentPublishLost( $inside ) )
                    return;
            }
        }
        catch ( \Throwable $e )
        {
            eZDebug::writeError( get_class( $e ) . ': ' . $e->getMessage(), __METHOD__ );
        }
    }

    /**
     * Listener of the kernel event content/hide: when $nodeId was shown, the waiting drafts with a node target on it or
     * on a node below it that is now visible are published, as with a content publish. The hide operation has already
     * changed the tree; nothing here ever stops it.
     *
     * @param int $nodeId
     * @param bool $hidden the node's new state
     */
    static function shown( $nodeId, $hidden ): void
    {
        $nodeId = (int)$nodeId;
        if ( $hidden !== false || $nodeId <= 0 )
            return;
        try
        {
            if ( !self::publishWithContent() )
                return;
            foreach ( self::visibleWaitingNodes( $nodeId ) as $targetId => $objectId )
            {
                try
                {
                    self::publishWaitingDrafts( $targetId, $objectId );
                }
                catch ( \Throwable $e )
                {
                    eZDebug::writeError( "Node $targetId: " . get_class( $e ) . ': ' . $e->getMessage(), __METHOD__ );
                }
            }
        }
        catch ( \Throwable $e )
        {
            eZDebug::writeError( get_class( $e ) . ': ' . $e->getMessage(), __METHOD__ );
        }
    }

    /**
     * @return int[] the visible nodes in the subtree of $nodeId (itself included) that a waiting rule targets, as
     *               node id => content object id
     */
    private static function visibleWaitingNodes( int $nodeId ): array
    {
        $db = eZDB::instance();
        // Filtered here, not with "<> ''": Oracle stores '' as NULL, so that comparison is never true there.
        $rows = $db->arrayQuery( "SELECT DISTINCT t.target_value, r.activate_with_layout FROM explayouts_rule_target t, explayouts_rule r
            WHERE t.rule_id = r.id AND r.enabled = 0 AND r.activate_with_layout IS NOT NULL AND t.target_type = 'node'" );
        $ids = array();
        foreach ( is_array( $rows ) ? $rows : array() as $row )
        {
            if ( trim( (string)$row['activate_with_layout'] ) === '' )
                continue;
            $id = (int)$row['target_value'];
            if ( $id > 0 && (string)$id === trim( (string)$row['target_value'] ) )
                $ids[$id] = $id;
        }
        if ( !$ids )
            return array();

        $node = eZContentObjectTreeNode::fetch( $nodeId );
        if ( !$node instanceof eZContentObjectTreeNode || (int)$node->attribute( 'is_invisible' ) !== 0 )
            return array();
        $path = $db->escapeString( (string)$node->attribute( 'path_string' ) );
        $visible = $db->arrayQuery( 'SELECT node_id, contentobject_id FROM ezcontentobject_tree WHERE '
            . $db->generateSQLINStatement( array_values( $ids ), 'node_id', false, true, 'int' )
            . " AND is_invisible = 0 AND path_string LIKE '$path%' ORDER BY node_id" );
        $result = array();
        foreach ( is_array( $visible ) ? $visible : array() as $row )
            $result[(int)$row['node_id']] = (int)$row['contentobject_id'];
        return $result;
    }

    /**
     * Whether a content publish, or showing the node (content/hide), publishes the layout draft attached to the node
     * (default: enabled).
     */
    static function publishWithContent(): bool
    {
        $ini = eZINI::instance( 'explayouts.ini' );
        return !$ini->hasVariable( 'ServiceSettings', 'PublishWithContent' )
            || $ini->variable( 'ServiceSettings', 'PublishWithContent' ) === 'enabled';
    }

    /**
     * Publishes the draft of each disabled rule that waits with a node target on $nodeId, and records it in the audit
     * trail with the user who published the content. A rule without a draft to publish (the draft was discarded), or
     * one that another enabled rule of the node keeps from going live, stays waiting and publishes nothing.
     *
     * @return int[] the ids of the layouts published
     */
    static function publishWaitingDrafts( int $nodeId, int $objectId = 0 ): array
    {
        $published = array();
        $inside = eZDB::instance()->transactionCounter() > 0;
        foreach ( expLayoutsRuleTarget::fetchByTarget( 'node', (string)$nodeId ) as $target )
        {
            $ruleId = (int)$target->attribute( 'rule_id' );
            try
            {
                $rule = expLayoutsRule::fetch( $ruleId );
                if ( !$rule instanceof expLayoutsRule || (int)$rule->attribute( 'enabled' ) === 1 )
                    continue;
                $identifier = (string)$rule->attribute( 'activate_with_layout' );
                if ( $identifier === '' )
                    continue;

                // the rule would stay disabled anyway: publishing would only put someone's unfinished draft live
                $blocking = expLayoutsRuleActivation::blockingRule( $nodeId, $ruleId, $identifier );
                if ( $blocking )
                {
                    eZDebug::writeWarning( "The rule $ruleId of the node $nodeId waits for the layout '$identifier', but the enabled rule "
                        . $blocking->attribute( 'id' ) . ' already targets the node: its draft is not published.', __METHOD__ );
                    continue;
                }

                $draft = expLayoutsLayout::fetchByIdentifier( $identifier, 1 );
                if ( !$draft instanceof expLayoutsLayout )
                {
                    eZDebug::writeWarning( "The rule $ruleId of the node $nodeId waits for the layout '$identifier', which has no draft to publish.", __METHOD__ );
                    continue;
                }
                $layout = self::publishDraft( (int)$draft->attribute( 'id' ) );
                if ( !$layout instanceof expLayoutsLayout )
                {
                    eZDebug::writeWarning( "The layout '$identifier' of the node $nodeId could not be published.", __METHOD__ );
                    continue;
                }
                $published[] = (int)$layout->attribute( 'id' );
                self::audit( (int)$layout->attribute( 'id' ), $objectId, $nodeId, $ruleId );
            }
            catch ( \Throwable $e )
            {
                eZDebug::writeError( "Rule $ruleId: " . get_class( $e ) . ': ' . $e->getMessage(), __METHOD__ );
                if ( self::contentPublishLost( $inside ) )
                    break;
            }
        }
        return $published;
    }

    /**
     * Whether a database error has rolled back the transaction the listener started in ($inside): nothing more is
     * written then, as later writes would no longer belong to the content publish.
     */
    private static function contentPublishLost( bool $inside ): bool
    {
        if ( !$inside || eZDB::instance()->transactionCounter() > 0 )
            return false;
        eZDebug::writeError( 'The content publish was rolled back; no more layouts are published with it.', __METHOD__ );
        return true;
    }

    /**
     * Publishes a layout draft in a transaction. content/publish is raised inside the transaction of the publish
     * operation, and eZDB's rollback() always ends the outermost transaction, which would discard the content publish.
     * So a failure is rolled back only when this listener opened the outermost transaction itself; inside the content
     * publish the writes made before the failure stay with it, and the exception goes to the caller, which logs it.
     *
     * @return expLayoutsLayout|false
     * @throws Throwable when the publish fails
     */
    private static function publishDraft( int $draftId )
    {
        $db = eZDB::instance();
        $outermost = $db->transactionCounter() === 0;
        $db->begin();
        try
        {
            $layout = ( new expLayoutsCoreLayoutService() )->publish( $draftId );
            $db->commit();
            return $layout;
        }
        catch ( \Throwable $e )
        {
            if ( $db->transactionCounter() > 0 )
            {
                if ( $outermost )
                    $db->rollback();
                else
                    $db->commit();
            }
            throw $e;
        }
    }

    /** Records content.explayouts.publishwithcontent: the layout published, the content object that published it. */
    private static function audit( int $layoutId, int $objectId, int $nodeId, int $ruleId ): void
    {
        if ( !class_exists( 'expAudit' ) )
            return;
        try
        {
            expAudit::event( 'content.explayouts.publishwithcontent', array(
                'verb' => 'publish',
                'object' => array( 'type' => 'layout', 'id' => $layoutId ),
                'x' => array( 'content_object_id' => $objectId, 'node_id' => $nodeId, 'rule_id' => $ruleId ),
            ) );
        }
        catch ( \Throwable $e )
        {
            eZDebug::writeError( get_class( $e ) . ': ' . $e->getMessage(), __METHOD__ );
        }
    }

    /** The collection items that wait for the object get its main node; without one they keep waiting. */
    static function resolvePendingItems( int $objectId ): int
    {
        $items = eZPersistentObject::fetchObjectList( expLayoutsCollectionItem::definition(), null,
            array( 'value_type' => expLayoutsPlanValidator::PENDING, 'value_id' => $objectId ), null, null, true );
        if ( !is_array( $items ) || !$items )
            return 0;

        $object = eZContentObject::fetch( $objectId );
        $mainNodeId = $object instanceof eZContentObject ? (int)$object->attribute( 'main_node_id' ) : 0;
        if ( $mainNodeId <= 0 )
            return 0;

        foreach ( $items as $item )
        {
            $item->setAttribute( 'value_type', 'ez_content' );
            $item->setAttribute( 'value_id', $mainNodeId );
            $item->store();
        }
        return count( $items );
    }
}
