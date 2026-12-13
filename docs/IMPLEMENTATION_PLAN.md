# OpenAgenda v0.1 – Implementeringsplan og status

## 1. Udgangspunkt (analyse af skeleton)

| Emne | Fund |
|---|---|
| App-id / namespace | `openagenda` / `OCA\OpenAgenda` (PSR-4 → `lib/`) |
| Nextcloud | Installeret server 34.0.0 (`appinfo/info.xml`: min 34, max 35) |
| PHP | Server kører PHP 8.3.6; `composer.json` kræver `^8.1` med platform 8.1 → kode skrives PHP 8.1-kompatibel (backed enums, readonly-properties) |
| Database | MySQL/MariaDB (`dbtype=mysql`) |
| Frontend | Vue 3.5 + `@nextcloud/vue` 9, Vite 7 via `@nextcloud/vite-config`, TypeScript |
| Eksisterende kode | `PageController` (FrontpageRoute `/`), `ApiController` (OCS "Hello world"), `Application` (IBootstrap), `templates/index.php`, `src/App.vue` |
| Routing | Attribut-baseret (`#[FrontpageRoute]`, `#[ApiRoute]`) – ingen `appinfo/routes.php` |
| Tests | PHPUnit 10.5 via `vendor-bin/phpunit`, `tests/bootstrap.php` forventer server-`tests/` (findes ikke i release-installationen) |
| Kvalitetsværktøjer | psalm, php-cs-fixer, rector, eslint, stylelint (vendor-bin) |
| OpenCase | Ingen integration i projektet. **Bemærk:** En separat Nextcloud-app `opencase` 1.3.0 er installeret på serveren. v0.1 integrerer bevidst **ikke** med den (se `OPENCASE_INTEGRATION.md`) – kun via `MockOpenCaseAdapter` |

Fundne fejl i skeleton:
- `vite.config.ts` pegede på `src/main.js`, men filen hedder `src/main.ts` → rettet.
- `composer install` fejler, fordi `roave/security-advisories` konflikter med platform-PHP 8.1. Løsning i udviklingsmiljøet: `composer dump-autoload` + `composer --working-dir=vendor-bin/phpunit install` (dokumenteret i README).
- `tests/bootstrap.php` krævede server-testbootstrap → udvidet med fallback til `lib/base.php`.

Verificerede Nextcloud-API'er (kontrolleret mod `/var/www/nextcloud/lib/public`):
`OCP\AppFramework\Db\{Entity,QBMapper,TTransactional}`, `OCP\Migration\SimpleMigrationStep`, `OCP\DB\Types`,
`OCP\AppFramework\Http\Attribute\{FrontpageRoute,ApiRoute,NoAdminRequired,NoCSRFRequired,PublicPage,AnonRateLimit,OpenAPI}`,
`OCP\AppFramework\Http\Template\PublicTemplateResponse`, `OCP\IGroupManager`, `OCP\IUserSession`, `OCP\IAppConfig`,
`OCP\AppFramework\Utility\ITimeFactory`. Foreign keys anvendes i core-apps (fx `mail`) og understøttes af `MigrationService`.

## 2. Implementeringsstruktur (modulær monolit)

```
lib/
  Domain/            Forretningsregler uden Nextcloud-afhængigheder
    Enum/            MeetingStatus, AgendaItemStatus, DecisionType, ... (statusmaskiner)
    Exception/       Domæneundtagelser (NotFound, Forbidden, Validation, InvalidTransition, Conflict)
    AccessPolicy     Ren rolle-/adgangspolitik (unit-testbar)
    Role, Permission
    SnapshotBuilder  Byggelogik + hash for uforanderlige snapshots
    PublicModel      Eksplicit whitelist af offentlige felter
  Service/           Application-lag (use cases, transaktioner, audit)
  Db/                Infrastructure: entiteter + QBMapper-repositories
  OpenCase/          Infrastructure: OpenCaseAdapterInterface, DTO'er, MockOpenCaseAdapter
  Migration/         Databasemigrationer
  Command/           occ-kommandoer (demo-seeder)
  Controller/        Presentation: interne JSON-API'er, offentligt API, sider
src/                 Presentation: Vue 3 (intern app + separat offentlig app)
```

## 3. Datamodel (oversigt – detaljer i DATA_MODEL.md)

