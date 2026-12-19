se-postcodes.json: svenska postnummer -> [lat, lng] (exakt) eller [lat, lng, 0] (ungefärlig).
Byggs av tools/build-se-postcodes.py (källfiler i tools/data/). Används bara för att sortera provtagningsställen efter avstånd
från patientens postnummer. Ingen patientdata lagras.

Källor och licens
  OpenStreetMap, utdrag för Sverige 2026-12-15 (postnummer-platser-2026-12-17.csv).
  (c) OpenStreetMap contributors, Open Database Licence 1.0: https://www.openstreetmap.org/copyright
  Tabellen är en bearbetning av OpenStreetMaps data och lämnas vidare under samma licens (ODbL 1.0).
  GeoNames postal codes SE (hämtad 2026-11-28), CC BY 4.0: https://www.geonames.org (för postnummer som saknas i OSM-utdraget, mest boxadresser)
  Källhänvisning visas i fotnoten på patientsidan under kortet med provtagningsställen.
