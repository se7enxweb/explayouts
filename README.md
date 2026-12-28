Exponential Layouts
===================

General description
-------------------

Exponential Layouts (`explayouts`) is a visual page builder for Exponential 6 / Exponential Legacy. It is the main integration extension of the Exponential Layouts suite: it owns the `explayouts_*` database tables, renders layouts, zones and blocks on the frontend, resolves which layout applies to a request via mapping rules, and adds a "Layouts" tab to the admin content view.

It is an Exponential Legacy page builder. Instead of Symfony services and Doctrine, it uses `eZPersistentObject` value classes, INI-driven block/layout type definitions (`explayouts.ini`) and legacy module views.

This extension provides the following capabilities:

- Layout persistence - Store layouts, zones, blocks, block parameters, collections, collection items and mapping rules in dedicated `explayouts_*` database tables, with draft and published statuses.
- Layout resolving - Decide which layout applies to a request path or content node through prioritized mapping rules with targets and conditions, with a configurable fallback layout.
- Frontend rendering - Prepare a complete layout/zone/block tree for template rendering and ship the layout, zone and block view templates that render it.
- Block handlers - Around 25 built-in, INI-wired block handlers (text, title, HTML, image, list, grid, gallery, carousel, map, video and more), all implementing a single simple interface.
- Dynamic collections - Attach manual or query-driven content collections to blocks (children, parent, subtree, siblings, latest, random, manual and pluggable custom query types).
- Admin integration - A legacy admin module with dashboard, layout/rule/block editors, preview, setup and template editor screens, plus a "Layouts" tab on the admin content node view.
- Template fetch functions - Resolve and load layouts directly from templates via the `explayouts` module fetch functions.
- Import / export - Transfer layouts and mapping rules between installations.
- CLI tooling - Command line helpers for schema installation, base data seeding, listing, publishing and diagnostics.
- Debug bar panel - An Exp Layouts tab in the Exp Debug bar (Exponential 6.0.15 and later): the layout of the page, the rule that chose it, its zones and blocks with links to edit them, and the available blocks, for users who may edit layouts.

Features
--------

The following features are provided by the Exponential Layouts extension:

