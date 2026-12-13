# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.14.1] - 2026-12-13

### Fixed

- Enabling the app failed on Nextcloud 35 with a `TypeError` in the initial database migration,
  because the migration's helper functions required Doctrine's `Table` class. They now accept the
  table object Nextcloud 35 passes.

## [0.14.0] - 2026-12-13

### Security

- Only users with an OpenAgenda role see the app in the app menu, and all internal routes are refused
  (403) for other users (`AppAccessMiddleware`). Public pages, calendar feeds and the treatments
  endpoint used by OpenCase are exempt.
- Members of a committee's secretariat group have the secretary role (for that committee). A
  committee without its own secretariat group is served by the secretary group from the settings,
  no longer by every user with the secretary role.

### Changed

- Registering a politician adds the user to the Nextcloud group of the politician role (created
  if missing). Removing the politician leaves the group
  membership unchanged. The group is recorded in the audit event `politician.added`.
- On upgrade, the repair step `AddPoliticiansToGroup` adds the politicians registered so far to that
  group (once).

### Fixed

- The public portal, its API and the calendar feeds returned 404 without login, because the app was
  limited to groups in Nextcloud. The app no longer sets that limit, and the repair step
  `RemoveGroupLimit` removes it (once).

## [0.13.0] - 2026-12-09

### Added

- Signing the protocol by declaration, for users who log in through OpenID Connect or SAML and
  have no Nextcloud password: the user ticks a declaration and types their full name, and the
  request carries the content hash of the version shown (`POST /api/v1/protocols/{id}/signatures/declaration`).
  New setting `signingMethod`: `auto` (default; password where the user can confirm one,
  otherwise declaration) or `declaration` (always). The method is stored on the signature
  (`method`, new column) and shown in the list of signatures, the PDF and the audit log.

### Security

- Users who cannot confirm a password are refused on the password signing endpoint. Before,
  Nextcloud skipped the password confirmation for them, so they signed without any
  confirmation.

## [0.12.0] - 2026-12-09

### Added

- Item numbering setting: within each agenda (default, as before), per committee within each
  year, or per committee. With the committee schemes, the next item number can be changed in
  the committee dialog (`nextItemNumber`).

- The committee's secretariat on the Info tab is a link that lists its members
  (`GET /api/v1/committees/{id}/secretariat`): the secretariat group's members, or, for "All
  secretaries", the members of the secretary role's group. Members without the secretary role
  are marked.

### Fixed

- Item numbers are stored when the agenda is sent out, so every user sees the same number.
  Before, the number was counted among the items the user could see, so a user who could not
  see a closed item saw different numbers. Existing sent-out items are numbered within their
  meeting by the migration.

### Changed

- The OpenCase search no longer lists cases when it opens; the result list is filled when the
  user searches.

## [0.11.0] - 2026-12-04

### Added

- Secretariat per committee: administrators can give a committee a secretariat group (a Nextcloud
  group). Only secretaries in that group can then manage the committee, its members, meetings,
  items, agendas, decisions, protocols, publications and follow-ups. Committees without a group
  are managed by every secretary, as before.
- Membership periods (election periods): a committee membership can have a start and an end date.
  Access to closed items, signing the protocol, notifications, e-mails and reminders for a meeting
  follow the membership on the day of the meeting, so a member who has left keeps access to the
  meetings of their period.
- `PUT /api/v1/committees/{id}/members/{memberId}` to change a member's role and period. The
  members tab shows the period, lists former and future members separately, and can end a
  membership today.

### Changed

- The overview, audit log, notifications about submitted items and send-out reminders only cover
  the committees the secretary manages.
- Committee responses include `secretariatGroup` and `canManage`; members include `validFrom`,
  `validUntil` and `current`.

## [0.10.0] - 2026-12-04

### Added

- Reminders as Nextcloud notifications (and e-mail through the notifications app, if the user
  has enabled it), sent once by an hourly background job:
  - committee members before a meeting whose agenda has been sent out,
  - authors of drafts before the submission deadline,
  - the secretariat before the send-out deadline,
  - members who have not signed an approved protocol a few days after approval,
  - the responsible user before a follow-up's due date, and once more when it is overdue.
