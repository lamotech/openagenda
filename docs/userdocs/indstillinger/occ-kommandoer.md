# occ-kommandoer

OpenAgenda har nogle kommandoer til Nextclouds kommandolinjeværktøj `occ`. Kommandoerne køres som webserverbrugeren fra Nextclouds mappe:

```bash
cd /var/www/nextcloud
sudo -u www-data php occ <kommando>
```

---

## Påmindelser

```bash
sudo -u www-data php occ openagenda:reminders:send
```

Sender de påmindelser, der er forfaldne, med det samme. Normalt sker det automatisk hver time via Nextclouds baggrundsjob. Hver påmindelse sendes kun én gang, så kommandoen kan køres uden risiko for dobbelte påmindelser.

---

## Demodata

```bash
# Indlæs demodata (kan køres flere gange uden dubletter)
sudo -u www-data php occ openagenda:demo:seed

# Indlæs demodata og tildel roller til eksisterende brugere
sudo -u www-data php occ openagenda:demo:seed --role alice:caseworker --role bob:secretary
```

Demodata består af fiktive udvalg, møder og OpenCase-sager. Der oprettes ingen brugere.

!!! danger "Nulstilling sletter alt"

    `occ openagenda:demo:reset --force` **sletter alle OpenAgenda-data**, inklusive auditloggen, og indlæser demodata igen. Brug den kun på demo- og testservere.

---

## Konfiguration

Indstillinger kan også sættes med `occ config:app:set`, fx valg af OpenCase-adapter:

```bash
sudo -u www-data php occ config:app:set openagenda opencase_adapter --value=opencase
```
