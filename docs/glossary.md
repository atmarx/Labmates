# Glossary

The words the code uses, one line each.  Where a stored name says something different, it is listed at the end with what it holds.

## People and their records

- **person**: a `labmates_person` post, one member of the lab, current or former.
- **section**: a `labmates_section` term.  A person has at most one.
- **Members**: the heading for people with no section.
- **alumni**: people whose `labmates_status` is `alumni`, the former members.
- **record**: what lets a person, or their photo, be shown.  There are two kinds, agreed and carried.
- **agreed**: a record an editor made by ticking the box in the form, with how, when and by whom.
- **carried**: a record that someone was already listed before the plugin came.  Only the import writes one (`labmates_record_already_listed()`), and it is not consent.
- **listing basis**: which kind of record lets someone be listed.  `labmates_listing_basis()` gives `agreed`, `carried` or `''`.
- **tick**: the consent checkbox in the form.
- **shown**: published, with a record, so the drawing shows them (`labmates_may_show()`).
- **hidden**: not published.
- **waiting**: published with no record, so not shown.  The page says "Waiting for their agreement".
- **unagreed**: the status tag for someone shown on a carried record alone.
- **remove**: hide or bin someone.  It takes them off every page at once.
- **bin**: WordPress's trash.  **Delete for good** is permanent.
- **unfinished**: a person the form made as an auto-draft so a photo could be uploaded for them.  The time is in `_labmates_unfinished`.
- **sweep**: the scheduled job that deletes unfinished people a day after they were started.
- **status tags**: where a person stands on the People list: binned, hidden, waiting, alumni or shown, then unagreed and page (`labmates_status_tags()`).
- **own page**: a person's public page, when the switch is on and they are shown on an agreed record (`labmates_has_page()`).
- **home**: the oldest page holding a roster that shows a person, for "Everyone at …" on their own page.
- **door**: any way WordPress lets a visitor reach a post: its address, feeds, search, the sitemap, oEmbed.
- **personal data**: everything stored about a person, as one record (`labmates_personal_data()`).  The download, the exporter and the eraser all print it.

## The drawing and the copy

- **roster**: the `labmates/roster` block, and the people it draws.
- **drawing**: the server's HTML for a roster (draw.php).  The live page and the copy use the same one.
- **editing mode**: the drawing made for a manager in the editor, with extra data attributes (`labmates_editing()`).
- **data attributes**: the `data-labmates-*` attributes on the drawing.  A copy is read back from them, and the editor acts on them ([editing-api.md](editing-api.md) §1).
- **copy, plain copy**: the roster as plain HTML, written by the server inside the block in the page's own content, so the page still reads with the plugin off.
- **redraw**: rewriting every copy straight into the database rows (`labmates_redraw_copies()`).
- **queued**: a redraw asked for at the end of this request.  Memory only (`labmates_redraw_this_request()`).
- **needed**: a redraw recorded in the database, so it survives a request that dies (`labmates_redraw_needed()`).
- **redraw token**: a value rewritten with every recorded change, so a redraw that began earlier does not clear the record of a newer change.
- **retry**: the scheduled event booked when a redraw is needed and only a visitor is there to notice.
- **gave up**: three redraws in a row missed a page.  They stop until the next change.
- **signature**: this site's short HMAC on every copy it writes, in `data-labmates-site` (`labmates_site_signature()`).
- **written elsewhere, foreign**: a copy without this site's signature: another site's export, a restored page, a block typed by hand.
- **stranger**: someone a copy names who is not in this site's records (`labmates_known_people()`).
- **kept**: a foreign copy a redraw leaves as it is, because it names strangers (`labmates_strangers_to_keep()`).
- **first-run snapshot**: the pages that held a foreign copy naming strangers when the plugin first ran here, with each block's digest and how many strangers it named.
- **as it was**: a page in the first-run snapshot, still unchanged, shown to visitors from its stored copy (`labmates_first_run_copy_html()`).
- **reset from the records**: an editor's choice to redraw a page's copy from the records, whoever it names (`labmates_reset_copy_from_records()`).
- **dropped**: strangers taken out of a copy because a removal forced it to be redrawn.
- **removal key**: a removed person's name, lower-cased and hashed, kept with the needed redraw until it has finished.

## Photos

- **photo**: a person's featured image.
- **owner**: the person a picture was uploaded for, written by the server alone (`labmates_photo_owner()`).  Only a picture a person owns is ever changed or deleted.
- **library picture**: one chosen from the media library.  It is never changed (reason `not_own`).
- **spares**: a person's other owned pictures, besides the one set as their photo.
- **other uses**: everywhere else a picture is found in use (`labmates_photo_other_uses()`).  **Featuring** is narrower: posts using it as their featured image (`labmates_posts_featuring()`).
- **fate**: what deleting a person for good does to their photo, and why (`labmates_photo_removal()`).
- **strip**: cutting the EXIF, XMP and IPTC blocks (APP1 and APP13) out of every JPEG file of an owned picture.
- **check**: what the strip could vouch for: checked; checked but carrying extra data, such as a short video or content credentials; `io`; or `not_jpeg`.
- **photo status**: the form's view of a photo: owned or not, checked or not and why, and its fate.
- **notes, embedded metadata**: text in a file's EXIF and IPTC blocks that WordPress copies into the picture's own fields (image-metadata.php clears it).
- **blocked**: an owned picture the current user may not edit, which no record lets be drawn.  WordPress's media routes act as if it were not there (photo-access.php).

