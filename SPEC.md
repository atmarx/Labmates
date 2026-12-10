# Labmates — spec, draft 17

*A WordPress plugin for a research group's people page.  Draft of 2026-12-07.  Every stage in §11 is built.  The security reviewer and the legal gate have read each stage as it merged; what they found is in §6, §8, §9 and §10, with the reason beside it.  The security reviewer's last pass over the whole and two runs on a real host, by another AI agent on nine invented people, are done and found nothing that holds it back.  Not yet done: a person reading the code.  Open from the first use by someone following the faculty guide: the dashboard's menu and the site's page are both called People, and nothing on screen says that the old roster's block must stay on the page until its people are brought in.*

A lab's people page is the most visited page after the homepage, and the plugins that power it treat it as a carousel with a Pro button.  This is the one we would want: a person is a real record, the page is where you edit it, alumni are a state and not a pile, and the result looks like it belongs to the site it is on.

## 1. Why a plugin at all

Step zero was to check whether a block pattern on an ordinary page does the job.  It does not, by the WordPress 7.1 documentation:

| Strain point | Pattern only | Post type + core blocks | Ours |
|---|---|---|---|
| A section with nobody in it vanishes, heading and all | No | No — nothing in core can hide a heading because a query came back empty | Yes |
| Moving someone to alumni is one action | No — cut, paste, retype | Partly — change a term, then edit fields by hand | Yes |
| One person, one source, shown on two pages | Yes — a synced pattern per person | Yes | Yes |
| A non-technical person can edit the fields | — | No — WordPress 7.1 has no built-in screen for a post type's fields | Yes |

And nothing existing fits.  Twenty plugins surveyed; none combines a block, ordinary-content storage, an alumni state with "now at", vanishing sections and no upsell.

## 2. What it is

- **A person** is a post of our own type.  Not an account, never an account.
- **A section** (Principal Investigator, Postdoctoral Researchers, Graduate Students, Undergraduates, Staff) is a term in our own taxonomy, with an order.  Six are not hard-coded: a lab can rename, add ("Visiting Scholars") and reorder.
- **Alumni is a state, not a section.**  A former member keeps what they were and gains where they went.  Nobody can be both current and alumni.
- **One block** shows people.  Whole roster by default; a chosen few on any other page.
- **Optionally, a page of their own** per person, where a longer biography and their papers live.

## 3. The person

| Field | Stored as | Notes |
|---|---|---|
| Name | post title | |
| Photo | featured image (media library ID) | Never a URL.  One registered size, cropped on the way in. |
| Photo description | the attachment's alt text | Prefilled "Photo of {name}", editable.  Asked at entry, never skipped silently. |
| Role line | meta, text | Free text: "PhD candidate", "Lab manager".  Separate from the section. |
| Section | taxonomy term | Exactly one. |
| Blurb | post excerpt, plain text | The sentence or two on the card. |
| Biography | post content | Only shown on their own page.  Paragraphs, headings, lists, links. |
| Links | meta, list of `{kind, url}` | `kind` from a fixed list.  Paste a URL and the kind is recognised.  A bare ORCID iD is accepted and checked. |
| Email | meta | Stored only if entered. |
| Show email | meta, yes/no | **Off unless switched on.** |
| Pronouns | meta, text | Optional. |
| Year joined | meta, whole number | Optional. |
| Status | meta: `current` or `alumni` | |
| Year left, now at, now-at link | meta | Asked when someone is moved to alumni. |
| Order | menu order | Set by dragging. |
| Hidden | post status draft | For someone not yet announced. |
| Own page | meta, yes/no | Off unless switched on. |
| Their papers | meta: teachPress author numbers, and the names as picked | Only when teachPress is active.  §7. |
| Listed with their knowledge | meta: yes/no, date, who ticked it | Proposal for the legal gate.  §9. |

An empty field renders nothing.  No "N/A", no grey silhouette.

A current person with no section is still shown, after the named sections, under "Members".  Nobody vanishes from a page because a box was left empty.

## 4. The public page

**No tables.  Sections are headings, people are list items, names are headings one level down.**  The block inherits the theme's fonts and colours and ships none of its own.

Four layouts.  Each section has one; the block can override.

| Layout | What it is | Default for |
|---|---|---|
| **Feature** | Large photo beside name, role, the whole blurb, links.  One per row. | The first section, when it holds one or two people |
| **Cards** | A photo grid.  Name, role, blurb, links.  Columns fit the space they are given. | Everyone else who is current |
| **Compact** | Small photo, name, role.  Tight columns for big groups. | Any section over twenty |
| **List** | No photos.  Name, what they were, years, where they are now.  Newest first. | Alumni |

The four are drawn, with an invented lab, in `design/`: `index.html` to look at, `roster.css` as the stylesheet to ship.  Stage 1 builds to that picture.

That alumni default is the strongest pattern on real lab pages and no plugin offers it: current people get faces, former people get a dense, proud list.

Options, and this is all of them:

- Photo shape: portrait (the default, 4 by 5), square, circle.  Corner rounding is the theme's.
- Card size: small, medium, large.
- Show or hide: blurb, links, years.
- Alumni: list, cards, or left off this block.  Grouped by what they were, or one list.
- Heading level for sections (2 or 3).
- Which sections, or which named people, this block shows.
- **Which page a request to be removed goes to** (§9).
- Colour, spacing, type size and width come from the block editor's own controls.

No custom CSS box.  No free text in the block's settings at all.

Someone with no photo gets their initials on a tile in the theme's colours, so a grid of faces keeps its shape.  The alumni list has no photos at all.

On a phone, cards go two across.  An alumni line reads *name — what they were, years — now* and then whatever the lab typed: "now Assistant Professor, …", never "Now at Assistant Professor".  If a link was given, the whole of what was typed is the link.  In an ordinary content column the line folds in two: who they were under the name, where they went beside it.

A shown email address is one of a person's links, labelled "Email".

A name that leads to the person's own page keeps the colour of a name and gains an underline.

**A person's own page**, where switched on: the theme's own title is their name, and under it photo, role, links, biography, then their papers.  It is off unless switched on, can be on only for someone who agreed (not one carried over by an import), and answers only while they are shown.  Their name on the live roster links to it; **in the plain copy it does not**, because the copy is what remains when the plugin is gone and the address would be dead.  Where it is off, the address does not exist, and the person is in no sitemap.

