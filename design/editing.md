# Labmates — the editing experience

*The design for stage 2.  It says what a person editing a roster sees and does, in order, with the words on the screen.  Where it and SPEC.md disagree, SPEC.md §5, §6 and §9 win and this file is wrong.*

The test for every line here: a lab manager who edits this page twice a year, who has never heard the word "block", gets a new student onto the page in under a minute and is never asked a question they cannot answer.

## 1. What the block looks like in the editor

**It looks like the page.**  The roster in the editor is the roster a visitor sees: the same markup from the same server-side drawing, with the same stylesheet.  There is no second, approximate version of it written for the editor.

Laid over that drawing, and only there in the editor:

- **Each person is a thing you can act on.**  Hovering or tabbing to a person shows a small toolbar at their top corner: **Edit**, **Move** (a menu), **Move to alumni** (or **Bring back** for a former member).  The whole person is also a drag handle.
- **Each section ends with a quiet button: "Add a person to Graduate Students"** — the section's own name, so nobody has to choose a section in a form.
- **A section with nobody in it is shown in the editor**, greyed, with its Add button.  It is not on the public page.  Otherwise there would be no way to put the first person in it.
- **Hidden people are shown in the editor**, marked "Hidden".
- **Someone published with no record that they may be listed is shown in the editor too**, marked "Waiting for their agreement".  They are not on the public page.  Opening them shows the box; ticking it and saving puts them on the page.

The drawing is fetched from the server.  After any change it is fetched again, so what is on screen is always what is true.  A drag moves the element at once and then confirms with the server; if the save fails, the person goes back and a notice says so.

## 2. Adding and editing a person

One form, opened over the page.  Title: **"Add a person"** or the person's name.

**Always visible, in this order:**

| Field | Notes |
|---|---|
| **Photo** | A square drop area: "Choose a photo".  Under it, before anything is chosen: "Notes stored inside the file are removed, including where it was taken and any photographer's credit."  Opens the media library.  Once chosen, shows it cropped as it will appear, with "Replace" and "Remove".  A picture uploaded here belongs to this person.  A picture picked from what was already in the library does not, and one line says so: "This picture was already in your library.  It will not be changed, or deleted with them." |
| **Describe the photo** | Appears with the photo.  Prefilled "Photo of {name}" and follows the name until someone edits it.  Help: "Read aloud to people who cannot see the photo." |
| **Name** | Required.  The only required field besides the two below. |
| **Role** | "PhD candidate, Lab manager, Professor of…"  as placeholder. |
| **Section** | A select.  Preset from the button that opened the form. |
| **A sentence or two** | Plain text.  A soft count turns up at 240 characters: "Long for a card.  The rest can go on their own page."  It never blocks. |
| **Links** | One box: "Paste a link".  On paste or Enter it becomes a row with what it is: *Google Scholar*, *ORCID*, *GitHub*, *LinkedIn*, *Bluesky*, *Mastodon*, *Website*.  The kind can be changed from a select on the row.  A bare ORCID iD is accepted.  Something that is not a web address is refused in place: "That does not look like a web address." |

**Behind "More about them":**

| Field | Notes |
|---|---|
| **Pronouns** | Help: "In their own words.  Leave empty if they have not said." |
| **Email** | With a switch beside it: **"Show on the page"**, off.  Help when off: "Kept here for you.  Not shown to visitors." |
| **Year they joined** | A number. |
| **Hidden** | "Keep them off the page for now."  |

**At the foot, above the buttons — the agreement.**  Shown when the person is not hidden:

> ☐ **They agreed to be listed here.**
> How: ( ) In person  ( ) By email  ( ) In writing
> *For anyone under 18, a parent or guardian agreed.*

With a photo chosen, a second line appears: ☐ **They agreed to this photo being shown.**

If the photo could not be checked (not a JPEG, or already in the library), one line under it: "We could not check this file for location data.  A phone's original photo can say where it was taken."  It does not stop the save.

**Buttons:** **Save** (primary) and **Cancel**.  Save is enabled as soon as there is a name.  Pressing it without the agreement ticked does not fail silently and does not scold: the agreement box is outlined, focus moves to it, and one line reads "Tick this once they have agreed — or switch on *Hidden* to save without showing them."

**On save:** the form closes, the roster redraws with the person in place and scrolled into view, and a notice reads **"{Name} is on your People page."** (or "{Name} is saved and hidden.").  The page itself did not need saving, and the notice does not suggest it did.

