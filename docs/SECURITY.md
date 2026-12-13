# Sikkerhed – roller, rettigheder og kendte begrænsninger

## Autentifikation og CSRF

- Det interne API kræver Nextcloud-login (`#[NoAdminRequired]`, men ikke `#[PublicPage]`). Nextclouds CSRF-kontrol er aktiv på alle interne endpoints.
- Kun tre typer endpoints er offentlige (`#[PublicPage]`): `/public` (portalsiden), `/api/public/v1/*` (kun GET, `#[AnonRateLimit(120/60s)]`) og kalenderfeedet `/calendar/{token}/{scope}.ics` (hemmeligt token, `#[AnonRateLimit(60/60s)]`).
- Protokollens HTML-visning (`/protocols/{id}/html`) er en GET uden sideeffekter. Den kræver login og rettighed og leveres med en CSP, der kun tillader inline-styles.

## Roller

Roller afledes **på serveren** af medlemskab af Nextcloud-grupper. Klientens rolleangivelse bruges aldrig.

| Rolle | Default-gruppe | Bemærkning |
|---|---|---|
| admin | `openagenda_admins` | Nextcloud-administratorer har altid rollen |
| secretary | `openagenda_secretaries` | |
| caseworker | `openagenda_caseworkers` | |
| politician | `openagenda_politicians` | |

Gruppenavnene kan ændres under Indstillinger (kun admin). Desuden har enhver bruger i **politikerregistret** (menupunktet Politikere, v0.4) politikerrollen, uanset gruppemedlemskab. Brugere uden rolle får "Ingen adgang".

## Rettighedsmatrix (`lib/Domain/AccessPolicy.php`)

| Handling | admin | secretary | caseworker | politician |
|---|---|---|---|---|
| Konfigurere demoen | ✔ | | | |
| Oprette og redigere udvalg og møder, skifte mødestatus | ✔ | ✔ | | |
| Søge i OpenCase | ✔ | ✔ | ✔ | |
| Oprette punkt | ✔¹ | ✔¹ | ✔ (møder i `planned`/`agenda_preparation`) | |
| Redigere og slette punkt | ✔² | ✔² | egne kladder | |
| Indsende punkt | ✔ | ✔ | egne kladder | |
| Godkende, afvise, ændre rækkefølge, udsende dagsorden | ✔ | ✔ | | |
| Registrere beslutning, videreføre | ✔ | ✔ | | |
| Læse protokol | ✔ | ✔ | | ✔ (filtreret) |
| Administrere udvalgsmedlemmer og adgangsregler pr. punkt, søge brugere | ✔ | ✔ | | |
| Generere og godkende protokol, journalisere, offentliggøre | ✔ | ✔ | | |
| Læse auditlog | ✔ | ✔ | | |

¹ Også supplerende punkter på en udsendt dagsorden.
² Også udsendte punkter, så længe mødet ikke er startet. Rettelsen bliver først synlig ved en ny snapshot-version.

**Læseadgang til punkter:**
- Sekretariat og admin ser alt. Fra v0.11 gælder det kun i de udvalg, sekretæren betjener (se nedenfor).
- Sagsbehandlere ser egne punkter, alle *offentlige* punkter og lukkede punkter, de har fået eksplicit adgang til.
- Politikere ser udsendte punkter på møder, hvis dagsorden er udsendt: alle *offentlige* punkter samt *lukkede* punkter i udvalg, de er medlem af, eller som de har fået eksplicit adgang til.
- **Udelukkelse (inhabilitet)** fjerner adgangen til et lukket punkt, også for medlemmer, ejeren og brugere med eksplicit adgang. Offentlige punkter forbliver læselige. Sekretariatet kan ikke udelukkes.
- Ulæselige punkter giver 404 og vises som "Lukket punkt" i snapshots, historik og protokol.

