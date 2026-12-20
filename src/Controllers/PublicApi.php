<?php
declare(strict_types=1);

namespace Lpaezsis\Controllers;

use Lpaezsis\Config;
use Lpaezsis\Database;
use Lpaezsis\Response;
use Lpaezsis\Support\Cast;
use Lpaezsis\Support\Http;
use Lpaezsis\Support\ProductQuery;
use Lpaezsis\Support\Schema;
use PDO;

final class PublicApi
{
    public static function handle(string $method, string $path): void
    {
        $method = strtoupper((string) ($method ?? 'GET'));
        $path = Http::normalizeApiPath($path);
        if ($method === 'GET' && ($path === '/api' || $path === '/api/health')) {
            // Controllers live in src/Controllers → parent is src/
            $envPath = dirname(__DIR__) . '/.env';
            $hasEnv = is_file($envPath);
            $dbOk = false;
            $dbError = null;
            try {
                self::pdo()->query('SELECT 1')->fetchColumn();
                $dbOk = true;
            } catch (\Throwable $e) {
                $dbError = $e->getMessage();
            }
            Response::json(array_merge([
                'ok' => true,
                'service' => 'lpaezsis-api',
                'env_file' => $hasEnv ? 'found' : 'missing',
                'db' => $dbOk ? 'ok' : 'error',
                'db_error' => $dbOk ? null : $dbError,
                'php_notices' => \Lpaezsis\Config::bool('APP_DEBUG')
                    ? \Lpaezsis\Support\ErrorHandler::logged()
                    : [],
            ], \Lpaezsis\Support\PhpRuntime::healthMeta()));
            return;
        }
        if ($method === 'GET' && $path === '/api/settings') {
            self::settings();
            return;
        }
        if ($method === 'GET' && $path === '/api/categories') {
            self::categories();
            return;
        }
        if ($method === 'GET' && $path === '/api/brands') {
            self::brands();
            return;
        }
        if ($method === 'GET' && $path === '/api/clientes') {
            self::clientes();
            return;
        }
        if ($method === 'GET' && $path === '/api/search') {
            self::search();
            return;
        }
        if ($method === 'GET' && $path === '/api/marcas') {
            self::marcas();
            return;
        }
        if ($method === 'GET' && $path === '/api/productos') {
            self::productosList();
            return;
        }
        if ($method === 'GET' && $path === '/api/repuestos') {
            self::repuestosList();
            return;
        }
        if ($method === 'GET' && $path === '/api/soluciones') {
            self::soluciones();
            return;
        }
        if ($method === 'GET' && $path === '/api/sectores') {
            self::sectores();
            return;
        }
        if ($method === 'GET' && $path === '/api/industrias') {
            self::industrias();
            return;
        }
        if ($method === 'GET' && $path === '/api/banners') {
            self::banners();
            return;
        }
        if ($method === 'GET' && preg_match('#^/api/brands/([^/]+)$#', $path, $m)) {
            self::brandDetail(urldecode($m[1]));
            return;
        }
        if ($method === 'GET' && $path === '/api/products') {
            self::products();
            return;
        }
        if ($method === 'GET' && preg_match('#^/api/products/([^/]+)$#', $path, $m)) {
            self::productDetail(urldecode($m[1]));
            return;
        }
        if ($method === 'POST' && $path === '/api/contact') {
            self::contact();
            return;
        }
        if ($method === 'POST' && $path === '/api/quotes') {
            self::quote();
            return;
        }
        if ($method === 'POST' && $path === '/api/orders') {
            self::order();
            return;
        }
        if ($method === 'GET' && ($path === '/api/sitemap.xml' || $path === '/robots.txt')) {
            // Served via .htaccess rewrite; keep simple JSON fallback.
            Response::json(['ok' => true]);
            return;
        }

        Response::error('Ruta no encontrada', 404, ['path' => $path]);
    }

    private static function pdo(): PDO
    {
        return Database::pdo();
    }

    private static function body(): array
    {
        return Http::jsonBody();
    }

    /** Error JSON: mensaje público genérico; detalle solo con APP_DEBUG. */
    private static function fail(string $publicMessage, \Throwable $e, int $status = 500): void
    {
        if (Config::bool('APP_DEBUG')) {
            Response::error($publicMessage, $status, [
                'detail' => $e->getMessage(),
            ]);
            return;
        }
        Response::error($publicMessage, $status);
    }

