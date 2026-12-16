<?php
/**
 * Listeners that are told once whenever a layout has been published, whichever way the publish took.
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
class expLayoutsPublishHooks
{
    /** @var callable[] */
    private static array $listeners = array();

    /** The listener is called with the published expLayoutsLayout. */
    static function addListener( callable $listener ): void
    {
        self::$listeners[] = $listener;
    }

    static function removeListeners(): void
    {
        self::$listeners = array();
    }

    static function published( expLayoutsLayout $layout ): void
    {
        foreach ( self::$listeners as $listener )
        {
            // one failing listener must not keep the later ones from hearing of the publish
            try
            {
                $listener( $layout );
            }
            catch ( \Throwable $e )
            {
                eZDebug::writeError( get_class( $e ) . ': ' . $e->getMessage(), __METHOD__ );
            }
        }
    }
}
