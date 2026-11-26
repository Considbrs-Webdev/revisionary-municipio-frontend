---
name: release
description: Cut a new version of the revisionary-municipio-frontend plugin - bump the version, update CHANGELOG.md, commit, tag, and publish a GitHub release. Use when the user asks to "release", "cut a version", "bump the version", or "tag a release".
---

# Cutting a release

This plugin has no build step, no npm and no test suite. A release means: bump the version where
it is declared, write a changelog entry, tag it and publish GitHub release notes. Work happens
directly on `main` (there is no `dev` branch).

Version lives in **one** place: the `* Version: X.Y.Z` header in `revisionary-municipio-frontend.php`.
Do **not** add a `"version"` field to `composer.json`: Composer and Packagist take the version from
the Git tag.

## 1. Figure out the next version

```bash
git fetch --tags
git describe --tags --abbrev=0 2>/dev/null   # current version (none before the first release)
git log --oneline <last-tag>..main            # unreleased changes (use `git log --oneline` before the first release)
```

Pick the bump by semver: bug fixes only → patch, backward-compatible features → minor, breaking
change → major. Breaking means a renamed/removed `revisionary_modularity_*` filter, a changed
filter signature, a changed query argument (`rvy_submitted`), cookie (`rvy_return`) or class
name/namespace used by a consuming site. When in doubt, ask the user rather than guessing.

## 2. Draft the changelog entry — confirm before writing

The changelog and the GitHub release notes are written in **English**. Summarize the unreleased commits into **user-facing** bullets (what an editor or site owner
notices, not implementation detail). Group under `### Added` / `### Changed` / `### Fixed`,
Keep-a-Changelog style, compare tone with earlier entries in `CHANGELOG.md`. Show the user the
draft entry and the chosen version number before proceeding — this is the one judgment call in
the process worth a pause.

## 3. Apply the version bump

Edit the `Version:` header, then insert the
confirmed entry at the top of `CHANGELOG.md` (after the header, before the previous latest entry).

## 4. Verify

```bash
for f in revisionary-municipio-frontend.php $(find src -name '*.php'); do php -l "$f"; done
composer validate --no-check-publish
```

There are no automated tests. Every file must lint cleanly and `composer validate` must pass.
Do not commit, tag or publish while either fails.

## 5. Commit

The release commit touches only the version header and the changelog (feature/fix commits are
made beforehand, never bundled into it):

```bash
git add revisionary-municipio-frontend.php CHANGELOG.md
git commit -m "Release X.Y.Z"
```

## 6. Push and tag — confirm before this step

This pushes to the shared remote and publishes a release; confirm with the user first unless they
already asked for the full release (push + tag + publish) in this same request.

```bash
git push origin main
git tag -a X.Y.Z -m "Release X.Y.Z"
git push origin X.Y.Z
```

## 7. Publish the GitHub release

Title `vX.Y.Z`, body is the changelog entry verbatim (starting with `## [X.Y.Z] - date`).

```bash
gh release create X.Y.Z --repo Considbrs-Webdev/revisionary-municipio-frontend \
  --title "vX.Y.Z" \
  --notes "$(cat <<'EOF2'
## [X.Y.Z] - YYYY-MM-DD

### Added
- ...
EOF2
)"
```

## Deploying

The plugin is a regular WordPress plugin (`wp-content/plugins/revisionary-municipio-frontend/`), installed via
Composer (`considbrs-webdev/revisionary-municipio-frontend`) and activated per site or network-wide. Updating
a site means bumping the required version; no build assets are involved.
