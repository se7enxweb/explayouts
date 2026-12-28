<?php
/**
 * The layouts domain of expservices: describes the layout types and block definitions, reads a layout with its
 * translation status, and (write services) creates and changes layout drafts. Every service runs as the calling user.
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
if ( class_exists( 'expServiceBase' ) )
{
    class expLayoutsServices extends expServiceBase
    {
        public static $services = array(
            'types' => array( 'summary' => 'The layout types of the site with their zones',
                'access' => array( 'explayouts', 'read' ), 'write' => false, 'ai' => true, 'args' => array(),
                'returns' => 'list of identifier, name, zones' ),
            'blockDefinitions' => array( 'summary' => 'The enabled block definitions with parameters, translatable parameters and view types',
                'access' => array( 'explayouts', 'read' ), 'write' => false, 'ai' => true, 'args' => array(),
                'returns' => 'list of identifier, name, category, view_types, has_collection, is_container, parameters, translatable_fields' ),
            'layout' => array( 'summary' => 'A layout, published or draft, with zones, blocks, translations, collections, rules and translation status',
                'access' => array( 'explayouts', 'read' ), 'write' => false, 'ai' => true, 'args' => array( 'id' => 'int' ),
                'returns' => 'id, identifier, name, layout_type, status, main_language, zones, rules, translation_status' ),
            'translationStatus' => array( 'summary' => 'The translation status of a layout per language and the fields that are not complete',
                'access' => array( 'explayouts', 'read' ), 'write' => false, 'ai' => true, 'args' => array( 'id' => 'int' ),
                'returns' => 'main_language, languages (language => missing|outdated|complete), fields' ),
            'createDraftFromPlan' => array( 'summary' => 'Creates a layout draft from a page plan (POST plan, refs)',
                'access' => array( 'explayouts', 'edit' ), 'write' => true, 'args' => array( 'plan' => 'json (POST)', 'refs' => 'json (POST)' ),
                'returns' => 'id, identifier, status, preview, blocks' ),
            'updateDraft' => array( 'summary' => 'Changes parameters, translations, order or collections of blocks of a layout draft (POST patch)',
                'access' => array( 'explayouts', 'edit' ), 'write' => true, 'args' => array( 'id' => 'int', 'patch' => 'json (POST)' ),
                'returns' => 'id, changed' ),
            'createDraftOf' => array( 'summary' => 'Creates a draft of a published layout, or returns the existing draft',
                'access' => array( 'explayouts', 'edit' ), 'write' => true, 'args' => array( 'id' => 'int' ),
                'returns' => 'id, identifier, status, preview, blocks' ),
            'attachToNode' => array( 'summary' => 'Attaches a layout draft to a content node by a rule that stays inactive until the layout is published',
                'access' => array( 'explayouts', 'edit' ), 'write' => true, 'args' => array( 'id' => 'int', 'node' => 'int' ),
                'returns' => 'rule_id, enabled, activate_with_layout, existing_rule' ),
        );

        // ---------------------------------------------------------------- reads

        public static function types( $args )
        {
            self::guard( __FUNCTION__ );
            $list = array();
            foreach ( expLayoutsLayoutType::getAvailableTypes() as $type )
            {
                $list[] = array(
                    'identifier' => $type['identifier'],
                    'name' => $type['name'],
                    'zones' => array_values( expLayoutsLayoutType::getZones( $type['identifier'] ) ),
                );
            }
            return self::ok( $list, array( 'total' => count( $list ) ) );
        }

        public static function blockDefinitions( $args )
        {
            self::guard( __FUNCTION__ );
            $list = array();
            foreach ( expLayoutsBlockHandlerFactory::getAvailableBlocks() as $identifier )
            {
                $info = expLayoutsBlockHandlerFactory::getBlockInfo( $identifier );
                if ( !$info )
                    continue;
                $handler = expLayoutsBlockHandlerFactory::get( $identifier );
                $translatable = $info['translatable_parameters'];
                $fields = array_values( array_filter( $translatable, static function ( $path ) { return strpos( $path, '.' ) !== false; } ) );
                $lists = array();
                foreach ( $fields as $path )
                    $lists[substr( $path, 0, strpos( $path, '.' ) )] = true;

                $parameters = array();
                foreach ( $handler ? $handler->getParameters() : array() as $name => $parameter )
                {
                    $entry = array(
                        'name' => (string)$name,
                        'label' => isset( $parameter['name'] ) ? (string)$parameter['name'] : (string)$name,
                        'type' => isset( $parameter['type'] ) ? (string)$parameter['type'] : 'text',
                    );
                    if ( !empty( $parameter['options'] ) && is_array( $parameter['options'] ) )
                        $entry['options'] = $parameter['options'];
                    $entry['content'] = in_array( (string)$name, $info['content_parameters'], true );
                    $entry['translatable'] = in_array( (string)$name, $translatable, true ) || isset( $lists[(string)$name] );
                    $parameters[] = $entry;
                }

                $list[] = array(
                    'identifier' => $identifier,
                    'name' => $info['name'],
                    'category' => $info['category'],
                    'view_types' => array_values( $info['view_types'] ),
                    'has_collection' => $info['has_collection'],
                    'is_container' => $info['is_container'],
                    'parameters' => $parameters,
                    'translatable_fields' => $fields,
                );
            }
            return self::ok( $list, array( 'total' => count( $list ) ) );
        }

        public static function layout( $args )
        {
            self::guard( __FUNCTION__ );
            $layout = self::layoutOf( self::arg( $args, 0, 'int' ) );
            $id = (int)$layout->attribute( 'id' );
            $status = (int)$layout->attribute( 'status' );

            $zones = array();
            foreach ( expLayoutsZone::fetchByLayout( $id, $status ) as $zone )
            {
                $blocks = array();
                foreach ( expLayoutsBlock::fetchByZone( (int)$zone->attribute( 'id' ), $status ) as $block )
                    $blocks[] = self::blockData( $block );
                $zones[] = array( 'identifier' => $zone->attribute( 'identifier' ), 'blocks' => $blocks );
            }

            return self::ok( array(
                'id' => $id,
                'identifier' => $layout->attribute( 'identifier' ),
                'name' => $layout->attribute( 'name' ),
                'layout_type' => $layout->attribute( 'layout_type' ),
                'status' => $status,
                'main_language' => $layout->mainLanguageCode(),
                'zones' => $zones,
                'rules' => self::rulesOf( $layout ),
                'translation_status' => self::statusOf( $layout )['languages'],
            ) );
        }

        public static function translationStatus( $args )
        {
            self::guard( __FUNCTION__ );
            $layout = self::layoutOf( self::arg( $args, 0, 'int' ) );
            $status = self::statusOf( $layout );
            return self::ok( array(
                'main_language' => $layout->mainLanguageCode(),
                'languages' => $status['languages'],
                'fields' => $status['fields'],
            ) );
        }

        // ---------------------------------------------------------------- writes

        /** @var bool the last write was refused with an error envelope of its own: invoke() must not audit it */
        private static $refused = false;

        /** @var int the layout the last write wrote, named by its audit event */
        private static $written = 0;

        public static function createDraftFromPlan( $args )
        {
            self::$refused = false;
            self::$written = 0;
            self::guard( __FUNCTION__ );
            self::requireCore();
            $plan = self::post( 'plan', 'json' );
            $problems = expLayoutsPlanValidator::checkPlan( $plan, self::post( 'refs', 'json', array() ), $refs );
            if ( $problems )
                return self::invalid( $problems );

            $languages = array( (string)$plan['main_language'] );
            foreach ( $plan['zones'] as $blocks )
                foreach ( $blocks as $block )
                    $languages = array_merge( $languages, self::translationLanguages( $block ) );
            self::requireLanguages( $languages );

            $layout = self::transaction( static function () use ( $plan, $refs ) {
                return expLayoutsPlanWriter::create( $plan, $refs );
            } );
            self::$written = (int)$layout->attribute( 'id' );
            return self::ok( self::draftData( $layout ) );
        }

        public static function updateDraft( $args )
        {
            self::$refused = false;
            self::$written = 0;
            self::guard( __FUNCTION__ );
            self::requireCore();
            $layout = self::layoutOf( self::arg( $args, 0, 'int' ) );
            $id = (int)$layout->attribute( 'id' );
            if ( (int)$layout->attribute( 'status' ) !== expLayoutsPlanWriter::DRAFT )
                throw new expServiceException( "The layout $id is published and is not changed. Call createDraftOf with the id $id and change the draft it returns.", 409 );

            $patch = self::post( 'patch', 'json' );
            $problems = expLayoutsPlanValidator::checkPatch( $layout, $patch, $blocks, $refs );
            $mainLanguage = $layout->mainLanguageCode();
            if ( $problems )
                return self::invalid( $problems );

            $languages = array();
            foreach ( $blocks as $entry )
            {
                if ( array_intersect_key( $entry[1], array( 'parameters' => true, 'position' => true, 'collection' => true ) ) )
                    $languages[] = $mainLanguage;
                $languages = array_merge( $languages, self::translationLanguages( $entry[1] ) );
            }
            self::requireLanguages( $languages );

            self::transaction( static function () use ( $blocks, $refs, $mainLanguage, $layout ) {
                foreach ( $blocks as $entry )
                    expLayoutsPlanWriter::writeBlock( $entry[0], $entry[1], $refs, $mainLanguage );
                $layout->setAttribute( 'modified', time() );
                $layout->store();
            } );
            self::$written = $id;
            return self::ok( array( 'id' => $id, 'changed' => count( $blocks ) ) );
        }

        public static function createDraftOf( $args )
        {
            self::$refused = false;
            self::$written = 0;
            self::guard( __FUNCTION__ );
            self::requireCore();
            $layout = self::layoutOf( self::arg( $args, 0, 'int' ) );
            if ( !expLayoutsLanguageAccess::canEditLayout( 'explayouts', $layout ) )
                throw new expServiceException( 'No edit access to the layout in its main language ' . expLayoutsLanguageAccess::structureLanguageOf( $layout ), 403 );

            // the draft itself, or the draft a published layout already has, is returned without a write
            $existing = (int)$layout->attribute( 'status' ) === expLayoutsPlanWriter::DRAFT
                || expLayoutsLayout::fetchByIdentifier( (string)$layout->attribute( 'identifier' ), expLayoutsPlanWriter::DRAFT );
            $draft = self::transaction( static function () use ( $layout ) {
                return ( new expLayoutsCoreLayoutService() )->createDraft( (int)$layout->attribute( 'id' ) );
            } );
            if ( !$draft instanceof expLayoutsLayout )
                throw new expServiceException( 'The draft could not be created', 422 );
            if ( !$existing )
                self::$written = (int)$draft->attribute( 'id' );
            return self::ok( self::draftData( $draft ) );
        }

        /**
         * Audits a successful write as content.explayouts.service.<method> with the layout written; a write refused
         * with an error envelope (a validation answer), or a call that wrote nothing, is not audited. The audit
         * taxonomy only takes names of its domains (content, access, system, commerce, data), so the generic
         * service.<domain>.<method> is not used.
         */
        public static function auditWrite( $class, $method )
        {
            $refused = self::$refused;
            $layoutId = self::$written;
            self::$refused = false;
            self::$written = 0;
            if ( $refused || $layoutId <= 0 )
                return null;
            $ini = eZINI::instance( 'expservices.ini' );
            if ( $ini->hasVariable( 'Writes', 'Audit' ) && $ini->variable( 'Writes', 'Audit' ) !== 'enabled' )
                return null;
            $event = array( 'verb' => 'service', 'x' => array( 'class' => (string)$class, 'method' => (string)$method ),
                'object' => array( 'type' => 'layout', 'id' => $layoutId ) );
            return self::audit( 'content.explayouts.service.' . strtolower( (string)$method ), $event );
        }

        /**
         * Attaches a layout draft to a node by a disabled rule with a node target that waits for the layout's
         * identifier; publishing the layout enables it (expLayoutsRuleActivation). The caller needs the edit right on
         * the node, since the layout goes live when anyone publishes that page. An enabled rule that already shows a
         * layout of the same identifier on the node, or a rule already waiting for it, is returned instead of a
         * second one. An enabled rule with another layout is named in existing_rule and is never replaced.
         */
        public static function attachToNode( $args )
        {
            self::$refused = false;
            self::$written = 0;
            self::guard( __FUNCTION__ );
            self::requireCore();
            $layout = self::layoutOf( self::arg( $args, 0, 'int' ) );
            $id = (int)$layout->attribute( 'id' );
            if ( (int)$layout->attribute( 'status' ) !== expLayoutsPlanWriter::DRAFT )
                throw new expServiceException( "The layout $id is published and is not attached. Call createDraftOf with the id $id and attach the draft it returns.", 409 );
            if ( !expLayoutsLanguageAccess::canEditLayout( 'explayouts', $layout ) )
                throw new expServiceException( 'No edit access to the layout in its main language ' . expLayoutsLanguageAccess::structureLanguageOf( $layout ), 403 );
            $nodeId = (int)self::node( self::arg( $args, 1, 'int' ), 'edit' )->attribute( 'node_id' );
            $identifier = (string)$layout->attribute( 'identifier' );

            // the draft of the layout already live on the node needs no rule of its own: publishing it updates that one
            $rule = expLayoutsRuleActivation::liveRuleOf( $nodeId, $identifier );
            foreach ( $rule ? array() : expLayoutsRuleActivation::waitingRules( $identifier ) as $waiting )
            {
                if ( in_array( $nodeId, expLayoutsRuleActivation::nodeTargets( $waiting ), true ) )
                {
                    $rule = $waiting;
                    break;
                }
            }

            if ( !$rule )
            {
                $rule = self::transaction( static function () use ( $id, $nodeId, $identifier ) {
                    $rules = new expLayoutsCoreRuleService();
                    $rule = $rules->create( $id, null, 0 );
                    if ( !$rule instanceof expLayoutsRule )
                        throw new RuntimeException( 'The rule could not be created.' );
                    $ruleId = (int)$rule->attribute( 'id' );
                    if ( !$rules->setTargets( $ruleId, array( array( 'type' => 'node', 'value' => (string)$nodeId ) ) ) )
                        throw new RuntimeException( "The target of the rule $ruleId could not be written." );
                    $rule = expLayoutsRule::fetch( $ruleId );
                    $rule->setAttribute( 'activate_with_layout', $identifier );
                    $rule->store();
                    return $rule;
                } );
                self::$written = $id;
            }

            $ruleId = (int)$rule->attribute( 'id' );
            $existing = expLayoutsRuleActivation::blockingRule( $nodeId, $ruleId );
            return self::ok( array(
                'rule_id' => $ruleId,
                'enabled' => (int)$rule->attribute( 'enabled' ) === 1,
                'activate_with_layout' => (string)$rule->attribute( 'activate_with_layout' ),
                'existing_rule' => $existing ? array(
                    'id' => (int)$existing->attribute( 'id' ),
                    'layout_id' => (int)$existing->attribute( 'layout_id' ),
                    'priority' => (int)$existing->attribute( 'priority' ),
                ) : null,
            ) );
        }

        // ---------------------------------------------------------------- helpers

        /** @throws expServiceException 404 when the core layout service is missing */
        private static function requireCore()
        {
            if ( !class_exists( 'expLayoutsCoreLayoutService' ) )
                throw new expServiceException( 'The layout services of explayouts_core are not available', 404 );
        }

        /** The 422 answer with every problem: joined in the message, the list in meta.problems. */
        private static function invalid( array $problems ): array
        {
            self::$refused = true;
            $lines = array();
            foreach ( $problems as $problem )
                $lines[] = ( $problem['path'] !== '' ? $problem['path'] . ': ' : '' ) . $problem['message'];
            $answer = self::error( 422, 'The request is not valid: ' . implode( ' | ', $lines ) );
            $answer['meta'] = array( 'problems' => array_values( $problems ) );
            return $answer;
        }

        /** @return string[] the languages a block of a plan or patch has translations in */
        private static function translationLanguages( array $block ): array
        {
            return isset( $block['translations'] ) && is_array( $block['translations'] ) ? array_map( 'strval', array_keys( $block['translations'] ) ) : array();
        }

        /** @throws expServiceException 403 for the first language the caller's layout edit right does not cover */
        private static function requireLanguages( array $languages )
        {
            foreach ( array_unique( $languages ) as $language )
            {
                if ( !expLayoutsLanguageAccess::canEdit( 'explayouts', $language ) )
                    throw new expServiceException( "No edit access to layouts in the language $language", 403 );
            }
        }

        /** Runs the writes in one transaction; nothing stays when one of them fails. */
        private static function transaction( callable $writes )
        {
            $db = eZDB::instance();
            $db->begin();
            try
            {
                $result = $writes();
                $db->commit();
                return $result;
            }
            catch ( Throwable $e )
            {
                $db->rollback();
                throw $e;
            }
        }

        private static function draftData( expLayoutsLayout $layout ): array
        {
            $id = (int)$layout->attribute( 'id' );
            $status = (int)$layout->attribute( 'status' );
            $rows = eZDB::instance()->arrayQuery( "SELECT COUNT(*) AS n FROM explayouts_block WHERE layout_id = $id AND status = $status" );
            return array(
                'id' => $id,
                'identifier' => (string)$layout->attribute( 'identifier' ),
                'status' => $status,
                'preview' => 'explayouts/layout_preview/' . $id . '/' . $status,
                'blocks' => (int)$rows[0]['n'],
            );
        }

        /** @throws expServiceException 404 for an unknown layout */
        private static function layoutOf( $id )
        {
            $layout = expLayoutsLayout::fetch( $id );
            if ( !$layout instanceof expLayoutsLayout )
                throw new expServiceException( "No layout with the id $id", 404 );
            return $layout;
        }

        private static function blockData( expLayoutsBlock $block ): array
        {
            $blockId = (int)$block->attribute( 'id' );
            $translations = array();
            foreach ( expLayoutsBlockParameterTranslation::fetchByBlock( $blockId ) as $row )
                $translations[$row->attribute( 'language_code' )][$row->attribute( 'name' )] = $row->attribute( 'value' );

            $settings = expLayoutsExtraFields::exportBlock( $block );
            return array(
                'id' => $blockId,
                'definition' => $block->attribute( 'definition_identifier' ),
                'view_type' => $block->attribute( 'view_type' ),
                'position' => (int)$block->attribute( 'position' ),
                'parent_id' => (int)$block->attribute( 'parent_id' ),
                'parameters' => $block->parameters(),
                'translations' => $translations,
                'collection' => self::collectionData( $blockId ),
            ) + $settings;
        }

        /** @return array|null type, query and items of the collection of a block, null when it has none */
        private static function collectionData( int $blockId ): ?array
        {
            $collection = expLayoutsCollection::fetchByBlock( $blockId );
            if ( !$collection instanceof expLayoutsCollection )
                return null;
            $collectionId = (int)$collection->attribute( 'id' );

            $items = array();
            foreach ( expLayoutsExtraFields::withCopies( $collectionId, expLayoutsCollectionItem::fetchByCollection( $collectionId ) ) as $item )
            {
                $items[] = array(
                    'value_type' => $item->attribute( 'value_type' ),
                    'value_id' => (int)$item->attribute( 'value_id' ),
                    'position' => (int)$item->attribute( 'position' ),
                ) + expLayoutsExtraFields::exportItem( $item );
            }
            $query = null;
            $row = expLayoutsCollectionQuery::fetchByCollection( $collectionId );
            if ( $row instanceof expLayoutsCollectionQuery )
                $query = array( 'type' => $row->attribute( 'query_type' ), 'parameters' => json_decode( (string)$row->attribute( 'parameters' ), true ) ?: array() );

            return array(
                'type' => $collection->attribute( 'collection_type' ),
                'offset' => (int)$collection->attribute( 'offset_value' ),
                'limit' => (int)$collection->attribute( 'limit_value' ),
                'items' => $items,
                'query' => $query,
            );
        }

        /** The rules that point to the layout, or wait for the layout of that identifier to be published. */
        private static function rulesOf( expLayoutsLayout $layout ): array
        {
            $id = (int)$layout->attribute( 'id' );
            $identifier = (string)$layout->attribute( 'identifier' );
            $rules = array();
            foreach ( expLayoutsRule::fetchAll() as $rule )
            {
                $waiting = $rule->hasAttribute( 'activate_with_layout' ) ? (string)$rule->attribute( 'activate_with_layout' ) : '';
                if ( (int)$rule->attribute( 'layout_id' ) !== $id && ( $waiting === '' || $waiting !== $identifier ) )
                    continue;
                $targets = array();
                foreach ( $rule->targets() as $target )
                    $targets[] = array( 'type' => $target->attribute( 'target_type' ), 'value' => $target->attribute( 'target_value' ) );
                $conditions = array();
                foreach ( $rule->conditions() as $condition )
                    $conditions[] = array( 'type' => $condition->attribute( 'condition_type' ), 'value' => $condition->attribute( 'condition_value' ) );
                $rules[] = array(
                    'id' => (int)$rule->attribute( 'id' ),
                    'layout_id' => (int)$rule->attribute( 'layout_id' ),
                    'priority' => (int)$rule->attribute( 'priority' ),
                    'enabled' => (int)$rule->attribute( 'enabled' ) === 1,
                    'activate_with_layout' => $waiting,
                    'targets' => $targets,
                    'conditions' => $conditions,
                );
            }
            return $rules;
        }

        /** @return array languages (language => status) of the site languages but the main one, and the open fields */
        private static function statusOf( expLayoutsLayout $layout ): array
        {
            $main = $layout->mainLanguageCode();
            $languages = array();
            $fields = array();
            foreach ( expLayoutsPlanValidator::siteLanguages() as $language )
            {
                if ( $language === $main )
                    continue;
                $result = expLayoutsTranslationStatus::layoutStatus( $layout, (int)$layout->attribute( 'status' ), $language );
                $languages[$language] = $result['status'];
                foreach ( $result['fields'] as $field )
                    $fields[] = array( 'language' => $language ) + $field;
            }
            return array( 'languages' => $languages, 'fields' => $fields );
        }
    }
}
