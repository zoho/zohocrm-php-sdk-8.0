# Changelog

All notable changes to the Zoho CRM PHP SDK 8.0 (`zohocrm/php-sdk-8.0`) are documented in this file.

## [8.0.0]

### Breaking changes

| Removed | Replacement |
|---|---|
| `DBStore::setTokenInfo($key, $value)` | None. `DBStore::saveToken()` binds token values itself. |

- Web requests (any SAPI other than `cli`, `phpdbg` or `embed`) that call `InitializeBuilder::initialize()` without `store()` now throw an `SDKException`, unless `sdk_tokens.txt` already exists in the working directory. Set a `FileStore` outside the document root or a `DBStore` with `store()`.
- `DBBuilder::tableName()` now throws an `SDKException` unless the name is `table` or `database.table`, with each part 1–64 characters from `A-Z`, `a-z`, `0-9`, `_` and `$`. Backtick-quoted names and names containing hyphens, spaces or non-ASCII characters are no longer accepted.
- With `FileStore`, `OAuthToken::revoke($id)` now throws an `SDKException` for an ID that is not in the token file, instead of returning `false`.
- `FileStore` now requires a token file that it can open for reading and writing, on a filesystem that supports `flock()`. Otherwise it throws an `SDKException`, even if you only read tokens.

### Security

- **Token file could be downloaded.**
  Without `store()`, `initialize()` created `sdk_tokens.txt` (client secret, refresh and access tokens) in the working directory. Under a web server that is usually the document root, so anyone could download the file by URL. Web requests are now refused instead of creating the file there. An existing `sdk_tokens.txt` is still used, so upgrading does not protect it (see Upgrade). Command-line scripts are unchanged.

- **SQL injection in `DBStore::saveToken()`.**
  The `UPDATE` statement was built by concatenating token values (access/refresh/grant tokens, client secret, redirect URL, API domain, user name) into the SQL string without escaping. All values are now bound as prepared-statement parameters. The public `DBStore::setTokenInfo()` helper, which produced the unescaped fragments, has been removed.

- **Table name validation.**
  The table name cannot be bound as a query parameter, so `DBBuilder::tableName()` now validates it before it is used in SQL.

- **Saves at the same time could give one user another user's token.**
  `FileStore` read and rewrote the token file without a lock, so processes sharing the file could generate the same ID or drop each other's rows. It now holds an exclusive `flock()` on the token file while changing it, and a shared lock while reading.

- **A failed save could give one user another user's token.**
  `DBStore::saveToken()` and `FileStore::saveToken()` set the new ID on the token object before storing the row. If the insert or file write failed, the object kept an ID that belonged, or would later belong, to another user, and `getToken()` could then return that user's access token. The ID is now set only after the row is stored.

- **Line breaks could forge `FileStore` rows.**
  `FileStore` joined token fields with plain commas, so a user name or token containing a line break could add a separate row to the token file, and a comma split a value across columns. `saveToken()` now throws an `SDKException` if any field contains a line break and leaves the file unchanged. Fields containing commas or quotes are written as quoted CSV fields. Existing token files are still read.

### Fixed

- `DBStore` no longer overwrites an existing row when it saves a new token. `generateId()` compared the `varchar` IDs as text, so once 10 rows existed it kept returning `10`, and the insert's `on duplicate key update` replaced that row. IDs are now compared as numbers, and `on duplicate key update` is not used for a newly generated ID. If the next ID cannot be read, `saveToken()` now throws an `SDKException` instead of using ID `0`.
- `OAuthToken::revoke($id)` now looks the token up with `findTokenById($id)` and sends the refresh token as the `token` parameter. Previously the lookup ignored the ID and the parameter was sent as `$TOKEN`, so nothing was revoked. The "refresh token removed" message is now logged only when the revoke succeeds.
- `DBStore::findToken()` no longer queries the table without a `WHERE` clause when the token has no user name, access token, grant token or refresh token to look up; the token is returned unchanged. Previously this raised an `ArgumentCountError` on PHP 8, and on PHP 7 could fill the token from the first row in the table.
- `DBStore::saveToken()` now throws an `SDKException` that says the token has nothing to identify its row, instead of running an invalid `UPDATE` statement.

### Behaviour

- Token values containing quotes or backslashes are now saved exactly as given when an existing row is updated. Previously a single quote could make `saveToken()` throw an `SDKException`, and a backslash could be read as an escape sequence, so a different value was stored.
- If two processes generate the same new `DBStore` ID at the same moment, the second `saveToken()` throws an `SDKException` and does not replace the first row. Saving that token again stores it under a new ID.
- `DBStore::saveToken()` now throws an `SDKException` when the database rejects a new row. With mysqli error reporting off (the default before PHP 8.1), this previously went unnoticed.
- `FileStore` now throws an `SDKException` when it cannot open, lock or write the token file, instead of continuing as if the token was saved.
- The minimum PHP version is unchanged (`>=7.1`).

