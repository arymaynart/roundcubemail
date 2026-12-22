# politicas_webmail (mARTdesign)

Webmail permissions configured per mailbox in the mail admin panel (the PostfixAdmin fork,
table `webmail_policy`; the keys are documented in `DOCUMENTS/WEBMAIL_POLICY.md` of that
fork). This plugin reads them for the logged-in user, once per request, and enforces them.

## What it enforces today

Key `forward.external` (with `forward.allowed_domains`). With `block`, the mailbox cannot send
whole messages automatically outside its own domain and the allowed domains:

| Where | How |
|---|---|
| Sieve filters (`redirect`, with or without `:copy`, and `report`), in the filter forms, the Forward and Out of office sections, the raw editor, the import from file and set copies | the managesieve plugin calls `sieve_checker()` before every save and every activation (see below) |
| Redirect forms | `managesieve_domains` is set to the accepted domains (config_get hook), so the user types only the local part; a saved target outside the list is shown as it is (not silently changed to the first domain of the list) |
| Identities | `identity_create` / `identity_update`: no Bcc or Reply-To outside the accepted domains |
| Sending (`message_before_send`) | "Resend" (bounce) only to accepted domains; Reply-To, Mail-Reply-To and Mail-Followup-To only to accepted domains; the Bcc that comes from the identity (saved before the block) is refused |

Normal sending (compose, reply and forward with typed To, Cc and Bcc) is not affected.

**Rules already saved.** A rule written before the block goes on working (this plugin does not touch
stored scripts) until it is disabled or deleted. On a save, a redirect outside the accepted domains is accepted only if its whole
top-level statement (its tokens, comments aside) is already in the saved version of the same
script: the user can rename, disable or delete that rule and change the other ones, but cannot
create a new one, widen its condition, copy it to another set or re-enable it after disabling it.
An activation accepts no active redirect outside. A disabled rule (`if false { ... }`, as
Roundcube writes it) never runs and is not counted. A target built with variables (`${...}`) is
never taken as already saved. Limit: the comparison is by statement, not by position, so moving an
unchanged old rule above a rule that ends with `stop` (or removing that `stop`) makes it apply to
more messages; a rule that already applies to every message (`if true`) cannot be widened this way. Before
saving a set that is going to be activated (Forward and Out of office sections on a set that is
not active), the activation check runs first, so that a refused activation leaves the set as it
was.

When the permissions cannot be read (database down, wrong grant, empty DSN), the **safe values**
apply: forwarding outside the own domain is blocked for everyone, the error goes to the
Roundcube log and the user sees a message of its own (the permissions could not be checked), not
the one that says the admin blocked it. A failure never opens a door an admin closed.

## Configuration

Add `politicas_webmail` to `$config['plugins']`. No configuration file is needed: by default the
plugin reads the PostfixAdmin database with the access the password plugin already uses to write
passwords (its `password_db_dsn`), so no MySQL account is created only for this. That access can
write the whole panel database; this plugin only runs `SELECT` on the `webmail_policy` table.
The password plugin does not run in AJAX and framed requests, where most checks happen, so the
access is usually read from its configuration file (`plugins/password/config.inc.php`, or
`config/password.inc.php`), in a scope of its own.
To use another account (for example one that can only read `webmail_policy`), copy
`config.inc.php.dist` to `config.inc.php` (ignored by git) and set `politicas_webmail_db_dsn`.

## Change in the managesieve plugin (keep it on upstream updates)

Four files of `plugins/managesieve/lib/Roundcube/` were changed, marked "mARTdesign":

- `rcube_sieve.php`: property `$policy_check`, constant `ERROR_POLICY` and method
  `policy_allows()`, called by `save()`, `save_script()` (both with the script name) and
  `activate()`; `policy_allows_activation()`, the activation check alone;
- `rcube_sieve_engine.php`: `connect()` sets `$policy_check` from this plugin, when it is loaded
  (null for a mailbox that is not blocked); `policy_refused()` leaves out the generic error
  message when the refusal came from the permissions (the plugin already showed its own); the
  redirect target outside `managesieve_domains` is kept as saved instead of being forced to the
  first domain; `merge_rule()` runs `policy_allows_activation()` before saving a set it is going
  to activate;
- `rcube_sieve_forward.php` and `rcube_sieve_vacation.php`: the same two points.

Without this plugin, `$policy_check` stays null and managesieve behaves exactly as upstream
(`managesieve_domains` is empty in our configuration, so the kept target changes nothing there).

## Files

- `politicas_webmail.php`: the plugin (reading, hooks, messages);
- `politicas_webmail_sieve.php`: pure functions, without Roundcube (Sieve scan and address check);
- `tests/PoliticasWebmailSieveTest.php`: tests of the pure functions (run by the workspace
  harness, not by `tests/phpunit.xml`).
