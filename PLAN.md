# PLAN: Drupal 11 / PHP 8.4 upgrade for `yse_accountmanager`

> Generated 2026-12-24 from the scans in the workspace's `INPROGRESS/scans/yse_accountmanager/` (phpstan level 2 + deprecations, phpcs Drupal/DrupalPractice/PHPCompatibility, rector dry-run, PHP 8.4 lint, Composer resolution and a Kernel install/uninstall smoke test on Drupal 11.5.1; 10.6.24 results are kept for reference only). **Target: Drupal `^11.5` only, released as `v3.0.0`.** This file is a plan only. No code was changed. Overall programme: `INPROGRESS/D11 UPGRADE TRACKER.md`.

## 1. Summary

- **What it does:** User and Profile functions
- **Size:** ~3886 lines of PHP (excluding tests) → **L**
- **Risk:** High
- **Execution wave:** Wave 4 (large / sensitive)

## 2. Current state

| Item | Value |
|---|---|
| `core_version_requirement` | `^9 || ^10` |
| info.yml `version:` | `(none)` (becomes `v3.0.0`) |
| Latest git tag | `v1.1.4` |
| composer.json `require` | `{}` |
| info.yml dependencies | (none) |
| Submodule `ys_secrets` | `^9 || ^10`; deps: (none) |
| Submodule `yse_cas_extras` | `^9 || ^10`; deps: (none) |
| Submodule `yse_userdata` | `^9 || ^10`; deps: (none) |
| Composer resolve on D11.5 | resolves |
| Composer resolve on D10.6 (reference only) | resolves |
| Install smoke `yse_accountmanager` D11.5 / D10.6 (reference) | **FAIL** / FAIL |
| Install smoke `ys_secrets` D11.5 / D10.6 (reference) | **pass** / pass |
| Install smoke `yse_cas_extras` D11.5 / D10.6 (reference) | **FAIL** / FAIL |
| Install smoke `yse_userdata` D11.5 / D10.6 (reference) | **FAIL** / FAIL |
| Uncommitted in working tree | none (ignoring `.DS_Store`) |

Smoke-test failures (the harness forces `core_incompatible: FALSE`, so these are code/config problems, not the version constraint; a failure on both cores is pre-existing):

- `yse_accountmanager` on D11.5: `Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException: The service "yse_accountmanager.subscriber.migrate.accountextras" has a dependency on a non-existent service "externalauth.authmap".`
- `yse_accountmanager` on D10.6: `Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException: The service "yse_accountmanager.subscriber.migrate.accountextras" has a dependency on a non-existent service "externalauth.authmap".`
- `yse_cas_extras` on D11.5: `Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException: The service "yse_cas_extras.baggagehandler" has a dependency on a non-existent service "cas.helper".`
- `yse_cas_extras` on D10.6: `Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException: The service "yse_cas_extras.baggagehandler" has a dependency on a non-existent service "cas.helper".`
- `yse_userdata` on D11.5: `Drupal\Core\Config\Schema\SchemaIncompleteException: No schema for yse_userdata.settings`
- `yse_userdata` on D10.6: `Drupal\Core\Config\Schema\SchemaIncompleteException: Schema errors for system.action.yse_userdata_refresh_action with the following errors: system.action.yse_userdata_refresh_action:configuration missing schema`

## 3. Target

- `core_version_requirement: ^11.5` for the module **and each submodule**
- PHP 8.3 and 8.4: no deprecations under `php -l` / PHPCompatibility `testVersion 8.3-`
- phpstan level 2 with deprecation rules: **0 errors** (other than justified ignores)
- phpcs `Drupal,DrupalPractice`: **0 errors**; remaining warnings listed and justified
- info.yml `version: v3.0.0` (module and each submodule); released as tag `v3.0.0`
- Installs and uninstalls cleanly on D11.5; existing tests pass
- Drupal 10 is **out of scope**: no `DeprecationHelper` BC wrappers; call the D11 APIs directly
- Hooks may stay procedural; converting to `#[Hook]` classes is optional and not required for 3.0.0

## 4. Blockers

- **Contrib blocker:** `src/Service/YseDiscourseUtils.php` uses `drupal/discourse_sso`, which has **no D11 release** (2.0.0-rc7 is `^9.3 || ^10`). Options: (a) make Discourse support an optional submodule; (b) patch discourse_sso via lenient installer (`mglaman/composer-drupal-lenient`); (c) drop the integration. Decide before the code pass.
- **Install fails on D10.6 and D11.5** (pre-existing): services require `@externalauth.authmap` but `externalauth` is not a declared dependency. Same for submodule `yse_cas_extras` (`@cas.helper`).

## 5. Required changes

### 5.1 `info.yml` and `composer.json`

