# Labmates — the editing interface's contract with the server

What the editor interface uses, and nothing else.  Everything goes through WordPress's own REST routes (`/wp/v2/…`, `/batch/v1`), with the site's REST nonce as usual, except **two routes of our own** and no more: one read-only, which lists teachPress's authors for the papers picker (stage 3b, §5), and one that brings people in, from Team Members or from a page's plain copy (stages 4a and 4b, §6).  There are no AJAX actions or settings of our own; two parameters are added to core's person routes (`labmates_unfinished`, `labmates_keep_photo`).  The examples come from real requests against WordPress 7.1.5.  IDs are examples.

**Who may do any of it:** a user who may manage people, which by default means `edit_others_pages` (Editors, Administrators).  Anyone else gets core's `401`/`403` (`rest_forbidden`, `rest_cannot_create`, `rest_cannot_edit`, `rest_cannot_delete`, `block_cannot_read`).

**Strings in JSON are raw.**  Names, titles and messages are not HTML-escaped.  Escape them where you put them.  The drawing (`rendered`) is the only HTML, and it comes escaped.

## 1. The drawing

`GET /wp/v2/block-renderer/labmates/roster?context=edit&attributes[…]=…&post_id={page}` is core's block renderer.  The block's own attributes go in `attributes`; anything not in `block.json` is a `400`.

For a user who may manage people, the server draws **for editing**.  It decides this from who is asking and which route was called.  No attribute can turn it on.  Anyone else, and every page view, feed and plain copy, gets the public drawing.  If the editing-mode attributes below are missing, the drawing is not for editing.

| Mark | On | Meaning |
|---|---|---|
| `data-labmates-editing="1"` | the wrapper `div` | This drawing is for editing.  The wrapper is drawn even when the roster is empty (`<div class="wp-block-labmates-roster" data-labmates-editing="1" …></div>`). |
| `data-labmates-import="{n}"` | the wrapper | The roster has nobody in it and Team Members holds `n` people not yet brought in (§6).  The cue for "Found {n} people in Team Members.  [Bring them in]".  Absent when there is nobody to bring, and whenever the drawing has anyone in it. |
| `data-labmates-from-page="{n}"` | the wrapper | The page being drawn for (`post_id`) holds, in its own saved plain copy, `n` people who are not in this site's records and were never brought in (§6, "From a page's copy").  The cue for "Found {n} people on this page who are not in your records.  [Bring them in]".  Drawn whether or not the roster has anyone in it.  Absent with no `post_id`, and when there is nobody to bring. |
| `data-labmates-strangers="{n}"` | the wrapper | The page's saved content keeps a copy written elsewhere (§6, "A copy written elsewhere") naming `n` people this site's records lack.  The cue for "[Use your records instead]", and the count in "Found {n} people…" when present.  Absent when no copy is kept. |
| `data-labmates-as-was="{n}"` | the wrapper | Visitors are shown this page as it was before the plugin first ran here, and it shows `n` people who are not in the records.  The cue for "Visitors see this page as it was before Labmates arrived.  It shows {n} people who are not in your records." |
| `data-labmates-redraw="gave-up"` | the wrapper | The record that a redraw is needed (option `labmates_redraw_pending`) says it gave up after three goes: some page could not be brought up to date.  It is tried again on the next change to anyone. |
| `data-labmates-removal="missing"` | the wrapper | `removalPage` is unset, or not a published page.  This is the cue for the "Choose where someone can ask to be removed →" nudge.  It is absent once a published page is chosen. |
| `data-labmates-term="{term id}"` | each `section` | The section's term ID.  `0` on "Members" (people with no section).  Absent on Alumni, which is not a section. |
| `data-labmates-empty="1"` | a `section` | Nobody is in it.  It is drawn in editing mode only, as a heading and an empty `ul`. |
| `data-labmates-id="{post id}"` | each person `li` | The person's post ID.  Use it for every request about them. |
| `data-labmates-hidden="1"` | a person `li` | Hidden (any status but `publish`: `draft`, `pending`, `future`, `private`).  The first child is `<p class="labmates-person__hidden">Hidden</p>`, already translated. |
| `data-labmates-waiting="1"` | a person `li` | Published, but no record says they may be listed (see "Who is shown" below), so not on the public page.  The first child is `<p class="labmates-person__waiting">Waiting for their agreement</p>`, already translated.  Never together with `data-labmates-hidden`. |
| `data-labmates-photo-waiting="1"` | a person's `img` | Their photo, drawn for the editor only: no record names this picture, so the public page shows their initials. |

These data attributes are on the public page too, unchanged: `data-labmates-group` (section slug; `""` for Members, `alumni`), `data-labmates-person` (slug, which is **empty for a hidden person who was never shown**), `data-labmates-section`, `data-labmates-status` (`current`|`alumni`), `data-labmates-order` (`menu_order`), `data-labmates-field`.

Layouts in editing mode match the visitor's.  Empty sections, hidden people and people waiting never change which section counts as "first", and never change a section's count.

### Who is shown

