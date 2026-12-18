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

## Third commit: messages in the UI, and the framework CSRF token (Copilot + found while testing)

* **Refusal messages are shown.** The 409 ("this page belongs to a different login") and 401 ("session expired")
  responses go to the AJAX `.fail()` handlers, which only showed "saveResponse Failed!" and the like. The new
  `alertAjaxFailure()` shows the server's message. Without one, it shows the old text plus "Please reload the page
  and try again."
* **The portal never sent the module framework's CSRF token (older than this PR).** With `framework-version` 15 and
  no `no-csrf-pages`, the framework requires its token on every POST to this no-auth page. The login form, the
  survey-complete auto-login form and the portal's AJAX calls sent none. On local REDCap 17.6.7 a real browser login
  ended in the framework's "The 'redcap_csrf_token' parameter is required" exception. Master has the same
  configuration, so check whether proxies can currently log in on production. Now:
  * `pages/login.php` and the survey-complete form in `LetterProject.php` post `redcap_csrf_token` from
    `getCSRFToken()`. The framework copies that field into its own token, so this is the name it reads.
  * `pages/reconciliation.php` exposes the token. `js/letter_project.js` adds it to every jQuery POST
    (`ajaxPrefilter`).
  * This is the framework's double-submit cookie. Each page load issues a new one, so a page left open while the same
    browser loads another portal page gets the framework's refusal, and the user sees "… Please reload the page and
    try again."

| Case (real browser, no hand-made tokens; project 386) | Before | After |
|---|---|---|
| Log in with the emailed code | **framework CSRF exception** | portal shown |
| Save from the portal | (not reachable) | request reaches the module; its message is shown* |
| Tab A after tab B logged in as another record | (not reachable) | "saveResponse Failed! Please reload the page and try again."; nothing written |
| Tab A with a current token (reaches the module check) | generic "saveResponse Failed!" | "This page belongs to a different login. Please reload …"; nothing written |
| API cases from commits 1–2 (bot access, injection, own PDF, 409) | pass | pass |

\* The local test project has only a few of the portal's fields, so the save itself returns the module's "Error saving
response" message there. The survey-complete auto-login was checked by code review only, because completing the
witness survey isn't set up locally.
