# Using explayouts

## Resolving a layout in PHP

```php
<?php
// Resolve the layout for the current request URI (falls back to
// ResolverSettings/DefaultLayout from explayouts.ini):
$layout = expLayoutsResolver::resolve();

// Or resolve for an explicit path:
$layout = expLayoutsResolver::resolve( 'about-us/team' );

if ( $layout instanceof expLayoutsLayout )
{
    // Prepare the full zone/block tree for rendering (status 2 = published)
    $prepared = expLayoutsRenderer::prepareLayout( $layout, 2 );
    // $prepared is an array: id, identifier, name, layout_type,
    // zones (each with blocks), block_count
}
```

### The resolver cache

Each answer is kept in `var/<site>/cache/explayouts/resolver/<md5 of path|siteaccess>.php` for
`[ResolverSettings] CacheTTL` seconds (default 3600; "no rule matched" and the default layout at most 300). An answer
that depends on a `query_parameter` condition of a rule naming the page is not cached; one that depends on a `time`
condition expires at the condition's next start or end (`changes` in the entry), and when that comes within the page
cache's `[HttpCacheSettings] MaxAge` the page is kept out of the page caches, so the switch shows on time.
`expLayoutsResolver::clearCache()` removes every entry and bumps the admin generation; publishing a layout and
changing a rule run it. Deleting the directory by hand clears it as well.

A process also remembers the entries it read or wrote, for the rest of its life when the server keeps it for many
requests (Exponential Velocity with `ForkPerRequest=disabled`). That copy is checked against the file once per request
(`$_SERVER['REQUEST_TIME_FLOAT']` tells requests apart), with one `stat()` and no database query: an entry whose file
was deleted, rewritten by another process or has passed its TTL is not used, so a clear made by Apache, another worker
or the command line reaches every server on the next request, without a restart.

## Resolving a layout in templates

The extension registers fetch functions on the `explayouts` module:

```smarty
{* By node *}
{def $layout = fetch( 'explayouts', 'resolve_layout_for_node',
                      hash( 'node_id', $module_result.content_info.node_id ) )}

{* By path (current request when path is omitted) *}
{def $layout2 = fetch( 'explayouts', 'resolve_layout', hash() )}

{* By identifier *}
{def $layout3 = fetch( 'explayouts', 'layout', hash( 'identifier', 'homepage' ) )}

{* Rules that map to a node *}
{def $rules = fetch( 'explayouts', 'rules_for_node',
                     hash( 'node_id', $module_result.content_info.node_id ) )}
```

Layout rendering templates live under `design/standard/templates/explayouts/` (`layout.tpl`, `zone.tpl`, and per-type templates in `layouts/`, e.g. `2_column.tpl`). `design/standard/templates/pagelayout.tpl` shows a complete integration: resolve the layout for the current node/path, then include `explayouts/layout.tpl` with the prepared layout.

## Working with value objects

```php
<?php
$layout = expLayoutsLayout::fetch( $layoutId );
$layout = expLayoutsLayout::fetchByIdentifier( 'homepage', 2 );

$zones  = expLayoutsZone::fetchByLayout( $layout->attribute( 'id' ), 2 );
$blocks = expLayoutsBlock::fetchByZone( $zones[0]->attribute( 'id' ), 2 );
// Pass null as status to fetch drafts and published rows together:
$allZones = expLayoutsZone::fetchByLayout( $layout->attribute( 'id' ), null );
```

## Block handlers

Block definitions come from `explayouts.ini`:

```php
<?php
$handler = expLayoutsBlockHandlerFactory::get( 'text' );   // expLayoutsTextBlockHandler
$params  = $handler->getParameters();          // parameter definitions
$values  = $handler->getValues( $blockArray ); // values for the view template

$available = expLayoutsBlockHandlerFactory::getAvailableBlocks();
$info      = expLayoutsBlockHandlerFactory::getBlockInfo( 'list' );
// $info: identifier, name, content_parameters, view_types, view_type_names, item_view_types,
//        has_collection, is_container, placeholders, category
$items     = expLayoutsBlockHandlerFactory::itemViewTypes( 'list' ); // item view type => label
```

### Item view types