**Udvalgsmedlemskab og adgangsregler** (fra v0.2):
- Sekretariatet vedligeholder medlemmer pr. udvalg (formand, næstformand, medlem, stedfortræder) og regler pr. punkt (`grant` = adgang, `exclude` = udelukket/inhabil).
- Regler for et møde låses, når protokollen er godkendt.
- Auditloggen registrerer bruger og regeltype. **Begrundelsen logges ikke**, fordi den kan indeholde personlige forhold. Den gemmes kun på reglen og vises for sekretariatet.
- **Protokol:** Sekretariatet ser den officielle, lagrede protokol. Andre læsere, dvs. politikere, får en filtreret gengivelse, hvor punkter, de ikke må læse, er erstattet af en pladsholder. Den lagrede protokol og dens hash ændres ikke.
- Inhabile medlemmer anføres med navn (uden begrundelse) i protokollen. De indgår ikke i den offentlige publikation.

**Adgang til appen:** Appen er aktiveret for alle i Nextcloud, men kun brugere med en rolle kan bruge den. `AppAccessMiddleware` afviser alle interne ruter med 403 for brugere uden rolle, og app-menuen viser kun OpenAgenda for brugere med en rolle (`NavigationListener`). Undtaget er offentlige ruter (`#[PublicPage]`) og ruter med `#[NoRoleRequired]`. Sidstnævnte bruges kun af `GET /api/v1/opencase/cases/{caseId}/treatments` (fanen "Politiske behandlinger" i OpenCase), som selv kontrollerer adgangen til sagen. **Brug ikke Nextclouds "Begræns til grupper" på appen:** Så fjerner Nextcloud alle appens ruter for besøgende uden login, også den offentlige portal, det offentlige API og kalenderfeeds. Repair-step `RemoveGroupLimit` fjerner én gang den begrænsning, som tidligere versioner satte.

**Sekretariat pr. udvalg og valgperioder** (v0.11):
- Et udvalg kan have en *sekretariatsgruppe* (Nextcloud-gruppe). Så har kun sekretærer i gruppen sekretariatsrettigheder i udvalget. Medlemmer af en sekretariatsgruppe har sekretærrollen, også uden at være i sekretærgruppen fra indstillingerne. Et udvalg uden egen gruppe betjenes af sekretærgruppen fra indstillingerne. Kun administratorer kan sætte gruppen, og den skal findes. Administratorer betjener altid alle udvalg.
- Over for andre udvalg behandles sekretæren som en almindelig bruger uden rolle: vedkommende kan bruge appen, men har kun adgang til offentlige, udsendte punkter, egne punkter og punkter med eksplicit adgang. Det gælder alle sekretariatshandlinger: udvalg og medlemmer, møder, punkter (godkendelse, afvisning, flytning), udsendelse, beslutninger og videreførelse (afgøres af det afgivende udvalgs sekretariat), protokol, journalisering, offentliggørelse, opfølgning og adgangsregler.
- Rollen indsnævres i servicelaget ved hvert indgangspunkt, før `AccessPolicy` spørges. Politikken selv er uændret. `CommitteeSecretariatPeriodTest` kører alle sekretariatshandlinger som en sekretær uden for udvalget og forventer afvisning.
- Oversigt, notifikationer, påmindelser (fx udsendelsesfrist) og auditloggen viser kun sekretærens egne udvalg. Hændelser uden udvalg (fx indstillinger, politikerregistret) ses stadig af alle sekretærer.
- Politikerregistret er fælles for alle sekretærer. Når en politiker registreres, tilføjes brugeren til politikerrollens Nextcloud-gruppe (oprettes, hvis den mangler), så vedkommende får adgang til appen. Fjernes politikeren, bevares gruppemedlemskabet.
- **Valgperiode:** et medlemskab kan have en start- og slutdato (inklusive). Adgang til lukkede punkter, underskrift af protokollen, notifikationer, mails og påmindelser for et møde følger medlemskabet på *mødedagen* (Europe/Copenhagen). Et afsluttet medlem bevarer således adgangen til møderne i sin periode, men får ikke adgang til senere møder. Sletning af et medlemskab fjerner også den historiske adgang.