    private static function settings(): void
    {
        $row = self::pdo()->query('SELECT * FROM site_settings WHERE id = 1 LIMIT 1')->fetch();
        Response::json($row ?: new \stdClass());
    }

    private static function categories(): void
    {
        $rows = self::pdo()->query(
            'SELECT * FROM categories WHERE is_active = 1 ORDER BY sort_order, name'
        )->fetchAll();
        Response::json(['categories' => $rows]);
    }

    private static function brands(): void
    {
        $rows = self::pdo()->query(
            'SELECT id, slug, name, description, logo_url, website_url, sort_order, is_active, created_at
             FROM brands WHERE is_active = 1 ORDER BY sort_order, name'
        )->fetchAll();
        Response::json(['brands' => $rows]);
    }

    /**
     * GET /api/clientes
     * Lista plana de clientes activos: [{ id, nombre, logo_url }, ...]
     */
    private static function clientes(): void
    {
        try {
            $stmt = self::pdo()->prepare(
                'SELECT id, nombre, logo_url
                 FROM clientes
                 WHERE activo = 1
                 ORDER BY orden ASC, nombre ASC'
            );
            $stmt->execute();
            Response::json($stmt->fetchAll());
        } catch (\Throwable $e) {
            // Tabla ausente o sin migrar: no romper home.
            Response::json([]);
        }
    }

    /**
     * GET /api/search?q=
     * Búsqueda predictiva: productos + marcas (máx. 8).
     * Respuesta: [{ id, titulo, slug, tipo, imagen, categoria }, ...]
     */
    private static function search(): void
    {
        $q = Cast::str($_GET['q'] ?? '');
        if (function_exists('mb_strlen') ? \mb_strlen($q) < 2 : strlen($q) < 2) {
            Response::json([]);
            return;
        }

        try {
            $like = '%' . $q . '%';
            // Cupos separados para no saturar el LIMIT con solo productos.
            $prodStmt = self::pdo()->prepare(
                "SELECT p.id, p.name AS titulo, p.slug,
                        COALESCE(NULLIF(p.tipo, ''), 'producto') AS tipo,
                        p.image_url AS imagen, 'producto' AS categoria
                 FROM products p
                 WHERE p.is_active = 1
                   AND (
                     p.name LIKE ?
                     OR IFNULL(p.description, '') LIKE ?
                     OR IFNULL(p.tipo, '') LIKE ?
                     OR p.slug LIKE ?
                   )
                 ORDER BY p.name ASC
                 LIMIT 6"
            );
            $prodStmt->execute([$like, $like, $like, $like]);
            $products = $prodStmt->fetchAll(PDO::FETCH_ASSOC);

            $brandStmt = self::pdo()->prepare(
                "SELECT b.id, b.name AS titulo, b.slug, 'marca' AS tipo,
                        b.logo_url AS imagen, 'marca' AS categoria
                 FROM brands b
                 WHERE b.is_active = 1
                   AND (
                     b.name LIKE ?
                     OR IFNULL(b.description, '') LIKE ?
                     OR b.slug LIKE ?
                   )
                 ORDER BY b.name ASC
                 LIMIT 2"
            );
            $brandStmt->execute([$like, $like, $like]);
            $brands = $brandStmt->fetchAll(PDO::FETCH_ASSOC);

            Response::json(array_merge($products, $brands));
        } catch (\Throwable $e) {
            self::fail('Error en la búsqueda', $e);
        }
    }

