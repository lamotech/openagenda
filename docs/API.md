# API – OpenAgenda v0.1

## Generelt

- **Internt API:** `/index.php/apps/openagenda/api/v1/...`. Det kræver en Nextcloud-login. Browseren sender sessionscookie og `requesttoken` (CSRF) via `@nextcloud/axios`. API-klienter kan bruge basic auth / app-password med headeren `OCS-APIRequest: true`.
- **Offentligt API:** `/index.php/apps/openagenda/api/public/v1/...`. Det kræver intet login, understøtter kun GET og er rate-limited (120 kald/min pr. IP for anonyme).
- **Discovery (OCS, fra skeleton):** `GET /ocs/v2.php/apps/openagenda/api`.
- Alle id'er i API'et er UUID'er. Tidsstempler er UNIX-sekunder. Datoer i input accepteres som ISO 8601 (fx `2026-12-14T16:00:00Z`).
- Request bodies er JSON.
- TypeScript-typer for alle svar findes i `src/types.ts`.
- Punkternes felter `presentation`, `recommendation`, `legalBasis` og `financialImpact` er Markdown (v0.8). Snapshot-, protokol- og publikationsindhold har `textFormat: "markdown"`; mangler feltet, er teksten almindelig tekst (versioner fra før v0.8).

### Statuskoder og fejlformat

| Kode | Betydning |
|---|---|
| 200 / 201 | OK / oprettet |
| 401 | Ikke logget ind (Nextcloud) |
| 403 | Mangler rettighed (`{"error": "..."}`) |
| 404 | Findes ikke eller er ikke synligt for brugeren. Lukkede punkter giver 404, så deres eksistens ikke afsløres |
| 409 | Ugyldig statusovergang eller konflikt (fx dobbelt videreførelse, låst protokol) |
| 422 | Valideringsfejl: `{"error": "...", "fields": {"felt": "besked"}}` |
| 502 | Fejl i OpenCase-integrationen |
| 500 | Uventet fejl (detaljer logges, vises ikke) |

Svar for dagsordenspunkter indeholder `permissions` (edit, delete, submit, approve, reject, reorder, decide, forward). Flagene er kun vejledende for UI'et; serveren kontrollerer altid selv.

## Internt API (`/api/v1`)

### Bruger og overblik
| Metode | Sti | Beskrivelse | Rolle |
|---|---|---|---|
| GET | `/me` | Roller, capabilities, kommunenavn, adapternavn | alle |
| GET | `/dashboard` | Rollebaseret overblik: `kpis` (nøgletal), `upcomingMeetings`, `attention` (opgaver der kræver opmærksomhed: `kind`, `tone`, `meeting`, evt. `item`/`dueAt`), `myItems`, `recentDecisions`, `system` (kun administratorer). Frister styres af indstillingerne `deadlines.submissionDays`/`deadlines.sendOutDays` | alle med rolle |
| GET / PUT | `/settings` | Kommunenavn, rolle→gruppe-mapping og `openCase` (`adapter` = `mock` eller `opencase`, `publicInsightLevels`, `journalCategoryId`, `journalDocumentType`; read-only: `available`, `version`) | admin |
| GET | `/audit?objectType=&objectId=&meetingId=&limit=` | Auditlog (kun læsning). Fra v0.11 ser en sekretær kun hændelser for de udvalg, vedkommende betjener (plus hændelser uden udvalg) | sekretær, admin |

### Udvalg
| Metode | Sti | Body | Rolle |
|---|---|---|---|
| GET | `/committees?includeInactive=true` | – | alle |
| GET | `/committees/{id}` | – (v0.11: svaret har `secretariatGroup` (null = alle sekretærer) og `canManage`, om brugeren betjener udvalget; v0.12: `itemNumbering` og `nextItemNumber`) | alle |
| GET | `/committees/{id}/secretariat` | – (v0.12) Medlemmerne af udvalgets sekretariatsgruppe: `[{userId, displayName, isSecretary}]` sorteret efter navn; `isSecretary` = har sekretær- eller administratorrollen. Uden egen sekretariatsgruppe: medlemmerne af sekretærrollens gruppe | alle |
| POST | `/committees` | `name`*, `type`*, `shortName`, `description`, `active`, `secretariatGroup` (v0.11, kun admin; skal være en eksisterende Nextcloud-gruppe, null = alle sekretærer) | sekretær, admin |
| PUT | `/committees/{id}` | samme felter (delvist); v0.12: `nextItemNumber` (heltal ≥ 1, ved nummerering pr. udvalg) | udvalgets sekretariat, admin |
| DELETE | `/committees/{id}` | – (409 hvis der findes møder) | udvalgets sekretariat, admin |