### Upgrade

```sh
composer require zohocrm/php-sdk-8.0:8.0.0
```

- Remove any calls to `DBStore::setTokenInfo()`.
- If you set a custom table name with `DBBuilder::tableName()`, check that it matches the format above.
- If a web application used the default `sdk_tokens.txt`, move it outside the document root and pass `store()` a `FileStore` for the new path. If it could have been downloaded, revoke the tokens and regenerate the client secret.
- With `FileStore`, check that the PHP process can read and write the token file.
- `DBStore` rows overwritten by the ID bug, and `FileStore` rows lost to concurrent saves, cannot be recovered; authorize those users again.

## [7.0.0]

### Breaking changes

The per-user configuration cache in `Initializer` has been removed. The following public members no longer exist:

| Removed | Replacement |
|---|---|
| `Initializer::$LOCAL` | None. `Initializer::getInitializer()` returns the most recently initialized or switched user. |
| `Initializer::removeUserConfiguration($token)` | None. Call `Initializer::switchUser()` to change the active user. |
| `Initializer::getEncodedKey()` | None. |
| `Constants::USER_NOT_FOUND_ERROR` | None. |
| `Constants::USER_NOT_FOUND_ERROR_MESSAGE` | None. |

### Fixed

- **`Initializer::switchUser()` generated the token in the previous user's environment.**
  The new user is now made active before `generateToken()` runs, so `OAuthToken::getToken()` uses the new user's API domain and accounts URL.
- **`Initializer::getInitializer()` could only ever return the active user.**
  The removed `$LOCAL` lookup built its key from the active user, so it never selected anyone else. The method now returns the active user directly.
- **`Initializer::toString()` reported the active user's environment** instead of the environment of the instance it was called on.
- **`Utility::getEncodedFileName()`** (module fields cache file):
  - Throws an `SDKException` if the SDK is not initialized or has no environment, instead of a PHP error.
  - Replaces `/` with `_` in the base64 file name, so the name can no longer be treated as a sub-directory.
  - Uses a SHA-256 hash when the name would be longer than 250 characters, keeping it within the common 255-byte file name limit.
  - Refresh or access tokens of 32 characters or fewer previously produced an empty key, so all such users in the same data center shared one cache file. They now get a separate file.
  - Creating the `resources` directory no longer fails when two processes create it at the same time. An `SDKException` is thrown if it cannot be created.

### Behaviour

- Users whose refresh or access token is 32 characters or fewer get a new cache file name after upgrading. Their module field details are fetched again once. All other cache file names are unchanged.

### Upgrade

```sh
composer require zohocrm/php-sdk-8.0:7.0.0
```

Remove any calls to `Initializer::removeUserConfiguration()` and `Initializer::getEncodedKey()`, and any references to `Initializer::$LOCAL` or `Constants::USER_NOT_FOUND_ERROR*`.

## [6.0.0]

### Security

- Apply `DBStore` TLS settings before connecting to MySQL. Setting any TLS builder option now requires an encrypted connection with server certificate verification; connection, verification or encryption failures abort before any OAuth token query. Configurations without TLS options retain their existing behavior.

## [5.0.1]

### Compatibility

| Requirement | Supported |
|---|---|
| PHP | 7.1 or later (verified on PHP 8.5) |
| Extensions | `ext-json`, `ext-curl` |
| Zoho CRM API | v8 |

The minimum PHP version is unchanged (`>=7.1`). This release removes the deprecation warnings raised when the SDK is loaded on PHP 8.4 and later.

### Fixed

- **PHP 8.4: "Implicitly marking parameter as nullable is deprecated".**
  Parameters declared with a type and a `null` default (`Type $x = null`) are now explicitly nullable (`?Type $x = null`). This affects 177 parameters across 73 files, including:
  - `$paramInstance` (`ParameterMap`) and `$headerInstance` (`HeaderMap`) on all `*Operations` classes, such as `RecordOperations`, `ModulesOperations` and `UsersOperations`.
  - `$e` in `SDKLogger::severeError()`.
  - `$cause` in the `SDKException` constructor.
  - Optional `string` and `array` parameters, for example in `RequestProxy`.

- **PHP 8.5: "Non-canonical cast (double) is deprecated".**
  `(double)` casts are replaced with `(float)` in:
  - `OAuthToken::isAccessTokenExpired()`
  - `DataTypeConverter` (converter for `Double` fields)

### Behaviour

No functional changes.

- `?Type $x = null` has the same meaning as `Type $x = null`. Existing calls that omit these arguments or pass `null` work as before.
- `(float)` and `(double)` are the same cast in PHP, so token expiry checks and `Double` field conversion return identical values.
- No public classes, methods or parameters were added, removed or renamed.

### Upgrade

```sh
composer require zohocrm/php-sdk-8.0:6.0.0
```

## [5.0.0]

- Added new APIs and issue fixes.
