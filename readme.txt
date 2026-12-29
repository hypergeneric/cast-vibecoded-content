=== Vibecode Cast ===
Contributors: michaelsablone
Tags: html, reusable content, shortcode, gutenberg, ai
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Bring AI-created HTML into your existing WordPress website. Create, preview, publish, and reuse custom content with blocks or shortcodes.

== Description ==

**Your website doesn't need to be AI-generated to benefit from AI.**

Have an idea for something your website doesn't have today? Create it with your favorite AI tool, bring it into WordPress, and make it part of the site you already have.

Create custom layouts, feature grids, comparisons, announcements, FAQs, and more. Save them as reusable Casts, preview them across screen sizes, and place them wherever Gutenberg blocks or shortcodes are supported.

**Create it. Cast it. Publish it. Done.**

Vibecode Cast opens up more creative possibilities for your existing website. No new page builder, theme replacement, or AI subscription required by the plugin.

= Create with any AI tool =

Use the tool you already know, try something new, or write the HTML yourself. There is no vendor lock-in or integrated AI account to configure. The optional Agent Skill gives your AI tool installation-specific instructions for generating compatible HTML. Vibecode Cast handles the WordPress side; it does not generate content itself.

= Keep your existing website =

WordPress already runs your website. Vibecode Cast lets you do more with it. Add custom content to your existing pages without changing your theme, adopting another page builder, or migrating to a new platform. The plugin works independently, with no companion plugin or special theme required.

= Build once, use anywhere =

Save a Cast in your library and reuse it across pages and posts. Update the original and every placement uses the change. Duplicate a Cast when you want an independent variation, and use native WordPress revisions to revisit earlier versions of editable Casts.

= Preview before publishing =

Inspect saved content at desktop, tablet, and mobile widths before adding it to a page. Configure heights for the container widths your design needs, including narrow columns and expanded FAQs. Saving changes to a Cast already in use updates its existing placements; there is no separate publish step for the Cast itself.

= Work your way =

Paste or import HTML in the WordPress editor. Place your Cast with the Gutenberg block or copy its shortcode. Prefer a local workflow? WP-CLI supports creating, updating, inspecting, duplicating, placing, importing, and exporting Casts, as well as exporting the current Agent Skill.

= Portable content, practical controls =

* Export and import Cast JSON packages containing source and configuration.
* Grant source-authoring access separately from permission to place existing Casts.
* Preview, export, place, or duplicate read-only Theme Casts registered by a theme or plugin.
* Configure breakpoints and integration features through developer filters.
* Manage editable Casts with native revisions, Trash, and Restore.

The bundled README documents WP-CLI commands, package identity and replacement rules, Theme Cast collections, and developer integration contracts.

= Supported HTML and responsive sizing =

The WordPress.org edition supports sanitized HTML and safe inline CSS. Casts render in isolated, sandboxed frames. Authored JavaScript, arbitrary stylesheet blocks, forms, and embedded frames are not supported. Native HTML disclosures using details and summary are supported. This edition is for reusable content sections, not arbitrary AI-generated applications.

Your theme's styles do not automatically apply inside a Cast. Include supported inline styles in the HTML, or use an explicit developer-provided integration.

Responsive heights are based on the available container width, not the whole browser window. Set a Base height, then add only the breakpoints you need. Missing heights inherit the preceding value. Heights are not measured automatically: inspect narrow layouts and expanded disclosures because content exceeding its saved height is clipped.

= Privacy =

The plugin does not connect to an AI service or send telemetry. You choose how to create your HTML. Images and other permitted resources referenced by authored content may make requests to their specified URLs when visitors view a Cast. Review those URLs before placing content on a public page.

== Installation ==

