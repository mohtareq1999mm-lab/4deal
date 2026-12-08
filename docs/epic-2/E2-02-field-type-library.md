# E2-02 Field type library

ClickUp: [E2-02 Field type library](https://app.clickup.com/t/123nktk117g) (read 2026-12-06). Stages: S3 (table and classes), S8 (value validation). Decision: D14, D19, D20.

User story: As an Admin, I want a library of input types, so that I can build any form without a developer.

## Acceptance criteria (word for word)

1. One table holds input types only, with no names and no categories.
2. The first types are short text, long text, number, single choice, multiple choice, yes or no, date, images and video.
3. A new type can be added later without redesigning how categories use fields.

## Design

- Table `field_types`: `id`, `key` (unique), timestamps. The 9 rows are reference data: the migration that creates the table inserts them, so every environment has them after `migrate`. A later type adds a migration that inserts its row.
- `Modules\Catalog\FieldTypes\FieldType` interface, one class per key:

| Key | Class | Settings it accepts | Can be filterable | Has options | Value rule (S8) |
|---|---|---|---|---|---|
| `short_text` | `ShortText` | none | no | no | string, max 255 |
| `long_text` | `LongText` | none | no | no | string, max 5000 |
| `number` | `Number` | `min`, `max`, `decimals` (0-2) | yes (range) | no | numeric, within min and max, at most `decimals` places |
| `single_choice` | `SingleChoice` | none | yes (option) | yes | one id of a visible option of this field |
| `multi_choice` | `MultiChoice` | none | yes (option) | yes | array of distinct ids of visible options |
| `boolean` | `YesNo` | none | yes (value) | no | boolean |
| `date` | `Date` | none | no | no | date `Y-m-d` |
| `images` | `Images` | `max_files`, `max_size_mb` | no | no | list, count within `max_files` (files checked by the upload code, E2-04) |
| `video` | `Video` | `mode`, `max_files`, `max_size_mb` | no | no | list of uploads and/or YouTube links per `mode` |

- `FieldTypeRegistry` maps key to class. A `field_types` row with no class, or a class with no row, fails a System test.
- Adding a type later: one seeded row and one class. Nothing else changes.

## Endpoints

| Method and path | Permission | Result |
|---|---|---|
| `GET /api/v1/admin/field-types` | `categories.manage` | All types with `key`, translated `name` (from `lang`, not the table), `settings` it accepts, `can_be_filterable`, `has_options` |

## Frontend contract

```json
[
  {"key": "number", "name": "رقم", "settings": ["min", "max", "decimals"], "can_be_filterable": true, "has_options": false},
  {"key": "video", "name": "فيديو", "settings": ["mode", "max_files", "max_size_mb"], "can_be_filterable": false, "has_options": false}
]
```

The field builder uses this list to show the right settings and to disable the "filterable" switch where `can_be_filterable` is false.

## UI notes

One input component per type for the ad form and one display component per type for the ad page (E2-02-UI, E2-02-FE): text, textarea, number with optional unit in the label, select, multi-select or checkboxes, yes/no switch, date picker, image uploader, video uploader or link input.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E2-02-01 | 1 | Integration | `test_TC_E2_02_01_field_types_table_holds_keys_only` |
| TC-E2-02-02 | 2 | Integration | `test_TC_E2_02_02_the_nine_first_types_are_seeded` |
| TC-E2-02-03 | 3 | System | `test_TC_E2_02_03_every_type_row_has_a_class_and_every_class_a_row` |
| TC-E2-02-04 | 3 | Unit | `test_TC_E2_02_04_a_new_type_needs_only_a_row_and_a_class` |
| TC-E2-02-05 | 2 | Unit | `test_TC_E2_02_05_each_type_accepts_and_refuses_values` |
| TC-E2-02-06 | 2 | Feature | `test_TC_E2_02_06_field_types_endpoint_lists_types_with_settings` |
| TC-E2-02-07 | 2 | manual | Each type displays correctly on the ad page (FE, Epic 3) |
