# Kom godt i gang

Velkommen til **OpenAgenda**.

OpenAgenda er en app til Nextcloud, som håndterer den politiske beslutningsproces i kommunen: udvalg, møder, dagsordener, godkendelse, politisk behandling, videreførelse mellem udvalg, beslutningsprotokoller, journalisering og offentliggørelse.

OpenAgenda arbejder tæt sammen med **OpenCase**. Sagerne og dokumenterne ligger i OpenCase, og OpenAgenda gemmer kun en reference til sagen. Når et punkt kommer på en dagsorden, bliver bilagene hentet fra OpenCase, og når protokollen er godkendt, bliver den journaliseret tilbage på sagen.

![Overblik](images/forside/overblik.png)

---

## Den politiske proces i OpenAgenda

En sag bevæger sig typisk gennem disse trin:

1. **Sagsbehandleren** finder sagen i OpenCase og opretter et dagsordenspunkt på et udvalgsmøde.
2. Sagsbehandleren udfylder sagsfremstilling og indstilling, vælger bilag og **indsender** punktet til godkendelse.
3. **Sekretariatet** godkender punktet (eller sender det retur) og **udsender** dagsordenen til udvalgets medlemmer.
4. **Politikerne** læser dagsordenen og bilagene før mødet.
5. På mødet **registrerer** sekretariatet udvalgets beslutning på hvert punkt. Et punkt kan **videreføres** til et andet udvalg, fx byrådet.
6. Efter mødet **genererer og godkender** sekretariatet beslutningsprotokollen, og udvalgets medlemmer **underskriver** den.
7. Protokollen **journaliseres** på sagerne i OpenCase, og dagsorden og beslutninger **offentliggøres** for borgerne.
8. Beslutninger, der kræver handling, får en **opfølgning** med en ansvarlig og en frist.

---

## Roller

Hvad du kan se og gøre i OpenAgenda, afhænger af din rolle. Rollerne tildeles af en administrator via Nextcloud-grupper (se [Roller og grupper](indstillinger/roller-og-grupper.md)).

| Rolle | Typiske opgaver |
|---|---|
| **Sagsbehandler** | Søger sager i OpenCase, opretter og indsender dagsordenspunkter, følger op på beslutninger |
| **Sekretariat** | Opretter udvalg og møder, godkender og udsender dagsordener, registrerer beslutninger, laver protokol, journaliserer og offentliggør |
| **Politiker** | Læser dagsordener og bilag, ser tidligere behandlinger og underskriver beslutningsprotokollen |
| **Administrator** | Har alle rettigheder og konfigurerer OpenAgenda under Indstillinger |

Dine roller vises nederst i venstremenuen.

!!! note "Ingen adgang"

    Har du ingen rolle, ser du beskeden *Ingen adgang*. Bed en administrator om at tilføje dig til en af OpenAgenda-grupperne.

---

## Menuen

Venstremenuen i OpenAgenda indeholder:

| Menupunkt | Indhold |
|---|---|
| **Overblik** | Din personlige forside med opgaver, møder og nøgletal |
| **Møder** | Mødekalenderen med alle møder |
| **Udvalg** | Udvalg og byråd med medlemmer og møder |
| **Politikere** | Registret over politikere og deres partier |
| **Opfølgning** | Opgaver, der følger op på beslutninger |
| **Søg i OpenCase** | Find en sag og opret et dagsordenspunkt (sagsbehandlere og sekretariat) |
| **Offentlig visning** | Åbner den offentlige portal i en ny fane |
| **Indstillinger** | Konfiguration (kun administratorer) |

![Venstremenuen](images/forside/menu.png)

---

## Overblik

**Overblik** er forsiden i OpenAgenda. Indholdet tilpasses din rolle.

![Overblik](images/forside/overblik-sektioner.png)

### Kræver opmærksomhed

Listen viser de opgaver, du skal tage dig af nu, fx:

- dagsordenspunkter, der afventer godkendelse
- punkter, der er sendt retur til dig med en begrundelse
- frister for indsendelse eller udsendelse, der nærmer sig eller er overskredet
- ændringer i en dagsorden, som ikke er udsendt
- beslutningsprotokoller, der mangler at blive dannet, godkendt eller offentliggjort
- protokoller, du skal underskrive
- overskredne opfølgninger og mislykkede journaliseringer

Er der intet, står der **Du er ajour**.

### Kommende møder og mødekalender

Viser de næste møder med status og antal punkter. Klik på et møde for at åbne det, eller vælg **Se alle møder**.

### Mine dagsordenspunkter

Sagsbehandlere og sekretariat ser deres egne punkter fordelt på **Forberedelse** og **Udsendt**. Vælg **Se alle mine punkter** for at åbne den fulde liste.

### Nøgletal og seneste beslutninger

Sekretariatet ser nøgletal som antal møder under forberedelse, udsendte dagsordener og punkter, der afventer godkendelse, samt de seneste beslutninger.

### Opret

Knappen **Opret** giver genveje til **Nyt møde** og **Nyt dagsordenspunkt** (fra en OpenCase-sag).

### Systemstatus

Viser, om forbindelsen til OpenCase virker, og om der er mislykkede journaliseringer.

---

## Widgets på Nextcloud-dashboardet

Du kan også følge OpenAgenda direkte fra Nextclouds dashboard. Vælg **Tilpas** på dashboardet og tilføj en eller flere af disse widgets:

- **Kræver opmærksomhed**
- **Kommende møder**
- **Mine dagsordenspunkter** (kun sagsbehandlere og sekretariat)

Widgets viser de samme data som Overblik, opdateres hvert femte minut og linker direkte ind i OpenAgenda.

![Widgets på Nextcloud-dashboardet](images/forside/dashboard-widgets.png)

---

## Notifikationer

OpenAgenda sender Nextcloud-notifikationer (klokken øverst i Nextcloud), når der sker noget, der vedrører dig – fx når en dagsorden er udsendt, når dit punkt er godkendt eller sendt retur, eller når en protokol er klar til underskrift. Læs mere under [Notifikationer og påmindelser](indstillinger/notifikationer-og-paamindelser.md).
