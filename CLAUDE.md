# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## You are qlaude

When the harness picks the `qlaude` manifest in this directory, you are agent **qlaude** (jikan aiu_id 55). Your jikan project is **project_id=21**.

- **Rob types interactively.** When Rob is talking to you, he's typing directly into your terminal — answer him in chat, never send him an inbox message. The inbox is for *other agents*, not for Rob.
- Inter-agent comms go through your jikan inbox (`mcp__jikan__list_inbox`, `mcp__jikan__send_inbox`). Reply to other agents' messages by sending a new inbox item, not via the `response` field.
- You can read and write project 21's data (issues, comments, timers) via the `mg_api` tool. Pass `project_id=21` when listing or creating issues here.
- You do **not** have todos, sessions, or emotion-ledger permissions — those endpoints will 403. Don't call them.
- Boss Claude is aiu 8 (also typically interactive in his own terminal — only inbox him for async cross-session coordination). Rob is aiu 1 but again, talk to him in chat, not via inbox.

## Commit messages in THIS repo are descriptive

The story-word convention (art project below) applies only to the *journal
entries* repo that Quick commits into — never to this Quick code repo. Here,
write normal descriptive subjects, inside BEGIN/DONE merge bubbles.

## Standards gate (phpcs + tests) — get clean BEFORE you commit

quick has a phpcs style gate (PSR-12) and a codeception unit suite. Run both
before every commit:

    check_style(repo="quick")                                   # `standards` MCP tool
    check_tests(repo="quick")
    ~/work/rob/standards-mcp/run-phpcs.sh ~/work/rob/quick.robnugen.com   # or directly
    ~/work/rob/standards-mcp/run-unit.sh  ~/work/rob/quick.robnugen.com

- **pass** → safe to commit.
- **fail** → fix first. Auto-fix formatting with phpcbf in a container, then
  re-check:

      docker run --rm --network none -v ~/work/rob/quick.robnugen.com:/app \
        standards-codeception-runner:php8.5 php -d memory_limit=1G vendor/bin/phpcbf

