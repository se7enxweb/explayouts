<?php
/**
 * The code of extension/explayouts/modules/explayouts/layout_list.php, moved into a class (#207 stage 1). The file extension/explayouts/modules/explayouts/layout_list.php is one call to it.
 * Guide: doc/bc/6.0/cli_cronjob_view_abstractions.md
 */

namespace Exponential\View\Extension\Explayouts\Explayouts
{

class LayoutList extends \Exponential\Runnable\ModuleView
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

        if ( !\eZUser::currentUser()->hasAccessTo( 'explayouts', 'read' ) )
        {
            return $this->viewResult( isset( $Result ) ? $Result : null,  $module->handleError( \eZError::KERNEL_ACCESS_DENIED, 'kernel' ) );
        }

        $message = '';
        $error = '';

        if ( $http->hasPostVariable( 'DeleteLayout' ) )
        {
            $deleteId = (int)$http->postVariable( 'DeleteLayoutID' );
            $layout = \expLayoutsLayout::fetch( $deleteId );
            if ( !\expLayoutsLanguageAccess::canEditLayout( 'explayouts', $layout ) )
                return $this->viewResult( isset( $Result ) ? $Result : null,  $module->handleError( \eZError::KERNEL_ACCESS_DENIED, 'kernel' ) );
            if ( $layout )
            {
                $zones = \expLayoutsZone::fetchByLayout( $deleteId, $layout->attribute( 'status' ) );
                foreach ( $zones as $zone )
                {
                    $blocks = \expLayoutsBlock::fetchByZone( $zone->attribute( 'id' ), $layout->attribute( 'status' ) );
                    foreach ( $blocks as $block )
                    {
                        foreach ( \expLayoutsBlockParameter::fetchByBlock( $block->attribute( 'id' ) ) as $param )
                            $param->remove();
                        $block->remove();
                    }
                    $zone->remove();
                }
                $layout->remove();
                \expLayoutsPublishHooks::deleted( $layout );
                \expLayoutsResolver::clearCache();
                $message = \ezpI18n::tr( 'design/admin/explayouts/layout_list', 'Layout deleted.' );
            }
            else
            {
                $error = \ezpI18n::tr( 'design/admin/explayouts/layout_list', 'Layout not found.' );
            }
        }

        if ( $http->hasPostVariable( 'CopyLayout' ) )
        {
            $copyId = (int)$http->postVariable( 'CopyLayoutID' );
            $layout = \expLayoutsLayout::fetch( $copyId );
            // the copy keeps the main language of the layout
            if ( !\expLayoutsLanguageAccess::canEditLayout( 'explayouts', $layout ) )
                return $this->viewResult( isset( $Result ) ? $Result : null,  $module->handleError( \eZError::KERNEL_ACCESS_DENIED, 'kernel' ) );
            if ( $layout )
            {
                $newLayout = \expLayoutsLayout::create( $layout->attribute( 'identifier' ) . '_copy' );
                $newLayout->setAttribute( 'name', $layout->attribute( 'name' ) . ' (Copy)' );
                $newLayout->setAttribute( 'layout_type', $layout->attribute( 'layout_type' ) );
                $newLayout->setAttribute( 'main_language_code', (string)$layout->attribute( 'main_language_code' ) );
                \expLayoutsExtraFields::setDescription( $newLayout, \expLayoutsExtraFields::description( $layout ) );
                $newLayout->setAttribute( 'status', 1 );
                $newLayout->setAttribute( 'created', time() );
                $newLayout->setAttribute( 'modified', time() );
                $newLayout->store();

                $zoneMap = array();
                foreach ( \expLayoutsZone::fetchByLayout( $layout->attribute( 'id' ), $layout->attribute( 'status' ) ) as $zone )
                {
                    $newZone = \expLayoutsZone::create( $newLayout->attribute( 'id' ), $zone->attribute( 'identifier' ), 1 );
                    $newZone->setAttribute( 'position', $zone->attribute( 'position' ) );
                    $newZone->setAttribute( 'linked_layout_id', $zone->attribute( 'linked_layout_id' ) );
                    $newZone->setAttribute( 'linked_zone_identifier', $zone->attribute( 'linked_zone_identifier' ) );
                    $newZone->store();
                    $zoneMap[(int)$zone->attribute( 'id' )] = (int)$newZone->attribute( 'id' );
                }

                foreach ( \expLayoutsZone::fetchByLayout( $layout->attribute( 'id' ), $layout->attribute( 'status' ) ) as $zone )
                {
                    $zoneId = (int)$zone->attribute( 'id' );
                    $newZoneId = $zoneMap[$zoneId];
                    if ( class_exists( '\expLayoutsCoreBlockService' ) && method_exists( '\expLayoutsCoreBlockService', 'copyTree' ) )
                    {
                        // Each top-level block with everything it owns: parameters,
                        // collections with items and query, child blocks with theirs.
                        $blockService = new \expLayoutsCoreBlockService();
                        foreach ( \expLayoutsBlock::fetchByZone( $zoneId, $layout->attribute( 'status' ) ) as $block )
                        {
                            if ( (int)$block->attribute( 'parent_id' ) > 0 )
                                continue;
                            $blockService->copyTree( $block, $newZoneId, (int)$newLayout->attribute( 'id' ), 1, 0, '', (int)$block->attribute( 'position' ) );
                        }
                        continue;
                    }
                    foreach ( \expLayoutsBlock::fetchByZone( $zoneId, $layout->attribute( 'status' ) ) as $block )
                    {
                        $newBlock = \expLayoutsBlock::create( $newZoneId, $newLayout->attribute( 'id' ), $block->attribute( 'definition_identifier' ), $block->attribute( 'name' ) );
                        $newBlock->setAttribute( 'view_type', $block->attribute( 'view_type' ) );
                        $newBlock->setAttribute( 'position', $block->attribute( 'position' ) );
                        $newBlock->setAttribute( 'status', 1 );
                        \expLayoutsExtraFields::adopt( $block );
                        \expLayoutsExtraFields::apply( $newBlock, \expLayoutsExtraFields::ofBlock( $block ) );
                        $newBlock->store();

                        foreach ( \expLayoutsBlockParameter::fetchByBlock( $block->attribute( 'id' ) ) as $param )
                        {
                            \expLayoutsBlockParameter::set( $newBlock->attribute( 'id' ), $param->attribute( 'name' ), $param->attribute( 'value' ) );
                        }
                        \expLayoutsBlockParameterTranslation::copyByBlock( (int)$block->attribute( 'id' ), (int)$newBlock->attribute( 'id' ) );

                        $collection = \expLayoutsCollection::fetchByBlock( $block->attribute( 'id' ) );
                        if ( $collection )
                        {
                            $newCollection = \expLayoutsCollection::create( $newBlock->attribute( 'id' ), $collection->attribute( 'collection_type' ) );
                            $newCollection->setAttribute( 'offset_value', $collection->attribute( 'offset_value' ) );
                            $newCollection->setAttribute( 'limit_value', $collection->attribute( 'limit_value' ) );
                            $newCollection->store();

                            foreach ( \expLayoutsCollectionItem::fetchByCollection( $collection->attribute( 'id' ) ) as $item )
                            {
                                $newItem = \expLayoutsCollectionItem::create( $newCollection->attribute( 'id' ), $item->attribute( 'value_id' ), $item->attribute( 'value_type' ), $item->attribute( 'item_type' ) );
                                $newItem->setAttribute( 'position', $item->attribute( 'position' ) );
                                \expLayoutsExtraFields::applyItem( $newItem, \expLayoutsExtraFields::ofItem( $item ) );
                                $newItem->store();
                            }
                        }
                        \expLayoutsExtraFields::writeCopy( $newBlock );
                    }
                }

                $message = \ezpI18n::tr( 'design/admin/explayouts/layout_list', 'Layout copied.' );
            }
            else
            {
                $error = \ezpI18n::tr( 'design/admin/explayouts/layout_list', 'Layout not found.' );
            }
        }