The drawing decides, not the save (SPEC §6.20).  A person is on the public page, and in the plain copy, only if they are `publish` **and** a record says they may be listed; a photo is drawn only if a record names that very attachment, otherwise the person is drawn with initials as if they had none.  It does not matter how they were published: the REST refusals below are the friendly message, not the rule, so a save that fails half-way, the dashboard's own screen, a scheduled post going live, WP-CLI or another plugin can leave someone published and waiting, never shown.  A section, "Members" or Alumni whose only people are waiting is empty on the public page.

There are two kinds of record.  **Agreed**: written by `labmates_agreement` below.  **Already listed** (`how` is `carried` in meta): for people a site showed before the plugin, written only by the server-side function `labmates_record_already_listed( $person, $source, $entry, $photo = 0 )`, which the import (§6) calls.  It records what it was earned from: `$source` from a fixed list (`team-members` for now; anything else is refused) and `$entry`, which entry there, as exactly two whole numbers above 0, `array( team, place )`: the team's number in Team Members and the entry's place in it, counted from 1.  Anything else is refused.  It is stored as `"team:place"` (`labmates_listed_ok_entry`, a string since stage 4a).  No request can write it, and nothing renews it: a move or an undo writes nothing, and the tick replaces it.  Either kind shows the person.  The photo needs its own record naming that attachment: a carried record names the photo only when `$photo` is given and is their photo then; a photo changed afterwards is not drawn until `photo: true`.

Example (trimmed):

```
GET /wp/v2/block-renderer/labmates/roster?context=edit&attributes[sections][]=9
200 {"rendered": "<div class=\"wp-block-labmates-roster\" data-labmates-editing=\"1\" data-labmates-removal=\"missing\"><section class=\"labmates-section\" … data-labmates-group=\"example-section\" data-labmates-term=\"9\">…
<li class=\"labmates-person\" id=\"ada-example\" data-labmates-person=\"ada-example\" … data-labmates-order=\"0\" data-labmates-id=\"2838\">…
<li class=\"labmates-person\" data-labmates-person=\"\" … data-labmates-id=\"2839\" data-labmates-hidden=\"1\">\n<p class=\"labmates-person__hidden\">Hidden</p>…"}
```

### The block attribute `removalPage`

`removalPage` is an integer, a page ID, default `0`.  When it names a published page, the drawing ends with one line, which is also on the public page and in the plain copy:

```
<p class="labmates-removal">To be removed from this page, <a href="http://localhost:8888/contact-example/">ask here</a>.</p>
```

A missing, unpublished or non-page ID draws nothing.  Pick pages with core's `GET /wp/v2/pages?status=publish`.

## 2. A person: `/wp/v2/labmates_person`

Use core's fields: `title`, `excerpt` (the blurb), `status` (`publish` = shown, `draft` = hidden), `featured_media` (photo, `0` for none), `menu_order`, `labmates_section` (`[term id]`, exactly one), and `meta`:

`labmates_role`, `labmates_pronouns`, `labmates_email`, `labmates_show_email`, `labmates_year_joined`, `labmates_status` (`current`|`alumni`), `labmates_year_left`, `labmates_now_at`, `labmates_now_at_url`, `labmates_links` (`[{kind,url}]`; kinds: `website orcid google-scholar github gitlab linkedin researchgate bluesky mastodon`; a bare ORCID iD is accepted; anything that is not `http(s)` is dropped on save), `labmates_own_page` (boolean, see below), `labmates_papers` (see §5).

### `meta.labmates_own_page`: a page of their own (stage 3a)

"Give them a page of their own."  Off unless switched on.  Turning it **on** is refused unless, once the same request is written, the person has an **agreement** on record (`labmates_agreement.listed` with a `how`): a `carried` record is not enough.  Tick the agreement in the same request to do both at once.  A switch already on is never refused, and nothing turns it on but this field: not an import, not a biography.  The custom-fields box cannot write it.

| Error code (status 400) | When |
|---|---|
| `labmates_own_page_agreement_required` | `meta.labmates_own_page: true` sent for someone whose switch is off and who would not have an agreement on record after this request.  Message: "They need to have agreed to be listed first."  Checked before the listing rules below, and before anything is written. |

**Who has a page** is worked out each time, never stored: the switch is on **and** the person is shown (`publish` and a record, as below) **and** the record is an agreement.  Untick the agreement, hide them or bin them, and the page stops answering at once, with the switch left as it was.  The page's address is `/people/{slug}/` (the first word is translated, and a host changes it with the `labmates_page_base` filter); in the public drawing, and only there, the name of someone with a page is a link to it, `<h3 class="labmates-person__name" …><a href="…/people/{slug}/">Name</a></h3>`.  The plain copy never links it.  Every front-end way to reach a person who has no page answers as if they did not exist; WordPress's own preview is the exception, for whoever may edit them.  People are never in the site's search.

The meta keys `labmates_listed_ok*` and `labmates_photo_ok*` (`labmates_photo_ok_how` included) are readable but **never writable**: sending a changed value is a `403` (`rest_cannot_update`), and the dashboard's custom-fields box is refused the same way.  Use `labmates_agreement`.

Read with `?context=edit` to get the two fields below.  Each one runs queries, so a list should ask with `_fields`.  Create and update responses are in edit context already.

### `labmates_agreement` (edit context; writable)

