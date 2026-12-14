# Labmates

A WordPress plugin for a research group's People page: who is in the lab now, who has left and where they went, kept as records you edit on the page itself.

![The People page of an invented lab, drawn by Labmates in Twenty Twenty-Five: a principal investigator, postdocs and graduate students as cards with photos](docs/people-page.png)

*An invented lab, with drawn stand-ins for photos.  The plugin brings no fonts or colours of its own; this is Twenty Twenty-Five's.*

## What it does

- **A person is a record, not a card.**  Name, role, section, a sentence or two, pronouns, links, the years they joined and left.  Change it once and every page showing them changes.
- **You edit on the page.**  Open the People page in the block editor and add, edit, drag and move people where they appear.
- **Alumni are a state, not a pile.**  Moving someone to alumni keeps what they were and asks where they went.
- **Four layouts** (Feature, Cards, Compact, List), chosen per section, in your theme's own type and colours.
- **Nobody is shown without a record**: an editor records that the person agreed, and how, and a photo needs its own.  Removing someone reaches every page, every revision and every copy at once.
- **Photos lose where they were taken.**  A JPEG uploaded for a person has its EXIF, XMP and IPTC blocks cut out of every file WordPress keeps of it.
- **The page survives the plugin.**  Each page keeps a plain copy of its roster in its own content, so switching the plugin off leaves the page readable, and switching it back on picks up where it was.
- **Papers from teachPress**, if you use it: on a person's own page, and as a Papers block for a Publications page.
- **An import from Team Members.**

The full description, what it does not do, and what happens to people's data are in [readme.txt](readme.txt), the same text WordPress.org shows.

## Requirements

WordPress 7.0 or later, PHP 8.1 or later.  Tested on WordPress 7.2 and PHP 8.3 in Twenty Twenty-Five, Astra, Kadence and GeneratePress.

## Install

Once it is listed on WordPress.org, install it from **Plugins → Add New**.  Until then, or for a pinned version, upload the release zip under **Plugins → Add New → Upload Plugin**, activate it, and add the **People** block to a page.  The zip holds the built scripts; this repository holds the source, so building it yourself needs the steps under Development.

## Nothing leaves your site

No fonts, icons, avatars, telemetry or update checker of its own, and nothing sent anywhere.  On the public page it adds one stylesheet, only where its blocks are, and no script.  Every route it adds needs the right to edit people.  There is no shortcode and no settings page.

## How it was made

Written by AI agents, directed by one person, in stages against a written specification, [SPEC.md](SPEC.md).  Each stage was attacked by a separate AI security reviewer before the next began, and the reasons for each rule are beside it in the spec.  What has **not** happened yet is a person reading the code whole.  If you do, we would like to hear what you find.

## Security

Please report a vulnerability privately; see [SECURITY.md](SECURITY.md).

## Licence

GPL version 2 or later.  See [LICENSE](LICENSE).

## Development

New to the code?  [docs/glossary.md](docs/glossary.md) is every house word it uses, one line each, and the stored names that keep older ones.

### What you need

Docker, and Node 20.19 or later with npm.  PHP and Composer run in containers; nothing PHP is needed on your machine.

### Start

```sh
npm install
npm run build              # the block's editor script; the plugin needs it
npm run env start          # WordPress 7.2, PHP 8.3, on http://localhost:8888 (admin / password)
                           # with Astra 4.14.3, Kadence 1.6.0.2 and GeneratePress 3.6.1 installed
npm run composer install   # PHP test and lint tools, inside the container
```

`npm run env stop` stops it and keeps its data.  A second site on port 8889 belongs to the PHP tests, which reinstall its tables on every run; do not keep anything there.

**The environment listens on every network interface**: both sites and both databases, with wp-env's default passwords (admin / password; the databases' root password is `password`).  The pinned `@wordpress/env` (11.17.0) has no setting to publish them on 127.0.0.1 only: its ports are whole numbers, written into the generated Compose file as `port:80`.  Run it on a machine whose firewall keeps those ports to itself, and stop it when you are not using it.

### Checks

| Check | Command |
|---|---|
| PHP unit tests | `npm run test:php` |
| WordPress coding standards (PHPCS, WPCS, PHP compatibility) | `npm run lint:php` |
| JavaScript lint | `npm run lint:js` |
| JavaScript build | `npm run build` |
| Plugin Check, on the release zip | `npm run plugin-check` |
| Browser tests (plain copy, the copy unstyled, the four themes with axe-core, SPEC §10, §11; and the editing interface, design/editing.md) | `npm run test:e2e` |

An unescaped `echo` fails `npm run lint:php`: that is the `WordPress.Security.EscapeOutput` sniff, part of the WordPress standard.

The browser tests need Chromium once: `npx playwright install chromium`.  They run against the site on 8888 and replace its pages and people.  `unstyled-copy` seeds the invented lab and leaves screenshots of its copy, shown with the plugin filtered out, in `artifacts/stage-1c/`.  `themes` switches the site through Twenty Twenty-Five, Astra, Kadence and GeneratePress: in each, the stylesheet loads only where the block is, axe-core (WCAG 2.2 A and AA tags) finds nothing in our markup on every layout, and headings, lists, link names, contrast, focus, and 320 pixels and 200% zoom are measured.  What axe finds in a theme's own markup, and the measured contrasts, go to `artifacts/stage-1c/axe-<theme>.json`.

