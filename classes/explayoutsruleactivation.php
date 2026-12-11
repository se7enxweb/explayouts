<?php
/**
 * Enables the rules that wait for a layout (explayouts_rule.activate_with_layout = its identifier) when that layout is
 * published. The identifier, not the id, is the key: publishing a draft of a published layout removes the draft row.
 * A rule whose node already has another enabled rule with a node target stays disabled and waiting; a rule whose node
 * already shows this very layout through an enabled rule is removed when it targets only that node and has no
 * conditions, as it has nothing left to wait for.
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
class expLayoutsRuleActivation
{
    /**
     * Points every rule waiting for the published layout's identifier to its id and enables the ones no other enabled
     * rule blocks.
     *
     * @return array activated (rule ids), blocked (rule id => id of the enabled rule that targets the same node),
     *               removed (rule ids of waiting rules whose node already shows this layout)
     */
    static function activateFor( expLayoutsLayout $published ): array
    {
        $report = array( 'activated' => array(), 'blocked' => array(), 'removed' => array() );
        $identifier = (string)$published->attribute( 'identifier' );
        $publishedId = (int)$published->attribute( 'id' );
        if ( $identifier === '' || $publishedId <= 0 )
            return $report;

        foreach ( self::waitingRules( $identifier ) as $rule )
        {
            $ruleId = (int)$rule->attribute( 'id' );
            $rule->setAttribute( 'layout_id', $publishedId );

            $blocking = null;
            foreach ( self::nodeTargets( $rule ) as $nodeId )
            {
                $blocking = self::blockingRule( $nodeId, $ruleId, $identifier );
                if ( $blocking )
                    break;
            }

            // Decided by target, not by priority: a new rule always sits above the existing ones and would win.
            if ( $blocking && (int)$blocking->attribute( 'layout_id' ) === $publishedId && self::onlyTargetsOneNode( $rule ) )
            {
                // a waiting rule kept here would publish every later draft of this layout with its page
                ( new expLayoutsCoreRuleService() )->delete( $ruleId );
                $report['removed'][] = $ruleId;
                continue;
            }
            if ( $blocking )
            {
                $rule->store();
                $report['blocked'][$ruleId] = (int)$blocking->attribute( 'id' );
                eZDebug::writeWarning( "The rule $ruleId stays disabled and waits for the layout '$identifier': the enabled rule "
                    . $blocking->attribute( 'id' ) . ' already targets its node.', __METHOD__ );
                continue;
            }

            $rule->setAttribute( 'enabled', 1 );
            $rule->setAttribute( 'activate_with_layout', '' );
            $rule->store();
            $report['activated'][] = $ruleId;
        }

        if ( ( $report['activated'] || $report['blocked'] || $report['removed'] ) && class_exists( 'expLayoutsResolver' ) && method_exists( 'expLayoutsResolver', 'clearCache' ) )
            expLayoutsResolver::clearCache();

        return $report;
    }

    /**
     * An enabled rule other than $exceptRuleId with a node target of $nodeId, or null. One that shows a layout of
     * $preferIdentifier is returned before the others.
     */
    static function blockingRule( $nodeId, $exceptRuleId, string $preferIdentifier = '' ): ?expLayoutsRule
    {
        $rules = self::enabledNodeRules( (int)$nodeId, (int)$exceptRuleId );
        if ( $preferIdentifier !== '' )
            foreach ( $rules as $rule )
                if ( self::identifierOf( $rule ) === $preferIdentifier )
                    return $rule;
        return $rules ? $rules[0] : null;
    }

    /** The enabled rule with a node target of $nodeId that shows a layout of $identifier, or null. */
    static function liveRuleOf( int $nodeId, string $identifier ): ?expLayoutsRule
    {
        if ( $identifier === '' )
            return null;
        foreach ( self::enabledNodeRules( $nodeId, 0 ) as $rule )
            if ( self::identifierOf( $rule ) === $identifier )
                return $rule;
        return null;
    }

    /** @return expLayoutsRule[] the enabled rules but $exceptRuleId with a node target of $nodeId, by id */
    static function enabledNodeRules( int $nodeId, int $exceptRuleId ): array
    {
        $rules = array();
        foreach ( expLayoutsRuleTarget::fetchByTarget( 'node', (string)$nodeId ) as $target )
        {
            $ruleId = (int)$target->attribute( 'rule_id' );
            if ( $ruleId === $exceptRuleId || isset( $rules[$ruleId] ) )
                continue;
            $rule = expLayoutsRule::fetch( $ruleId );
            if ( $rule instanceof expLayoutsRule && (int)$rule->attribute( 'enabled' ) === 1 )
                $rules[$ruleId] = $rule;
        }
        ksort( $rules );
        return array_values( $rules );
    }

    /** The identifier of the layout a rule points to; '' when that layout is gone. */
    static function identifierOf( expLayoutsRule $rule ): string
    {
        $layout = expLayoutsLayout::fetch( (int)$rule->attribute( 'layout_id' ) );
        return $layout instanceof expLayoutsLayout ? (string)$layout->attribute( 'identifier' ) : '';
    }

    /** @return expLayoutsRule[] the disabled rules that wait for the layout of an identifier */
    static function waitingRules( string $identifier ): array
    {
        if ( $identifier === '' )
            return array();
        $rules = eZPersistentObject::fetchObjectList( expLayoutsRule::definition(), null,
            array( 'activate_with_layout' => $identifier, 'enabled' => 0 ), array( 'id' => 'asc' ), null, true );
        return is_array( $rules ) ? $rules : array();
    }

    /** Whether the rule has exactly one target, a node, and no conditions: nothing would be lost by removing it. */
    static function onlyTargetsOneNode( expLayoutsRule $rule ): bool
    {
        return count( $rule->targets() ) === 1 && count( self::nodeTargets( $rule ) ) === 1 && !$rule->conditions();
    }

    /** @return int[] the node ids of the node targets of a rule */
    static function nodeTargets( expLayoutsRule $rule ): array
    {
        $nodes = array();
        foreach ( $rule->targets() as $target )
        {
            $value = trim( (string)$target->attribute( 'target_value' ) );
            if ( $target->attribute( 'target_type' ) === 'node' && ctype_digit( $value ) )
                $nodes[] = (int)$value;
        }
        return $nodes;
    }
}