| Property | Type | Writable | Notes |
|---|---|---|---|
| `listed` | boolean | yes | "They agreed to be listed here."  True only for an agreement, never for `carried`. |
| `how` | `in_person` \| `email` \| `writing` \| `""` | yes | Required when `listed` is true.  `""` when `carried`. |
| `carried` | boolean | no (ignored) | They were already listed before the plugin: shown, but nobody recorded that they agreed.  Say "Nobody has recorded that {name} agreed to be listed."  The next save that changes what is said about them asks for the tick, which replaces this record. |
| `carried_from` | `{source, entry}` \| `null` | no (ignored) | What a carried record was earned from: `{"source": "team-members", "entry": [team, place]}`.  `null` unless `carried`. |
| `listed_on`, `listed_by` | string | no (ignored) | When and who wrote the record, of either kind: stamped by the server when `listed` turns true or `how` changes, as ISO 8601 UTC and the user's display name (empty if the import ran with no user).  Empty when there is no record. |
| `photo` | boolean | yes | "They agreed to this photo being shown."  The agreement is for **the current photo**.  Choosing another photo makes this false again. |
| `photo_carried` | boolean | no (ignored) | The current photo was already shown with them before the plugin: drawn, but not an agreement.  Saving asks for `photo: true`. |
| `photo_on`, `photo_by` | string | no (ignored) | As above, for the photo's record. |

The rules are enforced on every REST create and update, **before anything is written**:

| Error code (status 400) | When |
|---|---|
| `labmates_listing_agreement_required` | The person would be published (`status` is or stays `publish` or `future`) without `listed: true` and a `how`.  This includes any save of someone `carried` or waiting: a carried person stays shown, and a waiting one stays off the page, but a save that changes what is said about them is refused until it carries the tick.  **A save that sends only `menu_order` and/or `labmates_section` for someone published is never refused**, so dragging always works; it shows nobody who was not shown. |
| `labmates_photo_agreement_required` | The person would be published with a photo and without `photo: true` for that photo (a `photo_carried` photo asks too). |
| `labmates_agreement_how_required` | `listed: true` was sent with no valid `how` and none on record.  Any status. |

A hidden person (`draft`) can be saved without either agreement.  **Unticking** (`listed: false`, or `photo: false` with a photo) is refused unless the same request also hides them (`status: "draft"`) or removes the photo.  Unticking clears the stamps.

```
POST /wp/v2/labmates_person  {"title":"Ada Example","status":"publish"}
400 {"code":"labmates_listing_agreement_required","message":"A person can be shown only once they have agreed to be listed.","data":{"status":400}}

POST /wp/v2/labmates_person  {"title":"Ada Example","status":"publish","labmates_section":[9],"labmates_agreement":{"listed":true,"how":"email"}}
201 {"id":2838,"status":"publish",
     "labmates_agreement":{"listed":true,"how":"email","carried":false,"listed_on":"2026-12-07T07:17:39+00:00","listed_by":"admin","photo":false,"photo_carried":false,"photo_on":"","photo_by":"","carried_from":null}, …}
```

### `labmates_photo` (edit context; read-only)

| Property | Type | Notes |
|---|---|---|
| `own` | boolean | The photo was uploaded for this person: its owner, which the server alone writes on the attachment, names them (SPEC §6.21).  The attachment's parent is not the proof.  If false and there is a photo, show "This picture was already in your library.  It will not be changed, or deleted with them." |
| `checked` | boolean | The photo was checked for location data. |
| `reason` | string | Why not: `no_photo`, `not_own` (from the library, untouched), `not_jpeg`, `io` (could not read or write), `unknown` (chosen while the plugin was off).  `""` when checked.  `attached` with `checked: true`: checked, but the file also carries something the strip does not cut and nobody looked at (content credentials, or a second picture or short video after the end of the picture).  That data is left in the file. |
| `on_delete` | object | What would happen to **the photo they have** if they were deleted for good: `deleted` (boolean), `reason` (`""`, `no_photo`, `not_own`, `in_use`), `used_by` (`[{id, title, type}]`, where it is still used **and the current user may read it**; `id` is `0` and `title` is `site_logo`/`site_icon` for a site setting), `others` (integer: places it is used that the current user may not read, counted and not named: "and 1 other place"). |

```
GET /wp/v2/labmates_person/2838?context=edit&_fields=labmates_photo
200 {"labmates_photo":{"own":false,"checked":false,"reason":"no_photo","on_delete":{"deleted":false,"reason":"no_photo","used_by":[],"others":0}}}
```

### `labmates_team_members` (edit context; read-only; since stage 4a-fix)

Whether someone brought in from Team Members is still there.  Deleting them here never reaches Team Members, so their entry, and any page placing the old team, stays.

| Property | Type | Notes |
|---|---|---|
| `still` | boolean | They were brought in from Team Members, their team still exists (in any status) and still holds an entry of the name they were brought in under.  `false` for anyone never imported, or read back from a page's copy. |
| `used_by` | array | `[{id, title, type}]`: each published page or post with no password that places that team, while the team is published, **that the current user may read**.  Empty when `still` is false. |
| `others` | integer | Such pages the current user may not read: counted, not named. |

