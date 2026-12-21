# RSPC Results Tabulation System

A results management and tabulation application for the Regional Academic and Skills Development – Regional Schools Press Conference in Caraga Region.

## Stack

- PHP 8.3 and Laravel 13
- MySQL
- Laravel Breeze (Blade and Tailwind CSS)
- Spatie Laravel Permission
- Laravel Excel and DomPDF

## Setup

1. Install PHP 8.3 with the required Laravel extensions, Composer, Node.js, and MySQL.
2. Install PHP dependencies:

   ```sh
   composer install
   ```

3. Copy `.env.example` to `.env`, create the configured MySQL database, set `DB_*` values, and change `RSPC_DEMO_PASSWORD`.
4. Generate the application key and prepare the database:

   ```sh
   php artisan key:generate
   php artisan migrate --seed
   ```

5. Install and run the frontend:

   ```sh
   npm install
   npm run dev
   ```

Application timestamps use Philippine Standard Time (`Asia/Manila`, UTC+08:00). Existing database timestamps are not converted when changing the application timezone.

## Railway deployment

Railway can build this repository using the included `Dockerfile` and `railway.toml`. Add a MySQL database to the Railway project, create a web service, then provide these variables on the web service:

- `APP_NAME=RSPC Results Tabulation System`
- `APP_ENV=production`
- `APP_KEY=<generated Laravel application key>`
- `APP_DEBUG=false`
- `APP_URL=<Railway public URL>`
- `DB_CONNECTION=mysql`
- `DB_HOST=${{MySQL.MYSQLHOST}}`
- `DB_PORT=${{MySQL.MYSQLPORT}}`
- `DB_DATABASE=${{MySQL.MYSQLDATABASE}}`
- `DB_USERNAME=${{MySQL.MYSQLUSER}}`
- `DB_PASSWORD=${{MySQL.MYSQLPASSWORD}}`
- `SESSION_DRIVER=database`
- `CACHE_STORE=database`
- `QUEUE_CONNECTION=database`
- `RSPC_DEMO_PASSWORD=<deploy-only password>`

The container runs migrations and production-safe catalog seeding before starting the PHP server. Demo users are skipped when `APP_ENV=production`; set `RSPC_SEED_DEMO_ACCOUNTS=true` only if deployment demo accounts are explicitly requested.

## Current scope

Interactive pages provide an **On this page** shortcut bar for visible subheadings. It updates as sections are filtered or expanded and is hidden when printing; print-only reports and ID cards are unchanged.

Steps 1–7 provide the Laravel/Breeze foundation, role-permission support, export dependencies, domain schema and Eloquent relationships, factories, conference catalog, local demo accounts and entries, persisted per-contest/per-phase blind codes, tabulation services, an operational dashboard, admin contestant registration, Enclosure 1A Excel import, and judge score-sheet entry. Demo accounts and entries are skipped in production.

Local demo accounts are `admin@rspc.local`, `registrar@rspc.local`, `validator@rspc.local`, and `judge01@rspc.local` through `judge05@rspc.local`; all use the `RSPC_DEMO_PASSWORD` value. Replace the placeholder before using these accounts.

Each entry receives a distinct blind code per contest and phase, such as `P1-E0001-0010`. The event segment uses the contest ID; individual contests receive codes for phases 1–3, while group and school-paper contests use phase 1. Suffixes are unique within each contest and phase and are randomly assigned from `0001`–`0060`.

The tabulation services validate weighted criterion sets, average weighted scores across judges for phase ranks, calculate individual three-phase rank sums, sum group judge ranks, resolve disqualifications, compute time deductions, and build division standings. Equal rank sums in individual and group contests require a tie decision only when they affect ranks 1–3. Those ranks must be unique; ties from rank 4 onward are retained automatically, skipping occupied places. For example, a tie spanning places 3–5 must be resolved as 3, 4, 4. `NO ENTRY` placeholders receive automatic zero scores and share the average of the remaining ranks after real entrants, including real entrants scoring zero. They do not require tie decisions or receive placement points. Placement points are persisted in app settings (default 10/7/5). Time deduction results identify whether the deduction applies to the time criterion or overall score.

