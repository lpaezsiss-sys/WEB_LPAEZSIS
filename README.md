# WEB_LPAEZSIS

Sitio web comercial de **LPAEZsis** (catálogo B2B, cotización, carrito y panel admin).

**Stack:** PHP **8.1+** (compatible 7.4 con polyfills) · MySQL · HTML/CSS/JS vanilla · deploy WebDAV a BlueHosting.

## Arquitectura

```text
Browser  →  site/*.html + site/js/* + site/css/*
                │
                ▼
         site/api/*.php  (stubs / rewrite)
                │
                ▼
         site/api/index.php  →  src/bootstrap.php
                │
         Router ─┬─ PublicApi   (/api/…)
                 └─ AdminApi    (/api/admin/…)
                        │
              Support/{Cast,Http,ProductQuery,Schema,Upload,Slug,ErrorHandler,PhpRuntime}
                        │
                   Database (PDO) + Auth + Response
```

| Carpeta | Rol |
|---------|-----|
| `site/` | Front estático + `api/` front-controller |
| `src/` | Backend PHP compartido (`public_html/src/` en hosting) |
| `src/Support/` | Utilidades SOLID (casts, HTTP, queries, schema, uploads) |
| `src/Controllers/` | Rutas públicas y admin |
| `data/` | Dump MySQL BlueHosting + SQLite preview |
| `tools/` | Preview local, smoke API, scripts ops |
| `tests/` | PHPUnit (unit + integración SQLite) |

## Comandos

### Preview local (sin MySQL)

```bash
python3 tools/import_sql_to_sqlite.py   # si hace falta regenerar
python3 tools/preview_server.py
# → http://127.0.0.1:8765/
```

### Tests automatizados

```bash
composer install
composer test
# o: ./vendor/bin/phpunit
```

### Smoke API (hosting / staging)

```bash
php tools/smoke_api_php81.php https://www.lpaezsis.cl
php tools/smoke_api_php81.php https://prueba1.lpaezsis.cl
```

## Deploy BlueHosting

Canal: **WebDAV cPanel** `https://lpaezsis.cl:2078` (también File Manager / FTP).

| Origen repo | Destino hosting |
|-------------|-----------------|
| Contenido de `site/` | `public_html/lpaezsis.cl/` (prod) o `public_html/prueba1.lpaezsis.cl/` (staging) |
| Carpeta `src/` | `public_html/src/` (backend compartido) |

1. Copia `src/.env.example` → `public_html/src/.env` (no commitear).
2. Importa `data/lpaezsis_bluehosting.sql` en MySQL cPanel.
3. Verifica `https://…/api/health` → `db: ok`, `php81_active: true`.

**No sobrescribir** `admin.js` de producción con una copia incompleta del repo sin consolidar.

## Contratos a preservar

- Respuestas JSON públicas con alias duales (`marcas`/`brands`, arrays planos en productos/sectores/banners).
- No inventar `.webp` bajo `img/uploads/` (rompe `<picture>`).
- Rewrite legacy `wp-content/uploads/…` → `img/products/FILE`.
- Honeypot `website` en contact/quote/order.
- Firmas públicas de `Upload` (`store` / `storePdf` / `storeVideo`).

## Calidad / convenciones

Ver `.cursorrules` (reglas para Cursor) y el freeze actual en `FREEZE.md`.
