<?php
class expLayoutsRule extends eZPersistentObject
{
    static function definition()
    {
        return array(
            "fields" => array(
                "id" => array( 'name' => 'ID', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                "layout_id" => array( 'name' => 'LayoutID', 'datatype' => 'integer', 'default' => 0, 'required' => true ),
                "priority" => array( 'name' => 'Priority', 'datatype' => 'integer', 'default' => 0, 'required' => false ),
                "enabled" => array( 'name' => 'Enabled', 'datatype' => 'integer', 'default' => 1, 'required' => true ),
                // identifier of the layout whose publication enables this rule; empty for a rule that waits for nothing
                "activate_with_layout" => array( 'name' => 'ActivateWithLayout', 'datatype' => 'string', 'default' => '', 'required' => false ),
            ),
            "keys" => array( "id" ),
            "increment_key" => "id",
            "class_name" => "expLayoutsRule",
            "name" => "explayouts_rule"
        );
    }

    static function fetchEnabled( $asObject = true )
    {
        return eZPersistentObject::fetchObjectList( self::definition(), null,
            array( 'enabled' => 1 ),
            array( 'priority' => 'desc', 'id' => 'desc' ), null, $asObject );
    }

    /**
     * Every rule, enabled or not, in the order the resolver tries them (the rule list shows the disabled ones too).
     */
    static function fetchAll( $asObject = true )
    {
        return eZPersistentObject::fetchObjectList( self::definition(), null, null,
            array( 'priority' => 'desc', 'id' => 'desc' ), null, $asObject );
    }

    static function fetch( $id, $asObject = true )
    {
        return eZPersistentObject::fetchObject( self::definition(), null,
            array( 'id' => (int)$id ), $asObject );
    }

    static function create( $layoutId, $priority = null )
    {
        if ( $priority === null )
            $priority = self::nextPriority();

        return new self( array( 'layout_id' => $layoutId, 'priority' => (int)$priority, 'enabled' => 1 ) );
    }

    /**
     * Priority for a newly created rule: above every existing one.
     *
     * Rules are evaluated highest priority first and the first match wins
     * (see fetchEnabled() and expLayoutsResolver::resolve()). The site's
     * catch-all rule targets path_info_prefix '/' at priority 10, so it
     * matches every path - which means a new rule created below it can never
     * be reached, and a freshly mapped layout silently does nothing.
     *
     * The reference assigns lowest-priority-minus-10 here, putting new rules
     * at the bottom of the list; with a catch-all sitting at the bottom that
     * makes every new mapping dead on arrival. Going above the highest instead
     * means a rule the editor just created actually applies.
     *
     * Steps of 10 leave room to insert rules in between by hand.
     */
    static function nextPriority()
    {
        $rows = eZPersistentObject::fetchObjectList( self::definition(),
            array( 'priority' ), null,
            array( 'priority' => 'desc' ), array( 'limit' => 1 ), false );

        $highest = ( is_array( $rows ) && isset( $rows[0]['priority'] ) )
            ? (int)$rows[0]['priority']
            : 0;

        return $highest + 10;
    }

    /** An enabled rule was switched off on this object: storing it changes pages although it is disabled now */
    private $wasEnabled = false;

    function setAttribute( $attr, $val )
    {
        if ( $attr === 'enabled' && (int)$this->attribute( 'enabled' ) === 1 && (int)$this->attribute( 'id' ) > 0 )
            $this->wasEnabled = true;
        parent::setAttribute( $attr, $val );
    }

    function store( $fieldFilters = null )
    {
        parent::store( $fieldFilters );
        $changesPages = $this->wasEnabled || (int)$this->attribute( 'enabled' ) === 1;
        $this->wasEnabled = false;
        if ( $changesPages )
            expLayoutsChangeEvents::rule( (int)$this->attribute( 'id' ) );
    }

    function remove( $conditions = null, $extraConditions = null )
    {
        parent::remove( $conditions, $extraConditions );
        if ( (int)$this->attribute( 'enabled' ) === 1 )
            expLayoutsChangeEvents::rule( (int)$this->attribute( 'id' ) );
    }

    /** Most rules preloadRelations() reads in one query; with more, every rule reads its own as before */
    const PRELOAD_MAX_RULES = 500;

    /** The targets and conditions preloadRelations() read for this object, or null: read them on every call */
    private $preloadedTargets = null;
    private $preloadedConditions = null;

    /**
     * Reads the targets and the conditions of all the given rules in two queries and keeps them on each rule object,
     * so that targets() and conditions() answer without a query of their own.
     *
     * The resolver looks at every enabled rule on a cache miss, and asked each rule for its conditions twice and for
     * its targets once: about three queries per rule (24 rules, about 70 queries) for one page. Only the objects passed
     * here keep what was read, and only for their own lifetime: fetchEnabled() returns new objects for every
     * resolution, so an edit of a rule is seen by the next one. A rule object fetched otherwise (the editor, the admin)
     * still reads its targets and conditions on every call. When a query fails, the rules read their own as before.
     *
     * @param expLayoutsRule[] $rules
     * @return bool whether the targets and conditions were preloaded
     */
    static function preloadRelations( $rules )
    {
        $byId = array();
        foreach ( (array)$rules as $rule )
        {
            if ( $rule instanceof expLayoutsRule )
                $byId[(int)$rule->attribute( 'id' )][] = $rule;
        }
        if ( !$byId || count( $byId ) > self::PRELOAD_MAX_RULES )
            return false;

        $condition = array( 'rule_id' => array( array_keys( $byId ) ) );
        $sort = array( 'id' => 'asc' );
        $targets = eZPersistentObject::fetchObjectList( expLayoutsRuleTarget::definition(), null, $condition, $sort, null, true );
        $conditions = eZPersistentObject::fetchObjectList( expLayoutsRuleCondition::definition(), null, $condition, $sort, null, true );
        if ( !is_array( $targets ) || !is_array( $conditions ) )
            return false;

        $targetsByRule = $conditionsByRule = array_fill_keys( array_keys( $byId ), array() );
        foreach ( $targets as $target )
        {
            $ruleId = (int)$target->attribute( 'rule_id' );
            if ( isset( $targetsByRule[$ruleId] ) )
                $targetsByRule[$ruleId][] = $target;
        }
        foreach ( $conditions as $ruleCondition )
        {
            $ruleId = (int)$ruleCondition->attribute( 'rule_id' );
            if ( isset( $conditionsByRule[$ruleId] ) )
                $conditionsByRule[$ruleId][] = $ruleCondition;
        }
        foreach ( $byId as $ruleId => $sameRules )
        {
            foreach ( $sameRules as $rule )
            {
                $rule->preloadedTargets = $targetsByRule[$ruleId];
                $rule->preloadedConditions = $conditionsByRule[$ruleId];
            }
        }
        return true;
    }

    function targets()
    {
        if ( $this->preloadedTargets !== null )
            return $this->preloadedTargets;
        return expLayoutsRuleTarget::fetchByRule( $this->attribute( 'id' ) );
    }

    function conditions()
    {
        if ( $this->preloadedConditions !== null )
            return $this->preloadedConditions;
        return expLayoutsRuleCondition::fetchByRule( $this->attribute( 'id' ) );
    }
}