The themes are WordPress.org's free releases, pinned in `.wp-env.json` and installed by `npm run env start`; they run only inside the containers.

`npm run plugin-zip` makes `labmates.zip` from the files listed in `package.json`, plus the `package.json` and `README.md` npm always packs: the plugin, its built scripts, and the source and build configuration they are made from (`src/`, `webpack.config.js`), as WordPress.org asks.  Nothing else goes in the release.

### Looking at it

`npm run seed` fills the development site with the invented lab from `design/index.html`: its people, sections, alumni and drawn stand-in portraits, and a People page holding the block.  It replaces every person and every page whose address starts `people`.  Block options go after `--`: `npm run seed -- photoShape=circle cardSize=large`.  `npm run seed -- align=wide` sets the editor's wide alignment.

`npm run screenshots` takes the whole matrix into `artifacts/stage-1c/<theme>/`: in each of the four themes, the seeded page at 1300, 780 and 400 pixels; at 1300 with circle photos and large cards; and at 1300 aligned wide.  The design at the same widths goes to `artifacts/stage-1c/design/`.  `npm run screenshots -- astra` does one theme.  It re-seeds the site and leaves Twenty Twenty-Five active.  Neither is in the release.

### Layout

- `labmates.php` loads `includes/` and hooks it up; `uninstall.php` removes the plugin's own options and scheduled events and nobody (SPEC §10).  Each file lists its own options, gathered by `labmates_own_options()`.
- `includes/model.php` — the person, the section, their fields, who may manage them.
- `includes/class-labmates-people-controller.php`, `includes/class-labmates-sections-controller.php` — people and sections over REST, only for those who may edit or manage them.
- `includes/roster.php` — the roster block, its options checked, and who a roster shows.
- `includes/draw.php` — the one drawing of a roster, for the live page and the copy.
- `includes/copy.php` — the plain copy: writing it, keeping it out of revisions, and the redraw.
- `includes/read.php` — reading one copy back, and saying when it could not read all of it.
- `includes/from-copy.php` — reading a whole page's copies, and who in them is not in the records.
- `includes/elsewhere.php` — copies written somewhere else: kept while they name strangers, the first-run snapshot, and removal still winning.
- `includes/agreement.php` — the records that let a person and their photo be shown, read by the drawing; the one writer of the "carried" record.
- `includes/photo.php` — a person's photo: who owns it, its location stripped, deleted with them.
- `includes/image-metadata.php` — what WordPress copied out of a photo's embedded metadata, and its saved orientation.
- `includes/photo-access.php` — a person's picture kept out of WordPress's media routes for those who may not see it.
- `includes/unfinished.php` — a new person saved unfinished so their photo can be uploaded, and the sweep that deletes them if nobody finishes.
- `includes/editing.php` — what the editing interface needs from the server: the drawing in editing mode, the agreement, the photo's status.  The contract is [docs/editing-api.md](docs/editing-api.md).
- `includes/own-page.php` — a person's own page: who has one, its address, and what a visitor sees.
- `includes/people-screen.php` — the dashboard's People list: where each person stands, the search (everyone stored, the bin included), and each row's download and *Delete for good*.
- `includes/personal-data.php` — everything stored about a person (SPEC §9): the one record, the download's field, WordPress's exporter and eraser, the Tools screens' line, the suggested privacy-policy text.
- `includes/team-members.php` — the one file that names Team Members' things, read only; `includes/import.php` — the import (SPEC §8) and its route; `includes/commands.php` — `wp labmates import` and `wp labmates stay-behind`, loaded only under WP-CLI ([docs/commands.md](docs/commands.md)).
- `includes/teachpress.php` — the one file that reads teachPress, read only, and the authors route; `includes/papers.php` — a person's papers; `includes/papers-block.php` — the Papers block.

- `src/roster/` — the roster block's metadata and its editing interface, built to `build/roster/`.  `edit.js` fetches the server's editing drawing and lays the controls over it (`drawing.js`, `overlay.js`, `drag.js`, `moves.js`); the form and its fields are `person-form.js`, `photo-field.js`, `links-field.js`, `papers-field.js`; the dialogs are `alumni-dialog.js`, `remove-dialog.js`, `import-dialog.js`, `records-dialog.js`, `discard-dialog.js`; the block's sidebar is `settings.js` and `sections-panel.js`; "Convert to plain blocks" is `convert.js`; every request is in `api.js`.
- `src/papers/` — the Papers block; `fallback.js` is what it saves for when the plugin is gone.  `src/people-list/` is the People list's script; `src/person-screen/` is a person's own screen.
- `tests/phpunit/`, `tests/e2e/` — the tests.  `tests/e2e/editing.spec.js` has one test per editing flow, each checked on the public page; it resets the site with `tests/e2e/fixtures/lab.php` and leaves screenshots and axe results in `artifacts/stage-2d/`.  `tests/e2e/mu-plugins/` is mounted into the test site only; it takes the plugin away the ways a host would.

**The photo rule.**  A picture is ours to change or delete only if it was uploaded for that person (its owner, which the server alone writes on it, names the person; its parent is not the proof) and nothing else is found using it.  Anything else, a picture chosen from the library included, is left byte for byte as it is.

**Who is shown.**  The drawing decides: a person is on the page only if they are published and a record says they may be listed (agreed in the form, or "carried" by `labmates_record_already_listed()`), and a photo only if a record names it.  The REST refusals are the friendly message, not the rule.