- [ ] `core_version_requirement: ^11.5` (also in `modules/ys_secrets/ys_secrets.info.yml`, `modules/yse_cas_extras/yse_cas_extras.info.yml`, `modules/yse_userdata/yse_userdata.info.yml`)
- [ ] `version: v3.0.0` (also in `modules/ys_secrets/ys_secrets.info.yml`, `modules/yse_cas_extras/yse_cas_extras.info.yml`, `modules/yse_userdata/yse_userdata.info.yml`) (set by hand; replaces the tagbump step)
- [ ] Parent: declare `externalauth:externalauth`, `drupal:user`, `drupal:migrate` (subscriber), `views_bulk_operations:views_bulk_operations`, `markdown:markdown` (both used in code) and, if kept, `discourse_sso:discourse_sso`.
- [ ] `yse_cas_extras`: declare `cas:cas`, `cas_attributes:cas_attributes`, `externalauth:externalauth`.
- [ ] `yse_userdata`: declare `views_bulk_operations:views_bulk_operations`, `drupal:node`.
- [ ] `ys_secrets`: constraint bump and `version: v3.0.0` only.
- [ ] composer.json `require`: `"drupal/core": "^11.5"`; `"drupal/externalauth": "^2"  (resolved 2.0.15)`; `"drupal/cas": "^3.1"  (resolved 3.1.2)`; `"drupal/cas_attributes": "^3.0@beta"  (only 3.0.0-beta1 supports D11)`; `"drupal/views_bulk_operations": "^4"  (resolved 4.4.11)`; `"drupal/markdown": "^3"  (resolved 3.1.0)`; `"php": ">=8.3"`
- [ ] composer.json currently has an empty `require`, so add the entries above (the type stays `drupal-custom-module`).

### 5.2 Deprecations (Drupal core / contrib)

phpstan reports:

```
modules/yse_cas_extras/src/Form/BulkCasAddUsers.php:122:Fetching deprecated class constant EVENT_PRE_REGISTER of class Drupal\cas\Service\CasHelper:
modules/yse_cas_extras/src/Form/BulkCasAddUsers.php:131:Fetching deprecated class constant SUBSCRIBER_DENIED_REG of class Drupal\cas\Exception\CasLoginException:
modules/yse_cas_extras/src/Subscriber/CasPostLoginEventSubscriber.php:68:Fetching deprecated class constant EVENT_POST_LOGIN of class Drupal\cas\Service\CasHelper:
modules/yse_cas_extras/src/Subscriber/CasPostLoginEventSubscriber.php:84:Fetching deprecated class constant SYNC_FREQUENCY_EVERY_LOGIN of class Drupal\cas_attributes\Form\CasAttributesSettings:
modules/yse_cas_extras/src/Subscriber/CasPreLoginEventSubscriber.php:69:Fetching deprecated class constant EVENT_PRE_LOGIN of class Drupal\cas\Service\CasHelper:
modules/yse_cas_extras/src/Subscriber/CasPreLoginEventSubscriber.php:80:Fetching deprecated class constant SYNC_FREQUENCY_EVERY_LOGIN of class Drupal\cas_attributes\Form\CasAttributesSettings:
modules/yse_cas_extras/src/Subscriber/CasPreRegisterEventSubscriber.php:54:Fetching deprecated class constant EVENT_PRE_REGISTER of class Drupal\cas\Service\CasHelper:
modules/yse_cas_extras/src/Subscriber/CasPreRegisterEventSubscriber.php:65:Fetching deprecated class constant SYNC_FREQUENCY_NEVER of class Drupal\cas_attributes\Form\CasAttributesSettings:
modules/yse_cas_extras/src/Subscriber/ExternalAuthRegisterEventSubscriber.php:74:Fetching deprecated class constant SYNC_FREQUENCY_NEVER of class Drupal\cas_attributes\Form\CasAttributesSettings:
modules/yse_userdata/src/Plugin/YseUserdataPluginManager.php:27:Plugin manager Drupal\yse_userdata\Plugin\YseUserdataPluginManager passes Drupal\yse_userdata\Plugin\Annotation\YseUserdata as the plugin definition attribute name to DefaultPluginManager::__construct(), but it is not an attribute class implementing Drupal\Component\Plugin\Attribute\AttributeInterface. Not supporting attribute discove
src/Subscriber/UserextrasPostRowSaveEventSubscriber.php:111:Call to deprecated function user_load_by_mail():
```

### 5.3 PHP 8.4