`Committee` → `Meeting` → `AgendaItem` ← `PoliticalCase` (reference til OpenCase-sag)
`Treatment` (1 pr. dagsordenspunkt; peger på PoliticalCase, Meeting, AgendaItem, evt. forrige Treatment)
`Decision` (1 pr. Treatment), `AgendaSnapshot` (versioneret, uforanderlig), `Protocol` (versioneret, låses ved godkendelse),
`Journalization` (unik pr. protokol + OpenCase-sag → idempotens), `Publication` (kun fra snapshot/godkendt protokol), `AuditEvent` (append-only).
Alle entiteter har heltals-PK (krævet af `Entity`) + unik `uuid`, som bruges i API'et.

## 4. API (oversigt – detaljer i API.md)

Interne endpoints: `/index.php/apps/openagenda/api/v1/...` (session + CSRF-token).
Offentligt API: `/index.php/apps/openagenda/api/public/v1/...` (`#[PublicPage]`, kun GET, rate-limited).

## 5. Implementeringsrækkefølge og status

| Trin | Indhold | Status |
|---|---|---|
| 1 Fundament | Entiteter, migration, mappers, AuthorizationService | ✅ |
| 2 Udvalg og møder | Services, API, Vue-visninger, seeder | ✅ |
| 3 OpenCase og punkter | Adapter-interface, mock, søgning, editor | ✅ |
| 4 Godkendelse | Statusovergange, snapshot, udsendelse | ✅ |
| 5 Politisk behandling | Behandling, beslutning, videreførelse, historik | ✅ |
| 6 Protokol og journalisering | HTML-protokol, godkendelse, idempotent journalisering | ✅ |
| 7 Offentliggørelse | Publiceringsmodel, offentligt API, offentlig visning | ✅ |
| 8 Test og dokumentation | Unit-, integrations-, sikkerheds- og E2E-tests, docs | ✅ |

Alle trin er gennemført. Definition of Done er opfyldt; se afsnit 8 for dokumentation af hvert punkt.

### Tekniske beslutninger undervejs
- Appversionen er hævet fra 0.1.0 til 0.1.1, så `occ upgrade` kører migrationen på den allerede aktiverede app.
- Entity-defaults er sat til `null`. Ellers gemmes `isPublic = false` ikke (fundet af integrationstest; se ARCHITECTURE.md).
- ESLint-config er skiftet til `@nextcloud/eslint-config/vue3`, fordi standard-presetet ikke kan parse `<script setup lang="ts">`. `no-explicit-any` er slået fra, da API-svar endnu ikke er typede.
- `vendor/` tilføjet til `.gitignore`.

## 6. Tekniske risici

| Risiko | Håndtering |
|---|---|
| Ukendt rigtigt OpenCase-API | Kun interface + mock; ingen endpoints opfundet |
| Nextcloud-API-ændringer (NC 34/35) | Kun `OCP`-API'er, verificeret mod installeret kode |
| Foreign keys + migrationer på forskellige DB'er | Korte navne, FK'er kun på centrale relationer. Kun testet på MySQL |
| Snapshot-uforanderlighed | Mapper blokerer `update()`/`delete()`; SHA-256-hash gemmes og verificeres |
| Dobbeltjournalisering ved samtidige kald | Unik DB-constraint (protokol, sag) + idempotensnøgle til adapter |
| Lækage af lukkede punkter offentligt | Whitelist-model, separat controller og læsetabel, sikkerhedstests |

## 7. Teststrategi

- **Unit** (`tests/Unit`): statusmaskiner, beslutningstyper, videreførelsesregler, AccessPolicy, snapshot-hash, offentlig whitelist.
- **Integration** (`tests/Integration`): services mod rigtig database med midlertidige brugere (tilfældige adgangskoder, slettes efter test).
- **Sikkerhed** (`SecurityIntegrationTest` m.fl.): uautoriserede skriveoperationer, lukkede punkter, offentligt API, dokumentadgang via adapter.
- **E2E HTTP** (`EndToEndHttpTest`): hele scenariet via rigtige HTTP-kald mod den kørende Nextcloud.
- **E2E browser** (`tests/e2e/demo-ui.mjs`): hele scenariet i Chromium via brugerfladen.

## 8. Resultater (seneste kørsel, 23.11.2026)

| Kontrol | Resultat |
|---|---|
| `phpunit` (alle suites) | **OK – 77 tests, 432 assertions** (55 unit, 21 integration, 1 HTTP-E2E) |
| Browser-E2E `demo-ui.mjs` | **10/10 trin gennemført** (Chromium headless, midlertidige testbrugere) |
| `npm run lint` | 0 fejl, 0 advarsler |
| `npm run build` | OK |
| `occ upgrade` (migration) | OK; app 0.1.1 aktiveret |
| `occ openagenda:demo:seed` ×2 | Idempotent (ingen dubletter ved anden kørsel) |
| psalm / php-cs-fixer | **Ikke kørt** i v0.1 (composer-konflikt, løst i v0.9.0, se 8j). `php -l` er kørt på alle filer |