- Persistent value objects - `expLayoutsLayout`, `expLayoutsZone`, `expLayoutsBlock` and `expLayoutsBlockParameter` model the layout tree; `expLayoutsCollection` and `expLayoutsCollectionItem` model block collections (manual and dynamic); `expLayoutsRule`, `expLayoutsRuleTarget` and `expLayoutsRuleCondition` model the layout resolver rules. All are `eZPersistentObject` classes mapped to the `explayouts_*` schema.
- Layout resolver - `expLayoutsResolver::resolve()` resolves the layout for the current request URI, an explicit path or a content node, evaluating enabled rules by priority and falling back to `explayouts.ini` `[ResolverSettings] DefaultLayout` when no rule matches.
- Renderer - `expLayoutsRenderer::prepareLayout()` turns a layout into a ready-to-render array (id, identifier, name, layout_type, zones each with their blocks, block_count) consumed by the shipped layout templates.
- INI-defined layout types - `expLayoutsLayoutType` reads `LayoutType_*` definitions and their zones from `explayouts.ini`. Shipped layout types: `1_column`, `2_column`, `3_column`, `4_column`, `hero`, `sidebar_left`, `sidebar_right`, `featured`, `mosaic`.
- INI-defined block definitions - `expLayoutsBlockHandlerFactory` instantiates block handlers from `explayouts.ini` `BlockDefinition_*` sections. Around 25 built-in handlers ship with the extension (`expLayoutsTextBlockHandler`, `expLayoutsTitleBlockHandler`, `expLayoutsHtmlBlockHandler`, `expLayoutsImageBlockHandler`, `expLayoutsListBlockHandler`, `expLayoutsSingleBlockHandler`, `expLayoutsButtonBlockHandler`, `expLayoutsCardBlockHandler`, `expLayoutsGridBlockHandler`, `expLayoutsGalleryBlockHandler`, `expLayoutsCarouselBlockHandler`, `expLayoutsMapBlockHandler`, `expLayoutsVideoBlockHandler` and more), all implementing `expLayoutsBlockHandlerInterface`.
- Dynamic collection query handlers - `expLayoutsQueryHandlerFactory` instantiates the query handlers behind dynamic collections: `children`, `parent`, `subtree`, `siblings`, `latest`, `random`, `manual`, plus pluggable query types such as `exp_content_relation_list`, `exp_content_reverse_relation_list` and `exp_content_tags` provided by sibling extensions.
- Template fetch functions - `layout`, `resolve_layout`, `resolve_layout_for_node` and `rules_for_node` on the `explayouts` module make layout resolution available to any template, including `pagelayout.tpl`.
- Legacy admin module - `modules/explayouts` provides dashboard, layout list/edit, block edit, rule list/edit, preview, setup and template editor views.
- Admin content view integration - `settings/admininterface.ini.append.php` adds the "Layouts" tab to the admin node view window controls, showing the layouts and rules that apply to the node.
- Import / export - `expLayoutsImporter` and `expLayoutsExporter` transfer layouts and rules; used by the transfer endpoints of `explayouts_ui_api` and the Import screen of `explayouts_ui`.
- Multi-database schema - `sql/` ships the schema for MySQL/MariaDB, SQLite and PostgreSQL (plus an experimental MongoDB schema description).
- Installation and demo data - `expLayoutsInstall` and `expLayoutsFixtures` handle schema installation and demo data seeding.
- CLI helpers - `bin/php/` contains command line scripts such as `install_base_data.php`, `layout_list.php`, `layout_publish.php`, `layout_info.php` and `diagnose.php`.
- Frontend templates - `design/standard/templates/explayouts/` ships `layout.tpl`, `zone.tpl` and the per-type layout templates in `layouts/` (e.g. `2_column.tpl`), all overridable through the design cascade.
- Customization layers - Every shipped INI setting can be overridden through the standard INI cascade, every template through the design override cascade, and new blocks/queries are added purely in your own extension via the handler interfaces (see [doc/USAGE.md](doc/USAGE.md)).
- Admin colours and icons - The stylesheets the admin4 design loads (`design/admin/stylesheets/explayouts_admin.css`, `explayouts_template_editor.css`) take their colours from the administration's `--a4-*` tokens, with no bare colour outside `var()`. `explayouts_admin.css` gives every `var(--a4-…)` the token's light value from the Tailwind CSS 3.4 default palette as its fallback, so the page stays readable where the tokens are not loaded; `explayouts_template_editor.css` relies on the admin4 `components.css` being loaded first. Every action button in the admin4 templates (`design/admin4/templates/`) carries a Bootstrap Icons glyph from the local set (`<span class="a4-icon a4-bi-<name>" aria-hidden="true"></span>` before the label; for example `plus-lg` for new, `pencil` for edit, `trash` for delete, `eye` for preview). Move up/down buttons use `arrow-up` and `arrow-down`. `tests/Admin4PaletteTest.php` (file-only, run by path: `php vendor/bin/phpunit --no-coverage extension/explayouts/tests/Admin4PaletteTest.php`) keeps the colour rule, with the palette copy in `tests/fixtures/tailwind-palette.json`.

Services
--------

The `layouts` domain of `expservices` (`expLayoutsServices`) lets a caller with the right to edit layouts read and build
layouts through the remote services route (`ezjscore/call/explayouts::<method>`), with the rights of the calling user. Eight services:

- Reads: `types` (layout types with their zones), `blockDefinitions` (enabled block definitions with parameters,
  translatable parameters and view types), `layout( id )` (a layout, published or draft, with zones, blocks,
  translations, collections, rules and translation status), `translationStatus( id )`.
- Writes: `createDraftFromPlan` (POST `plan`, `refs`), `updateDraft( id )` (POST `patch`), `createDraftOf( id )`
  (returns the existing draft of a published layout) and `attachToNode( id, node )` (a rule that stays inactive until the
  layout is published).

A page plan is a JSON document: `{ "plan": 1, "name", "layout_type", "main_language", "zones": { "<zone>": [ block ] } }`.
A block has `definition`, `view_type`, `parameters { name: value }`, `translations { language: { name: value } }` and
optionally `collection { type: manual|query, items: [ { "object": <object id | "item:<n>"> } ], query }`. A
reference `item:<n>` is resolved through the `refs` map the caller passes. The plan is validated as a whole
(`expLayoutsPlanValidator`) before anything is written: definitions, view types, zone names, parameter names,
translatable-only translations and the languages of the site.

Settings in `explayouts.ini`, section `[ServiceSettings]`:

- `PublishWithContent` (`enabled`/`disabled`) - whether a layout draft attached to a page is published together with
  that page, when the page's node is visible, and when a hidden page, or a node above it, is shown. `disabled`: the
  editor publishes the layout.
- `MaxBlocksPerPlan` - the most blocks one page plan may hold in all its zones.

Exposure through the MCP server (`expmcp`): the services become tools named `exp_svc_layouts_<method in snake case>`
(for example `exp_svc_layouts_create_draft_from_plan`). In the site settings of `expmcp.ini`:

    [Services]
    Enabled=true
    AllowedReadDomains[]=layouts
    # Write tools: only with the write gate open and only the services listed here.
    AllowedWriteServices[]=layouts::createDraftFromPlan
    AllowedWriteServices[]=layouts::updateDraft
    AllowedWriteServices[]=layouts::createDraftOf
    AllowedWriteServices[]=layouts::attachToNode

    [Security]
    AllowWrite=true

The plan format, the images of blocks (`image_node`), attaching a layout to a page and publishing it with the page, and
the kernel event `content/hide` are described in [doc/page-plans.md](doc/page-plans.md).

Without `[Security] AllowWrite=true` (or the `--allow-write` flag) a client sees the four read tools and none of the
write tools; with the gate open and `AllowedWriteServices[]` empty the write tools are not offered either. The tool
list of the administration shows the reason ("write gate closed", "not in [Services] AllowedWriteServices[]"). Read
tools run as `[Services] ServiceUserLogin`, write tools as `[Security] WriteUserLogin`; both users need the rights to
read, respectively edit, layouts.

Version
-------

- The current version of Exponential Layouts is 1.0.0
- Last Major update: July 30, 2026

Copyright
---------

- Exponential Layouts is Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
- See: [LICENSE.md](LICENSE.md) for more information on the terms of the copyright and license

License
-------

Exponential Layouts is licensed under the GNU General Public License.

The complete license agreement is included in the [LICENSE.md](LICENSE.md) file.

Exponential Layouts is free software: you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation, either version 2 of the License or at your
option a later version.

Exponential Layouts is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU General Public License for more details.

The GNU GPL gives you the right to use, modify and redistribute
Exponential Layouts under certain conditions. The GNU GPL license
is distributed with the software, see the file LICENSE.md.

It is also available at http://www.gnu.org/licenses/gpl.txt

You should have received a copy of the GNU General Public License
along with Exponential Layouts in LICENSE.md. If not, see http://www.gnu.org/licenses/.

Using Exponential Layouts under the terms of the GNU GPL is free (as in freedom).

For more information or questions please contact
info@se7enx.com

Requirements
------------

The following requirements exists for using the Exponential Layouts extension:

Exponential version
- Make sure you use Exponential 6 / Exponential Legacy (required) or higher.

PHP version
- Make sure you have PHP 8.0 or higher (the tests run under PHPUnit 9, the last PHPUnit for PHP 8.0, as under PHPUnit 10 and later).

Database server
- Make sure you have MySQL/MariaDB, SQLite or PostgreSQL available; the extension ships a schema for each in its `sql/` directory.

Sibling extensions (optional, for the full suite)
- `explayouts` works standalone for rendering and resolving. For the full suite also activate:
  - `explayouts_core` — service layer used by the admin UIs
  - `explayouts_standard` — additional standard block handler set
  - `explayouts_ui` — legacy admin module and assets
  - `explayouts_ui_api` — modern SPA admin app and JSON API
  - `explayouts_api` — content adapters for pickers/integration

Installation
------------

In short: place the extension in `extension/explayouts`, activate it via `site.ini` `[ExtensionSettings] ActiveExtensions[]` (or per siteaccess via `ActiveAccessExtensions[]`), import the database schema for your database from the `sql/` directory (this creates the `explayouts_*` tables: layout, zone, block, block_parameter, collection, collection_item, collection_query, rule, rule_target, rule_condition), optionally seed base data with `php extension/explayouts/bin/php/install_base_data.php`, then regenerate autoloads and clear all caches.

See [INSTALL.md](INSTALL.md) for the full step-by-step installation instructions, including the settings shipped with the extension (`explayouts.ini`, `module.ini`, `design.ini`, `menu.ini`, `admininterface.ini`).

Usage
-----

