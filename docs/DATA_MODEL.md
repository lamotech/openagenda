# Datamodel – OpenAgenda v0.1

Alle tabeller har præfikset `oa_` (plus Nextclouds tabelpræfiks), en auto-increment `id` og en unik `uuid` (UUID v4).
Tidsstempler er UNIX-sekunder (UTC). Migration: `lib/Migration/Version000100Date20261123000000.php`.

```
Committee 1───* Meeting 1───* AgendaItem *───0..1 PoliticalCase ──(reference)──> OpenCase-sag
                   │              │ 1                    │ 1
                   │              └──1 Treatment *───────┘
                   │                    │ 1      └─ previous_treatment_id → Treatment (kæde ved videreførelse)
                   │                    └──0..1 Decision
                   ├──* AgendaSnapshot (version 1..n, uforanderlig)
                   ├──* Protocol (version 1..n, uforanderlig når godkendt) 1──* Journalization
                   └──* Publication (→ AgendaSnapshot, → Protocol)
AuditEvent (append-only, refererer objekter via uuid)
```

## Entiteter

| Entitet / tabel | Vigtige felter | Regler |
|---|---|---|
| `Committee` / `oa_committees` | name (unik), short_name, description, type (`standing_committee`, `finance_committee`, `city_council`, `special_committee`), active, secretariat_group (v0.11), next_item_number, next_item_number_year (v0.12) | Kan ikke slettes, hvis der findes møder. `secretariat_group` = Nextcloud-gruppe, hvis sekretærer betjener udvalget; null = alle sekretærer. `next_item_number` = næste punktnummer ved nummerering pr. udvalg (pr. år: for året `next_item_number_year`) |
| `Meeting` / `oa_meetings` | committee_id (FK), title, starts_at, ends_at, location, status | Status: `planned → agenda_preparation → agenda_published → in_progress → completed` (plus `agenda_preparation → planned`). `agenda_published` nås kun via udsendelse |
| `PoliticalCase` / `oa_pol_cases` | opencase_case_id, case_number*, title*, status (`open`/`decided`) | *Cachet visningskopi. Ét åbent politisk forløb pr. OpenCase-sag genbruges. Bliver `decided`, når et byråd træffer en endelig beslutning |
| `AgendaItem` / `oa_agenda_items` | meeting_id (FK), political_case_id (FK), title, summary, presentation, recommendation, legal_basis, financial_impact, attachments (JSON: documentId, title), is_public, sort_order, item_number (v0.12), status, rejection_reason, forwarded_from_item_id, created_by | Status: `draft → submitted → approved → published`. Afvisning: `submitted/approved → draft`. `item_number` (punktnummer) gives ved udsendelse og er det samme for alle brugere |
| `Treatment` / `oa_treatments` | political_case_id (FK), meeting_id (FK), agenda_item_id (FK, unik), recommendation, status (`pending`, `decided`, `forwarded`), treated_at, previous_treatment_id, forwarded_to_item_id | Ét punkt på ét møde. Oprettes ved udsendelse eller videreførelse og overskrives aldrig ved videreførelse |
| `Decision` / `oa_decisions` | treatment_id (FK, unik), decision_type, decision_text, decided_by, decided_at | Typer: `approved`, `rejected`, `approved_with_amendments`, `postponed`, `referred`. De to sidste typer, der har ændringer eller henvisning, kræver tekst. Låst når mødet er afsluttet, punktet er videreført eller protokollen er godkendt |
| `AgendaSnapshot` / `oa_snapshots` | meeting_id (FK), version, content (JSON), content_hash (SHA-256), created_by | Unik (meeting, version). Fra v0.8 har indholdet `textFormat: markdown` (punkternes lange felter er Markdown); ældre snapshots er almindelig tekst. Indeholder fastlåste OpenCase-dokumentversioner pr. bilag og tidligere behandlinger. Kan aldrig ændres |
| `Protocol` / `oa_protocols` | meeting_id (FK), version, status (`draft`/`approved`), content (JSON), html, content_hash, generated_*, approved_* | Kladden kan regenereres. Godkendelse kræver afsluttet møde og et aktuelt indhold. Godkendte versioner er uforanderlige; ny generering giver version+1 |
| `Journalization` / `oa_journalizations` | protocol_id (FK), opencase_case_id, idempotency_key (unik), status (`pending`/`succeeded`/`failed`), external_ref, error_message, attempts, payload_hash | Unik (protocol, case). En vellykket række sendes aldrig igen |
| `Publication` / `oa_publications` | meeting_id (FK), snapshot_id (FK), protocol_id (FK), status (`published`/`withdrawn`), content (whitelistet JSON) | Højst én aktiv pr. møde; ny offentliggørelse trækker den forrige tilbage |
| `CommitteeMember` / `oa_committee_members` (v0.2) | committee_id (FK), user_id, member_role (`chair`, `vice_chair`, `member`, `substitute`), valid_from, valid_until (v0.11, `YYYY-MM-DD`, inklusive, valgfri) | Unik (udvalg, bruger). Giver læseadgang til udvalgets lukkede punkter på udsendte dagsordener for møder inden for perioden (mødedatoen i Europe/Copenhagen). Slettes sammen med udvalget |
| `Politician` / `oa_politicians` (v0.4) | user_id (unik), party_id (FK, valgfri) | Register over politikere. Kun politikere kan være udvalgsmedlemmer. Partiet registreres her én gang. En registreret politiker har politikerrollen. Kan ikke fjernes, mens vedkommende er udvalgsmedlem |
| `PoliticalParty` / `oa_parties` (v0.3) | name (unik), list_letter (listebogstav), group_letter (gruppebogstav), active, sort_order | Referencedata. Migrationen indsætter de 12 partier A, B, C, F, H, I, M, O, V, Æ, Ø, Å idempotent (matchet på navn) |
| `ItemAccess` / `oa_item_access` (v0.2) | agenda_item_id (FK), user_id, access_type (`grant`/`exclude`), reason | Unik (punkt, bruger). `exclude` = inhabilitet og anføres i protokollen. Låst når mødets protokol er godkendt. Slettes sammen med punktet |
| `ProtocolSignature` / `oa_protocol_signatures` (v0.7) | protocol_id (FK), user_id, display_name, content_hash, signed_at, method (v0.13: `password`/`declaration`; tom = adgangskode) | Unik (protokol, bruger). Kun indsættelse. Gyldig, når `content_hash` er lig protokollens hash, og protokollen består integritetskontrollen. Kun den seneste godkendte version kan underskrives |
| `FollowUp` / `oa_follow_ups` (v0.7) | agenda_item_id (FK), title, description, responsible_user_id, due_date (`YYYY-MM-DD`), status (`open`, `in_progress`, `done`, `cancelled`), status_note, created_by, completed_by, completed_at | Kræver en beslutning på punktet. Overskredet = aktiv og fristen er før i dag (Europe/Copenhagen) |
| `oa_reminders` (v0.10) | reminder_key (unik, SHA-256 af type, objekt, trin og bruger), kind, object_uuid, user_id, sent_at | Log over sendte påmindelser, så hver påmindelse kun sendes én gang. Ingen entity; slettes efter 400 dage |
| `AuditEvent` / `oa_audit_events` | occurred_at, user_id, action, object_type, object_id, meeting_uuid, metadata (JSON) | Kun indsættelse. Metadata indeholder feltnavne og statusskift, ikke dokumentindhold |

