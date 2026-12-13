# Skærmbilleder til brugerdokumentationen

Liste over de skærmbilleder, som brugerdokumentationen i `docs/userdocs/` henviser til. Gem hvert billede som PNG med præcis det filnavn, der står i tabellen, under `docs/userdocs/` (fx `docs/userdocs/images/moeder/moede.png`).

## Generelt

- Brug demodata: `sudo -u www-data php occ openagenda:demo:reset --force` (kun på demo-/testserver). Gennemgå demoscenariet i `docs/DEMO.md`, så der findes udsendte dagsordener, beslutninger, protokol og offentliggørelse.
- Brugerfladen skal være på dansk.
- Brug samme browserbredde til alle billeder (fx 1440 px) og beskær til det relevante område. Dialoger kan beskæres til selve dialogen.
- Brug tre brugere (sagsbehandler, sekretær, politiker) og en administrator. Kolonnen **Rolle** angiver, hvem der skal være logget ind.
- Undgå rigtige personnavne og sager; brug demobrugere og demosager (fx *DEMO-2026-001 Forslag til lokalplan for nyt boligområde*).

Sæt hak i listen, efterhånden som billederne er taget.

## Forside og Kom godt i gang

| ✓ | Fil | Bruges på | Rolle | Hvad skal vises |
|---|---|---|---|---|
| ☐ | `images/forside/overblik.png` | Forsiden, Kom godt i gang | Sekretær | Hele OpenAgenda med venstremenu og Overblik med indhold i alle sektioner |
| ☐ | `images/forside/menu.png` | Kom godt i gang | Administrator | Venstremenuen med alle menupunkter inkl. Indstillinger og rollerne nederst |
| ☐ | `images/forside/overblik-sektioner.png` | Kom godt i gang | Sekretær | Overblik med *Kræver opmærksomhed* (flere opgaver), *Kommende møder* og *Nøgletal* |
| ☐ | `images/forside/dashboard-widgets.png` | Kom godt i gang | Sekretær | Nextclouds dashboard med de tre OpenAgenda-widgets |

## Møder

| ✓ | Fil | Bruges på | Rolle | Hvad skal vises |
|---|---|---|---|---|
| ☐ | `images/moeder/moede.png` | Møder | Sekretær | Et møde med udsendt dagsorden: titel, udvalg, tid, sted, knapperne øverst og fanerne |
| ☐ | `images/moeder/handlinger-for-moedet.png` | Møder | Sekretær | Menuen *Handlinger for mødet* foldet ud (Rediger møde, Sæt status, Tilføj til kalender, Slet møde) |
| ☐ | `images/moeder/moedekalender.png` | Mødekalender | Sekretær | Mødekalenderen i månedsvisning med flere møder i forskellige statusfarver |
| ☐ | `images/moeder/moedekalender-liste.png` | Mødekalender | Sekretær | Mødekalenderen i listevisning |
| ☐ | `images/moeder/opret-moede.png` | Opret og rediger møde | Sekretær | Formularen *Opret møde* med udfyldte felter |
| ☐ | `images/moeder/start-moede.png` | Mødeafvikling | Sekretær | Toppen af et møde med status *Dagsorden udsendt* og knappen *Start møde* |
| ☐ | `images/moeder/registrer-beslutning.png` | Mødeafvikling | Sekretær | Fanen *Mødeafvikling* med et punkt, valgt beslutningstype, beslutningstekst og knappen *Registrér beslutning* |
| ☐ | `images/moeder/viderefoer.png` | Viderefør til andet udvalg | Sekretær | Et behandlet punkt med *Viderefør til andet udvalg* og valg af byrådsmødet |
| ☐ | `images/moeder/beslutningsprotokol.png` | Beslutningsprotokol | Sekretær | Fanen *Beslutningsprotokol* med en genereret kladde og knapperne *Generér protokol igen* og *Godkend protokol* |
| ☐ | `images/moeder/protokol-godkendt.png` | Beslutningsprotokol | Sekretær | Godkendt protokol med *Godkendt og fastlåst … integritet verificeret* |
| ☐ | `images/moeder/protokol-pdf.png` | Beslutningsprotokol | Sekretær | Første side af protokollen som PDF |
| ☐ | `images/moeder/underskriv-protokol.png` | Underskrift af protokol | Politiker | Knappen *Underskriv protokol* og adgangskodedialogen |
| ☐ | `images/moeder/underskrifter.png` | Underskrift af protokol | Sekretær | Sektionen *Underskrifter* med *x af y udvalgsmedlemmer har underskrevet* og *Mangler: …* |
| ☐ | `images/moeder/journaliser.png` | Journalisering i OpenCase | Sekretær | Journaliseringsresultatet med OpenCase-sag, status, journalreference og forsøg |
| ☐ | `images/moeder/offentliggoerelse.png` | Offentliggørelse | Sekretær | Fanen *Offentliggørelse* med en aktiv offentliggørelse og knapperne *Offentliggør ny version*, *Træk tilbage* og *Se offentlig visning* |
| ☐ | `images/moeder/kalenderabonnement.png` | Kalenderabonnement | Politiker | Dialogen *Kalenderabonnement* med valgt *Mine udvalg* og et oprettet link |
| ☐ | `images/moeder/auditlog.png` | Auditlog | Sekretær | Fanen *Auditlog* på et møde med flere hændelser |