### Møder
| Metode | Sti | Body / query | Rolle |
|---|---|---|---|
| GET | `/meetings?committeeId=&status=a,b&from=&to=&order=asc\|desc` (`from`/`to`: UNIX-tid for mødestart) | – | alle |
| GET | `/meetings/{id}` | Mødet, synlige punkter, snapshot-liste, `permissions`, `state` (`agendaChanged`, `protocolStatus`, `publiclyPublished`) | alle |
| POST | `/meetings` | `committeeId`*, `title`*, `startsAt`*, `endsAt`, `location` | sekretær |
| PUT | `/meetings/{id}` | samme (udvalg kan kun ændres, mens mødet er planlagt) | sekretær |
| DELETE | `/meetings/{id}` | kun planlagte møder uden punkter | sekretær |
| POST | `/meetings/{id}/status` | `status`: `planned`, `agenda_preparation`, `in_progress` eller `completed` (afslutning kræver beslutning på alle udsendte punkter) | sekretær |
| POST | `/meetings/{id}/publish-agenda` | `approveSubmitted` (bool). Godkender (valgfrit) og udsender og opretter et nyt snapshot (201) | sekretær |
| GET | `/snapshots/{id}` | Snapshot-indhold + `verified` (hash-kontrol). Lukkede punkter erstattes af en pladsholder for brugere uden adgang | alle |

### Dagsordenspunkter
| Metode | Sti | Body | Rolle |
|---|---|---|---|
| POST | `/items` | `meetingId`*, `title`*, `opencaseCaseId`, `summary`, `presentation`, `recommendation`, `legalBasis`, `financialImpact`, `isPublic`, `attachments` (`[{documentId}]`) | sagsbehandler (åbne møder), sekretær |
| GET | `/widget-icons/symbol/{name}/{tone}.svg`, `/widget-icons/date/{YYYY-MM-DD}/{tone}.svg` | Ikoner til widgets på Nextcloud-dashboardet (kun faste symboler og farver) | alle indloggede |
| GET | `/items` | `filter`*: `awaiting` (indsendte punkter) eller `mine` (egne punkter); `status` (kun `mine`) | `awaiting`: sekretær; `mine`: alle |
| GET | `/items/{id}` | Punkt + møde + `history` (tidligere behandlinger) | læseret jf. SECURITY.md |
| PUT | `/items/{id}` | samme felter, evt. `meetingId` (flyt) | ejer (kladde), sekretær |
| DELETE | `/items/{id}` | kun uden behandling | ejer (kladde), sekretær |
| POST | `/items/{id}/submit` | kræver sagsfremstilling og indstilling | ejer, sekretær |
| POST | `/items/{id}/approve` | – | sekretær |
| POST | `/items/{id}/reject` | `reason`* | sekretær |
| POST | `/items/{id}/move` | `direction`: `up` eller `down`, eller `position` (1-baseret, til træk-og-slip). Returnerer mødets punkter | sekretær |
| GET | `/items/{id}/history` | Behandlingshistorik for den politiske sag | læseret |
| PUT | `/items/{id}/decision` | `decisionType`*, `decisionText` (påkrævet for `approved_with_amendments` og `referred`). Mødet skal være `in_progress` | sekretær |
| POST | `/items/{id}/forward` | `meetingId`* (møde i et andet udvalg, senere dato, åben dagsorden). Returnerer det nye punkt (201) | sekretær |

