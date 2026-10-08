# Accessibility statement

Last reviewed: 2026-10-08.

MUDRAVA Admin Tweaks is an administrator-only plugin: its UI lives entirely in
the WordPress dashboard and is reachable only by users with the
`manage_options` capability. End-visitor front-end output is not modified in
ways that change semantics; tweaks that touch front-end markup (for example
media or embed handling) preserve the original document structure.

## What we implement

- Every toggle, checkbox and text field is a native control wrapped in a real
  `<label for>` / `<input id>` pair, so each has a programmatic label and a
  larger click target.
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

- Tabs are plain links: keyboard users move between them with Tab rather than
  arrow keys. If you rely on arrow-key tab navigation and this blocks you,
  please report it and we will add the pattern.

## Feedback

Accessibility defects are treated as bugs. Report them through the WordPress.org
support forum for this plugin or at [support@mudrava.com](mailto:support@mudrava.com)
with the screen, browser and assistive technology you used.
