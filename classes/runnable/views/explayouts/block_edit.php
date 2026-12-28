<?php
/**
 * The code of extension/explayouts/modules/explayouts/block_edit.php, moved into a class (#207 stage 1). The file extension/explayouts/modules/explayouts/block_edit.php is one call to it.
 * Guide: doc/bc/6.0/cli_cronjob_view_abstractions.md
 */

namespace Exponential\View\Extension\Explayouts\Explayouts
{

class BlockEdit extends \Exponential\Runnable\ModuleView
{
    public function run( array $scope )
    {
        // the including function's variables ($Params, $Module, $cli, ...)
        foreach ( array_keys( $scope ) as $__name )
            if ( $__name !== 'this' && $__name !== 'scope' )
                ${$__name} = &$scope[$__name];
        unset( $__name );

        $http = \eZHTTPTool::instance();
        $module = $Params['Module'];

        if ( !\expLayoutsLanguageAccess::hasEditPolicy( 'explayouts' ) )
        {
            return $this->viewResult( isset( $Result ) ? $Result : null,  $module->handleError( \eZError::KERNEL_ACCESS_DENIED, 'kernel' ) );
        }

        $blockId = isset( $Params['BlockID'] ) ? (int)$Params['BlockID'] : 0;
        $block = \expLayoutsBlock::fetch( $blockId );
        if ( !$block )
            return $this->viewResult( isset( $Result ) ? $Result : null,  $module->handleError( \eZError::KERNEL_NOT_FOUND, 'kernel' ) );
        $layout = \expLayoutsLayout::fetch( (int)$block->attribute( 'layout_id' ) );
        $mainLanguage = $layout ? (string)$layout->mainLanguageCode() : '';
        $language = isset( $Params['Language'] ) && is_string( $Params['Language'] ) ? trim( $Params['Language'] ) : '';
        $translating = $mainLanguage !== '' && $language !== '' && $language !== $mainLanguage;
        if ( $translating && ( !\expLayoutsBlockParameterTranslation::isValidLanguageCode( $language ) || !\eZContentLanguage::fetchByLocale( $language ) ) )
            return $this->viewResult( isset( $Result ) ? $Result : null,  $module->handleError( \eZError::KERNEL_NOT_FOUND, 'kernel' ) );
        // the block's parameters are the main-language texts of the row that is written, which is the row loaded here
        // (not the draft of its layout): a right limited by language needs that language, and $translating and the
        // check read it from the same place; a translation needs the right to its own language
        $allowed = $translating
            ? \expLayoutsLanguageAccess::canEdit( 'explayouts', $language )
            : \expLayoutsLanguageAccess::canEditRow( 'explayouts', $layout );
        if ( !$allowed )
            return $this->viewResult( isset( $Result ) ? $Result : null,  $module->handleError( \eZError::KERNEL_ACCESS_DENIED, 'kernel' ) );

        $handler = \expLayoutsBlockHandlerFactory::get( $block->attribute( 'definition_identifier' ) );
        $parameters = $handler ? $handler->getParameters() : array();
        $existingParams = array();
        foreach ( \expLayoutsBlockParameter::fetchByBlock( $blockId ) as $param )
        {
            $existingParams[$param->attribute( 'name' )] = $param->attribute( 'value' );
        }
        unset( $existingParams['_exp_fields'] ); // the copy of the display settings is not a parameter

        $blockInfo = \expLayoutsBlockHandlerFactory::getBlockInfo( $block->attribute( 'definition_identifier' ) );
        $hasCollection = isset( $blockInfo['has_collection'] ) && $blockInfo['has_collection'];
        $itemViewTypes = isset( $blockInfo['item_view_types'] ) && is_array( $blockInfo['item_view_types'] ) ? $blockInfo['item_view_types'] : array();

        $collection = false;
        if ( $hasCollection )
            $collection = \expLayoutsCollection::fetchByBlock( $blockId );

        $message = '';
        $error = '';

        if ( !$translating && $http->hasPostVariable( 'SaveBlock' ) )
        {
            // validated before anything is written: a view type of the block's definition (ViewTypes[]), text for
            // the name and every parameter (no arrays); a refused form saves nothing
            $viewTypes = isset( $blockInfo['view_types'] ) && is_array( $blockInfo['view_types'] ) ? $blockInfo['view_types'] : array( 'default' );
            $viewType = is_string( $http->postVariable( 'ViewType' ) ) ? trim( $http->postVariable( 'ViewType' ) ) : '';
            $name = $http->postVariable( 'Name' );
            $values = array();
            foreach ( $parameters as $parameterName => $definition )
            {
                $value = $http->hasPostVariable( 'Parameter_' . $parameterName ) ? $http->postVariable( 'Parameter_' . $parameterName ) : '';
                if ( !is_scalar( $value ) )
                {
                    $error = \ezpI18n::tr( 'design/admin/explayouts/block_edit', 'Invalid input.' );
                    break;
                }
                $values[$parameterName] = (string)$value;
            }
            if ( $error === '' && !in_array( $viewType, $viewTypes, true ) )
                $error = \ezpI18n::tr( 'design/admin/explayouts/block_edit', 'Unknown view type.' );
            if ( $error === '' && !is_string( $name ) )
                $error = \ezpI18n::tr( 'design/admin/explayouts/block_edit', 'Invalid input.' );

            // an item view type of the definition (the handler's list and ItemViewTypes[], every view type offers all
            // of them), '' for the view type's own, or the one the block already has; a form without the field keeps
            // the stored one. The frontend templates include the template named by it, so nothing else is stored.
            $storedItemViewType = (string)$block->attribute( 'item_view_type' );
            $itemViewType = $storedItemViewType;
            if ( $http->hasPostVariable( 'ItemViewType' ) )
                $itemViewType = is_string( $http->postVariable( 'ItemViewType' ) ) ? trim( $http->postVariable( 'ItemViewType' ) ) : false;
            if ( $error === '' && ( $itemViewType === false
                 || ( $itemViewType !== '' && $itemViewType !== $storedItemViewType && !isset( $itemViewTypes[$itemViewType] ) ) ) )
                $error = \ezpI18n::tr( 'design/admin/explayouts/block_edit', 'Unknown item view type.' );
        }

        if ( !$translating && $http->hasPostVariable( 'SaveBlock' ) && $error === '' )
        {
            $block->setAttribute( 'name', trim( $name ) );
            $block->setAttribute( 'view_type', $viewType );
            $block->setAttribute( 'item_view_type', $itemViewType );
            $block->store();

            foreach ( $values as $parameterName => $value )
                \expLayoutsBlockParameter::set( $blockId, $parameterName, $value );

            if ( $hasCollection && $http->hasPostVariable( 'CollectionType' ) )
            {
                if ( !$collection )
                {
                    $collection = \expLayoutsCollection::create( $blockId, trim( $http->postVariable( 'CollectionType' ) ) );
                    $collection->store();
                }
                $collection->setAttribute( 'collection_type', trim( $http->postVariable( 'CollectionType' ) ) );
                $collection->setAttribute( 'offset_value', (int)$http->postVariable( 'CollectionOffset' ) );
                $collection->setAttribute( 'limit_value', (int)$http->postVariable( 'CollectionLimit' ) );
                $collection->store();
            }

            $message = \ezpI18n::tr( 'design/admin/explayouts/block_edit', 'Block saved.' );
            $existingParams = array();
            foreach ( \expLayoutsBlockParameter::fetchByBlock( $blockId ) as $param )
            {
                $existingParams[$param->attribute( 'name' )] = $param->attribute( 'value' );
            }
            $collection = \expLayoutsCollection::fetchByBlock( $blockId );
        }

        if ( !$translating && $http->hasPostVariable( 'AddCollectionItem' ) && $hasCollection )
        {
            if ( !$collection )
            {
                $collection = \expLayoutsCollection::create( $blockId, 'manual' );
                $collection->store();
            }
            $nodeId = (int)$http->postVariable( 'CollectionNodeID' );
            if ( $nodeId > 0 )
            {
                $item = \expLayoutsCollectionItem::create( $collection->attribute( 'id' ), $nodeId );
                $item->store();
                $message = \ezpI18n::tr( 'design/admin/explayouts/block_edit', 'Item added to collection.' );
            }
            else
            {
                $error = \ezpI18n::tr( 'design/admin/explayouts/block_edit', 'Invalid Node ID.' );
            }
        }

        if ( !$translating && $http->hasPostVariable( 'RemoveCollectionItem' ) && $collection )
        {
            $itemId = (int)$http->postVariable( 'CollectionItemID' );
            $item = \expLayoutsCollectionItem::fetch( $itemId );
            if ( $item && (int)$item->attribute( 'collection_id' ) === (int)$collection->attribute( 'id' ) )
            {
                $item->remove();
                $message = \ezpI18n::tr( 'design/admin/explayouts/block_edit', 'Item removed from collection.' );
            }
        }

        $paths = array();
        if ( $translating && is_array( $blockInfo ) && isset( $blockInfo['translatable_parameters'] ) && is_array( $blockInfo['translatable_parameters'] ) )
            $paths = array_values( array_filter( $blockInfo['translatable_parameters'], 'is_string' ) );

        if ( $translating && $http->hasPostVariable( 'SaveTranslation' ) )
        {
            // validated before anything is written: only translatable names, a text for a parameter, a list of
            // texts for a field of a list parameter; a refused form saves nothing
            $posted = $http->hasPostVariable( 'Translation' ) ? $http->postVariable( 'Translation' ) : array();
            $prepared = array();
            if ( !is_array( $posted ) )
                $error = \ezpI18n::tr( 'design/admin/explayouts/block_edit', 'Invalid input.' );
            else
                foreach ( $posted as $path => $value )
                {
                    $stored = in_array( (string)$path, $paths, true )
                        ? self::translationValue( (string)$path, $value, count( self::listEntries( \expLayoutsTranslationStatus::mainValue( $blockId, (string)$path ), (string)$path ) ) )
                        : null;
                    if ( $stored === null )
                    {
                        $error = \ezpI18n::tr( 'design/admin/explayouts/block_edit', 'Invalid input.' );
                        break;
                    }
                    $prepared[(string)$path] = $stored;
                }
            if ( $error === '' )
            {
                // only what the user changed: an unchanged field keeps its stored hash, so an outdated one stays outdated
                $stored_rows = \expLayoutsBlockParameterTranslation::fetchByBlockAndLanguage( $blockId, $language );
                $db = \eZDB::instance();
                $db->begin();
                try
                {
                    foreach ( $prepared as $path => $stored )
                    {
                        $current = isset( $stored_rows[$path] ) ? (string)$stored_rows[$path]->attribute( 'value' ) : '';
                        if ( $stored === $current || ( strpos( $path, '.' ) !== false && json_decode( $stored, true ) === json_decode( $current, true ) ) )
                            continue;
                        \expLayoutsBlockParameterTranslation::set( $blockId, $path, $language, $stored,
                            \expLayoutsTranslationStatus::hashOf( \expLayoutsTranslationStatus::mainValue( $blockId, $path ) ) );
                    }
                    $db->commit();
                }
                catch ( \Throwable $e )
                {
                    $db->rollback();
                    throw $e;
                }
                $message = \ezpI18n::tr( 'design/admin/explayouts/block_edit', 'Translation saved.' );
            }
        }

        if ( $translating && $http->hasPostVariable( 'ConfirmTranslation' ) )
        {
            $path = $http->postVariable( 'ConfirmTranslation' );
            if ( !is_string( $path ) || !in_array( $path, $paths, true ) )
                $error = \ezpI18n::tr( 'design/admin/explayouts/block_edit', 'Invalid input.' );
            else if ( \expLayoutsTranslationStatus::confirm( $blockId, $path, $language ) )
                $message = \ezpI18n::tr( 'design/admin/explayouts/block_edit', 'Translation confirmed.' );
            else
                $error = \ezpI18n::tr( 'design/admin/explayouts/block_edit', 'There is no translation to confirm.' );
        }

        $translationFields = array();
        if ( $translating )
        {
            $rows = \expLayoutsBlockParameterTranslation::fetchByBlockAndLanguage( $blockId, $language );
            foreach ( $paths as $path )
            {
                $main = \expLayoutsTranslationStatus::mainValue( $blockId, $path );
                $row = isset( $rows[$path] ) ? $rows[$path] : null;
                $isList = strpos( $path, '.' ) !== false;
                $parameterName = $isList ? substr( $path, 0, strpos( $path, '.' ) ) : $path;
                $label = isset( $parameters[$parameterName]['name'] ) ? (string)$parameters[$parameterName]['name'] : $parameterName;
                $translationFields[] = array(
                    'name' => $path,
                    'label' => $isList ? $label . ' (' . substr( $path, strpos( $path, '.' ) + 1 ) . ')' : $label,
                    'type' => isset( $parameters[$parameterName]['type'] ) ? (string)$parameters[$parameterName]['type'] : 'string',
                    'is_list' => $isList,
                    'main' => $isList ? self::listEntries( $main, $path ) : (string)$main,
                    'value' => $isList ? self::translatedEntries( $row, count( self::listEntries( $main, $path ) ) ) : ( $row ? (string)$row->attribute( 'value' ) : '' ),
                    'status' => \expLayoutsTranslationStatus::fieldStatus( $main, $row ),
                );
            }
        }

        $languages = array();
        if ( $mainLanguage !== '' )
        {
            foreach ( \eZContentLanguage::fetchList() as $contentLanguage )
            {
                $locale = (string)$contentLanguage->attribute( 'locale' );
                $isMain = $locale === $mainLanguage;
                $status = $isMain ? null : \expLayoutsTranslationStatus::layoutStatus( $layout, (int)$layout->attribute( 'status' ), $locale );
                $languages[] = array(
                    'language' => $locale,
                    'is_main' => $isMain,
                    'is_current' => $translating ? $locale === $language : $isMain,
                    'status' => $status === null ? null : $status['status'],
                    'editable' => $isMain ? \expLayoutsLanguageAccess::canEditRow( 'explayouts', $layout ) : \expLayoutsLanguageAccess::canEdit( 'explayouts', $locale ),
                    'url' => 'explayouts/block_edit/' . $blockId . ( $isMain ? '' : '/(language)/' . $locale ),
                );
            }
        }

        $collectionItems = array();
        if ( $collection )
            $collectionItems = \expLayoutsCollectionItem::fetchByCollection( $collection->attribute( 'id' ) );

        $viewTypes = isset( $blockInfo['view_types'] ) ? $blockInfo['view_types'] : array( 'default' );

        \expLayoutsChangeEvents::edited( $layout );

        $tpl = \eZTemplate::factory();
        $tpl->setVariable( 'block', $block );
        $tpl->setVariable( 'parameters', $translating ? array() : $parameters );
        $tpl->setVariable( 'existing_params', $existingParams );
        $tpl->setVariable( 'view_types', $viewTypes );
        $tpl->setVariable( 'item_view_types', $itemViewTypes );
        $tpl->setVariable( 'has_collection', $hasCollection );
        $tpl->setVariable( 'collection', $collection );
        $tpl->setVariable( 'collection_items', $collectionItems );
        $tpl->setVariable( 'message', $message );
        $tpl->setVariable( 'error', $error );
        $tpl->setVariable( 'translating', $translating );
        $tpl->setVariable( 'language', $translating ? $language : $mainLanguage );
        $tpl->setVariable( 'languages', $languages );
        $tpl->setVariable( 'translation_fields', $translationFields );
        $tpl->setVariable( 'form_url', 'explayouts/block_edit/' . $blockId . ( $translating ? '/(language)/' . $language : '' ) );

        $Result = array();
        $Result['content'] = $tpl->fetch( 'design:explayouts/block_edit.tpl' );
        $Result['left_menu'] = 'design:parts/explayouts_ui/menu.tpl';
        $Result['path'] = array( array( 'url' => 'explayouts_ui/dashboard', 'text' => \ezpI18n::tr( 'explayouts/layout', 'Layouts' ) ),
                                 array( 'url' => false,
                                        'text' => \ezpI18n::tr( 'explayouts/block', 'Edit Block' ) ) );
        return $this->viewResult( isset( $Result ) ? $Result : null,  $Result );

        return $this->viewResult( isset( $Result ) ? $Result : null, null );
    }