## Lukkede punkter og offentlighed

- Offentligt indhold bygges **kun** ud fra uforanderlige snapshots og godkendte protokoller via en eksplicit whitelist (`PublicContentFactory`).
- Lukkede punkter reduceres til `{number, closed: true, title: "Lukket punkt"}`. Sagsnummer, titel, tekster og beslutning udelades.
- Kun bilag, som OpenCase-adapteren klassificerede som `public` ved udsendelsen, nævnes (titel og version, intet indhold). Dokumenter med ukendt adgangsniveau behandles som fortrolige.
- Det offentlige API læser kun `oa_publications` og har ingen adgang til de interne tabeller.

## Notifikationer, e-mail og kalender (v0.5)

- Notifikationer om et møde (udsendt dagsorden, ændret tid/sted, godkendt protokol) indeholder kun udvalg, mødetitel og tidspunkt, aldrig punkter. Notifikationer om et punkt går kun til forfatteren eller sekretariatet. Teksten bygges, når notifikationen vises, ud fra de aktuelle data. Notifikationer om slettede møder eller punkter vises ikke.
- **Påmindelser (v0.10)** sendes af et baggrundsjob hver time som Nextcloud-notifikationer, hver kun én gang (`oa_reminders`):
  - Mødepåmindelse til udvalgsmedlemmer, kun når dagsordenen er udsendt, og uden punkter.
  - Indsendelsesfrist til forfatteren af en kladde (punktets titel, som forfatteren selv har skrevet).
  - Udsendelsesfrist til sekretariatet.
  - Underskrift til medlemmer, der ikke har underskrevet den seneste godkendte protokol.
  - Opfølgningsfrist til den ansvarlige (opgavens titel, som den ansvarlige i forvejen ser).
  - Påmindelser, der ikke længere er relevante (mødet er startet, punktet indsendt, dagsordenen udsendt, protokollen underskrevet, opgaven afsluttet), vises ikke.
- E-mailen er slået fra som standard. Den nævner kun titler på åbne punkter; lukkede vises som "Lukket punkt". Den sendes af et baggrundsjob til de aktuelle udvalgsmedlemmer, ikke til den, der udløste den.
- Kalenderfeedet er en offentlig URL med et hemmeligt token (40 tegn, `ISecureRandom`), gemt som brugerindstilling. Feedet bygges med brugerens aktuelle adgang: deaktiverede brugere og brugere uden rolle giver 404. Det indeholder kun mødedata og et link til OpenAgenda, aldrig punkter. Linket kan fornys eller slås fra, og det logges i auditloggen. Tokenet ligger i klartekst i databasen (som Nextclouds delingslinks).

## Bilag: visning og download (v0.6)

- **Internt** skal to uafhængige kontroller begge bestå:
  1. OpenAgenda: brugeren må læse punktet (rolle, lukket punkt, medlemskab, tildeling, inhabilitet), og dokumentet er bilag til punktet.
  2. OpenCase: adapteren spørges med brugerens eget id.
  Som standard kan en politiker uden læseadgang i OpenCase altså ikke hente bilag, heller ikke på egne udvalgs punkter.
- **Udvalgsmedlemsreglen** (indstillingen `attachments_member_access`, slået fra som standard) er det eneste sted, hvor OpenAgenda giver bredere adgang end OpenCase. Når OpenCase afviser brugeren, må brugeren alligevel hente filerne, hvis alt følgende gælder:
  - brugeren må læse punktet i OpenAgenda (kontrol 1 ovenfor, inklusive lukkede punkter og inhabilitet);
  - brugeren er medlem af mødets udvalg;
  - dokumentet var bilag til punktet på den senest udsendte dagsorden;
  - dokumentet er ikke fortroligt i OpenCase nu. Adapteren afgør det selv: indsigtsgrad 3 og 4 afvises altid.

  Filerne læses i systemkontekst. Downloaden logges i OpenAgenda med `viaAgenda: true` og i OpenCases auditlog i brugerens navn. Indstillingen kan kun ændres af administratorer.