## The import

- **import, bring in**: making people from Team Members, or from a page's copy.
- **Team Members, tm, tmm**: the plugin imported from.  `tmm` is its post type.
- **candidates**: entries not yet brought in (`labmates_import_candidates()`, `labmates_copy_candidates()`).
- **memory**: what the import remembers: a key, the hash of each entry brought in, and the teams brought in whole.
- **hash**: an entry's keyed hash in the memory (`labmates_import_hash()`).
- **team:place**: a team's post ID and an entry's position in it, counted from 1.
- **later**: someone new in a team already brought in whole.  They arrive hidden.
- **closing list, words**: what an import did, and the same in an editor's words.
- **may claim**: whether the import may make a picture someone's own.
- **ceiling**: at most 100 people a run (`LABMATES_IMPORT_CEILING`).
- **GAP**: the spacing between people's `menu_order` values, 1024 (`LABMATES_ORDER_GAP`, and `GAP` in moves.js).
- **rule N, rule A**: the numbered rules in SPEC §8.  Rule A says who in a copy counts as in the records.
- **stay behind**: people and files left out when a site is copied away (`wp labmates stay-behind`).

## Papers

- **spelling**: one teachPress author: a number and a name.
- **picked spellings**: the spellings chosen for a person (`labmates_picked_spellings()`).
- **gone**: picked spellings teachPress no longer has.

## Stored names that keep their old words

Live sites hold these, or other code may read them, so they are never renamed.  The code reaches the misleading ones through a constant or a comment that says what they hold.

| Name | Kind | What it holds |
|---|---|---|
| `labmates_redraw_pending` | option | The record that a redraw is needed: failures so far, whether it gave up, removal keys.  `LABMATES_REDRAW_NEEDED_OPTION`. |
| `labmates_redraw_mark` | option | The redraw token.  `LABMATES_REDRAW_TOKEN_OPTION`. |
| `labmates_redraw_owed` | scheduled event | The retry of a needed redraw.  `LABMATES_REDRAW_RETRY_EVENT`. |
| `labmates_sweep_unfinished` | scheduled event | The sweep of unfinished people. |
| `labmates_first_run` | option | The first-run snapshot: page, then block digest, then how many strangers.  A map, not a flag.  `LABMATES_FIRST_RUN_OPTION`. |
| `labmates_adopted` | option | Pages to reset from the records at the next redraw.  `LABMATES_RESET_PAGES_OPTION`. |
| `labmates_foreign` | option | Pages keeping a foreign copy, with their stranger counts, for the People screen. |
| `labmates_dropped`, `labmates_removed_lately` | options | What to say, once, after a removal. |
| `labmates_imported` | option | The import's memory: `key`, `seen`, `done`. |
| `labmates_sections_seeded` | option | The default sections were made. |
| `labmates_rewrite` | option | The version and address the rewrite rules were last flushed for. |
| `labmates_tm_from` | person meta | Where someone came from in Team Members: `team:place:hash`. |
| `labmates_listed_ok`, `_how`, `_date`, `_by`, `_source`, `_entry` | person meta | The listing record.  `_how` is `in_person`, `email`, `writing`, or `carried`. |
| `labmates_photo_ok`, `_how`, `_date`, `_by` | person meta | The photo record, naming the picture's ID. |
| `labmates_papers` | person meta | The picked spellings. |
| `_labmates_unfinished` | person meta | When the form started an unfinished person. |
| `_labmates_photo_owner` | attachment meta | The picture's owner. |
| `_labmates_photo_check` | attachment meta | The check: `checked`, `attached` (checked, but it carries extra data; nothing to do with WordPress attachments; `LABMATES_PHOTO_HAS_EXTRA`), `io` or `not_jpeg`. |
| `_labmates_orientation` | attachment meta | The original's EXIF orientation, saved before the strip. |
| `labmates_photo` | REST field | The photo status. |
| `labmates_photo_fate` | REST field, on delete | The photo's fate after deleting for good. |
| `labmates_held` | REST field | The personal-data download.  Also the People list's row action and its `data-labmates-held` button. |
| `labmates_held_read` | action | Fires when a personal-data record is read. |
| `labmates_standing` | list column and query argument | The People list's status tags. |
| `data-labmates-site` | data attribute | The signature. |
| `data-labmates-waiting`, `data-labmates-photo-waiting` | data attributes | A person, or a photo, waiting for a record. |
| `data-labmates-import` | data attribute | Team Members candidates, on an empty roster. |
| `data-labmates-from-page` | data attribute | Candidates in this page's copy (`copyCandidates` in the editor). |
| `data-labmates-strangers` | data attribute | Strangers in copies this page keeps (`keptStrangers`). |
| `data-labmates-as-was` | data attribute | The same, while visitors see the page as it was (`firstRunStrangers`). |