A block with items (a list, a grid, a gallery) draws each item in an *item view type*: `standard`, `card`, `line`,
`zigzag` ... The editor offers them in the "Item view type" select of the layout editor and of the administration's
block edit form, and the design draws the item with `content/views/<item view type>.tpl` (or its own block template
reads `$block.item_view_type`). An empty item view type is the default of the view type: the design decides.

The list of a definition comes from two places, in this order:

1. the handler's own list in code, `getItemViewTypes()`, when the handler has one (every handler based on
   `expLayoutsAbstractContentBlockHandler`: standard, standard_with_intro, overlay, card, card_with_intro, line, mini,
   listitem, listitem_with_intro);
2. `ItemViewTypes[<item view type>]=<label>` of `[BlockDefinition_<identifier>]` in `explayouts.ini`.
   `ItemViewTypes[]=<item view type>` is read with the identifier as its label; a configured entry replaces the
   handler's label of the same identifier.

A design that draws more item views adds them in its settings, with no code:

```ini
# extension/mytheme/settings/siteaccess/mysite/explayouts.ini.append.php
[BlockDefinition_list]
ItemViewTypes[tile]=Tile
ItemViewTypes[timeline]=Timeline

[BlockDefinition_gallery]
ItemViewTypes[]=polaroid
```

Item view types are an axis of their own: every view type of the definition offers all of them, and whether a design
draws a combination is up to the design. explayouts itself adds `zigzag` and `accordion` to the list block, the item
views of its `list_zigzag` and `list_accordion` view types. A definition whose handler has no list and whose settings
add none has no item view type, and the editors show no select for it.

A design whose view types each draw their own item views limits them per view type, as Netgen Layouts lists
`item_view_types` per view type: `ViewTypeItemViewTypes[<view type>]=<item view type>,<item view type>,...`. The layout
editor then offers a view type only the ones listed (a view type without an entry still offers all), and hides the
select when only one is left, choosing that one; a stored item view type the view type does not list is replaced by
the first listed one when the block is saved.

```ini
[BlockDefinition_gallery]
ItemViewTypes[carousel]=Carousel
ViewTypeItemViewTypes[carousel]=carousel
ViewTypeItemViewTypes[sushi_bar]=standard_with_intro,overlay,line
```

