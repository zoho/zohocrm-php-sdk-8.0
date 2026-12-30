# Security Responsibilities and SDK Usage
Zoho CRM PHP SDK is fully open source, enabling developers to customize, configure, and integrate it according to their application requirements. The SDK operates within the security context of the integrating application. Developers are responsible for validating inputs and ensuring that data, OAuth tokens, and other credentials are handled securely.

The SDK provides interfaces and implementations for OAuth token persistence, which are intended to be used within the application's trusted server-side environment. Developers should ensure that these components are not directly exposed to untrusted or unauthenticated inputs and should use appropriate secure storage mechanisms for production deployments.

The security of an application therefore depends on how the SDK is integrated and configured within that application. Developers are responsible for implementing appropriate authentication, authorization, input validation, access controls, and secure storage practices.

Issues resulting from application-level implementation, configuration, or misuse of the SDK do not, by themselves, constitute security vulnerabilities in the SDK.

# ZOHO CRM PHP SDK 8.0 for API version 8

The PHP SDK for Zoho CRM allows developers to easily create client PHP applications that can be integrated with Zoho CRM. This SDK serves as a wrapper for the REST APIs, making it easier to access and utilize the services of Zoho CRM. 
Authentication to access the CRM APIs is done through OAuth2.0, and the authentication process is streamlined through the use of the PHP SDK. The grant and access/refresh tokens are generated and managed within the SDK code, eliminating the need for manual handling during data synchronization between Zoho CRM and the client application.

