#!/usr/bin/env python3
"""Bygger wordpress-plugin/niptonline-checkout/data/no-postcodes.json (norskt postnummer -> [lat, lng]).

Källa: tools/data/no-postcodes-geonames.txt = GeoNames postal codes NO (CC BY 4.0, https://www.geonames.org/, hämtad 2026-12-21
från https://download.geonames.org/export/zip/NO.zip). Används bara i webbläsaren i norska kassan för att visa avstånd i luftlinje
till klinikerna; inget skickas någonstans. Attribution: "Postnummerdata från GeoNames (CC BY 4.0)".
Körs: python3 tools/build-no-postcodes.py
"""
import csv, json, os, sys

root = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
src = os.path.join(root, 'tools/data/no-postcodes-geonames.txt')
out = os.path.join(root, 'wordpress-plugin/niptonline-checkout/data/no-postcodes.json')

table = {}
for row in csv.reader(open(src, encoding='utf-8'), delimiter='\t'):
    if len(row) < 11 or row[0] != 'NO':
        continue
    z = row[1].strip()
    try:
        lat, lng = round(float(row[9]), 3), round(float(row[10]), 3)
    except ValueError:
        continue
    if len(z) != 4 or not z.isdigit() or not (57 <= lat <= 72 and 4 <= lng <= 32):
        sys.exit('Ogiltig rad: %r' % row)
    table.setdefault(z, [lat, lng])
if len(table) < 4000:
    sys.exit('För få postnummer: %d' % len(table))
with open(out, 'w', encoding='utf-8') as f:
    json.dump(dict(sorted(table.items())), f, separators=(',', ':'))
print('%d postnummer, %d byte' % (len(table), os.path.getsize(out)))
