# Contributing to Magna DMS

Thanks for helping. A few rules keep the plugin small and safe.

## Setup

Magna DMS is a plugin, so it is developed inside a Magna CMS checkout:

1. Clone Magna CMS and this repository into `plugins-dev/magna/dms`.
2. Add a `path` repository for it in the Magna `composer.json` and require
   `magna-cms/dms`.
3. Enable the git hooks: `git config core.hooksPath .githooks`.

## Before you open a pull request

Run, from the Magna checkout:

```bash
composer plugin-check -- magna/dms
```

That runs Pint, PHPStan (level 9, no baseline) and the full Pest suite. All three
must be green. New behaviour needs a test; anything that touches workspace
isolation needs a case in `tests/Feature/TenancyIsolationTest.php`.

## Ground rules

- Every query on workspace data goes through the `WorkspaceScope`. Reaching
  across workspaces is an explicit `acrossAllWorkspaces()` call and needs a
  reason in the code.
- Controllers stay thin: authorise, validate, call a service, shape the response.
- No `@phpstan-ignore`, no baselines. Fix the type instead.
- Commit subjects look like `type(scope): lowercase summary` (feat, fix,
  refactor, test, docs, chore), 100 characters or fewer.
- Do not add dependencies without discussing them first.
