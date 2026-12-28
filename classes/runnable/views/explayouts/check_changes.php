<?php
/**
 * The code of extension/explayouts/modules/explayouts/check_changes.php: the address another application calls after it
 * changed a layout, so that this server looks for the change now and not with the next visitor's request.
 *
 * The check itself runs at the start of every request (expLayoutsServerSync::check(), request/input), this one
 * included. The view therefore does nothing, takes nothing and says the same whether there was a change or not.
 */

namespace Exponential\View\Extension\Explayouts\Explayouts
{

class CheckChanges extends \Exponential\Runnable\ModuleView
{
    public function run( array $scope )
    {
        header( 'HTTP/1.1 204 No Content' );
        header( 'Cache-Control: no-store' );
        \eZExecution::cleanExit();
    }
}

}
