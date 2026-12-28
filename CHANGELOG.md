# Changelog

## v3.0.0

Requires Drupal 11.5 and PHP 8.3 or later. Sites on Drupal 10 should stay on
v1.1. Run the database updates after updating, then export the configuration.

### Removed

All support for Discourse:

- The bulk actions *SSO Sync with YSE Discourse* and *Delete User from
  Discourse*. An update deletes them, and takes them out of views.
- Changes to Discourse accounts when a user is cancelled, deleted, registered
  or migrated. **Accounts in Discourse are no longer deleted or anonymised with
  the Drupal account.**
- The service `yse_accountmanager.discourseutils`.
- The use of Discourse SSO, Config Token and Markdown.

If nothing else on the site uses them, you can also remove:

- the module Discourse SSO, which has no release for Drupal 11
- the config token `discourse_user_actions`
- `discourse_secret`, `discourse_host`, `discourse_username` and `discourse_key`
  in `secrets.json`

### Changed

- The modules declare what they need. Check that these are installed: Migrate
  and External Authentication for YSE Account Manager; Views Bulk Operations,
  Taxonomy and External Authentication for YSE User data manager; CAS 3, CAS
  Attributes 3 and External Authentication for YSE CAS Extras. YSE Account
  Manager and YSE CAS Extras also need YSE User data manager.
- The title on the user form is the title from the directory. Before, the form
  had a value of its own. An update moves the values that were entered. The
  title can't be changed if it is updated on every login.
- The action *Populate credentials from profile data* skips unpublished
  profiles, as its message says.
- Users that are added in bulk get the fields and roles that are mapped in CAS
  Attributes.
- Plugins for lookups are defined with an attribute. Annotations still work.
  Classes that extend `YseUserdataPluginBase` need a logger in the constructor.

### Fixed

- With *Every login* in CAS Attributes, logins failed with CAS 3. The username
  is no longer set at each login.
- Directory data was added after CAS Attributes had mapped the fields and roles.
- Registrations and logins failed if the directory had an error or no record,
  or if there was no private files directory.
- Lookups by UPI failed.
- The help pages failed or were empty.
