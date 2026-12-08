# 0011 Ad field values: one typed row per value; images in the ad's own gallery

Status: accepted (Epic 2, decisions D23 and D26; built in Epic 3; gallery rule confirmed by the user 2026-12-06)

## Context
Category fields are defined by the Admin (Epic 2) and filled in on each ad (Epic 3). Fields can be renamed, hidden, made required, or stop being inherited after a category move, and published ads must not break (E2-06, E3-07). Filters must work by number range, by option and by yes or no (E7-03). A move can put a subtree under a different main category, whose system Images field is a different row; ad images must not be lost, duplicated or hidden by that.

## Decision
Epic 3 stores ad field values in `ad_field_values`, one row per value:
- `ad_id`, `category_field_id` (never the label), and one typed column used per field type: `value_text`, `value_number` (decimal), `value_boolean`, `value_date`, `option_id`.
- A multiple-choice field stores one row per chosen option.
- Rows of a hidden field, or of a field that is no longer inherited after a move, are kept and not shown.
- Indexes on (`category_field_id`, `value_number`), (`category_field_id`, `option_id`) and (`category_field_id`, `value_boolean`) serve the filters until the search engine takes over in Epic 7.

The image gallery belongs to the ad, not to a field:
- Epic 3 stores it with the ad (for example `ad_images`: `ad_id`, path on the `media` disk, `position`). The first image is the cover.
- The system Images field of the ad's main category only gives the gallery's label, required flag and limits. After a move the new limits apply; ads over them keep their images and the owner must fix them at the next edit.
- Files of other `images` and `video` fields the Admin adds are stored by Epic 3 linked to that category field id, like other values.

Epic 2 only provides the validation rules (`CategoryFieldValidator::rules`, `missingRequired`, `galleryRules`).

## Consequences
- A rename never touches stored values; a move never touches the gallery.
- Each new field type must say which column it uses (the `FieldType` class).

## Rejected
- One JSON column on the ad: simple to write, but range and option filters cannot use indexes in MySQL.
- One column per field on a wide table: needs schema changes whenever the Admin adds a field.
- Gallery images keyed by the system Images field id: a move under another main category would hide or duplicate them.