- **Offentligt** kan man kun hente et bilag, når mødet er offentliggjort (ikke trukket tilbage), punktet er åbent, og dokumentet både var `public` i den udsendte version og er offentligt i OpenCase nu. Bilaget adresseres med punktnummer og position, så OpenCase-id'er ikke eksponeres. Alle afvisninger giver 404.
- Der hentes altid den nuværende fil. Den interne visning advarer, hvis dokumentet er ændret siden udsendelsen.
- Filer åbnes i browseren, men aktivt indhold kan ikke køre i appens origin. Alle svar har `X-Content-Type-Options: nosniff`, og MIME-typen fra OpenCase valideres.
  - PDF, billeder (ikke SVG), tekst, lyd og video vises inline med Nextclouds strenge standard-CSP.
  - HTML, SVG og XML vises inline under `Content-Security-Policy: sandbox; default-src 'none'; …`. Det giver en opak origin uden scripts, formularer og netværk.
  - Office-filer omdirigeres, som i OpenCase selv, til Nextclouds office-visning (`/f/{id}`). Det sker kun for brugere med egen læseadgang i OpenCase, og visningen logges i OpenCases auditlog. Brugere, der har adgang via udvalgsmedlemsreglen, får filen som download.
  - Alle andre formater, og `?download=1`, leveres som `attachment`.
- Links til sagen og bilagene i OpenCase vises kun, når brugeren selv kan åbne dem i OpenCase.
- Interne downloads logges i OpenAgendas auditlog (`attachment.downloaded`) og, med den rigtige adapter, i OpenCases auditlog. Anonyme downloads logges ikke pr. person.

## Protokol-PDF, underskrift og opfølgning (v0.7)

- **PDF:** genereres fra samme filtrerede indhold som HTML-visningen. En bruger, der ikke må læse et lukket punkt (fx ved inhabilitet), får heller ikke punktet i PDF'en. Ingen eksterne biblioteker; der indlejres ingen skrifttyper, scripts eller links.
- **Underskrift** er en intern elektronisk underskrift, ikke en kvalificeret signatur (MitID/eIDAS):
  - Kun medlemmer af mødets udvalg kan underskrive (fra v0.11: medlemmer på mødedagen), kun den seneste godkendte version og kun én gang.
  - Endpointet kræver *streng* adgangskodebekræftelse (`PasswordConfirmationRequired(strict: true)`): adgangskoden skal sendes i selve requesten. En gammel bekræftelse i sessionen eller et app-password er ikke nok.
  - (v0.13) Brugere, der logger ind via OpenID Connect eller SAML, har ingen Nextcloud-adgangskode, og Nextcloud springer adgangskodebekræftelsen over for dem. `SigningMethodResolver` genkender dem med Nextclouds egne regler (`IPasswordConfirmationBackend::canConfirmPassword()`, backends `user_saml`/`user_globalsiteselector`, token-scopet `password-unconfirmable`). De afvises på adgangskode-endpointet (403), som de ellers ville komme igennem uden nogen bekræftelse, og underskriver i stedet med erklæring (`POST …/signatures/declaration`): en aktiv afkrydsning, brugerens eget visningsnavn indtastet og hashen af den viste version (409, hvis protokollen er ændret). Indstillingen `signingMethod = declaration` gør erklæringen obligatorisk for alle. Metoden gemmes på underskriften (`method`) og står i auditloggen og PDF'en. Begge metoder er simple elektroniske underskrifter med samme bevis: autentificeret session, tidsstempel, indholds-hash og auditlog.
  - Underskriften gemmer protokollens indholds-hash. Ændres protokollens indhold eller hash senere, vises underskriften som ugyldig, og nye underskrifter afvises (409).
  - Underskrifter kan ikke ændres eller trækkes tilbage, og de logges (`protocol.signed`).
