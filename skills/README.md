# Authoring Skill source

Edit the bundled prose in `header.md` and `sections/*.md`. These are source fragments; the agent receives a single generated `SKILL.md`, not this directory.

`includes/class-skills.php` defines section order, headings and stable block identifiers. Each section file corresponds to a `section-block` pair, such as `publishing-cli.md`. Keep those identifiers stable: Extended and theme integrations use them to replace or augment the shared guidance.

`creation-format.md` uses `{{supported_tags}}`, replaced with the actual sanitizer's supported tags. Breakpoint definitions, registered features, client guidance and Extended's runtime/security information remain generated from their existing PHP providers and filters. Markdown files do not authorize capabilities or change runtime policy.

Copy, Markdown download, Skill ZIP and CLI export all use the same renderer. No database storage, Markdown parser or build step is needed. Include this entire directory when distributing the plugin. Site-specific customizations belong in the existing filters/settings because plugin updates replace these bundled files.