```
GET /wp/v2/labmates_person/2841?context=edit&_fields=labmates_team_members
200 {"labmates_team_members":{"still":true,"used_by":[{"id":12,"title":"Our team","type":"page"}],"others":0}}
```

Where they came from is meta the server alone writes when the import makes them, shown or hidden: the key `labmates_tm_from`, `"team:place:hash"` (the hash as in [commands.md](commands.md), "What is remembered").  No request can write it, over REST or through `meta`.  The server-side function `labmates_team_members_still_listed( $person )` answers the same object, for code that needs it.

### `labmates_held` (edit context; read-only; single read only; since stage 4c)

Everything held about the person (SPEC §9, "Finding what is held about someone"), as a plain text file: `{file, text}`.  `file` is their name and today's date, as `ada-example-2026-12-07.txt`; `text` opens with whom it is about and "Send this only to the person it is about, at an address you already know is theirs.", then one `Label: value` line per item: every field, shown or not; where they stand; where they appear; every picture they own and one set as their photo that they do not own; the agreement records, naming whoever recorded them by display name only; and, for someone brought in, where from and whether they are still in Team Members.

It is worked out **only on a `GET` of one person**: the controller leaves it out of every list and of the answer to a save (`Labmates_People_Controller::get_fields_for_response()`), so a list read never computes it.  Like every person read, it needs the right to edit that person.  Ask for it alone with `_fields=labmates_held`.  The server-side function is `labmates_personal_data_text( $post )`; `labmates_personal_data( $post )` gives the items.

```
GET /wp/v2/labmates_person/2841?context=edit&_fields=title,labmates_held
200 {"title":{"raw":"Ada Example",…},"labmates_held":{"file":"ada-example-2026-12-07.txt","text":"What this site holds about Ada Example\n…"}}
```

The People list's "Download what is held about them" reads this and makes the file in the browser (`src/people-list/`).  WordPress's own Tools → Export and Erase Personal Data use the same record: an exporter and an eraser named "People (Labmates)", matching the stored email address exactly, trimmed and in any case.  One match: exported, or deleted for good through `DELETE …?force=true` as below.  Two or more: neither.  None: a line saying people can be listed without an address.

### A photo uploaded in the form, and the unfinished person

A picture uploaded for a person is never loose (SPEC §6.22).  Upload with core: `POST /wp/v2/media`, always with `post` = the person's ID.  That upload is given them as its owner by the server, on create only, when the uploader may edit the person (core refuses the upload otherwise).  Setting `post` on an existing picture (`POST /wp/v2/media/{id}`), or the dashboard's own form changing its parent, sets no owner.  Set the description with `alt_text`, on upload or afterwards with `POST /wp/v2/media/{id}`.

**Someone new is saved before their picture is uploaded**, unfinished, at the moment the first photo is on its way and not before (opening and cancelling the form writes nothing):

```
POST /wp/v2/labmates_person  {"labmates_unfinished":true}
201 {"id":2841,"status":"auto-draft","title":{"raw":"Unfinished", …}, …}
POST /wp/v2/media  (file, post=2841)
201 {"id":55,"post":2841, …}
```

`labmates_unfinished` (boolean, create only) saves them with WordPress's own `auto-draft` status and a stand-in title, and the server stamps them with `_labmates_unfinished`, the time they were started.  The timestamp is the server's alone: no request, `meta` field or custom-fields box can write or read it, and the first save that gives them a real status removes it.  An unfinished person is seen nowhere: not on a page, not in a copy, not in the editing drawing, not in `labmates_people` counts, and not in a list that names its statuses (`status=publish,draft,pending,future,private`).  Then:

- **Save** is an ordinary save of that ID (`POST /wp/v2/labmates_person/2841` with `title`, `status`, `featured_media`, `menu_order`, …), with every agreement rule as for anyone.
- **Cancel** (or "Discard what you typed?" → Discard) is `DELETE /wp/v2/labmates_person/2841?force=true`, which takes every picture uploaded for them (below).
- **Save, when they are gone** (swept, or deleted elsewhere): the update answers `404` or `410`.  The form then creates the person afresh from what was typed, without the photo (and without the photo agreement), and says once: "The photo was not kept.  Choose it again."
- **Left behind** (the tab closed): the plugin's scheduled sweep (`labmates_sweep_unfinished`, booked a day after each start) deletes for good a person only if all hold: the timestamp is there, it is at least 24 hours old, they are still `auto-draft`, and there is no record of either kind about them.  Their pictures go with them.  An `auto-draft` of ours without the timestamp (the dashboard's own "Add new" makes one) is left to WordPress's own seven-day cleanup, which takes their pictures the same way.

**Cleaned when it arrives.**  Every file of a picture uploaded for a person has its EXIF, XMP and IPTC blocks cut by the time the upload's `201` comes back, whether or not it is ever chosen: on every write of its metadata (so also each size as it is made, core's `post-process` retry, and an edit in the image editor), current photo or not.  WordPress reads the file's notes and turns the full picture upright before its first write; the original's orientation is noted before its tag goes, so each size core makes from the original is turned upright too.

