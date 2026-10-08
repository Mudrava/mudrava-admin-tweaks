# Accessibility statement

Last reviewed: 2026-10-08.

MUDRAVA Admin Tweaks is an administrator-only plugin: its UI lives entirely in
the WordPress dashboard and is reachable only by users with the
`manage_options` capability. End-visitor front-end output is not modified in
ways that change semantics; tweaks that touch front-end markup (for example
media or embed handling) preserve the original document structure.

## What we implement

- Settings fields are rendered through the WordPress Settings API with proper
  `label_for` associations, so every toggle has a real programmatic label.
- The settings screen uses a tabbed interface with `role="tablist"`,
  `role="tab"`, `aria-selected` and `aria-label` attributes; the active panel
  is exposed via `role="tabpanel"`.
- Decorative inline SVG icons are marked `aria-hidden="true"` and never carry
  focus.
- All admin strings are translatable through the standard text domain, so the
  interface can be fully localized.
- The plugin inherits the WordPress admin's own accessibility baseline: core
  focus styles, keyboard navigation and screen-reader announcements.

## Known limitations

- The custom tab widget implements arrow-key navigation within the tab list;
  screen-reader support depends on the browser/AT combination. If you hit a
  case where a toggle or tab is not announced correctly, please report it.

## Feedback

Accessibility defects are treated as bugs. Report them through the WordPress.org
support forum for this plugin or at [support@mudrava.com](mailto:support@mudrava.com)
with the screen, browser and assistive technology you used.
