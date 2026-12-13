# Beslutningsprotokol

Beslutningsprotokollen er den officielle registrering af udvalgets beslutninger på mødet. Den dannes automatisk ud fra den udsendte dagsorden og de registrerede beslutninger.

Protokollen findes på mødets fane **Beslutningsprotokol**.

![Beslutningsprotokol](../images/moeder/beslutningsprotokol.png)

---

## Indhold

Protokollen indeholder blandt andet:

- kommunens navn, udvalget, mødets dato og sted
- hvert punkt med sagsnummer, indstilling og beslutning
- tidligere behandlinger i andre udvalg
- medlemmer, der var inhabile og ikke deltog i behandlingen af et punkt
- underskrifter og en kontrolsum (SHA-256), der sikrer, at indholdet ikke er ændret

---

## Generér protokollen

Klik på **Generér beslutningsprotokol**. Det kan gøres, så snart mødet er startet.

Protokollen er en **kladde**, indtil den er godkendt. Har du ændret beslutninger efter genereringen, klikker du på **Generér protokol igen** for at få kladden opdateret.

---

## Godkend protokollen

Når mødet er afsluttet, klikker du på **Godkend protokol** (eller **Godkend beslutningsprotokol** øverst på mødet).

Den godkendte protokol er **godkendt og fastlåst**. Den kan ikke ændres, og beslutningerne på mødet kan heller ikke længere ændres. Udvalgets medlemmer får en notifikation om, at protokollen er klar til underskrift.

![Godkendt protokol](../images/moeder/protokol-godkendt.png)

!!! note "Ny version"

    Skal en godkendt protokol rettes, genereres en ny version. Den godkendte version bevares uændret, og underskrifter indsamles altid på den seneste godkendte version.

---

## Åbn som HTML eller PDF

- **Åbn som HTML** viser protokollen i browseren.
- **Åbn som PDF** henter protokollen som en A4-PDF med sidetal, beslutningsbokse og underskrifter.

![Protokol som PDF](../images/moeder/protokol-pdf.png)

---

## Hvem ser hvad

Sekretariatet ser den officielle protokol. Politikere ser en **filtreret visning**, hvor punkter, de ikke har adgang til (fx lukkede punkter i andre udvalg, eller punkter hvor de er inhabile), er udeladt. Den officielle protokol ændres ikke af filtreringen.

---

## Integritet

Ved godkendelsen beregnes en kontrolsum af protokollens indhold. Hver gang protokollen vises, kontrolleres det, at indholdet stadig passer med kontrolsummen. Det vises som *integritet verificeret*. Hvis kontrollen fejler, vises *INTEGRITET IKKE VERIFICERET*.

---

## Næste skridt

- [Underskrift af protokol](underskrift.md)
- [Journalisering i OpenCase](journalisering.md)
- [Offentliggørelse](offentliggoerelse.md)