Definition of Done:
- Installation og migration: `occ upgrade` OK.
- Udvalg og møder oprettes via UI og API (tests og browser).
- OpenCase-søgning, punkt med sagsreference og placering på udvalgsmøde: browser-E2E trin 1–3.
- Godkendelse og udsendelse med uforanderligt snapshot: `AgendaPublicationIntegrationTest`, trin 4.
- Indstilling, videreførelse til byrådet, selvstændig byrådsbeslutning og historik: `TreatmentIntegrationTest`, trin 5–7.
- Protokol genereret og godkendt; idempotent journalisering: `ProtocolJournalizationIntegrationTest`, trin 8–9.
- Offentliggørelse med beskyttede lukkede punkter: `SecurityIntegrationTest`, `EndToEndHttpTest`, trin 10.
- Persistens: alle data i Nextclouds database. Læsning på tværs af separate PHP-processer er verificeret via HTTP-E2E; genstart af webserveren er **ikke** udført i testen.

## 8b. Tilføjet efter v0.1-demoen: OpenCase-adapter (mulighed B)

- `InProcessOpenCaseAdapter` bruger OpenCase-appen på samme server med brugerens egne rettigheder. Den vælges via `opencase_adapter` (default `mock`), se OPENCASE_INTEGRATION.md.
- Adapter-interfacet har fået eksplicit `?userId` på alle læsninger og `isSimulated()`.
- Tests: 6 nye unit-tests (stand-ins) og en opt-in live-læsetest mod OpenCase 1.3.0. Den er kørt som `admin` og bestod (10 assertions; den skriver "sag vist" i OpenCases auditlog).
- Fuld suite efter ændringen: **OK – 83 tests, 469 assertions**. Lint 0 fejl, build OK.
- **Journalisering mod rigtig OpenCase testet (24.11.2026):** Testsagen **2026-00129** "OpenAgenda testsag – journalisering af beslutningsprotokol (TEST)" (uuid `5ddcc25e-2173-4bee-a02c-ef268a5dc45d`, Afdeling C, ansvarlig `admin`) er oprettet i OpenCase. `OpenCaseInProcessJournalizationTest` gennemførte hele flowet (punkt på sagen → udsendelse → beslutning → godkendt protokol → journalisering) og bestod (16 assertions):
  - OpenCase-dokumentet **2026-00129-1** blev oprettet (type Referat, kategori Intern, oprettet af admin) med én fil, `beslutningsprotokol-v1.html`.
  - Andet kald gav 0 nye og 1 sprunget over. Et direkte gentaget adapterkald genkendte markøren, og der blev ikke oprettet et ekstra dokument eller en ekstra fil.
  - OpenAgenda-testdata er ryddet op. Dokumentet i OpenCase er bevaret som dokumentation.
- Fuld suite efter ændringen: 85 tests, 469 assertions, 2 sprunget over (de to opt-in live-tests).

## 8c. Fase 2: Udvalgsmedlemskab og adgang pr. udvalg og lukket punkt (v0.2.0, 02.12.2026)

- **Datamodel:** `oa_committee_members` og `oa_item_access`. Migration `Version000200Date20261202000000` er kun tilføjelse. Appversion 0.2.0, `occ upgrade` OK.
- **Domæne:** `ItemAccessContext`, `MemberRole` og `ItemAccessType`. `AccessPolicy::canReadItem` tager nu medlemskab, adgangstildeling og udelukkelse i betragtning (regler: se SECURITY.md).
- **Applikation:** `ItemAccessResolver` (cache pr. request), `CommitteeMemberService`, `ItemAccessService`, filtreret protokolvisning (`ProtocolService::htmlFor`) og inhabile medlemmer i protokolindholdet.
- **API:** medlemmer, adgangsregler og brugersøgning (se API.md).
- **UI:** medlemsliste og -administration på udvalgssiden, panelet "Adgang og inhabilitet" på punktsiden, note om filtreret protokol og danske oversættelser (39 nye strenge).
- **Adfærdsændring:** Politikere ser ikke længere lukkede punkter i udvalg, de ikke er medlem af.
- **Baseline-rettelser:** Integrationstestene brugte serverens adapter, som nu er sat til `opencase`, og nogle tests havde danske tekster efter l10n-omlægningen. Testene bruger nu altid mock-adapteren, og assertions er sproguafhængige. HTTP-E2E springes over, når serveren kører med den rigtige OpenCase.
- **Tests:** 7 nye tests (3 unit, 4 integration). Fuld suite: 92 tests, 447 assertions, 3 sprunget over (2 opt-in live-OpenCase og HTTP-E2E), 0 fejl. HTTP-røgtest af medlems-endpoints mod den kørende server: 201/409/403/200 som forventet.
- **Ikke gjort i denne fase:** browser-E2E af de nye skærme, sekretariat pr. udvalg og gyldighedsperiode for medlemskab (de to sidste kom i v0.11).