The dashboard reports judge-sheet completion, pending committee ties, and locked contests. A judge sees only assigned contests and phases. A sheet counts as complete when submitted with scores for every real contestant and configured criterion.

Super administrators can upload scanned PDF, JPEG, or PNG score sheets from Contest Assignments for an assigned judge and phase. The files are private and available to that judge while the assignment remains active. They are references only: uploading does not extract scores or affect results.

The Caraga Regional Journalism Academy page is accessible to super administrators, RTWG administrators, and registrars. Super administrators and registrars can upload the academy's four header logos and footer image from the registrar page; they appear on attendance sheets and certificates. The shared contest year, venue and field level can be edited by super administrators. It is a single shared value, not separate event history or event data isolation. The registrar page supports TWG enrollment, editing and removal; name, designation and at least one contest category (or Not applicable) are required, with optional employee number, division and school/office. Existing TWGs remain unassigned until edited. These enrollments are a shared roster, not separate event history. The registrar can mark receipt of an Authority to Travel copy and Legal Basis / Issuance copy for each current attendance participant; the checklist does not upload documents. Linked learner records share a checklist; otherwise each contest entry or team member has its own. Coaches are identified by their formatted name, division and school, so changing those details creates a different checklist identity. Removing a TWG also removes that TWG's checklist. The dated attendance sheet includes enrolled TWGs after the full enhancement cliniquing list, including automatic selections and provisional results. Individual events appear before group events; coaches with the same name, division and school share one row with their event codes. Names are uppercase; names without a comma use the last word as the surname. Coach employee numbers are unavailable. Existing and newly created judge accounts automatically appear as external resource speakers while they retain the judge role; activity removals remain separate.

TWG school/office choices come from the shared school masterlist, including Regional Office and Division Office. A new name is saved to the masterlist when the TWG is enrolled or updated and remains available if that enrollment is removed. School masterlist renames and merges also update TWG records. Designations can likewise be added during enrollment. Category filters include TWGs assigned to the selected category.

TWGs can be imported from Excel (.xlsx) or CSV with headings `Name`, `Designation`, `Employee Number`, `Division`, `School Office`, and `Contest Categories`. All headings are required; employee number, division and school/office values may be blank. Separate category names with semicolons or use `Not applicable` alone; use `id:<category ID>` for ambiguous names. Division accepts its name or code. Format employee numbers as text to preserve leading zeroes. Imports update an existing TWG by employee number when provided, otherwise by name; ambiguous matches fail. Updates replace all imported fields, including clearing blank optional values. Invalid rows are reported while valid rows are imported.

The Academy registrar can filter its checklist and TWG roster by participant type, contest category, division, name and document status; these filters do not change attendance printing. Academy ID cards can be generated from the same filtered attendance roster. Internal and external resource speakers may be entered manually for a print batch; their names are not enrolled or saved, and category, division and document filters exclude them. Academy IDs and QR codes are identification aids, not authentication.

The registrar checklist, cliniquing selections, contest qualifier selections and national qualifier removal list offer **Save all checkbox changes**. Only changed rows are saved, individually using their existing permissions and validation. If some fail, successful rows remain saved and failed rows can be retried; refresh the qualifier list after saving removals or restorations.

The individual, group, combined and school-paper standings dashboards, and the broadcast and publishing special-awards dashboards, support contest, level, medium and division filters. Contest, level and medium selections recalculate standings from matching contests; division filtering preserves the ranks calculated across all divisions. Event counts and category entries remain for all divisions. Printed reports and standings Excel exports retain and identify these filters; publication actions still use the full unfiltered data.

The individual dashboard also shows division standings in separate phase tabs for active, verified results, with per-division point breakdowns. It uses the configured rank 1–3 placement points and the existing fractional-rank rules; phase standings do not alter overall results or publications and are not included in the existing standings printout or Excel export.

