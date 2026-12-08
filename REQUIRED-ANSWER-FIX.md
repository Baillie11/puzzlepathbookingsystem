# Required Answer fix — development only

Implemented and tested locally on 29 October 2026. Not deployed. No production connections or database changes were made during implementation/testing. No QA exports or captured production sources were added to either repository.

## Changes

- `puzzlepath-booking.php`: the single Quest Management editor displays the stored Required Answer using a DOM value assignment. NULL/undefined becomes blank; the reference answer is never substituted. An accessible warning appears when the selected type/mode requires an answer. Copy Reference Answer copies the current reference field only when clicked and never submits the form. Missing required configuration blocks the editor save request. Explicit `any`, no-input, photo and numeric-range configurations do not acquire an unnecessary required-answer constraint.
- Removed the older competing editor embedded in AJAX HTML. Kept sorting/reordering and the existing status/delete placeholder controls in the page script, and explicitly initialize sorting after initial and refreshed markup insertion. There is one load/render/save/refresh implementation.
- The existing PHP save handler still updates only the requested clue. Required Answer is now unslashed before sanitization so quoted answers persist correctly. No fallback or backfill was added.
- App `answer-validation.php`: pure text configuration guard and text validator. Missing NULL/empty/whitespace-only Required Answer for exact/contains/regex is a configuration exception. String `0` is not considered missing. Explicit `any` retains its behavior.
- App `submit_answer.php`: runs the guard immediately after loading the clue, before booking/previous-answer queries, uploads or answer-attempt writes. Returns HTTP 422, `success: false`, `error_code: clue_configuration_error`, `is_correct: null`, and `can_advance: false`, with a generic support message. It does not disclose answers or mark an incorrect attempt. The existing browser already displays `success: false` messages without advancing; no browser change was needed.

## Baseline and deployment caution

The local plugin contains unrelated uncommitted voucher changes, which were preserved. The local game page also has pre-existing changes and was not edited for this task.

The local validator lacked the production `any` branches. Its baseline was aligned with the previously inspected deployed validator before adding this fix. Numeric, multiple-choice and photo-upload helper bodies were compared and match that deployed source exactly; their behavior was not changed relative to production.

The deployed WordPress plugin has other differences from this development checkout, including road-challenge support. **Do not replace the deployed plugin wholesale with this local file.** After approval, merge only this task's editor/save changes into a fresh staging copy of the current deployed plugin, preserving its other features, and rerun these tests plus staging UI checks. No deployment package or automatic deployment was created.

## Automated verification

From `puzzlepath-booking`:

```text
node tests/clue-editor-test.js
php -d error_log=NUL tests/clue-save-test.php
php -l puzzlepath-booking.php
git diff --check
```

From `unified-puzzle-path/unified-puzzle-path`:

```text
php tests/answer-validation-test.php
php tests/quest-progress-test.php
node tests/quest-completion-client-test.js
php -l submit_answer.php
php -l answer-validation.php
git diff --check
```

All passed. Editor tests use the actual editor functions with jsdom and a captured AJAX transport; they check NULL/blank/whitespace, literal quoted answers, explicit copy, no automatic requests, input-type warning changes and the single-editor structure. Save tests execute the actual PHP save handler against an isolated in-memory SQLite fixture, checking explicit persistence, an omitted field remaining NULL, and unchanged unrelated rows.

Validator tests exercise 20 endpoint scenarios plus pure text checks. For all nine combinations of missing answer and exact/contains/regex, they assert a configuration response, no writes, and no booking/player queries. They cover configured correct/incorrect answers, `any`, no-input, simulated successful photo upload, numeric and multiple choice. The endpoint fixture substitutes configuration/bootstrap, database and photo I/O; no live endpoint or real player upload is used. Existing quest-progress and completion-client tests also passed. These are automated local checks, not a live WordPress browser or staging deployment acceptance test.

## Expected operational effect

After an approved deployment, misconfigured text clues will stop progression with a configuration error. Existing incorrect/correct answer records do not bypass the new configuration guard. The 54 missing-answer clues were not repaired. Review any data remediation separately. Numeric and multiple-choice missing-answer behavior remains outside this fix's scope.

## Rollback

There is nothing to roll back in production yet. Before any approved deployment, retain the exact currently deployed versions of the plugin and `submit_answer.php`, plus any prior `answer-validation.php`, outside the public web root.

For development rollback, reverse only this task's editor/save hunks and validator changes; do not reset entire repositories, since they contain unrelated work. Pre-change local files were retained privately under the QA working directory as `development-plugin-before-fix.txt` and `development-validator-before-fix.txt` for comparison. Remove the new helper only after reverting the endpoint that requires it. New tests and this note can remain or be removed independently.

For a future production rollback, restore the exact pre-deployment application files as a coordinated release; restore the old endpoint before removing a newly introduced helper. No database migration or data rollback is required. Reverting the validator reintroduces the prior accept-any behavior for missing text answers, so assess that consequence before rollback.

Await explicit deployment approval.