### Udvalgsmedlemmer, adgangsregler og brugere (v0.2)
| Metode | Sti | Body / svar | Rolle |
|---|---|---|---|
| GET | `/committees/{id}/members` | `[{id, userId, displayName, role, roleLabel, party: {id, name, listLetter, groupLetter} \| null, validFrom, validUntil, current, createdAt}]` (v0.11: periode som `YYYY-MM-DD` eller null, `current` = medlem i dag), sorteret efter formand, næstformand, medlemmer, stedfortrædere og derefter navn | alle med rolle |
| GET | `/parties` | Aktive politiske partier i visningsrækkefølge: `[{id, name, listLetter, groupLetter}]` | alle med rolle |
| GET | `/politicians` | `[{id, userId, displayName, party, committees: [{id, name}]}]`, sorteret efter navn | alle med rolle |
| POST | `/politicians` | `userId`*, `partyId` (valgfri). 409 hvis brugeren allerede er politiker | sekretær, admin |
| PUT | `/politicians/{id}` | `partyId` (tom eller null = uden for parti) | sekretær, admin |
| DELETE | `/politicians/{id}` | 409 hvis politikeren er udvalgsmedlem | sekretær, admin |
| POST | `/committees/{id}/members` | `userId`*, `memberRole`* (`chair`, `vice_chair`, `member` eller `substitute`), `validFrom`, `validUntil` (v0.11, `YYYY-MM-DD`, inklusive). `userId` skal være en registreret politiker (ellers 422). Partiet hentes fra politikeren. 409 ved dublet (ret i stedet perioden), 422 ved ukendt bruger, rolle eller ugyldig periode | udvalgets sekretariat, admin |
| PUT | `/committees/{id}/members/{memberId}` | (v0.11) `memberRole`, `validFrom`, `validUntil` (delvist; null = åben). 422 hvis slutdatoen ligger før startdatoen | udvalgets sekretariat, admin |
| DELETE | `/committees/{id}/members/{memberId}` | – (sletter medlemskabet, også for tidligere møder; afslut det i stedet med `validUntil`) | udvalgets sekretariat, admin |
| GET | `/items/{id}/access` | `[{id, userId, displayName, type, typeLabel, reason, createdBy, createdAt}]` | sekretær, admin |
| POST | `/items/{id}/access` | `userId`*, `accessType`* (`grant`/`exclude`), `reason` (påkrævet ved `exclude`). 409 hvis brugeren allerede har en regel, eller protokollen er godkendt | sekretær, admin |
| DELETE | `/items/{id}/access/{ruleId}` | 409 hvis protokollen er godkendt | sekretær, admin |
| GET | `/users?search=` | Op til 20 brugere: `[{userId, displayName, roles}]` | sekretær, admin |

