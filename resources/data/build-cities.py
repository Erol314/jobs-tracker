"""Builds cities.tsv from GeoNames cities15000 (every city over 15,000 people; CC BY 4.0, geonames.org).

    curl -O https://download.geonames.org/export/dump/cities15000.zip && unzip cities15000.zip
    python3 build-cities.py cities15000.txt cities.tsv

One line per city, most populous first: country code, latitude, longitude, display name, then its names
normalized as App\\Location\\Cities::normalize() does (ASCII, lower case, words separated by one space), joined by
"|". Cities over 100,000 people also get their Latin-script alternate names (Munchen, Warszawa, Kishinev).
"""
import re
import sys
import unicodedata


def norm(s):
    s = unicodedata.normalize('NFKD', s).encode('ascii', 'ignore').decode().lower()
    return re.sub(r'[^a-z0-9]+', ' ', s).strip()


latin = re.compile(r"^[A-Za-zÀ-ɏḀ-ỿ' .\-]+$")
rows = []
for line in open(sys.argv[1], encoding='utf-8'):
    f = line.rstrip('\n').split('\t')
    name, ascii_name, alternates, cc, pop = f[1], f[2], f[3], f[8], int(f[14] or 0)
    names = [n for n in dict.fromkeys([norm(name), norm(ascii_name)]) if n]
    if pop >= 100000:
        for a in alternates.split(','):
            n = norm(a)
            if a and len(a) <= 30 and not a.isupper() and latin.match(a) and len(n) > 2 and n not in names:
                names.append(n)
    rows.append((pop, '\t'.join([cc, f'{float(f[4]):.3f}', f'{float(f[5]):.3f}', name, '|'.join(names)])))

rows.sort(key=lambda r: -r[0])
with open(sys.argv[2], 'w', encoding='utf-8') as out:
    out.write('\n'.join(r[1] for r in rows) + '\n')