## 8d. Udvalgsside og politiske partier (v0.3.0, 02.12.2026)

- **Udvalgssiden** har fanerne Info, Medlemmer og Møder. Møder-fanen er mødekalenderen (komponenten `MeetingsCalendar`, som også bruges på `/meetings`), begrænset til udvalget.
- **Medlemmer:**
  - Listen er sorteret efter formand, næstformand, medlemmer og stedfortrædere og vises som tabel med parti.
  - Knappen "Nyt medlem" åbner en dialog med rolle, brugersøgning og politisk parti.
- **Partier:**
  - Tabellen `oa_parties` får de 12 partier ved migration `Version000300Date20261202120000`. Appversion 0.3.0, `occ upgrade` OK.
  - Medlemmer har et valgfrit `party_id`.
- **Tests:**
  - 1 ny integrationstest (sortering, parti og ukendt parti). Fuld suite: 93 tests, 454 assertions, 3 sprunget over, 0 fejl.
  - Browsertjek med midlertidige brugere: fire medlemmer tilføjet via dialogen i blandet rækkefølge vises som Formand, Næstformand, Medlem, Stedfortræder med partier. Ingen JavaScript-fejl.
- **Ikke implementeret:** redigering af et eksisterende medlems rolle eller parti (kræver fjern og tilføj igen) og administration af partilisten i UI'et.

## 8e. Politikerregister (v0.4.0, 03.12.2026)

- Ny tabel `oa_politicians` (bruger og parti) og nyt menupunkt **Politikere**. Siden har en liste med filter og knappen "Ny politiker" (dialog med brugersøgning og parti). Partiet ændres direkte i listen, og "Fjern" afvises, mens politikeren sidder i udvalg.
- Udvalgsmedlemmer vælges kun blandt registrerede politikere, og partiet vises fra politikeren.
- Migration: de 4 eksisterende medlemmer blev politikere med deres parti, og `party_id` er fjernet fra medlemskab (kopi før sletning).
- Politikerrollen gives også af registret. Grupperne virker som før.
- Rettet: `/openagenda/politicians` var ikke registreret som server-route, så direkte indlæsning fejlede. Fundet ved browsertest.
- Tests: fuld suite 93 tests, 0 fejl, 3 sprunget over. Browsertest: registrér politiker, skift parti og genindlæs, tilføj som formand, fjern afvist mens medlem. Ingen JavaScript-fejl. Midlertidige brugere og data er ryddet op.

## 8f. Notifikationer, e-mail og kalender (v0.5.0, 03.12.2026)

- **Notifikationer** (Nextcloud, klokken og push):
  - Udvalgsmedlemmer: dagsorden udsendt (en rettet version erstatter den tidligere notifikation), tid eller sted ændret efter udsendelse, og beslutningsprotokol godkendt.
  - Forfatteren: punkt godkendt (også når det godkendes ved udsendelse), sendt retur, eller beslutning registreret.
  - Sekretariatet: punkt indsendt.
  - Den, der udfører handlingen, får ingen notifikation. Notifikationen sendes efter transaktionen, og fejl logges uden at stoppe handlingen.
- **E-mail** (indstilling, slået fra som standard): `SendMeetingMailJob` sender til de aktuelle medlemmer med e-mailadresse, på deres sprog og med .ics-bilag. Kun titler på åbne punkter nævnes.
- **Kalender:**
  - "Tilføj til kalender (.ics)" i mødemenuen. Menuen vises nu altid.
  - "Kalenderabonnement" på mødesiden: et personligt hemmeligt link til "mine udvalg" eller "alle møder", med kopiér, webcal, nyt link og slå fra.
  - Feedet har stabilt UID pr. møde og stigende SEQUENCE.
- Ingen databaseændringer: tokenet er en brugerindstilling. Appversion 0.5.0, `occ upgrade` OK.
- **Tests:**
  - Nye tests: `IcsBuilderTest` (4) og `NotificationCalendarIntegrationTest` (5), der bruger notifikations-appens rigtige tabel og en optagende mailer.
  - `tests/bootstrap.php` indlæser nu notifications-appen, og integrationstestene rydder notifikationer til testbrugerne op.
  - Fuld suite: 111 tests, 588 assertions, 3 sprunget over, 0 fejl.
  - HTTP-røgtest: feed 200 `text/calendar` med 11 møder, ukendt token 404, efter "slå fra" 404, .ics 200 som download og 401 uden login.
  - Browsertest (dansk, midlertidig admin): abonnementsdialog, feed hentet, slå fra, .ics fra mødemenuen og indstillingssektionen. Ingen JavaScript-fejl.
