<?php
/**
 * explayouts/layout_history/<LayoutID>: the replaced versions of a layout (expLayoutsHistory), with a link to look at
 * each one and a button that makes it the draft.
 */

namespace Exponential\View\Extension\Explayouts\Explayouts
{

class LayoutHistory extends \Exponential\Runnable\ModuleView
{
    public function run( array $scope )
    {
        $Params = $scope['Params'];
        $module = $Params['Module'];
        $http = \eZHTTPTool::instance();
        $user = \eZUser::currentUser();

        $layout = \expLayoutsLayout::fetch( isset( $Params['LayoutID'] ) ? (int)$Params['LayoutID'] : 0 );
        if ( !$layout )
            return $this->viewResult( null, $module->handleError( \eZError::KERNEL_NOT_FOUND, 'kernel' ) );

        $identifier = (string)$layout->attribute( 'identifier' );
        $canRestore = $user->hasAccessTo( 'explayouts', 'edit' )['accessWord'] !== 'no'
            && \expLayoutsLanguageAccess::canEditLayout( 'explayouts', $layout );
        $message = '';
        $error = '';

        if ( $http->hasPostVariable( 'RestoreVersion' ) )
        {
            if ( !$canRestore )
                return $this->viewResult( null, $module->handleError( \eZError::KERNEL_ACCESS_DENIED, 'kernel' ) );
            $number = (int)$http->postVariable( 'Version' );
            $version = \expLayoutsHistory::version( $layout, $number );
            if ( !$version )
                $error = \ezpI18n::tr( 'explayouts/history', 'This version does not exist any more.' );
            else
            {
                try
                {
                    $layout = \expLayoutsHistory::restore( $version, $unlinked );
                    $message = \ezpI18n::tr( 'explayouts/history', 'Version %version is the draft of this layout now. The site shows it after you publish the draft.', null, array( '%version' => $number ) );
                    if ( $unlinked )
                        $message .= ' ' . \ezpI18n::tr( 'explayouts/history', 'The shared layout these zones were linked to is gone, so they are empty: %zones', null, array( '%zones' => implode( ', ', $unlinked ) ) );
                }
                catch ( \RuntimeException $e )
                {
                    $error = $e->getMessage();
                }
            }
        }

        $published = \expLayoutsLayout::fetchByIdentifier( $identifier, 2 );
        $draft = \expLayoutsLayout::fetchByIdentifier( $identifier, 1 );

        $tpl = \eZTemplate::factory();
        $tpl->setVariable( 'layout', $layout );
        $tpl->setVariable( 'published', $published );
        $tpl->setVariable( 'draft', $draft );
        $tpl->setVariable( 'versions', \expLayoutsHistory::versions( $layout ) );
        $tpl->setVariable( 'available', \expLayoutsHistory::isAvailable() );
        $tpl->setVariable( 'keep', \expLayoutsHistory::keepVersions() );
        $tpl->setVariable( 'can_restore', $canRestore && $published );
        $tpl->setVariable( 'preview_url', \expLayoutsHistory::previewUrl( $layout ) );
        $tpl->setVariable( 'published_url', $published ? str_replace( '(version)/', '', \expLayoutsHistory::previewUrl( $published ) ) : '' );
        $tpl->setVariable( 'message', $message );
        $tpl->setVariable( 'error', $error );

        $Result = array();
        $Result['content'] = $tpl->fetch( 'design:explayouts/layout_history.tpl' );
        $Result['left_menu'] = 'design:parts/explayouts_ui/menu.tpl';
        $Result['path'] = array(
            array( 'url' => 'explayouts/layout_list', 'text' => \ezpI18n::tr( 'explayouts/layout', 'Layouts' ) ),
            array( 'url' => false, 'text' => \ezpI18n::tr( 'explayouts/history', 'History' ) ) );
        return $this->viewResult( $Result, $Result );
    }
}

}
