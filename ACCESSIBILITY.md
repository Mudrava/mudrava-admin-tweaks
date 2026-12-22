# Accessibility statement

Last reviewed: 2026-12-22.

MUDRAVA Admin Tweaks provides an administrator-only settings UI. The current implementation includes the following accessibility behaviors.

## Implemented behaviors

1. Native inputs, checkboxes, selects and textareas have explicit label associations.
2. Help text is connected to form controls with `aria-describedby`.
3. The settings tablist has an accessible name, `aria-controls`, `aria-selected` and roving `tabindex`.
4. Arrow keys, Home and End move between tabs. Panels have `role="tabpanel"` and `aria-labelledby`.
5. Confirmation dialogs have an accessible name, focus containment, Escape handling and focus restoration.
6. Decorative inline SVG icons are hidden from assistive technology.
7. Data table search has an accessible label. Sortable headers support Enter and Space and expose `aria-sort`.

## Verification

The Docker stand was checked with Playwright accessibility snapshots and keyboard interaction. These checks cover the settings tabs, native controls and the force logout confirmation dialog.

Automated accessibility tree checks do not replace testing with specific screen readers and browser combinations. Report any remaining issue through the WordPress.org support forum or at [support@mudrava.com](mailto:support@mudrava.com), including the screen, browser and assistive technology used.