`HiddenViewTypes[]=<view type>` of a definition leaves view types out that another settings file adds but the design
does not draw (explayouts' `gallery` and `sushi_bar` of the gallery blocks in a design without templates for them). A
reset line of `ViewTypes[]` in a siteaccess does not do it: explayouts' own settings are read after a siteaccess's.
A block stored with a hidden view type keeps it; hiding every view type of a definition hides none.

`SiteDesigns[]=<design>` of a definition offers the block only in a siteaccess whose design list (`SiteDesign` and
`AdditionalSiteDesignList[]` of `[DesignSettings]` in site.ini) names one of these designs. It is for a block that only
one design draws: its extension adds the block to `AvailableBlocks[]` in its global settings, and the layout editor,
the plan checks and the layout services offer it only on the sites of that design, whatever their siteaccesses are
called, so another design never gets a block it has no template for. The editor asks the siteaccess it previews in.
Without `SiteDesigns[]`, or with an empty list, a block is offered everywhere; an administration (a `SiteDesign` that
begins with `admin`) offers every block.

```ini
[BlockDefinition_product_highlight]
SiteDesigns[]=media
```

`HiddenParameters[]=<parameter>` of a definition leaves a parameter out of the layout editor's forms, for a design
whose templates do not read it (the gallery block's `image_attribute` and `thumbnail_size`, where the design draws
its items with its own item view templates). The parameter keeps the value stored for it, or its default.
`ViewTypeHiddenParameters[<view type>]=<parameter>,<parameter>,...` does the same for one view type, as Netgen Layouts'
`valid_parameters` per view type: the editor hides those parameters while that view type is selected.

The block edit views and the layout editor's API store only an item view type of the definition, none, or the one the
block already has (a stored one the list no longer offers stays as it is until an editor picks another): the frontend
templates include the template named by it.

#### The settings of the site in the administration

The layout editor runs in the administration, but the blocks it edits are drawn by a site, and a design keeps the block
settings it adds (`ViewTypes[]`, `ItemViewTypes[]`, `AvailableBlocks[]`) in that site's siteaccess settings.
`expLayoutsBlockHandlerFactory::useSiteAccess( $siteAccess )` makes the factory read `explayouts.ini` of that
siteaccess for the rest of the request; `settings()` returns the file it reads, and `useSiteAccess( false )` goes back
to the current siteaccess. The layout editor (`explayouts_ui_api`) calls it with the siteaccess it previews in, so
what it offers, accepts and previews are the same.

Which siteaccess that is depends on the layout, as an administration may serve several sites:
`expLayoutsPreviewSiteAccess::resolveForLayout( $layoutId )` takes, in this order, the first that is public and uses
the administration's database:

1. the siteaccesses named by the siteaccess conditions of the layout's enabled rules,
2. without such a condition, for the node and subtree targets of those rules, the siteaccesses whose `content.ini`
   `[NodeSettings] RootNode` lies deepest above the node,
3. the preview siteaccess of the administration (`expLayoutsPreviewSiteAccess::resolve()`: `[PreviewSettings]
   SiteAccess`, else `FrontSiteAccess`, `RelatedSiteAccessList[]`, `DefaultAccess`), for a layout without rules.

Of several in 1 or 2, such as a site in two languages on one root node, the one whose `ContentObjectLocale` is the
administration's comes first.

### Images in an installation served from a sub path

Image aliases are stored relative to the web root (`var/<site>/storage/images/...`). The gallery blocks and the
carousel write them with `expLayoutsSafeValue::webRootUrl()`, as the template operator `ezroot('no')` does: with the
web root of an installation served from a sub path in front (`/sub/path/var/...`), or the address of the cluster's
file server where one is configured. Your own block handlers should do the same with every file URL they give a
template.

## Dynamic collection queries

Blocks with `HasCollection=1` attach a collection. Dynamic collections run a query handler:

```php
<?php
$queryHandler = expLayoutsQueryHandlerFactory::get( 'children' ); // expLayoutsChildrenQueryHandler
$queries = expLayoutsQueryHandlerFactory::getAvailableQueries();
// children, parent, subtree, siblings, latest, random, manual,
// exp_content_relation_list, exp_content_reverse_relation_list, exp_content_tags
```

## Layout types

```php
<?php
$types = expLayoutsLayoutType::getAvailableTypes();
$info  = expLayoutsLayoutType::getTypeInfo( '2_column' );
$zones = expLayoutsLayoutType::getZones( '2_column' );   // e.g. array( 'left', 'right' )
```

Shipped layout types: `1_column`, `2_column`, `3_column`, `4_column`, `hero`, `sidebar_left`, `sidebar_right`, `featured`, `mosaic`.

## Import / export

```php
<?php
$exporter = new expLayoutsExporter();
$importer = new expLayoutsImporter();
```

Used by the transfer endpoints of `explayouts_ui_api` and the Import screen in `explayouts_ui`.

## Admin screens

- Admin module views: `/explayouts/dashboard`, `/explayouts/layout_list`, `/explayouts/layout_edit`, `/explayouts/layout_history`, `/explayouts/block_edit`, `/explayouts/rule_list`, `/explayouts/rule_edit`, `/explayouts/preview`, `/explayouts/setup`, `/explayouts/template_editor`.
- The "Layouts" tab on the admin content node view shows layouts and rules for the node (template `design/admin/templates/tabs/explayouts.tpl`).
- The template editor (`/explayouts/template_editor`, and `/explayouts_ui/template_editor` of `explayouts_ui`) lists, reads and writes only the `.tpl` files inside `explayouts.ini` `[TemplateEditorSettings] AllowedTemplateRoots[]`. Shipped are the folders of the layout type and block templates (`extension/explayouts/design/standard/templates/explayouts/{layouts,block,tpl_block}`); an empty list allows nothing. Do not add `design` or `extension` as a whole: whoever may open the editor could then change the administration's page layout. A site design that overrides layout templates adds its own folder in `settings/override/explayouts.ini.append.php`.
- The editor creates a template that does not exist yet only with `AllowNewTemplates=enabled` (its New button is shown only then). Before a template is overwritten, its previous version is copied to `<var directory>/explayouts/template_backup/<path>`. That is one generation: the next save replaces it. No `.tpl.bak` is written next to the template. The var directory must not be served by the web server; the `.htaccess_root` shipped with Exponential serves only listed storage and cache paths below `var/` and sends everything else to `index.php`. A symbolic link inside a root is never listed as editable, read or written. Existing `*.tpl.bak` files from earlier versions can be deleted.

## Layout history

A publish that replaces the published layout keeps the replaced version. **History** in the layout lists and in the
layout editor shows the versions of a layout, newest first, with the time each was published and replaced. **View**
draws one as the page preview does; **Restore as draft** makes it the draft of the layout, in place of the draft there
is, after a question. The site shows a restored version when that draft is published, which in turn keeps the version
it replaces.

`explayouts.ini [HistorySettings] KeepVersions` is how many versions of each layout are kept, 10 by default. The oldest
are removed after a publish; when that fails, the publish stands and the next one removes them. 0 keeps none.

What a version holds: the layout row, its zones with their links, blocks, parameters, translations, collections, items
and queries. What it does not hold: the contents the blocks show, the shared layouts its zones link to and the rules.
**View** and a restored draft use those as they are today. Restoring keeps the name of the published layout and whether
it is shared, and a zone whose shared layout is gone comes back empty, which the message says. A version belongs to the
layout by its identifier and creation time: a layout whose identifier is changed starts a history of its own, and the
versions of a layout go when its last row is deleted.

A version made before `updatecomponentblockidentifiers.php` or `updatelinklocationreferences.php` ran holds the old
names; run the script again after restoring one.

The versions are rows of `explayouts_layout_version`, not of `explayouts_layout`, so nothing that reads the layout
tables finds them: lists, rules, the resolver, exports, and other programs on the same database.

| column | |
| --- | --- |
| `layout_identifier`, `layout_created` | the layout: `identifier` and `created` of its row, which its draft and every publish keep |
| `version` | 1, 2, 3 ... for each identifier (unique together) |
| `layout_id`, `name` | id and name of the replaced published row |
| `published`, `archived` | when the version went live (`modified` of the row) and when it was replaced |
| `data` | the content as JSON: `format` (1), `layout` (row), `zones`, `blocks`, `block_parameters`, `block_translations`, `collections`, `items`, `queries` (rows). Rows have every column of their table and the original ids; a value is a string or null |

A reader refuses a `format` it does not know. In PHP: `expLayoutsHistory::versions( $layout )`, `version( $layout, $n )`,
`restore( $version )`, `prepare( $version )` (for `design:explayouts/layout.tpl`). A program that publishes on its own
calls `expLayoutsHistory::lock( $publishedId )` and `keep( $published )` in the transaction of its publish, before it
changes the published layout, and `prune( $published )` after the commit.

## Visibility, page cache and languages of a block

Since 1.6 the tables have a place for settings that Exponential Platform keeps for a layout, a block and an item of a
collection, and the site obeys them. They are edited in the layout editor: a block on its Design tab, an item of a
manual collection with "View type and visibility" in its menu, name and description with a click on the layout's name.

| table | column | |
| --- | --- | --- |
| `explayouts_layout` | `description` | text for editors, not shown on the site |
| `explayouts_block` | `config` | JSON, see below |
| `explayouts_block` | `always_available` | 1: a language without translations of the block follows `MissingTranslation`; 0: the block is hidden there |
| `explayouts_block` | `translatable` | 1; 0: the text of the main language is shown in every language |
| `explayouts_collection_item` | `view_type` | item view type of this item, '' for the block's |
| `explayouts_collection_item` | `config` | JSON, only `visibility` |

```json
{ "visibility": { "visibility_status": "visible|hidden|scheduled",
                  "visible_from": { "datetime": "2027-01-01 08:00:00.000000", "timezone": "Europe/Berlin" }, "visible_to": null },
  "http_cache": { "use_http_cache": true, "shared_max_age": 300 } }
```

A key that is missing is the default; keys the extension does not know are kept. `visible_to` is the last moment
something is shown.

**A scheduled block or item changes the page at its time.** The page is kept in the caches no longer than until the
next change (`expCacheUntil`, Exponential 6.0.15): the content view cache, the template blocks, the HTTP cache and the
headers for proxies. Before 6.0.15 only shared page caches are limited; the content view cache and the cached template
blocks of a pagelayout do not follow there and have to be cleared by hand. A copy in a visitor's browser, or in a proxy
that ignores the headers, does not follow either.

**The page cache settings count for the whole page.** Exponential caches pages, not single blocks: "Do not cache the
whole page" has every page with the block built for every visitor. Only that explicit choice (`use_http_cache` is
`false`) does so, never a missing or wrong value. A lifetime below `explayouts.ini [ExtraFieldSettings]
MinimumLifetime` (60 seconds) is raised to it.

