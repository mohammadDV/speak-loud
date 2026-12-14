---
name: app-version
description: >-
  Bump and display SpeakLoudMate app version from the committed VERSION file
  (footer via config('app.version')). Use whenever preparing git add/commit
  commands for the user, creating commits, cutting a release, changing the
  site footer version, or when the user mentions APP_VERSION, VERSION, deploy
  verification, or "what version is live".
---

# App Version

## Source of truth

- File: `VERSION` at the project root (single line, semver, e.g. `1.0.0`).
- Config: `config('app.version')` reads `APP_VERSION` env if set, otherwise `VERSION`.
- UI: `resources/views/components/site-footer.blade.php` shows `v{{ config('app.version') }}`.

Do **not** rely on `.env` alone for release visibility — the committed `VERSION` file must ship with the deploy.

## When to bump

Bump `VERSION` on **every** commit the agent prepares or runs for this repo (including when only giving the user `git add` / `git commit` commands).

| Change type | Bump |
|-------------|------|
| Bug fix, chore, test, docs, refactor | patch (`1.0.0` → `1.0.1`) |
| New user-facing feature | minor (`1.0.1` → `1.1.0`) |
| Breaking / incompatible change | major (`1.1.0` → `2.0.0`) |

Default to **patch** if unsure. Do not bump for ask-mode-only answers with no commit command.

## Workflow (mandatory before commit commands)

1. Read current `VERSION`.
2. Write the new semver (newline-terminated single line).
3. Include `VERSION` in `git add`.
4. Mention the new version in the commit body or trailer when useful, e.g. `Version: 1.0.1`.
5. Remind the user that production must deploy this commit (and re-run `php artisan config:cache` if they cache config) for the footer to change.

## Example commit command shape

```bash
# after bumping VERSION to 1.0.1
git add VERSION path/to/other/files && git commit -m "$(cat <<'EOF'
fix(scope): short summary

Version: 1.0.1
EOF
)"
```

## Do not

- Leave `VERSION` unchanged when handing the user a commit command.
- Put secrets or environment-specific values in `VERSION`.
- Edit only `.env` / `APP_VERSION` instead of bumping `VERSION` for a normal release.