The validator dashboard can print confirmed results or verified phase comparisons for multiple selected categories. Category choices follow the dashboard filters, but each printout includes all eligible levels and media in those categories. Judge or encoder conflicts remain restricted; opening confirmed results records the print-view timestamp.

Super administrators can preview and print academy certificates of participation by entering names (up to 100 per batch), role, activity, dates, venue, wording, and signatories. Each batch shares one role and set of details; this manual workflow does not enroll participants or save the entered details.

Super administrators and registrars can create Academy activities, choose the current activity, and record present/absent attendance for each calendar day in the activity's date range. The activity roster follows the current enhancement-cliniquing learners, their coaches, enrolled TWGs and judges as external speakers; activity-specific removals do not affect the shared roster or other activities, and restoring an attendee retains their recorded attendance. The activity page provides a printable attendance sheet for the selected date, excluding removed attendees and including time-in and time-out columns. A separate meal attendance sheet prints one row per attendee with a signature column for each activity day, labeled Day 1, Day 2, and so on; enter the participant count and select exactly that many people from the current roster. The selection applies only to the sheet and does not change recorded attendance. Before previewing either sheet, select the columns to include; all available columns are selected by default. Saving a day marks checked attendees present and unchecked attendees absent, including rows hidden by the table filter; dates not saved remain unmarked. Select all applies to the entire activity roster. A super administrator can generate participation certificates from attendees currently included and marked present on every day, with each participant's roster role. Activity dates and venue are set at creation; speakers entered only for manual ID cards or certificates are not enrolled. The manual certificate batch remains available.

The Academy registrar and cliniquing selection pages can mark included learners as NSPC placers, multi-year NSPC placers and Academy alumni; the registrar also supports coaches. The RSPC ID-card page can record these histories for any registered learner or coach. These informational markers do not change enrollment or national-qualifier decisions. Linked entries for the same learner share the markers; unlinked entries retain their own markers. Coach histories are matched by name, school and division.

Academy and RSPC ID cards measure 2 inches by 3 inches; print at actual size (100%). Learner and coach cards display the highest applicable rating: five stars for multi-year NSPC placers, four for NSPC placers, three for Academy alumni, and two when none is marked. Other roles do not receive stars.

Academy and cliniquing attendance sheets and memo-ready group results include the school paper, or station name for broadcast teams. Linked learners' Academy activity attendance rows combine their known publications.

The Academy library permits super administrators, RTWG administrators and registrars to store learning resources, rank-one manuscripts and scanned judging sheets privately (PDF, PNG, JPEG, DOCX or TXT up to 10 MB). Optional local OCR and advisory AI analysis is available for PDF, PNG and JPEG, but not DOCX or TXT. It uses only Ollama on `127.0.0.1:11434`, with `glm-ocr:latest` and `qwen2.5vl:7b`. PDF conversion uses Poppler at 300 DPI, with a 20-page limit; set `ACADEMY_PDFINFO` and `ACADEMY_PDFTOPPM` to local executables if they are not on the application server's PATH. Processing is unverified until real local integration tests succeed; all extracted values and advice require human review and never update scores or rankings. Processing currently runs in the web request and may exceed server or proxy timeouts, especially for multipage files. Loopback access alone does not authenticate local users or services; use an isolated application host or enforce appropriate host-level access controls. No cloud fallback is configured.

Contest registration is restricted to `super_admin`, `RTWG_admin`, and assigned registrars. Entries can be edited before a contest is locked; edits preserve the existing blind codes, and registered entry names are saved in uppercase. Individual learners and group roster members can be marked absent with a required reason. Disqualified individual entries can be replaced by a `NO ENTRY` placeholder or removed to permit a replacement; the latter requires confirmation that the Regional Director's signed letter has been submitted. These actions are audit logged, and entries with scores or results cannot be removed. Registration lists can be sorted per event and printed with team-level coach names, each group member's role, and a signature line per group member. Broadcasting registration lists also serve as simulation sheets with a blank handwritten sequence number per team. Registration enforces one entry per division in individual/group contests, group roster fields, broadcast station names, and a 60-entry phase-code capacity per contest. School-paper contests have no separate per-division limit. School-paper entries record the publication name; individual and non-broadcast group entries may also record their school-paper name, while broadcast entries use the station-name field. Registrations are blocked for locked and published contests. New entries receive generated blind phase codes.