**What WordPress copied out of the file.**  For a picture uploaded for a person, `media_details.image_meta` keeps `credit` and `copyright` (and the camera fields and `orientation` as core wrote them), and has `caption`, `title` and `alt` emptied to `""` and `keywords` to `[]`.  The picture's own title is never the file's: it falls back to the file's name.  Its caption is never the file's, and its alt text is only what is sent as `alt_text`.  A picture already in the library keeps everything core copied.

**Closed until drawn.**  To anyone who may not edit the person, a picture uploaded for them is reachable through WordPress only while a record lets that very picture be drawn (they are shown, and their photo agreement names it): otherwise `GET /wp/v2/media/{id}` is `404 rest_post_invalid_id`, it is left out of `GET /wp/v2/media` (with `parent`, `include` and `search` too), its attachment page is a 404 and it has no oEmbed.  A replaced or never-chosen picture of theirs is closed the same way.  The file's own address is the web server's.

### Removing (bin) and bringing back

```
DELETE /wp/v2/labmates_person/2838
200 {"id":2838,"status":"trash", …}          ← the person, edit context; the photo is never touched
POST   /wp/v2/labmates_person/2838  {"status":"publish"}
200 {"id":2838,"slug":"ada-example","status":"publish"}
```

The undo is a save with the status they had before.  Our controller takes them out of the bin first, the way WordPress does (their address loses `__trashed`), so this needs no route of its own.  `"draft"` always works.

**Putting someone back exactly as they were is not refused for want of the agreement.**  It shows them only if they have a record, as ever.  A save of a person in the bin that sends `status` and nothing else (beyond `id`, `context`, `_locale`, `_fields`), where `status` is the one core recorded when they were binned (`_wp_trash_meta_status`), goes through without the tick: it says nothing new about them.  This is what lets Undo work for someone `carried` or waiting.  It cannot show someone who was hidden when binned (their recorded status is `draft`, so `publish` is judged by the ordinary rules), and it cannot carry any other field in: send anything else with it and the ordinary rules apply to the whole save.

```
DELETE /wp/v2/labmates_person/2840                         ← carried: shown, no agreement on record
POST   /wp/v2/labmates_person/2840  {"status":"publish"}
200 {"id":2840,"status":"publish", …}
POST   /wp/v2/labmates_person/2840  {"status":"publish","menu_order":3}   ← while in the bin
400 {"code":"labmates_listing_agreement_required", …}
```

### Deleting for good

`DELETE /wp/v2/labmates_person/{id}?force=true`, with the optional `labmates_keep_photo` (boolean, default `false`; anything else is a `400 rest_invalid_param`).  The response adds `labmates_photo_fate`:

| `outcome` | Meaning |
|---|---|
| `deleted` | The photo and all its files are gone. |
| `kept_by_choice` | `labmates_keep_photo: true`. |
| `kept_by_site` | A site's own filter kept it. |
| `in_use` | It is still used; `used_by` names where the current user may read (`[{id,title,type}]`), `others` counts the rest. |
| `not_own` | It was a library picture, never theirs.  Kept. |
| `no_photo` | They had none. |

`outcome` is about the photo they have.  `spares` is about every other picture uploaded for them (one replaced, or uploaded and never chosen): `deleted` lists the IDs that went with them, `kept` lists each one something else is found using, as `{photo, used_by, others}`, and it is kept and loses its owner.  `labmates_keep_photo` does not apply to spares.

```
DELETE /wp/v2/labmates_person/2838?force=true&labmates_keep_photo=true
200 {"deleted":true,"previous":{…},"labmates_photo_fate":{"photo":0,"outcome":"no_photo","used_by":[],"others":0,"spares":{"deleted":[],"kept":[]}}}
```

The response also adds `labmates_team_members`, as the field above, read before the deletion: "They are also still in Team Members.  Remove them there too, or they may still be shown.  They are still shown on *Our team*."  The dialog words it from the person's own field; the notice after, from this.

Use `labmates_photo.on_delete` from the person, read before deleting, to word the dialog ("Their photo is also on *About the lab*.  It will be kept.", or "… on *About the lab* and 1 other place.").  A picture that is kept loses the mark naming the deleted person.

## 3. Moving: plain saves

Each move below is **one request** (proven in `tests/phpunit/test-rest-editing.php`).  The agreement rules apply to every save of a shown person.

Move to alumni:
```
POST /wp/v2/labmates_person/2838  {"meta":{"labmates_status":"alumni","labmates_year_left":2026,"labmates_now_at":"Assistant Professor, Somewhere","labmates_now_at_url":"https://example.org/","labmates_role":"PhD 2026"}}
```
Its undo sends back the same five keys as they were before (read them first with `context=edit`).  Bring back is `{"meta":{"labmates_status":"current"}}`, plus anything else you want restored.

Move to another section, at a place:
```
POST /wp/v2/labmates_person/2838  {"labmates_section":[12],"menu_order":15}
```
People are ordered by `menu_order`, then by name.  The editor spaces the numbers 1024 apart, so that a move is normally one save, of the person moved, with a number between their new neighbours'; someone new goes 1024 after the last of their section.  When there is no whole number between the neighbours, it renumbers the section 1024, 2048, … first, in an order that leaves the section in its present order if it stops part-way (`src/roster/moves.js`), and sends the move last.  Send the saves as a batch:
```
POST /batch/v1  {"validation":"require-all-validate","requests":[{"method":"POST","path":"/wp/v2/labmates_person/31","body":{"menu_order":1}},{"method":"POST","path":"/wp/v2/labmates_person/2838","body":{"menu_order":2}}]}
207 {"responses":[{"status":200,…},{"status":200,…}]}
```
`/batch/v1` takes up to 25 requests.  More are sent as more than one batch, which are not all or nothing together.

