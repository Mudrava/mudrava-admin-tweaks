# Contributing to MUDRAVA Admin Tweaks

Thanks for your interest in improving the plugin.

## Before you start

- For vulnerabilities, follow [SECURITY.md](SECURITY.md) - never open a public
  issue for a security report.
- For a new tweak idea, open a feature request issue first. A tweak earns its
  place only if it is small, safe, and useful to many sites - not a niche
  workflow for one theme.
- By participating you agree to the [Code of Conduct](CODE_OF_CONDUCT.md).

## How tweaks work

Every tweak group uses a `manifest()` contract in `src/Core/AbstractModule`.
Domain hook groups live in `src/Modules/AdminTweaks/Hooks/` as traits.
A tweak registers its hooks only when its toggle is enabled; a disabled tweak
does not register tweak-specific hooks. Keep that invariant: no side effects at
construct time, no hooks registered behind a disabled switch.

## Development setup

Requirements: PHP 8.2+, a local WordPress 6.6+ install (Docker or Local).

```bash
# syntax-check every PHP file
find . -name '*.php' -not -path './node_modules/*' -exec php -l {} \;

# build the wp.org-ready release zip
./tools/build-zip.sh
```

For the Docker integration stand, run the isolated integration, AJAX and smoke suites sequentially:

```bash
docker compose -f tests/docker-compose.stand.yml up -d
bash tests/bootstrap-stand.sh
bash tests/run-integration.sh
bash tests/ajax-integration.sh
bash tests/smoke.sh
```

There is no build step for assets: CSS and JS are plain and served as-is.

## Adding a tweak

1. Add the toggle to the module settings schema (default off).
2. Register hooks inside the enabled branch only.
3. Sanitize input with the shared helpers in `src/Core/Sanitize`; escape all
   output.
4. Add the label to the settings view and make sure the field has a real
   `<label>` association (see [ACCESSIBILITY.md](ACCESSIBILITY.md)).
5. Update `readme.txt` (description section + changelog) and `CHANGELOG.md`.

## Pull requests

- One tweak or one fix per PR; describe the problem before the solution.
- Test on the oldest supported WordPress (6.6) and the latest.
- Keep commit messages imperative and specific.

## Coding standards

WordPress PHP Coding Standards, aligned with the existing code. Prefer early
returns, avoid magic numbers, and keep functions small enough to read at once.
