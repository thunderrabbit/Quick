# JavaScript libraries

Quick loads three scripts from a CDN and has no JavaScript files of its own.
There is no build step, no npm, no import map and no `import`. PHP names no
`.js` file. Both libraries load only on the entry editor page.

## jQuery

- **Version**: 4.1.0 (header of the served file reads `jQuery JavaScript Library v4.1.0`)
- **Loaded at**: `templates/poster/index.tpl.php:13`, `src="https://code.jquery.com/jquery-4.1.0.js"`
- **How**: CDN (code.jquery.com), unminified file
- **Needs**: nothing
- **Latest**: 4.1.0 on npm. Looked at https://registry.npmjs.org/jquery and https://code.jquery.com/jquery/ on 2026-12-03.
- **Depended on by**: jQuery UI below, and the inline `$(function () {...})` that attaches the datepicker (`templates/poster/index.tpl.php:16`).

## jQuery Migrate

- **Version**: 4.0.2 (header of the served file reads `jQuery Migrate - v4.0.2`)
- **Loaded at**: `templates/poster/index.tpl.php:14`, `src="https://code.jquery.com/jquery-migrate-4.0.2.js"`
- **How**: CDN (code.jquery.com), unminified; loaded right after jQuery and before jQuery UI
- **Needs**: jQuery 4.x
- **Why**: kept loaded in production for the jQuery 4 move, so a call 4.0 removed still works and logs a warning in the console instead of failing. Take it out once production has soaked with no warnings.
- **Latest**: 4.0.2 on code.jquery.com, looked at on 2026-12-03.

## jQuery UI

- **Version**: 1.14.2 (header of the served file reads `jQuery UI - v1.14.2 - 2026-01-28`)
- **Loaded at**: `templates/poster/index.tpl.php:15`, `src="https://code.jquery.com/ui/1.14.2/jquery-ui.js"`
  and its stylesheet at `templates/poster/index.tpl.php:12`, `href="https://code.jquery.com/ui/1.14.2/themes/base/jquery-ui.css"`
- **How**: CDN (code.jquery.com), the full unminified bundle
- **Needs**: jQuery. 1.14.2 declares jQuery `>=1.12.0 <5.0.0`, so it runs on jQuery 3 and 4. It moved first so the jQuery 4 move can follow.
- **Latest**: 1.14.2 on npm. Looked at https://registry.npmjs.org/jquery-ui on 2026-12-03.
- **Used for**: only the `datepicker` widget, on `#dp`.

## The site's own scripts

All inline in `templates/poster/index.tpl.php`; no `.js` files in the repo.

- line 16: attaches the jQuery UI datepicker to `#dp`
- line 23: editor helpers, wrapping selected paragraphs in a class, and a `fetch()` call (plain JS)
- line 94: the camera button; opens badmin's upload popup and inserts the returned images at the cursor (mg #706)
- line 331: saves the entry draft to `localStorage` (`quick-draft`)
- line 387: for a new entry, fills in the browser's local date, time and UTC offset

`templates/login/index.tpl.php` and the other templates have no scripts.

## Notes for later steps

- The two libraries are only needed for the datepicker. That is the one jQuery use, so a native `<input type="date">` or a small replacement would let both go; this is a decision for a later step.
- jQuery UI is on 1.14.2, which runs on jQuery 3 and 4, so it went before the jQuery 4 move.
- Both script tags carry `integrity="sha384-..."` and `crossorigin="anonymous"` (js_pinned). The jQuery UI stylesheet has no hash; the step covers scripts only.
- code.jquery.com keeps old releases at the same paths, so nothing here needs a different CDN path.