Not covered: the view types Exponential Platform keeps for the slots of a dynamic collection; items picked for a
position of a dynamic collection obey their settings, but the layout editor does not offer them; the forms of the
classic administration do not have the settings, and keep them. Of the theme's block templates, `list` and its grids,
the gallery's slider and sushi bar and the product highlight draw the view type of an item; another template that
shall do so reads `$block.values.item_views[<index>]` (`view`, `label`, `with_intro`).

### Several web servers during the update

Servers can be updated one after the other. A server with older code shows a hidden block, because it does not know
the columns, but what it publishes loses no setting: as long as `[ExtraFieldSettings] OlderServers` is `enabled`, the
settings of a block and its items are also written as the block parameter `_exp_fields`, which older code copies with
the other parameters. No form, template or preview shows it; an export made by an older server carries it, and an
import here reads it. Only blocks with settings have one.

The columns always win. The copy is read only for a row whose `config` is NULL: code that knows the columns writes at
least `{}`, so NULL says that older code wrote the row. One thing is not kept: a description that was changed in a
draft which an older server then publishes; the published layout keeps the description it had.

When every server has the new version, the copies can go: set `OlderServers=disabled`, clear the INI cache on all
servers and run `php extension/explayouts/bin/php/upgrade.php --remove-copies` (with `--dry-run` it only counts). It
first moves settings that are only in a copy into the columns, and refuses while `OlderServers` is enabled.

