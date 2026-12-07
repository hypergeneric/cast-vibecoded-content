Local developers use `wp cast` (or `lando wp cast`) with an explicit authorized `--user=<login>`. Local operations do not require RogueConnect.

```sh
wp cast skill export --output=cast-work/skill --user=author
wp cast create --title="Calculator" --file=calculator.html --heights='{"base":800,"md":500}' --user=author
wp cast get 123 --format=json --user=author
wp cast update 123 --file=calculator.html --user=author
wp cast placement 123 --user=author
wp cast export 123 --output=calculator.cast.json --user=author
wp cast import --file=calculator.cast.json --user=author
wp cast delete 123 --user=author
```

New Casts and new-UUID imports are immediately available for placement. Existing UUID imports require `--update`; this changes every placement and retains private/scheduled visibility restrictions. Packages contain source, mode, heights, feature selections and a stable UUID; revision histories stay local. Inspect missing-integration warnings and the saved preview on the destination. HTML remains supported by create/update --file. Theme assets and URLs must exist on the destination.

With RogueConnect, retrieve discover_site and get_authoring_instructions, then use list_casts, get_cast, create_cast, update_cast, get_cast_placement, get_cast_preview, export_cast and delete_cast. Deletion requires its own OAuth scope. Publishing a containing page remains a separate authorized content operation.
