# E2-04 Image and video fields

ClickUp: [E2-04 Image and video fields](https://app.clickup.com/t/123nktk117j) (read 2026-12-06). Stage: S7. Decisions: D23, D24, ADR 0011 (gallery rule confirmed 2026-12-06).

User story: As an Admin, I want to set image and video limits per category, so that each category asks for the right amount of media.

## Acceptance criteria (word for word)

1. Images and video are fields; the Admin sets the maximum number of files and the maximum size per category, with defaults from settings.
2. Video can be uploaded, linked from outside, or both.
3. Every category has at least one image field, and the first image is the cover on ad cards.

## Design

- `images` field settings: `max_files`, `max_size_mb`. `video` field settings: `mode` (`upload`, `link`, `both`, required), `max_files`, `max_size_mb`.
- Empty `max_files` or `max_size_mb` means the setting is used at read time:

| Setting | Default | Range | Existing |
|---|---|---|---|
| `default_max_images_per_ad` | 10 | 1-30 | yes (Epic 1) |
| `max_image_size_mb` | 5 | 1-20 | yes |
| `default_max_videos_per_ad` | 1 | 1-10 | **new** |
| `max_video_size_mb` | 50 | 5-200 | yes |

  A field value may not be above the setting's maximum range.
- Formats: images JPG, PNG, WebP (checked by content); uploaded video MP4; links: YouTube only (`youtube.com/watch?v=`, `youtu.be/`, `youtube.com/shorts/`).

### Gallery and the system Images field (criterion 3)

- Every ad has its own image gallery, stored with the ad by Epic 3 and not under a category field id (ADR 0011). The first image of the gallery is the cover on ad cards.
- The system Images field is configuration only: label ("الصور" / "Images"), required flag (optional by default), `max_files`, `max_size_mb`. It is created with every main category (`is_system`), cannot be hidden (409 `catalog.system_field`), and its type cannot change.
- The gallery configuration of any category is the system Images field of its main category in the current tree. Every category below shows it in the form as the gallery, so every category has an image field.
- After a move under another main category, the new main category's configuration applies at once. Ads with more or larger images than the new limits keep them; the owner must fix them at the next edit (`galleryRules`, E2-06). No image is removed, duplicated or lost.
- A system Images field on a category that is no longer a main category is kept but ignored in the ad form. The Admin field list shows it with `is_active: false`, and it can still be edited through the E2-03 endpoints; edits take effect only if the category becomes a main category again. If that category becomes a main category again, it is used again. A category that becomes a main category with no system Images field gets a new one with empty limits (settings apply).
- System Images fields are left out of the unique label check (D21) and the move label check (D7).
- Other `images` fields the Admin adds are ordinary fields; their files are linked to that field id (Epic 3).
- `MediaRules::forField(CategoryField)` and `MediaRules::forGallery(Category)` return the Laravel rules (count, size, mimes, YouTube pattern) for Epic 3's upload code. A failed upload fails the whole save (E11-03); Epic 3 enforces that.

## Endpoints

No new endpoints. Limits are set through the field endpoints of E2-03 (`settings`), on the main category's system Images field for the gallery. The form schema (E2-05) returns the gallery and the resolved limits:

```json
{"gallery": {"field_id": 5, "label": "الصور", "is_required": false,
  "limits": {"max_files": 10, "max_size_mb": 5, "formats": ["jpg", "png", "webp"]}}}
{"id": 9, "field_type": "video", "label": "فيديو", "is_required": false,
 "limits": {"mode": "both", "max_files": 1, "max_size_mb": 50, "formats": ["mp4"], "link_hosts": ["youtube"]}}
```

## Frontend contract

- The uploader shows `max_files`, `max_size_mb` and `formats` before upload and refuses files that break them (the server checks again).
- `mode` decides whether the video field shows an uploader, a link input or both.
- The first gallery image is the card cover; the uploader lets the user reorder images so they choose the cover.
- When editing an ad whose gallery is over the current limits (after a category move or a settings change), show which limit is broken; the save is refused until the owner removes images.

## UI notes

Uploader with limits text, drag to reorder, "cover" badge on the first image, over-limit warning on edit, video link input with YouTube hint.

## Test cases

| Id | Criterion | Suite | Test name |
|---|---|---|---|
| TC-E2-04-01 | 1 | Feature | `test_TC_E2_04_01_admin_sets_max_files_and_size_per_category` |
| TC-E2-04-02 | 1 | Integration | `test_TC_E2_04_02_empty_limits_follow_the_settings_and_their_changes` |
| TC-E2-04-03 | 1 | Unit | `test_TC_E2_04_03_media_rules_refuse_too_many_too_large_and_wrong_type` |
| TC-E2-04-04 | 2 | Unit | `test_TC_E2_04_04_video_mode_upload_link_or_both_and_youtube_only` |
| TC-E2-04-05 | 3 | Feature | `test_TC_E2_04_05_main_category_gets_a_system_images_field_that_cannot_be_hidden` |
| TC-E2-04-06 | 3 | Feature | `test_TC_E2_04_06_every_level_shows_the_main_category_gallery_config` |
| TC-E2-04-07 | 3 | Feature | `test_TC_E2_04_07_category_moved_to_the_top_gets_or_reuses_its_own_images_field` |
| TC-E2-04-08 | 1 | Integration | `test_TC_E2_04_08_default_max_videos_per_ad_setting_exists_with_limits` |
| TC-E2-04-09 | 3 | Feature | `test_TC_E2_04_09_main_category_moved_under_another_uses_the_new_gallery_config_and_its_own_field_is_shown_inactive` |
| TC-E2-04-10 | 3 | Unit | `test_TC_E2_04_10_gallery_over_new_limits_is_refused_at_next_validation` (fake gallery) |
| TC-E2-04-11 | 3 | Epic 3 | After a move, existing ad images are all kept and shown; the owner must reduce them at the next edit (E3-04) |
| TC-E2-04-12 | 3 | manual | Cover shown on ad cards (FE, Epic 7) |