- **Opfølgning:** kun sekretariatet opretter, ændrer og sletter opgaver. Den ansvarlige kan kun ændre status og statusnote og kan ikke annullere. Opgaver er synlige for dem, der må læse punktet, og for den ansvarlige. Den ansvarlige ser kun opgavens titel og beslutningstype for et lukket punkt, ikke punktet selv. Alle ændringer logges på punktet.

## Rich text (v0.8)

- Punkternes lange felter gemmes som Markdown og vises aldrig som rå HTML. Både serveren (`lib/RichText/Markdown.php`: HTML-protokol og PDF) og frontenden (`src/richtext.ts`: UI og offentlig portal) bruger en allow-list-renderer: al tekst escapes, og kun faste elementer uden attributter dannes (afsnit, overskrifter, lister, citater, kode, tabeller, fremhævning).
- Links dannes kun for `http(s):` og `mailto:` og får `rel="noopener noreferrer nofollow" target="_blank"`. Billeder vises kun som alt-tekst, så intet hentes fra andre servere.
- De to renderere testes mod de samme fixtures (`tests/fixtures/richtext.json`), og en unit-test kontrollerer, at ondsindet input kun giver tilladte elementer og attributter.
- Nextcloud Text-editoren kører i brugerens browser og gemmer kun Markdown via OpenAgendas API; serveren validerer ikke formatet, da alt escapes ved visning.

## Dokumentadgang

Adgang til OpenCase-sager og -dokumenter afgøres af adapteren, som altid kaldes med den konkrete brugers id. OpenAgenda tjekker adapterens beslutning ved søgning, når bilag tilknyttes, og i dokument-endpointet.
- **Mock:** eksplicit politik `public`/`internal`/`confidential` (se OPENCASE_INTEGRATION.md).
- **OpenCase-appen (`opencase_adapter=opencase`):** OpenCases egen adgangsmodel via `PermissionService`, `CaseService` og `DocumentService` med brugerens id. Fejl betyder afvist adgang. Intet dokument er offentligt, medmindre indsigtsgrader er konfigureret i `opencase_public_insight_levels`.

## Integritet og sporbarhed

- Snapshots og godkendte protokoller er forseglet med SHA-256 over kanonisk JSON, og integriteten verificeres ved visning og offentliggørelse.
- Repository-laget blokerer ændring og sletning af snapshots, godkendte protokoller og audit-events.
- Auditloggen har kun et læse-endpoint. Den registrerer tidspunkt, bruger, handling, objekttype, objekt-id og metadata (feltnavne og statusskift, ikke dokumentindhold).

## Kendte begrænsninger

- Sekretariatsgruppen er én Nextcloud-gruppe pr. udvalg. Der er ingen rolle som "læsende sekretær", og politikerregistret er fælles.
- Et medlem har én periode pr. udvalg. Genindtræden efter en pause kræver, at perioden udvides (pausen kan ikke registreres).
- Ingen fortrolighedsgrader ud over offentligt/lukket.
- `occ openagenda:demo:reset --force` sletter alle data inklusive auditloggen. Kommandoen er kun til demo og test og kræver shelladgang.
- Rate limiting gælder kun det offentlige API.
- OpenCase-adgang via den in-process-adapter afhænger af OpenCases interne klasser (verificeret mod 1.3.0).
- Snapshots fastlåser bilagsversioner, som den udsendende sekretær kan se. Dokumenter, sekretæren ikke har adgang til, gemmes uden version og behandles som fortrolige.
- Protokollens HTML er server-escaped. Den vises i en `<iframe sandbox>` i UI'et.