All school-paper registration lists can be printed together from the registration index or a school-paper contest's registration page. Registrars' batch printouts include only their assigned contests.

The learner history dashboard registers individual learners with a 12-digit LRN and generates a new registration ID. Learner profiles are linked across individual entries and group roster members; their conference-edition and contest-event history is tracked automatically when an LRN is supplied. Staff can also add previous RSPC events manually. For a replacement, remove the old unscored entry before registering the new learner; the previous learner and history remain in the dashboard.

The registration index can generate printable lists for all contests in a major category and phase, with a separate sheet and print log per contest. It can also bulk print individual or group blind codes. Before scoring or results exist, authorized registration staff can reassign and print a fresh blind-code set for a selected phase; previously printed codes for that phase are invalidated, and the reassignment is audit logged. Group score-entry and registration lists use the current Phase 1 code, including for previously reassigned codes. Individual Phase 1–3 codes are available without prior phase validation; validators verify individual results after Phase 3 before the contest can be confirmed and locked. Group and school-paper contests use Phase 1. Registrars' batches include only their assigned contests.

Contest lists and the ID-card event selector can be filtered by School Paper, Individual, or Group contests. Dashboard summaries and standings are not changed by list-only filters.

The Enclosure 1A importer expects a heading row with `Level`, `Category`, `Medium`, `Name`, `Gender` (or `Sex`), `Coach`, `School`, and `Division`; `Station Name` is optional for broadcast entries, and `School Paper`/`School Paper Name` may be used for non-broadcast entries. Level values may be `Elem`/`Elementary` or `Sec`/`Secondary`; medium values may be `Eng`/`English` or `Fil`/`Filipino`. Division may be its code or name. Valid rows import independently and the report lists row errors. Individual and group categories are supported. In group categories, each row is one learner-contestant roster member, with member-level gender, school, and role/task; Coach values are combined on the team entry. Optional `Registration ID` and `Team Entry Name` preserve the group entry; `Team Member ID` updates the same roster member when re-importing the exported workbook. Use **Export roster to Excel** on a group registration page to download the import-compatible workbook.

Judge score sheets show only phase-specific or non-phased blind codes, never contestant identity fields. Individual and group `NO ENTRY` placeholders are omitted from scoring. Raw scores are saved as drafts or submitted; submission locks the sheet, requires every real contestant/criterion score, and rejects values outside the criterion maximum. Weighted totals are calculated in the browser from each criterion's weight and maximum. Draft, submission, and saved score changes are audit logged.

Administrators can open a per-contest tabulation matrix showing judge totals, individual phase totals/ranks, rank sums, final ranks, and tie flags. Recompute can run synchronously for verification or be dispatched through the configured database queue; locked or published contests must be reopened first. Individual contests use the three-phase rank-sum services, group contests sum judge rankings, and school-paper contests average judge weighted totals and award ranks only to the top five. For rank-sum ties affecting the top three, a validator records either a judge's decision or their own decision and a note. Decisions persist across recomputation but are invalidated when scoring inputs change or their ranks no longer satisfy the top-three rule; confirmation is blocked until those ties are resolved. Existing locked or published results are not changed unless reopened and recomputed.

On the tabulation page administrators can save national-qualifier selections; enhancement-cliniquing selections and reports are available from the academy page. These selections apply to ranked individual contestants and members of ranked group entries. A super administrator can remove a specific entry from the national qualifier list; the override also excludes it from enhancement cliniquing and Academy attendance, including automatic selections. Clearing the removal restores its prior manual selections and automatic eligibility; it does not change results or affect other contest entries for the learner. The Reports page provides printable Top 5 results (including ties at rank 5) and a national qualifier list. These reports include ranked results regardless of contest status and identify unpublished results as provisional; disqualified and unranked entries are excluded from manually selected results. Selections remain attached to registrations across recomputations and appear in reports only while their entries are ranked and eligible.

