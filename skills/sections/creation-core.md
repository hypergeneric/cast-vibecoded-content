Create reusable content for an existing WordPress page. Return the complete updated HTML artifact for each revision, plus a JSON height map keyed by registered breakpoints. Do not require a second manually maintained version.


Discover existing Casts before creating one. The unified library contains Theme Casts
(file-backed, read-only) and Editable Casts (WordPress-managed). Inspect `storage` and
`readOnly`. Theme Casts support preview, source/package export and reuse using their
`theme:UUID` identifier. Never attempt to modify their source, default heights or settings
through WordPress, CLI or MCP. Use `duplicate_cast` / `wp cast duplicate` when authorized
to create an independent Editable Cast, then place that new ID. Duplication does not
replace existing placements. A developer's file deployment changes all placements of the
original Theme Cast. Legacy `builtin:UUID` identifiers are readable aliases. A fixed
placement height changes only that placement. Both kinds appear in paginated `list_casts`;
retrieve source only for relevant candidates.