        if ( \eZUser::currentUser()->hasAccessTo( 'explayouts', 'read' ) && $http->hasPostVariable( 'ExportLayout' ) )
        {
            $exportId = (int)$http->postVariable( 'ExportLayoutID' );
            $json = \expLayoutsExporter::exportLayout( $exportId );
            if ( $json !== false )
            {
                $filename = 'layout_' . $exportId . '_' . time() . '.json';
                header( 'Content-Type: application/json; charset=utf-8' );
                header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
                echo $json;
                \eZExecution::cleanExit();
            }
            else
            {
                $error = \ezpI18n::tr( 'design/admin/explayouts/layout_list', 'Layout not found for export.' );
            }
        }

        if ( $http->hasPostVariable( 'ImportLayout' ) )
        {
            // a file may bring any language: an edit right limited by language does not import
            if ( !\expLayoutsLanguageAccess::canEdit( 'explayouts', null ) )
                return $this->viewResult( isset( $Result ) ? $Result : null,  $module->handleError( \eZError::KERNEL_ACCESS_DENIED, 'kernel' ) );
            $json = $http->hasPostVariable( 'ImportJson' ) ? trim( $http->postVariable( 'ImportJson' ) ) : '';
            if ( $json !== '' )
            {
                $result = \expLayoutsImporter::importJson( $json );
                if ( isset( $result['error'] ) )
                    $error = $result['error'];
                else
                    return $this->viewResult( isset( $Result ) ? $Result : null,  $module->redirectTo( 'explayouts/layout_edit/' . (int)$result['layout_id'] ) );
            }
            else
            {
                $error = \ezpI18n::tr( 'design/admin/explayouts/layout_list', 'No JSON provided.' );
            }
        }

        $layoutService = new \expLayoutsCoreLayoutService();
        $layouts = $layoutService->listAll();

        $tpl = \eZTemplate::factory();
        $tpl->setVariable( 'layouts', $layouts );
        $tpl->setVariable( 'message', $message );
        $tpl->setVariable( 'error', $error );

        $Result = array();
        $Result['content'] = $tpl->fetch( 'design:explayouts/layout_list.tpl' );
        $Result['left_menu'] = 'design:parts/explayouts_ui/menu.tpl';
        $Result['path'] = array( array( 'url' => false,
                                        'text' => \ezpI18n::tr( 'explayouts/layout', 'Layouts' ) ) );
        return $this->viewResult( isset( $Result ) ? $Result : null,  $Result );

        return $this->viewResult( isset( $Result ) ? $Result : null, null );
    }
}

}
