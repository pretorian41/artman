# artman/bulk-import-bundle

Bulk photo import into **drafts** through a JSON-RPC 2.0 gateway and a Messenger queue.

- `works.import` queues one work: 1–20 photos from a collection directory (the first is the cover), a shared
  description and tags, an optional title, date and `externalId`. `works.importStatus` reports the result.
  Batches (up to 500 calls) and notifications are supported; errors follow the JSON-RPC codes and are translated (`?locale=`).
- A dedicated worker turns the import into a draft through your `ImportTargetInterface` implementation.
- Safe paths: only files inside the collection (no `../`, absolute paths or symlinks leading out); files are only read.
- Duplicates: photos already in the application (SHA-256) are skipped; resubmitting with the same `externalId` returns
  the import, and retries a failed one.
- Work date: the request → EXIF DateTimeOriginal (earliest photo) → a date in the file name or a date/year in a folder
  name; bare years in file names (`DSC_2045.jpg`) and dates before 1950 or in the future are ignored.

## Setup

```php
// config/bundles.php
Artman\BulkImport\BulkImportBundle::class => ['all' => true],
```

```yaml
# config/packages/bulk_import.yaml
bulk_import:
    draft_class: App\Entity\Project          # Doctrine entity implementing ImportedDraftInterface
    directory: '%env(resolve:IMPORT_DIR)%'   # the photo collection, mounted read-only
    rpc_token: '%env(IMPORT_RPC_TOKEN)%'     # Bearer token (openssl rand -hex 32); empty closes the gateway
    transport: import                        # Messenger transport consumed by a dedicated worker

# config/routes/bulk_import.yaml
bulk_import:
    resource: '@BulkImportBundle/config/routes.php'
    prefix: /api                             # → POST /api/rpc (put it behind a stateless firewall)
```

```yaml
# config/services.yaml
Artman\BulkImport\Target\ImportTargetInterface: '@App\Import\ProjectImportTarget'
```

`ImportTargetInterface`:

- `findByPhotoHashes(hashes)` — works that already have these photos;
- `createDraft(ImportDraft)` — create an unpublished draft with all photos, all or nothing
  (throw `ImportFailedException` with a translatable reason);
- `draftUrl(draft)` — where the draft is reviewed (returned by `works.importStatus`).

Store the work date with `WorkDatePrecision` / `WorkDateSource` from `ImportDraft::$date` to group drafts by year.

## Request

```json
{"jsonrpc": "2.0", "id": 1, "method": "works.import", "params": {
  "photos": ["2019/sunset/cover.jpg", "2019/sunset/detail.jpg"],
  "description": "Sunset over the sea\nOil on canvas",
  "tags": ["oil", "landscape"],
  "date": "2019-06",
  "externalId": "archive-0001"
}}
```

Result (also of `works.importStatus` with `{"jobId": …}` or `{"externalId": …}`): `status` is `queued` → `processing` →
`done` (`draftId`, `draftUrl`) | `duplicate` (`skippedPhotos`, the existing draft) | `failed` (`error`).

## Tests

```bash
composer install && vendor/bin/phpunit
```

`Artman\BulkImport\Test\BulkImportTestKernel` boots the bundle without a database (in-memory repository, fake target).
