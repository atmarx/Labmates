=== Labmates ===
Contributors: atmarx
Tags: people, team, lab, research group, alumni
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.2.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A research group's People page: who is in the lab now, who has left and where they went, kept as records you edit on the page itself.

== Description ==

Labmates is for the People page of a research group: a lab, a centre, a small department.  It keeps each person as a record and draws the page from those records with one block.

What it does differently, as facts:

* **A person is a record, not a card.**  Name, role, section, a sentence or two, pronouns, links, an email address, the years they joined and left.  Change one and every page showing them changes.
* **You edit on the page.**  Open the People page in the block editor and add, edit, drag and move people where they appear.  Nothing is edited in two places.
* **Alumni are a state, not a section.**  Moving someone to alumni keeps what they were and asks where they went.  Former members are listed after everyone current, newest first, without photos by default.
* **Four layouts** (Feature, Cards, Compact, List), chosen per section, that take the theme's fonts and colours.  The plugin ships no fonts and no colours of its own.  Tested in Twenty Twenty-Five, Astra, Kadence and GeneratePress.
* **The page carries a plain copy of the roster in its own content.**  Switch the plugin off, or have it blocked or removed, and the page still shows the roster as it last looked.  Switch it back on and the live roster returns; nobody types anything again.
* **A page of their own**, per person, for a longer biography and their papers.  Off unless switched on, and only for someone who agreed to be listed.
* **Papers from teachPress**, if teachPress is installed: you pick which of its author spellings are this person, and their papers appear on their own page.  Without teachPress this is simply not offered.
* **A Papers block**, while teachPress is active, for a Publications page: every paper teachPress holds, or one person's, by year or not, all or the latest few, drawn in your theme's type.  Set to the whole group, it saves teachPress's own shortcode in the page, so without Labmates the page shows teachPress's list instead; set to one person, it saves nothing.
* **An import from Team Members**, offered from the empty roster and as a command.  It changes nothing in Team Members' own data.
* **People are not users.**  Nobody listed needs a login, and the plugin never ties a person to one.

Who may manage people: anyone who may edit other people's pages, which is Editors and Administrators.  Nothing is written to the site's roles.

== People are not content like the rest ==

A person named and pictured on a public page is a different thing from a paragraph about a project.  So:

* **Nobody is shown by the plugin without a record.**  Before someone appears, an editor ticks "They agreed to be listed here" and says how: in person, by email or in writing.  The date and the editor are recorded with it.  Adding a photo asks again, for the photo.  A published person with no record is not shown by the plugin, and the editor sees them marked "Waiting for their agreement".  One exception, on purpose: a page that already carried a roster from another site when the plugin arrived is shown as it was until an editor acts, and is listed under People until then.
* **The import's "already listed" record.**  Someone the old Team Members page was plainly showing arrives shown, on a second kind of record: they were already listed here before this plugin.  It is not a record that they agreed, it says where it came from, and the editor is told "Nobody has recorded that they agreed to be listed" until someone ticks the box.  Everyone the import cannot be sure of arrives hidden.
* **Removing and deleting are different.**  *Remove* takes someone off every page at once and can be undone for 30 days.  *Delete for good* is immediate and cannot be undone; it takes the photo uploaded for them, unless it is used somewhere else on the site or you choose to keep it, and the form says which.  Someone who asked to be taken off gets the second.  Either way they are gone from every copy this site wrote and from every page revision in the same action.  A page that came from another site may name them under another spelling; the plugin says so when you remove someone, and lists those pages under People.  Deleting someone brought in from Team Members does not reach Team Members, and the plugin says so and names the page.
* **The request line.**  The page carries a line, "To be removed from this page, ask here", linked to a page you pick (your contact page, usually).  People listed have no login, so this is their way in.
* **Finding what is held about someone.**  Under People, search by name: it finds everyone held, the hidden, the waiting and those in the bin included, and lists two people of the same name as two.  Each has "Download what is held about them", a plain text file of every field (shown or not), every picture, where they appear and the agreement record, which names the editor who recorded it by display name only.  Send it only to the person it is about, at an address you already know is theirs.  WordPress's own Tools, Export and Erase Personal Data, also work for anyone with an email address stored.  They match on the address an editor typed, so check it is the person's own before sending or erasing.  An address shared by two people hands over and deletes neither.
* **Suggested privacy-policy text** is added to WordPress's privacy-policy guide.

