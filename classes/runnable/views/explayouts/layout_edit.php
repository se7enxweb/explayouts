<?php
/**
 * The code of extension/explayouts/modules/explayouts/layout_edit.php, moved into a class (#207 stage 1). The file extension/explayouts/modules/explayouts/layout_edit.php is one call to it.
 * Guide: doc/bc/6.0/cli_cronjob_view_abstractions.md
 */

namespace
{
if ( !function_exists( 'expLayoutEnsureZones' ) ) {
function expLayoutEnsureZones( $layout )
{
    $layoutType = $layout->attribute( 'layout_type' );
    if ( $layoutType === '' )
        return;

    $existing = array();
    foreach ( expLayoutsZone::fetchByLayout( $layout->attribute( 'id' ), $layout->attribute( 'status' ) ) as $zone )
    {
        $existing[$zone->attribute( 'identifier' )] = true;
    }

    $position = count( $existing );
    foreach ( expLayoutsLayoutType::getZones( $layoutType ) as $zoneIdentifier )
    {
        if ( isset( $existing[$zoneIdentifier] ) )
            continue;
        $zone = expLayoutsZone::create( $layout->attribute( 'id' ), $zoneIdentifier, $layout->attribute( 'status' ) );
        $zone->setAttribute( 'position', $position );
        $zone->store();
        $position++;
    }
}
}

if ( !function_exists( 'expLayoutDeleteBlock' ) ) {
function expLayoutDeleteBlock( $blockId )
{
    $block = expLayoutsBlock::fetch( $blockId );
    if ( !$block )
        return;

    $zoneId = (int)$block->attribute( 'zone_id' );
    foreach ( expLayoutsBlockParameter::fetchByBlock( $blockId ) as $param )
        $param->remove();
    $block->remove();

    expLayoutReorderBlocks( $zoneId );
}
}

if ( !function_exists( 'expLayoutReorderBlocks' ) ) {
function expLayoutReorderBlocks( $zoneId )
{
    $blocks = expLayoutsBlock::fetchByZone( $zoneId );
    if ( !is_array( $blocks ) )
        return;

    usort( $blocks, function( $a, $b )
    {
        return (int)$a->attribute( 'position' ) - (int)$b->attribute( 'position' );
    });

    $position = 0;
    foreach ( $blocks as $block )
    {
        $block->setAttribute( 'position', $position );
        $block->store();
        $position++;
    }
}
}
}

namespace Exponential\View\Extension\Explayouts\Explayouts
{

class LayoutEdit extends \Exponential\Runnable\ModuleView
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

        $layoutId = isset( $Params['LayoutID'] ) ? (int)$Params['LayoutID'] : 0;
        if ( $layoutId > 0 )
            $layout = \expLayoutsLayout::fetch( $layoutId );
        else
            $layout = \expLayoutsLayout::create( '' );

        if ( !$layout )
            return $this->viewResult( isset( $Result ) ? $Result : null,  $module->handleError( \eZError::KERNEL_NOT_FOUND, 'kernel' ) );
        // zones, blocks and publishing are changed in the layout's main language
        if ( !\expLayoutsLanguageAccess::canEditLayout( 'explayouts', $layout ) )
            return $this->viewResult( isset( $Result ) ? $Result : null,  $module->handleError( \eZError::KERNEL_ACCESS_DENIED, 'kernel' ) );

        $message = '';
        $error = '';




        if ( $http->hasPostVariable( 'SaveDraft' ) )
        {
            // a layout type of the settings (LayoutType_*) and text fields, else nothing is saved
            $layoutType = is_string( $http->postVariable( 'LayoutType' ) ) ? trim( $http->postVariable( 'LayoutType' ) ) : '';
            $identifier = $http->postVariable( 'Identifier' );
            $name = $http->postVariable( 'Name' );
            if ( \expLayoutsLayoutType::getTypeInfo( $layoutType ) === false )
                $error = \ezpI18n::tr( 'design/admin/explayouts/layout_edit', 'Unknown layout type.' );
            elseif ( !is_string( $identifier ) || !is_string( $name ) )
                $error = \ezpI18n::tr( 'design/admin/explayouts/layout_edit', 'Invalid input.' );
            else
            {
                $layout->setAttribute( 'identifier', trim( $identifier ) );
                $layout->setAttribute( 'name', trim( $name ) );
                $layout->setAttribute( 'layout_type', $layoutType );
                $layout->setAttribute( 'modified', time() );
                if ( (int)$layout->attribute( 'status' ) === 0 )
                    $layout->setAttribute( 'status', 1 );
                $layout->store();
                expLayoutEnsureZones( $layout );
                $message = \ezpI18n::tr( 'design/admin/explayouts/layout_edit', 'Draft saved.' );
            }
        }