Official contest reports have a top-five preview and include all group members; rank-five ties are included. Super administrators can set or clear an announced rank on the preview or qualifier list. Overrides persist across recomputation, apply to the whole team, and affect only official contest reports and the qualifier list—not calculated rankings, standings or qualification. Equal ranks are allowed and other entries are not renumbered. A super administrator may also change a qualifying team member's roster role from the qualifier list; this can change broadcast special-award eligibility.

The Reports page offers memo-ready individual and group results for top 1, top 3 individual/top 5 group, or top 5 in both. Each uses calculated ranks, includes ties at the cutoff, and marks automatic and manually selected national qualifiers per learner; removed qualifiers remain in the ranked results but are not marked. Qualifiers outside the chosen cutoff are not included. Within each individual or group section, use the memo-ready sort buttons to order by event category, or by level and medium; changing the sort keeps the selected rank cutoff.

The cliniquing list shows each learner's gender and linked LRN when available. Use **Convert to attendance sheet** for a printable signature column; either version can be exported to Excel.

Contest status controls require administrator confirmation. Locking closes judge editing and registration, unlock changes a locked contest back to ongoing or removes publication from a published contest, and publication is allowed only after locking. Published results are initially available only to accounts with the `presenter` role; administrators can separately open or close public access per published contest on its tabulation page. Unpublishing closes public access, so republishing does not reopen it automatically. Status and public-access changes are audit logged.

The reports section provides official contest PDF/Excel output, judge score-sheet PDF/Excel printouts with a signature line, division consolidation reports, overall division standings, and a winners/certificate list. Its editable masterlists have button tabs and allow adding reusable schools, coaches, global roles and learners without creating registrations. Existing learner profiles, including those without an LRN, can be selected in individual and group registrations. Masterlists support school-name merging and renaming across registrations and group members, school-paper corrections, learner-contestant and coach name corrections, and group-member role/task token merging and renaming. School breakdowns show the individual entries, group members or empty group entries, and Academy TWGs counted for each school; coach/adviser breakdowns show counts by school. Role assignments can be viewed separately for learners with one or multiple roles. The role list includes saved global roles and roles derived from group registrations; assignments can be filtered by category, including broadcasting and publishing. Role changes apply across all group categories regardless of the filter, can affect special-award eligibility and qualifiers, and require published snapshots to be republished.

Learner details in the editable masterlists allow correcting the LRN and storing an optional Academy number, including without an LRN. The Academy number is separate from the generated ID-card identifier. Unused learner profiles can also be edited directly. Each registration is edited individually; duplicate LRNs cannot be merged automatically. Registration links provide access to existing edit and removal safeguards. Unused coaches and schools, and learners without registrations, history, or Academy records, can be removed directly from the masterlist.

Each coach has one school across registrations, independent of group-member schools. Existing coaches with conflicting registration schools start unassigned; administrators or registrars assigned to an open group contest can choose or remove the coach's school. Changing a coach's school does not change learners' schools or existing Academy attendance identities.

Public `/results` pages expose published contests and standings snapshots opened to the public, without judge-level scores. Presenter accounts can also view published contests and standings not yet opened to the public. Existing published contests remain closed to the public until an administrator opens them.

The presenter-only winners presentation shows every saved final rank by contest in descending order, followed by a recap. Each slide identifies the contest category and its individual, group, or school-paper type. School-paper entries without a saved rank are not shown. It includes names, schools, coaches/advisers, school heads where recorded, divisions, and group members, and supports contest selection, keyboard navigation and full-screen display. Tied winners share a placement slide. Validators can publish confirmed, locked contests to the presenter without opening public access. Super administrators can assign the seeded `presenter` role to accounts in Settings; deployments that do not run the standard database seeder must run `RoleSeeder` to add it.

