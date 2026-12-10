# Labmates — a page of their own, and their papers

*The design for stage 3.  Where it and SPEC.md disagree, SPEC.md §4, §6, §7 and §9 win and this file is wrong.*

Some people want a page; most do not.  So it is a switch per person, off unless someone turns it on, and a roster reads perfectly well with none.  The page is where a longer biography goes, and where a publications list finally has somewhere to live that is not forty lines inside a card.

## 1. Who has one

- **Off unless switched on**, per person, in the form: *"Give them a page of their own"*, under "More about them".
- **Only someone who agreed.**  A person carried over by an import with no recorded agreement cannot have a page switched on until the real tick is there: a page is something new said about them.
- **Only while they are shown.**  Hidden, waiting, binned or deleted: the address does not answer.  It is the same rule as the roster (§6.20), asked in the same place.
- Alumni may have one.  It says "was", not "is".

## 2. Its address

`/people/{name}/`.  The first word can be changed by a host with one filter, and is translatable.  It does not collide with a page called "People": that page stays at `/people/`.

A child page of a page called People (`/people/alumni/`) keeps its address: where such a page exists it wins over a person of the same name.

A person with a page is in the site's sitemap.  No other list or feed of people answers a visitor.  **Nobody is ever in the site's search**, page or no page: a search for a student's name should find the People page, not index the student.

## 3. What a visitor sees

The theme's own page frame, its own title (the person's name, as the page's one top heading), and then:

```
[ photo ]   Role
            pronouns
            Scholar · ORCID · Website        (as on the roster: labelled links)

Biography — whatever was written, in the theme's own type.

Papers
  2026
    Title of the paper.  Authors.  Venue, 2026.
    …
  2025
    …

← Everyone at {site name}            (links to the page that holds the roster)
```

- **It reuses the roster's Feature drawing** for the top: same photo rules (drawn only if a record names it; otherwise initials), same link labels, same stylesheet.  No second design.
- **The name is not repeated** under the title.
- **No date, no author, no comments.**  A person is not an article.  In a block theme we supply the template for our type (title, content, nothing else between the theme's own header and footer).  In a classic theme we add nothing and check that each of the three we support prints no date or byline for our type.  *As built:* Kadence and GeneratePress print neither.  Astra prints "By {author} / {date}" from its own per-type setting, which no WordPress filter reaches, so it is emptied through Astra's own filter: one line, the only one in the plugin written for a theme.
- **The theme's own featured-image slot stays empty** on these pages, so the photo is not shown twice.
- Pronouns sit under the role here, not beside the name: the name is the theme's title.
- With no biography written, the page shows the sentence or two from their card instead of nothing.
- An alumni page carries their line in place of the role, as on the roster: *PhD 2019–2024 — now Assistant Professor, …*
- The "ask to be removed" line is on every person's page too, if the roster has one set.

**On the roster**, a name with a page behind it becomes a link (underlined, the colour of a name: already in the stylesheet).  A name without one stays plain text.

## 4. Their papers

teachPress stays the publications plugin.  Everything here appears only when teachPress is active, and vanishes without a trace when it is not.

**Joining a person to their papers** — in the form, under "More about them", a field **"Their papers"**:

- A search box: *"Their name as it appears on papers"*.  It lists teachPress's authors that match, each with its count: **Jane Smith (14)**, **Smith, J. (3)**, **J. A. Smith (1)**.
- Tick the ones that are this person.  That is the whole act.  The spellings problem is on the screen, where it takes one click each, not hidden in a list that came out three papers short.
- Prefilled with a search for the person's own name the first time it is opened.
- Help, one line: "teachPress treats each spelling of a name as a different author."
- If a spelling that was ticked no longer exists (teachPress was re-imported): "*Smith, J.* is no longer in teachPress.  Search again to find them."

**Where papers show:**

- **On their own page**: all of them, newest first, grouped by year.  Title (linked, when teachPress has a link or a DOI), authors as teachPress has them, venue, year.
- **On the roster, in the Feature layout only**: the latest three, then *"All 64 papers"* linking to their page — if they have a page.  Without a page, just the three.
- Nowhere else.  Cards and lists stay cards and lists.

**Laid out by us**, in the theme's type, as a plain list.  Not teachPress's own list: whose papers show is decided by the person's record and nothing in the address, and its styling would not match.

**Not in the plain copy.**  Papers come from another plugin that tells nobody when they change, so a copy of them would go stale silently.  The copy is the roster.  The spec says so.

## 5. The dashboard's People screen comes back

Stage 2 hid it, because it could not record an agreement.  It returns as two things:

**The list.**  Every person, with: their photo (small), name, section, and one word for where they stand — *Shown*, *Hidden*, *Waiting for their agreement*, *Alumni* — and *Has a page* where they do.  Filter by that word.  Search by name.  It is for finding someone in a lab of two hundred, and for seeing at a glance who is still waiting.

**A person's own screen.**  It is the editor, and it is for **one thing: writing their page.**  The biography is the content.  Beside it, one panel:

> **About {name}**
> Their photo, role, links and agreement are kept with your People page.
> [ Edit their details ]

The button opens **the same form** as on the People page.  One form, two doors; nothing about a person is edited in two different places that could disagree.  The screen's own "Publish" still goes through the server's rule: without an agreement on record it is refused with the same words, and with one, a person is shown.

If their page is not switched on, a line at the top of the editor says so: *"{Name} has no page of their own yet.  What you write here is kept, and shown once you switch it on."* with the switch right there.

## 6. What it never does

- It never makes a page for someone as a side effect.  Importing does not.  Typing a biography does not.  Only the switch does.
- It never shows a paper that teachPress does not have.
- It never writes to teachPress.
- It never leaves a person's page answering after the person stopped being shown.