1. Install Vibecode Cast through Plugins > Add New, or upload the plugin ZIP, then activate it.
2. Start with existing HTML, write your own, or optionally copy the Agent Skill from Vibecode Casts > Agent skill into your preferred AI tool.
3. Choose Add Cast. Enter a title and paste or import supported HTML under HTML Content.
4. Click Save Cast. Inspect Preview at different widths and adjust Breakpoints as needed.
5. Add the Vibecode Cast Gutenberg block to a page, or use the shortcode shown under Placement, such as [cast-vibecoded-content id="123"]. Publish or update the page using your normal WordPress workflow.

== Frequently Asked Questions ==

= Does Vibecode Cast generate content for me? =
No. Use your preferred AI tool, existing HTML, or your own code. The optional Agent Skill helps AI tools produce HTML compatible with this installation. The plugin requires no AI account or subscription; your chosen AI tool may have its own pricing.

= Do I need a particular theme or page builder? =
No. Use the Gutenberg block or a shortcode wherever your existing setup supports them. Casts are isolated from the surrounding page; include supported inline styles in your HTML rather than relying on theme styles reaching inside the frame.

= Can I run JavaScript or paste an entire web application? =
No. This edition accepts sanitized HTML and safe inline CSS. It removes authored scripts, stylesheet blocks, forms, and unsupported markup. Give your AI tool the Agent Skill when you want help generating a compatible section.

= How do responsive heights work? =
The default thresholds are Base (0px), Small (640px), Medium (768px), and Large (1024px), measured against the container. Heights range from 100 to 10000 pixels. Missing heights inherit the previous value. Preview each layout and expanded disclosure; undersized heights clip content. Available static Casts also have a full-content view.

= When do my edits become visible? =
Saving an available Cast updates all of its placements. Preview shows saved content, not unsaved edits. Your site's page cache may need clearing before visitors see an update. Duplicate the Cast first if you want to develop an independent variation without changing its existing placements.

= Who can edit source? =
Administrators can manage source by default. Cast authoring permissions are configurable in the plugin settings. Placement access does not itself grant source-editing access.

= Can I move Casts between sites? =
Yes. Export a Cast package under Placement and import it using the HTML Content picker, or use WP-CLI. Packages contain source and configuration, not media files, revision history, credentials, or theme code. Review external URLs and any destination integration warnings. Existing matching UUIDs require explicit replacement. Importing a package does not automatically synchronize the sites.

= What are Theme Casts? =
Themes or plugins can register read-only HTML collections. These appear alongside editable Casts. You can place, preview, export, or duplicate them; their files are maintained by the developer. A normal installation does not require a collection.

= What happens when I move a Cast to Trash? =
Its placements become unavailable. Restore it from WordPress Trash to make it available again, subject to its visibility restrictions. WordPress can permanently delete trashed content through its normal empty-trash behavior or a manual permanent deletion. Theme Casts are read-only and cannot be trashed through the library.

= What happens if I deactivate or delete the plugin? =
The plugin retains saved Casts and revisions when deactivated or uninstalled. Its Gutenberg block and shortcode require the plugin to render content. Content you permanently delete through WordPress is not preserved by this retention behavior.

== Screenshots ==

1. Create a Cast — Paste or import HTML in the WordPress authoring workspace.
2. Preview at any size — Inspect responsive previews and configure container-relative breakpoint heights.
3. Choose who can create and edit Casts, and who can place them, using role-based permissions.

== Changelog ==

= 1.2.1 =
* Preserve the active editor mode on save and the stored mode on MCP updates without an explicit mode.

= 1.2.0 =
* Reports shared-source changes and tool activity to compatible MCP transports. Base API remains 2.

= 1.1.1 =
* Use Vibecode Cast for the plugin and block display names in WordPress and on WordPress.org. Existing block placements retain their identifiers.

= 1.1.0 =
* Register read-only theme Cast collections and place or duplicate their entries.
* Configure source authoring separately from placement.
* Isolate the embedding URL when a compatible extension renders an executable preview.

= 1.0.3 =
* Initial public release.
* Reusable HTML library with responsive previews.
* Gutenberg block and shortcode placement.
* Portable Cast packages and WP-CLI integration.
* Installation-specific AI authoring instructions.