    /**
     * GET /api/marcas[?slug=]
     * - Sin slug: { marcas: [...], brands: [...] } (aliases ES para marcas.js)
     * - Con slug: { marca: {...}, todas: [...] }
     * Tabla real: brands (is_active).
     */
    private static function marcas(): void
    {
        try {
            $slug = Cast::str($_GET['slug'] ?? '');

            $mapRow = static function (array $b): array {
                $nombre = Cast::str($b['name'] ?? '');
                $desc = Cast::str($b['description'] ?? '');
                $logo = Cast::str($b['logo_url'] ?? '');
                return [
                    'id' => isset($b['id']) ? Cast::int($b['id']) : null,
                    'slug' => Cast::str($b['slug'] ?? ''),
                    'nombre' => $nombre,
                    'name' => $nombre,
                    'descripcion' => $desc,
                    'description' => $desc,
                    'logo_url' => $logo,
                    'imagen' => $logo,
                    'website_url' => $b['website_url'] ?? null,
                    'sort_order' => isset($b['sort_order']) ? (int) $b['sort_order'] : 0,
                    'activo' => 1,
                    'is_active' => 1,
                ];
            };

            if ($slug !== '') {
                $stmt = self::pdo()->prepare(
                    'SELECT id, slug, name, description, logo_url, website_url, sort_order, is_active, created_at
                     FROM brands WHERE slug = ? AND is_active = 1 LIMIT 1'
                );
                $stmt->execute([$slug]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$row) {
                    Response::error('Marca no encontrada o inactiva', 404);
                    return;
                }

                $todas = self::pdo()->query(
                    'SELECT id, slug, name, description, logo_url, website_url, sort_order, is_active, created_at
                     FROM brands WHERE is_active = 1 ORDER BY sort_order, name'
                )->fetchAll(PDO::FETCH_ASSOC);

                $todasMapped = array_map($mapRow, $todas);
                Response::json([
                    'marca' => $mapRow($row),
                    'todas' => $todasMapped,
                    'marcas' => $todasMapped,
                    'brands' => $todasMapped,
                ]);
                return;
            }

            $rows = self::pdo()->query(
                'SELECT id, slug, name, description, logo_url, website_url, sort_order, is_active, created_at
                 FROM brands WHERE is_active = 1 ORDER BY sort_order, name'
            )->fetchAll(PDO::FETCH_ASSOC);
            $marcas = array_map($mapRow, $rows);
            Response::json(['marcas' => $marcas, 'brands' => $marcas]);
        } catch (\Throwable $e) {
            self::fail('Error al consultar marcas', $e);
        }
    }

    /** Lista plana de productos para api/productos.php (filtra por ?brand= / ?marca= / ?tipo=). */
    private static function productosList(): void
    {
        Schema::ensureProductFichaColumn();
        $brand = Cast::str($_GET['brand'] ?? '');
        if ($brand === '') {
            $brand = Cast::str($_GET['marca'] ?? '');
        }
        try {
            $rows = ProductQuery::fetchList(self::pdo(), [
                'featured' => Cast::bool($_GET['featured'] ?? null, false),
                'tipo' => Cast::str($_GET['tipo'] ?? ''),
                'brand' => $brand,
            ]);
            Response::json($rows);
        } catch (\Throwable $e) {
            self::fail('Error al consultar productos', $e);
        }
    }

    /** Lista forzada de repuestos: api/repuestos.php (?q=&brand=&marca=). */
    private static function repuestosList(): void
    {
        $q = Cast::str($_GET['q'] ?? '');
        if ($q === '') {
            $q = Cast::str($_GET['search'] ?? '');
        }
        $brand = Cast::str($_GET['brand'] ?? '');
        if ($brand === '') {
            $brand = Cast::str($_GET['marca'] ?? '');
        }
        try {
            $rows = ProductQuery::fetchList(self::pdo(), [
                'tipo' => 'repuesto',
                'brand' => $brand,
                'q' => $q,
            ]);
            Response::json($rows);
        } catch (\Throwable $e) {
            self::fail('Error al consultar repuestos', $e);
        }
    }


    /**
     * Home "Soluciones para tu planta": JSON array plano de activos ordenados.
     * Campos compatibles con admin (bullet_*, cta_*, imagen_url) + alias imagen/descripcion.
     */
    private static function soluciones(): void
    {
        try {
            $stmt = self::pdo()->prepare(
                'SELECT id, slug, titulo, bullet_1, bullet_2, bullet_3,
                        cta_texto, cta_url, imagen_url, orden, activo
                 FROM soluciones
                 WHERE activo = 1
                 ORDER BY orden ASC, titulo ASC
                 LIMIT 8'
            );
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $resultado = array_map(static function (array $item): array {
                $imagen = Cast::str($item['imagen_url'] ?? '');
                if ($imagen === '') {
                    $imagen = 'img/hero/plant.jpg';
                }
                $titulo = Cast::str($item['titulo'] ?? '');
                $bullet1 = Cast::str($item['bullet_1'] ?? '');

                return [
                    'id' => Cast::int($item['id'] ?? 0),
                    'titulo' => $titulo,
                    'slug' => Cast::str($item['slug'] ?? ''),
                    'descripcion' => $bullet1,
                    'imagen' => $imagen,
                    'imagen_url' => $imagen,
                    'bullet_1' => ($item['bullet_1'] ?? null) !== null ? Cast::str($item['bullet_1']) : null,
                    'bullet_2' => ($item['bullet_2'] ?? null) !== null ? Cast::str($item['bullet_2']) : null,
                    'bullet_3' => ($item['bullet_3'] ?? null) !== null ? Cast::str($item['bullet_3']) : null,
                    'cta_texto' => ($item['cta_texto'] ?? null) !== null ? Cast::str($item['cta_texto']) : null,
                    'cta_url' => ($item['cta_url'] ?? null) !== null ? Cast::str($item['cta_url']) : null,
                    'orden' => Cast::int($item['orden'] ?? 0),
                    'activo' => !empty($item['activo']),
                ];
            }, $rows);

            Response::json($resultado);
        } catch (\Throwable $e) {
            self::fail('Error al obtener soluciones', $e);
        }
    }

