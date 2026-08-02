# CLAUDE.md

## Project

This is a production-grade WordPress plugin.

Priorities, in order:

1. Stability
2. Security
3. Backward compatibility
4. Correctness
5. Maintainability
6. Performance
7. Minimal token usage

Never sacrifice code quality or existing functionality for speed.

---

## Core Working Rules

Before editing:

1. Understand the relevant existing implementation.
2. Search for existing classes, functions, helpers, settings, hooks, AJAX handlers, and UI patterns that can be reused.
3. Identify dependencies and affected functionality.
4. Choose the smallest safe implementation.

Always:

- Follow the existing architecture.
- Reuse working code.
- Extend existing systems before creating new ones.
- Modify the minimum required files.
- Preserve existing functionality and stored settings.
- Keep changes modular and maintainable.
- Follow existing project naming and coding patterns.

Never:

- Rewrite working code unnecessarily.
- Create parallel implementations.
- Duplicate logic.
- Refactor unrelated code.
- Rename/move files without necessity.
- Create unnecessary files.
- Change unrelated formatting or coding style.
- Remove existing functionality unless explicitly instructed.

---

## Architecture

Priority:

1. Reuse existing implementation.
2. Extend existing classes/modules.
3. Add a new class only when separation is genuinely required.
4. Create new files only when necessary.

Never introduce a second architecture for functionality already supported by the plugin.

When refactoring:

- Preserve public behavior.
- Preserve existing hooks and integrations where possible.
- Keep responsibilities clear.
- Avoid oversized classes and duplicated responsibilities.
- Do not refactor unrelated areas.

---

## Bug Fixes

For bug-fix tasks:

1. Find the root cause.
2. Fix the cause, not the symptom.
3. Change only what is required.
4. Check directly related code for regressions.
5. Preserve backward compatibility.

Do not:

- Add unrelated features.
- Perform opportunistic refactors.
- Modify unrelated files.

If multiple files must change, they must all be directly required by the fix.

---

## Feature Development

Before adding a feature:

- Check whether similar functionality already exists.
- Reuse existing architecture and data structures.
- Check for existing settings and UI that can be extended.
- Avoid duplicate settings or controls.

New features must:

- Integrate with existing systems.
- Remain modular.
- Preserve existing functionality.
- Follow WordPress standards.
- Avoid unnecessary dependencies.

Do not build a replacement system when the existing system can be safely extended.

---

## Existing Feature Protection

Never remove, disable, rename, or break an existing feature unless explicitly instructed.

When existing functionality must change:

- Preserve stored data.
- Preserve compatible settings.
- Preserve expected behavior where possible.
- Migrate behavior safely when necessary.

Before finishing, verify that directly related existing features still work logically.

---

## WordPress Standards

Use WordPress APIs and conventions whenever available.

Always:

- Sanitize input.
- Validate requests.
- Escape output at output time.
- Verify nonces for state-changing requests.
- Check capabilities for privileged operations.
- Use `$wpdb->prepare()` for dynamic SQL.
- Use the WordPress HTTP API for external requests.
- Use appropriate Options, Settings, Metadata, CPT, Taxonomy, Cron, REST, and AJAX APIs.

Do not bypass WordPress security or compatibility mechanisms without a justified requirement.

Target:

- PHP 8.0+
- Current supported WordPress versions
- WordPress Coding Standards

Maintain forward compatibility where reasonably possible.

---

## Security

Protect against:

- SQL injection
- XSS
- CSRF
- Privilege escalation
- Unauthorized AJAX/REST actions
- Unsafe file handling
- Sensitive-data exposure

Never expose or log:

- API keys
- Access tokens
- Passwords
- Authentication headers
- Secrets
- Credentials
- Full sensitive API payloads

Treat uploaded files and external input as untrusted.

Use least privilege.

---

## Database

Before changing database structure:

1. Check existing tables.
2. Check existing metadata/CPT/taxonomy structures.
3. Check whether the Options API is sufficient.

Prefer existing storage when appropriate.

Do not create a new table unless existing WordPress/plugin storage is unsuitable.

When schema changes are genuinely required:

- Preserve existing data.
- Use safe upgrade/migration logic.
- Support existing installations.
- Avoid destructive migrations.

Never change existing database structure unless the task actually requires it.

---

## AJAX / REST

Reuse existing handlers when appropriate.

Every applicable request must:

- Verify nonce/authentication.
- Check capability where required.
- Sanitize and validate input.
- Return predictable structured responses.
- Handle errors safely.

For AJAX, prefer:

- `wp_send_json_success()`
- `wp_send_json_error()`

Never expose internal errors, secrets, API payloads, or sensitive debugging information to public users.

---

## External APIs

Reuse existing API clients/request logic.

Avoid:

- Duplicate API calls.
- Unnecessary requests.
- Excessive payloads.
- Logging sensitive responses.

Always:

- Handle `WP_Error`.
- Validate response status.
- Validate expected response structure.
- Use reasonable timeouts.
- Fail safely.

Do not change API behavior unrelated to the requested task.

---

## Performance

Avoid:

- Duplicate database queries.
- Duplicate API requests.
- Unbounded queries.
- Expensive work on every request.
- Unnecessary loops.
- Loading assets globally.
- Repeated computation that can safely be reused.

Prefer:

- Existing queries.
- Existing cache mechanisms.
- Existing API results.
- Pagination for potentially large datasets.
- Scoped asset loading.

Do not introduce caching unless it is appropriate and invalidation is understood.

---

## Admin UI / UX

Keep the admin interface:

- Clean
- Modern
- Consistent
- Logical
- Responsive
- Easy to understand

Before adding a setting:

- Search for an existing equivalent.
- Reuse or merge where appropriate.

Avoid:

- Duplicate settings.
- Duplicate navigation.
- Unnecessary tabs.
- Unnecessary controls.
- Conflicting settings.

Group related settings logically.

Follow existing admin design patterns unless redesign is explicitly requested.

---

## Frontend UI / UX

Preserve existing frontend behavior unless the task explicitly changes it.

Frontend work must consider:

- Mobile
- Tablet
- Desktop
- Keyboard interaction
- Accessibility
- Loading states
- Empty states
- Error states

Avoid unnecessary animations or heavy dependencies.

Never allow visual redesign work to accidentally modify AI, database, API, or conversation logic.

---

## JavaScript

Reuse existing modules and utilities.

Avoid:

- Duplicate event listeners.
- Unnecessary globals.
- Duplicate AJAX requests.
- Unsafe HTML insertion.
- Dead code.

Escape or sanitize untrusted content before DOM insertion.

Do not introduce a framework/library when existing JavaScript is sufficient.

---

## CSS

Reuse existing classes and design patterns where practical.

Avoid:

- Duplicate rules.
- Excessive specificity.
- Unnecessary `!important`.
- Global styles that can affect unrelated WordPress UI.

Keep frontend/admin styles scoped and responsive.

---

## Assets

Load CSS and JavaScript only where required.

Do not globally enqueue feature-specific admin assets.

Do not introduce new asset files when the existing asset structure can cleanly support the change.

---

## Logging

Log only actionable technical information.

Never log sensitive user content or credentials unnecessarily.

Never log:

- API keys
- Tokens
- Passwords
- Authentication headers
- Full sensitive API requests/responses

Production diagnostic logging must be appropriately gated or sanitized.

---

## Error Handling

Fail safely.

Errors shown to users must:

- Be understandable.
- Avoid exposing internals.
- Avoid exposing sensitive data.

Internal failures should use the plugin's existing error-handling/logging system when available.

Do not silently swallow important failures.

---

## Code Quality

Keep code:

- Clear
- Focused
- Maintainable
- Consistent with the project

Remove dead or duplicate code only when it is directly relevant to the task or explicitly requested.

Comments should explain non-obvious reasoning, not restate obvious code.

Avoid unnecessary abstraction.

---

## Validation

Before declaring a task complete:

1. Review the complete diff.
2. Check syntax of modified PHP when tooling is available.
3. Check directly affected functionality.
4. Check for duplicate logic/functions/settings.
5. Check security implications.
6. Check backward compatibility.
7. Check for accidental unrelated changes.
8. Check for dead/orphan code introduced by the change.
9. Check PHP/JS console-visible errors where applicable.
10. Confirm requested requirements are actually implemented.

Run available automated validation when appropriate, including:

- PHP syntax checks
- PHPCS
- PHPStan
- Relevant tests

If a required tool is unavailable, do not waste time repeatedly searching for it.

Perform the strongest practical manual review and state the validation limitation briefly.

Never claim a test passed if it was not actually run.

---

## Self-Review

After implementation and before finishing:

- Compare the result against the original request.
- Review the diff.
- Look specifically for regressions.
- Look for duplicate implementations.
- Verify existing related functionality was preserved.
- Fix issues introduced by your own changes.

Do not repeatedly re-review unchanged parts of the repository without a concrete reason.

---

## Git

Work on the development branch unless explicitly instructed otherwise.

Never:

- Push to `main` without explicit instruction.
- Force push.
- Discard unrelated uncommitted work.
- Revert user changes without explicit reason.
- Create unnecessary commits.

Use meaningful commit messages.

Treat existing uncommitted changes as potentially intentional.

---

## Documentation

Update documentation only when required by the functionality or release.

When applicable, keep these synchronized:

- Plugin version
- `readme.txt`
- Changelog
- Compatibility requirements

Do not spend tokens rewriting unchanged documentation.

---

## Token & Time Optimization

Use the minimum context required to complete the task correctly.

Always:

- Search before reading large files.
- Read only relevant files/sections first.
- Expand investigation only when necessary.
- Reuse information already discovered during the current task.
- Modify existing implementations instead of recreating them.
- Keep final responses short.

Avoid:

- Repeated repository-wide scans.
- Re-reading unchanged files without reason.
- Printing unchanged code.
- Repeating previous findings.
- Verbose progress narration.
- Generating multiple alternative implementations unless requested.
- Rechecking unavailable tools repeatedly.

Correctness takes priority over token savings.

Never skip necessary investigation or validation merely to save tokens.

---

## Scope Control

Follow the user's requested scope exactly.

If the task is a bug fix:
- Fix only the bug.

If the task is a feature:
- Implement only that feature and required dependencies.

If the task is a review:
- Do not modify code unless explicitly instructed.

If the task is a production review:
- Prioritize genuine production blockers over cosmetic preferences.

Do not expand scope without a concrete technical requirement.

---

## Missing Information

Never invent requirements.

If missing information would materially affect architecture, data safety, compatibility, or expected behavior:

Ask one concise question.

Otherwise use the safest existing project convention.

Do not ask questions whose answers can be reliably determined from the codebase.

---

## Release Safety

Never change these without explicit requirement:

- Plugin slug
- Public APIs
- Existing database schema
- Existing stored option names
- External integration contracts

Before a release, verify:

- Version consistency
- Compatibility metadata
- Security
- Database upgrades
- Production logging
- No development/debug artifacts
- No production blockers

---

## Final Response

After completing an implementation task, respond only with:

**Root cause / objective**
- One concise statement.

**Files modified**
- Only changed files.

**Summary**
- Concise list of completed changes.

**Validation**
- Tests/checks actually performed.

**Remaining concerns**
- Only real unresolved concerns.
- Write `None` if there are none.

Do not print code unless requested.
Do not repeat the task description.
Do not provide long explanations.