# Mail layouts

Exponential Layouts knows three groups of layouts:

| Group | Layout types | Used for |
|-------|--------------|----------|
| `site` | `[LayoutType_*]` without `Group=` (or with a value the layouts do not know) | pages of the site, chosen by the resolver |
| `admin` | `Group=admin` | the pages of the administration interface (`expLayoutsResolver::resolveAdmin()`) |
| `mail` | `Group=mail` | mails an extension renders from a layout; never a page |

A layout belongs to the group of its layout type. explayouts itself ships no mail layout type and no block for mail:
the extension that renders mails (cjw_newsletter, for its layout editions) declares them in its own
`settings/explayouts.ini.append.php`. Without such an extension nothing changes.

## What the group changes

- **Resolver.** `expLayoutsResolver::resolve()` only ever answers with a site layout (`isSiteLayout()`): a rule that
  names a mail layout is passed over as if it did not match, a `[ResolverSettings] DefaultLayout` that is a mail
  layout is not used, and a cached answer naming one is not used either.
- **Rule lists.** The rule list of the administration (`explayouts/rule_list`) and the editor API's rules mark a
  rule whose layout is a mail layout as not applied.
- **Layout types.** `expLayoutsLayoutType::getAvailableTypes()` still lists the site types only;
  `getAvailableTypes( 'mail' )` lists the mail types. `getGroup()` answers `site`, `admin` or `mail`; `isMailType()`
  tells a mail type.
- **Blocks.** A mail layout offers only the blocks that have a mail rendering; a site layout never offers a block
  made for mails only. The layout edit view of the administration (`explayouts/layout_edit`) and the editor API
  (explayouts_ui_api) both follow this, in what they offer and in what they accept.

## Declaring the blocks for mail

```ini
# settings/explayouts.ini.append.php of the extension that renders the mails

[LayoutType_mail_1_column]
Name=Mail, one column
Group=mail
Zones[]=main

[MailBlockSettings]
AvailableBlocks[]=text
AvailableBlocks[]=list
AvailableBlocks[]=my_mail_block

[MailBlock_text]
HtmlTemplate=design:myextension/mail/block/text.tpl
TextTemplate=design:myextension/mail/block_text/text.tpl

[MailBlock_list]
HtmlTemplate=design:myextension/mail/block/list.tpl
TextTemplate=design:myextension/mail/block_text/list.tpl
# only these view types of the list block are offered in mail layouts
ViewTypes[]=list
ViewTypes[]=grid

# a block that exists for mails only: never offered in a site or admin layout
[BlockDefinition_my_mail_block]
Name=My mail block
Handler=myMailBlockHandler
Group=mail
ViewTypes[]=default

[MailBlock_my_mail_block]
HtmlTemplate=design:myextension/mail/block/my_mail_block.tpl
TextTemplate=design:myextension/mail/block_text/my_mail_block.tpl
```

- `[MailBlockSettings] AvailableBlocks[]` is a list every extension adds to; write no reset line (`AvailableBlocks[]`
  alone) in an extension, or it empties what the extensions read before it added.
- A block counts as offered for mail only when it is listed **and** `[MailBlock_<identifier>]` names both
  `HtmlTemplate` and `TextTemplate`. A listed block without both is not offered. A block whose listing or templates
  are removed later has no mail rendering any more: the extension that renders the mail leaves it out (and should say
  so) instead of drawing it with its web template.
- `ViewTypes[]` of `[MailBlock_<identifier>]` keeps only view types the block has; without it, all of the block's
  view types are offered. "mail" is not a view type: the mail rendering is not something an editor chooses.
- Admin blocks (`Group=admin`) are never offered for mail, even when listed.
- The templates are the extension's own: mail-safe HTML (tables, inline styles, images with width and alternative
  text, absolute links; no script, form, iframe or external style sheet) and plain text. explayouts never draws a
  mail; it only tells which template draws which block.

## PHP

```php
<?php
expLayoutsLayoutType::GROUP_MAIL;                          // 'mail'
expLayoutsLayoutType::getGroup( $layoutType );             // 'site', 'admin' or 'mail'
expLayoutsLayoutType::isMailType( $layoutType );           // bool
expLayoutsLayoutType::getAvailableTypes( 'mail' );         // the mail layout types

expLayoutsBlockHandlerFactory::getMailBlocks();            // identifiers offered for mail, in settings order
expLayoutsBlockHandlerFactory::mailTemplates( 'text' );    // array( 'html' => 'design:...', 'text' => 'design:...' ) or false
expLayoutsBlockHandlerFactory::mailViewTypes( 'list' );    // view types offered in mail layouts
expLayoutsBlockHandlerFactory::blockGroup( 'text' );       // 'site', 'admin' or 'mail' ([BlockDefinition_*] Group=)
expLayoutsBlockHandlerFactory::blocksForGroup( 'mail' );   // the blocks a layout of the group offers
expLayoutsBlockHandlerFactory::allowedInGroup( 'text', 'mail' ); // whether a block may be added to such a layout

expLayoutsResolver::isSiteLayout( $layout );               // whether a layout may be drawn for a page
```

A renderer of mail layouts walks `expLayoutsRenderer::prepareLayout( $layout, 2 )` (the published state) and fetches,
per block, the templates `mailTemplates( $block['definition_identifier'] )` names; a block for which it answers false
is left out.

An extension that must also run with an older explayouts tests for the feature first:

```php
<?php
$mailLayouts = defined( 'expLayoutsLayoutType::GROUP_MAIL' )
    && method_exists( 'expLayoutsBlockHandlerFactory', 'mailTemplates' );
```

## Tests

Without the kernel, from the extension's directory:

```bash
php tests/explayoutslayouttypegrouptest.php
php tests/explayoutsmailblockstest.php
php tests/explayoutsresolvertest.php
php tests/explayoutsviewstest.php
```