## 4. Sections: `/wp/v2/labmates_section`

Use core's term fields `name` and `slug`, and `meta.labmates_order` (integer) and `meta.labmates_layout` (`auto`|`feature`|`cards`|`compact`|`list`; anything else is a `400`).  Our field is `labmates_people` (read-only integer): how many people are in the section, shown, hidden, former members or in the bin.  It counts the bin because a binned person brought back returns to their section, so a section with anyone in the bin cannot be deleted; the editor words it so ("Move its 4 people first, including any you removed in the last 30 days.").

```
POST /wp/v2/labmates_section  {"name":"Visiting Scholars","meta":{"labmates_order":7,"labmates_layout":"compact"}}
201 {"id":12,"name":"Visiting Scholars", …,"meta":{"labmates_order":7,"labmates_layout":"compact"},"labmates_people":0}

GET /wp/v2/labmates_section/9?context=edit&_fields=id,name,meta,labmates_people
200 {"id":9,"name":"Example Section","meta":{"labmates_order":0,"labmates_layout":"auto"},"labmates_people":2}
```

Rename, reorder and change layout with `POST /wp/v2/labmates_section/{id}`.  Delete with `DELETE /wp/v2/labmates_section/{id}?force=true`.  Without `force`, core answers `501 rest_trash_not_supported`.

```
DELETE /wp/v2/labmates_section/9?force=true
409 {"code":"labmates_section_not_empty","message":"Move this section's people first.","data":{"status":409,"people":2}}
```

## 5. Their papers: teachPress (stage 3b)

teachPress is another plugin.  We read it and never write to it.  Everything in this section exists only while teachPress is **ready**: active, with the very class methods we call (`labmates_teachpress_ready()` in `includes/teachpress.php`, the one file that names teachPress).  When it is not, the route below is not there (`404 rest_no_route`), `labmates_papers_gone` is `null`, the form offers no picker, and no papers are drawn.  The stored spellings wait, untouched.

### `meta.labmates_papers`: which spellings are this person

teachPress treats each spelling of a name as a different author, so a person is joined to a list of them: `[{author, name}]`, the author's number in teachPress and the name as picked.  Editors and up, on the person's own route, like any meta.  Validated on the way in, and anything else is a `400 rest_invalid_param`:

| Rule | |
|---|---|
| At most 20 pairs | `maxItems` |
| `author` a whole number, 1 or more | not `"12"`, not `1.5`, not `0` |
| `name` plain text, at most 200 characters | cleaned as text |
| Both, and nothing else | `count`, `url` or any other property is refused |