**Only a request for that one person finds them.**  No list, archive or feed of people answers a visitor, even for people who all have pages: a list of people is the roster's job, and a feed would print the editor who saved each one as its author.  Nobody is in the site's search, page or no page.  **A person's address gives no embed card** when pasted into another WordPress site; it stays a plain link.  That follows from the type not being public, which is what keeps four of WordPress's doors shut, and it is a decision, not an oversight.  **A person has no author.**  WordPress fills that field with whoever saved them, and five places then named that editor to visitors: a feed, a theme's byline, the public list of users, their own entry in it, and the numbered author address.  Nothing of ours reads the field, and who recorded an agreement is in its own stamp.  So it is nobody, on every save by every door.  The sitemap is the one list, and holds only people with a page.  It is one rule on what front-end queries return, asked of every door (§6.20), not a check at each.  People never appear in the site's search.

Every person on a roster can be linked to directly (`/people/#jane-doe`).

Nothing on any public page is loaded from another host.  No script runs on the public page.

## 5. The editing experience

**The page is the editor.**  Open the People page and the block shows your roster as visitors see it.

- **Add a person** from a button at the end of the section they belong in.  A short form opens over the page: photo first, name, role, blurb, links.  Everything else is behind "More".
- **Edit** by clicking a person.  Same form.
- **Drag** to reorder, or to another section.  Every drag has a keyboard and menu equivalent: Move up, Move down, Move to….
- **Move to alumni** is one button and one question: *Where did they go?*  Year left is prefilled with this year.  Their role line is offered back for a touch-up ("PhD student" → "PhD 2026").  Undo is offered for ten seconds.
- **Saving a person saves the person**, at once, whether or not the page is saved.  The form says so: "Jane Doe is on your People page."
- **Paste a link and it knows what it is.**  scholar.google.com is Google Scholar; nobody picks from a dropdown.
- **Sections** are managed in the block's side panel: rename, reorder, add, choose a layout.  A section can be removed only when empty.
- **An empty roster** says what to do, and offers the import when it finds entries from the old plugin (§8).
- **Removing a person** asks one thing: remove their photo from the media library too?
- A plain **People** list in the dashboard menu, for looking someone up or changing several at once.  A person's own editing screen is where the long biography is written.

## 6. Built so the usual holes do not exist

Plugins of this kind go wrong in the same few ways.  Each rule below removes a place those ways live.

