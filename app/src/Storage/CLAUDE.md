# Storage

The installation's bucket: Amazon S3 or any service that speaks its language (Cloudflare R2,
MinIO, Backblaze B2, Wasabi...). Barney keeps its files there, each kind in its own folder
(`Domain/Folder`): `project-logos/`, `profile-images/`, `backups/`, all under an optional prefix
so one bucket can be shared. Decision: `docs/decisions/2026-11-28-storage-and-backups.md`.

- **`Domain/Connection/StorageService`**: which service holds the bucket (Amazon S3, Cloudflare R2,
  Backblaze B2, another S3-compatible one). Each asks for what identifies a bucket there and works
  out the address (`address()`): R2 from the account ID (`https://<account>.r2.cloudflarestorage.com`,
  region `auto`), B2 from its region (`https://s3.<region>.backblazeb2.com`), AWS from its region
  alone; another service gives its address, region and addressing itself. All but AWS are addressed
  by path. `accountIn()` reads R2's account back for the form.
- **`Domain/Connection/StorageConnection`**: one per installation (id `installation`): the service,
  endpoint (empty for Amazon S3), region, bucket, access key id, the secret key encrypted with the
  installation's key, path-style addresses, prefix, when it was last checked. `valid()` holds the
  shape rules (bucket name, region, an `http(s)` endpoint, a prefix without `..`).
- **`Application/Port/ObjectStore`**: put, get, delete, list, given a `Bucket` (the connection with
  its secret opened; `key()` adds the prefix). `StorageRefused` carries a message a person can act
  on. **`StorageAccess`** is what other contexts' handlers use: `bucket()` throws
  `StorageNotConnected` when there is none.
- **Commands**: `ConnectStorageCommand` (the service and what its form asks for; writes, reads back
  and removes a `.barney-check-*` file before saving anything; an empty secret keeps the stored one,
  but only for the same service), `DisconnectStorageCommand`,
  `PutFileCommand`, `DeleteFileCommand`. **Queries**: `StorageStatusQuery` (whether files can be
  stored; screens grey out a picture field without it), `FileQuery`, `ListFilesQuery`,
  `StorageUsageQuery` (each of Barney's folders, `host-images` among them, with its files and bytes,
  and the totals: the Storage page's "Space used"; it asks the bucket, so only that page asks it).
  The Backups page shows its backups' own count and size from the list it already reads.
- **`Infrastructure/AsyncAws/AsyncAwsObjectStore`**: async-aws/s3 with an explicit configuration,
  never the environment's or an instance role's credentials; chunked bodies off (R2 and MinIO
  refuse them).
- **`Presentation`**: Settings, Storage (`/settings/storage`, CSRF id `settings.storage`): the
  service is the form's first field (`Field:Segments`, the connected one marked with a dot and
  chosen by default, `?service=` to open on another); choosing one swaps that service's fields in
  place (`switch_controller.js`), and on another service than the connected one a line says that
  saving replaces it. Connecting, saving or disconnecting asks the person to confirm who they are
  (Access' `ConfirmIdentityCommand`, `Access:Confirm` in each service's panel): another bucket
  would receive every backup, the installation's key with it. And
  `GET /files/{project-logos|profile-images}/{name}.webp` (`FilesController`): a stored picture
  served through Barney, behind sign-in, cached for a year (names carry the content's hash) with
  `Content-Security-Policy: default-src 'none'`. Backups are never served: the route lists the
  served folders, and the controller asks `Folder::isServed()` as well.
- Table `storage_connection`.

## Gotchas

- **A picture's file is never removed from the bucket**, not when it is replaced nor when it is
  removed: a backup made while it was shown points at it, and restoring that backup must find it.
  They are a few kilobytes each.
- **Development** uses the `storage` RustFS service of `compose.yaml` (bucket `barney`, made by
  `storage-init`; endpoint `http://storage:9000`, path-style, keys `barney-dev` /
  `barney-dev-storage`, which open nothing else). Its console is on `127.0.0.1:9101`.
  MinIO, used until 2026-11-30, can no longer be pulled from Docker Hub.
- Pinned by `tests/Storage/BucketTest` (against `tests/Storage/InMemoryObjectStore`).
