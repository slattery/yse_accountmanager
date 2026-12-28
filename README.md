# YSE Account Manager

## Introduction

This project helps with the accounts and profiles of users at the Yale School
of the Environment (YSE). It has four modules:

- **YSE Account Manager** (`yse_accountmanager`) adds CAS accounts and profiles
  to users that are created by a migration.
- **YSE User data manager** (`yse_userdata`) looks users up in the Yale
  directory, and stores their NetID, UPI and title.
- **YSE CAS Extras** (`yse_cas_extras`) uses the directory when users register
  or log in with CAS.
- **YaleSites secrets** (`ys_secrets`) reads the Pantheon secrets file, for use
  in other modules. See [its README](modules/ys_secrets/README.md).


## Requirements

- Drupal 11.5 or later
- PHP 8.3 or later
- [External Authentication](https://www.drupal.org/project/externalauth)
- [Views Bulk Operations](https://www.drupal.org/project/views_bulk_operations)
- For YSE CAS Extras: [CAS](https://www.drupal.org/project/cas) 3 and
  [CAS Attributes](https://www.drupal.org/project/cas_attributes) 3

CAS Attributes 3 only has a beta release for Drupal 11. Composer installs it if
the site itself allows that:

```
composer require drupal/cas_attributes:^3.0@beta
```

Profiles are content of the type `yse_detail_profile`, with the fields and
vocabularies of the YSE site.


## Installation

Install as you would normally install a contributed Drupal module. For further
information, see
[Installing Drupal Modules](https://www.drupal.org/docs/extending-drupal/installing-drupal-modules).

When updating from v1, see [CHANGELOG.md](CHANGELOG.md).


## Configuration

### Directory service

The directory lookup reads these keys from the file `secrets.json` in the
private files directory:

- `ys_directory_service_host`
- `ys_directory_service_path`
- `ys_directory_service_name`
- `ys_directory_service_pass`

If a lookup fails, the reason is in the log, and the user can still log in. Data
from the directory is kept for 15 minutes, also if nothing was found. Change
this in `yse_userdata.settings`.

### Users who log in with CAS

*When should field mappings be applied to the user?* in the CAS Attributes
settings, `/admin/config/people/cas/attributes`, also decides when YSE CAS
Extras looks users up:

| | Never | Initial registration only | Every login |
|---|---|---|---|
| Username | NetID | Name from the directory | Name from the directory |
| Profile | None | Created at registration | Created at registration |
| Title and UPI | None | Stored at registration | Updated at every login |
| Title on the user form | Can be changed | Can be changed | Can't be changed |
| Adding users in bulk | Not possible | Possible | Possible |

- **The NetID and the username are independent.** The `authmap` table of
  External Authentication connects the NetID to the account. The username is
  only set at registration, and you can change it.
- **Two accounts can't have the same username.** A second person with the same
  first and last name can't register, until the first account is renamed.
- **Directory data can be mapped** like attributes from CAS: `firstname`,
  `lastname`, `name`, `email`, `phone`, `title`, `department`, `division`,
  `primary_affiliation`, `netid` and `upi`. For roles, use `hasStaffRole`,
  `hasFacultyRole`, `hasStudentRole`, `hasEmployeeRole`, `hasAffiliateRole`,
  `hasMemberRole` and `hasAlumnusRole` with the value `Y`.
- **Mapped roles are not removed** when the directory no longer reports them.

### Title and UPI on the user form

Select *Enable the Directory lookups for additional userdata* at
`/admin/config/people/accounts` to show them. Only users with the role
`administrator` can change them.

### Migrations

Add these options to the source of a migration that creates users. The source
needs the properties `email`, `netid` and `upi`.

```yaml
source:
  add_cas: true
  add_profiles: true
```

### Settings without effect

These settings are installed, but nothing uses them:

- `yse_accountmanager.settings`
- `yse_cas_extras.settings`
- `yse_userdata.yse_userdata_plugin.yalesites_directory_proxy`: the values are
  read from the secrets file
- `disallowed_paths` in `yse_userdata.settings`


## For developers

To use another directory, add a plugin in `Plugin/YseUserdata` that extends
`YseUserdataPluginBase` and has the attribute
`\Drupal\yse_userdata\Attribute\YseUserdata`. To look a user up:

```php
$user = \Drupal::service('yse_userdata.manager')->lookupkey('abc12');
// From the directory, or the cache.
$data = $user?->fetchUserdata('yalesites_dirproxy');
// Stored for the Drupal user.
$title = $user?->getUserdata($uid, 'title');
```

The key is a NetID, or a UPI of 8 digits.


## Maintainers

- [slattery](https://github.com/slattery)
