<?php
/**
 * The branch of the audit taxonomy of explayouts, registered in settings/audit.ini.append.php
 * ([AuditEventSettings] Branches[explayouts]): the write services of the layouts domain of expservices, and the
 * publish of a layout draft together with its page.
 *
 * @copyright Copyright CJW Network - Coolscreen.de, JAC Systeme GmbH, Webmanufaktur and Exponential Foundation. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */
class expLayoutsAuditBranch implements expAuditTaxonomyBranch
{
    public function events()
    {
        $events = array();
        foreach ( array(
            'createdraftfromplan' => 'Layout draft created from a page plan',
            'updatedraft' => 'Layout draft changed',
            'createdraftof' => 'Draft of a layout created',
            'attachtonode' => 'Layout draft attached to a node',
        ) as $method => $label )
        {
            // object = the layout written, actor = the caller
            $events['content.explayouts.service.' . $method] = array( 'label' => $label, 'severity' => 'notice', 'channel' => 'content', 'default' => 'on' );
        }
        // object = the layout published, actor = the user who published the content, x.content_object_id = the content
        $events['content.explayouts.publishwithcontent'] = array( 'label' => 'Layout published with its page', 'severity' => 'notice', 'channel' => 'content', 'default' => 'on' );
        return $events;
    }
}
