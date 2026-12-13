# Sekretariat

Sekretariatet betjener udvalgene: opretter møder, godkender og udsender dagsordener, registrerer beslutninger, laver protokollen og offentliggør.

---

## Alle sekretærer eller en sekretariatsgruppe

Som standard kan alle brugere med sekretariatsrollen betjene alle udvalg.

I større kommuner, hvor forskellige forvaltninger betjener hvert sit udvalg, kan en administrator tilknytte en **sekretariatsgruppe** til udvalget. Så er det kun sekretærer i den pågældende Nextcloud-gruppe, der har sekretariatsrettigheder i udvalget.

Sekretariatet vises på udvalgets fane **Info** som enten *Alle sekretærer* eller *Medlemmer af gruppen {gruppe}*.

Klik på gruppens navn – eller på *Alle sekretærer* – for at se navnene. *Alle sekretærer* viser medlemmerne af den Nextcloud-gruppe, der giver sekretariatsrollen (Nextcloud-administratorer, der ikke er i gruppen, vises ikke, selv om de også kan betjene udvalget). Et medlem uden sekretariatsrollen er markeret med *har ikke rollen Sekretariat* – medlemmet har ikke sekretariatsrettigheder i udvalget, før det også får rollen (se [Roller og grupper](../indstillinger/roller-og-grupper.md)).

![Udvalgets sekretariat](../images/udvalg/sekretariat.png)

---

## Sæt sekretariatsgruppen

Kun administratorer kan sætte sekretariatsgruppen:

1. Åbn udvalget og klik på **Rediger**.
2. Skriv navnet på Nextcloud-gruppen i **Sekretariatsgruppe**.
3. Klik på **Gem**.

Gruppen skal findes i Nextcloud. Lad feltet være tomt for at lade alle sekretærer betjene udvalget.

---

## Sekretærer uden for udvalget

Over for udvalg, som sekretæren ikke betjener, har sekretæren samme adgang som en almindelig bruger. Sekretæren kan se offentlige punkter på udsendte dagsordener, egne punkter og punkter med eksplicit adgang, men kan ikke redigere udvalget, oprette møder, godkende, udsende, registrere beslutninger osv.

Overblik, notifikationer, påmindelser og auditloggen viser kun sekretærens egne udvalg.

!!! note "Administratorer"

    Administratorer betjener altid alle udvalg.

!!! tip "Politikerregistret"

    Politikerregistret er fælles for alle sekretærer, uanset sekretariatsgruppe.