== Photographs ==

A phone writes where a photo was taken into the file, and the original file is public.

* When a picture is uploaded for a person, every file it has (the original, each size, and the backups an edit keeps) has its EXIF, XMP and IPTC blocks cut out.  The form says so before the upload, in these words: "Notes stored inside the file are removed, including where it was taken and any photographer's credit."  The credit and copyright line stay in the media library's own record of the picture; the caption, title, keywords and alt text WordPress copied from the file are emptied.
* A picture taken sideways is still shown upright.
* **JPEG only.**  A PNG, WebP or AVIF is left as it is, and the form says it could not be checked.  It does not stop anyone being listed.
* **Those three blocks only.**  Anything else a phone attaches (a short video in a "live" photo, content-credentials data) is not removed.
* **Tested with the GD image library.  With Imagick it is unproven.**  The cut itself needs no image library and does not re-compress the picture.
* **A picture already in the media library is never touched.**  Choosing an existing picture as someone's photo changes nothing in its file: it may be on another page, and it may carry a photographer's credit.  The form says it was not checked.
* A picture edited later in WordPress's own image editor is checked again.  One changed some other way (over FTP, by another plugin) is not seen.

== What it does not do ==

* No search or filter on the public page.
* No sign-in for members; people are never users.
* It does not feed a campus directory or student listings.
* No research areas or tags.
* No icons for links: links are labelled in words.
* No structured data for search engines.
* No publications of its own; papers come from teachPress.
* It does not show what changed when someone edited a page's plain copy by hand while the plugin was away; the next redraw puts back what the records say.
* No shortcode and no settings page.

== Privacy and other sites ==

* Nothing is loaded from another site and nothing is sent to one: no fonts, icons, avatars, telemetry or update checker of its own.
* On the public page the plugin adds one stylesheet, only on pages that hold one of its blocks (and on a person's own page); the Papers block adds a few lines of its own beside it, and **no script**.  The scripts a visitor's browser gets there are WordPress's own and those of your theme and other plugins, the same as on any other page.  An email address shown on the page is encoded by a few lines of the plugin's PHP, not by a script.
* The plain copy of another site's roster, brought in with that site's pages, is shown as the page's own content; a picture in it at the other site's address is fetched from there by a visitor's browser, as any picture typed into a page is.
* The plugin's two routes of its own (teachPress's authors, and the import) and every read of a person over WordPress's REST interface need the right to edit people.

== Removing it ==

* **Switching it off deletes nothing.**  If a redraw of the pages is owed when you switch it off (someone was just removed), it is done first, so nobody removed is left in a page's copy.  Its scheduled tasks and the addresses of people's own pages are cleared.  Pages show the plain copy.  Switching it on again picks up where it was.
* **Deleting the plugin deletes nobody.**  It removes only its own working data: its settings and notes, the record of a pending redraw, the import's memory of who was brought in from Team Members and the key that memory is kept with, and its scheduled tasks.  Every person, section, photograph and agreement record stays in the database, and every page keeps its plain copy, so the page still reads and a lab that installs the plugin again finds everyone as they were.
* **To delete the people too**, delete each one for good under People before deleting the plugin.
* **One consequence.**  With the import's memory gone, installing the plugin again and running the import again treats Team Members as never brought in: anyone you deleted for good here who is still in the old team would be brought in again.  Remove them from Team Members first.

== For developers ==

Filters:

* `labmates_manage_capability`: the capability needed to manage people and sections.  Default `edit_others_pages`.
* `labmates_page_base`: the first word of the address of a person's own page.  Default "people", translated.
* `labmates_takes_copy`: whether a kind of post holds the plain copy.  By default, content the block editor edits.
* `labmates_delete_photo_with_person`: whether a person's photo is deleted with them, asked only of a photo uploaded for them that nothing else uses.
* `labmates_page_papers`: the papers on a person's own page.

