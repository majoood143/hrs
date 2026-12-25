# Predictors' Results Implementation Plan

**Goal:** Rank the entries of a race prediction form by points taken from the official results.

**Architecture:** `race_results` keeps each race's finishing places once (horse id => place). `PredictionResults` reads
them through `RacingClient` and works out the ranking when asked. A scheduled command fills the table; a page on the
Forms resource shows the ranking and can read the results again.

**Tech Stack:** Laravel 12, Filament v4, the in-repo form builder. No new dependency.

**Spec:** `docs/superpowers/specs/2026-12-25-prediction-results-design.md`

**Execution:** in one session, as asked ("write the plan and start building"). Not committed until asked.

## Global Constraints

- Points: 1st = 5, 2nd = 4, 3rd = 3, 4th = 2, 5th = 1, others 0. No result yet = null, shown "–".
- Ties: more 1st-place picks, then the earlier entry.
- Horses matched by the racing club's id. `raceInfo()` is asked before `raceDetail()`.
- Every text in `lang/en` and `lang/ar`. No `RefreshDatabase`.

## Review Focus

- The source answers "has results" for a race with no places yet: nothing is saved (`raceinfo_10005.json` does this).
- A results page that comes back empty on refresh: the saved places stay.
- An admin renamed the `name` / `mobile` fields: the first text / phone field is used.
- A form without race fields: no button, no tab, and the page is refused.
- Many entries: the table is paged and searchable, and ranks stay those of the full list.

### Task 1: Saved results, ranking and the command

**Files:** create `database/migrations/2026_12_25_000001_create_race_results_table.php`, `app/Models/RaceResult.php`,
`app/Services/Forms/PredictionResults.php`, `app/Console/Commands/SaveRaceResults.php`; modify `routes/console.php`;
test `tests/Feature/PredictionResultsTest.php`.

**Produces:**
- `PredictionResults::races(Form): list<array{key: string, label: string, race_id: int, race_date: string}>`
- `save(int $raceId, string $date): bool` (false = no places published)
- `refresh(Form): int` (races of the form up to today that have a result; throws `RacingUnavailableException`)
- `saveRecent(): int` (races of the last 7 days not saved yet; throws `RacingUnavailableException`)
- `ranking(Form): list<array{id, rank, name, mobile, points: array<string, ?int>, firsts, total}>`
- `finished(Form): int`

- [ ] Tests: points for places 1 to 6, withdrawn, dead heat, no result; both tie rules; renamed fields; the command
  saves once, skips an unpublished race, covers closed forms, ignores days older than 7; refresh replaces a corrected
  result and keeps the saved one when the source is down or empty. Run: they fail.
- [ ] Implement, schedule `forms:race-results` every ten minutes `withoutOverlapping()`. Run: they pass.

### Task 2: The page

**Files:** create `app/Filament/Forms/ViewPredictionResults.php`,
`resources/views/filament/pages/prediction-results.blade.php`; modify `app/Providers/AppServiceProvider.php`,
`lang/{en,ar}/admin_race_predictions.php` (`results.*`), `CLAUDE.md`; test in the same file.

**Consumes:** everything Task 1 produces.

- [ ] Tests: the page lists the ranking, searches without changing ranks, refreshes, says when the source is down;
  refused without permission and for a form without race fields; opens in Arabic. Run: they fail.
- [ ] Implement as a Filament table over `ranking()`, access rule = `ViewFormInsights` plus `hasRaceFields()`. Run: they pass.
- [ ] Pint on the changed files, the related test classes, then the full suite.