        if ( $http->hasPostVariable( 'Publish' ) )
        {
            $layout->publish();
            expLayoutEnsureZones( $layout );
            // the resolver caches which layout a path gets, by layout id: the published layout must be looked up again
            \expLayoutsResolver::clearCache();
            $message = \ezpI18n::tr( 'design/admin/explayouts/layout_edit', 'Published.' );
        }

        if ( $http->hasPostVariable( 'AddZone' ) )
        {
            $zoneIdentifier = trim( $http->postVariable( 'ZoneIdentifier' ) );
            if ( $zoneIdentifier !== '' )
            {
                $zone = \expLayoutsZone::create( $layout->attribute( 'id' ), $zoneIdentifier, $layout->attribute( 'status' ) );
                $zone->store();
            }
        }

        if ( $http->hasPostVariable( 'DeleteZone' ) )
        {
            $deleteZoneId = (int)$http->postVariable( 'DeleteZoneID' );
            $zone = \expLayoutsZone::fetch( $deleteZoneId );
            if ( $zone && (int)$zone->attribute( 'layout_id' ) === (int)$layout->attribute( 'id' ) )
            {
                foreach ( \expLayoutsBlock::fetchByZone( $deleteZoneId ) as $block )
                {
                    expLayoutDeleteBlock( (int)$block->attribute( 'id' ) );
                }
                $zone->remove();
                $message = \ezpI18n::tr( 'design/admin/explayouts/layout_edit', 'Zone deleted.' );
            }
            else
            {
                $error = \ezpI18n::tr( 'design/admin/explayouts/layout_edit', 'Zone not found.' );
            }
        }

        if ( $http->hasPostVariable( 'AddBlock' ) )
        {
            $zoneId = (int)$http->postVariable( 'ZoneID' );
            $definition = is_string( $http->postVariable( 'DefinitionIdentifier' ) ) ? trim( $http->postVariable( 'DefinitionIdentifier' ) ) : '';
            // only a block of the settings (BlockDefinition_*): any other identifier made a block without a handler
            if ( $definition !== '' && \expLayoutsBlockHandlerFactory::getBlockInfo( $definition ) === false )
            {
                $error = \ezpI18n::tr( 'design/admin/explayouts/layout_edit', 'Unknown block type.' );
                $definition = '';
            }
            // a mail layout takes only blocks with a mail rendering, other layouts no mail-only block
            if ( $definition !== '' && !\expLayoutsBlockHandlerFactory::allowedInGroup( $definition,
                     \expLayoutsLayoutType::getGroup( $layout->attribute( 'layout_type' ) ) ) )
            {
                $error = \ezpI18n::tr( 'design/admin/explayouts/layout_edit', 'This block type is not offered in this layout.' );
                $definition = '';
            }
            if ( $zoneId > 0 && $definition !== '' )
            {
                $zone = \expLayoutsZone::fetch( $zoneId );
                if ( $zone && (int)$zone->attribute( 'layout_id' ) === (int)$layout->attribute( 'id' ) )
                {
                    $position = count( \expLayoutsBlock::fetchByZone( $zoneId, $layout->attribute( 'status' ) ) );
                    $block = \expLayoutsBlock::create( $zoneId, $layout->attribute( 'id' ), $definition, $definition );
                    $block->setAttribute( 'position', $position );
                    $block->store();
                }
            }
        }

        if ( $http->hasPostVariable( 'DeleteBlock' ) )
        {
            $deleteBlockId = (int)$http->postVariable( 'DeleteBlockID' );
            $block = \expLayoutsBlock::fetch( $deleteBlockId );
            if ( $block && (int)$block->attribute( 'layout_id' ) === (int)$layout->attribute( 'id' ) )
            {
                expLayoutDeleteBlock( $deleteBlockId );
                $message = \ezpI18n::tr( 'design/admin/explayouts/layout_edit', 'Block deleted.' );
            }
            else
            {
                $error = \ezpI18n::tr( 'design/admin/explayouts/layout_edit', 'Block not found.' );
            }
        }

