# JavaScript libraries

Quick loads two scripts from a CDN and has no JavaScript files of its own.
There is no build step, no npm, no import map and no `import`. PHP names no
`.js` file. Both libraries load only on the entry editor page.

## jQuery

- **Version**: 3.6.0 (header of the served file reads `jQuery JavaScript Library v3.6.0`)
- **Loaded at**: `templates/poster/index.tpl.php:13`, `src="https://code.jquery.com/jquery-3.6.0.js"`
- **How**: CDN (code.jquery.com), unminified file
- **Needs**: nothing
- **Latest**: 4.1.0 on npm. Newest 3.x is 3.8.0. Looked at https://registry.npmjs.org/jquery and https://code.jquery.com/jquery/ on 2026-12-03.
- **Depended on by**: jQuery UI below, and the inline `$(function () {...})` that attaches the datepicker (`templates/poster/index.tpl.php:15`).

## jQuery UI

- **Version**: 1.13.2 (header of the served file reads `jQuery UI - v1.13.2 - 2022-07-14`)
- **Loaded at**: `templates/poster/index.tpl.php:14`, `src="https://code.jquery.com/ui/1.13.2/jquery-ui.js"`
  and its stylesheet at `templates/poster/index.tpl.php:12`, `href="https://code.jquery.com/ui/1.13.2/themes/base/jquery-ui.css"`
- **How**: CDN (code.jquery.com), the full unminified bundle
- **Needs**: jQuery. 1.13.2 works with jQuery 1.8 and later. 1.14.x declares jQuery `>=1.12.0 <5.0.0`.
- **Latest**: 1.14.2 on npm; newest 1.13.x is 1.13.3. Looked at https://registry.npmjs.org/jquery-ui on 2026-12-03.
- **Used for**: only the `datepicker` widget, on `#dp`.

## The site's own scripts

All inline in `templates/poster/index.tpl.php`; no `.js` files in the repo.

- line 15: attaches the jQuery UI datepicker to `#dp`
- line 22: editor helpers, wrapping selected paragraphs in a class, and a `fetch()` call (plain JS)
- line 93: the camera button; opens badmin's upload popup and inserts the returned images at the cursor (mg #706)
- line 330: saves the entry draft to `localStorage` (`quick-draft`)
- line 386: for a new entry, fills in the browser's local date, time and UTC offset

`templates/login/index.tpl.php` and the other templates have no scripts.

## Notes for later steps

- The two libraries are only needed for the datepicker. That is the one jQuery use, so a native `<input type="date">` or a small replacement would let both go; this is a decision for a later step.
- jQuery 3.6.0 to 3.8.0 and jQuery UI 1.13.2 to 1.13.3 stay within the same major lines. jQuery UI must move with or after jQuery.
- Both script tags carry `integrity="sha384-..."` and `crossorigin="anonymous"` (js_pinned). The jQuery UI stylesheet has no hash; the step covers scripts only.
- code.jquery.com keeps old releases at the same paths, so nothing here needs a different CDN path.
