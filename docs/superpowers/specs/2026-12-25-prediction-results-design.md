# Predictors' results: design

Status: waiting for approval. Nothing is built.

## Why

Race prediction forms collect who each visitor thinks will win each race, but nobody can see who predicted
best without checking every answer by hand. After the races, the admin should open a form and see the
predictors ranked by points, taken from the official results (`/racing/results`).

## Decided

- Points by the finishing place of the picked horse: 1st = 5, 2nd = 4, 3rd = 3, 4th = 2, 5th = 1, others 0.
- Each race's result is saved once; points are worked out from it and never stored.

## Proposed rules (shown in the conversation, no objection)

- Ties: more 1st-place picks ranks higher, then the earlier entry.
- A withdrawn horse, or one with no finishing place, scores 0.
- Dead heat: each horse scores for the place the club gives it.
- A race without a result shows "–" and adds nothing to the total.
- Only admins who may already see the form can open the ranking (it shows mobile numbers).

## Approaches

1. **Save each race's result, work out the points when the page opens (picked).** Works while the racing site
   is down; a corrected result corrects every total. Needs one small table.
2. Save the points on every entry. Slightly faster to open, but a corrected result means rewriting every entry.
3. Read the results live. Least to build, but slow, and empty while the racing site is down.

## How it works

**Saved results.** New table `race_results`: `race_id` (the racing club's, unique), `race_date`, `places`
(JSON, horse id => finishing place), timestamps. One row per race, shared by every form that uses the race.

**Reading a result.** A new service, `Services\Forms\PredictionResults`, reads the results through the existing
`RacingClient` (`raceInfo()` first, then `raceDetail('results', …)`). Horses are matched by id, never by name.
A race with no results yet is not saved.

**Automatic check.** New command `forms:race-results`, every 10 minutes. It takes the race fields of all
prediction forms, open or closed, whose race day is today or in the last 7 days, and reads only the races not
saved yet. It does not depend on the WhatsApp alerts being on.

**"Refresh results" button.** Reads all of the form's past and current races again and replaces the saved
places. It covers corrected results and forms older than 7 days. If the racing site is down it says so and
keeps what is saved. A correction can take up to 10 minutes to appear, because racing pages are cached that long.

**The page.** "Predictors' results" is a new page on each form that has race fields, reached from the forms list
and the editor like Insights. It shows how many races are finished, then rank, name, mobile, one column per race
and the total. Name and mobile come from the `name` and `mobile` fields, else the form's first text and first
phone field. All text is in English and Arabic, and the table works right to left.

**PDF** (added 2026-12-25, after the first build). "Download PDF" beside "Refresh results": the whole ranking in English
or Arabic, from the saved results. Mobile numbers show only the first digit and the last two unless "Show full mobile
numbers" is ticked (off by default). It stops at 1,000 entries and says so, like the site's other PDFs.

## Not included

- A public ranking, WhatsApp messages to winners, prizes, a season ranking across forms.
- Editing a result or the points by hand.
- Refusing late entries per race. Forms made from a race day already close when the first race starts; if an
  admin moves the closing time later, entries sent after a race has run still score for it.
- Forms that do not store their submissions have nothing to rank.
- Any change to the mobile app.

## Tests

With the saved racing pages already in `tests/Fixtures/racing`:

- points for places 1 to 6, a withdrawn horse, a dead heat and a race without a result;
- ranking and both tie rules;
- the command saves a finished race once, skips one without results, and includes closed forms;
- refresh replaces a corrected result, and changes nothing when the racing site is down;
- the page opens for an admin who may see the form, and is refused to one who may not.

## Left to the builder

Class layout inside the service, the look of the table within the admin's existing style, and the exact wording
of the labels. Update "Race prediction forms" in `CLAUDE.md` when done.
