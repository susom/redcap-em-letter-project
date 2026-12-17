# Security hardening — December 2026

`ProxyLetterReconciliation.php` and `GetLetter.php` are no-auth pages reached by proxies through emailed links.

## Changes

* **Portal session binding.** A successful login (emailed code plus link hash) now regenerates the PHP session and
  stores the participant's record (`$_SESSION['letter_portal_record']`, plus the project id).
  * Every AJAX action (`saveResponse`, `emailPDF`, `downloadPDF`, `printPDF`, `saveNewEmail`, `checkWitnessForm`)
    requires that session. It acts only on that record and ignores any posted `record_id`. Without a session it
    returns 401.
  * `GetLetter.php` without a REDCap login serves only the session's record. Anything else gets 403.
* **Staff link.** The project link "Get Letter PDF" is now `GetLetter.php`, an authenticated page under the framework's
  link check, instead of `GetLetter.php?NOAUTH`.
* **`lookupByCode()`** uses a parameterized query. The login code was placed into SQL with `sprintf('%s')`.
* `saveResponse` passed the bare constant `overwrite`, which fatals on PHP 8. It is now the string `'overwrite'`.

## Verification (local REDCap 17.6.7, throwaway project, fake records)

| Case | Before | After |
|---|---|---|
| `GetLetter?id=<any>` with no login | letter PDF returned | 403 |
| `emailPDF` for another record, no login (self-made CSRF cookie and token) | "successfully sent" to the attacker address | 401 |
| Login code with an SQL payload | injected SQL ran (time-based payload confirmed) | treated as a literal: "code not valid" |
| Proxy logs in with code + hash, then `GetLetter` for own record | PDF | PDF |
| Same proxy, `GetLetter` for another record | PDF | 403 |
| Same proxy, AJAX with a forged `record_id` | acted on the forged record | acts on own record |

Note: framework v8+ protects no-auth POSTs with a double-submit cookie, and a bot can set both the cookie and the
token, so it is not access control. The session binding above is the control.

## Second commit: Copilot review follow-ups

* **A page left open for another login is refused.** Each portal request carries the record the page was rendered
  for. If the browser has since logged into a different record (for example in a second tab), the request now gets
  409 instead of silently acting on the session's newer record. Before this, record A's open page saved its answers
  into record B, and could email B's letter.
* **`saveResponse` is bound to the project's record-ID field.** After merging the posted fields, the save sets
  `REDCap::getRecordIdField()` to the session record (and drops a stray `record_id` when that isn't the field name).
  It also always uses the configured final event, so a posted `redcap_event_name` can't redirect it.
* `saveData` errors can come back as a string; the check no longer calls `count()` on them (that was a PHP 8 fatal).

| Case | Commit 1 | Now |
|---|---|---|
| Log in as L-1, then L-2 in the same browser; L-1's page saves | **written to L-2** | 409, nothing written |
| Same, L-2's page saves | saved to L-2 | saved to L-2 |
| Record-ID field named `study_id`; posting `study_id=L-2` | fatal (`count()` on a string); no write | saved to the session record L-1; L-2 unchanged |
| Normal save of own record | saved | saved |

In the `study_id` case the cross-record write did not happen before either, because the stray `record_id` field made
`saveData` fail. Every save also failed on such a project, though, and that is now fixed too.

(Tested on local REDCap 17.6.7, project 386, fake records L-1 and L-2. The record-ID field was renamed temporarily
for the `study_id` case.)
