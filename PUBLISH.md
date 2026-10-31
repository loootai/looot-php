# Publishing looot-php

The package is `looot/looot-php` on [Packagist](https://packagist.org). On 2026-10-31 the name
was free (`https://repo.packagist.org/p2/looot/looot-php.json` answered 404) and the `looot`
vendor had no packages.

Packagist does not take uploads and has no trusted publishing. It reads `composer.json` and the
git tags from this GitHub repo. A version exists on Packagist as soon as a `vX.Y.Z` tag is on
GitHub and Packagist has been told about it.

## Once: submit the package (Walid)

1. Sign in at https://packagist.org with GitHub (the account that owns or admins `loootai`).
   Approve the Packagist GitHub app for the `loootai` organisation when asked.
2. Open https://packagist.org/packages/submit, paste `https://github.com/loootai/looot-php`,
   click Check, then Submit. This claims the `looot` vendor name for your account.
3. Turn on auto-update: on https://packagist.org/profile/ under "Your packages", the package
   should say it is auto-updated through the GitHub app. If it says "not auto-updated", add a
   webhook in GitHub, repo Settings, Webhooks, Add webhook:
   - Payload URL: `https://packagist.org/api/github?username=<your packagist username>`
   - Content type: `application/json`
   - Secret: your Packagist API token from https://packagist.org/profile/ (Show API Token)
   - Events: "Just the push event"
4. Optional: on the package page, add the other `loootai` admins as maintainers.

## Each release

1. Set `VERSION` in `src/Looot.php` and the `## X.Y.Z - YYYY-MM-DD` heading in `CHANGELOG.md`.
2. Run `composer install && composer test`, commit, push to `main`.
3. Tag and push: `git tag v0.1.0 && git push origin v0.1.0`.
4. Packagist picks the tag up within a minute through the hook. Check
   https://packagist.org/packages/looot/looot-php.
5. When GitHub Actions are on for this repo, `.github/workflows/release.yml` runs the tests on the
   tag, checks the tag matches `VERSION` and creates the GitHub release. With Actions off, create
   the release by hand: `gh release create v0.1.0 --notes-file <notes>`.

Never move or delete a pushed tag: Composer caches it, and users who installed it keep the old code.

## After the first release

- Update the README status line and drop the "before the Packagist release" install block.
- Add PHP to the docs.looot.ai `sdks` page.