Administrators can edit category criterion names, groups, weights, maximum points, and sorting. Criterion weight sets must total exactly 100%. Tabulator/admin controls save over/undertime and disqualification penalties for group entries; DQ reasons and time deductions are audit logged.

The settings page is restricted to super administrators. It configures the overall 1st/2nd/3rd placement points and provides a paginated audit trail. Placement values default to 10/7/5 and are persisted with audit metadata.

School-paper contests track repeated plagiarism offenses per entry: the first offense disqualifies the entry, the second notifies SDS, and the third applies the documented 3-year ban action.

The dedicated School Paper dashboard indicates school-paper category events as one-phase contests and provides top-five publication and division standings overall and for Elementary, Elementary English, Elementary Filipino, Secondary, Secondary English, and Secondary Filipino. Both standings rank by top-five event placement count, then lowest rank sum, then best rank, and include ranked results from unlocked contests. Publications use the shared school-paper identity; ranked entries without a publication name are reported and excluded from publication standings. Broadcast Special Awards provides separate Top 12 lists for each radio/TV contest configuration. Each submitted judge ranks eligible candidates, with equal scores sharing a rank; the lowest rank sum wins and equal rank sums share an award rank. For the combined anchor/presenter (or anchor/reporter) ranking, each judge compares scores as percentages of the respective criterion maximum; only the combined top 5 qualify automatically. Individual awards match comma-separated group-member roles; Overall Production ranks each judge's subtotal, while TV Best Director follows final team rank.

Collaborative Desktop Publishing score entry records Content, Technical, and Ethics scores separately for the News, Editorial, Feature, and Sports sections. The team score is the average of the four section totals. Existing combined scores remain unchanged until section scores are entered.

The individual, group, combined, broadcast-award, and publishing-award dashboards have printable reports using their current data, including unlocked contests. Publishing awards for Collaborative Desktop Publishing and Online Publishing use rank sums from submitted team scores for the exact rubric criterion named on the dashboard. The default general-purpose rubrics do not provide these page-specific criteria, so awards without matching criteria are explicitly unavailable until appropriate criteria are configured; existing rubric scores are not substituted. Special-award rankings are provisional if judges have not submitted or candidates have incomplete scores; candidates must have scores from every submitted judge to be ranked. Existing publications remain unchanged until unpublished and republished.

Broadcast and publishing special-award tables and printable reports show each team's phase-one blind code, or its registration code when no phase-one code is available.

Super administrators may override an announced special-award rank for any eligible team or member, including unranked candidates, and clear the override to restore its calculated rank. Ties are allowed and other ranks are not renumbered. Automatic qualification uses announced award ranks. Role changes update the team roster and may affect eligibility; existing published award snapshots must be unpublished and republished to refresh them.

In the broadcast special-awards dashboard, **View breakdown** beside a division's Overall Production entry shows each submitted judge's criterion scores, subtotal and rank. The subtotal includes Radio's Overall Production and Delivery groups, or TV's Overall Newscast and Broadcast Presentation groups.

Administrators can publish each configured special award with eligible entries from a locked contest to the presenter, then separately open or close public access. Publishing captures the current award results; unpublishing or unlocking the contest for editing removes the publication. Presenter and public results show only awards published to their respective audiences.

On the individual, group, and combined event dashboards, administrators can publish the overall standings or any level/medium top-five table separately. Those snapshots use only locked or published contests. The individual dashboard also allows each phase's division standings to be published separately from verified results in active phases, including ongoing contests. All publications use unfiltered data, are initially available to presenters only, and have independent public-access controls. Unlocking a contest removes standings snapshots that included it; retracting a phase verification or disabling phase 3 removes the affected phase snapshot. Publish again to refresh or restore a removed snapshot.

Published points-based standings include a per-division breakdown of contest placements and awarded points. New snapshots retain contest labels as published; older snapshots show current contest details when available.

These three dashboards also provide Excel downloads with a summary, overall standings, level/medium standings, and category events. The workbook reflects the whole dashboard, including unlocked contests, regardless of the category list's on-screen filter.