Send the whole list each time; an empty list unjoins them.  The stored number is never trusted on its own: **a pair counts only while teachPress has an author with that number and that exact name.**  Re-importing teachPress renumbers its authors, so a number can come to mean someone else; then the pair shows nothing (never the other person's papers) and is listed in `labmates_papers_gone`.  Nothing is rewritten or removed on its own.

```
POST /wp/v2/labmates_person/2838  {"meta":{"labmates_papers":[{"author":3,"name":"Jane Smith"},{"author":9,"name":"Smith, J."}]}}
200 {…,"meta":{…,"labmates_papers":[{"author":3,"name":"Jane Smith"},{"author":9,"name":"Smith, J."}]}}
```

### `labmates_papers_gone` (edit context; read-only)

The stored pairs teachPress no longer has, `[{author, name}]`; `[]` when all still match (or when teachPress could be asked nothing); **`null` when teachPress is not ready**, which is the form's cue not to offer the picker.  Say, for each: "*Smith, J.* is no longer in teachPress.  Search again to find them."

### `GET /labmates/v1/authors?search={text}`

The picker's search.  Read-only.  **Refused to anyone who may not manage people**, the same capability as the people routes (`401` signed out, `403 rest_forbidden` otherwise).  Not there at all when teachPress is not ready (`404`).

- `search`: a string of at most 100 characters (longer is a `400`).  Empty, or only one-letter words, answers `[]`.
- Answers at most **20** authors, each `{id, name, count}` and nothing else: `id` teachPress's author number, `name` the name as plain text (teachPress stores entities; they are decoded), `count` how many papers teachPress counts them on (as author or editor).
- Matching is ours, not teachPress's: the text is never handed to teachPress.  An author matches when their name holds any word typed (two letters or more), ignoring case and accents, so "Jane Smith" finds "Smith, J." too.  Ordered by how many words matched, then by count, then by name.

```
GET /labmates/v1/authors?search=Jane%20Smith
200 [{"id":3,"name":"Jane Smith","count":14},{"id":9,"name":"Smith, J.","count":3},{"id":21,"name":"J. A. Smith","count":1}]
```

Store `{author: id, name}` from an answer as it is; `count` is for showing only.

### What is drawn

Laid out by us, never through teachPress's shortcodes.  Everything from teachPress is text: titles, author lists and venues are escaped; a title links only to an `http`/`https` address, or else to `https://doi.org/…` when the DOI has a DOI's shape.

- **Their own page**: after the biography, `<section class="labmates-papers">` with an `h2` "Papers", then an `h3` per year, newest first, each paper once however many of their spellings it carries.  At most 300; past that, one line: "The latest 300 of 340 papers are shown here."
- **The Feature layout**, in the public drawing only: an `h{name+1}` "Recent papers" and the latest three, then "All 64 papers" linking to their page if they have one.  Not in Cards, Compact or List, not in the editing drawing, and **never in the plain copy**: teachPress's papers change without telling us, and a copy of them would go stale silently.
- Only for someone who is drawn: the papers ride inside the drawing of a person (§1, "Who is shown").

If teachPress throws, warns, fails a query or answers in a shape we do not know, the papers are simply not there, and the route answers `[]`.

## 6. Bringing people in from Team Members (stage 4a)

Team Members is another plugin; sites move from it to this one.  Its data is read through WordPress's own functions and never written, whether or not Team Members is running.  The rules for who arrives shown are SPEC §8, 1 to 7; what counts as "on a public page" is written down in `includes/team-members.php`, the one file that names Team Members' things.  The same import runs from the command line: [docs/commands.md](commands.md).

### `POST /labmates/v1/import`

- **Who:** whoever may manage people; with WordPress's REST nonce, as any signed-in write.  A visitor gets `401`, a Subscriber or Author `403` (`rest_forbidden`).
- **Always there** (since stage 4b).  Any page may hold a copy, and asking on every request whether one does would cost a search of every page.  With nothing to bring it answers an empty list.
- **Takes** two parameters.  `dry` (boolean, default `false`): say what would happen and write nothing.  `page` (whole number, 1 or more): bring in from that page's copy instead of from Team Members (below).  Anything else is ignored; a `dry` that is not a boolean or a `page` that is not a whole number is a `400`.
- **Given a `page`**, the caller must also be able to edit that page (`edit_post`); otherwise `403 rest_forbidden`, which is also the answer for a number that is no post at all.  A post that cannot hold the roster (a person, a picture) is `400 labmates_not_a_page`.  A page with no roster in it answers an empty list.
- **Who arrives shown** (SPEC §8, rule 1, and since stage 4a-fix): someone in a published team placed by its code in a published post or page with no password, where **the team's author may manage people and at least one placing page's author may too**, asked as the import runs (an author since deleted or demoted does not count).  A code inside an HTML comment, a block's delimiters among them, is not a placement.  And never on a later pass: once a team has been brought in whole (a run ended with none of its entries waiting), anyone new in it arrives hidden, in `later`.
- **Brings in at most 100 people a call.**  `more` says how many still wait; call again to continue.  Nobody already brought in is brought in again, even after they are deleted for good.
- **Answers** the closing list.  Names are plain text; escape them where you put them.

```
POST /labmates/v1/import
200 {
  "dry": false,
  "from": "team-members",
  "partial": false,
  "shown":   ["Ines Okonkwo-Hale", "Tobiah Marchetti", "Wren Abernathy-Soto"],
  "hidden":  ["Pell Ostrander", "Quilla Vantongeren"],
  "later":   [],
  "taken":   [{"person": "Ines Okonkwo-Hale", "picture": "team-photo-old.jpg", "address": "", "checked": true}],
  "left":    [{"person": "Tobiah Marchetti", "picture": "library-picture.png", "address": "", "checked": false}],
  "missing": [{"person": "Wren Abernathy-Soto", "picture": "", "address": "https://elsewhere.example/wren.jpg", "checked": false}],
  "skipped": [{"team": "Visiting Scholars", "place": 4, "why": "no_name"}],
  "placed":   ["Visiting Scholars: Our team"],
  "shown_on": ["Visiting Scholars: Our team"],
  "more": 0,
  "words": [{"title": "Shown, with no agreement recorded", "note": "They were on a public page before.  …", "items": ["Ines Okonkwo-Hale", …]}, …]
}
```

| Key | Meaning |
|---|---|
| `shown` | Brought in shown, on an "already listed" record: nobody has recorded that they agreed.  In the People list they read "Shown · No agreement recorded" until someone ticks the box. |
| `hidden` | Brought in hidden, with nothing recorded: the server could not see that they were on a public page put there by someone who may manage people. |
| `later` | Brought in hidden, with nothing recorded, because their team had already been brought in whole: added or renamed in Team Members since, and not to be told from someone deleted here. |
| `taken` | Pictures uploaded while editing the very team (the picture's parent), from a team whose people arrive shown, that nothing else on the site was found using and nobody else has: now owned by them and cleaned as an upload is (§2).  `checked` is false for one that is not a JPEG. |
| `left` | Every other picture found: set as their photo and not touched, byte for byte and field for field.  A typed address is never enough.  They may still carry the place they were taken. |
| `placed` | "Team: page" for every published page or post placing each team, whoever wrote it: the old team is still on them.  Take it off each, then delete the team in Team Members. |
| `shown_on` | "Team: page" for each team whose people arrived shown this run, naming the pages that earned it. |
| `missing` | Photo addresses not found in this site's media library, or not pictures.  Nothing is fetched. |
| `skipped` | Entries not brought in: `no_name`, `unreadable` (not an entry at all), or `unsaved` (WordPress refused to save them; nothing is remembered, so the next run tries again). |
| `words` | The same, in the editor's words, part by part, already translated: `title`, `note`, `items`.  A part with nobody in it is left out.  The dialog shows these. |

### From a page's copy (stage 4b)

`POST /labmates/v1/import` with `{"page": 42}` reads the plain copy in that page's saved content (only inside our own block; `data-labmates-*` attributes anywhere else are not read) and brings in everyone it names who is not in this site's records.  SPEC §8, rule 2: **everyone arrives hidden, with no record of either kind**, and nothing in the request can change that.

- **Who is "in the records".**  The copy gives each person their slug (address) on the site that wrote it.  That proves nothing here.  Someone counts as present only if a person exists here with that address **and** the same name, in any status, the bin included.  Anyone else is absent and is brought in as someone new.  Nobody present is ever changed, and nothing named by a number in a copy (a person, a picture) is touched because the copy named it.
- **What comes across** is what the copy showed: name, role, pronouns, blurb, links, section (one of ours with the same name, else a new one), order, and for former members the alumni line (years, where they are now).  An email address only if the copy showed one and it is a valid address exactly as written; stored and not shown.  No page of their own.  Everything is cleaned as the Team Members import cleans it, to the same lengths.
- **Photos are never taken as theirs.**  A picture found in this site's media library (by the picture's number only when the copy's address is one of that picture's own files, else by its address) is set as their photo and left byte for byte and field for field: no owner set, no cleaning, and deleting them for good leaves it.  It is listed under "Photos left as they were".  The search for other uses cannot see a theme setting, a widget or another plugin's field, and a copy is whatever somebody typed, so any picture's address can be put in one.  Not found means no photo, and the list says so.  Nothing is fetched.
- **Twice makes nobody twice, and deleted stays deleted**, by the same memory as Team Members (`docs/commands.md`), with its own source word: the hash is the HMAC of `copy`, the name as brought in (lower case) and which of that name in the page's copy it is.  Not the page: the same person in two pages' copies is one person.  A Team Members entry and a copy entry of the same name are two.
- **A copy not read whole** (a hand-edit the HTML reader stops at): who was read before that point is brought in, and the list says the page was not read to the end.
- At most 100 a call, as above.

The answer is the same shape, with `from` set to `"page"` (`"team-members"` otherwise), `partial` true when the page was not read to the end, `shown` always empty, and the words in the copy's own terms: everyone hidden and why, once what a page never holds, the photos (left or not found; `taken` is always empty), and whether it was read whole.

### A copy written elsewhere (stage 4b-fix)

Every copy this site writes carries `data-labmates-site="{signature}"` on its outer `div`: the first 16 hex characters of an HMAC-SHA256 of the site's stored `home` address, keyed with its `auth` salt.  It is not a secret and nothing rests on it.  A copy without this site's signature was written elsewhere (or typed).  **A redraw of any kind leaves such a copy byte for byte as it is while it names anyone the records lack** ("Who is in the records", above), and the editor offers it.  It becomes ours (redrawn, signed) when it names nobody the records lack; when an import from that page brings everyone in and leaves none waiting (read whole, nothing over the 100, nothing that failed to save); or on `{"page": 42, "records": true}`, which brings nobody in and redraws that page's copies from the records at once, dropping whoever the records lack.  It answers `{"dry":false,"page":42,"records":true}`.  The same permission as any import from a page.

**Removal still wins.**  When a person is hidden, binned or deleted for good, their name (folded to lower case, hashed) goes into the record that a redraw is needed, and any copy from elsewhere that names someone of that name is redrawn in that redraw, strangers and all.  The name stays in the record until a redraw finishes cleanly, so a retry after a failed write still wins.  While any such name is in that record, no page is shown as it was.

**Shown as it was.**  The plugin's first run on a site (no `labmates_first_run` option, and no sections seeded before) takes a snapshot: each page then holding a copy from elsewhere that names people the records lack, with the SHA-256 of each such block's stored content.  While a page is in that snapshot and its block's content still has that digest, a visitor is given the content itself in place of the live roster, followed by this site's removal line when `removalPage` is set.  Anything without the signature that arrives later gets the live roster; its copy is kept all the same.

The People screen lists both kinds of page above its list (`labmates_elsewhere_lists()`), from what the last redraw kept; it reads no copy.  The options this adds are named by `labmates_elsewhere_options()`, for the uninstall.

## Error codes of our own, all in one place

| Code | Status | Route |
|---|---|---|
| `labmates_listing_agreement_required` | 400 | person create/update |
| `labmates_photo_agreement_required` | 400 | person create/update |
| `labmates_agreement_how_required` | 400 | person create/update |
| `labmates_section_not_empty` | 409 | section delete; `data.people` is the count |
| `rest_forbidden` | 401/403 | reading people or sections, or either route of our own, without the right |
| `rest_no_route` | 404 | the authors route while teachPress is not ready |
| `labmates_not_a_page` | 400 | the import route, given a `page` that is not content able to hold the roster (a person, a picture) |
