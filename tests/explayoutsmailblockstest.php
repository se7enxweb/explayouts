<?php
/**
 * The blocks of mail layouts (expLayoutsBlockHandlerFactory: getMailBlocks(), mailTemplates(), mailViewTypes(),
 * blockGroup(), blocksForGroup(), allowedInGroup()), without the kernel: eZINI is a stand-in that merges INI texts as
 * eZINI merges the settings of the extensions (tests/fixtures/inistandin.php), starting with explayouts' own
 * settings/explayouts.ini.append.php.
 *
 * Run directly with:
 *   php tests/explayoutsmailblockstest.php
 *
 *  MB-01 - explayouts itself offers no block for mail: [MailBlockSettings] has no active entry
 *  MB-02 - a block listed in [MailBlockSettings] AvailableBlocks[] with HtmlTemplate and TextTemplate in
 *          [MailBlock_<identifier>] is offered for mail, with its two templates; listed twice, offered once
 *  MB-03 - a listed block without both templates is not offered, and has no mail templates; nor has a block with
 *          templates that is not listed (its mail rendering was removed from the configuration)
 *  MB-04 - view types for mail: [MailBlock_<identifier>] ViewTypes[] (those of the block only), else the block's own
 *  MB-05 - a second settings fragment (another extension) adds a mail block; without it, the block is gone
 *  MB-06 - groups of blocks: Group=mail blocks are in no site or admin list, admin blocks in no site or mail list;
 *          allowedInGroup() refuses a mail-only block outside mail layouts and any block without mail rendering in one
 *
 * @license GPL-2.0-or-later
 */

$failures = 0;
function mbCheck( $ok, $message )
{
    global $failures;
    echo ( $ok ? 'PASS' : 'FAIL' ), ": $message\n";
    if ( !$ok )
        $failures++;
}

$root = dirname( __DIR__ );
require_once $root . '/tests/fixtures/inistandin.php';
require_once $root . '/classes/explayoutsblockhandlerfactory.php';

$own = file_get_contents( $root . '/settings/explayouts.ini.append.php' );

$mailExtension = '
[BlockSettings]
AvailableBlocks[]=mailnews
[BlockDefinition_mailnews]
Name=Mail news
Group=mail
ViewTypes[]=default

[MailBlockSettings]
AvailableBlocks[]=text
AvailableBlocks[]=list
AvailableBlocks[]=image
AvailableBlocks[]=text
AvailableBlocks[]=mailnews

[MailBlock_text]
HtmlTemplate=design:mail/block/text.tpl
TextTemplate=design:mail/block_text/text.tpl

[MailBlock_list]
HtmlTemplate=design:mail/block/list.tpl
TextTemplate=design:mail/block_text/list.tpl
ViewTypes[]=list
ViewTypes[]=grid
ViewTypes[]=no_such_view_type

[MailBlock_image]
HtmlTemplate=design:mail/block/image.tpl

[MailBlock_title]
HtmlTemplate=design:mail/block/title.tpl
TextTemplate=design:mail/block_text/title.tpl

[MailBlock_mailnews]
HtmlTemplate=design:mail/block/mailnews.tpl
TextTemplate=design:mail/block_text/mailnews.tpl
';

$secondExtension = '
[BlockSettings]
AvailableBlocks[]=ext_block
[BlockDefinition_ext_block]
Name=Extension block
[MailBlockSettings]
AvailableBlocks[]=ext_block
[MailBlock_ext_block]
HtmlTemplate=design:ext/mail/ext_block.tpl
TextTemplate=design:ext/mail_text/ext_block.tpl
';

$required = array( 'getMailBlocks', 'mailTemplates', 'mailViewTypes', 'blockGroup', 'blocksForGroup', 'allowedInGroup' );
$missing = array_values( array_filter( $required, function ( $m ) { return !method_exists( 'expLayoutsBlockHandlerFactory', $m ); } ) );
mbCheck( $missing === array(), 'the factory has ' . implode( ', ', $required ) . ( $missing ? ' (missing: ' . implode( ', ', $missing ) . ')' : '' ) );
if ( $missing )
{
    echo count( $missing ) . " methods missing\n";
    exit( 1 );
}

// MB-01
eZINI::load( array( $own ) );
mbCheck( expLayoutsBlockHandlerFactory::getMailBlocks() === array(), 'MB-01 explayouts alone offers no mail block' );
mbCheck( empty( eZINI::$merged['MailBlockSettings']['AvailableBlocks'] ), 'MB-01 no active entry under [MailBlockSettings]' );
mbCheck( strpos( $own, '#[MailBlock_' ) !== false, 'MB-01 the settings show a commented example of [MailBlock_<identifier>]' );