    /**
     * Home "Sectores donde trabajamos": JSON array plano de activos ordenados.
     * Campos: id, nombre, slug, imagen_url, link_url, orden.
     */
    private static function sectores(): void
    {
        try {
            Schema::ensureSectores();
            $stmt = self::pdo()->query(
                'SELECT id, nombre, slug, imagen_url, link_url, orden
                 FROM sectores
                 WHERE activo = 1
                 ORDER BY orden ASC, nombre ASC
                 LIMIT 12'
            );
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            $resultado = array_map(static function (array $item): array {
                $imagen = Cast::str($item['imagen_url'] ?? '');
                $link = Cast::str($item['link_url'] ?? '');
                return [
                    'id' => Cast::int($item['id'] ?? 0),
                    'nombre' => Cast::str($item['nombre'] ?? ''),
                    'slug' => Cast::str($item['slug'] ?? ''),
                    'imagen_url' => $imagen,
                    'link_url' => $link !== '' ? $link : 'catalogo.html',
                    'orden' => Cast::int($item['orden'] ?? 0),
                ];
            }, $rows ?: []);
            Response::json($resultado);
        } catch (\Throwable $e) {
            self::fail('Error al obtener sectores', $e);
        }
    }

    /**
     * GET /api/industrias — catálogo de industrias (máx. 8 activas).
     * Respuesta plana: [{ id, slug, nombre, orden, imagen_random }, ...]
     */
    private static function industrias(): void
    {
        try {
            $stmt = self::pdo()->query(
                'SELECT * FROM industrias
                 WHERE COALESCE(activo, 1) = 1
                 ORDER BY orden ASC, nombre ASC
                 LIMIT 8'
            );
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            $imgStmt = self::pdo()->prepare(
                'SELECT image_url FROM products
                 WHERE industria_id = ?
                   AND is_active = 1
                   AND image_url IS NOT NULL
                   AND image_url != \'\'
                 ORDER BY RAND()
                 LIMIT 1'
            );
            $resultado = [];
            foreach ($rows ?: [] as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $id = Cast::int($item['id'] ?? 0);
                $imagen = Cast::str(
                    $item['imagen_url'] ?? ($item['imagen'] ?? ($item['image_url'] ?? ''))
                );
                if ($imagen === '' && $id > 0) {
                    try {
                        $imgStmt->execute([$id]);
                        $picked = $imgStmt->fetchColumn();
                        $imagen = Cast::str($picked !== false ? $picked : '');
                    } catch (\Throwable $e) {
                        $imagen = '';
                    }
                }
                if ($imagen === '') {
                    $imagen = 'img/hero/plant.jpg';
                }
                $resultado[] = [
                    'id' => $id,
                    'slug' => Cast::str($item['slug'] ?? ''),
                    'nombre' => Cast::str($item['nombre'] ?? ($item['name'] ?? '')),
                    'orden' => Cast::int($item['orden'] ?? ($item['sort_order'] ?? 0)),
                    'imagen_random' => $imagen,
                ];
            }
            Response::json($resultado);
        } catch (\Throwable $e) {
            self::fail('Error al obtener industrias', $e);
        }
    }

    /** @deprecated Preferir Schema::ensureSectores() */
    public static function ensureSectoresSchema(): void
    {
        Schema::ensureSectores();
    }