- **Ikke gjort:** Der er ikke sendt en rigtig e-mail, fordi serveren ikke har en mailkonfiguration. Mailen er testet med en optagende mailer. Møder skrives ikke direkte ind i brugernes Nextcloud-kalender (CalDAV); abonnementet dækker behovet.

## 8g. Visning og download af bilag (v0.6.0, 03.12.2026)

- **Adapterkontrakt:** `listDocumentFiles` og `openDocumentFile`. Mock-adapteren har én genereret tekstfil pr. dokument. In-process-adapteren bruger `FileService` med brugerens id og skriver i OpenCases auditlog. Anonyme kald virker kun ved offentlig indsigtsgrad.
- **Internt** (`AttachmentService`): adgang kræver både, at brugeren må læse punktet i OpenAgenda, og at OpenCase giver adgang med brugerens id. Visningen viser udsendt og nuværende version og advarer ved ændringer. Downloads logges som `attachment.downloaded`.
  - UI: knappen "Filer" ved hvert bilag på punktsidens Info-fane.
- **Udvalgsmedlemsregel** (indstilling "Bilag", slået fra som standard): når OpenCase afviser brugeren, må medlemmer af mødets udvalg hente bilag, der var med på den udsendte dagsorden og ikke er fortrolige i OpenCase nu. Adapterkontrakten har fået `listDocumentFilesDelegated` og `openDocumentFileDelegated`. In-process-adapteren læser via `FileMapper`/`downloadInternal` og afviser indsigtsgrad 3–4.
- **Offentligt** (`PublicAttachmentService`): bilaget adresseres via punktnummer og position. Det kræver en aktiv publikation og et åbent punkt, og dokumentet skal have været offentligt ved udsendelse og være det i OpenCase nu. Ellers 404.
  - UI: "Hent" i portalen erstatter teksten "ikke tilgængeligt i demoen".
- Filer åbnes i browseren: passive formater inline, HTML/SVG/XML i en CSP-sandbox, office-filer i Nextclouds office-visning (som i OpenCase), resten som download. Punktsiden linker til sagen og bilagene i OpenCase. Ingen databaseændringer. Appversion 0.6.0, `occ upgrade` OK.
- **Tests:**
  - Nye tests: `AttachmentIntegrationTest` (3: adgang, inhabilitet, fremmed fil, offentlige regler og udvalgsmedlemsreglen) og 3 nye unit-tests af in-process-adapteren.
  - Fuld suite: 124 tests, 689 assertions, 3 sprunget over, 0 fejl (inkl. `FileDownloadTest` og unit-tests af links og office-visning).
- **Kontrol mod rigtig OpenCase:** filen i testdokumentet 2026-00129-1 blev listet og hentet som `admin` (1302 bytes). Anonymt og som ukendt bruger: ingen adgang. Delegeret læsning: det interne dokument blev listet for en bruger uden OpenCase-adgang, og tre dokumenter med indsigtsgrad 3 blev afvist.
- **HTTP og browser:**
  - HTTP-røgtest: sekretær uden OpenCase-adgang fik 403, dokument der ikke er bilag til punktet gav 404, og offentligt bilag uden publikation gav 404.
  - Browsertest: OpenCase-afvisningen vises i fil-panelet. Ingen JavaScript-fejl.
- **Ikke gjort:**
  - Ingen positiv browser- eller HTTP-download mod serveren, fordi den kører med den rigtige OpenCase, og de midlertidige testbrugere ikke har OpenCase-adgang. Den positive vej er dækket af integrationstest (mock) og direkte adapterkald (OpenCase).
  - Historiske versioner kan ikke hentes; det er altid den nuværende fil.

## 8h. PDF-protokol, underskrift og beslutningsopfølgning (v0.7.0, 04.12.2026)