```
PHP Deprecated:  Drupal\yse_accountmanager\YseAccountmanagerException::__construct(): Implicitly marking parameter $previous as nullable is deprecated, the explicit nullable type must be used instead in src/YseAccountmanagerException.php on line 13
PHP Deprecated:  Drupal\yse_userdata\YseUserdataException::__construct(): Implicitly marking parameter $previous as nullable is deprecated, the explicit nullable type must be used instead in modules/yse_userdata/src/YseUserdataException.php on line 13
modules/yse_userdata/src/YseUserdataException.php:13:Deprecated in PHP 8.4: Parameter #4 $previous (Exception) is implicitly nullable via default value null. [identifier=parameter.implicitlyNullable]
src/YseAccountmanagerException.php:13:Deprecated in PHP 8.4: Parameter #4 $previous (Exception) is implicitly nullable via default value null. [identifier=parameter.implicitlyNullable]
```

### 5.4 Repo-specific fixes (manual)

- [ ] **PHP 8.4:** implicit nullable `$previous = NULL` in `YseAccountmanagerException::__construct()` (src/YseAccountmanagerException.php:13) and `YseUserdataException::__construct()` (modules/yse_userdata/src/YseUserdataException.php:13) → `?\Throwable $previous = NULL`.
- [ ] Rector `UserLoadByNameAndMailRector`: `user_load_by_name()/user_load_by_mail()` → `loadByProperties()` in 5 files (ExternalAuthRegisterEventSubscriber, YalesitesDirectoryProxyConfigOverrides, YseUserdata, YseDiscourseUtils, UserextrasPostRowSaveEventSubscriber).

### Submodule yse_cas_extras
  - [ ] `CasHelper::EVENT_PRE_LOGIN|EVENT_POST_LOGIN|EVENT_PRE_REGISTER` deprecated in cas 3.0 (removed in a later 3.x): subscribe with the event **class** names (`CasPreLoginEvent::class`, etc.) (CasPreLoginEventSubscriber.php:69, CasPostLoginEventSubscriber.php:68, CasPreRegisterEventSubscriber.php:54, BulkCasAddUsers.php:122).
  - [ ] `CasLoginException::SUBSCRIBER_DENIED_REG` deprecated (BulkCasAddUsers.php:131).
  - [ ] `CasAttributesSettings::SYNC_FREQUENCY_*` deprecated → `\Drupal\cas_attributes\SyncFrequency::Never|EveryLogin` enum (4 places).
  - [ ] `CasPreLoginEvent::setDrupalUsername()` does not exist in cas 3.1.2 (CasPreLoginEventSubscriber.php:104); only `CasPreRegisterEvent::setDrupalUsername()` does. Move the username mapping to the pre-register subscriber (or a `CasPreUserLoadEvent` subscriber) and confirm the intended behaviour.
  - [ ] Note: the new enum/constants exist only in cas_attributes 3.x, so require cas ^3.1 / cas_attributes ^3.0.


### Submodule yse_userdata
  - [ ] Missing config schema: `yse_userdata.settings` and `system.action.yse_userdata_refresh_action` `configuration` (smoke install fails on both cores). Add config/schema.
  - [ ] `GuzzleHttp\ClientInterface::get()` (YalesitesDirectoryProxy.php:195) → `request('GET', …)`; `ServerException::hasResponse()` and `$e->getResponse` property access (233,241) are wrong for Guzzle 7: use `$e->getResponse()`.
  - [ ] `Json::decode()` called with 2 args (200); it takes 1.
  - [ ] `YseUserdataPluginManager` passes only an annotation class (src/Plugin/YseUserdataPluginManager.php:27); annotation-only discovery is deprecated in drupal:11.2.0. Add an attribute class, convert the plugins, and pass the attribute class.


### Submodule ys_secrets
  - [ ] Constraint bump to `^11.5` and `version: v3.0.0`; already installs cleanly on D11.5.

- [ ] phpcs: 874 errors, 172 warnings: the largest cleanup in the set. Run phpcbf per submodule and commit separately.

### 5.5 Other phpstan findings

Total **80** at level 2: 11 deprecation, 2 PHP 8.4, 4 unknown class/function or wrong arg count, 18 type-narrowing (undefined method/property on an interface, possibly undefined variable), 40 DI style (`\Drupal` in classes, `new static`), 5 other.

Unknown class/function or wrong argument count (fix all of these):

```
modules/yse_userdata/src/Plugin/YseUserdata/YalesitesDirectoryProxy.php:200:Static method Drupal\Component\Serialization\Json::decode() invoked with 2 parameters, 1 required. [identifier=arguments.count]
modules/yse_userdata/src/Plugin/YseUserdata/YalesitesDirectoryProxy.php:241:Static method Drupal\Component\Serialization\Json::decode() invoked with 2 parameters, 1 required. [identifier=arguments.count]
modules/yse_userdata/src/YseUserdataManager.php:127:Method Drupal\yse_userdata\YseUserdataManager::lookupkey() invoked with 0 parameters, 1 required. [identifier=arguments.count]
src/Service/YseDiscourseUtils.php:407:Static method Drupal\Component\Serialization\Json::decode() invoked with 2 parameters, 1 required. [identifier=arguments.count]
```