This repository includes the PHP SDK for API v8 of Zoho CRM. Check [Versions](https://github.com/zoho/zohocrm-php-sdk-8.0/releases) for more details on the versions of SDK released for this API version.

License
=======

    Copyright (c) 2021, ZOHO CORPORATION PRIVATE LIMITED 
    All rights reserved. 

    Licensed under the Apache License, Version 2.0 (the "License"); 
    you may not use this file except in compliance with the License. 
    You may obtain a copy of the License at 
    
        http://www.apache.org/licenses/LICENSE-2.0 
    
    Unless required by applicable law or agreed to in writing, software 
    distributed under the License is distributed on an "AS IS" BASIS, 
    WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied. 
    See the License for the specific language governing permissions and 
    limitations under the License.


## Latest Version

- [8.0.0](/versions/8.0.0/README.md)
    - Fixed a SQL injection issue in `DBStore::saveToken()`. Token values are now bound as prepared-statement parameters instead of being written into the query.
    - `DBBuilder::tableName()` now validates the table name, because it cannot be bound as a query parameter.
    - Fixed a security issue where the default `sdk_tokens.txt` (client secret, refresh and access tokens) was created in the working directory, which is usually the document root under a web server. Web requests that call `InitializeBuilder::initialize()` without `store()` are now refused, unless `sdk_tokens.txt` already exists. Command-line scripts are unchanged.
    - `FileStore` now locks the token file (`flock()`) while reading and writing, so concurrent saves no longer generate the same ID or drop each other's rows.
    - Fixed `DBStore::saveToken()` and `FileStore::saveToken()` setting the new ID on the token object before the row was stored. A failed save could leave an ID that later belonged to another user.
    - `FileStore` now rejects field values containing line breaks and writes values containing commas or quotes as quoted CSV fields, so a value can no longer forge a token row. Existing token files are still read.
    - Fixed `DBStore` overwriting an existing row when saving a new token once 10 or more rows existed. IDs are now compared as numbers.
    - Fixed `OAuthToken::revoke($id)`, which ignored the ID and sent the wrong `token` parameter, so nothing was revoked.
    - Fixed `DBStore::findToken()` querying the table without a `WHERE` clause when the token has nothing to look up, and `DBStore::saveToken()` running an invalid `UPDATE` for such a token. Both now behave safely (the token is returned unchanged, or an `SDKException` is thrown).
    - The minimum PHP version is unchanged (`>=7.1`).
    - **Breaking changes:** Removed `DBStore::setTokenInfo()`. Remove any calls to this before upgrading.
    - **Behaviour change:** Values containing quotes or backslashes are now saved exactly as given when a stored token is updated. Previously a quote could make the save fail, and a backslash could change the stored value.
    - **Behaviour change:** `DBBuilder::tableName()` accepts only `table` or `database.table` (1–64 characters each from `A-Z`, `a-z`, `0-9`, `_`, `$`), and throws an `SDKException` otherwise.
    - **Behaviour change:** `FileStore` now requires a token file it can open for reading and writing on a filesystem that supports `flock()`, and throws an `SDKException` if it cannot open, lock or write it. `OAuthToken::revoke($id)` with `FileStore` throws an `SDKException` for an unknown ID instead of returning `false`. `DBStore::saveToken()` throws an `SDKException` when the database rejects a new row.
    - **Upgrade:** If a web application used the default `sdk_tokens.txt`, move it outside the document root and pass a `FileStore` to `store()`. If it could have been downloaded, revoke the tokens and regenerate the client secret. See [CHANGELOG.md](/CHANGELOG.md) for details.

- [7.0.0](/versions/7.0.0/README.md)
    - Fixed an issue in `Initializer::switchUser()` where the token was fetched using the previous user's environment. The new user is now made active before the token is requested.
    - `Initializer::getInitializer()` now returns the active user directly, and `toString()` now reports its own environment.
    - Fixed the cache file name built by `Utility::getEncodedFileName()`:
        - It raises a clear `SDKException` if the SDK isn't initialized or has no environment.
        - It replaces `/` with `_`, so the name can't turn into a subfolder.
        - Names longer than 250 characters are hashed to stay within filesystem limits.
        - Tokens of 32 characters or fewer get their own cache file instead of sharing one.
        - Creating the `resources` folder no longer fails when two processes do it at the same moment.
    - The minimum PHP version is unchanged (`>=7.1`).
    - **Breaking changes:** Removed `Initializer::$LOCAL`, `Initializer::removeUserConfiguration()`, `Initializer::getEncodedKey()`, `Constants::USER_NOT_FOUND_ERROR` and `Constants::USER_NOT_FOUND_ERROR_MESSAGE`. Remove any calls to these before upgrading.
    - **Behaviour change:** Users with tokens of 32 characters or fewer get a new cache file name, so their cached field details are fetched again once after upgrading.

- [6.0.0](/versions/6.0.0/README.md)
    - Fixed a security issue in `DBStore` where TLS settings were not applied before connecting to MySQL.
    - Configuring any TLS option now requires an encrypted connection with server certificate verification. Connection, certificate verification, or encryption failures abort before any OAuth token query is executed.
    - Configurations without TLS options retain their existing behaviour.
    - The minimum PHP version is unchanged (`>=7.1`).
    - No public API changes. **Behaviour change:** TLS-configured connections that cannot establish verified encryption now fail instead of proceeding.

- [5.0.1](/versions/5.0.1/README.md)
    - Fixed the PHP 8.4 deprecation warning "Implicitly marking parameter as nullable is deprecated". Parameters with a `null` default are now explicitly nullable (`Type $x = null` changed to `?Type $x = null`) across all `*Operations` classes, `SDKLogger::severeError()`, and the `SDKException` constructor.
    - Fixed the PHP 8.5 deprecation warning "Non-canonical cast (double) is deprecated". The `(double)` cast is replaced with `(float)` in `OAuthToken` and `DataTypeConverter`.
    - Supports PHP 7.1 through 8.5. The minimum PHP version is unchanged (`>=7.1`).
    - No behaviour or public API changes.

- [5.0.0](/versions/5.0.0/README.md)
    - Improved DB store query handling.
    - Fixed an issue with the Blueprint update API response.
    - Blueprint Field class `validationRule` field datatype changed (String to Object).
    - BulkWrite `BodyWrapper` class `fileType` field datatype changed (Choice to String).
    - BulkWrite `JobDetail` class `fileType` field datatype changed (Choice to String).
    - BulkRead `Query` class `fileType` field datatype changed (Choice to String).
    - Modules `GetModulesParam` class `STATUS` field datatype changed (Choice to String).
    - Added new `trigger` field in Notes `BodyWrapper` class.
    - Notifications class `deleteEvents` field datatype changed (Choice to String).
    - Modules `DeleteNotificationParam` class `CHANNEL_IDS` field datatype changed (Long to String).
    - Profiles and `MinifiedProfile` class `delete` field datatype changed (Boolean to `Delete` class).
    - Added new `applyFeatureExecution`, `applyValidationRule`, `applyFunctionValidationRule`, and `skipFeatureExecution` fields in Record `BodyWrapper` class.
    - Tags class `colorCode` field datatype changed (Choice to String).
    - Users `CountWrapper` class `count` field datatype changed (Long to Integer).
    - Users `GetUsersParam` class `TYPE` field datatype changed (Choice to String).
    - Webforms `Abtesting` class `id` field datatype changed (Long to String).
    - Webforms `AcknowledgeVisitor` class `templateId` field datatype changed (Long to String).
    - Webforms `AssignmentRule` class `id` field datatype changed (Long to String).
    - Webforms `Layout` class `id` field datatype changed (Long to String).
    - Webforms `Module` class `id` field datatype changed (Long to String).
    - Webforms `Owner` class `id` field datatype changed (Long to String).
    - Webforms `Tags` class `id` field datatype changed (Long to String).
    - Webforms `Users` class `id` field datatype changed (Long to String).
    - Webforms `Users` `acknowledgeVisitor` field datatype changed (AcknowledgeVisitors to AcknowledgeVisitor).
    - Removed `updateWebForms` method from the `WebformsOperations` class.

- [4.0.0](/versions/4.0.0/README.md)
  - Handled null values in _delete fields in the API.

- [3.0.0](/versions/3.0.0/README.md)
  - Handled integer values in JSONConverter class to ensure proper parsing and conversion.

- [2.1.0](/versions/2.1.0/README.md)
  - ***trigger*** field has been added to the Notes API. 

- [2.0.0](/versions/2.0.0/README.md)
    - New fields have been added to the History Tracking Fields API. 
    - Fixed the issue with the inventory mass conversion status API.

- [1.0.0](/versions/1.0.0/README.md)

    - PHP SDK upgraded to support v8 APIs.

    - PHP SDK improved to support the following new APIs

      - [Get Related Records Count of a Record](https://www.zoho.com/crm/developer/docs/api/v8/get-related-records-count.html)
      - [Calls Preference](https://www.zoho.com/crm/developer/docs/api/v8/get-calls-preferences.html)
      - [Record-Level Sharing of Emails](https://www.zoho.com/crm/developer/docs/api/v8/share-emails.html)
      - [Data Sharing Rules API](https://www.zoho.com/crm/developer/docs/api/v8/data-sharing-rules.html)
      - [Get Rich Text Fields API](https://www.zoho.com/crm/developer/docs/api/v8/get-rich-text-fields.html)

For older versions, please [refer](https://github.com/zoho/zohocrm-php-sdk-8.0/releases).

## Including the SDK in your project
You can include the SDK to your project using Composer.
For installing the latest [version](https://github.com/zoho/zohocrm-php-sdk-8.0/releases/tag/8.0.0) of PHP SDK, navigate to the workspace of your client app and run the following command.

```sh
composer require zohocrm/php-sdk-8.0:8.0.0
```
With this, the PHP SDK will be installed and a package named vendor will be created in the workspace of your client app.

---

**NOTE** 

> - The **access and refresh tokens are environment-specific and domain-specific**. When you handle various environments and domains such as **Production**, **Sandbox**, or **Developer** and **IN**, **CN**, **US**, **EU**, **JP**, **CA**, or **AU**, respectively, you must use the access token and refresh token generated only in those respective environments and domains. The SDK throws an error, otherwise.
For example, if you generate the tokens for your Sandbox environment in the CN domain, you must use only those tokens for that domain and environment. You cannot use the tokens generated for a different environment or a domain.

> - For **Deal Contact Roles API and Records API**, you will need to provide the **ZohoCRM.settings.fields.ALL** scope along with the **ZohoCRM.modules.ALL** scope while generating the OAuthtoken. Otherwise, the system returns the **OAUTH-SCOPE-MISMATCH** error.

> - For **Related Records API**, the scopes required for generating OAuthtoken are **ZohoCRM.modules.ALL**, **ZohoCRM.settings.fields.ALL** and **ZohoCRM.settings.related_lists.ALL**. Otherwise, the system returns the **OAUTH-SCOPE-MISMATCH** error.

> - For **Mass Convert API**, you will need to provide the **ZohoCRM.settings.fields.ALL** scope along with the **ZohoCRM.mass_convert.leads.CREATE** and **ZohoCRM.mass_convert.leads.READ** scope while generating the OAuthtoken. Otherwise, the system returns the **OAUTH-SCOPE-MISMATCH** error.

---

For more details, kindly refer [here](/versions/8.0.0/README.md).
