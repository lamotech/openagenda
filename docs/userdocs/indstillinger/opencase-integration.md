# OpenCase-integration

OpenAgenda henter sager og dokumenter fra OpenCase og journaliserer beslutningsprotokoller tilbage på sagerne. Forbindelsen konfigureres under **Indstillinger** → **OpenCase-integration**.

![OpenCase-integration](../images/indstillinger/opencase-integration.png)

---

## OpenCase-adapter

Vælg, hvilken OpenCase OpenAgenda skal bruge:

| Adapter | Beskrivelse |
|---|---|
| **Simuleret OpenCase (demo-data)** | Fiktive sager og dokumenter til demonstration og test |
| **OpenCase-appen på denne server** | OpenCase-appen i samme Nextcloud. Vises som *OpenCase-appen (ikke aktiveret)*, hvis appen ikke er aktiveret |

Med OpenCase-appen bruger søgning, dokumentadgang og journalisering den indloggede brugers egne rettigheder i OpenCase. Brugerne skal derfor have adgang til sagerne i OpenCase, og sekretariatet skal have skriveadgang for at kunne journalisere.

Forbindelsens status vises under **Systemstatus** på Overblik.

---

## Offentlige dokumenter

**Indsigtsgrader, hvis dokumenter må nævnes offentligt** angiver, hvilke indsigtsgrader i OpenCase der betragtes som offentlige, fx `1`. Kun bilag med disse indsigtsgrader vises og kan hentes i den [offentlige visning](../soegning/offentlig-visning.md).

Er feltet tomt, er ingen dokumenter offentlige.

---

## Journalisering

| Indstilling | Beskrivelse |
|---|---|
| **Dokumentkategori-id for journaliserede protokoller** | Kategori på dokumentet i OpenCase, fx `3` = Intern |
| **Dokumenttype for journaliserede protokoller** | Dokumenttype i OpenCase, fx *Referat* |

Se også [Journalisering i OpenCase](../moeder/journalisering.md).
