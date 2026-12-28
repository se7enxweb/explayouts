<?php
/**
 * Listeners that are told once whenever a layout has been published, whichever way the publish took. Before them, the
 * rules waiting for the layout are activated (expLayoutsRuleActivation). Other extensions listen to the kernel event
 * explayouts/layout/change instead (expLayoutsChangeEvents), which also covers a removed layout.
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

    /**
     * A layout row was removed. When no other row (draft or published) keeps its identifier, the rules waiting for
     * that identifier stop waiting and its old versions are removed: the identifier is free again, and a new layout that takes it must not activate a
     * rule written for the removed one. Removing a draft while publishing it over its published layout keeps them.
     */
    static function deleted( expLayoutsLayout $layout ): void
    {
        if ( (int)$layout->attribute( 'status' ) === 2 )
            expLayoutsChangeEvents::layout( $layout, 'deleted' );
        try
        {
            $identifier = (string)$layout->attribute( 'identifier' );
            if ( $identifier === '' )
                return;
            foreach ( array( 1, 2 ) as $status )
            {
                $other = expLayoutsLayout::fetchByIdentifier( $identifier, $status );
                if ( $other instanceof expLayoutsLayout && (int)$other->attribute( 'id' ) !== (int)$layout->attribute( 'id' ) )
                    return;
            }
            foreach ( expLayoutsRuleActivation::waitingRules( $identifier ) as $rule )
            {
                $rule->setAttribute( 'activate_with_layout', '' );
                $rule->store();
            }
            // nor does it get the versions of the removed one
            expLayoutsHistory::removeByIdentifier( $identifier );
        }
        catch ( \Throwable $e )
        {
            eZDebug::writeError( get_class( $e ) . ': ' . $e->getMessage(), __METHOD__ );
        }
    }

    static function published( expLayoutsLayout $layout ): void
    {
        // rules waiting for this layout go live with it; a failure here must not undo the publish
        try
        {
            expLayoutsRuleActivation::activateFor( $layout );
        }
        catch ( \Throwable $e )
        {
            eZDebug::writeError( get_class( $e ) . ': ' . $e->getMessage(), __METHOD__ );
        }

        expLayoutsChangeEvents::layout( $layout, 'published' );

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