**For someone already on the page from before the agreement existed** (an import), the form opens with a line above the box: "Nobody has recorded that {name} agreed to be listed."  They stay on the page.  Saving a change to what is said about them asks for the tick.  Dragging them does not: a move is never refused.

## 3. Moving

- **Drag** a person within a section to reorder, or into another section.  A drop target is a line between people, or a whole empty section.
- **The Move menu** does the same without a mouse: *Move earlier*, *Move later*, *Move to…* and the list of sections.
- Order is saved at once.  Notice: "Moved {name} to Postdoctoral Researchers." with **Undo**.

## 4. Moving to alumni

One button, one small dialog.  Title: **"Where did {first name} go?"**

| Field | Notes |
|---|---|
| **Now** | "Assistant Professor, …" as placeholder.  Help: "Only if they told you.  Leave empty and they are listed without it." |
| **Link** | Optional.  "Their new page, or where they work." |
| **Year they left** | Prefilled with this year. |
| **Listed as** | Prefilled with their role.  Help: "PhD student can become PhD 2026." |

Button: **"Move to alumni"**.  Notice: "{Name} is now in Alumni." with **Undo**, which puts back everything the dialog changed.

A former member's toolbar offers **Bring back** in place of Move to alumni.  It asks nothing and is undoable the same way.

## 5. Removing and deleting

In the person form, at the very bottom, away from Save: a link, **"Remove {first name}…"**.  It opens a dialog that names the two things plainly:

> **Remove from the page**
> Off every page at once.  You can bring them back for 30 days.  Their photo stays in your media library.
> *If they asked to be taken off, use Delete for good.*
> [ Remove ]
>
> **Delete for good**
> Immediate, and cannot be undone.  Use this when someone has asked to be removed.
> ☑ Delete their photo too
> [ Delete for good ]

If the photo cannot be deleted, the tick is replaced by the reason, and the reason names the place: "Their photo is also on *About the lab*.  It will be kept.  If they asked for it to go, take it off that page too."  Or: "Their photo was already in your library before they were added.  It will be kept."  After deleting, the notice repeats it: "{Name} was deleted.  Their photo is still on *About the lab*."

Notices: "{Name} was removed." with **Undo**; "{Name} was deleted."  No undo, and it does not offer one.

## 6. Sections

In the block's side panel, **Sections**: the list in order.  Each row: a drag handle and up/down buttons, the name (editable in place), a **Layout** select (*Automatic, Feature, Cards, Compact, List*), and **Remove**, enabled only when the section is empty ("Move its 3 people first.").  Below: **Add a section**.

## 7. The block's own settings

The side panel, in this order:

1. **Show** — *Everyone* (default), *Chosen sections*, *Chosen people*.  The second and third reveal a picker by name.
2. **Alumni** — *As a list* (default), *As cards*, *Not on this block*.  And *Group by what they were*.
3. **Photos** — shape: *Portrait, Square, Circle*.  Size: *Small, Medium, Large*.
4. **Details** — switches for the blurb, the links, the years.
5. **Sections** (§6).
6. **Asking to be removed** — "People listed here have no login.  Choose the page where someone can ask to be taken off."  A page picker.  Until one is chosen, the block shows a line in the editor only: "Choose where someone can ask to be removed →" which opens this panel.

Heading level sits in the block's toolbar, as it does for a heading block.

**On the public page**, below the roster, small and quiet: *"To be removed from this page, [ask here]."*  It is part of the drawing, so it is in the plain copy too.

## 8. An empty roster

Not an empty box.  The block shows:

> **Your people page starts here.**
> [ Add your first person ]
> *Found 7 people in Team Members.*  [ Bring them in ]   ← only when there is something to bring; the button arrives with the import stage, and until then this line is not shown.

## 9. What it never does

- It never says "post", "taxonomy", "term", "meta", "block" or "publish" to the person editing.
- It never opens a second screen to do something that fits on this one.
- It never asks for confirmation of something that can be undone.  It offers Undo instead.
- It never loses typed text: closing the form with unsaved changes asks once, "Discard what you typed?"
- It never makes the page look unsaved because a person was saved.

## 10. Reachable without a mouse, readable without sight

- Every person's toolbar is reachable by Tab, and each control says whose it is ("Edit Tavita Faleolo").
- Every drag has its menu equivalent (§3).  After a move, focus stays on the person moved, and the change is announced.
- The form traps focus while open, returns it to the person (or the Add button) on close, and announces errors when they appear.
- Notices are announced.
