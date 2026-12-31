# Changelog

## 1.6.1 (2026-12-31)

### Fixed

- On MongoDB the collections and indexes of `sql/mongodb/schema.json` are made in the site's database. They went to a
  database called `explayouts`, so the site worked without the unique indexes. The next upgrade makes them, or
  `bin/php/upgrade.php`. Where rows of an existing site have the same values, the index is left out and the rows are
  named (with `--dry-run` too); nothing is removed. The database `explayouts` is not used any more and stays as it is.
  `tests/MongoInstallerTest.php`.
- The copies of the tag tables in `share/db_schema.dba` and `sql/` have 64 bit language columns, as eztags 2.4.39 has.
  An installation made from them stopped at 30 content languages with tags; Exponential holds 62. Existing sites get the
  columns from the upgrade of eztags.

## 1.6.0 (2026-12-28)

Needs a database update: `php extension/explayouts/bin/php/upgrade.php -s <siteaccess>`. Until it has run, layouts are shown,
edited and published as before. Use explayouts_core 1.0.23, explayouts_ui 1.3.41, explayouts_ui_api 1.3.49 and
sevenx_themes_media 1.5.107 with this version.

### Added

- **Layout history.** A publish keeps the version of the layout it replaces, with its zones, blocks, translations and
  collections, in the new table `explayouts_layout_version`. `explayouts/layout_history/<layout id>` (History in the
  layout lists and in the layout editor) lists the versions, shows each one and makes one the draft again; nothing is
  published by that. The newest ten are kept (`explayouts.ini [HistorySettings] KeepVersions`, 0 keeps none). The
  database update is `update/database/<database>/1.6/dbupdate-1.5.2-1.6.0.sql`, run by `bin/php/upgrade.php` and by
  `./console exp:upgrade`. Until it has run, layouts are shown, edited and published
  as before, and no versions are kept. `expLayoutsHistory`, described in `doc/USAGE.md`. `tests/HistorySqliteTest.php`,
  `tests/HistoryDbTest.php` (MySQL, MariaDB), `tests/HistoryPostgresqlTest.php`.
- **Visibility, page cache and language settings.** A block or an item of a collection can be hidden or shown between two
  times, a block can limit how long the page is cached or keep the page out of the cache, and it can be hidden in
  languages without a translation or show the main text everywhere; an item can have an item view type of its own, and
  a layout a description. They are stored where Exponential Platform reads them: new columns of `explayouts_layout`,
  `explayouts_block` and `explayouts_collection_item`, added by the same database update. Until it has run nothing
  changes. Page caches in front of the site follow a scheduled change; the content view cache does with a kernel that
  has `expCacheUntil`. `explayouts.ini [ExtraFieldSettings]`,
  `expLayoutsExtraFields`, `bin/php/upgrade.php --remove-copies`, described in `doc/USAGE.md`.
- **Settings for an Exponential Platform on the same database.** `KeepVersions` and `OlderServers` are also written to
  the row `explayouts_shared_settings` of `ezsite_data`, so that a publish in the Platform keeps as many versions of a
  layout as one in Exponential. Described in `doc/several-servers.md`.
- **Change events.** Publishing, unpublishing or deleting a layout, editing a published one in place, and every change
  of an enabled rule (mapping, targets, conditions, priority, enable, disable, delete) are announced through the
  kernel's events `explayouts/layout/change` and `explayouts/rule/change` (`expLayoutsChangeEvents`, described in
  `doc/USAGE.md`). A change of a shared layout names every published layout that shows one of its zones.
  `tests/explayoutschangeeventstest.php`.
- **Layout changes made on another server.** A layout published on one Exponential server, or in an Exponential Platform
  that uses the same database, shows on every other server within about two seconds; before, a server with a `var`
  directory of its own kept its cached layouts until they expired. After a publish in the Platform one Exponential server
  also enables the waiting rules and sends the events of a publish. On by default, `explayouts.ini [ServerSyncSettings]`;
  the address `explayouts/check_changes` lets the Platform start the check at once. Described in
  `doc/several-servers.md` and, in German, `doc/several-servers.de.md`. `tests/explayoutsserversynctest.php`.