In PHP: `expLayoutsExtraFields::ofBlock( $block )`, `setBlock( $block, $settings )`, `ofItem()`, `applyItem()`,
`description()`, `setDescription()`.

## The Exp Layouts panel of the debug bar

With Exponential 6.0.15 or later the Exp Debug bar has an **Exp Layouts** tab on public pages, for users who may edit
layouts (`explayouts_ui/edit`); the bar also shows to anonymous visitors when `DebugByIP` matches, and they do not
get it. Its chip in the summary names the layout of the page (`Layout: Landing Page / Home`). The tab shows:

- the layout (name, identifier, id, type) and what chose it: a rule, the resolver cache, the default layout
  (`[ResolverSettings] DefaultLayout`) or nothing, with the path and the siteaccess;
- links to edit the layout and the rule in the administration, to the rule list, and to the page with
  `?expl_debug=1`, the overlay that lists the blocks found in the page;
- every zone with its blocks in order, nested blocks under their parent, linked zones with their source, each block
  with a link to edit it;
- the blocks available for site layouts (`[BlockSettings] AvailableBlocks[]`) with name, category and views.

The panel reads what `expLayoutsResolver::resolve()` answered for the page (`pageResolution()`: the request's path,
else the URL alias of the page's node; the layouts a page resolves for other nodes are not the page's) and how
`expLayoutsRenderer::prepareLayout()` prepared that layout (`prepared()`). Its own queries are the page's node, when
the request's path is not what the page resolved, and the layout's name when the layout was resolved but not
rendered. It is registered in
`settings/debugbar.ini.append.php`; older kernels ignore that file. The links go to
`explayouts.ini [DebugBarSettings] AdminURL` when it is set (an administration on its own host), else to the site's
directory followed by the first plain name of `[AdminLayoutSettings] SiteAccessMatch[]` (`/admin`).

## CLI

Helper scripts under `bin/php/`. Each runs on its own, through `./console ext:explayouts:<name>` or `php`, and
through `bin/php/ezexec.php`; `-s <siteaccess>` chooses the siteaccess. For example:

```bash
./console ext:explayouts:layout_list
./console ext:explayouts:block_list <layout_id>
php extension/explayouts/bin/php/layout_list.php
php extension/explayouts/bin/php/layout_publish.php
php extension/explayouts/bin/php/diagnose.php
php extension/explayouts/bin/php/updatecomponentblockidentifiers.php --dry-run
php extension/explayouts/bin/php/updatelinklocationreferences.php --dry-run
```

## Upgrading: the component block identifiers

The content component blocks (hero, features, about, logos, quote, lead) are
`exp_component_<type>`. Up to 1.4.9 they were `ibexa_component_<type>`. After
upgrading, rename the blocks already stored, once, from the installation's root:

```bash
php extension/explayouts/bin/php/updatecomponentblockidentifiers.php --dry-run
php extension/explayouts/bin/php/updatelinklocationreferences.php --dry-run
php extension/explayouts/bin/php/updatecomponentblockidentifiers.php
php bin/php/ezcache.php --clear-id=content,template-block --allow-root-user
```

It renames the blocks in every status (published, draft, archived), works on
every database Exponential supports, and changes nothing when run again. Add
`-s <siteaccess>` where the database is set per siteaccess.

Until it has run, a block stored under the old name still finds its
definition (`expLayoutsBlockHandlerFactory::currentIdentifier()`), and a theme
that includes `explayouts/block/<identifier>.tpl` can map the name the same
way. The admin's Components page lists component usages by the new names, so
it shows them once the blocks are renamed. A theme with its own
`ibexa_component_<type>.tpl` templates renames them to
`exp_component_<type>.tpl`.

## Upgrading: the block link references

A block link that names a node is stored as `exp-remote-location://<remote id>`:
remote ids come with the content, while node ids are handed out at install
time, so the link resolves to the same node on every installation. Up to 1.4.9
such links were stored as `ibexa-location://<id>`, an id of the reference
installation. Convert them once after upgrading:

```bash
php extension/explayouts/bin/php/updatelinklocationreferences.php --dry-run
php extension/explayouts/bin/php/updatelinklocationreferences.php
```

`expLayoutsLinkParameter::referencedNode()` reads every form —
`exp-remote-location://`, `ezlocation://<node id>` and, for old data,
`ibexa-location://` through `[NexusNodeMap]` — and the renderer and the link
parameter both use it, so a link resolves the same way wherever it is read.

## Customization

### Settings layer (INI cascade)

Every setting shipped in `extension/explayouts/settings/*.ini.append.php` can be overridden from outside the extension. The effective value is resolved through the standard INI cascade, from lowest to highest priority:

1. `extension/explayouts/settings/` — the defaults shipped here
2. `settings/siteaccess/<siteaccess>/` — per-siteaccess overrides
3. `extension/<your_extension>/settings/siteaccess/<siteaccess>/` — siteaccess overrides shipped in an active extension
4. `settings/override/` — global overrides, always win

Examples (place in `settings/override/explayouts.ini.append.php` or a siteaccess variant):

```ini
[ResolverSettings]
# Fallback layout when no rule matches
DefaultLayout=homepage

[BlockSettings]
# Add your own block (also from your extension's settings, wherever it is listed in ActiveExtensions[])
AvailableBlocks[]=my_block

[BlockDefinition_my_block]
Name=My block
Handler=myBlockHandler
ViewTypes[]=default

[LayoutType_landing]
Name=Landing page
Zones[]=hero
Zones[]=main
```

To swap the handler of a shipped block, redefine only its section:

```ini
[BlockDefinition_text]
Handler=myTextBlockHandler
```

The admin "Layouts" node tab can be disabled by overriding `admininterface.ini` `[WindowControlsSettings] AdditionalTabs[]` without the `layouts` entry, and the admin menu entries by overriding the `menu.ini` sections (`Topmenu_explayouts_dashboard`, `Leftmenu_explayouts_dashboard`).

### Template layer (design override cascade)

Frontend templates resolve through the design cascade: current siteaccess design, then additional site designs, then `standard`. To restyle a layout without touching this extension, ship the same-relative-path template in your own design extension, e.g.:

```
extension/mytheme/design/mydesign/templates/explayouts/layout.tpl
extension/mytheme/design/mydesign/templates/explayouts/zone.tpl
extension/mytheme/design/mydesign/templates/explayouts/layouts/2_column.tpl
```

with `mydesign` selected as (additional) site design for the siteaccess. The same works for the admin design (`design/admin/templates/tabs/explayouts.tpl`) from an admin-design extension. Block view templates referenced by `ViewTypes[]` follow the same rule.

### Patterns for the templates of a design