- [ ] Fix type-narrowing findings with `instanceof` guards or `@var` tags; don't widen signatures.
- [ ] DI-style findings (`\Drupal` calls in classes, `new static()`): inject services where cheap, otherwise accept and list in `phpstan.neon` ignoreErrors with a reason.

### 5.6 Coding standards (phpcs)

**874 errors, 172 warnings**; phpcbf can fix **847** automatically. Top sniffs:

| Count | Sniff |
|---:|---|
| 94 | `Drupal.WhiteSpace.ScopeIndent.IncorrectExact` |
| 93 | `Drupal.Commenting.DocCommentAlignment.SpaceBeforeStar` |
| 84 | `Drupal.Files.LineLength.TooLong` |
| 84 | `Drupal.Commenting.InlineComment.NoSpaceBefore` |
| 79 | `Drupal.Commenting.InlineComment.NotCapital` |
| 76 | `Drupal.Commenting.InlineComment.InvalidEndChar` |
| 43 | `Squiz.WhiteSpace.SuperfluousWhitespace.EndLine` |
| 42 | `Drupal.ControlStructures.ControlSignature.SpaceAfterCloseParenthesis` |
| 34 | `DrupalPractice.Commenting.CommentEmptyLine.SpacingAfter` |
| 28 | `Drupal.Commenting.InlineComment.SpacingAfter` |

- [ ] Run `phpcbf` first, then fix the rest by hand.
- [ ] `Drupal.InfoFiles.AutoAddedKeys.Version` (if reported) is an **accepted exception**: the `version:` key is kept on purpose (`v3.0.0` now; `tagbump.sh` uses it for later patch releases).
- [ ] `Drupal.Files.TxtFileLineLength` hits in `.md` files are low priority; wrap README/docs at 80 chars when convenient.

### 5.7 Rector (dry run)

Would change **5** file(s): `modules/yse_cas_extras/src/Subscriber/ExternalAuthRegisterEventSubscriber.php:2`, `modules/yse_userdata/src/Config/YalesitesDirectoryProxyConfigOverrides.php:2`, `modules/yse_userdata/src/YseUserdata.php:3`, `src/Service/YseDiscourseUtils.php:2`, `src/Subscriber/UserextrasPostRowSaveEventSubscriber.php:2`.
Rules applied: `UserLoadByNameAndMailRector`.

- [ ] Apply with the shared config (D11.5 minimum, 11.1–11.4 breaking sets on, BC wrappers off), then review every hunk.

## 6. Verification

Run from the harness root (`~/d11-harness`); the shared configs live in the workspace's `INPROGRESS/qa/`.

```bash
/workspace/INPROGRESS/qa/scan.sh yse_accountmanager     # re-runs lint, phpstan, phpcs, rector into INPROGRESS/scans/yse_accountmanager/
/opt/qa/stan/vendor/bin/phpstan analyse -c /workspace/INPROGRESS/qa/phpstan.neon --autoload-file vendor/autoload.php web/modules/custom/yse_accountmanager
/opt/qa/coder/vendor/bin/phpcs --standard=/workspace/INPROGRESS/qa/phpcs.xml /workspace/yse_accountmanager
SMOKE_MODULES=yse_accountmanager,ys_secrets,yse_cas_extras,yse_userdata vendor/bin/phpunit -c phpunit.xml web/modules/smoke_harness/tests
```

- [ ] phpstan: 0 errors; phpcs: 0 errors; `php -l` clean on 8.4
- [ ] Composer resolves `slattery/yse_accountmanager:dev-d11` in the D11 harness
- [ ] Smoke install/uninstall passes on D11.5 for every submodule
- [ ] Manual check: CAS login of a new NetID creates a user with expected roles; run the userdata refresh VBO action; if Discourse kept, verify SSO payload.

Harness caveat: the container's SQLite is 3.40.1, below D11's 3.45 minimum, so the D11 harness has a **harness-only** patch to `SQLITE_MINIMUM_VERSION`. Do the final manual check on a real D11 site (MySQL/MariaDB).

## 7. Release

1. Do the code changes above on this `d11` branch (this PLAN.md is its first commit), including `version: v3.0.0` in info.yml and every submodule's info.yml.
2. From the host: `git push -u origin d11`, open a PR against `main`, review, and merge.
3. **Do not run `tagbump.sh` for this release** (it only bumps the patch number). Tag by hand on `main` after the merge: `git tag -a v3.0.0 -m "version v3.0.0: Drupal ^11.5" && git push origin v3.0.0`.
4. `tagbump.sh` resumes for later fixes (`v3.0.0` → `v3.0.1`, …). Sites still on Drupal 10 must stay on the v1.1.4 line.
