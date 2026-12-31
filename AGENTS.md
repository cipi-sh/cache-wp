<!-- cipi-template: the same file is in every Cipi repository, kept in sync by the maintainers. -->

# AGENTS.md — Cipi Cache for WordPress

Instructions for AI coding agents (Claude Code, Cursor, Copilot…) and for people working on **[cipi-sh/cache-wp](https://github.com/cipi-sh/cache-wp)**. Read it before changing anything here.

## This repository

**Cipi Cache for WordPress** — WordPress plugin that purges the pages of Cipi's nginx page cache that a change touches.

| | |
| --- | --- |
| Stack | PHP >= 8.1 (WordPress plugin), React admin page built with @wordpress/scripts |
| Default branch | `main` — branch from it, open pull requests against it, never push to it |
| Release | A release is a pull request that runs `python3 .github/scripts/changelog.py release`, then `scripts/bump-version.sh` (stamps `cipi-cache.php` and `readme.txt`; CI checks they agree): on merge, the release workflow tags `X.Y.Z` and attaches `cipi-cache.zip`. |
| Tests | [Run the tests](#run-the-tests) |

It is one of the ten repositories of the Cipi ecosystem: [cipi](https://github.com/cipi-sh/cipi) (the core), [website](https://github.com/cipi-sh/website), [api](https://github.com/cipi-sh/api), [gui](https://github.com/cipi-sh/gui), [cli](https://github.com/cipi-sh/cli), [sdk](https://github.com/cipi-sh/sdk), [cache-wp](https://github.com/cipi-sh/cache-wp), [cache-php](https://github.com/cipi-sh/cache-php), [agent](https://github.com/cipi-sh/agent), [whmcs](https://github.com/cipi-sh/whmcs). The core is the source of truth: the API calls `sudo cipi …`; the panel, the SDK, cipi-cli and WHMCS call the API; the website documents all of it.

## Principles every change respects

1. **The server is the user's.** No telemetry, nothing phones home, no account.
2. **Native, not containers.** Apps run on Ubuntu packages, isolated by Linux users.
3. **Every app in its own cell.** Never weaken isolation for convenience.
4. **Nothing changes by updating.** New features are opt-in; a behaviour change is a fix or is announced.
5. **Safe by default, explicit when destructive.** `--yes` or a confirmation; no questions without a terminal.
6. **The panel reaches only as far as a panel should.** Shell-only operations stay shell-only.

## How to work

- **Read first**: the files you change, the code around them, the tests of that area, and the latest entries of the changelog.
- **Match the code around you**: same style, same helpers, comments that explain *why* with the history that made the code necessary.
- **Test**: every change in behaviour has a test; a bug fix starts with a test that fails. Run the tests (below) and paste the result in the pull request.
- **Stay in scope**: change what the issue asks; report other problems separately.
- **Branches**: `feature/<issue>-<name>`, `fix/<issue>-<name>` or `fix/<version>`, `docs/…`, `ci/…`, `deps/…`, `refactor/…`, `test/…`, `security/…`, `version-X.Y.Z`. Never a branch named after a tool (`claude/…`, `copilot/…`).
- **Commit messages and pull request titles**: `<version or area>: <what changed for the user> (#issue)`, 100 characters at most, no `feat:`/`fix:` prefix, no period, no emoji, a blank line before the body: `Shield: the WAF's events by path (--path=)`, `6.0.1: cipi mailer check and cipi disk no longer seem to hang`. Check them with `python3 .github/scripts/pr_policy.py range origin/main..HEAD`.
- **No AI attribution, anywhere.** Never add `Co-authored-by:` or any other trailer for an AI tool, a "Generated with/by …" line, a robot emoji, or a tool's name or address as author or committer, in commits, pull requests, issues, comments or code. The person who asked for the change signs it. If a tool adds such a line by itself, remove it before you push; the `pr-policy` check refuses it.
- **The changelog**: a change to the code adds its entry to `CHANGELOG.md`, where there is one, under `## [Unreleased]` at the top (write the heading if it is not there). Never a version: the release does that.
- **Never** push to `main` (only pull requests reach it, with `ci` and `pr-policy` green), tag (the release workflow does), publish a release, or run anything against a real server you were not given for that purpose.
- **Never** put secrets (tokens, `.env` values, keys) in code, tests, logs, issues or pull requests. Never invent facts, output, issue numbers or CVE identifiers.

## Run the tests

```bash
composer dump-autoload && php tests/run.php && php tests/version.php && npm ci && npm run lint:js && npm run lint:css && npm run test:js
```

## Voice

Everything is in **English**: code, comments, messages, docs, commits, pull requests. Plain and concrete: short sentences, the user's point of view, the command to type, numbers over adjectives ("in 4 s where it took 13"). British spelling in prose (*behaviour*, *colour*, *licence*). *Cipi* with a capital in sentences, `cipi` for the command, never *CIPI*. No hype words (*seamless, robust, powerful, leverage*), no exclamation marks, no emoji.

## Rules of Cipi Cache for WordPress

- A WordPress plugin (PHP 8.1+) with a React admin page built with `@wordpress/scripts`. Follow WordPress's coding standards for PHP, its components for the admin page.
- It purges **only what a change touches**; anything that purges more must be a setting, on by default only when it was the plugin's behaviour before.
- Multisite and WordPress in a folder are first-class: test both.
- `CHANGELOG.md` is the source of the version. The release pull request runs `python3 .github/scripts/changelog.py release`, then `scripts/bump-version.sh`, which stamps `cipi-cache.php` and `readme.txt`; CI's `version` job fails while they disagree. Merging it tags `X.Y.Z`; the release workflow builds the zip and attaches it.
- PHP tests, `npm run lint:js && npm run lint:css`, `npm run test:js` and the zip build must pass (CI).

## Definition of done

- [ ] Linked to an issue (unless a small fix).
- [ ] Tests added; the whole suite passes as before.
- [ ] User-facing text in the project's voice; docs updated or a website issue opened.
- [ ] What existing users see on update is described in the pull request.
- [ ] No secrets, no new dependency without a reason.

Security problems: never in a public issue — [private vulnerability reporting](https://github.com/cipi-sh/cache-wp/security/advisories/new).