Two pieces any design can use instead of writing its own (from cjw_themes_jumper's starter design, pull requests #11
and #12, made general in 1.4.53):

**A slider that follows the Design tab.** The block's settings Thumbnails per row/slide, Show next and previous
buttons, Show pagination, Infinite loop, Transition (fade) and Autoplay with Autoplay time become slick's own settings
attribute; the design needs no script of its own and no inline style:

```
<div{include uri='design:explayouts/block/parts/slick_attributes.tpl' block=$block}>
    {foreach $block.values.items as $entry} ... one element per slide ... {/foreach}
</div>
```

The include writes `class="slick-slider[ has-dots][ <class>]"` and `data-slick='{...}'`; optional parameters `class`,
`per_view` (items per slide when the block stores none, default 2) and `per_view_md` (the most up to 991px wide,
default 2; one up to 480px). Fade needs one item per slide; the autoplay time is 1 to 12 seconds, else 5. The mapping
is PHP (`expLayoutsSliderSettings::settings()`, the template operator `explayouts_slider_settings`), so a slider
costs about 2 microseconds for its settings; a design may call the operator directly:
`{def $s = $block.parameters|explayouts_slider_settings( 2, 2 )}` gives `$s.class`, `$s.json`, `$s.dots`. Give
`.slick-slider.has-dots` room for the dots in the design's stylesheet (the starter design: `padding-bottom: 2.75rem`).

**The page's image as a template block.** A template block named `image` draws the image of the page the layout is
drawn for, in a layout zone of its own (a hero image above the title, for example): `explayouts/tpl_block/image.tpl`
takes `$node` where a full view defines it, else the node of `$module_result.content_info` (the page layout and the
layout preview set it), and draws the first field of `[PageImageSettings] AttributeIdentifiers[]` (default `image`)
that has content, in `ImageAlias` (default `large`), with width and height from the alias and the alternative text
(else the page's name). The look is `.slb-page-image` in `explayouts.css`; a design that draws the image its own way
overrides the template (the starter design does, with its own alias).

Measured on the alpha installation (PHP 8.5, template cache off, so every template is parsed): the starter slider
with fixed settings 0.30 ms per render, with the settings in template code (cjw_themes_jumper 0.1.17) 1.05 ms, on the
operator (0.1.18) 0.42 ms; the slider part alone 0.27 ms.

### PHP layer (safe extension points)

- **Block handlers** — implement `expLayoutsBlockHandlerInterface` (`getParameters()`, `getValues( $block )`) in your own extension and wire it via `BlockDefinition_<id>` `Handler=`. This is the primary extension point; no core code changes needed.
- **Query handlers** — implement `expLayoutsQueryHandlerInterface` and register it via `[QuerySettings] AvailableQueries[]` plus a `QueryType_<id>` section with `Handler=`. Sibling extensions `explayouts_relation_list_query` and `explayouts_tags_query` are working examples (`exp_content_relation_list`, `exp_content_tags`).
- **Fetch functions** — build page logic on the `explayouts` module fetch functions (`layout`, `resolve_layout`, `resolve_layout_for_node`, `rules_for_node`) rather than querying the `explayouts_*` tables directly.
- **Services** — for create/update/delete flows, use the `explayouts_core` service classes instead of storing `eZPersistentObject` rows yourself.

- **Change events** — a change that alters published pages is announced through the kernel's events, so a cache or a front end that reads the layouts itself can follow. Nothing has to be installed or switched on; without a listener the events cost nothing. Attach a listener with `site.ini [Event] Listeners[]=<event>@<Class>::<method>` (web requests) and `[RunnableSettings] Listeners[]` (console commands and cron parts).

  | Event | Arguments | Sent when |
  |---|---|---|
  | `explayouts/layout/change` | `string $action` (`published`, `updated`, `unpublished`, `deleted`), `string $identifier`, `bool $shared`, `string[] $linkedIdentifiers` | a published layout changed; `$linkedIdentifiers` are the published layouts that show a zone of it, also through another shared layout |
  | `explayouts/rule/change` | `int $ruleId` | an enabled rule was added, changed (layout, priority, targets, conditions), enabled, disabled or removed |

  One edit may send an event several times, and it is sent while the change is being written: collect in the listener and act at the end of the request. Drafts and disabled rules are not announced. When a shared layout is deleted its links may be gone already, so `$linkedIdentifiers` can be empty. The events are sent on the server that made the change; how the caches of the other servers follow is described in [several-servers.md](several-servers.md). The extension `exp_proxy_purge` uses these events to purge the pages of an Exponential Platform that reads the same layouts.

Avoid subclassing the persistent value objects (`expLayoutsLayout` etc.); their definition maps to the `explayouts_*` schema and is treated as internal.