The extension is used from three sides: PHP code, templates and the admin interface.

Key classes:

| Class | Purpose |
|-------|---------|
| `expLayoutsLayout`, `expLayoutsZone`, `expLayoutsBlock`, `expLayoutsBlockParameter` | Persistent value objects for layouts, zones, blocks and block parameters |
| `expLayoutsCollection`, `expLayoutsCollectionItem` | Block collections and their items (manual and dynamic) |
| `expLayoutsRule`, `expLayoutsRuleTarget`, `expLayoutsRuleCondition` | Layout resolver rules, targets and conditions |
| `expLayoutsResolver` | Resolves the layout for a request path or node (`resolve()`) |
| `expLayoutsRenderer` | Prepares a layout/zone/block tree for template rendering (`prepareLayout()`) |
| `expLayoutsBlockHandlerFactory` | Instantiates block handlers from `explayouts.ini` `BlockDefinition_*` sections |
| `expLayoutsQueryHandlerFactory` | Instantiates dynamic collection query handlers (children, parent, subtree, siblings, latest, random, manual) |
| `expLayoutsLayoutType` | Reads `LayoutType_*` definitions and their zones from `explayouts.ini` |
| `expLayoutsImporter`, `expLayoutsExporter` | Transfer (import/export) of layouts and rules |
| `expLayoutsInstall`, `expLayoutsFixtures` | Schema installation and demo data |

Resolving a layout in PHP:

```php
<?php
$layout = expLayoutsResolver::resolve();                  // current request URI
$layout = expLayoutsResolver::resolve( 'about-us/team' ); // explicit path

if ( $layout instanceof expLayoutsLayout )
{
    $prepared = expLayoutsRenderer::prepareLayout( $layout, 2 ); // 2 = published
}
```

Resolving a layout in templates via the registered fetch functions:

```smarty
{def $layout = fetch( 'explayouts', 'resolve_layout_for_node',
                      hash( 'node_id', $module_result.content_info.node_id ) )}
{def $layout2 = fetch( 'explayouts', 'resolve_layout', hash() )}
{def $layout3 = fetch( 'explayouts', 'layout', hash( 'identifier', 'homepage' ) )}
{def $rules = fetch( 'explayouts', 'rules_for_node',
                     hash( 'node_id', $module_result.content_info.node_id ) )}
```

Mail layouts
------------

Besides the layouts of the site and of the administration there is a third group, `mail`: layouts that an extension
renders into mails (a newsletter edition, for instance). explayouts only knows the group; the extension that sends
the mails brings the layout types, the blocks it can render and their templates.

- A layout type with `Group=mail` in `[LayoutType_<identifier>]` is a mail type (`expLayoutsLayoutType::GROUP_MAIL`,
  `isMailType()`, `getAvailableTypes( 'mail' )`). A layout of a mail type is never resolved for a page, whatever rule
  names it, and the default layout is never a mail layout; the rule lists mark such a rule as not applied.
- `[MailBlockSettings] AvailableBlocks[]` lists the blocks offered in mail layouts. Each needs its mail rendering in
  `[MailBlock_<identifier>]`: `HtmlTemplate=` (mail-safe HTML) and `TextTemplate=` (the plain text part), both design
  URIs; `ViewTypes[]` there limits the view types offered in mail layouts. A listed block without both templates is
  not offered and has no mail rendering. Extensions add to the list in their own settings, without a reset line.
- A block for mail layouts only has `Group=mail` in its `[BlockDefinition_<identifier>]`; it is never offered in site
  or admin layouts. Admin blocks are never offered in mail layouts.
- `expLayoutsBlockHandlerFactory::getMailBlocks()`, `mailTemplates( $identifier )`, `mailViewTypes( $identifier )`,
  `blockGroup( $identifier )`, `blocksForGroup( $group )` and `allowedInGroup( $identifier, $group )` read these
  settings.

explayouts ships no mail block and no mail layout type. See [doc/mail-layouts.md](doc/mail-layouts.md).

What else is included:

- `modules/explayouts` — legacy admin module: dashboard, layout list/edit, block edit, rule list/edit, preview, setup, template editor (`/explayouts/dashboard`, `/explayouts/layout_list`, `/explayouts/rule_list`, ...).
- Template fetch functions: `layout`, `resolve_layout`, `resolve_layout_for_node`, `rules_for_node`.
- `settings/admininterface.ini.append.php` — adds the "Layouts" tab to the admin node view window controls.
- `sql/` — schema for MySQL, SQLite and PostgreSQL (plus an experimental MongoDB schema description).
- `bin/php/` — CLI helpers (`install_base_data.php`, `layout_list.php`, `layout_publish.php`, `diagnose.php`, ...).
- Frontend templates under `design/standard/templates/explayouts/` including layout type templates (`1_column`, `2_column`, `3_column`, `4_column`, `featured`).

See [doc/USAGE.md](doc/USAGE.md) for exhaustive usage scenarios: working with the value objects, block and query handlers, layout types, import/export, admin screens, CLI scripts, and the full customization guide covering the settings layer (INI cascade), the template layer (design override cascade) and the PHP layer (safe extension points such as custom block and query handlers).

Tests
-----

The PHPUnit tests (`tests/*Test.php`) need no database. They carry their metadata both as docblock annotations and as
attributes, so they run under PHPUnit 9 (the last PHPUnit for PHP 8.0) as under PHPUnit 10 and later; run them from the
installation's root:

```bash
vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php extension/explayouts/tests/
```

The other scripts in `tests/` (`explayouts*test.php`) need an installation and run through the kernel, e.g.
`php bin/php/ezexec.php extension/explayouts/tests/explayoutsresolvercachetest.php`.

Translations
------------

Block parameter translations (`explayouts_block_parameter_translation`) belong to a block id, so they follow the block: copying a block, creating a draft, copying a layout or publishing copies the rows with it, and removing a block (`expLayoutsBlock::remove()`) removes them. A layout stores its main language in `main_language_code`; the block parameter value stays the main-language text. `expLayoutsPublishHooks::addListener()` registers a callable that is called once with the published layout after every publish.

Translatable parameters
-----------------------

A block definition lists the text parameters an editor can translate per language in `TranslatableParameters[]` (`settings/explayouts.ini.append.php`); `expLayoutsBlockHandlerFactory::getBlockInfo()` returns them as `translatable_parameters` (an empty list when the definition declares none, which keeps the block single-language). Every listed parameter is also a `ContentParameters[]` entry; a text field of the entries of a list parameter is written `<parameter>.<field>`. Addresses, paths, identifiers, numbers and switches are never listed. The `html` content is listed because it is the visible text of that block, and the legacy `label` of the button because it is shown when `text` is empty. `block_name` of the template block names a template, and the `content` of the `exp_component_*` blocks is a reference to a component object, so neither is listed.

| Block | Translatable parameters |
|-------|-------------------------|
| `text`, `html`, `rich_text`, `markdown` | `content` |
| `title` | `title` |
| `image` | `alt` |
| `button` | `text`, `label` |
| `card` | `title`, `content`, `link_label` |
| `accordion`, `tabs` | `items.title`, `items.content` |
| `quote` | `quote`, `author`, `source` |
| `alert` | `message` |
| `video` | `caption` |
| `badge`, `progress` | `label` |
| `hero`, `about`, `lead` | `title`, `content`, `image_alt`, `link_text` |
| `features` | `title`, `content`, `items.title`, `items.text`, `image_alt`, `link_text` |

Languages and upgrade
---------------------