    /**
     * Home Hero Slider: JSON array plano de banners activos ordenados.
     */
    private static function banners(): void
    {
        try {
            Schema::ensureBanners();
            $stmt = self::pdo()->query(
                'SELECT id, titulo, subtitulo, imagen_url,
                        texto_btn_1, link_btn_1, texto_btn_2, link_btn_2, orden
                 FROM banners
                 WHERE activo = 1
                 ORDER BY orden ASC, id ASC
                 LIMIT 12'
            );
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            $resultado = array_map(static function (array $item): array {
                $imagen = Cast::str($item['imagen_url'] ?? '');
                return [
                    'id' => Cast::int($item['id'] ?? 0),
                    'titulo' => Cast::str($item['titulo'] ?? ''),
                    'subtitulo' => Cast::str($item['subtitulo'] ?? ''),
                    'imagen_url' => $imagen,
                    'texto_btn_1' => Cast::str($item['texto_btn_1'] ?? ''),
                    'link_btn_1' => Cast::str($item['link_btn_1'] ?? ''),
                    'texto_btn_2' => Cast::str($item['texto_btn_2'] ?? ''),
                    'link_btn_2' => Cast::str($item['link_btn_2'] ?? ''),
                    'orden' => Cast::int($item['orden'] ?? 0),
                ];
            }, $rows ?: []);
            Response::json($resultado);
        } catch (\Throwable $e) {
            self::fail('Error al obtener banners', $e);
        }
    }

    /** @deprecated Preferir Schema::ensureBanners() */
    public static function ensureBannersSchema(): void
    {
        Schema::ensureBanners();
    }

    private static function brandDetail(string $slug): void
    {
        $stmt = self::pdo()->prepare(
            'SELECT * FROM brands WHERE slug = ? AND is_active = 1 LIMIT 1'
        );
        $stmt->execute([$slug]);
        $brand = $stmt->fetch();
        if (!$brand) {
            Response::error('Marca no encontrada', 404);
            return;
        }
        $gallery = [];
        if (!empty($brand['gallery_json'])) {
            $parsed = json_decode((string) $brand['gallery_json'], true);
            if (is_array($parsed)) {
                $gallery = array_values(array_filter(array_map('strval', $parsed)));
            }
        }
        $brand['gallery'] = $gallery;

        $products = ProductQuery::fetchList(self::pdo(), [
            'brandId' => (int) $brand['id'],
        ]);
        Response::json(['brand' => $brand, 'products' => $products]);
    }

    private static function products(): void
    {
        Schema::ensureProductFichaColumn();
        $rows = ProductQuery::fetchList(self::pdo(), [
            'featured' => Cast::bool($_GET['featured'] ?? null, false),
            'tipo' => Cast::str($_GET['tipo'] ?? ''),
        ]);
        Response::json(['products' => $rows]);
    }

    private static function productDetail(string $slug): void
    {
        Schema::ensureProductFichaColumn();
        $row = ProductQuery::fetchBySlug(self::pdo(), $slug);
        if (!$row) {
            Response::error('Producto no encontrado', 404);
            return;
        }
        Response::json($row);
    }