## Udvalg

| ✓ | Fil | Bruges på | Rolle | Hvad skal vises |
|---|---|---|---|---|
| ☐ | `images/udvalg/udvalg-oversigt.png` | Udvalg | Sekretær | Listen over udvalg med navn, type og status |
| ☐ | `images/udvalg/udvalg-info.png` | Udvalg | Sekretær | Et udvalgs fane *Info* |
| ☐ | `images/udvalg/opret-udvalg.png` | Opret og rediger udvalg | Administrator | Dialogen *Opret udvalg* inkl. feltet *Sekretariatsgruppe* |
| ☐ | `images/udvalg/medlemmer.png` | Medlemmer | Sekretær | Fanen *Medlemmer* med formand, næstformand, medlemmer og stedfortræder med parti |
| ☐ | `images/udvalg/nyt-medlem.png` | Medlemmer | Sekretær | Dialogen *Nyt medlem* med politiker og rolle valgt |
| ☐ | `images/udvalg/medlemsperiode.png` | Valgperioder | Sekretær | Dialogen *Rediger medlemskab* med *Medlem fra* og *Medlem til og med* udfyldt |
| ☐ | `images/udvalg/tidligere-og-kommende.png` | Valgperioder | Sekretær | Sektionen *Tidligere og kommende medlemmer* med både et tidligere og et kommende medlem |
| ☐ | `images/udvalg/sekretariat.png` | Sekretariat | Administrator | Fanen *Info* på et udvalg med *Sekretariat: Medlemmer af gruppen …* |

## Dagsorden

| ✓ | Fil | Bruges på | Rolle | Hvad skal vises |
|---|---|---|---|---|
| ☐ | `images/dagsorden/dagsorden.png` | Dagsorden | Sekretær | Fanen *Dagsorden* på et møde med punkter i forskellige statusser og knappen *Tilføj punkt* |
| ☐ | `images/dagsorden/punkt-info.png` | Dagsorden | Sekretær | Et dagsordenspunkt, fanen *Info*, med OpenCase-sag, resumé og bilag |
| ☐ | `images/dagsorden/nyt-punkt.png` | Opret dagsordenspunkt | Sagsbehandler | Formularen *Nyt dagsordenspunkt* udfyldt fra en OpenCase-sag |
| ☐ | `images/dagsorden/teksteditor.png` | Opret dagsordenspunkt | Sagsbehandler | Feltet *Sagsfremstilling* i teksteditoren med overskrift, punktliste og fed tekst |
| ☐ | `images/dagsorden/vaelg-bilag.png` | Bilag | Sagsbehandler | Listen *Bilag (dokumentreferencer)* med dokumenter, indsigtsgrader og afkrydsning |
| ☐ | `images/dagsorden/bilag-filer.png` | Bilag | Sekretær | Et bilag med *Filer* foldet ud og knappen *Hent* (gerne med advarslen om ændret version) |
| ☐ | `images/dagsorden/godkend-punkt.png` | Indsend og godkend | Sekretær | Et indsendt punkt på dagsordenen med knapperne *Godkend* og *Afvis* |
| ☐ | `images/dagsorden/afvis-punkt.png` | Indsend og godkend | Sekretær | Dialogen *Afvis punkt* med begrundelse |
| ☐ | `images/dagsorden/udsend-dagsorden.png` | Udsend dagsorden | Sekretær | Dialogen *Udsend dagsorden* med listen over punkter og *Godkend samtidig alle indsendte punkter* |
| ☐ | `images/dagsorden/udsendte-versioner.png` | Udsend dagsorden | Sekretær | Fanen *Udsendte versioner* med en åbnet version, *Integritet verificeret* og fastlåste bilagsversioner |
| ☐ | `images/dagsorden/offentligt-punkt.png` | Lukkede punkter og inhabilitet | Sagsbehandler | Kontakten *Offentligt punkt (fravælg for lukket punkt)* i formularen |
| ☐ | `images/dagsorden/adgang-og-inhabilitet.png` | Lukkede punkter og inhabilitet | Sekretær | Fanen *Adgang og inhabilitet* med én *Adgang givet* og én *Udelukket (inhabil)* |
| ☐ | `images/dagsorden/politiske-behandlinger.png` | Politiske behandlinger | Politiker | Fanen *Politiske behandlinger* på byrådets punkt med udvalgets tidligere behandling |
| ☐ | `images/dagsorden/ny-opfoelgning.png` | Opfølgning på beslutninger | Sekretær | Dialogen *Ny opfølgning* udfyldt |
| ☐ | `images/dagsorden/opfoelgning-status.png` | Opfølgning på beslutninger | Sagsbehandler | En opgave med *Opdater status*, valgt status og statusnote |
| ☐ | `images/dagsorden/opfoelgning-liste.png` | Opfølgning på beslutninger | Sekretær | Menupunktet *Opfølgning* med filtrene og opgaver i forskellige statusser (gerne én overskredet) |
| ☐ | `images/dagsorden/mine-punkter.png` | Mine dagsordenspunkter | Sagsbehandler | Listen *Mine dagsordenspunkter* med statusfilter og punkter i flere statusser |