- Settings for the reminders (days; 0 turns a reminder off): 1 day before the meeting, 2 days
  before deadlines and 3 days after approval by default.
- `occ openagenda:reminders:send` sends due reminders immediately.

### Changed

- Reminders and older notifications disappear when they are no longer relevant (meeting moved
  or started, item submitted, agenda sent out, protocol signed, follow-up done).

## [0.9.0] - 2026-12-04

### Changed

- `composer install` works again: `roave/security-advisories` (which conflicted with the platform
  PHP) is replaced by `composer audit` (`composer run audit:deps`, also for the vendor-bin tools).
  Minimum PHP is now 8.2, as required by Nextcloud 34.
- Psalm (level 2, unused-code detection) reports no issues; `psalm.xml` documents the few
  intended suppressions. php-cs-fixer (Nextcloud coding standard) reports no issues.
- Fixes found by Psalm: possible null access in the dashboard widget, the attachment version
  lookup and the decision view; deprecated Nextcloud APIs replaced (`IEmailValidator`,
  `isEnabledForAnyone`); unused methods removed.

### Added

- CI: browser E2E workflow (`.github/workflows/e2e-browser.yml`) that installs Nextcloud with
  SQLite and the demo data and runs `tests/e2e/demo-ui.mjs` in Chrome. The Node workflow also
  runs `npm test` and `npm run typecheck`.

## [0.8.0] - 2026-12-04

### Added

- Rich text for the long fields of an agenda item (presentation, recommendation, legal basis,
  financial impact). The item form uses the Nextcloud Text editor (headings, bold, italic,
  lists, tables, quotes, links …) when the Text app is installed, otherwise a plain text field
  where Markdown can be typed. The fields are stored as Markdown.
- Formatted display on the item page, in meeting proceedings, in sent-out agenda versions, in
  the HTML and PDF protocol and on the public portal. A shared allow-list renderer (PHP and
  TypeScript, tested against the same fixtures) escapes everything else, including HTML; links
  only for http(s) and mailto; images are shown as their alt text.
- Snapshots, protocols and publications record the text format (`textFormat: markdown`). Older
  versions have no marker and are still shown as plain text, exactly as they were sent out.
- TypeScript types for the internal and public API (`src/types.ts`); all API calls in the
  frontend are typed. `npm run typecheck` type-checks scripts and templates of all components;
  `npm test` checks the frontend renderer against the shared fixtures.

## [0.7.0] - 2026-12-04

### Added

- PDF protocol. "Åbn som PDF" on the protocol tab opens the protocol as a PDF (A4, Danish
  characters, page numbers, decision boxes, signatures and the content hash). The PDF is
  generated by OpenAgenda itself without external libraries, and users who may not read closed
  items get the same filtered version as in the HTML view. Journalization in OpenCase now
  uploads the protocol as PDF instead of HTML.
- Electronic signature of the protocol. Committee members sign the latest approved version
  with "Underskriv protokol" after re-entering their Nextcloud password (strict password
  confirmation). A signature is bound to the protocol's content hash, cannot be changed or
  withdrawn, and is shown as invalid if the content no longer matches. The protocol tab shows
  who has signed; the signatures are printed in the PDF. Audit: `protocol.signed`.
  Members who have not signed see "Underskriv beslutningsprotokollen" under "Kræver
  opmærksomhed" on the dashboard (protocols approved within the last 90 days). The
  notification and e-mail about the approved protocol say that it is ready for signature;
  the notification disappears when the member has signed.
- Follow-up of decisions ("Opfølgning"). The secretariat creates tasks on decided items with a
  responsible user, a due date and a description. The responsible user is notified and can
  update the status (not started, in progress, done) and a status note. New page "Opfølgning"
  with the filters assigned to me, active, overdue, closed and all; a follow-up tab on the item
  page and next to each decision under "Mødeafvikling" ("Tilføj opfølgning"); dashboard figures
  for overdue follow-ups and the user's own tasks. Audit:
  `follow_up.created`, `follow_up.updated`, `follow_up.status_changed`, `follow_up.deleted`.

## [0.6.0] - 2026-12-03

### Added

