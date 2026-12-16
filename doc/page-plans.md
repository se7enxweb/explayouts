# Page plans: building a layout from a document

A page plan is a JSON document that describes a whole layout: its type, the blocks in each zone, their parameters,
translations and collections. The services of the `layouts` domain (`expLayoutsServices`) turn a plan into a layout
**draft**, attach the draft to a page, and publish it together with the page. They are used by the administration
interface of other packages, by MCP clients (through `expmcp`) and by the assistant of `expai`; every caller gets
the same validation and the same rights check, because every service runs with the rights of the calling user.

A draft is never visible on the site. Nothing in this document publishes a layout except the two events described
under [Publishing with the page](#publishing-with-the-page).

## The services

| Service | Writes | What it does |
| --- | --- | --- |
| `types` | no | the layout types with their zones |
| `blockDefinitions` | no | the enabled block definitions with parameters, translatable parameters and view types |
| `layout( id )` | no | a layout (published or draft) with zones, blocks, translations, collections, rules and translation status |
| `translationStatus( id )` | no | the status of every translatable field per language |
| `createDraftFromPlan` | yes | POST `plan`, `refs`: validates the whole plan, then writes a layout draft |
| `updateDraft( id )` | yes | POST `patch`: parameters, translations, order and collections of blocks of a draft, validated as a whole |
| `createDraftOf( id )` | yes | a draft of a published layout (the existing draft when there is one) |
| `attachToNode( id, node )` | yes | a rule that stays inactive until the layout is published |

The services are reached through the remote services route (`ezjscore/call/explayouts::<method>`), through the
tools of an MCP server ([README](../README.md), section Services), and in process through
`expServiceBase::invoke()`. The class defines itself only when `expservices` is active, so the rest of the package
works without it, and the write services answer 404 without `explayouts_core`.

Every write is recorded in the audit trail as `content.explayouts.service.<method>` with the caller and the layout
written. A write refused with a validation answer, and a call that wrote nothing, is not recorded.

## The plan format

```json
{
  "plan": 1,
  "name": "Autumn campaign",
  "layout_type": "1_column",
  "main_language": "eng-GB",
  "zones": {
    "main": [
      {
        "definition": "hero",
        "view_type": "default",
        "parameters": { "title": "Autumn", "content": "Short text", "image_node": 142 },
        "translations": { "ger-DE": { "title": "Herbst", "content": "Kurzer Text" } }
      },
      {
        "definition": "list",
        "view_type": "default",
        "collection": { "type": "manual", "items": [ { "object": "item:2" }, { "object": 57 } ] }
      }
    ]
  }
}
```

- `plan` is the format version (1). `layout_type` and the zone names come from `types`.
- A block has `definition` and `view_type` (from `blockDefinitions`), `parameters` (name to value),
  `translations` (language to name to value) and optionally `collection`.
- `translations` may hold only parameters the definition lists as translatable (`TranslatableParameters[]`) and
  only languages the site has. The main language is `main_language`; the parameter values are its text.
- `collection` is `{ "type": "manual", "items": [ { "object": <object id or "item:<n>"> } ] }` or
  `{ "type": "query", "query": { … } }`. The caller resolves each `item:<n>` to an object id in the `refs` map of
  the call (`"refs": { "item:2": 311 }`). A manual collection holds nodes, so an item is stored as the object's
  main node. An object that is not published yet has no node: it is stored as a pending item, which the manual
  query skips until the object is published and the item becomes the node (see below).
- The whole plan is validated before anything is written (`expLayoutsPlanValidator`): definitions, view types, zone
  names, parameter names, translations of non-translatable parameters, languages, unresolved references. The answer
  names every problem; an invalid plan writes nothing.
- `[ServiceSettings] MaxBlocksPerPlan` (default 40) limits the blocks of one plan in all its zones.

The vocabulary (definition identifiers, view types, parameter and translation maps) is the one of the export format of
layouts ([explayouts_core/doc/TRANSFER.md](../../explayouts_core/doc/TRANSFER.md)); a plan is written through the
core services, not through the importer.

## Images in blocks

A block that has an `image_url` parameter (hero, about, lead, features, card, image) also takes an optional
`image_node`: the node id of an image object. The block handler resolves it when the block is drawn, to the URL of the
image's `original` alias and to its alternative text, so the block follows the image when it is replaced or moved,
which a stored variation URL does not. Without a usable `image_node` (empty, a node that does not exist, one the
viewer may not see, or one without an image) the block falls back to `image_url`. A non-empty `image_alt` of the block
(`alt` for the image block) wins over the image's own alternative text. `image_node` is not translatable.

## Attaching a layout to a page

`attachToNode( id, node )` writes a rule that targets the node and is **disabled**. The rule remembers the layout's
*identifier* in `explayouts_rule.activate_with_layout`, which is the same for the draft and the published layout (ids
are not: one of the two publish paths deletes the draft row). The user needs the **edit** right on the node: with only
the read right, someone with `explayouts/edit` could prepare a layout on a page they may not change, which would
go live when somebody else publishes that page.

When the layout is published, the publish hook (`expLayoutsPublishHooks`) points the waiting rule to the published
layout, enables it and clears the wait, unless another enabled rule already has a `node` target for the same node. In
that case the rule stays disabled and waiting, the activation report and a debug warning name the blocking rule, and a
later publish tries again. (The test is by target, not by priority: a new rule is created above every other, so a
priority comparison would always let it win. Rules for catch-all paths do not count.)

When a layout row is deleted and no other row (draft or published) keeps its identifier, the rules waiting for that
identifier stop waiting (`expLayoutsPublishHooks::deleted()`, called by `expLayoutsCoreLayoutService::delete()`): the
identifier is free again, and a new layout that takes it must not activate a rule written for the deleted draft. The
rules stay disabled.

If the draft is the layout that an enabled rule already shows on that node, `attachToNode` returns that live rule and
writes nothing; the draft stays a draft until it is published in the layout editor, which updates the live rule.
Only disabled rules wait. A rule saved in the rule editor never waits.

## Publishing with the page

With `[ServiceSettings] PublishWithContent=enabled` (the default), the layout draft of a waiting rule is published
together with its page. Two listeners do it, both registered in `settings/site.ini.append.php` and both catching
every error, so they never stop the publication or the show operation:

- `content/publish` (`expLayoutsContentPublishListener::published`), raised by the publish operation after its
  workflows: publishes the draft of a waiting rule whose `node` target is the published node, **if that node is not
  invisible**. A page published hidden, or below a hidden page, keeps its layout a draft. The listener also turns
  pending collection items into the objects' main nodes.
- `content/hide` (`expLayoutsContentPublishListener::shown`): raised after a hide or show operation, see next
  section. When the node was shown, it publishes the waiting drafts whose `node` target is that node, or a node in its
  subtree that is now visible.

A page whose content waits for an approval workflow holds its layout too: the layout is published when the content
is, and only if the node is visible by then. With `PublishWithContent=disabled` nothing is published automatically and
the editor publishes the layout in the layout editor.

## The kernel event `content/hide`

`eZContentOperationCollection::changeHideStatus()` raises the event `content/hide` after it changed the node:

    ezpEvent::getInstance()->notify( 'content/hide', array( $nodeID, $hidden ) );

`$hidden` is the new state: `true` after hiding, `false` after showing (including the branch that shows a subtree). It
is raised once per call, only for a node that exists, and after the search index was told about the visibility. The
kernel's hide operation also has the workflow triggers `pre_hide` and `post_hide`, but those need a workflow
configured per site; the event works everywhere. Showing a page from the administration interface (*Reveal*) or from
code therefore releases its layout the same way. A kernel without the event leaves the layout a draft after a show; the
editor then publishes it in the layout editor.

The content jobs *hide* and *reveal* (large subtrees) and the workflow actions *hide* and *unhide* set the visibility
without this operation and raise no event.

## Preview

`explayouts/layout_preview/<layout id>/<status>` shows a layout; the status is the layout's own (a draft preview
shows the draft, not the published layout). An optional view parameter `/(language)/<code>` shows the translated
texts, with the main-language text standing in for a missing translation as on the site. A locale that is not a content
language of the site answers *not found*.

## Settings

| File | Setting | Meaning |
| --- | --- | --- |
| `explayouts.ini` | `[ServiceSettings] PublishWithContent` | publish a waiting layout draft with its page (`enabled`, default) |
| `explayouts.ini` | `[ServiceSettings] MaxBlocksPerPlan` | most blocks of one plan |
| `site.ini` | `[Event] Listeners[]` | the two listeners above (set by the extension) |
| `expmcp.ini` | `[Services] Enabled`, `AllowedReadDomains[]`, `AllowedWriteServices[]`, `[Security] AllowWrite` | exposure through an MCP server, off by default ([README](../README.md)) |

## Database

One column, `explayouts_rule.activate_with_layout` (varchar 255), in every schema of the package and in the
upgrade (`php extension/explayouts/bin/php/upgrade.php -s <siteaccess>`, see [INSTALL.md](../INSTALL.md)).
