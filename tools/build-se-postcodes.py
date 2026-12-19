#!/usr/bin/env python3
"""Bygger wordpress-plugin/{mbp-portal-api,niptonline-checkout}/data/se-postcodes.json (samma innehåll; postnummer -> [lat, lng] eller [lat, lng, 0]).

Källor (båda i tools/data/):
  postnummer-platser-2026-12-17.csv   OpenStreetMap-bearbetning från Provitalia (ODbL 1.0), kvalitet e = exakt, n = nära
  se-postcodes-geonames.json          GeoNames postal codes SE (CC BY 4.0), den tidigare tabellen

Regler:
  - postnummer i CSV:n: e -> [lat, lng] (exakt), n -> [lat, lng, 0] (ungefärlig; grannpostnummers mitt)
  - övriga postnummer (mest boxadresser) behåller GeoNames-platsen, markerad ungefärlig [lat, lng, 0]
  - tredje värdet 0 = "ungefärlig"; saknas det är platsen exakt (se mbp_provio_postcode_point)
Körs: python3 tools/build-se-postcodes.py
"""
import csv, json, os, sys

root = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
src_csv = os.path.join(root, 'tools/data/postnummer-platser-2026-12-17.csv')
src_geo = os.path.join(root, 'tools/data/se-postcodes-geonames.json')
outs = [os.path.join(root, 'wordpress-plugin/mbp-portal-api/data/se-postcodes.json'),         # minablodprover.se
        os.path.join(root, 'wordpress-plugin/niptonline-checkout/data/se-postcodes.json')]      # niptonline.se (egen kopia)

geo = json.load(open(src_geo, encoding='utf-8'))
table = {}
exact = near = fallback = 0
for r in csv.DictReader(open(src_csv, encoding='utf-8')):
    z, q = r['postnummer'].strip(), r['kvalitet'].strip()
    lat, lng = round(float(r['lat']), 5), round(float(r['lng']), 5)
    if len(z) != 5 or not z.isdigit() or not (55 <= lat <= 69.5 and 10 <= lng <= 25) or q not in ('e', 'n'):
        sys.exit('Ogiltig rad i CSV: %r' % r)
    if q == 'e':
        table[z] = [lat, lng]; exact += 1
    else:
        table[z] = [lat, lng, 0]; near += 1
for z, v in geo.items():
    if z not in table:
        table[z] = [round(float(v[0]), 3), round(float(v[1]), 3), 0]; fallback += 1
for out in outs:
    with open(out, 'w', encoding='utf-8') as f:
        json.dump(dict(sorted(table.items())), f, separators=(',', ':'))
print('exakta %d, nära %d, kvar från GeoNames %d, totalt %d' % (exact, near, fallback, len(table)))
