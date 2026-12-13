# Bilag

Bilag til dagsordenspunkter ligger i OpenCase. Som udgangspunkt hentes de med brugerens egne rettigheder i OpenCase. En bruger, der ikke har adgang til sagen i OpenCase, kan derfor ikke hente bilagene – heller ikke en politiker på sit eget udvalgs dagsorden.

---

## Udvalgsmedlemmers adgang til bilag

Har politikerne ikke adgang til OpenCase, kan du under **Indstillinger** → **Bilag** slå denne indstilling til:

**Udvalgsmedlemmer må hente bilag til udsendte punkter uden egen adgang i OpenCase**

![Bilag](../images/indstillinger/bilag.png)

Indstillingen er slået fra som standard.

---

## Betingelser

Når indstillingen er slået til, og OpenCase afviser brugeren, må brugeren alligevel hente bilaget, når alt følgende gælder:

- brugeren må læse punktet i OpenAgenda (lukkede punkter og inhabilitet respekteres)
- brugeren er medlem af mødets udvalg
- dokumentet var bilag til punktet på den senest udsendte dagsorden
- dokumentet ikke er fortroligt i OpenCase (indsigtsgrad 3 og 4 afvises altid)

Alle downloads registreres i OpenAgendas auditlog og i OpenCases auditlog i brugerens navn.

!!! warning "Bredere adgang end i OpenCase"

    Indstillingen er det eneste sted, hvor OpenAgenda giver adgang til dokumenter, som brugeren ikke har adgang til i OpenCase. Overvej det i forhold til kommunens retningslinjer for informationssikkerhed, før du slår den til.