- **PDF:** egen afhængighedsfri PDF 1.4-generator (`lib/Pdf`: Helvetica, WinAnsi, komprimerede streams, sidetal). `ProtocolPdfRenderer` laver A4-protokollen med beslutningsbokse, tidligere behandlinger, underskrifter og indholds-hash. Endpoint `/protocols/{id}/pdf` (inline, filtreret som HTML). Journalisering i OpenCase uploader nu PDF i stedet for HTML.
- **Underskrift:** tabellen `oa_protocol_signatures`. `ProtocolSignatureService` med streng adgangskodebekræftelse (`@nextcloud/password-confirmation` i UI'et). Underskriften er bundet til indholds-hashen. Kun udvalgsmedlemmer, kun seneste godkendte version (en nyere kladde blokerer ikke). Manglende underskrifter vises under "Kræver opmærksomhed" på overblikket. Notifikationen om den godkendte protokol beder om underskrift og forsvinder, når medlemmet har underskrevet.
- **Opfølgning:** tabellen `oa_follow_ups`. `FollowUpService`, `FollowUpController`, siden "Opfølgning", fanen "Opfølgning" på punktet, notifikation til den ansvarlige og dashboardtal.
- Migration `Version000700Date20261204000000`. Appversion 0.7.0, `occ upgrade` OK.
- **Tests:**
  - Nye tests: `ProtocolSigningFollowUpIntegrationTest` (3) og `PdfWriterTest` (4). Journaliseringstesten mod OpenCase forventer nu `application/pdf`.
  - Fuld suite: 132 tests, 872 assertions, 3 sprunget over, 0 fejl. ESLint og build OK.
- **Browsertest** (dansk, midlertidige brugere, ryddet op bagefter):
  - Politikeren underskrev via adgangskodedialogen ("1 af 1 udvalgsmedlemmer har underskrevet"). Samme kald uden adgangskode gav 403.
  - PDF'en blev hentet (200, `application/pdf`, korrekt filnavn) og gennemset visuelt.
  - Sagsbehandleren så den overskredne opgave under "Tildelt mig", satte den til udført, og den flyttede til "Afsluttede".
  - Sekretæren så fanen på punktet og dashboardtallet. Ingen JavaScript-fejl.
- **Ikke gjort:** ingen kvalificeret signatur (MitID/eIDAS) eller PAdES-signatur i selve PDF-filen. Ingen påmindelser før fristen. PDF'en bruger standardskrifttyper, så tegn uden for Windows-1252 erstattes.

## 8i. Rich text, TypeScript-typer og l10n (v0.8.0, 04.12.2026)

- **Rich text:** punktets fire lange felter redigeres i Nextcloud Text (`OCA.Text.createEditor`, indlæst via `LoadEditor`-eventet) og gemmes som Markdown. Uden Text-appen bruges et tekstfelt.
  - Egen allow-list-renderer i PHP (`lib/RichText/Markdown.php`) og TypeScript (`src/richtext.ts`) med fælles fixtures (29 tilfælde).
  - Visning: punktsiden, mødeafvikling, udsendte versioner, HTML- og PDF-protokol (lister, overskrifter) og den offentlige portal.
  - Formatmarkør `textFormat` i snapshot-, protokol- og publikationsindhold, så tidligere udsendte versioner vises uændret som tekst. Ingen databaseændringer.
- **TypeScript:** `src/types.ts` beskriver alle API-svar; `get/post/put/del` returnerer `unknown`, medmindre typen er angivet eller udledes, og alle `any` i komponenterne er fjernet. `npm run typecheck` tjekker scripts og templates (Vue language tools, som allerede er installeret via vite-plugin-dts; `vue-tsc` kunne ikke installeres i miljøet).
- **l10n:** var allerede på plads (engelske kildestrenge, `l10n/da.json`); punktet i køreplanen er derfor lukket.
- **Tests:**
  - Nye tests: `MarkdownTest` (fixtures, allow-list mod ondsindet input, PDF-blokke), protokol-PDF/HTML efter format og offentligt indhold med format. `npm test` kører de samme fixtures mod TypeScript-rendereren.
  - Fuld suite: 165 tests, 1010 assertions, 3 sprunget over, 0 fejl. ESLint, typecheck og build OK.
- **Browsertest** (midlertidige brugere, ryddet op): tekst skrevet i Text-editoren (afsnit, punktliste, fed) blev gemt som Markdown og vist formateret på punktsiden og i den offentlige portal. Et ældre felt med linjeskift blev bevaret, både urørt og efter redigering. Protokollens HTML beholdt linjeskiftet.
- **Kendt:** Nextcloud Text logger en tiptap-fejl i konsollen, når editoren lukkes (`editor view is not available` i Texts egen oprydning). Det påvirker ikke funktionen. Billeder og vedhæftninger fra editoren vises kun som tekst.

## 8j. Psalm, php-cs-fixer og browser-E2E i CI (v0.9.0, 04.12.2026)

- **Composer-konflikten:** `roave/security-advisories` er fjernet (den konflikterede med den fastlåste platform-PHP). I stedet kører `composer run audit:deps` (`composer audit` for appen og alle vendor-bin-værktøjer). Platform og krav er PHP 8.2 (minimum for Nextcloud 34). `composer install` virker nu.
- **Psalm 5** (niveau 2, `findUnusedCode`, `memoizeMethodCallResults`): 0 fejl uden baseline. Doctrine DBAL ligger i `vendor-bin/psalm` som ekstra stubs.
  - Undertrykt med begrundelse i `psalm.xml`: defensive casts/tjek af docblock-typede data, `?:` for tom streng, `array_values` på JSON-lister, ubrugte returværdier, Entity-`$id`, framework-klasser (controllere, migrationer, jobs).
  - Rettet: mulig null i dashboard-widget, bilagsversion og beslutningsvisning; `IEmailValidator` og `isEnabledForAnyone` i stedet for forældede API'er; typer på closures i OpenCase-adapteren; 7 ubrugte metoder fjernet; `@psalm-api` på metoder, der kun bruges af tests.
- **php-cs-fixer** (nextcloud/coding-standard): 0 afvigelser.
- **CI:** `psalm-matrix.yml` bruger `composer audit` i stedet for roave. Ny `e2e-browser.yml`: Nextcloud (laveste understøttede gren) med SQLite, PHP's indbyggede webserver, demo-data og tre testbrugere med tilfældige adgangskoder; kører `demo-ui.mjs` i runnerens Chrome og gemmer skærmbilleder ved fejl. `node.yml` kører desuden `npm test` og `npm run typecheck`.
- **Tests:** fuld PHPUnit-suite 165 tests, 1010 assertions, 3 sprunget over, 0 fejl. `npm test`, typecheck og ESLint OK.
- **Ikke verificeret:** workflowene er ikke kørt på GitHub endnu (kun YAML-syntaks og de enkelte kommandoer lokalt). E2E i CI er første kørsel mod SQLite og uden Text-appen (felterne er så almindelige tekstfelter, som testen forventer).

## 8k. Påmindelser (v0.10.0, 04.12.2026)

- **`ReminderService`** køres hver time af `ReminderJob` (og manuelt med `occ openagenda:reminders:send`). Påmindelser sendes som Nextcloud-notifikationer; e-mail går via notifikations-appen efter brugerens egne indstillinger.

  | Påmindelse | Modtager | Hvornår (standard) |
  |---|---|---|
  | Møde | udvalgsmedlemmer | 1 dag før et møde med udsendt dagsorden |
  | Indsendelse | forfatteren af en kladde | 2 dage før indsendelsesfristen |
  | Udsendelse | sekretariatet (sekretærer og administratorer) | 2 dage før udsendelsesfristen |
  | Underskrift | medlemmer uden underskrift | 3 dage efter godkendelse (protokoller godkendt inden for 30 dage) |
  | Opfølgning | den ansvarlige | 2 dage før fristen og én gang, når den er overskredet (inden for 7 dage) |

- **Kun én gang:** `oa_reminders` (migration 0.10) har en unik nøgle pr. type, objekt, trin og bruger. Indsættelsen "reserverer" påmindelsen, så parallelle kørsler ikke sender dobbelt. Trinnet er datoen (mødets start, fristen, protokolversionen, opfølgningens frist). En flyttet dato giver derfor en ny påmindelse, som erstatter den gamle.
- **Forsvinder af sig selv:** Notifier dropper påmindelser, der ikke længere er relevante. Udsendelse, indsendelse, underskrift og sletning af opgaver fjerner dem også aktivt.
- **Indstillinger:** `reminders.meetingDays`, `deadlineDays` og `signatureDays` (0–30, 0 = slået fra) i indstillingerne og API'et.
- **Tests:** `ReminderIntegrationTest` (4 tests). Kørslen begrænses til testens egne udvalg, og sekretariatsrollen peger midlertidigt på en testgruppe, så rigtige brugere ikke får påmindelser. Fuld suite: 169 tests, 1054 assertions, 3 sprunget over, 0 fejl. Psalm, php-cs-fixer, ESLint, typecheck og build OK.
- **Ikke gjort:** egen e-mail med kalenderinvitation ved påmindelser (kun via notifikations-appen), og brugerens mulighed for at fravælge enkelte påmindelsestyper.

## 8l. Sekretariat pr. udvalg og valgperioder (v0.11.0, 04.12.2026)

- **Migration 0.11:** `oa_committees.secretariat_group` og `oa_committee_members.valid_from`/`valid_until` (`YYYY-MM-DD`, inklusive). Alle felter er valgfrie, så eksisterende data opfører sig som før.
- **Sekretariat pr. udvalg:**
  - `AuthorizationService::managesCommittee()` afgør, om en aktør betjener et udvalg: admin altid; sekretær hvis udvalget ikke har en gruppe, eller sekretæren er i gruppen.
  - `inCommittee()`/`inMeeting()` giver en indsnævret aktør (`Actor::withoutSecretariat()`) for sekretærer uden for udvalget. Den bruges i alle services, før `AccessPolicy` spørges; politikken er uændret.
  - Oversigt, auditlog, notifikationer om indsendte punkter og påmindelser om udsendelse filtreres på de udvalg, sekretæren betjener.
  - Udvalgets svar har `secretariatGroup` og `canManage`. UI'et viser kun redigering, nye møder og medlemsadministration for udvalg, brugeren betjener. Sekretariatsgruppen kan kun sættes af administratorer (felt i udvalgsdialogen).
- **Valgperioder:**
  - Adgang til lukkede punkter, inhabilitetsliste, underskrift, notifikationer, mails og påmindelser følger medlemskabet på mødedagen (`Meeting::localDate()`, Europe/Copenhagen).
  - Oversigt, kalendertælling og politikerregistret bruger dagens dato. En politiker kan ikke fjernes fra registret, mens vedkommende har et medlemskab (uanset periode).
  - Nyt endpoint `PUT /committees/{id}/members/{memberId}` (rolle og periode). Medlemsfanen viser periode, deler nuværende og tidligere/kommende medlemmer op og har "Rediger" og "Afslut medlemskab" (slutdato i dag).
- **Tests:** `CommitteeSecretariatPeriodTest` (2 tests, 54 assertions): alle sekretariatshandlinger som sekretær uden for udvalget, og adgang/underskrift/påmindelser før, under og efter en periode. Fuld suite: 171 tests, 1108 assertions, 3 sprunget over, 0 fejl. Psalm, php-cs-fixer, ESLint, typecheck og build OK.
- **Browsertest** (midlertidige brugere, ryddet op): info viser sekretariatet, medlem redigeret til en kommende periode (flyttet til "Tidligere og kommende medlemmer"), browseren afviser slutdato før startdato, medlemskab afsluttet i dag.
- **Ikke gjort:** flere perioder pr. medlem (genindtræden efter pause), læseadgang for sekretærer til andre udvalg, sekretariat pr. udvalg i politikerregistret.

## 9. Kendte begrænsninger og næste fase

Begrænsninger: se SECURITY.md (sikkerhed) og OPENCASE_INTEGRATION.md (mock). Desuden:
- Beslutningstekster, resumé og opfølgning er almindelig tekst (kun punktets fire lange felter er rich text).
- Kun dansk oversættelse (kildestrengene er engelske).
- Ingen OpenAPI-spec for det interne API.
- Kun MySQL er testet lokalt; browser-E2E i CI kører mod SQLite.

Næste fase (forslag, prioriteret):
1. ~~OpenCase-adapter mod den installerede `opencase`-app~~ (in-process implementeret; protokollen journaliseres som PDF fra v0.7). Næste: journaliseringstest mod en dedikeret testsag og aftale med OpenCase-teamet om stabil kontrakt (mulighed C).
2. ~~Udvalgsmedlemskab og adgang pr. udvalg og lukket punkt~~ (v0.2.0), ~~sekretariat pr. udvalg og valgperioder~~ (v0.11.0). Rest: flere perioder pr. medlem.
3. ~~Notifikationer og e-mail ved udsendelse; kalenderintegration af møder~~ (v0.5.0), ~~påmindelser før møder og frister~~ (v0.10.0). Rest: rigtig mailtest.
4. ~~Sikker offentlig og intern visning og download af bilag via OpenCase~~ (v0.6.0). Rest: download af den udsendte version, når dokumentet er ændret.
5. ~~PDF-protokol, digital underskrift og protokolopfølgning (beslutningsopfølgning)~~ (v0.7.0), ~~påmindelser om underskrift og opfølgningsfrister~~ (v0.10.0). Rest: kvalificeret signatur (MitID/eIDAS).
6. ~~Rich-text-editor (fx Nextcloud Text), l10n og TypeScript-typer for API'et~~ (v0.8.0). Rest: rich text i beslutningstekster, OpenAPI-spec.
7. ~~Psalm og php-cs-fixer i CI (løs composer-konflikten), og browser-E2E i CI~~ (v0.9.0). Rest: PHPUnit i CI (kræver notifications-appen og en database), verificering af workflowene på GitHub.
