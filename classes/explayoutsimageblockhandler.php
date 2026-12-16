<?php
class expLayoutsImageBlockHandler implements expLayoutsBlockHandlerInterface
{
    public function getParameters()
    {
        return array(
            'image_url' => array(
                'name' => 'Image URL',
                'type' => 'string',
                'default' => '',
            ),
            'image_node' => array(
                'name' => 'Image (node ID)',
                'type' => 'string',
                'default' => '',
            ),
            'alt' => array(
                'name' => 'Alt text',
                'type' => 'string',
                'default' => '',
            ),
            'link' => array(
                'name' => 'Link URL',
                'type' => 'string',
                'default' => '',
            ),
        );
    }

    public function getValues( $block )
    {
        $params = is_array( $block ) && isset( $block['parameters'] ) ? $block['parameters'] : array();
        // A node's image replaces image_url; its alternative text is used unless the block has its own.
        $image = isset( $params['image_node'] ) ? expLayoutsImageNode::resolve( $params['image_node'] ) : null;
        if ( $image !== null )
        {
            $params['image_url'] = $image['url'];
            if ( !isset( $params['alt'] ) || trim( (string)$params['alt'] ) === '' )
                $params['alt'] = $image['alt'];
        }
        return array(
            'image_url' => isset( $params['image_url'] ) ? $params['image_url'] : '',
            'alt' => isset( $params['alt'] ) ? $params['alt'] : '',
            'link' => isset( $params['link'] ) ? expLayoutsSafeValue::url( $params['link'] ) : '',
        );
    }
}
