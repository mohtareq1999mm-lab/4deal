# 0012 Media storage switch between Cloudflare R2 and the local server

Status: accepted (Epic 2; dependency `league/flysystem-aws-s3-v3` approved 2026-12-06)

## Context
E11-03 asks that images, videos and invoices go to S3-compatible storage (Cloudflare R2) from the start, and that payment proofs are private. Developers and CI must work without an R2 account.

## Decision
- Install `league/flysystem-aws-s3-v3` (Laravel's S3 driver; R2 speaks the S3 API).
- One switch, `MEDIA_USE_R2` (true or false), read in `config/filesystems.php`.
- Two disks that code uses by name:
  - `media`: public files (category images, ad images and videos later). R2 public bucket (`R2_BUCKET`, URLs from `R2_PUBLIC_URL`) when true; the `public` disk (served through `storage:link`) when false.
  - `private`: files only authorised people may open (invoice signature, payment proofs later). R2 private bucket (`R2_PRIVATE_BUCKET`) when true; the `local` disk when false.
- R2 connection: `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_ENDPOINT`, region `auto`, path-style endpoint.
- The Epic 1 invoice signature moves from the `local` disk to the `private` disk.
- Tests use `Storage::fake('media')` and `Storage::fake('private')`.

## Consequences
- Changing storage is an env change, not a code change.
- Files already stored on one side are not copied when the switch changes; a copy command is needed if production ever switches with data in place.

## Rejected
- Local storage until E11-03: the user asked for R2 configuration now.
- Separate switches per disk: one switch is enough.
