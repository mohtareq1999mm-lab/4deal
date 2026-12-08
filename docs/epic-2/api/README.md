# Epic 2 API reference

Two module references, written from the controllers, FormRequests, Resources and tests:

- [catalog.md](catalog.md): categories, category fields and options, field types, public category list and form schema (23 operations).
- [locations.md](locations.md): governorates and areas (admin and public) and `PUT /me/area` (9 operations).

## Open the live reference (Scalar)

The API reference is generated from the code by Scramble and shown by Scalar.

1. Start the app (`composer run dev` or Laragon) and open `/docs/api` in a browser (for example `https://4deal.test/docs/api`).
2. Outside production it opens without a login. In production the page and the spec need an Admin with `docs.view`; a browser page load cannot send the bearer header, so use the JSON file with a token there.
3. Use the module groups in the left menu: Catalog, Locations (and Identity for `PUT /me/area`). Each operation shows its summary, the business rules, the permission, the error codes with the HTTP status, the covering test case ids, the request fields and an example answer.

## Export openapi.json

```
php artisan scramble:export --path=openapi.json
```

The command writes the OpenAPI 3.1 document to the path you give (the default is `api.json`, set by `export_path` in `config/scramble.php`). The same document is served live at `/docs/api.json`:

```
curl -H "Accept: application/json" https://4deal.test/docs/api.json -o openapi.json
```

Import `openapi.json` into Postman, Insomnia or any OpenAPI tool.

## Where the documentation lives in the code

- Controller docblocks: summary, description (business rule, permission, errors, tests), `@errors <code> ...` (adds the error responses) and `#[Response(...)]` (success description, response type for tree answers, example body).
- FormRequest `rules()`: a docblock above each key gives the field description and `@example`.
- Example bodies: `Modules/Catalog/Support/CatalogDocExamples.php`, `Modules/Locations/Support/LocationDocExamples.php`.
- Wiring (tags, envelope, error responses): `app/Support/Docs/DocsServiceProvider.php`, `app/Support/Docs/ApiResponseTypeInfer.php`.
- Guards: `tests/System/ApiDocumentationTest.php` and `tests/System/Epic2ApiExamplesTest.php`.

When you add an Epic 2 endpoint, add its docblock, request rule comments, example, and update the operation count in `ApiDocumentationTest`.