        if ( $http->hasPostVariable( 'MoveBlockUp' ) || $http->hasPostVariable( 'MoveBlockDown' ) )
        {
            $moveBlockId = (int)$http->postVariable( 'MoveBlockID' );
            $block = \expLayoutsBlock::fetch( $moveBlockId );
            if ( $block && (int)$block->attribute( 'layout_id' ) === (int)$layout->attribute( 'id' ) )
            {
                $zoneId = (int)$block->attribute( 'zone_id' );
                $blocks = \expLayoutsBlock::fetchByZone( $zoneId, $layout->attribute( 'status' ) );
                usort( $blocks, function( $a, $b ) { return (int)$a->attribute( 'position' ) - (int)$b->attribute( 'position' ); } );
                $index = -1;
                foreach ( $blocks as $i => $b )
                {
                    if ( (int)$b->attribute( 'id' ) === $moveBlockId )
                    {
                        $index = $i;
                        break;
                    }
                }

                if ( $http->hasPostVariable( 'MoveBlockUp' ) && $index > 0 )
                {
                    $swap = $blocks[$index - 1];
                    $current = $blocks[$index];
                    $tmp = (int)$swap->attribute( 'position' );
                    $swap->setAttribute( 'position', (int)$current->attribute( 'position' ) );
                    $current->setAttribute( 'position', $tmp );
                    $swap->store();
                    $current->store();
                    $message = \ezpI18n::tr( 'design/admin/explayouts/layout_edit', 'Block moved up.' );
                }
                elseif ( $http->hasPostVariable( 'MoveBlockDown' ) && $index >= 0 && $index < count( $blocks ) - 1 )
                {
                    $swap = $blocks[$index + 1];
                    $current = $blocks[$index];
                    $tmp = (int)$swap->attribute( 'position' );
                    $swap->setAttribute( 'position', (int)$current->attribute( 'position' ) );
                    $current->setAttribute( 'position', $tmp );
                    $swap->store();
                    $current->store();
                    $message = \ezpI18n::tr( 'design/admin/explayouts/layout_edit', 'Block moved down.' );
                }
            }
            else
            {
                $error = \ezpI18n::tr( 'design/admin/explayouts/layout_edit', 'Block not found.' );
            }
        }

        if ( $http->hasPostVariable( 'MoveBlockToZone' ) )
        {
            $moveBlockId = (int)$http->postVariable( 'MoveBlockID' );
            $targetZoneId = (int)$http->postVariable( 'TargetZoneID' );
            $block = \expLayoutsBlock::fetch( $moveBlockId );
            $targetZone = \expLayoutsZone::fetch( $targetZoneId );
            if ( $block && $targetZone
                && (int)$block->attribute( 'layout_id' ) === (int)$layout->attribute( 'id' )
                && (int)$targetZone->attribute( 'layout_id' ) === (int)$layout->attribute( 'id' ) )
            {
                $oldZoneId = (int)$block->attribute( 'zone_id' );
                $newPosition = count( \expLayoutsBlock::fetchByZone( $targetZoneId, $layout->attribute( 'status' ) ) );
                $block->setAttribute( 'zone_id', $targetZoneId );
                $block->setAttribute( 'position', $newPosition );
                $block->store();
                expLayoutReorderBlocks( $oldZoneId );
                $message = \ezpI18n::tr( 'design/admin/explayouts/layout_edit', 'Block moved to zone.' );
            }
            else
            {
                $error = \ezpI18n::tr( 'design/admin/explayouts/layout_edit', 'Cannot move block.' );
            }
        }

        // publishing announces itself; every other form edits the row that is open, which may be the published one
        if ( !$http->hasPostVariable( 'Publish' ) )
            \expLayoutsChangeEvents::edited( $layout );

        $zones = \expLayoutsZone::fetchByLayout( $layout->attribute( 'id' ), $layout->attribute( 'status' ) );
        $zonesWithBlocks = array();
        foreach ( $zones as $zone )
        {
            $blocks = \expLayoutsBlock::fetchByZone( $zone->attribute( 'id' ), $layout->attribute( 'status' ) );
            usort( $blocks, function( $a, $b ) { return (int)$a->attribute( 'position' ) - (int)$b->attribute( 'position' ); } );
            $zonesWithBlocks[] = array(
                'zone' => $zone,
                'blocks' => $blocks,
            );
        }

        // the blocks and types of the layout's own group (site, admin or mail)
        $layoutGroup = \expLayoutsLayoutType::getGroup( $layout->attribute( 'layout_type' ) );
        $availableBlocks = \expLayoutsBlockHandlerFactory::blocksForGroup( $layoutGroup );
        $blockInfos = array();
        foreach ( $availableBlocks as $identifier )
        {
            $info = \expLayoutsBlockHandlerFactory::getBlockInfo( $identifier );
            if ( $info )
                $blockInfos[] = $info;
        }

        $tpl = \eZTemplate::factory();
        $tpl->setVariable( 'layout', $layout );
        $tpl->setVariable( 'zones', $zonesWithBlocks );
        $tpl->setVariable( 'available_blocks', $blockInfos );
        $tpl->setVariable( 'available_types', \expLayoutsLayoutType::getAvailableTypes( $layoutGroup ) );
        $tpl->setVariable( 'message', $message );
        $tpl->setVariable( 'error', $error );

        $Result = array();
        $Result['content'] = $tpl->fetch( 'design:explayouts/layout_edit.tpl' );
        $Result['left_menu'] = 'design:parts/explayouts_ui/menu.tpl';
        $Result['path'] = array( array( 'url' => 'explayouts_ui/dashboard', 'text' => \ezpI18n::tr( 'explayouts/layout', 'Layouts' ) ),
                                 array( 'url' => false,
                                        'text' => \ezpI18n::tr( 'explayouts/layout', 'Edit Layout' ) ) );
        return $this->viewResult( isset( $Result ) ? $Result : null,  $Result );

        return $this->viewResult( isset( $Result ) ? $Result : null, null );
    }
}

}