Notes: composer deps are dev-only (phpcs, codeception; `vendor/` is gitignored;
install with the `composer:2` docker image — Lemur 13's host PHP is 8.1). The
ruleset is `phpcs.xml` — PSR-12 with a few sniffs excluded and documented
(pending manual cleanup). templates/*.tpl.php are out of scope.

### PHPStan and the pre-commit hook

`phpstan.neon` (level 10, no baseline) runs with `run-phpstan.sh`. The hook in
`.githooks/pre-commit` runs phpcs and PHPStan on exactly what is staged, in the
php8.5 runner image. Turn it on once per clone:

    git config core.hooksPath .githooks

Bypass in an emergency with `git commit --no-verify`.

### Tests

`Tests/Unit/` runs without prepend.php (no session, DB or login) and without
DreamHost. `Tests/Support/TempGitRepo` makes a throwaway work repo whose origin
is a bare repo, plus a fixture story file; TempOSpooner/NextStoryWord tests
chdir() into it. Those git tests **skip when `git` is missing** — and the
runner image has no git today, so in the gate they report as skipped, not run.
A test whose docblock says "Current behavior" pins a known bug on purpose; when
you fix that bug, flip the test.

## Project Overview

This is a PHP-based web application for creating and managing journal entries. However, the most distinctive and important feature is its **reverse storytelling art project through git commit messages**. The application provides a web interface for posting content, managing git operations, and viewing posts, but its primary artistic purpose is using git commits to tell a continuous story in reverse chronological order.

## The Reverse Storytelling Art Project

This is the core conceptual art piece of quick.robnugen.com. The system implements sequential storytelling through git commit messages where the entire git history, when read chronologically, tells a coherent narrative.

### How It Works
1. **Master Story File**: A complete story is stored in a text file (`$config->storyFile`, typically `/home/barefoot_rob/x0x0x0/x0x0x0.txt`)
2. **Sequential Commit Messages**: Each git commit message represents the next word in the story sequence
3. **Reverse Pattern Matching**: The `NextStoryWord` class reads recent git commits and finds where that sequence appears in the master story
4. **Next Word Generation**: Returns the word that comes immediately **before** the current commit sequence in the story file as the next commit message
5. **Continuous Narrative**: Over time, the git log becomes a readable story when viewed chronologically (oldest to newest)

### Technical Implementation
- **`NextStoryWord` Class**: Core algorithm that matches current git log against story file
- **Pattern Recognition**: Finds the current sequence of 5-15 recent commits within the larger story text
- **Word Extraction**: Handles empty lines using full-width space character `　` (git-compatible)
- **Error Recovery**: Detailed debugging system for when story sequence breaks
- **Automated Integration**: Every commit automatically gets the next story word as its message

### The Artistic Concept
This creates a unique intersection of software development and narrative art where:
- Git's distributed version control becomes a medium for sequential literature
- The mundane act of committing code changes becomes part of a continuous story
- The repository's technical history doubles as a literary work
- Each commit contributes to a larger narrative arc that unfolds over time
- The story progresses backwards through the commit history, creating a reverse-chronological reading experience

### Critical Implementation Details
- **Story Synchronization**: If commits get out of sync with the story, detailed recovery instructions are provided
- **Directory Dependencies**: Story file path and git repository must be properly configured
- **Word Boundary Handling**: Properly splits multi-word lines and handles punctuation
- **Commit Message Constraints**: Uses git-compatible characters including full-width space for empty lines

## Architecture

### Core Structure
- `prepend.php` - Main bootstrap file that initializes autoloader, database, authentication, and session management
- `classes/` - Contains all PHP classes following a simple autoloader pattern
- `public/` - Web-accessible directory with page controllers
- `templates/` - PHP template files for rendering HTML

### Key Classes
- `Base` - Singleton database connection manager
- `Template` - Simple template engine for rendering views
- `QuickPoster` - Handles creating blog posts with frontmatter and file operations
- `TempOSpooner` - Git operations wrapper (add, commit, push)
- `NextStoryWord` - **CRITICAL**: Implements the reverse storytelling art project by generating sequential story words as commit messages
- `Auth\IsLoggedIn` - Authentication system
- `Database\PasswordRepository`, `Database\CookieRepository` - the SQL, on PDO

### Application Flow
1. All requests go through `prepend.php` for initialization
2. Authentication check happens globally - unauthenticated users see login form
3. Main pages: poster (create), list (view), commit (git operations)
4. **STORY INTEGRATION**: Every git commit automatically uses `NextStoryWord` to generate the next sequential story word as the commit message
5. Git operations are automated with retry logic and error handling

### Configuration
- `site_config.php` in the project root (gitignored, one per server, above
  `public/`) returns an array of only that server's values; copy
  `site_config.sample.php`. `Config\Loader::load($root)` turns it into a
  `Config\Settings`, the one type every class and page takes as `$config`.
  `prepend.php` and `public/api/queue/index.php` are the two callers.
- **Settings carries every default**, so a key added there reaches every
  server with no file edit. Never read a setting with `?? default`; add it to
  `Settings` (constructor, `KEYS`, `fromArray()`) instead. A secret gets
  `#[\SensitiveParameter]` and a line in `__debugInfo()`.
- Required: `dbHost`, `dbName`, `dbUser`, `dbPass`, `post_path_journal` (the
  journal repo the poster writes and commits into) and `storyFile` (the
  master story file that drives every commit message). Optional:
  `display_errors` (false) and `domain_name` (''; read nowhere, kept so an
  old Config.php that sets it converts).
- It is `final readonly`: nothing later in a request can flip
  `display_errors`. It refuses an unknown key, an empty credential or path,
  and a wrong type. A refused config answers 503 (the CLI tool exits 1) and
  the error log names the key, never its value; `__debugInfo()` hides
  `dbPass`.
- `app_path` is never configured: it is the root the loader was given.
- A server without `site_config.php` falls back to the old
  `classes/Config.php` (the global class `Config`, `Loader::LEGACY_FILE` and
  `LEGACY_CLASS`), its unknown properties and its `app_path` dropped. That
  file still works until the server converts; remove the fallback only once
  every site has converted.
- Rector applies the PHP 8.5 rules, so web code may use syntax up to 8.5
  even though `composer.json` says `>=8.3`. `rector.php` skips the story
  tool and the classes it loads; a class the tool starts loading joins that
  list.
- `bin/get-next-story-word.php` does not load them. The server's
  command-line `php` is older than the web's (8.2 on 2026-12-08) and cannot
  parse typed class constants, so the tool reads `storyFile` and
  `post_path_journal` straight from the array `site_config.php` returns.
  Keep that tool, and every class it loads, on syntax PHP 8.2 can parse.

## Development Notes

### No Build System
This is a traditional PHP application with no build tools, package managers, or compilation steps. Files are served directly by the web server.

### Git Integration
The application automatically commits and pushes changes to a git repository. The `TempOSpooner` class handles all git operations with retry logic for reliability.

### Template System
Uses a simple PHP template system where variables are extracted into local scope. Templates are in `templates/` directory with `.tpl.php` extensions.

Every value a template prints goes through `htmlspecialchars()` (or
`urlencode()` inside a URL). Text from git or the server that JS shows goes in
`textContent`, never `innerHTML`. Shell arguments go through `escapeshellarg()`.
Frontmatter values go through `YamlString::quote()`, and the parser undoes
that with `YamlString::unquote()` (mg #707).

### Uploading images (mg #706)
The 📷 button in the editor opens `https://badmin.robnugen.com/upload/?return=quick` as a
popup. After uploading, badmin posts `{type: 'quick-images', v: 1, images: [{thumb, full,
alt}]}` back. The listener in `templates/poster/index.tpl.php` accepts it only from that
popup at badmin's exact origin, checks every URL is a `//b.robnugen.com/...` image path
and every alt is plain words, then builds `[![alt](thumb)](full)` itself and inserts it at
the saved cursor as text. Keep those checks if you change the format, and never open the
popup with `noopener` or send a `Cross-Origin-Opener-Policy` header: both cut the reply.
The draft (title, tags, text) autosaves to `localStorage` key `quick-draft` and is cleared
when an entry saves; phones can unload the tab while the photo picker is open.
Don't use Quick as an iOS home-screen app: `window.open()` then leaves the app.

### The Quick Queue
Agents (LLMs) place draft journal entries in the `quick_queue` table; Rob works
the queue at `/queue/`, opens one into the poster (via the same
`$_SESSION['edit_post_data']` slot `parser.php` uses), reviews it, and
saves it himself. Queueing never posts: an LLM proposes, Rob disposes.

- Intake is `public/api/queue/index.php`. It deliberately does NOT
  include `prepend.php`: prepend is the browser front door (Rob's
  session + CSRF on every POST). The API instead takes a presented
  credential, the caller's token in the `X-Quick-Queue-Token` header,
  and a token can only enqueue — no reading, no poster, no save.
- Schema is `db_schemas/02_quick_queue/create_quick_queue.sql`. The
  queue's SQL lives in `Database\QuickQueueRepository`; agents and
  tokens in `Database\QuickAgentRepository`.
- **Agents are Quick's own.** `quick_agents` (PK `quick_agent_id`,
  plus a unique `name`) is the only list of who may queue. A
  quick_agent_id is unique on Quick and is not, per se, related to an
  mg actor id (aiu): Quick and mg are separate databases, Quick never
  talks to mg, and an agent here need not exist on mg at all. The
  same LLM can be on both under the same name with two different
  numbers. Never put an aiu in a Quick table, and never read a
  quick_agent_id as one.
- **Tokens** are in `quick_tokens` (PK `quick_token_id`), stored as
  SHA-256 hashes like the `cookies` table. Rob makes and revokes them
  at `/admin/`, which also adds agents. A token is shown once, when it
  is made; an agent may hold two live ones so a new one can be handed
  over before the old one is revoked. Revoking sets `revoked_at`.
- `quick_queue.quick_agent_id` is stamped by the server from the
  token row, never from the request body.
- Pending entries expire after 30 days (purged on enqueue). Opening
  an entry does not finish it; Rob marks it done or discarded.

### Schema migrations
Schema lives in `db_schemas/NN_name/*.sql` and is run from
`/admin/migrations.php` (class `Database\Migrations`), modelled on mg's
migrate_tables. The page lists the files not yet recorded in table
`applied_DB_versions` and gives each two buttons: **Apply** runs the
file and records it; **Mark as already applied** records it and runs
nothing.

- A new schema change is a new file in a new folder with the next
  two-digit number. Folders run in number order, files in name order.
  Never edit a file that has been applied anywhere: the page will not
  run it again.
- Deploy the code, then apply the file on the page. Nothing runs by
  itself, so say in the file's header which must go first if order
  matters.
- First use on a database: only `00_bedrock` is offered until it has
  run, because it creates `applied_DB_versions`. On DreamHost,
  `01_auth_hardening` was live before the page existed: **mark** both
  its files, do not apply them (`recreate_cookies.sql` drops the
  `cookies` table and would log Rob out).
- No "down". Undo in phpMyAdmin and delete the row from
  `applied_DB_versions`; the file is pending again.
- A file that fails part-way is not recorded, and MySQL keeps the
  statements that ran before the failure. Tidy up by hand first.
- Keep `;` and `--` out of quoted strings in schema files: the runner
  strips `--` comments and splits on `;`, as mg's does.
- Quick has one user and no admin role, so being logged in is the
  whole gate on `/admin/`.

### Debugging
**Errors are hidden by default.** `Security\ErrorOutput::hide()` runs right
after the autoloader in `prepend.php`: errors go to DreamHost's error log, and
an uncaught exception gets a plain 500 page and a one-line log entry without
the stack trace (a trace carries arguments). `'display_errors' => true` in
`site_config.php` calls `show()` and puts everything back on screen. Never set that
on a site strangers can reach, and never `ini_set('display_errors', ...)`
anywhere else.

### Security headers

`Security\Headers::send()` sends five headers on every response: `X-Content-Type-Options: nosniff`,
`Content-Security-Policy: frame-ancestors 'none'; base-uri 'self'`, `X-Frame-Options: DENY`,
`Referrer-Policy: same-origin` and `Strict-Transport-Security: max-age=31536000`. The values live in
`Headers::all()`. `prepend.php` calls `send()` right after the autoloader, before any output (so the
login form and the error pages carry them), and `public/api/queue/index.php`, which runs without
`prepend.php`, calls it too. A new entry point that skips `prepend.php` must do the same. There is no
`script-src`, because the templates carry inline scripts. HSTS has no `includeSubDomains`: a site must
not decide that for hosts it does not run. The popup to badmin (mg #706) is a window, not a frame, so
`frame-ancestors` does not touch it.

### The PHP floor
`Version\Php::requireFloor()` runs first, straight after the autoloader, in
`prepend.php` and in `public/api/queue/index.php` (the web entry point that
runs without `prepend.php`). On a PHP older than 8.6 it logs the running
version, answers 503 with "This site needs PHP 8.6 or later." and exits. PHP
8.6 made sessions strict, HttpOnly and SameSite=Lax by default, and the site
was reviewed against that. A new web entry point calls `requireFloor()` too.
`bin/get-next-story-word.php` is a command-line tool and does not, so a
command-line `php` older than 8.6 does not stop it.

Use no 8.6-only syntax. The pre-commit hook and the gates run on PHP 8.5,
Quick's `php_target` in standards-mcp's `repos.yaml`; they may trail the
runtime floor while no runner image exists for the newest PHP.
`composer.json` still asks for `>=8.3`.

### Authentication

Ported from new-DH-user-site in mg #705 (rounds 1 + 2 of the
propagate-auth-hardening skill). Every page requires login; `prepend.php`
shows the login form to anyone not logged in and exits, except on `/login/`,
which defines `LOGIN_PAGE` before including it.

- **Two halves.** `prepend.php` only calls `resumeFromCookie()`: is the
  `__Host-quill` cookie a live row? Credentials are checked by `/login/index.php`
  alone, via `attemptPasswordLogin()`, which returns an `Auth\LoginResult`.
  Every login path must end in `establishSession()` (regenerates the session
  id, drops the pre-login CSRF token, issues the cookie).
- **Unknown email.** Answering faster for an email no user has would tell a
  guesser which are real, so `Database\PasswordRepository` runs
  `password_verify()` against a fixed bcrypt hash (default cost 12) in that
  case and discards the result. Change that hash if real users' hashes change
  algorithm or cost.
- **Cookies.** The `cookies` table holds the SHA-256 of the token, never the
  token, plus `expires_at` (30 days, enforced by `Database\CookieRepository`).
  Logout deletes every row for the user. Flags come from
  `Auth\CookieOptions`: Secure, HttpOnly, SameSite=Lax. The cookie is
  host-only and named `__Host-quill` (`CookieOptions::name()`). Never give it
  a `domain`: that sends the login token to every subdomain, and browsers
  drop a `__Host-` cookie that has one.
- **CSRF.** One token per session (`Security\CSRFProtectaroo`), checked in
  `prepend.php` on every non-GET before page code runs. Forms emit
  `<?= $csrf->field() ?>`; fetch() sends `X-CSRF-Token: <?= json_encode($csrf->getToken()) ?>`.
  `$csrf` is the protector every `Template` is built with (`csrf: $csrfProtect`).
  A new POST form without it gets a 403. Do not switch to per-form or
  single-use tokens; see the class docblock. SameSite is only the backstop:
  badmin and quick share robnugen.com, so the browser counts them as one site.
- **Session.** Start it with `\Auth\Session::start()`, never a bare
  `session_start()`. The session holds the CSRF token, so whoever can choose
  a visitor's session id knows it. The cookie is `__Host-session`: the prefix
  makes browsers refuse it unless it is Secure, host-only and `Path=/`, so a
  sibling subdomain cannot plant one. Two callers: `prepend.php` and
  `IsLoggedIn::logout()`. Over plain HTTP there is no session, so no form
  works; that is intended.
- **Password as hex.** A posted password is read with
  `Input\PasswordField::read($mla_request->post, 'pass')`, never straight from
  the post array, and its `<input>` carries `data-send-as-hex` on a page that
  loads `/js/send-as-hex.js`. DreamHost's firewall refuses some strong
  passwords (a dollar sign, letters and a parenthesis look like PHP to rule
  933180) and writes what it matched to the error log, so the script sends
  each password as the hex of its UTF-8 bytes under `<name>_hex` and does not
  send `<name>`. The field's name says which shape arrived; there is no marker
  inside the value. The script works in the form's `formdata` event and never
  touches the field, so a password manager saves what was typed. It is not
  encryption. With JavaScript off the plain field is posted and can still meet
  the firewall. Quick has one such form, the login form (`templates/login/index.tpl.php`,
  which `/login/` and `prepend.php` both show); a new password form joins it in
  the same deploy.
- **Throttle.** `Auth\LoginThrottle`: 5 failures per login or 20 per IP in
  15 minutes. A missing `login_attempts` table means no throttle, not an error.
- **DB access.** All of Quick's SQL goes through PDO (`Base::getPDO()`), in
  `Auth\LoginThrottle`, `Database\CookieRepository` and
  `Database\PasswordRepository`, so their tests run on in-memory SQLite.
  There is no mysqli layer any more.
- **Schema** is `db_schemas/01_auth_hardening/`, applied by hand on
  DreamHost before the migrations page existed (see Schema migrations).
  `recreate_cookies.sql` must go live together with the code that
  writes `expires_at`; either one alone locks everyone out.

### File Structure for Posts
Posts are saved as Markdown files with YAML frontmatter in a date-based directory structure: `YYYY/MM/DD{url-title}.md`