- Main language - `explayouts_layout.main_language_code` names the language of the stored block parameter values. A new layout gets the top priority content language of the site; a copy keeps the language of its source. `expLayoutsMainLanguageChange::change( $layout, $languageCode )` changes it by swapping values: the main text becomes the translation in the old language and the translation in the new language becomes the main text. It is refused, and writes nothing, while a translatable field with main text has no translation in the new language (`error` is `incomplete`, `missing` lists the blocks) or the language is not a content language of the site (`unknown_language`). An outdated translation does not block; its value is taken over as it is. There is no screen for it yet; it is a PHP API.
- Translation status - `expLayoutsTranslationStatus` reports each translatable field per language as `complete`, `outdated` (the main text changed after the translation was written, recognised by the stored `source_hash`) or `missing`; `confirm()` keeps an outdated translation as current.
- Classic block editor - `explayouts/block_edit/<id>/(language)/<code>` edits the translation of a block in another language (main text beside the field, "Confirm", "Save translation"); only translation rows are written.
- Language limitation - the edit policies of `explayouts`, `explayouts_ui` and `explayouts_ui_api` accept the optional limitation `Language` (the content languages of the site, by locale). Without it a policy allows every language, as before. With it, a translation in a language needs a policy that names exactly that locale; a change that belongs to no single language (settings, rules, templates, imports, new layouts) needs a policy without the limitation, and a change of structure (blocks, zones, parameters, collections, publishing) counts as a change in the layout's main language. Several policies: one that allows the change is enough. `explayouts/rule_list` needs `read`, and deleting or copying a rule needs `explayouts/edit` without a Language limitation; `explayouts_ui/transfer_import` and `explayouts_ui/transfer_export` have no Language limitation. The decision lives in `expLayoutsLanguageAccess`.
- Upgrading an existing installation - version 1.5.0 adds the table `explayouts_block_parameter_translation` and the column `explayouts_layout.main_language_code`. Run `php extension/explayouts/bin/php/upgrade.php -s <siteaccess> [--dry-run]` once per database before the new code serves requests (see INSTALL.md); it runs the `update/database/<database>/1.5/dbupdate-1.4.43-1.5.0.sql` file for the database in use, sets the main language of layouts that have none and is safe to repeat (`expLayoutsSchemaUpgrade`). While it is pending, `expLayoutsSchemaUpgrade::isPending()` is true: layouts are not resolved or drawn, and the dashboard and setup views show a notice.
- Upgrading to 1.6.0 - the same script adds the table `explayouts_layout_version` for the layout history. It also adds the columns for the description of a layout and for visibility, page cache, languages and item view types (`doc/USAGE.md`). None of it is needed for the site to show, edit and publish layouts; until it has run no old versions are kept (`expLayoutsSchemaUpgrade::missingFeatures()`).
- Transfer - the export of this extension is version 2 (`main_language` on the layout, `translations` on the block). Version 1 files are still read; the layout then gets the site's main language and no translations. Languages the site has no content language for are imported all the same and listed as `unknown_languages` in the import result. See `explayouts_core/doc/TRANSFER.md`.

Rendering translations
----------------------

`expLayoutsRenderer` shows a block in the language of the current locale (`eZLocale::currentLocaleCode()`). For a layout shown in its main language the translation table is not read; otherwise the rows of that language are read once per layout and put over the block parameters before the block handler runs, so handlers and templates see the translated text. A translated list parameter (`items`) keeps its lines: the row `items.title` (and `items.text` or `items.content`, the second part of a line) holds a JSON list of the values of the non-empty lines in the order of the main text, and an empty or missing entry keeps the main text. Each prepared block carries `language` (the language the texts are shown in; the main language when nothing was translated) and `is_fallback` (main-language text stands in for at least one missing translation). `[TranslationSettings] MissingTranslation` in `explayouts.ini` is `fallback` (default) or `hide`; `hide` leaves out a block, and the blocks inside it, when a translatable parameter with a non-empty main value has no translation.

Documentation
-------------

| Document | Description |
|----------|-------------|
| [INSTALL.md](INSTALL.md) | Step-by-step installation: activation, database schema, autoloads, shipped settings |
| [doc/page-plans.md](doc/page-plans.md) | Page plans: the services, the plan format, images in blocks, attaching a layout to a page, publishing it with the page, the event `content/hide` |
| [doc/USAGE.md](doc/USAGE.md) | PHP and template usage, fetch functions, handlers, CLI and the customization layers |
| [doc/mail-layouts.md](doc/mail-layouts.md) | The layout group `mail`: mail layout types, the blocks offered for mail and their mail renderings |
| [doc/FAQ.md](doc/FAQ.md) | Answers to the most common questions and problems |
| [doc/TODO.md](doc/TODO.md) | Known gaps and planned improvements |
| [doc/SUPPORT.md](doc/SUPPORT.md) | How and where to get help |
| [LICENSE.md](LICENSE.md) | The complete GNU General Public License agreement |

Troubleshooting
---------------

Read the FAQ
- Some problems are more common than others. The most common ones are listed in [doc/FAQ.md](doc/FAQ.md).

Use our support systems
- If you have questions not handled by this document or the FAQ, you can reach us via [7x : se7enx.com](https://se7enx.com).
- If you find a bug or defect, please report it to the [Exponential Layouts: Issue Tracker](https://github.com/se7enxweb/explayouts/issues).

**Official status:** Officially Supported for Exponential 6.