// MB-02
eZINI::load( array( $own, $mailExtension ) );
$mail = expLayoutsBlockHandlerFactory::getMailBlocks();
mbCheck( $mail === array( 'text', 'list', 'mailnews' ), 'MB-02 listed blocks with both templates, once each (' . implode( ',', $mail ) . ')' );
mbCheck( expLayoutsBlockHandlerFactory::mailTemplates( 'text' ) === array( 'html' => 'design:mail/block/text.tpl', 'text' => 'design:mail/block_text/text.tpl' ),
         'MB-02 mailTemplates() of the text block' );

// MB-03
mbCheck( !in_array( 'image', $mail, true ) && expLayoutsBlockHandlerFactory::mailTemplates( 'image' ) === false, 'MB-03 a block with one template is not offered' );
mbCheck( expLayoutsBlockHandlerFactory::mailTemplates( 'title' ) === false, 'MB-03 templates without a listing are no mail rendering' );
mbCheck( expLayoutsBlockHandlerFactory::mailTemplates( 'carousel' ) === false, 'MB-03 a web block has no mail rendering' );

// MB-04
mbCheck( expLayoutsBlockHandlerFactory::mailViewTypes( 'list' ) === array( 'list', 'grid' ),
         'MB-04 ViewTypes[] of [MailBlock_list], only those the block has (' . implode( ',', expLayoutsBlockHandlerFactory::mailViewTypes( 'list' ) ) . ')' );
$textViewTypes = expLayoutsBlockHandlerFactory::getBlockInfo( 'text' );
mbCheck( is_array( $textViewTypes ) && expLayoutsBlockHandlerFactory::mailViewTypes( 'text' ) === $textViewTypes['view_types'],
         'MB-04 without ViewTypes[] the block\'s own view types' );
mbCheck( expLayoutsBlockHandlerFactory::mailViewTypes( 'carousel' ) === array(), 'MB-04 a block without mail rendering has no mail view type' );

// MB-05
eZINI::load( array( $own, $mailExtension, $secondExtension ) );
mbCheck( in_array( 'ext_block', expLayoutsBlockHandlerFactory::getMailBlocks(), true ), 'MB-05 a second fragment adds its block' );
mbCheck( count( expLayoutsBlockHandlerFactory::getMailBlocks() ) === 4, 'MB-05 and keeps the others' );
eZINI::load( array( $own, $mailExtension ) );
mbCheck( !in_array( 'ext_block', expLayoutsBlockHandlerFactory::getMailBlocks(), true ), 'MB-05 without the extension the block is gone' );

// MB-06
eZINI::load( array( $own, $mailExtension ) );
mbCheck( expLayoutsBlockHandlerFactory::blockGroup( 'mailnews' ) === 'mail' && expLayoutsBlockHandlerFactory::blockGroup( 'admin_logo' ) === 'admin'
         && expLayoutsBlockHandlerFactory::blockGroup( 'text' ) === 'site', 'MB-06 blockGroup() of a mail, an admin and a site block' );
$site = expLayoutsBlockHandlerFactory::blocksForGroup( 'site' );
mbCheck( in_array( 'text', $site, true ) && !in_array( 'mailnews', $site, true ), 'MB-06 the site list has the web blocks, not the mail-only block' );
$adminInSite = array_filter( $site, function ( $id ) { return expLayoutsBlockHandlerFactory::blockGroup( $id ) !== 'site'; } );
mbCheck( $adminInSite === array(), 'MB-06 no admin or mail block in the site list' );
mbCheck( !in_array( 'mailnews', expLayoutsBlockHandlerFactory::blocksForGroup( 'admin' ), true ), 'MB-06 the admin list has no mail-only block' );
mbCheck( expLayoutsBlockHandlerFactory::blocksForGroup( 'mail' ) === expLayoutsBlockHandlerFactory::getMailBlocks(), 'MB-06 the mail list is getMailBlocks()' );
mbCheck( !expLayoutsBlockHandlerFactory::allowedInGroup( 'mailnews', 'site' ) && expLayoutsBlockHandlerFactory::allowedInGroup( 'mailnews', 'mail' ),
         'MB-06 a mail-only block only in mail layouts' );
mbCheck( !expLayoutsBlockHandlerFactory::allowedInGroup( 'carousel', 'mail' ) && expLayoutsBlockHandlerFactory::allowedInGroup( 'carousel', 'site' ),
         'MB-06 the carousel only outside mail layouts' );
mbCheck( !expLayoutsBlockHandlerFactory::allowedInGroup( 'admin_logo', 'mail' ), 'MB-06 an admin block never in a mail layout' );

echo $failures ? "$failures failed\n" : "all passed\n";
exit( $failures ? 1 : 0 );