- Attachment download. On the item page, "Filer" lists an attachment's files with download
  links and warns if the document changed in OpenCase after the agenda was sent out. Access
  requires both read access to the item in OpenAgenda and to the document in OpenCase (as the
  user); downloads are audited (also in OpenCase's audit log).
- Files open in the browser (new tab) instead of being downloaded: PDF, images and text
  directly; HTML, SVG and XML inside a CSP sandbox (no script, opaque origin); Word, Excel,
  PowerPoint and OpenDocument files in Nextcloud's office viewer, as in OpenCase, when the user
  has access in OpenCase. Other formats, and "Hent" next to each file (`?download=1`), download.
- Item page: "Åbn sagen i OpenCase" and "Åbn i OpenCase" per attachment, shown only when the
  user can open the case/document in OpenCase. Adapter contract: `caseUrl()`, `documentUrl()`,
  `officeViewerUrl()`.
- Public portal: "Hent" for public attachments of published meetings. Only documents that were
  public when the agenda was sent out and are still public in OpenCase.
- Adapter contract: `listDocumentFiles()` and `openDocumentFile()` (mock: one generated text
  file per document; OpenCase app: FileService with the user's permissions).
- Optional setting "Bilag" (off by default): committee members may download attachments of
  items on the agenda sent out to them without their own OpenCase access. Only documents that
  are not confidential in OpenCase now; closed items and disqualification still apply. Such
  downloads are marked "via the agenda" in the audit log and attributed to the user in
  OpenCase's audit log. Adapter contract: `listDocumentFilesDelegated()` and
  `openDocumentFileDelegated()`.

### Fixed

- Public portal: long meetings can be scrolled. Nextcloud's public layout clips its content
  area, so the portal itself is now the scroll container.

## [0.5.0] - 2026-12-03

### Added

- Nextcloud notifications: committee members when the agenda is sent out (a corrected version
  replaces the earlier notice), when the time or place changes after that, and when the
  decision protocol is approved; the author when an item is approved, returned or decided;
  the secretariat when an item is submitted. Meeting notifications contain no item content.
- Optional e-mail to committee members (setting "Notifikationer", off by default), sent by a
  background job with a calendar attachment (.ics). Only public item titles are listed.
- Calendar: "Tilføj til kalender (.ics)" in the meeting menu, and a personal calendar
  subscription (menu "Kalenderabonnement" on the meetings page) with a secret link for
  "my committees" or "all meetings". The link can be renewed or turned off.

## [0.4.0] - 2026-12-03

### Added

- Register of politicians (menu item "Politikere"): add users, set and change their party,
  remove them (refused while they are committee members).

### Changed

- Only registered politicians can be committee members; the party belongs to the politician,
  not to each membership. Existing members were migrated to politicians with their party.
- Registered politicians have the politician role.

## [0.3.0] - 2026-12-02

### Added

- Political parties (reference table seeded with A, B, C, F, H, I, M, O, V, Æ, Ø, Å) and an
  optional party on committee members.
- Committee page with Info, Members and Meetings tabs; the Meetings tab is the meeting
  calendar limited to the committee.
- "New member" dialog (role, user search, political party).

### Changed

- Committee members are listed by role: chair, vice chair, members, substitutes.

## [0.2.0] - 2026-12-02

### Added

- Committee membership (chair, vice chair, member, substitute) managed by the secretariat.
- Per-item access rules: explicit grants to closed items and exclusions (disqualification),
  recorded in the decision protocol without the reason.
- Viewer-filtered protocol rendering for non-secretariat readers.
- User search endpoint for the secretariat.

### Changed

- Politicians can read closed items only for committees they are members of (or with an
  explicit grant); public items remain readable by all politicians once sent out.
- Integration tests always use the mock OpenCase adapter; the HTTP end-to-end test is skipped
  when the server is configured with the real OpenCase adapter.

## [0.1.1] - 2026-11-23

### Added

- OpenAgenda v0.1 end-to-end demo: committees, meetings, agenda items with OpenCase references,
  approval and immutable agenda snapshots, political treatment and decisions, forwarding between
  committees, decision protocol (HTML), idempotent journalization via a mock OpenCase adapter,
  public portal and API, audit log, role-based access control, demo seeder and tests.
