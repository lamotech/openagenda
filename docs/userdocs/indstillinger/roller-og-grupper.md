# Roller og grupper

Rollerne i OpenAgenda tildeles via medlemskab af Nextcloud-grupper. Rollen afgøres altid på serveren.

---

## Rollerne

| Rolle | Standardgruppe | Rettigheder |
|---|---|---|
| **Administrator** | `openagenda_admins` | Alle rettigheder, inkl. Indstillinger. Nextcloud-administratorer har altid rollen |
| **Sekretariat** | `openagenda_secretaries` | Udvalg, møder, godkendelse, udsendelse, beslutninger, protokol, journalisering, offentliggørelse, politikere, adgangsregler, opfølgning og auditlog |
| **Sagsbehandler** | `openagenda_caseworkers` | Søge i OpenCase, oprette, redigere og indsende egne dagsordenspunkter |
| **Politiker** | `openagenda_politicians` | Læse udsendte dagsordener og protokoller og underskrive protokollen |

En bruger kan have flere roller. Brugere uden rolle har ikke adgang til OpenAgenda.

Brugere, der er registreret i [politikerregistret](../politikere/index.md), får politikerrollen, selvom de ikke er med i politikergruppen.

---

## Skift grupperne

Under **Indstillinger** → **Roller → Nextcloud-grupper** kan du angive, hvilken Nextcloud-gruppe der giver hver rolle. Det er nyttigt, hvis kommunen allerede har grupper, fx fra Active Directory eller Microsoft Entra ID.

![Roller og grupper](../images/indstillinger/roller-og-grupper.png)

Grupperne skal findes i Nextcloud.

---

## Tildel en rolle

Tilføj brugeren til den relevante gruppe under **Brugere** i Nextcloud, eller med occ:

```bash
sudo -u www-data php occ group:adduser openagenda_caseworkers <bruger>
```

---

## Sekretariat pr. udvalg

Sekretariatsrollen kan begrænses til bestemte udvalg ved at tilknytte en sekretariatsgruppe til udvalget. Se [Sekretariat](../udvalg/sekretariat.md).

---

## Rettighedsoversigt

| Handling | Administrator | Sekretariat | Sagsbehandler | Politiker |
|---|:-:|:-:|:-:|:-:|
| Indstillinger | ✔ | | | |
| Udvalg, møder og mødestatus | ✔ | ✔ | | |
| Søge i OpenCase | ✔ | ✔ | ✔ | |
| Oprette dagsordenspunkt | ✔ | ✔ | ✔ | |
| Redigere og slette punkt | ✔ | ✔ | egne kladder | |
| Godkende, afvise og udsende | ✔ | ✔ | | |
| Registrere beslutning og videreføre | ✔ | ✔ | | |
| Læse beslutningsprotokol | ✔ | ✔ | | ✔ (filtreret) |
| Underskrive protokol | | | | ✔ (udvalgsmedlemmer) |
| Godkende protokol, journalisere, offentliggøre | ✔ | ✔ | | |
| Medlemmer, politikere og adgangsregler | ✔ | ✔ | | |
| Opfølgning: oprette | ✔ | ✔ | | |
| Opfølgning: opdatere status | ✔ | ✔ | ansvarlig | ansvarlig |
| Auditlog | ✔ | ✔ | | |
