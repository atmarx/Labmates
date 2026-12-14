# Labmates — commands for a hosting team

Two WP-CLI commands, registered only when WP-CLI is running.  `wp help labmates import` and `wp help labmates stay-behind` say the same as below.

## `wp labmates import [--dry-run] [--format=<text|json>] [--page=<id>] [--again=<team:place>]`

Brings people in from Team Members, exactly as the empty roster's "Bring them in" button does (the same function), and prints the same closing list ([editing-api.md §6](editing-api.md)).

- **Who arrives shown.**  Only someone in a published team placed by `[tmm name="…"]` in a published post or page with no password, where the team's author may manage people and so does the author of at least one such page, asked as the import runs.  A code inside an HTML comment does not count.  Once a team has been brought in whole, anyone new in it arrives hidden (below).  They are recorded as "already listed": nobody has recorded that they agreed.  Everyone else arrives hidden with nothing recorded.  The rule, and every placement that does not count, is written down in `includes/team-members.php`.
- **At most 100 people a run.**  The list says how many more wait; run it again to continue.
- **Twice makes nobody twice.**  An entry brought in once is not brought in again, even after the person is deleted for good: they may have asked to be removed.  What is remembered is a keyed hash per entry, not a name (below).
- **`--dry-run` writes nothing at all**: no person, section, picture, file or option.  It prints what would happen.
- **Who.**  The record of who brought them in names the user given with WP-CLI's `--user`; without it, user 0.
- **Nothing is fetched.**  A photo is looked for in this site's media library by its address and nowhere else.  It is taken as theirs and cleaned only if it was uploaded while editing that very team and nothing else uses it; any other picture is set as their photo and left as it was.
- **Team Members' own data is never changed**, and Team Members need not be running.

`--format=json` prints the list as one line of JSON, the shape the route answers.  Text prints the editor's words, part by part.

`--page=<id>` reads that page's plain copy instead of Team Members, exactly as the roster's "Found {n} people on this page who are not in your records.  [Bring them in]" does in the editor ([editing-api.md §6](editing-api.md), "From a page's copy").  **Everyone arrives hidden, with no record**: a copy is whatever somebody typed into a page.  The same memory keeps it from bringing anyone twice or bringing back anyone deleted for good.  A number that is not content able to hold the roster exits non-zero.  `--again` does not apply to it.

`--again=<team:place>` brings one entry in again although it was brought in before: the team's number (in Team Members' own screen, the number in the address of the team's edit page) and the entry's place in that team, counted from 1: the two numbers an "already listed" record names (`carried_from.entry`).  This is the only way to forget an entry, and only from here; nothing on the page or over the REST interface can.  Use it for someone deleted by mistake.  Once their team has been brought in whole, they come back **hidden**, with nothing recorded, like anyone new on a later pass: tick their agreement to show them.

### What is remembered

One option, `labmates_imported`: `{"key": "<64 characters>", "seen": {"<32 hex>": 1, …}, "done": {"<team number>": 1, …}}`.  Each hash is an HMAC-SHA-256, with the site's own key, of the source (`team-members`, or `copy` with no team for `--page`), the team's number, the name as brought in (lower case) and which of that name in the team it is (the second "Kim Example" is 2).  The key is made the first time anyone is brought in and kept with the marks, not taken from the site's salts: salts change when a site moves host or a security plugin rotates them, and a changed salt would forget everyone deleted and bring them back.

- **A team reordered** in Team Members brings nobody new: the place is not in the hash.
- **A name edited** in Team Members afterwards is someone new to us: they are brought in again under the new name, **hidden**.  The old person, if not deleted, stays.
- **`done`** marks each team a run has finished with none of its entries left waiting (runs that only continue the first pass, a hundred at a time, are still the first pass).  From then on, anyone new in that team arrives hidden, whatever the page says: someone deleted for good here and retyped in Team Members cannot be told from a newcomer.  A dry run marks nothing.
- **Each person brought in** carries `labmates_tm_from`, `"team:place:hash"`, shown or hidden, so deleting them can say they are still in Team Members ([editing-api.md](editing-api.md), `labmates_team_members`).
- **A team copied** to a new team (a new number) is new to us, every entry in it.

## `wp labmates stay-behind [--format=<text|json>]`

For the site export: who must not travel when a site is copied away (SPEC §9, the legal gate's ruling), and the files that are theirs alone.  **It prints and changes nothing.**

Listed: everyone in the bin, and everyone left unfinished (WordPress's auto-draft status, whether or not the form started them).  Not listed: anyone shown, hidden or waiting.

For each, the files under the uploads folder that are theirs alone: every picture they own (the owner the server alone writes, SPEC §6.21) that nothing else is found using, with every file it has (the one shown, the original kept, every size, and the backups an edit keeps), as paths relative to the uploads folder.  A picture something else uses is not listed: it travels.

```
wp labmates stay-behind --format=json
{"people":[{"id":2841,"name":"Ada Example","state":"bin","files":["2026/12/ada-example-150x150.jpg","2026/12/ada-example-640x800.jpg","2026/12/ada-example.jpg"]},{"id":2850,"name":"Unfinished","state":"unfinished","files":[]}]}
```

| Key | Meaning |
|---|---|
| `people` | Everyone who stays behind, by number, oldest first.  An empty list means nobody. |
| `id` | The person's number. |
| `name` | Their name as stored (an unfinished person may be "Unfinished" or "Auto Draft"). |
| `state` | `bin` or `unfinished`. |
| `files` | Sorted, relative to the uploads folder, no leading slash.  May be empty. |

The shape is stable: keys are added, never renamed or removed.

**On any failure it exits non-zero and prints no list** on standard output: the uploads folder cannot be found, a file of theirs is outside it, the database does not answer, or anything throws.  The message goes to standard error.  An export must refuse to make a copy when this command fails, rather than read an empty or partial answer as complete.
