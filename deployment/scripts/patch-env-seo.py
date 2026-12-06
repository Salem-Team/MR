#!/usr/bin/env python3
"""Patch .env SEO-related keys on the server."""
from pathlib import Path

env_path = Path('/var/www/dar-elkhebra/.env')
text = env_path.read_text(encoding='utf-8')
lines = text.splitlines()
out = []
seen = set()

for line in lines:
    if line.startswith('APP_NAME='):
        out.append('APP_NAME="مكتب دار الخبرة للمحاسبة"')
        seen.add('APP_NAME')
    elif line.startswith('SEO_SITE_NAME='):
        out.append('SEO_SITE_NAME="مكتب دار الخبرة للمحاسبة"')
        seen.add('SEO_SITE_NAME')
    elif line.startswith('SEO_ORGANIZATION_TELEPHONE='):
        out.append('SEO_ORGANIZATION_TELEPHONE=01117013283')
        seen.add('SEO_ORGANIZATION_TELEPHONE')
    elif line.startswith('SEO_ORGANIZATION_EMAIL='):
        out.append('SEO_ORGANIZATION_EMAIL=daralkhbra.2030@gmail.com')
        seen.add('SEO_ORGANIZATION_EMAIL')
    else:
        out.append(line)

if 'SEO_SITE_NAME' not in seen:
    out.append('SEO_SITE_NAME="مكتب دار الخبرة للمحاسبة"')
if 'SEO_ORGANIZATION_TELEPHONE' not in seen:
    out.append('SEO_ORGANIZATION_TELEPHONE=01117013283')
if 'SEO_ORGANIZATION_EMAIL' not in seen:
    out.append('SEO_ORGANIZATION_EMAIL=daralkhbra.2030@gmail.com')

env_path.write_text('\n'.join(out) + '\n', encoding='utf-8')
print('patched', env_path)
