<?php
/**
 * The image of a content node, for the blocks that take an image_node parameter: the URL of the original alias of
 * its first image attribute that has a file, and the alternative text of that image. A URL stored in a block goes
 * stale when the image is replaced; the node id does not.
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
class expLayoutsImageNode
{
    /**
     * @param mixed $nodeId a node id, as a number or a numeric string
     * @return array|null array( 'url' => string, 'alt' => string ), null for a node that does not exist, that the viewer may not see, or that has no image
     */
    public static function resolve( $nodeId ): ?array
    {
        if ( !is_scalar( $nodeId ) || !ctype_digit( trim( (string)$nodeId ) ) || (int)$nodeId <= 0 )
            return null;
        $node = eZContentObjectTreeNode::fetch( (int)$nodeId );
        // Readable and visible to the viewer, as for the nodes of a collection
        $object = expLayoutsManualQueryHandler::isShownNode( $node ) ? $node->attribute( 'object' ) : null;
        if ( !$object instanceof eZContentObject )
            return null;
        $dataMap = $object->attribute( 'data_map' );
        if ( !is_array( $dataMap ) )
            return null;

        foreach ( $dataMap as $attribute )
        {
            if ( !is_object( $attribute ) || $attribute->attribute( 'data_type_string' ) !== 'ezimage' )
                continue;
            $image = $attribute->attribute( 'content' );
            if ( !is_object( $image ) || !method_exists( $image, 'attribute' ) )
                continue;
            $original = $image->attribute( 'original' );
            $url = is_array( $original ) && isset( $original['url'] ) ? (string)$original['url'] : '';
            if ( $url === '' )
                continue;
            // Alias URLs carry no leading slash, so an <img src> built from one would resolve against the page.
            if ( strpos( $url, '/' ) !== 0 && strpos( $url, 'http' ) !== 0 )
                $url = '/' . $url;
            return array( 'url' => $url, 'alt' => (string)$image->attribute( 'alternative_text' ) );
        }
        return null;
    }
}