On an unlocked three-phase individual contest's tabulation page, administrators can choose to use only Phases 1 and 2. Phase 3 scoring and verification are then not required. Changing the option clears the saved final ranking, points, and tie decisions; recompute the results afterward. Phase 3 data is retained and becomes available again if all three phases are restored.

The dashboard's printable standings report includes all seven categories and both division and publication rankings, with a blank validator signature line. It reflects current standings, including unlocked contests; printing or signing does not verify or lock results.

Radio News Presenter and TV Reporter scoring requires the first three individual scores; the fourth is optional. The team criterion score averages all entered scores. Existing submitted sheets remain unchanged until edited and resubmitted.

User roles now include `registrar` (registration entry/import only), `validator` (verify individual contest results after Phase 3, then confirm and lock results), and the existing tabulator role. For school-paper contests, the validator's Verify Results and Lock button recomputes results and locks the contest in one step. Judges and administrators can enter scores for any assigned individual phase without waiting for previous phases to be verified. Verification remains in phase order; a verified phase cannot be edited unless its validation is retracted, and locking the contest closes all scoring. Blind-code printouts use dashed cut-out cards, sorted by division without displaying division names. Codes are read left to right, then top to bottom.

Before locking, validators can print the last saved final ranking as an unconfirmed, potentially outdated report. Printing it does not recompute scores or count as opening the confirmed-results print view.

The validator dashboard can filter awaiting verification, locked without an opened confirmed-results print view, or confirmed results whose print view was opened. Opening the view records its timestamp, not proof of a completed print; reopening a locked contest for editing clears confirmation and the print-view status.

The validator dashboard also identifies and filters contests awaiting a rank-sum tie-breaker. For an unlocked group contest, Preview Group Scores shows submitted judge scores, judge ranks, rank sums, and provisional final ranks using blind codes; opening the preview does not save results or resolve ties.

Validators who are not assigned to or involved in scoring a category can unlock its contests from the validator dashboard with a required, audit-logged reason. Published contests must first be unpublished to locked status; unlocking a locked contest reopens it for editing, while verified individual phases must be retracted separately to reopen their scores.

The validator page can also print blind-code-only stickers for individual, group, and school-paper contests. Each code appears twice on cut-to-size A4 sheets (3 columns by 10 rows); use 100% scale and disable browser print headers and footers. Individual Phase 2 and 3 codes do not require prior validation. Validators and administrators can compare individual phase rankings side by side: verified phases use saved results, while an available unverified phase shows a preliminary preview from submitted sheets. The printable phase comparison includes contestant names and divisions for verified phases only; it is not a confirmed final-results document.

Confirmed final-results printouts for individual contests include the Phase 2 and Phase 3 blind codes alongside the existing blind code; missing phase codes are shown as a dash.

Phase 1 and Phase 2 use competition ranking, so equal weighted scores receive the same rank. Phase ties remain eligible for later phases; equal final rank sums require a recorded tie decision only when they affect the top three.

Administrators can assign judges to individual phases or group/school-paper one-phase assignments and assign registrar accounts to contests using multi-select dropdowns. The admin Tabulation screen also includes a direct score-entry form for an assigned judge and phase. Settings includes user-account creation, role assignment, password updates, and account deletion. Contest registration labels school-paper contests separately and identifies them as one-phase events.

## Open questions

- `contest_categories.level_allowed` is stored as a nullable string because the required allowed values and representation were not specified.
- The database has no stable campus-journalist identifier. Enforcing the one-event-per-journalist rule from names alone could reject different people with the same name; confirm an identity key before enforcing it.
- The default overall-placement points (10/7/5) need committee confirmation; they are configurable.
- Criterion maximum scores currently seed as 100 pending confirmation from the official score sheets.
- Event-specific group team sizes and member roles are not fully specified, so demo group entries have no fabricated rosters.
- The phase-code event segment currently uses the contest ID (for example, `E0001`); replace it if the committee supplies official event codes.
