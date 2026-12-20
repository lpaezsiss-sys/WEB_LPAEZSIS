<?php
declare(strict_types=1);

namespace Lpaezsis\Support;

use PDO;

/**
 * Construcción centralizada de consultas de productos (catálogo público / admin).
 * No cambia contratos de respuesta: solo SQL + params + fetch.
 */
final class ProductQuery
{
    /**
     * SELECT base con joins de categoría y marca.
     *
     * @param bool $withIndustria Incluye join a industrias (lista admin).
     */
    public static function baseSelect(bool $withIndustria = false): string
    {
        $sql = 'SELECT p.*, c.slug AS category_slug, c.name AS category_name,
                       b.slug AS brand_slug, b.name AS brand_name';
        if ($withIndustria) {
            $sql .= ',
                       i.slug AS industria_slug, i.nombre AS industria_nombre';
        }
        $sql .= '
                FROM products p
                LEFT JOIN categories c ON c.id = p.category_id
                LEFT JOIN brands b ON b.id = p.brand_id';
        if ($withIndustria) {
            $sql .= '
                LEFT JOIN industrias i ON i.id = p.industria_id';
        }
        return $sql;
    }

    /**
     * Construye SQL + parámetros para listados.
     *
     * Opciones:
     * - activeOnly (bool, default true)
     * - tipo: equipo|repuesto|''
     * - brand: id numérico o slug
     * - brandId: int (prioridad sobre brand)
     * - featured (bool)
     * - q: búsqueda LIKE (nombre/slug/description/seo_title)
     * - withIndustria (bool)
     * - orderBy (string SQL segura; default sort_order, name)
     *
     * @param array<string,mixed> $opts
     * @return array{sql:string,params:list<mixed>}
     */
    public static function buildList(array $opts = []): array
    {
        $withIndustria = !empty($opts['withIndustria']);
        $sql = self::baseSelect($withIndustria);
        $params = [];
        $wheres = [];

        $activeOnly = array_key_exists('activeOnly', $opts)
            ? (bool) $opts['activeOnly']
            : true;
        if ($activeOnly) {
            $wheres[] = 'p.is_active = 1';
        }

        if (!empty($opts['featured'])) {
            $wheres[] = 'p.is_featured = 1';
        }

        $tipo = Cast::str($opts['tipo'] ?? '');
        if ($tipo === 'equipo' || $tipo === 'repuesto') {
            $wheres[] = 'p.tipo = ?';
            $params[] = $tipo;
        }

        $brandId = isset($opts['brandId']) ? Cast::int($opts['brandId'], 0) : 0;
        if ($brandId > 0) {
            $wheres[] = 'p.brand_id = ?';
            $params[] = $brandId;
        } else {
            $brand = Cast::str($opts['brand'] ?? '');
            if ($brand !== '') {
                if (ctype_digit($brand)) {
                    $wheres[] = 'p.brand_id = ?';
                    $params[] = (int) $brand;
                } else {
                    $wheres[] = 'b.slug = ?';
                    $params[] = $brand;
                }
            }
        }

        $q = Cast::str($opts['q'] ?? '');
        if ($q !== '') {
            $wheres[] = '(p.name LIKE ? OR p.slug LIKE ? OR p.description LIKE ? OR COALESCE(p.seo_title, \'\') LIKE ?)';
            $like = '%' . $q . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        if ($wheres) {
            $sql .= ' WHERE ' . implode(' AND ', $wheres);
        }

        $orderBy = Cast::str($opts['orderBy'] ?? 'p.sort_order, p.name');
        // Allowlist simple: solo identificadores, comas y espacios
        if ($orderBy === '' || !preg_match('/^[a-zA-Z0-9_.,\s]+$/', $orderBy)) {
            $orderBy = 'p.sort_order, p.name';
        }
        $sql .= ' ORDER BY ' . $orderBy;

        return ['sql' => $sql, 'params' => $params];
    }

    /**
     * Ejecuta un listado construido con buildList.
     *
     * @param array<string,mixed> $opts
     * @return list<array<string,mixed>>
     */
    public static function fetchList(PDO $pdo, array $opts = []): array
    {
        $built = self::buildList($opts);
        if ($built['params']) {
            $st = $pdo->prepare($built['sql']);
            $st->execute($built['params']);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $rows = $pdo->query($built['sql'])->fetchAll(PDO::FETCH_ASSOC);
        }
        return is_array($rows) ? $rows : [];
    }

    /**
     * Detalle de producto activo por slug.
     *
     * @return array<string,mixed>|null
     */
    public static function fetchBySlug(PDO $pdo, string $slug): ?array
    {
        $sql = self::baseSelect(false) . '
             WHERE p.slug = ? AND p.is_active = 1
             LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([Cast::str($slug)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}