    /**
     * The stored form of a posted translation: a text, or for "<list>.<field>" a JSON list of texts, one per main
     * item ('' when every entry is blank). Null for any other shape, or a list of another length than the main list.
     */
    private static function translationValue( string $path, $value, int $mainCount ): ?string
    {
        if ( strpos( $path, '.' ) === false )
            return is_scalar( $value ) ? (string)$value : null;
        if ( !is_array( $value ) || array_values( $value ) !== $value || count( $value ) !== $mainCount )
            return null;
        foreach ( $value as $entry )
        {
            if ( !is_scalar( $entry ) )
                return null;
        }
        $value = array_map( 'strval', $value );
        if ( trim( implode( '', $value ) ) === '' )
            return '';
        return json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
    }

    /** The main texts of the sub-field "<list>.<field>" of a list parameter, one per item. */
    private static function listEntries( ?string $mainValue, string $path ): array
    {
        $field = substr( $path, strpos( $path, '.' ) + 1 );
        $entries = array();
        foreach ( preg_split( '/\r\n|\r|\n/', (string)$mainValue ) as $line )
        {
            if ( trim( $line ) === '' )
                continue;
            $cells = explode( '|', $line, 2 );
            $entries[] = $field === 'title' ? $cells[0] : ( isset( $cells[1] ) ? $cells[1] : '' );
        }
        return $entries;
    }

    /** The stored translated entries of a list field, as many as the main list has items. */
    private static function translatedEntries( $row, int $count ): array
    {
        $stored = $row ? json_decode( (string)$row->attribute( 'value' ), true ) : array();
        $entries = array();
        for ( $i = 0; $i < $count; $i++ )
            $entries[] = is_array( $stored ) && isset( $stored[$i] ) && is_scalar( $stored[$i] ) ? (string)$stored[$i] : '';
        return $entries;
    }
}

}
