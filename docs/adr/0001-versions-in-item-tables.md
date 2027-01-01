# Versions are rows in item's own table

Each version of an item is a complete row in item's table (e.g. `news`), with its texts in `resource` under that row's ID. The main row keeps the item's ID and always holds the live version, so saving moves the previous live content to a new row, and making an old version live swaps contents of the two rows. This way, IDs in URLs, menu links and other tables always lead to live content, and queries for a single item don't change.

## Considered Options

- **Separate table with copies of versions.** Nothing that reads content would have to change, but we decided not to add any tables.
- **Version number in `resource`, with language-independent fields stored there as well.** Item tables would keep one row per item, but those fields would be stored in two different ways.
- **New version always in the main row, even if it's a draft.** Simpler to save, but item's ID would lead to content that isn't live.

## Consequences

- Old versions and drafts are ordinary rows, so a query that doesn't filter them out would show them to visitors. Models therefore only return live rows by default (`VersionTrait`). Queries that don't use models have to filter by `is_live`.
- ID of a row that isn't the main one doesn't identify a version permanently, since contents move between rows. Use item's ID and version number.
- Galleries can't have versions yet, because images are deleted from disk as soon as they're removed from a gallery.