## Politikere

| ✓ | Fil | Bruges på | Rolle | Hvad skal vises |
|---|---|---|---|---|
| ☐ | `images/politikere/politikere.png` | Politikere | Sekretær | Politikerlisten med navn, parti og udvalg |
| ☐ | `images/politikere/ny-politiker.png` | Registrér politiker | Sekretær | Dialogen *Ny politiker* med bruger og parti valgt |
| ☐ | `images/politikere/skift-parti.png` | Registrér politiker | Sekretær | Partivalget foldet ud i politikerlisten |
| ☐ | `images/politikere/parti-paa-medlemsliste.png` | Politiske partier | Sekretær | Udvalgets medlemsliste, hvor kolonnen *Politisk parti* ses tydeligt |
| ☐ | `images/politikere/politiker-overblik.png` | Politikerens arbejde | Politiker | Overblik set som politiker med *Underskriv beslutningsprotokollen* under *Kræver opmærksomhed* |
| ☐ | `images/politikere/politiker-dagsorden.png` | Politikerens arbejde | Politiker | En udsendt dagsorden set som politiker, gerne med et *Lukket punkt* |

## Søgning

| ✓ | Fil | Bruges på | Rolle | Hvad skal vises |
|---|---|---|---|---|
| ☐ | `images/soegning/soeg-i-opencase.png` | Søgning, Søg i OpenCase | Sagsbehandler | Siden *Søg i OpenCase* med søgefeltet udfyldt (fx `DEMO-2026-001`) |
| ☐ | `images/soegning/soeg-i-opencase-resultat.png` | Søg i OpenCase | Sagsbehandler | Et søgeresultat med sagsdetaljer, dokumenter og knappen *Opret dagsordenspunkt for denne sag* |
| ☐ | `images/soegning/filtrer-moeder.png` | Filtre og lister | Sekretær | Mødekalenderen med udvalgs- og statusfilter foldet ud |
| ☐ | `images/soegning/filtrer-politikere.png` | Filtre og lister | Sekretær | Politikerlisten filtreret på et parti |
| ☐ | `images/soegning/offentlig-visning.png` | Offentlig visning | Ikke logget ind | Den offentlige portals forside med offentliggjorte møder |
| ☐ | `images/soegning/offentligt-moede.png` | Offentlig visning | Ikke logget ind | Et offentliggjort møde med et åbent punkt med beslutning og et *Lukket punkt* |

## Indstillinger

| ✓ | Fil | Bruges på | Rolle | Hvad skal vises |
|---|---|---|---|---|
| ☐ | `images/indstillinger/indstillinger.png` | Indstillinger | Administrator | Toppen af siden *Indstillinger* med kommunens navn |
| ☐ | `images/indstillinger/roller-og-grupper.png` | Roller og grupper | Administrator | Sektionen *Roller → Nextcloud-grupper* |
| ☐ | `images/indstillinger/frister.png` | Frister | Administrator | Sektionen *Frister* |
| ☐ | `images/indstillinger/notifikation.png` | Notifikationer og påmindelser | Politiker | Nextclouds notifikationsmenu (klokken) med en OpenAgenda-notifikation, fx *Dagsorden udsendt* |
| ☐ | `images/indstillinger/paamindelser.png` | Notifikationer og påmindelser | Administrator | Sektionerne *Notifikationer* og *Påmindelser* |
| ☐ | `images/indstillinger/bilag.png` | Bilag | Administrator | Sektionen *Bilag* med kontakten for udvalgsmedlemmers adgang |
| ☐ | `images/indstillinger/opencase-integration.png` | OpenCase-integration | Administrator | Sektionen *OpenCase-integration* med adapter, indsigtsgrader og journaliseringsfelter |

I alt 65 skærmbilleder.
