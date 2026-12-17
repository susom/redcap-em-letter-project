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
