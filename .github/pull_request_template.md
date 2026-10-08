## What

- [ ] Describe the change and the problem it solves.

## Safety

- [ ] Disabled tweaks register no hooks (manifest invariant respected).
- [ ] All new input sanitized; all new output escaped.
- [ ] AJAX changes keep nonce + `manage_options` checks.

## Verification

- [ ] `php -l` clean on every changed file.
- [ ] Tested on WordPress 6.6 (floor) and the latest release.
- [ ] `./tools/build-zip.sh` produces an installable zip.

## Docs

- [ ] `readme.txt` and `CHANGELOG.md` updated.