    private static function contact(): void
    {
        $b = self::body();
        // Honeypot
        if (!empty($b['website'])) {
            Response::json(['message' => 'Mensaje enviado.']);
            return;
        }
        $name = Cast::str($b['name'] ?? '');
        $email = Cast::str($b['email'] ?? '');
        $message = Cast::str($b['message'] ?? '');
        if ($name === '' || $email === '' || $message === '') {
            Response::error('Completa nombre, email y mensaje');
            return;
        }
        $stmt = self::pdo()->prepare(
            'INSERT INTO contact_messages (name, email, phone, subject, message, status)
             VALUES (?, ?, ?, ?, ?, \'new\')'
        );
        $stmt->execute([
            $name,
            $email,
            Cast::str($b['phone'] ?? '') ?: null,
            Cast::str($b['subject'] ?? '') ?: null,
            $message,
        ]);
        Response::json(['message' => 'Mensaje enviado.']);
    }

    private static function publicCode(string $prefix): string
    {
        return $prefix . strtoupper(bin2hex(random_bytes(3)));
    }

    private static function quote(): void
    {
        $b = self::body();
        if (!empty($b['website'])) {
            Response::json(['public_code' => self::publicCode('Q')]);
            return;
        }
        $name = Cast::str($b['customer_name'] ?? '');
        $email = Cast::str($b['customer_email'] ?? '');
        $phone = Cast::str($b['customer_phone'] ?? '');
        $items = Cast::arr($b['items'] ?? []);
        if ($name === '' || $email === '' || $phone === '' || !$items) {
            Response::error('Datos de cotización incompletos');
            return;
        }

        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $code = self::publicCode('Q');
            $stmt = $pdo->prepare(
                'INSERT INTO quotes (public_code, status, customer_name, customer_email, customer_phone, company_name, message)
                 VALUES (?, \'new\', ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $code,
                $name,
                $email,
                $phone,
                Cast::str($b['company_name'] ?? '') ?: null,
                Cast::str($b['message'] ?? '') ?: null,
            ]);
            $quoteId = (int) $pdo->lastInsertId();
            $itemStmt = $pdo->prepare(
                'INSERT INTO quote_items (quote_id, product_id, product_name, sale_mode, qty)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $prod = $pdo->prepare('SELECT id, name, sale_mode FROM products WHERE id = ? LIMIT 1');
            $inserted = 0;
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $pid = Cast::int($item['product_id'] ?? 0);
                $qty = max(1, Cast::int($item['qty'] ?? 1, 1));
                $prod->execute([$pid]);
                $p = $prod->fetch();
                if (!$p) {
                    continue;
                }
                $itemStmt->execute([
                    $quoteId,
                    (int) $p['id'],
                    $p['name'],
                    $p['sale_mode'] ?: 'quote',
                    $qty,
                ]);
                $inserted++;
            }
            if ($inserted === 0) {
                $pdo->rollBack();
                Response::error('No hay productos válidos en la cotización');
                return;
            }
            $pdo->commit();
            Response::json(['public_code' => $code]);
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    private static function order(): void
    {
        $b = self::body();
        if (!empty($b['website'])) {
            Response::json(['public_code' => self::publicCode('O')]);
            return;
        }
        $name = Cast::str($b['customer_name'] ?? '');
        $email = Cast::str($b['customer_email'] ?? '');
        $phone = Cast::str($b['customer_phone'] ?? '');
        $items = Cast::arr($b['items'] ?? []);
        if ($name === '' || $email === '' || $phone === '' || !$items) {
            Response::error('Datos del pedido incompletos');
            return;
        }

        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $code = self::publicCode('O');
            $subtotal = 0;
            $lines = [];
            $prod = $pdo->prepare(
                'SELECT id, name, price_clp, sale_mode FROM products WHERE id = ? AND is_active = 1 LIMIT 1'
            );
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $pid = Cast::int($item['product_id'] ?? 0);
                $qty = max(1, Cast::int($item['qty'] ?? 1, 1));
                $prod->execute([$pid]);
                $p = $prod->fetch();
                if (!$p || ($p['sale_mode'] ?? '') !== 'buy') {
                    continue;
                }
                $unit = Cast::int($p['price_clp'] ?? 0);
                $line = $unit * $qty;
                $subtotal += $line;
                $lines[] = [
                    'product_id' => Cast::int($p['id'] ?? 0),
                    'product_name' => Cast::str($p['name'] ?? ''),
                    'unit_price_clp' => $unit,
                    'qty' => $qty,
                    'line_total_clp' => $line,
                ];
            }
            if (!$lines) {
                $pdo->rollBack();
                Response::error('No hay ítems comprables en el pedido');
                return;
            }

            $stmt = $pdo->prepare(
                'INSERT INTO orders (public_code, status, customer_name, customer_email, customer_phone, company_name, address, notes, subtotal_clp)
                 VALUES (?, \'new\', ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $code,
                $name,
                $email,
                $phone,
                Cast::str($b['company_name'] ?? '') ?: null,
                Cast::str($b['address'] ?? '') ?: null,
                Cast::str($b['notes'] ?? '') ?: null,
                $subtotal,
            ]);
            $orderId = (int) $pdo->lastInsertId();
            $itemStmt = $pdo->prepare(
                'INSERT INTO order_items (order_id, product_id, product_name, unit_price_clp, qty, line_total_clp)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            foreach ($lines as $line) {
                $itemStmt->execute([
                    $orderId,
                    $line['product_id'],
                    $line['product_name'],
                    $line['unit_price_clp'],
                    $line['qty'],
                    $line['line_total_clp'],
                ]);
            }
            $pdo->commit();
            Response::json(['public_code' => $code]);
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}