1. **No shortcode.**  The block is the only renderer.  (Stored script through shortcode attributes is the category's most common hole.)
2. **Block settings are picks from fixed lists and whole numbers.**  Each is checked against its list on the server, inside the drawing itself.  The plain copy is written after WordPress has finished filtering what a low role may type, so the drawing is the only place that check can live.
3. **No settings page.  No AJAX handlers.**
4. **Reading people over the site's built-in interface requires the right to edit them.**  Sections are closed to visitors; any signed-in author can already learn a site's section names another way, and they are on the public page.  The public page is made on the server and needs none of it.  Without this, a hidden email address or a consent record would be readable by anyone.
5. **Two routes of our own, and no more**: one that lists teachPress's authors (read-only), one that runs the import.  Both check the permission and the request's token.
6. **Every value is cleaned when saved and escaped again when shown**, by the function that fits where it lands, for every role alike.  An Editor is trusted no more than a Contributor.
7. **Links**: `https`, `http` and nothing else.  Email is validated and encoded by a few lines of our own, the same way every time (WordPress's scrambler picks at random, and the plain copy has to come out identical when nothing has changed).  Tests feed it `javascript:` and `data:`.
8. **Photos are media-library IDs**, shown through WordPress's image function.
9. **Who may manage people**: anyone who may edit other people's pages.  That is Editors and Administrators.  Authors and Contributors cannot.  A host can change the rule with one filter.  Nothing is written to the site's roles, so nothing is left behind.
10. **The import never unserializes anything itself** and treats every imported value as fresh input.
11. **No file is read, written or included by a name that came from a request.**
12. **Nothing leaves the site.**  No fonts, no icons, no avatars, no telemetry, no update checker.
13. It passes WordPress.org's Plugin Check, and a test fails the build on an unescaped `echo`.
14. **The copy is written only into content the block editor edits.**  Not into every kind of post: a plugin that keeps a visitor's text as a post would otherwise hand a stranger a row the server rewrites.
15. **A redraw never undoes a save it did not see.**  It writes a page back only if the page is still what it read.
16. **A redraw empties the copy from any revision that holds one**, including one made on a day the plugin was not running.
17. **The reader says when it could not read everything.**  It never reports the people it reached as if they were all of them.  A photo's number in a copy is believed only if that file is this site's.
18. **A photo is ours to change or delete only if it was uploaded for that person** and nothing else is found using it.  The ways a site can use a picture cannot all be listed (a gallery keeps a number, a widget keeps a number, another plugin keeps its own), so the rule is not "delete unless used" but "touch only what is plainly this person's".
19. **A redraw that is owed is written down**, not remembered: it is recorded when the change happens and cleared when the redraw finishes cleanly.  A redraw that keeps failing stops being retried after a few goes and says so, instead of being attempted on every visitor's page view.
20. **The drawing decides who is shown.**  A person is on a page only if they are published **and** a record says why they may be.  A photo is drawn only if a record names that very picture.  The check is not at a door, because there are many doors (the dashboard's own screen, a scheduled post going live, a command, another plugin, a save that fails half-way), and it is one drawing.  A failure anywhere leaves someone hidden, which is the safe side.  The refusal an editor meets when saving stays, as the friendly message, not as the rule.
21. **Whose a photo is, we write down ourselves.**  A mark on the picture, naming the person, written only by the server, in two places: when a picture is uploaded for a person by someone who may edit them, and by the import (§8) for a picture it takes as theirs.  WordPress's own record of what a picture is attached to can be changed by anyone who may edit the picture, so it is not the proof.
22. **A picture uploaded for a person is never loose.**  It always belongs to a saved person, so a new person is saved, unfinished and unseen, before their picture is uploaded; nothing is uploaded first and matched up afterwards.  It is cleaned (§9) every time WordPress records anything about it, from the first moment, whether or not it is ever chosen; so an upload that dies part-way is not left with its location.  Delete for good takes every picture marked as theirs that nothing else is found using, not only the one that was showing.  A person left unfinished is deleted for good a day later, their pictures with them: only someone carrying our own server-only mark for it, at least a day old, never saved, with no record of either kind.  A status alone is not the mark; WordPress gives the same status to someone merely open on its own "Add new" screen.  And WordPress's own doors to a picture (its entry over REST, the media list, its own page) answer a visitor for a marked picture only while a record lets that picture be drawn.  That is worked out from the record each time, never from a stored flag.  **It is a promise about visitors, not privacy:** the file's own address is the web server's and still answers anyone who has it, and someone signed in still sees the picture in the dashboard's media library.

## 7. Beside teachPress

teachPress stays the publications plugin.  Ours works without it, never writes to it, and reads it through one guarded file.

- **Joining a person to their papers.**  teachPress matches authors on spelling, so "Smith, J." and "Jane Smith" are two authors.  (Exact but for case and accents: its tables fold both, so "jane smith" and "Jané Smith" join "Jane Smith" when imported.  Read in 9.0.13.)  Its count for an author includes papers they edited, and so does ours.  The person form shows a picker of teachPress's authors, each with its paper count, searched as you type.  Tick the ones that are her.  We store the author numbers and the names as picked.
- **Where papers show.**  On the person's own page, newest first, grouped by year.  The Feature layout can show the latest three with a link to the rest.
- **A picked spelling counts only while teachPress still has that number with that very name.**  A number that now belongs to someone else shows nothing, never their papers.
- **We lay the list out ourselves**, from what teachPress's lookup function returns.  We do not hand off to its shortcode: whose papers a page shows is decided by the page's own settings and nothing in the address, and the list is drawn in the theme's own type.
- **We pass teachPress whole numbers and constants of our own, and nothing typed by anyone.**  Another plugin's code is not ours to vouch for, so nothing a person types travels into it.  The picker's search is matched in our code against the list of authors.  We call its lookup functions for authors and publications and query none of its tables.
- **What it hands back is a stranger's text**, from whoever imported a BibTeX file.  Titles, names and venues are printed as text; a link is made only from an `http` or `https` address, or from a DOI that has a DOI's shape.
- **Bounded.**  A page draws at most 300 papers and says so past that.  A person has at most 20 spellings.
- **Not in the plain copy, and not in the editor's drawing.**  The first would go stale silently; the second would read teachPress on every redraw.
- **When teachPress is off**, the papers section is not there and the picker is not offered.  The stored numbers wait.
- **When an author is gone** (teachPress re-imported, numbers changed), the form says which picked name no longer matches and offers the picker again.
- **Not possible:** linking an author's name in teachPress's own lists back to the person.  It prints names as plain text and has no hooks.

### 7.1 A list of papers, placed like any block (stage 5)

Asked for on 2026-12-08, after a first use test of teachPress 9.0.13: its import is good and its public list reads well, but a list is placed by typing a shortcode with 52 options, and nothing shows in the editor.  So a second block of ours, **Papers**, offered only while teachPress is ready.

- **It asks three things:** whose (the whole group, or one person from the people list), whether to group by year, and how many (all, or the latest few).  Nothing else in the first cut.
- **Its first use is a group's own Publications page.**  The whole group is the default, the block needs no roster on the page and no people in the list, and a paper none of whose authors is one of the people is listed like any other.  Papers are the group's; tying a name to a person is an addition, never a condition.
- **The whole group is every publication teachPress holds.**  One more read in `includes/teachpress.php`, with no filter and nothing typed by anyone.
- **One person is the read their own page already makes** (`labmates_papers_of()`).  Only someone shown can be chosen, and the block draws nothing for someone since hidden, removed or deleted: the one question of §4.
- **Drawn by us, as text.**  The same drawing as a person's page.  Nothing from teachPress is printed as HTML, and a square bracket in its text is printed so that WordPress does not read it as a shortcode.
- **A name links to its person** when that exact spelling is one a shown person has picked and they have a page of their own.  Otherwise it is plain text.  (The "not possible" below is about teachPress's own lists; in ours it is possible.)
- **In the editor it is the server's drawing,** as the roster is.
- **When Labmates is gone, a whole-group block falls back to teachPress's own list:** it saves teachPress's shortcode for the same list, with no author.  A block set to one person saves nothing, so without Labmates it shows nothing: her author numbers frozen into the page would go stale when teachPress is re-imported and outlive her being hidden.  While Labmates is active the saved text is never run.
- **When teachPress is gone,** the block draws nothing and the editor says why.

Known weakness, stated: teachPress has one maintainer, one release in eighteen months, and no promised interface.  If it breaks, one file of ours notices and the papers section goes quiet.

## 8. Coming from Team Members

Team Members keeps a whole team as one array on one post.  The import reads it through WordPress's own function, and for each entry makes a person: name, role (tags stripped), blurb, photo (found in the media library by its address), up to three links, email (stored, not shown).  Each team becomes a section, or is mapped to one of ours.  It marks what it has imported, so running it twice makes nobody twice.  It changes nothing in Team Members' data.

Offered from the empty roster, and as a command for a hosting team to run across sites.

**It is a first-release feature.**  A host that installs only from WordPress.org cannot carry this plugin until it is approved there, so its first sites start on Team Members and arrive through the import.

**Who arrives shown, and who arrives hidden.**  Nobody imported has agreed to anything, and §6.20 says nobody is shown without a record.  So the import writes the second kind of record (§9), *they were already listed here*, and it is strict about who earns it:

1. **Only someone the server can see for itself was public, by the doing of people who may manage people.**  An entry in a team that is published **and** placed on a published page, where the team and that page are each the work of someone who may manage people.  If the import cannot tell, they arrive hidden.
   - *Why "by whose doing":* Team Members lets an ordinary Author publish a team, and an Author may publish a post that places it.  The first version of this import believed whoever wrote the team.  A security read had an Author decide who it showed.
   - *What "the work of" means:* the recorded author, whoever last saved it in the dashboard, and whoever made its latest revision may each manage people, asked when the import runs.  Someone since deleted or demoted does not count.
   - *What counts as placed, against Team Members 5.4.2:* the team's own code, naming that team, in the content of a published page or post with no password, where WordPress would have run it (not inside a comment).  A team placed by a widget, a template, a reusable block or the theme's own code cannot be seen and does not count; nor does the form of the code that names no team and draws the newest five.  A draft team's people arrive hidden, not skipped; a team in the bin is not brought in.  An entry carrying anything 5.4.2 does not write (its paid version can hide a member) arrives hidden.
   - **Where anyone may edit other people's posts or pages without being allowed to manage people, nobody arrives shown.**  Publishing a manager's draft, or editing a page with revisions switched off, leaves no trace to ask; chasing traces door by door does not end.  So the import asks one thing of the site's roles when it runs, and where the answer is yes it shows nobody and says why.  That covers a site that keeps managing people for administrators, and a role made by hand.  Not seen: a right given to one user and not through a role.
   - **One limit, said plainly.**  When an administrator deletes a user and hands their posts to a manager, those posts read as the manager's from then on, and nothing can tell afterwards.  The closing list names the page that showed each team, which is what lets an editor notice.
2. **People read back out of a page's plain copy (§10) arrive hidden.**  A copy is whatever somebody typed into a page.
3. **Nothing becomes more visible than it was.**  The same photo, the same words.  Email off.  No page of their own.  A field the old page did not display stays undrawn until the real tick.
4. **A new fact asks for the real tick**: a new photo, a changed blurb or role, moving to alumni, where they are now.  Reordering and changing section do not.
5. **The import ends with a list** of everyone brought in with no recorded agreement, so the job is in front of the editor and not only a flag on each card.  Nothing expires and nobody is hidden later by a timer; how long a lab may leave them is its institution's call.
6. **Delete for good works on them as on anyone.**
7. The record says what it was earned from: Team Members, which team, and which place in it.

**A second pass never shows anyone.**  Once a team has been brought in completely, an entry of it that turns up new on a later run arrives hidden, whatever rule 1 says: someone added, or someone renamed, cannot be told from someone who was removed here.  Finishing the first pass a hundred at a time is not a later run.

**Deleting someone here does not reach Team Members, and we say so.**  The import never changes Team Members' data, so a person deleted for good here is still in the old team, and still on the old page if its code is there.  Everyone brought in carries where they came from.  Deleting one says: "They are also still in Team Members.  Remove them there too, or they may still be shown", and names the page.  The closing list names every page the old team is still on: take it off, then delete the team there.

**Twice makes nobody twice, and deleted stays deleted.**  Someone brought in and then deleted for good does not come back on the next run: they may have asked to go.  So what was brought in is remembered after the person is gone, and not as a list of names: as keyed hashes of the team and the name, the key made once and kept with them.  (Not the site's own salts: those change when a host moves or rotates them, and everyone deleted would return.  The cost, said plainly: someone holding the database can test a guessed name against it.)  A team reordered brings in nobody new.  **A name edited in Team Members afterwards reads as a new person**, including someone deleted here; that is the known gap.  Only a command can bring one entry in again on purpose; the button cannot.

A run brings in at most a hundred people and says how many are waiting.  A dry run writes nothing at all.

**What the record is not.**  It never means anyone was asked.  A student who was listed before without agreeing is left exactly where they were, flagged.  It settles nothing about them; that is a question for an institution's counsel.

**Imported photographs.**  The originals a lab uploaded years ago are the likeliest to carry a location.  But a picture already in the media library is one we do not touch (§6.18): it may be on another page, and it may carry a credit.  And "nothing else is found using it" is not proof of that: the search cannot see a theme's setting, a widget or another plugin's field, and the security read had the import take, rewrite and later delete a site's header picture whose address had been typed into an entry.  So the import takes as the person's own **only a picture that was uploaded to that very team, by someone who may manage people, in a team whose people arrive shown, that nothing else is found using**; marks it theirs (§6.21) and cleans it as an upload is cleaned (§9).  A typed address is never enough.  Every other picture is set as their photo and left byte for byte.  The list the import ends with names both kinds: each picture it took and cleaned, because a credit removed is removed for good and someone must be able to see that it happened; and each picture it left, with the words "may still carry the place it was taken" and what to do about it (upload a copy as their photo).  **A picture named in a page's copy is never taken.**

## 9. People are not content like the rest

A person named and pictured on a public page under an institution's name is a different thing from a paragraph about a project.  Read by the legal gate, 2026-12-07, as policy and not as counsel; counsel still has the student questions.

**Before a person is shown:**

- One box: **"They agreed to be listed here."**  Agreed, not "know": an editor ticking a box is the editor's claim, and for a student a notice is not enough.  The same words for everyone; the plugin does not know who is a student and does not guess.
- **How they agreed** is recorded beside it: in person, by email, or in writing.  With the date and who ticked.  Never shown publicly, never in the plain copy.
- One line under the box: *for anyone under 18, a parent or guardian agreed.*
- Adding a photo asks again, for the photo.
- **There are two kinds of record, and the plugin never pretends one is the other.**  *They agreed*, ticked by an editor, with how and when and who.  And *they were already listed here*: written only by the import, for people a site was showing before this plugin arrived, with when and who ran it.  Either one lets a person be shown.  The second is flagged wherever an editor looks: "Nobody has recorded that {name} agreed to be listed."  The next change to what is said about them asks for the tick.
- **A published person with neither record is not shown**, anywhere: not on the page, not in the plain copy.  In the editor they appear marked "Waiting for their agreement", so they can be found and put right.
- The plugin shows and stores nothing about whether a student has withheld their directory information.  That choice is theirs and the plugin is not told.

**What an editor is told as they type, in a few words beside the field:**

- Pronouns: the person's own words.
- Where a former member is now: only if they told you.
- Email: off unless switched on, per person.

**The page says how to ask to be removed.**  People listed have no login, so the only door is a visible line on the roster: *To be removed from this page, ask here*, linked to a page the editor picks (the site's contact page, usually).  The editor is nudged until one is picked.  The line is drawn as a note at the foot: smaller than the text above it, in italics, at the far edge (asked for by the owner, 2026-12-09).  It keeps the theme's colour and link, and it is never hidden.

**Removal is one action, takes effect at once, and reaches everything we hold:**

| Where | What happens |
|---|---|
| The live page | Gone |
| Every plain copy, on every page | Gone, in the same action |
| Every page revision | Gone, including revisions made while the plugin was off |
| Their photo, the original upload included | Deleted with them when they are deleted for good, if it was uploaded for them and nothing else is found using it, unless the editor says to keep it.  **When it is kept, the form says so and names where it is still used**; the removal is not finished until the editor has dealt with that. |
| Backups | Not ours to reach.  Where a host keeps backups for a number of days, they age out; where it keeps everything, they do not.  The host's notice says which. |
| A copy of the whole site taken away by its owner | Carries each person whole: what was never shown on the page, and the record of who agreed.  The copy's read-me says so.  **Someone in the bin, or unfinished, does not travel**, and nor do the pictures that are theirs alone (the legal gate's ruling): *Remove* said "off every page at once".  The plugin tells the export who and which files (§11, stage 4). |

**Photographs carry where they were taken.**  A phone writes its location into the original file, and the original is public.  Whether the sizes WordPress makes are clean depends on the host: with one image library they are, with the other they keep it by design.

So when a picture is uploaded for a person, every file it has (the original, each size, the backups an edit keeps) has three parts cut out of it: the EXIF, XMP and IPTC blocks, which is where a camera or phone records a location.  **Those blocks are also where a photographer's credit and copyright notice live, and they go too.**  A location is written in all three, as coordinates in one and as place names in the other two, so keeping the credit would mean reading and rewriting all three by hand; we cut, and say so before the upload, in these words: "Notes stored inside the file are removed, including where it was taken and any photographer's credit."  A picture taken sideways is still shown upright: which way up it was is noted before the cut and handed back to WordPress when it makes each size.

**What WordPress copied out of the file first.**  Before any cut, WordPress reads a file's notes into its own record of the picture, and uses the file's title, caption and alt text as the picture's own.  For a picture uploaded for a person, the **credit and copyright line stay in that record**, so the credit is gone from the file and kept in the library.  The caption, title, keywords and alt text are emptied there, and none becomes the picture's own: a caption reading "at home" is as much a location as coordinates.  Tested with the GD image library; with Imagick it is unproven.  It is done without re-compressing the picture, needs no image library, and a file is replaced whole or not at all.  Where a phone's upload was converted to JPEG, the unconverted original is deleted; nothing shows it.

**What that does not promise, said on the form and in the listing:**

- **JPEG only.**  A PNG, WebP or AVIF is left as it is, and the form says it could not be checked.  It does not block: someone with a PNG photo can still be listed.
- **Those three blocks only.**  Anything else a phone attaches to a file (a short video appended to a "live" photo, content-credentials data) is not removed.
- **A picture edited afterwards is checked again**, every file, when WordPress's own image editor is what changed it.  A file changed some other way (over FTP, by another plugin that keeps no record) is not seen.
- **A picture that was already in the media library is not touched.**  Choosing an existing picture as someone's photo changes nothing in the file: it may be on another page, and it may carry a photographer's credit.  The form says it was not checked.

**Removing and deleting are different, and the form says which is which.**  *Remove* takes a person off every page at once and can be undone for thirty days; their photo's file stays on the server until then, linked from nowhere.  *Delete for good* is immediate, cannot be undone, and takes the photo with it.  Someone who asked to be removed gets the second, and the form says so under the first.

**Finding what is held about someone.**  WordPress's own export and erase tools look a person up by email address, and we store an address only if one was entered.  So, as settled with the legal gate:

- **By name, where the editor already is.**  The People list searches by name, and its search covers the bin and anyone hidden or waiting: they are all still held.  It never guesses between two people of the same name; it shows both and a person chooses.  Each person there has **"Download what is held about them"**: every field, shown or not; every picture marked as theirs, spare ones included; where they appear; and the agreement record with when and how, naming whoever ticked it by display name only, never their sign-in name or address.  Under the button: "Send this only to the person it is about, at an address you already know is theirs."  And **Delete for good**, as anywhere.
- **By email, in WordPress's own tools**, for anyone with one stored: the same record and the same deletion.  **One address that matches two people** hands neither the other's record and deletes neither, and says so to the administrator.
- **The export file goes to the person who asked, not to the administrator.**  So where nobody matches, its line is written to them: "People can be listed on this site without an email address, so this does not show whether you are listed.  Ask the site's owners to check by name."  A report with nothing in it would read as "we hold nothing about you", which may be false.  The administrator is told the same on the tools' own screens and in the eraser's messages.

## 10. When the plugin leaves, and when it comes back

The test: remove the plugin and the content is still readable.  And the other half: bring the plugin back and nothing has to be typed again.

**The page always carries a plain copy of the roster.**  Inside the block, in the page's own content, sits the roster as ordinary HTML: headings, lists, images, paragraphs, links.  While the plugin runs, it draws the live roster and ignores the copy.  When the plugin is not running, for any reason, WordPress shows what is in the page, which is the copy.

Why always, and not only when the plugin is switched off: a plugin is told it is being switched off only when it is done the polite way.  A host that blocks a plugin fleet-wide on the day of a vulnerability, or removes its files, tells it nothing.  A copy made on the way out would not be made on the days it matters most.

**Every way of leaving, covered:**

| What happens | What a visitor sees |
|---|---|
| Switched off in the dashboard | The roster, as it last looked |
| Blocked by the host, or its files deleted | The same |
| The site is exported and imported somewhere without the plugin | The same |
| The plugin is switched back on | The live roster again.  Nobody does anything. |

**How the copy stays true:**

- **The server writes it, never the editor.**  Whenever a page holding the block is saved, and whenever a person or a section changes, the server redraws the copy in every page that has one.  A person removed is gone from every copy at once.
- **Opening a page never reports unsaved changes** because of it.  The editor carries the copy through untouched.
- **Page revisions do not keep copies.**  Otherwise a person removed on request would live on in the page's history.
- The copy is made by the same code that draws the public page, so there is one drawing and not two.
- **A redraw rewrites only the bytes of our own block.**  Stage 0 found that WordPress's own read-then-write of a whole page is not lossless: it turns an empty object into an empty list, 1.0 into 1 and `\/` into `/`, in every block on the page.  So a neighbour is never read and written back, and our own block's settings stay as typed.  A test holds this.
- A redraw is not an edit: it makes no revision and does not move the page's modified date.  It is written straight to the page's row for that reason.
- **One redraw per request**, however many things changed in it.  A visitor's page view never does one: a redraw left owed by a request that died is picked up by the next signed-in request or a scheduled task, so a copy can be briefly out of date, and the live page never is.
- Changing a photo's description in the media library redraws too.
- A shown email address is encoded the same way every time, by our own few lines, so a redraw that says nothing new changes nothing.

**The copy can be read back.**  Each person in it is marked: who they are, their section, their order, and each field by name.  So:

- **Same site, plugin returns:** the people are still in the database, private fields and all.  The live roster resumes.
- **Another site, plugin installed later:** it finds people in a page's copy who are not in its database and offers one button: *Bring them in.*  Names, roles, blurbs, links, photos, sections, order, alumni lines.  They arrive hidden (§8, rule 2).

**A copy this site did not write.**  From stage 1 until a builder measured it, a redraw dropped from every copy anyone the records did not have, so the promise above was false: a page from another site lost its roster text the moment the plugin arrived.  What holds now, settled with the security reviewer and the legal gate:

- **Every copy the plugin writes carries this site's mark.**  A copy without it was written somewhere else, or typed.  The mark is not a secret and nothing rests on it: forging it gets a copy redrawn like any other; leaving it off gets a copy kept and offered to an editor, whose people arrive hidden.  If the site's address or keys change, its own copies read as written elsewhere, name nobody the records lack, and become ours again at the next redraw.
- **No redraw wipes such a copy while it names anyone the records lack.**
- **It becomes ours** when it names nobody the records lack, when its people have been brought in, or when an editor chooses *Use your records instead*, which asks first.
- **Removal still wins.**  Someone in the records who is hidden, binned or deleted for good is gone from such a copy in the same action, by name alone, and the strangers on that page are lost with them.  A different person of the same name costs that page the same.  "Gone from every copy in the same action" does not bend.
- **And its cost is said.**  Whoever did the removing is told, once, which page was redrawn and how many people the records lack went with it: a count, no names.  **A different spelling survives removal** ("Jane Q. Doe" on an old page, when Jane Doe is removed here): a match by name can do no better, so the same notice says that the pages listed under People may still name them another way.
- **Before bringing people in from a page shown as it was**, the editor is told that the page will then show none of them until each has agreed.
- **What a visitor sees.**  A page that was already in the site when the plugin first ran is shown **as it was**, with this site's own "ask to be removed" line after it, until an editor acts, the copy is changed by anyone, or a removal wins.  Installing the plugin changes nothing on a page it did not write.  **Anything without the mark that turns up later** (an import, a restored page, something typed) **gets the live roster**, and is still kept and offered: so someone deleted for good does not return on a page restored next month, and whoever saves a page next does not hold the switch.
- **It is the page's own content, not ours.**  It is printed as WordPress prints what is stored in a page.  A picture in it by another site's address is fetched from there by a visitor's browser, as any picture typed into a page is; §6.12 is about what the plugin loads.
- **Listed under People**, not only offered in the editor: "These pages show people this site has no record of", and "These pages name people who are not in your records", each with links.  A search there that finds nobody says to look at those pages too.
- **Taking one such person off:** bring them in and delete them for good, which takes them out of the page; or convert the page to plain blocks and delete the text.  They have no record, so there is nothing else to delete.
- *Not handled:* such a copy inside a synced pattern or a template part is kept and never shown as it was.  *Not run, only read:* a real first activation from the Plugins screen, and a host switching the plugin on with no activation.
- **Someone edited the copy by hand while the plugin was away:** *not in the first release* (§12).  What happens instead, said plainly: the roster block cannot be edited as text in the editor, so a hand edit means the page's code view; and the next redraw puts back what the records say, without reporting the difference.  To finish a page by hand, use "Convert to plain blocks".

**The copy holds what the page showed, and nothing else.**  Not a hidden email address, not the record of who was asked, not a person who was hidden, not the join to teachPress.  Those live only in the database.  Brought in on another site from the copy alone, they are blank, and the plugin says so.  A full move, with everything, is WordPress's export file into a site that has the plugin.

**The copy has to read well with no stylesheet of ours at all.**  A host that blocks a plugin also refuses every file in its folder.  So the copy is plain headings, lists and paragraphs that any theme styles sensibly, and its photographs are marked at a modest size, not at the size of the file.

**What has no copy:** a roster placed in a theme's template file.  Only content kept in the database gets one.  The block says so in the editor when it finds itself there.

**A person's own page** needs the plugin.  Without it the address does not answer.  The roster copy is the roster.

**Switching the plugin off deletes nothing**, and finishes a redraw that is owed first, so nobody just removed is left in the copy a visitor then sees.

**Removing the plugin deletes nobody.**  Every person, section, photograph, agreement record and copy stays.  It removes only its own working data, which includes the import's memory of who was brought in and the key that memory is kept with (the legal gate's ruling).  The consequence, said in the read-me: installed again, with the import run again, the plugin treats Team Members as never brought in, and someone deleted for good here who is still in the old team would be brought in again.

**"Convert to plain blocks"** stays, on request, in the editor, for someone who wants to hand-finish a page or leave for good.  The roster becomes WordPress's own headings, pictures, paragraphs and lists, made from the copy, with none of our marks left in it; one undo away from a roster again until the page is saved.  Known rough edges: a shown email address becomes an ordinary link, no longer encoded; a picture is fixed at the copy's modest width.

A side effect worth having: the site's own search finds the People page by a person's name, because the name is in the page.

**Proven, on WordPress 7.1.5 and PHP 8.3**, by tests that run in a real browser and in PHP: a page with the block is opened and saved in the editor byte for byte, and the editor reports neither a broken block nor unsaved changes; the copy is redrawn when a person is saved; with the plugin gone three ways (the block unregistered, the plugin filtered out of the active list as a host's off-switch does it, and switched off in the ordinary way) an anonymous visitor sees the copy; with it back, the live roster; a copy read back yields the same people, sections, order and visible fields; a removed person is gone from every page and every revision.

**Since proven:** Astra, Kadence and GeneratePress, with the copy also read unstyled.

**Not proven:** a site with a page cache in front of it; a redraw started by a scheduled task or from the command line; any browser but Chromium; a real screen reader.

## 11. How it is made

- **Its own repository.**  Source in the open, built files in the release.
- **WordPress 7.0 or later, PHP 8.1 or later.**  Tested on 7.1 and 7.2, PHP 8.3, in Twenty Twenty-Five, Astra, Kadence and GeneratePress.
- **GPL version 2 or later**, as WordPress.org asks.
- **The editor needs a build step** (`@wordpress/scripts`).  A no-build block cannot drag, and cannot open a form.  The public page is PHP and one stylesheet.
- **The stylesheet loads only on pages that have the block.**
- **Two renderers must agree**: PHP makes the public page, JavaScript makes the live view in the editor.  A test renders the same people through both and compares.
- **Small enough to read whole.**  The rule that matters to a reader has not moved since draft 2: **no file over 400 lines of PHP**, not counting comments and blank lines.  The largest is 349.  The total has been a budget three times and wrong three times: 1,500 was a guess; 2,500 held until the security reads; 3,500 held until two of them found faults in the import and one builder found that copies from elsewhere were being wiped.  It ends at 3,888.  Every line over was a finding fixed and not a feature added, and the number is here so a reader can hold us to "small".
- Translatable throughout; right-to-left safe.
- Tests: PHP unit tests in a container, browser tests for the editing flows, an accessibility check on every layout in all four themes.

### Order of work

| Stage | What exists at the end | Who |
|---|---|---|
| 0 | **Done.**  Repository, WordPress 7.1.5 in a container, checks wired, the data model, a bare block, and the plain-copy proof of §10. | one builder |
| 1 | **Done.**  The four layouts and the block's options, to the drawing in `design/`, in the default theme.  One redraw per request. | one builder |
| 1b | **Done.**  What the first security read found: §6 rules 4 and 14 to 17, the copy with no stylesheet, removal reaching the photo, location stripped from photos. | one builder |
| 1c | **Done.**  Astra, Kadence and GeneratePress beside the default; an accessibility check on every layout in all four; a deleted person's photo found by its address too. | one builder |
| 1d | **Done.**  What the second security read found: §6 rules 18 and 19, and what the photo strip may claim. | one builder |
| 2a | **Done.**  The server side of editing, through WordPress's own routes: the drawing for editing, the agreement, claiming an upload, delete with the editor's choice, the removal line, sections.  The contract is `docs/editing-api.md`. | one builder |
| 2b | **Done.**  The page as the editor, built to `design/editing.md`: add, edit, drag, move to alumni, remove, sections.  The roster in the editor is the server's own drawing with controls laid over it. | one builder |
| 2c | **Done.**  The polish the first look called for, and the flows 2b left untested. | one builder |
| 2d | **Done.**  What the security reviewer's fourth and fifth reads found: §6 rules 20 and 21. | one builder |
| 2e | **Done.**  What the security reviewer's sixth read and the legal gate found: §6 rule 22, what the photo cut says it removes, and what WordPress copies out of a file. | one builder |
| 3a | **Done.**  A person's own page and the dashboard's People screen, to `design/own-page.md`.  The page, and every door to it, asks one question (§4, §6.20). | one builder |
| 3b | **Done.**  teachPress: joining a person to their spellings, and their papers on their page and in the Feature layout.  To `design/own-page.md` §4 and §7 here.  Tested against teachPress 9.0.13. | one builder |
| 4a | **Done.**  The import from Team Members, to §8, from the empty roster, a route and a command; and the command that prints, and changes nothing, who must stay behind when a site is copied (`docs/commands.md`). | one builder |
| 4b | **Done.**  People read back out of a plain copy (§10; they arrive hidden, §8 rule 2; a picture named in a copy is never taken as theirs), and "Convert to plain blocks". | one builder |
| 4a-fix | **Done.**  What the security reviewer and the legal gate found in the import: who wrote the team and the page, which picture may be taken, a second pass, and that *Delete for good* does not reach Team Members. | one builder |
| 4b-fix | **Done.**  A copy this site did not write is not wiped by a redraw while it names people the records do not have (§10). | one builder |
| 4c | **Done.**  Personal-data tools (§9), what switching off and deleting the plugin do, and the listing's read-me.  **The import is a first-release feature:** a host that installs only from WordPress.org cannot carry this until it is approved there, so its first sites start on the old plugin and arrive through the import. | one builder |
| 5 | **Done.**  The Papers block, to §7.1: the whole group by default, or one shown person; by year; all or the latest few.  A name links to a person's own page only when exactly one shown person picked that spelling.  The whole group asks teachPress for the newest 300 and its own count.  A square bracket in any text we print, people's or teachPress's, is an entity (the Feature layout ran `[tplist]` in a paper's title, and the roster in a person's name, before).  A whole-group block saves teachPress's `[tplist]`, never run while Labmates is here; one person's saves nothing.  Tested against teachPress 9.0.13, with and without people, and with teachPress off. | one builder |
| 6 | **Done.**  The second release, 0.2.1, to §13: what the first seven sites built from the guide found, and "Convert to plain blocks" keeping a bracketed code as text. | one builder |
| each | A fresh reader reviews the stage against this spec before the next starts | one reviewer |
| end | The attack pass, before it is on any site | the security reviewer |

## 12. Not in the first release

Showing what differs when a copy was edited by hand while the plugin was away (§10).  Search or filter on the public page.  Sign-in for members.  Feeding a campus directory or student listings.  Research areas and tags.  Icons for links (labelled links first; icons need each mark's terms read).  Structured data for search engines.  A publications feature of our own.

## 13. The second release (0.2.1)

0.2.0 went onto seven sites built cold from the hosting guide, by people who had never seen the plugin.  This is what they met, and one fault the security reviewer read and nobody had run.  Each item says what is wanted and how we will know.

1. **"Convert to plain blocks" keeps a bracketed code as text.**  The roster draws a person's text with its square brackets made safe, so WordPress never runs `[gallery]` typed into a blurb (§6).  Converting turns the roster into ordinary paragraphs, and the brackets come back as typed, where WordPress will run them.  *Wanted:* after converting, the text reads exactly as it did and nothing in it runs.  *Known by:* a browser test with a person whose blurb is a registered shortcode of the test's own; convert, save, read the public page; the code shows as text and its output does not appear.  The same for a name, a role and where an alumnus went.
2. **An alumnus's place, link and year can be edited.**  Today "To alumni" asks them once and Edit does not show them again; the only way to mend a typo is Bring back, then To alumni.  *Wanted:* Edit, on someone in Alumni, shows the same three fields the dialog asked, filled in.  *Known by:* change each, save, and the line redraws.
3. **"now" is never printed twice.**  The line prints "now " before what was typed (§4), and people type "Now a data scientist at…".  *Wanted:* the dialog and the form show "now" as fixed words before the box, so it is plain that it is supplied; and where the typed text itself begins with "now", in any case, the drawing does not add another.  Nothing typed is changed in the record.
4. **A title is not a first name.**  "Where did Dr. go?" and "Remove Dr.…".  *Wanted:* wherever the interface speaks of someone by first name, leading titles are stepped over: Dr, Prof, Professor, Mr, Mrs, Ms, Miss, Mx, with or without a full stop, in any case.  If nothing is left, the whole name is used.  The name as drawn on the page is untouched.
5. **Their papers finds "Last, First".**  Typing a name the way a reference list writes it finds nothing.  *Wanted:* a spelling matches when every word typed is in it, in any order, whatever the case and with commas and full stops ignored.  Still matched in our own code; nothing typed is handed to teachPress (§7).
6. **A picture from the library gets one true sentence.**  It gets two today, and the second, "We could not check this file for location data", reads as a failure.  It is a choice: a picture already in the library is left exactly as it is (§9), so it is not opened.  *Wanted:* one sentence that says so and says what to do about it: the picture stays as it is and was not looked in for a location; to have that removed, upload the file here instead.
7. **Alumni with photos, and a list that does not show them.**  The choice has been the site's from the start: the block's Alumni setting is a list (no photos, the default), cards (photos), or not shown.  Two of the seven uploaded alumni portraits and did not find it.  *Wanted:* in the editor only, when alumni are drawn as a list and at least one of them has a photo, one quiet line under the list says how many have photos this list does not show, with a button that switches alumni to cards.  Never on the public page.  The default stays the list (§4).
8. **The removal line keeps its distance.**  In Kadence at phone width it sits tight under the last alumni rule.  *Wanted:* at least a line's height above it in every theme of stage 1c and the six block themes, at both widths.  *Known by:* measured in the theme tests.

Not in 0.2.1: anything in §12.

**As built (stage 6):**

- **Item 5 did not reproduce on 0.2.0.**  The search already found "Marrow, Solveig" and "MARROW,SOLVEIG", the fullest matches first; what the guide's faculty met was 0.1.0.  The rule as written above, every word or nothing, would have dropped "Marrow, S." from a search for "Solveig Marrow", which §7 and `design/own-page.md` §4 want listed together.  So matching stays any word, the most words first, and "Last, First" is held by tests.
- **Item 1 found a second place:** WordPress's shortcode pass reads attributes too, so a photo's description and a link's address could run a code on the live roster, not only after converting.  Both are written so they cannot, and so are a paper's links.
- **Item 8 is measured** in the four themes of stage 1c and in Twenty Twenty-Four and Twenty Twenty-Three, at 1300 and 390 pixels.  The other catalog themes are looked at on real sites.
- **Seen and left for later:** an alumna whose role already carries the year shows it twice ("PhD 2024 2024"); "Dr. Jane Doe" gets the tile "DD".  Both fixed in 0.2.2: the initials pass a title before the name and letters after it, and a role that already says exactly the years printed after it is not followed by them again, with the years' mark left empty so a copy still reads them back.  A role that says only one of two years keeps both.
- **A rule for every later version:** WordPress reads square-bracket codes in attributes too.  Any attribute printed from a person's words, a `title` or an `aria-label` included, goes through the same treatment as text and `alt` (`labmates_text`), and any address through `labmates_url`.  The security reviewer's read of 0.2.1 found none that skips them today.

## Decisions

**Made, 2026-12-06:**

1. **The name is Labmates.**  Unclaimed that day as a plugin and a theme on WordPress.org and as an npm package; no live trademark turned up in a quick search, which is not a register check.
2. **A person may have a page of their own.  Optional, per person, off by default.**  "Some want them, some don't."
3. **Editors and up manage people.**
4. **A person is never tied to a site login or a user.**  "That's key."
5. **The plain copy** (§10): he asked for a copy that can be read back in when the plugin returns.  It is kept always, not made on the way out, because a host's off-switch does not warn the plugin.

**Made, 2026-12-09:**

6. **Whether alumni show their photos is the site owner's choice.**  "i think alumni photos are an option we can allow.  i've seen some sites keep them and some not.  We can leave it to the site owner to pick."  The block has offered it since stage 1; §13 item 7 makes it findable.
7. **His own accounts carry it:** `atmarx` on WordPress.org, and on GitHub, where the public repository's commits are his.  "for github, let's use @atmarx unless there's a reason not to connect it up."  None was found: it is the author the hosting project's public tags already carry.
8. **The first public release is 0.2.0,** with the Papers block in it.

9. **The first thing made public is 0.2.1, not 0.2.0.**  "i'd rather go with our latest and greatest if we haven't pushed it live aleady."  Nothing had been: the public repository was empty and nothing had been submitted.  0.2.0 stays what our own sites ran first.

**Made, 2026-12-10:**

10. **No shortcode, so a Classic Editor site cannot place a roster.**  Compared with Team Members, this is the one thing a site could miss.  "Fair - we're looking to the future, not the past."  If it is ever asked for, it is a fixed `[labmates]` with no options, drawing what the page's block would.

**Open:**

- A person reading the code whole.  Every stage has been read by the security reviewer and the legal gate; neither is a person.