Actions: `labmates_copies_redrawn`, after the plain copies are redrawn.

Two WP-CLI commands, `wp labmates import` and `wp labmates stay-behind`, are described in `docs/commands.md` in the source.  The REST fields the editor uses are in `docs/editing-api.md`.

The built scripts in `build/` are made with `@wordpress/scripts` from the human-readable source in `src/`, which ships in this plugin with `package.json` and `webpack.config.js`.  To rebuild: `npm install`, then `npm run build`.

== How it was made ==

Labmates was written by AI coding agents, directed by a person.  A second AI agent read it for security, stage by stage, and what it found was fixed or is written into the specification as a limit.  It read the editor's code and ran none of it in a browser.  A third advised on the rules about people and what they are told, from the specification and the build reports, and read this file and the download.  A fourth ran the finished plugin in one browser on a real host, on nine invented people.  All of them work for the same person, so none of this is an independent review.  Every stage's tests were run again before it was merged.  No person has yet reviewed every line; read it before you trust it, as you would any plugin.  It is kept small for that reason: no file is over 400 lines.

== Frequently Asked Questions ==

= We use Team Members.  What happens to our page? =

Nothing, until you bring people in.  The import reads Team Members and changes nothing there.  People Team Members was plainly showing on a published page, put there by someone who may manage people, arrive shown, marked "already listed", not "agreed"; everyone else arrives hidden.  It ends with a list of who needs the agreement box ticked and which old pages still show the team.

= Does a person need an account? =

No.  People are records, not users, and the plugin never ties one to a login.

= Someone asked to be taken off.  What do I do? =

Find them under People, by name, and use *Delete for good*.  It is immediate, takes their photo if nothing else uses it, and removes them from every copy this site wrote and every revision at once.  If they came from Team Members, also remove them there; the plugin names the page.  If they asked what you hold about them, download it first from the same row and send it only to an address you know is theirs.

= What if we switch the plugin off, or our host blocks it? =

Each page keeps a plain copy of the roster in its own content, so visitors see it as it last looked.  Switch it back on and the live roster returns.

= Do the photos keep where they were taken? =

Not a JPEG uploaded for a person: the location, along with every other note in the file, including a photographer's credit, is cut out.  A PNG, WebP or AVIF, or a picture already in your media library, is left as it is, and the form says so.

= Can visitors search or filter the People page? =

No, not in this release.  The site's own search finds the People page by a person's name, because the name is in the page's plain copy.

== Screenshots ==

1. The People page of an invented lab, in Twenty Twenty-Five: the principal investigator in the Feature layout, postdocs and students as cards, undergraduates compact, alumni as a list.
2. Editing on the page: a person's form, opened from their card in the block editor.
3. Moving someone to alumni: what they were, and where they went.
4. The People screen in the dashboard: where each person stands, and what is held about them.

== Changelog ==

= 0.2.5 =
* People has its own icon in the dashboard menu: a person's card, drawn in outline to sit with WordPress's own icons and recoloured with the admin colour scheme.

= 0.2.4 =
* Clearer names and comments throughout, and a glossary for contributors.  Nothing a site does changes.

= 0.2.3 =
* The People list's photo column is styled through WordPress's own style queue, and only on that list.  It used to print its own style tag on every list of posts.

= 0.2.2 =
* Someone with no photo gets the right initials past a title or letters after their name: "Dr. Jane Doe" is JD, not DD.
* A former member's years are printed once: "PhD 2024", not "PhD 2024 2024", and "2023", not "2023–2023".

= 0.2.1 =
* First public release: people and sections, the People block and its four layouts, editing on the page, alumni, a page of their own, papers from teachPress, the Papers block, the import from Team Members, the plain copy, the agreement records, photographs cleaned on upload, and finding, downloading and erasing what is held about someone.
* A square-bracket code in someone's text, a photo's description or a link's address is printed as text and never run, including after "Convert to plain blocks".
* Tested on WordPress 7.2.

Earlier versions, 0.1.0 and 0.2.0, ran only on the developers' own sites.
