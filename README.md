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

- `labmates.php` loads `includes/` and hooks it up.
- `includes/model.php` — the person, the section, their fields, who may manage them.
- `includes/class-labmates-people-controller.php` — people over REST, for those who may edit them only.
- `includes/class-labmates-sections-controller.php` — sections over REST, for those who may manage people only.
- `includes/roster.php` — the block, its options checked, and who a roster shows.
- `includes/draw.php` — the one drawing of a roster, for the live page and the copy.
- `includes/copy.php` — the plain copy: writing it, keeping it out of revisions.
- `includes/read.php` — reading a copy back, and saying when it could not read all of it.
- `includes/photo.php` — a person's photo: its location stripped when chosen, deleted with them.
- `includes/agreement.php` — the records that let a person and their photo be shown, read by the drawing; the one writer of the "already listed" record.
- `includes/import.php` — the one file that names Team Members' things, read only; `includes/bring-in.php` — the import (SPEC §8) and its route; `includes/commands.php` — `wp labmates import` and `wp labmates stay-behind`, loaded only under WP-CLI ([docs/commands.md](docs/commands.md)).
- `includes/editing.php` — what the editing interface needs from the server: the drawing in editing mode, the agreement, the photo's truth, claiming an upload.  The contract is [docs/editing-api.md](docs/editing-api.md).
- `includes/people-screen.php` — the dashboard's People list: where each person stands, the search (everyone still held, the bin included), and each row's download and *Delete for good*.
- `includes/held.php` — what is held about a person (SPEC §9): the one record, the download's field, WordPress's exporter and eraser, the Tools screens' line, the suggested privacy-policy text.
- `includes/teachpress.php` — the one file that reads teachPress, read only, through its own lookup functions; `includes/papers.php` — the Papers block and a person's papers.
- `uninstall.php` — deleting the plugin removes its own options and scheduled events and nobody (SPEC §10); each file lists its own options, gathered by `labmates_own_options()`.

- `src/roster/` — the block's metadata and its editing interface, built to `build/roster/`.  `edit.js` fetches the server's editing drawing and lays the controls over it (`drawing.js`, `overlay.js`, `drag.js`, `moves.js`); the form and dialogs are `person-form.js`, `alumni-dialog.js`, `remove-dialog.js`; every request is in `api.js`.  `src/people-list/` is the People list's script; `src/person-screen/` is a person's own screen.
- `tests/e2e/editing.spec.js` — one test per editing flow, each checked on the public page; it resets the site with `tests/e2e/fixtures/lab.php` and leaves screenshots and axe results in `artifacts/stage-2d/`.  `shown.spec.js` is who is shown and whose a photo is (stage 2d).
- `tests/phpunit/`, `tests/e2e/` — the tests.  `tests/e2e/mu-plugins/` is mounted into the test site only; it takes the plugin away the ways a host would.

**The photo rule.**  A picture is ours to change or delete only if it was uploaded for that person (a mark the server alone writes on it names the person; its parent is not the proof) and nothing else is found using it.  Anything else, a picture chosen from the library included, is left byte for byte as it is.

**Who is shown.**  The drawing decides: a person is on the page only if they are published and a record says they may be listed (agreed in the form, or "carried" by `labmates_record_already_listed()`), and a photo only if a record names it.  The REST refusals are the friendly message, not the rule.
