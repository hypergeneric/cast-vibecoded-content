# Vibecode Cast

Version 1.2.1. Turn AI-generated HTML into reusable WordPress content. Save it once, preview it at different sizes, and place it with a block or shortcode.

The plugin works independently with sanitized HTML and safe inline CSS. No AI subscription, external service, companion plugin, or custom theme is required. Authored JavaScript, forms, embedded frames and stylesheet blocks are not supported.

## Getting started

1. Open **Vibecode Casts → Agent skill** and copy the instructions into your preferred AI tool.
2. Ask it for an HTML section with inline CSS, using those instructions.
3. Choose **Add Cast**, give it a title, and paste or import the HTML under **HTML Content**.
4. Save the Cast, inspect the desktop/tablet/mobile previews, and set heights under **Breakpoints**.
5. Add the **Vibecode Cast** block to a page, or copy the shortcode from **Placement**.

Saving source changes updates every placement. Preview shows saved content. Check expanded disclosures and narrow containers: undersized heights clip content. Native revisions provide undo history.

See [readme.txt](readme.txt) for user FAQs and the following sections for developer workflows.

One library, native revisions and reusable assets, HTML sanitizer, sparse container-relative height assignments, tabbed editor and generated authoring instructions. Administrators manage source by default; ordinary editors place available items.

No uninstall cleanup deletes content. No external AI service is required. Source HTML lives in `_vibecode_cast_code`; existing public identifiers remain stable.

## Local authoring and portable packages

Base provides `wp cast` with either Static or Extended active. Every command requires an explicit `--user=<login|id|email>` with Cast source permission. Extended still requires its security acknowledgment and execution permission. No MCP server or external service is needed for local CLI work.

```sh
wp cast skill export --output=./cast-work/skill --user=author
wp cast create --title="Service overview" --file=./cast-work/service-overview.html --heights='{"base":800,"md":500}' --user=author
wp cast list --format=json --user=author
wp cast get 742 --format=json --user=author
wp cast update 742 --file=./cast-work/service-overview.html --user=author
wp cast export 742 --output=./cast-work/service-overview.cast.json --user=author
```

Replace the example ID with the ID returned by your installation. `create` defaults to the active authoring mode and makes a new asset immediately available for placement; `--mode=static` explicitly creates sanitized Static content. `get --format=html` returns the active source. `list` accepts `--page`, `--limit` (1–100), `--status`, and `--format=table|json`; JSON includes `nextPage`. Unauthorized records are omitted, so a page can be sparse. Export paths must not already exist. Skill export creates a new directory containing current instructions and supporting assets from the same providers used by the admin Skill download.

On the destination, using its local WP-CLI:

```sh
wp cast import --file=service-overview.cast.json --check --user=author
wp cast import --file=service-overview.cast.json --user=author
# When the same UUID already exists, explicitly replace its contents:
wp cast import --file=service-overview.cast.json --update --user=author
wp cast placement 913 --user=author
```

`--check` reports the matching destination Cast and warnings without writing. A new UUID creates a reusable asset with a destination-local post ID. An existing UUID requires `--update`. Replacement retains private/scheduled visibility restrictions and the destination's native WordPress revisions. Authorized source updates affect all placements immediately, exactly as in the editor. There is no separate Cast publish/submit operation. `wp cast delete ID` moves it to trash, removing all placements; source and revisions remain. No import transfers authors, publication status, permissions, revision history, or site settings. A package cannot silently downgrade an existing Extended Cast to Static.

A marketer can edit the production Cast normally. To resume local development, export the latest production package and import it locally with `--update`. The UUID identifies the same Cast, and each site's revisions provide its own undo history. A content-derived change identifier supports preview refresh; there is no revision ancestry, synchronization lock, merge or automatic synchronization.

The editor and library popup share one preview surface with Desktop, Tablet and Mobile icon buttons. Desktop is selected initially and fills the available preview area. Tablet uses the middle registered breakpoint; Mobile uses the smallest breakpoint, with a representative 375px viewport (or less for narrower ranges) when that breakpoint starts at zero. Device switching changes only the preview width, not the saved Cast configuration.

In WordPress, use **HTML Content → Import HTML or Cast package**. HTML replaces only the unsaved source; a JSON package loads the title, source, heights and feature selections after confirmation. Review and use the Save Cast button; Preview continues to show saved content until then. To import a new UUID, start with Add Cast. If the UUID matches another Cast, the picker offers a link to open it instead of changing the current editor. The Cast editor's **Placement → Export Cast package** downloads JSON. There is no separate import screen.

The package is ordinary JSON:

```json
{
  "schema": "vibecast-package/v1",
  "uuid": "6ec29bad-2791-4f82-9f7b-43a0115a3cf5",
  "cast": {
    "title": "Service overview",
    "mode": "static",
    "source": "<!doctype html><html>...</html>",
    "heights": {"base": 800, "md": 500},
    "features": {}
  },
  "site": {
    "features": [],
    "breakpoints": {"base": 0, "md": 768}
  }
}
```

The optional `site` object is advisory. Missing integrations or changed breakpoint widths produce warnings; they do not install code or block an otherwise valid import. Unknown feature selections and breakpoint heights remain stored but inactive. Unsupported choices in an installed feature fall back to that integration's default. An unavailable render mode is an error because importing executable HTML as Static would lose content. Supplied heights/features replace those registered settings; omitted fields in an ordinary update remain unchanged. Existing unknown settings are retained according to the storage contract.

Source is limited to 2 MiB. Packages contain source/configuration, not media or theme binaries; absolute asset URLs, integrations, runtime permissions and behavior still need review on the destination. The package carries no credentials and does not change the iframe sandbox. Preview links open the authenticated WordPress editor. Local shell users remain trusted WordPress operators; `--user` is capability selection, not a replacement for SSH/OS access control.

Developer APIs: `Authoring::create/update/get/listing/placement/delete`, `Packages::export/inspect/import`, and `Storage::save` share the existing mode permissions, sanitizers and native revisions. The CLI and admin package screen call these directly. `Storage::save($id, $input, $mode)` optionally selects an installed mode for portable imports while preserving the existing no-downgrade rule. Generated Skill assets now use `Skills::files($mode)` in both CLI and Extended ZIP downloads.

Remote authoring uses standalone RogueConnect. Tools include create_cast, update_cast, get_cast_placement and delete_cast; read the installed product instructions before using them. Shared edits affect every placement. Deletion requires the vibecast:delete scope. Cast creation does not publish the page containing it.

Bundled Skill prose lives in `skills/header.md` and `skills/sections/*.md`. PHP retains the section structure, dynamic site data and extension filters; all Skill outputs use the same renderer. See `skills/README.md` when editing these fragments.

The picker reads local HTML/JSON as text and sends it to a nonce-protected, authenticated WordPress AJAX inspection endpoint. It creates no media attachment and does not globally permit JSON uploads in the Media Library. JSON must match the Cast package schema. Both inspection and Save/Update enforce permissions and UUID/mode rules. Server request-size limits still apply; malformed or blocked requests leave editor fields unchanged.

## Asset lifecycle

The existing CPT, source/meta keys, IDs, UUIDs, native revisions, shortcode and block representation are unchanged. New assets use internal WordPress publish status after a successful save; the UI has a Save Cast button and no publication workflow. Cast authoring is one grant, independent of placement. Existing status values are not bulk-migrated, and explicit saves make draft/pending items available. Private, scheduled and password-protected items retain their restrictions.

`Authoring::placement($id)` returns the native block, existing shortcode and change identifier for an authorized available Cast. It does not expose source. The same identifier is returned by source-authorized get. This contract lets future RogueBuild composition and preview code avoid private metadata.

## Theme Casts and Editable Casts

Themes and plugins may register read-only collections without creating posts or
synchronizing source into the database:

```php
add_filter('cast_vibecoded_content_collections', function (array $collections): array {
    $collections['my-theme'] = get_stylesheet_directory() . '/casts';
    return $collections;
});
```

The directory contains `casts.json` and authored/built HTML documents:

```json
{
  "schema": "vibecast-collection/v1",
  "casts": [{
    "uuid": "6ec29bad-2791-4f82-9f7b-43a0115a3cf5",
    "title": "Customer profile",
    "mode": "static",
    "source": "customer-profile.html",
    "heights": {"base": 400, "md": 560},
    "features": {"color-scheme": "system"}
  }]
}
```

Keep UUIDs permanent. `source` is a readable file within the registered directory;
symlinks and relative traversal cannot escape it. Manifests are capped at 1 MiB;
source documents use the existing 2 MiB limit. Malformed entries and missing files
are unavailable. Duplicate UUIDs across file collections are ambiguous and all
conflicting entries are excluded. Collection keys identify ownership, not identity.
Registration is trusted installed PHP, never a path supplied by a REST request.

Files are authoritative on every request; no posts, options, IDs, revisions or
synchronization records are created. Deploying/rolling back files changes the
content; normal page-cache invalidation still applies. Removing a collection/file
leaves its placements intact and displays the unavailable state. Collections are
resolved in the current site's theme/filter context, including multisite switches.