## Mock-OpenCase (kun `MockOpenCaseAdapter`)

`oa_mock_cases`, `oa_mock_documents` (versions som JSON, access_level `public`/`internal`/`confidential`) og `oa_mock_journal` (unik idempotency_key).
Tabellerne simulerer OpenCase og er ikke en del af OpenAgendas egen domænemodel.

## Foreign keys

Der er foreign keys på alle centrale relationer: møde→udvalg, punkt→møde/politisk sag, behandling→punkt/møde/politisk sag, beslutning→behandling, snapshot/protokol/publikation→møde, journalisering→protokol, underskrift→protokol, opfølgning→punkt, publikation→snapshot/protokol, udvalgsmedlem→udvalg og adgangsregel→punkt.
Migrationer: `Version000100Date20261123000000` (v0.1) `Version000200Date20261202000000` (v0.2) `Version000300Date20261202120000` (v0.3: partier), `Version000400Date20261203000000` (v0.4: politikerregister; eksisterende udvalgsmedlemmer bliver politikere med deres parti) og `Version000401Date20261203000100` (fjerner `party_id` fra medlemskab efter kopieringen) og `Version000700Date20261204000000` (v0.7: underskrifter og opfølgning). Alle senere migrationer er kun tilføjelser.
Der er ingen kaskadesletning; sletning er kun tilladt for objekter uden afhængigheder.
