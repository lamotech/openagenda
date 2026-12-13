# Underskrift af protokol

Udvalgsmedlemmer underskriver den godkendte beslutningsprotokol elektronisk (se [Underskrift af protokol](../moeder/underskrift.md)). Administratoren vælger under **Indstillinger** → **Underskrift af protokollen** → **Underskriftsmetode**, hvordan underskriften bekræftes.

---

## Metoderne

| Metode | Hvordan |
|---|---|
| **Automatisk** (standard) | Brugere med en Nextcloud-adgangskode indtaster den. Brugere, der logger ind via OpenID Connect eller SAML og derfor ikke har en adgangskode i Nextcloud, sætter flueben ved en erklæring og skriver deres fulde navn. |
| **Altid erklæring og indtastet navn** | Alle brugere underskriver med erklæringen og deres navn. |

OpenAgenda afgør selv, om en bruger kan bekræfte en adgangskode. Det sker efter de samme regler, som Nextcloud bruger, når Nextcloud beder om adgangskoden.

---

## Underskrift med erklæring

- Brugeren ser udvalget, mødet, protokollens version og begyndelsen af dens kontrolsum.
- Brugeren sætter flueben ved *Jeg har læst beslutningsprotokollen og underskriver den elektronisk* og skriver sit fulde navn, som det står i Nextcloud. Store og små bogstaver og mellemrum er ligegyldige.
- Underskriften gælder kun den version, brugeren har set. Er protokollen ændret i mellemtiden, afvises underskriften.

Begge metoder giver en intern elektronisk underskrift, der er knyttet til protokollens kontrolsum og logget. Under **Underskrifter** og i PDF'en står der, om underskriften er bekræftet med adgangskode eller erklæring.