The unified **Cast Library** lists Theme Casts and Editable Casts. Editable Casts with deletion permission have selection checkboxes and native **Move to Trash** bulk controls. Theme Casts cannot be selected. Bulk trash checks every selected record before writing, verifies results, and reports failed IDs for inspection. All placements of trashed Casts become unavailable; use the native Trash view to restore them. Bulk trash is unavailable when WordPress trash is disabled. Preview is a row-hover action that opens WordPress’s modal; source/configuration are available through export or the application tools. A dedicated column shows each shortcode. Theme Cast Last Modified uses the source HTML file’s mtime, displayed in the site timezone; deployments may reset that timestamp. Content hashes, not mtimes, continue to drive preview refresh. Theme Casts are
read-only: inspect source/settings, preview, export, place or duplicate them. Source,
default heights and feature selections cannot be edited or deleted through WordPress.
Editable Casts retain their normal editor, revisions and trash. Duplication of either
kind creates a new database asset with a fresh UUID; existing placements are unchanged.
A placement-specific height override does not change the underlying Theme Cast.

Use `Renderer::reference('theme:UUID', $height, $preview)` for a Theme Cast or a numeric
post ID for an Editable Cast. `Renderer::render(int $id)` remains supported. Native
blocks use `reference: "theme:UUID"`; existing numeric `id` attributes retain their
meaning. Shortcodes accept `ref="theme:UUID"`. Legacy `builtin:UUID` references remain
readable, including in previously saved blocks, shortcodes and theme integrations.
New references are canonical `theme:UUID`; UUIDs are never regenerated by renaming.

The source-authorized `Authoring::get/placement/render_placement/duplicate` and
`Packages::export` accept numeric IDs or Theme references. `Authoring::listing` provides
one paginated stream (Theme references first, sorted by reference, then ascending post
IDs), without loading database source into summary results. Each result includes
`storage` (`theme` or `wordpress`) and `readOnly`. Continue through `nextPage` even when
permissions leave a sparse page. `id` is an integer for Editable Casts and a `theme:UUID`
string for Theme Casts. Theme results additionally include `reference`.

The placement picker uses the same identity model; its Theme rows retain `id: 0` plus
`reference` for the existing Gutenberg/ACF picker contract. Authenticated previews use
`/cast-vibecoded-content/v1/theme/UUID`; `/builtins/UUID` remains a compatibility alias.
Source/export/duplication require source permission, independently of placement access.
Extended execution acknowledgment, capability filters, sandbox and CSP remain enforced.
Theme source URLs are not exposed as management API paths.

CLI uses the same operations:

```sh
wp cast list --user=AUTHOR
wp cast get theme:UUID --user=AUTHOR
wp cast placement theme:UUID --user=AUTHOR
wp cast export theme:UUID --output=/new/path/cast.json --user=AUTHOR
wp cast duplicate theme:UUID --user=AUTHOR
```

MCP uses the same `id` argument (integer or Theme reference), with `duplicate_cast`
requiring `vibecast:create`. Read access does not authorize duplication. Export retains
the source UUID; ordinary package import writes only database assets, never theme files.
To create an independent editable identity, use duplicate rather than import/replace.

RogueBuild structured placement uses `fields: {"id":"theme:UUID"}`. Updates switch
identity atomically in the serialized block, preserving unrelated attributes. Authenticated
native draft polling tracks file source and manifest settings through content hashes,
refreshing affected Cast slots without reloading native content. Template-generated Casts
and ACF media-wrapper placements remain outside RogueBuild's existing reference scanner;
those integrations render current files on the next page request. Full-page caches still
need normal deployment invalidation. Theme edits are developer operations, not MCP writes.

A collection ships documents, not an asset bundler. Use self-contained HTML or
explicit deployment-safe asset URLs; the provider does not rewrite local URLs or
serve arbitrary filesystem files. Features and their host/document scripts remain
integration-owned, exactly as for CMS Casts.

Mode integration: repository documents receive ID `0` plus `title`, `state`, and
`repository_reference` in their render context. The bundled Extended mode supports
these fields and allows authorized placement previews without inventing a post.
The `cast_vibecoded_content_frame_actions` filter receives an additional fourth
argument, the resolved mode name; existing three-argument callbacks remain valid.
No `Mode` interface method signatures or stored CMS metadata changed.

## Changes in 1.2.1

Normal saves use the authorized editor mode. Explicit imports use the approved package mode. MCP updates without a mode retain the saved mode.

## Changes in 1.2.0

Reports shared-source changes and tool activity to compatible MCP transports. Base API remains 2.