`GET /protocols/{id}` returnerer desuden `filtered` (true når HTML'en er en filtreret gengivelse for en ikke-sekretær). `/protocols/{id}/html` leverer den samme filtrerede gengivelse. Punkter har `permissions.manageAccess`.

### Kalender og notifikationer (v0.5)
| Metode | Sti | Body / svar | Rolle |
|---|---|---|---|
| GET | `/meetings/{id}/calendar.ics` | Mødet som iCalendar-fil (download). Ingen CSRF-token, så det virker som almindeligt link | alle med rolle |
| GET | `/me/calendar` | `{enabled, urls: {mine, all} \| null, memberOfCommittees}` | alle med rolle |
| POST | `/me/calendar/token` | Opretter et nyt hemmeligt link (et tidligere link holder op med at virke). Svar som `GET` | alle med rolle |
| DELETE | `/me/calendar/token` | Slår linket fra. Svar som `GET` | alle med rolle |
| GET | `/index.php/apps/openagenda/calendar/{token}/{mine\|all}.ics` | Abonnementsfeed uden login (tokenet identificerer brugeren). Møder fra det seneste år og frem, kun mødedata. Ukendt token: 404. Rate limit 60/min pr. IP | offentlig med token |

`PUT /settings` tager desuden `notifications: {email: bool}`, `attachments: {memberAccess: bool}` og `reminders: {meetingDays, deadlineDays, signatureDays}` (hele dage 0–30; 0 slår påmindelsen fra) og (v0.12) `itemNumbering` (`meeting`, `committee_year` eller `committee`) og (v0.13) `signingMethod` (`auto`: adgangskode, eller erklæring for brugere uden Nextcloud-adgangskode; `declaration`: altid erklæring). Et punkts `number` er det gemte punktnummer (det samme for alle brugere); null, indtil punktet er udsendt. Notifikationer har ingen egne endpoints; de vises via Nextclouds notifikations-app.

### OpenCase (via adapteren)
| Metode | Sti | Beskrivelse | Rolle |
|---|---|---|---|
| GET | `/opencase/cases?q=` | Søg i sager med brugerens OpenCase-rettigheder. Hver sag har de dokumenter, brugeren må se. Svaret indeholder `adapter` og `simulated` | sagsbehandler, sekretær, admin |
| GET | `/opencase/cases/{caseId}` | Sag + synlige dokumenter | alle med rolle |
| GET | `/opencase/cases/{caseId}/treatments` | Politiske behandlinger af sagen på tværs af udvalg og politiske sager (til fanen i OpenCase). Samme felter som `/items/{id}/history` uden `isCurrent`. Punkter, brugeren ikke kan læse, returneres med `restricted: true` og kun udvalg, møde og status. 404 hvis OpenCase ikke viser sagen for brugeren | alle indloggede brugere, der kan se sagen i OpenCase (ingen OpenAgenda-rolle krævet) |
| GET | `/opencase/documents/{documentId}` | Metadata og versioner. 403 hvis adapteren afviser adgang | alle med rolle |

### Protokol og journalisering
| Metode | Sti | Beskrivelse | Rolle |
|---|---|---|---|
| GET | `/meetings/{id}/protocols` | Versioner | sekretær, politiker, admin |
| POST | `/meetings/{id}/protocols` | Generér eller regenerér kladde (mødet skal være i gang eller afsluttet) | sekretær |
| GET | `/protocols/{id}` | Inkl. `html`, `verified` og (v0.7) `signing: {signable, canSign, signed, signatures: [{id, userId, displayName, signedAt, method, valid}], members: [{userId, displayName, signed}], method, signerName}`. `method` er `password` eller `declaration` (v0.13): for underskrifterne hvordan de er bekræftet, på `signing` hvordan den aktuelle bruger underskriver. `signerName` er brugerens visningsnavn | sekretær, politiker, admin |
| POST | `/protocols/{id}/approve` | Kræver afsluttet møde og aktuel kladde (ellers 409) | sekretær |
| GET | `/index.php/apps/openagenda/protocols/{id}/html` | Selvstændigt HTML-dokument (til print) | sekretær, politiker, admin |
| GET | `/index.php/apps/openagenda/protocols/{id}/pdf` | Protokollen som PDF (v0.7), `inline` med filnavnet `beslutningsprotokol-<udvalg>-<dato>-v<n>.pdf`. Samme filtrering som HTML'en; underskrifter og indholds-hash er med | sekretær, politiker, admin |
| POST | `/protocols/{id}/signatures` | Underskriv (v0.7). Kræver streng adgangskodebekræftelse: adgangskoden sendes i samme request (Basic auth med app-password afvises). 403 hvis ikke udvalgsmedlem, eller hvis brugeren skal underskrive med erklæring (`signing.method = declaration`). 409 hvis allerede underskrevet, hvis indholdet ikke stemmer med hashen, eller hvis versionen ikke er den seneste godkendte | udvalgsmedlemmer |
| POST | `/protocols/{id}/signatures/declaration` | Underskriv med erklæring (v0.13), for brugere uden Nextcloud-adgangskode (OpenID Connect, SAML) eller når indstillingen `signingMethod` er `declaration`. Body: `{confirmed: true, typedName, contentHash}`. `typedName` skal være brugerens visningsnavn (store/små bogstaver og mellemrum ignoreres), og `contentHash` den viste versions hash. 422 ved manglende erklæring eller forkert navn, 403 hvis brugeren skal underskrive med adgangskode, 409 som ovenfor og hvis `contentHash` ikke er protokollens | udvalgsmedlemmer |
| POST | `/protocols/{id}/journalize` | Idempotent. Svar: `created`, `skipped`, `failed`, `journalizations[]` | sekretær |
| GET | `/protocols/{id}/journalizations` | Status, ekstern reference, fejl, antal forsøg | sekretær, politiker, admin |

### Bilag (v0.6)
| Metode | Sti | Body / svar | Rolle |
|---|---|---|---|
| GET | `/items/{id}/attachments/{documentId}/files` | `{documentId, title, accessLevel, files: [{id, filename, mimeType, size, version}], sentOutVersion: {agendaVersion, versionId, versionNumber} \| null, currentVersion, changedSinceSentOut, viaAgenda}`. Filerne åbnes med `GET …/files/{fileId}/download` (inline i browseren, office-filer omdirigeres til office-visningen; `?download=1` henter altid originalen). `GET /items/{id}` har `openCaseLinks: {case, documents: {documentId: url}}`. `viaAgenda` er `true`, når adgangen kommer fra udvalgsmedlemsreglen og ikke fra brugerens egen OpenCase-adgang. 404 hvis punktet ikke kan læses, eller dokumentet ikke er bilag til punktet. 403 hvis OpenCase afviser brugeren | alle, der kan læse punktet |
| GET | `/items/{id}/attachments/{documentId}/files/{fileId}/download` | Filen som download (`Content-Disposition: attachment`, `nosniff`). Ingen CSRF-token. Logges som `attachment.downloaded` | som ovenfor |

### Opfølgning på beslutninger (v0.7)
| Metode | Sti | Body / svar | Rolle |
|---|---|---|---|
| GET | `/follow-ups?filter=mine\|active\|overdue\|closed\|all&committeeId=` | Opgaver med punkt, møde og beslutning (`item`, `meeting`, `decisionLabel`, `canReadItem`). Kun opgaver på punkter, brugeren må læse, plus brugerens egne | alle |
| GET | `/items/{id}/follow-ups` | Opgaver på punktet | alle, der kan læse punktet |
| POST | `/items/{id}/follow-ups` | `{title, description?, responsibleUserId?, dueDate? (YYYY-MM-DD)}`. Kræver en registreret beslutning (ellers 409). Den ansvarlige får en notifikation | sekretær |
| PUT | `/follow-ups/{id}` | Sekretær: alle felter og `status` (`open`, `in_progress`, `done`, `cancelled`). Den ansvarlige: kun `status` (ikke `cancelled`) og `statusNote` | sekretær, ansvarlig |
| DELETE | `/follow-ups/{id}` | Sletter opgaven | sekretær |

En opgave: `{id, title, description, responsible: {userId, displayName}, dueDate, overdue, status, statusLabel, statusNote, createdBy, createdAt, updatedAt, completedAt, completedByName, permissions: {edit, delete, updateStatus, cancel}}`. `GET /dashboard` har `kpis.overdueFollowUps` (sekretariat) og `kpis.myFollowUps`, og `attention` har opgaven `protocol_signature` (`version`, `approvedAt`) for udvalgsmedlemmer, der mangler at underskrive.

### Offentliggørelse
| Metode | Sti | Beskrivelse | Rolle |
|---|---|---|---|
| GET | `/meetings/{id}/publications` | Historik | alle |
| POST | `/meetings/{id}/publications` | Offentliggør (kræver udsendt dagsorden; beslutninger tages med, hvis der er en godkendt protokol) | sekretær |
| POST | `/publications/{id}/withdraw` | Træk tilbage | sekretær |

## Offentligt API (`/api/public/v1`)

| Metode | Sti | Svar |
|---|---|---|
| GET | `/meetings` | Liste over offentliggjorte møder: `meeting` (uuid, title, startsAt, location), `committee`, `municipality`, `hasDecisions`, `itemCount`, `publishedAt` |
| GET | `/meetings/{uuid}` | Det offentliggjorte dokument (404 hvis ikke offentliggjort eller trukket tilbage) |
| GET | `/meetings/{uuid}/items/{number}/attachments/{index}/files` | `{title, files: [{id, filename, mimeType, size, version}]}` for det offentlige bilag nr. `index` (0-baseret) på punkt `number`. 404 i alle andre tilfælde. Rate limit 120/min |
| GET | `/meetings/{uuid}/items/{number}/attachments/{index}/files/{fileId}` | Filen som download. Rate limit 60/min |

Et offentligt punkt indeholder **kun** felterne: `number`, `closed`, `title`, `caseNumber`, `summary`, `presentation`, `recommendation`, `legalBasis`, `financialImpact`, `attachments[{title, versionNumber}]` (kun offentlige dokumenter), `previousTreatments[{committeeName, meetingStartsAt, decisionLabel, decisionText}]` (kun offentlige behandlinger) og `decision{type, label, text}`.
Et lukket punkt returneres kun som `{"number": n, "closed": true, "title": "Lukket punkt"}`.

Eksempel:
```bash
curl https://<server>/index.php/apps/openagenda/api/public/v1/meetings
```