### Fixed

- Publishing in the classic layout form is one transaction, and removes the zones, blocks and collections of the layout
  it replaces: they stayed in the database with no layout row to them.
- `expLayoutsSchemaUpgrade::tableExists()` finds the tables on SQLite. The kernel's list for SQLite names only the
  tables that start with `ez`, so `bin/php/upgrade.php` wanted to create the translation table again there and stopped,
  and a pending upgrade was not noticed.
- Deleting a layout in the classic layout list ends the waiting of the rules that wait for it, as the layout service
  does: a later layout with the same identifier no longer activates them.

### Removed

- 593 rows without a parent from the seed data (`share/db_data.dba`, `sql/oracle/data.sql`): parameters and collections
  of blocks that do not exist, and items and queries of collections that do not exist. One of these queries belonged to
  a collection ID above the seed's highest one, so a later new collection would have picked it up. No layout, zone,
  block or rule changes.

## 1.5.2 (2026-12-21)

### Added

- **Blocks of one design.** `SiteDesigns[]=<design>` of a `[BlockDefinition_<identifier>]` offers the block only in a
  siteaccess whose design list (`SiteDesign` and `AdditionalSiteDesignList[]`) names one of these designs; the
  layout editor asks the siteaccess it previews in. A design's extension can so list a block in `AvailableBlocks[]`
  for every siteaccess, and only the sites of that design offer it, whatever their siteaccesses are called. Without
  `SiteDesigns[]` a block is offered everywhere, as before; an administration offers every block. Used by
  sevenx_themes_media 1.5.106 for "Product highlight" (sevenx_themes_media#6). `tests/BlockSiteDesignsTest.php`.

### Updated

- **Image node below a sub path.** The image that the `image_node` parameter takes (image, card, hero, about,
  features and lead blocks) carries the web root in front of its URL, as the carousel does, so it is found in an
  installation served from a sub path (`/sub/path/var/...` instead of `/var/...`). At the host's root the URL is
  unchanged. Contributed by vmeyke (#35), with a database test for both cases.
- **Admin4 action icons** on the remaining buttons of the admin4 templates (#36).
- **PHP 8.6** is tested in CI and stated in the README.

- **MongoDB description.** `sql/mongodb/schema.json` put the block uuid index of 1.4.58 on `explayouts_zone`, which has
  no uuid; it is now on `explayouts_block`, and `explayouts_share` is described with its layout index and its unique
  token index, as in `share/db_schema.dba` and the SQL schema of every engine.
- **New installations with the media site.** The site package's schema (sevenx_themes_media 1.5.106) creates the
  explayouts tables before this extension's schema runs, and an installer leaves tables that exist alone. Until
  sevenx_themes_media 1.5.106 those tables lacked the 1.5 columns (`explayouts_layout.main_language_code`,
  `explayouts_rule.activate_with_layout`, `explayouts_block.uuid` and its index) and the tables
  `explayouts_block_parameter_translation` and `explayouts_share`, so a fresh installation on any engine stopped on
  an unknown column at the first layout it loaded. Install sevenx_themes_media 1.5.106 or later with this version.
  An installation made with the older pair gets the columns from the update files, which are unchanged:
  `update/database/<engine>/1.5/dbupdate-1.4.43-1.5.0.sql` and `update/database/<engine>/1.4/dbupdate-1.4.57-1.4.58.sql`.
- Version 1.5.2 in `ezinfo.php` and `extension.xml`.

## 1.5.1 (2026-12-15)

### Added

- **Layout services.** The layouts domain is declared as services (`expservices`): the read services `types`,
  `blockDefinitions`, `layout` and `translationStatus`, and the write services `createDraftFromPlan`, `updateDraft`,
  `createDraftOf` and `attachToNode`. They only touch drafts, check the caller's edit right on every node a parameter
  or query refers to, report every problem of a plan in one 422 answer, roll the writer back when a store fails and
  are audited (`content.explayouts.service.<method>`). The plan validator is `expLayoutsPlanValidator`; documented in
  `doc/page-plans.md`.
- **Rules that activate on publish.** A mapping rule created by `attachToNode` is inactive and becomes active when its
  layout is published; a layout attached to a hidden node is published when the node is shown (listener on the kernel
  event `content/hide`). `[ServiceSettings] PublishWithContent=disabled` leaves the drafts alone.
- **`image_node` parameter.** Image-carrying blocks take an optional `image_node`, resolved to the original alias URL
  and the alt text of the image.
- **Preview language.** The layout preview takes an optional `language` and renders the layout's own status;
  `expLayoutsRenderer::prepareLayout()` takes the language as its fourth parameter.
- **Database.** The column `explayouts_rule.activate_with_layout` is added to the 1.4.43 to 1.5.0 update files of all
  four dialects; the schema upgrade is guarded and safe to repeat.
- `explayouts_block.uuid`, the identity of a block across the draft and the publish of its layout (the GraphQL
  API of Exponential 6.0.15 answers it as `LayoutBlock.uuid` and addresses a block of a draft by it). A new block gets a
  UUID when it is stored; explayouts_core 1.0.20 keeps it when a draft is made and when it is published, and gives a
  copied block or layout new ones. The schema of every engine carries the column and its index; an installation adds
  them with `update/database/<engine>/1.4/dbupdate-1.4.57-1.4.58.sql` and then runs
  `php bin/php/ezexec.php extension/explayouts/bin/php/backfill_block_uuids.php`, which gives the blocks of a draft the
  uuids of the published blocks they were copied from (`expLayoutsBlock::backfillUuids()`; safe to run again).
  Run the database update before or after deploying this version: until the column is there, `expLayoutsBlock`
  neither reads nor writes it (`hasUuidColumn()`, read from the database schema and kept five minutes per process),
  blocks have no uuid, and the backfill says it waits for the column.
- **Vertical whitespace "Mini".** "Use vertical whitespace" offers Mini before Small for On top and On bottom, in
  the design parameters, the content blocks and the container blocks; a block prints `whitespace-top-mini` /
  `whitespace-bottom-mini` (styled with 1rem by the media design 1.5.105 and the starter design of cjw_themes_jumper).

### Updated

- The gallery block offers "Thumbnails per row/slide" and "Enable lightbox" also for the view types
  `grid_gallery_fixed_height` and `grid_gallery_fixed_width`.
- A resolver cache miss reads the targets and conditions of all enabled rules in two queries
  (`expLayoutsRule::preloadRelations()`) instead of one query per rule for its targets and two for its conditions:
  three queries instead of about 70 for a site with 24 rules. Rule objects fetched elsewhere (the editor, the
  administration) still read theirs on every call. Test without the kernel: `tests/explayoutsrulepreloadtest.php`.

## 1.5.0 (2026-12-10)

### Added

- **Language switch in the classic block editor.** `explayouts/block_edit/<id>/(language)/<code>` edits the translation of the block's translatable texts into a site language other than the layout's main language: the main text is shown beside each field (one entry per item for a list field such as `items.title`), "Confirm" keeps an outdated translation, and only translation rows are written. The switch lists the site languages with the status of each. The edit policy's Language limitation applies to the translation's language.
- **Translations in the transfer formats.** The export of the layout list is version 2 (`main_language` on the layout,
  `translations` on each block: language, parameter name, `value`, `source_hash`, `outdated`), and so are the layout
  editor's export (`"version": 2`) and the layouts transfer file of `explayouts_core` (`format_version` 2). Every
  importer still reads the older files: the layout then gets the site's main language and no translations. A language
  the site has no content language for is imported all the same and listed in the import result
  (`unknown_languages`; the editor's import answers it as `import_report`, the transfer service as a warning).
  Overwriting or copying a layout from a version 1 file replaces its blocks, and with them their translations.
- **Translatable parameters.** A block definition lists the text parameters that can be translated per language in `TranslatableParameters[]` (`items.title` for a field of a list parameter); the shipped definitions are annotated, `expLayoutsBlockHandlerFactory::getBlockInfo()` returns the list as `translatable_parameters`, and a definition without the list stays single-language.
- **Missing translations.** `[TranslationSettings] MissingTranslation` in `explayouts.ini` is `fallback` (default: the main-language text stands in for a missing translation) or `hide` (a block whose translatable text has no translation in the siteaccess language, and the blocks inside it, are left out; a block with no main text is never hidden). Set it per siteaccess.
- **Main language and language limitation.** A layout has a main language (`expLayoutsMainLanguageChange` swaps it with a translation language once every translatable field has a translation). The edit policies of `explayouts`, `explayouts_ui` and `explayouts_ui_api` take an optional `Language` limitation; `transfer_import` and `transfer_export` take none.
- **Database schema for translated layouts.** The table `explayouts_block_parameter_translation` and the column
  `explayouts_layout.main_language_code` are in the schema files of every supported database, in the MongoDB
  description and in `share/db_schema.dba`. An existing installation runs
  `php extension/explayouts/bin/php/upgrade.php -s <siteaccess> [--dry-run]` once per database, before the new code
  serves requests (see INSTALL.md, "Upgrading the database schema"). Until then the layouts are not shown and the
  setup and dashboard views say that the upgrade is pending, instead of failing on an unknown column.

## 1.4.56 (2026-12-02)

- Updated: The admin templates and the stylesheet of explayouts use the admin4 palette tokens instead of fixed
  colours, and the action buttons carry their Bootstrap icons (pull request #26 by ekke).

## 1.4.54 (2026-12-01)

- Added: A third layout group, `mail`, for layouts an extension renders into mails: a layout type with `Group=mail`
  (`expLayoutsLayoutType::GROUP_MAIL`, `isMailType()`, `getAvailableTypes( 'mail' )`). explayouts ships no mail type
  and no mail block; the extension that renders mails declares them.
- Added: The blocks of mail layouts are declared in `[MailBlockSettings] AvailableBlocks[]` with their mail rendering
  in `[MailBlock_<identifier>]` (`HtmlTemplate`, `TextTemplate`, optional `ViewTypes[]`); a block with `Group=mail` in
  its definition is for mail layouts only. `expLayoutsBlockHandlerFactory::getMailBlocks()`, `mailTemplates()`,
  `mailViewTypes()`, `blockGroup()`, `blocksForGroup()` and `allowedInGroup()` read them. Described in
  doc/mail-layouts.md, with a commented example in settings/explayouts.ini.append.php.
- Updated: The resolver draws only site layouts for a page (`expLayoutsResolver::isSiteLayout()`): a rule naming a
  mail layout is passed over, a default layout that is one is not used. The rule list of the administration marks
  such a rule as not applied.
- Updated: The layout edit view of the administration offers the layout types and blocks of the layout's own group
  and refuses a block not offered there (a mail-only block in a site layout, a block without mail rendering in a mail
  layout). Before, an admin layout was offered the site types.
- Updated: `getAvailableTypes()` reads a `Group=` value it does not know as `site`, as `getGroup()` always did; such a
  type is listed with the site types now.
- Added: Tests without the kernel for the groups and the mail blocks (`tests/explayoutslayouttypegrouptest.php`,
  `tests/explayoutsmailblockstest.php`, eZINI stand-in `tests/fixtures/inistandin.php`); CI runs them, the resolver
  test and the views test on PHP 7.4 and 8.0 to 8.5.

## 1.4.53 (2026-11-25)

- Added: A slider that follows the block's settings in the Design tab, for the slider of any design: the part
  `explayouts/block/parts/slick_attributes.tpl` writes slick's class and settings attribute from Thumbnails per
  row/slide, next and previous buttons, pagination, infinite loop, fade and autoplay; the mapping is PHP
  (`expLayoutsSliderSettings`, the operator `explayouts_slider_settings`), so it costs microseconds, not a template's
  worth of operators. From cjw_themes_jumper's pull request #11.
- Added: The template block `image` in the standard design: the image of the page the layout is drawn for (`$node`,
  else the node of `$module_result.content_info`, as in the layout preview), the first field of
  `[PageImageSettings] AttributeIdentifiers[]` in `ImageAlias`, with width, height and alternative text, styled by
  `.slb-page-image`. From cjw_themes_jumper's pull request #12.
- Added: A test without the kernel for the slider settings (`tests/explayoutsslidersettingstest.php`); CI runs it and
  the safe value test on PHP 7.4 and 8.0 to 8.5. The patterns are described in doc/USAGE.md.

## 1.4.52 (2026-11-25)

- Added: The siteaccess of a layout, from the siteaccess condition of its rules, else the site whose RootNode lies deepest above a node the layout is mapped to (expLayoutsPreviewSiteAccess::resolveForLayout()), for the layout editor and the layout preview; an administration that serves several sites previews each layout in its own site (pull request #23).
- Added: Item view types per view type (ViewTypeItemViewTypes), hidden view types (HiddenViewTypes) and hidden parameters (HiddenParameters, ViewTypeHiddenParameters) in the settings of a block definition (pull request #24).
- Updated: The parameter of the template block is called Template block name (pull request #24).
- Added: A CI workflow (php -l on PHP 7.4 and 8.0 to 8.5, extension.xml, version parity).

## 1.4.51 (2026-11-14)

- Added: Item view types in the settings: `ItemViewTypes[<item view type>]=<label>` of `[BlockDefinition_<identifier>]` adds item view types after the handler's own list; every view type of a definition offers all of them (from Marco-JAC's pull request #21). `expLayoutsBlockHandlerFactory::itemViewTypes()` gives the list, and `getBlockInfo()` carries it as `item_view_types`.
- Added: The list block offers the item views of its zig-zag and accordion view types, `zigzag` and `accordion`.
- Added: The block definitions can be read from the settings of another siteaccess (`expLayoutsBlockHandlerFactory::useSiteAccess()`, `settings()`), for the layout editor in an administration.
- Added: The block edit view of the administration (admin and admin4) offers the item view types of a block, with "Default of the view type" for none, and stores only an item view type of the definition, none or the stored one.
- Fixed: The rich text block offers `rich_text`, the view type of the upstream rich text block, which imported layouts keep.
- Fixed: A view type a design lists again is offered once.
- Fixed: Gallery and carousel images carry the web root of an installation served from a sub path (`expLayoutsSafeValue::webRootUrl()`, as `ezroot('no')` writes it), in the site and in the layout editor's previews.
- Fixed: The layout list and the layout edit form link the editor and the list through the installation's address (ezurl), not from the server root.
- Fixed: The tests run under PHPUnit 9, the last PHPUnit for PHP 8.0, as under PHPUnit 10 and later; the resolver and debug bar test scripts reach private members on PHP 8.0 too; the block debug output escapes the same on PHP 8.0 as on 8.1+ (from Marco-JAC's pull request #22).
- Updated: The documentation describes item view types with a settings example, images in a sub path and how to run the tests; the README names PHP 8.0 as the lowest PHP.

## 1.4.50 (2026-11-03)

- Updated: The image viewer's labels (Image viewer, Close, Previous image, Next image, Open page, %current of %total) are translated into German.

## 1.4.49 (2026-11-03)

- Updated: The admin template edit, template create and toolbar views use the three-column admin layout (rule targets moved in the admin layouts seed).
- Updated: The product is called Exponential Layouts in the documentation.

## 1.4.48 (2026-10-29)

- Updated: One copyright notice, Exponential Foundation and 7x.

## 1.4.47 (2026-10-29)

- Updated: One copyright notice, Exponential Foundation and 7x.

## 1.4.46 (2026-10-29)

- Updated: The admin stylesheets use the shared admin tokens for weights, durations, radii, table headers and muted text, with the old values as fallbacks where a design has no tokens.

## 1.4.45 (2026-10-28)

- Added: Translations into 59 more languages: aka-GH, arc-IQ, asm-IN, aze-AZ, bel-BY, bho-IN, bod-CN, ceb-PH, che-RU,
  ckb-IQ, cym-GB, eng-AU, eus-ES, fil-PH, ful-SN, gla-GB, glg-ES, haw-US, huy-IL, hye-AM, ind-ID, jav-ID, kat-GE,
  kaz-KZ, khm-KH, kik-KE, kin-RW, kir-KG, lao-LA, lin-CD, ltz-LU, lug-UG, mai-IN, mkd-MK, mlg-MG, mon-MN, mri-NZ,
  msa-MY, mya-MM, nep-NP, orm-ET, pcm-NG, pnb-PK, run-BI, sin-LK, sna-ZW, snd-PK, sun-ID, syr-IQ, tat-RU, tgk-TJ,
  tha-TH, tir-ET, tuk-TM, uig-CN, uzb-UZ, vie-VN, wol-SN and yid-US.
- Updated: The ara-SA, bos-BA, dsb-DE, ell-GR, est-EE, fas-IR, fin-FI, fre-FR, gle-IE, hin-IN, hun-HU, isl-IS, jpn-JP,
  kal-GL, kor-KR, kur-TR, lav-LV, mlt-MT, pus-AF, ron-RO, slk-SK, slv-SI, sqi-AL, swa-KE and ukr-UA translations are
  complete.

## 1.4.44 (2026-10-26)

- Added: Chinese translations in Simplified (chi-CN) and Traditional (chi-TW) script; chi-HK falls back to chi-TW,
  from ekked's pull request #20.
- Added: Translations into seventeen languages from South Asia and Africa: Bengali, Urdu, Marathi, Telugu, Tamil,
  Gujarati, Kannada, Malayalam, Punjabi, Odia, Hausa, Amharic, Yoruba, Igbo, isiZulu, Somali and isiXhosa, from
  ekked's pull request #19.
- Added: Russian, Catalan, Serbian (Cyrillic and Latin), Bulgarian, Lithuanian, Portuguese (Portugal) and Afrikaans
  translations, from ekked's pull request #18.
- Added: Translations into eighteen more administration languages: Hindi, Korean, Bosnian, Lower Sorbian, Estonian,
  Irish, Icelandic, Greenlandic, Latvian, Hungarian, Maltese, Romanian, Albanian, Slovak, Slovenian, Japanese, Greek
  and Finnish, from ekked's pull request #17.
- Added: Swahili (Kenya) translation, from ekked's pull request #15.
- Fixed: Translations that contradicted their language guide: wrong meanings, glossary breaches, forms of address,
  typos and English left in the text, from ekked's pull request #16.

## 1.4.42 (2026-10-21)

### Fixed

- **Route targets match on the site.** A route target names the module view a page addresses: `content/search`,
  `user/*`, `content/view` (every content page), `*`. A URL alias counts as the content view it stands for, the front
  page as its `IndexPage`; a leading siteaccess segment is dropped. The path decides the answer, so it is cached like a
  path target. `fetch( 'explayouts', 'resolve_route_layout', hash() )` gives a pagelayout that lays out only content
  pages the layout a route rule chose for its other pages (the media design uses it).
- **Time conditions switch at their start and end.** An answer that depends on a `time` condition of a rule naming the
  page is cached until the next `from` or `to` of that condition (not for `CacheTTL`), and when that moment comes
  before the page cache's `[HttpCacheSettings] MaxAge`, the page is kept out of the page caches
  (`ezpRequestRuleKernel::keepOutOfSharedCaches()`, `Cache-Control: private, no-store`); on a cache hit too. A range
  that is over is cached as before. `query_parameter` answers stay uncached, so one address can be A/B tested
  (`/page` and `/page?variant=b`).
- **An extension's `AvailableBlocks[]` is kept wherever the extension is listed.** The lists other extensions add to
  (`AvailableBlocks[]` of `[BlockSettings]` and `[AdminBlockSettings]`, `AvailableQueries[]`, `SiteAccessMatch[]`,
  `AllowedTemplateRoots[]`) start without a reset line; the reset emptied what every extension read before explayouts
  had added (the media design's `product_highlight` block was never offered). A block listed twice is offered once.
  To replace a list, put the reset line in `settings/override/` or a siteaccess.
- **The `ext:explayouts:*` helpers run on their own.** `./console ext:explayouts:block_list`, `layout_info`,
  `collection_list`, `layout_copy`, `layout_list`, `rule_list`, `share_create` and the other helpers of `bin/php/`
  ended with `Class "..." not found`: they were written for `bin/php/ezexec.php`. Each now starts Exponential through
  `bin/php/inc/standalone.php` when it is not run through ezexec (`-s <siteaccess>` works); under ezexec nothing
  changes.

## 1.4.41 (2026-10-20)

### Changed (check before upgrading)

- **A rule without a target matches no page.** It used to match every page. The catch-all is the target
  `path_info_prefix` `/`.
- **A condition of an unknown type is never met.** It used to be ignored, so the rule applied everywhere.
  `ibexa_content_type` is read as the class condition.
- Answers that depend on a `query_parameter` or `time` condition are no longer cached; the resolver cache is pruned
  to `[ResolverSettings] CacheMaxEntries` (5000).
- **Imports create a draft.** Rules of an export come along disabled and with known target and condition types only;
  layout type, block definitions and view types must be ones of the settings; a zone links to a shared layout by its
  identifier only. Both export forms import (this extension's and the layout editor's).
- The classic views save nothing when a form is refused (unknown types, values of the wrong kind) and clear the
  resolver cache after every write; the rule list shows disabled rules too.
- The Layouts tab of the node view is drawn and filled only for users with `explayouts/read`.
- Block values that reach markup are checked: links (http, https, mailto, tel or relative), embeds, colors, CSS
  classes, the element of a title, template names of the template block and of included block templates.
- The layout preview and Load more from the administration render in the administration's public siteaccess
  (`expLayoutsPreviewSiteAccess`, `[PreviewSettings] SiteAccess`), never in one with another database.

### Added (parity with netgen/layouts-standard)

- **Markdown block renders Markdown** (the reference: `markdown_to_html`). With `league/commonmark` installed it is
  CommonMark with HTML in the text escaped, unsafe links dropped and the nesting limited; links with another scheme
  than http, https, mailto and tel become text, images from other hosts become links (inside a link: their text).
  Without the library a scanner of its own (no backtracking patterns, linear in the text) renders headings,
  paragraphs, lists, quotes, code, emphasis, links and images of the site the way CommonMark does
  (`expLayoutsMarkdown`). Suggested in `composer.json`.
- **Two columns** has the view types `two_columns_50_50` (first, as in the reference), `_33_66` and `_66_33`;
  **three columns** `three_columns_33_33_33`, `_50_25_25`, `_25_50_25` and `_25_25_50` (a block stored as
  `three_columns` renders 33:33:33); the view types are named (`ViewTypeNames[]`).
- **Layout types `layout_3`, `layout_5` and `layout_6`** of the reference, and templates for `layout_1` to `layout_6`
  with the reference's grid (`layout_4` showed its zones one under the other).
- **External video**: service (YouTube, Vimeo, Dailymotion) and video id as in the reference, and a caption; the
  address field stays for existing blocks. YouTube plays from youtube-nocookie.com, Vimeo with `dnt=1`.
- **Map**: latitude, longitude, zoom (0-20), map type and marker as in the reference. With
  `[MapSettings] GoogleMapsApiKey` the map is Google's Maps Embed API, without it OpenStreetMap; the embed address
  stays for existing blocks.
- Video and map load after a click in the standard templates (`javascript/explayouts_embed.js`): no request to the
  other host before. Their addresses are addresses of another host only: `//host/...` is read as https, a page of
  this site is refused (it would sit in a frame with scripts and its own origin, outside any sandbox).
- **Gallery blocks**: the reference's design parameters next/previous, pagination, infinite loop, transition,
  autoplay with its time, thumbnails to move, details and details on hover, each for the view types the reference
  offers it for - with two deliberate exceptions: the autoplay time is offered for the slider too (the reference's
  slider plays automatically but leaves the time out), and `number_of_thumbnails` and `enable_lightbox`, which this
  port had before, stay offered for all five gallery view types (the reference limits the lightbox to the grid
  gallery and the thumbnails to grid gallery and sushi bar).
- Selects for the title's HTML tag (h1-h6, p, div), the button's style (default, highlighted, link) and target.
- Heading level for the component blocks (hero, about, features, lead); features take a list of features
  (`Title|Text` per line, `expLayoutsFeaturesBlockHandler`).
- Number fields carry min and max where the reference has them.
- **Content and Design tab as in the reference**: `[BlockDefinition_<id>] ContentParameters[]` names the parameters
  of the group "content" (the block's text, links, images, video, map); the layout editor shows them in the Content
  tab with the block label and the collection, all others in the Design tab (`expLayoutsBlockHandlerFactory::
  parameterGroup()`). A definition without the list keeps every parameter in the Design tab.
- View type names for the list block.
- Gallery blocks show their items, offer the gallery view types and open a lightbox (`javascript/explayouts_lightbox.js`).
- `bin/php/install_admin_layouts.php` installs the explayouts tables, the base layout and the admin layouts of admin4l
  into the database of one siteaccess (MySQL/MariaDB; `DRY=1` for a dry run).
- Translations: French, Ukrainian, Arabic, Persian, Pashto and Kurdish (Kurmanji); more messages for Polish, Turkish,
  Italian, Brazilian Portuguese, Swedish, Dutch, Czech, Norwegian, Danish and Croatian.

### Fixed

- The export of the layout list failed: the class is `expLayoutsExporter` again (the old name stays as an alias).
- The scripts under `bin/php` read their arguments when run through `bin/php/ezexec.php`.
- The content component blocks `exp_component_*` have a standard template.
- The layout type `admin_full` declares no `main_top` and `main_bottom` zones, and the admin layout seed carries no
  zones or breadcrumb block that it no longer declares.

### Upgrade

- **Markdown blocks stored before** were printed with `nl2br`: every line break was a break. To keep their look,
  `explayouts.ini [MarkdownSettings] HardBreaks` is `enabled` by default. CommonMark (and the reference) joins the
  lines of a paragraph; set `HardBreaks=disabled` for that, and end a line with two spaces or a backslash where a
  break is meant.
- Video and map blocks whose address is a path on this site show nothing any more; enter the address of the player
  or map.

- New classes (`expLayoutsSafeValue`, `expLayoutsPreviewSiteAccess`, `expLayoutsMarkdown`,
  `expLayoutsFeaturesBlockHandler`) and template operators: run
  `php bin/php/ezpgenerateautoloads.php -e` and clear the INI and template caches.
- Run `php bin/php/ezexec.php -s <siteaccess> extension/explayouts/bin/php/check_rules.php` to list enabled rules
  without a target and targets or conditions of an unknown type.
