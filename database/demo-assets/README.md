# UEC Version 2 demonstration event posters

This package contains the eight approved demonstration posters referenced by the Version 2 database for events 4, 5, 9, 10, 11, 12, 13 and 14. It contains image files only; it does not include a database export or credentials.

## Restore poster files

1. Place this repository at the project root and confirm the target event poster files are the intended files to replace. Back up any local copies you need to keep.
2. From the Version 2 project root, extract the archive so its `storage/app/private/event-posters/...` paths are preserved:

   ```powershell
   Expand-Archive -LiteralPath .\database\demo-assets\UEC_V2_Event_Posters.zip -DestinationPath . -Force
   ```

3. Confirm the eight files exist under `storage/app/private/event-posters/`. Keep this storage private. Do not create a public `storage` symlink for these posters.

The event image references are already stored in the database. Import the separately provided, approved database SQL package when preparing a new local database; this poster archive does not create or update database records.

## Google OAuth for local testing

Google Login and Google Calendar require each recipient to configure their own authorized local Google Cloud OAuth client and private `.env` settings, and to use an eligible verified account. Keep client secrets and tokens out of this repository. The local callback addresses used by UEC are:

- `http://127.0.0.1:8000/auth/google/callback`
- `http://127.0.0.1:8000/calendar/google/callback`

Google Login was not tested or changed as part of this asset package.