# Notifikationer og påmindelser

OpenAgenda holder brugerne orienteret med Nextcloud-notifikationer (klokken øverst i Nextcloud og push til Nextcloud-appen på telefonen). Brugeren kan selv vælge under sine personlige Nextcloud-indstillinger, om notifikationer også skal sendes som e-mail.

---

## Notifikationer

Notifikationer sendes automatisk, når der sker noget:

| Hændelse | Modtager |
|---|---|
| Dagsorden udsendt (og rettet dagsorden) | Udvalgets medlemmer |
| Mødets tid eller sted ændret efter udsendelse | Udvalgets medlemmer |
| Beslutningsprotokol godkendt – klar til underskrift | Udvalgets medlemmer |
| Punkt indsendt til godkendelse | Sekretariatet for udvalget |
| Punkt godkendt | Forfatteren af punktet |
| Punkt sendt retur til rettelse | Forfatteren af punktet |
| Beslutning registreret på punktet | Forfatteren af punktet |
| Opfølgning tildelt | Den ansvarlige |

Den, der selv udfører handlingen, får ingen notifikation.

![Notifikation](../images/indstillinger/notifikation.png)

---

## E-mail med kalenderinvitation

Under **Indstillinger** → **Notifikationer** kan du slå **Send også en e-mail med kalenderinvitation til udvalgsmedlemmer** til.

Når dagsordenen udsendes, får udvalgets medlemmer så en e-mail med mødet som kalenderinvitation (.ics). E-mailen nævner kun titlerne på åbne punkter.

Det kræver, at Nextcloud har en mailserver konfigureret, og at brugerne har en e-mailadresse. Indstillingen er slået fra som standard.

---

## Påmindelser

Påmindelser sendes som Nextcloud-notifikationer én gang pr. hændelse. Under **Indstillinger** → **Påmindelser** angiver du, hvornår de sendes.

![Påmindelser](../images/indstillinger/paamindelser.png)

| Indstilling | Standard | Påmindelse |
|---|---|---|
| **Mødepåmindelse til udvalgsmedlemmer (dage før mødet)** | 1 | Til udvalgets medlemmer før et møde med udsendt dagsorden |
| **Påmindelse før en frist: indsendelse, udsendelse, opfølgning (dage før)** | 2 | Til forfatteren af en kladde før indsendelsesfristen, til sekretariatet før udsendelsesfristen og til den ansvarlige før en opfølgnings frist. Overskredne opfølgninger giver også én påmindelse |
| **Underskriftspåmindelse til medlemmer, der ikke har underskrevet (dage efter godkendelse)** | 3 | Til medlemmer, der ikke har underskrevet beslutningsprotokollen |

Angiv antal dage mellem 0 og 30. **0** slår påmindelsen fra.

Påmindelser, der ikke længere er relevante – fx fordi punktet er indsendt, dagsordenen udsendt eller protokollen underskrevet – forsvinder af sig selv.

!!! note "Baggrundsjob"

    Påmindelserne sendes af et baggrundsjob, der kører hver time. Det kræver, at Nextclouds baggrundsjob (cron) kører. Se også [occ-kommandoer](occ-kommandoer.md).
