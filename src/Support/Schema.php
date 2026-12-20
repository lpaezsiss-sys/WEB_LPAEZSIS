<?php
declare(strict_types=1);

namespace Lpaezsis\Support;

use Lpaezsis\Database;
use PDO;

/**
 * DDL / seed idempotente. Rompe el ciclo PublicApi ↔ AdminApi.
 * Misma semántica que los ensure* previos en los controladores.
 */
final class Schema
{
    private static function pdo(): PDO
    {
        return Database::pdo();
    }

    /** Crea tabla sectores + seed de 4 ítems si aún no existe. */
    public static function ensureSectores(): void
    {
        $pdo = self::pdo();
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS sectores (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                nombre VARCHAR(150) NOT NULL,
                slug VARCHAR(80) NOT NULL,
                imagen_url VARCHAR(500) NOT NULL DEFAULT \'\',
                link_url VARCHAR(500) NOT NULL DEFAULT \'\',
                orden INT NOT NULL DEFAULT 0,
                activo TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_sectores_slug (slug),
                KEY idx_sectores_orden (orden, activo)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        $count = (int) $pdo->query('SELECT COUNT(*) FROM sectores')->fetchColumn();
        if ($count > 0) {
            return;
        }
        $seed = [
            ['Alimentos y bebidas', 'alimentos-bebidas', 'img/hero/cans.jpg', 'catalogo.html?category=secado', 10],
            ['Packaging y fin de línea', 'packaging-fin-de-linea', 'img/hero/line.jpg', 'catalogo.html?category=packaging', 20],
            ['Farmacéutica y salas limpias', 'farmaceutica-salas-limpias', 'img/hero/plant.jpg', 'catalogo.html?category=limpieza', 30],
            ['Mantención y repuestos', 'mantencion-repuestos', 'img/products/A07-10015.jpg', 'repuestos.html', 40],
        ];
        $ins = $pdo->prepare(
            'INSERT INTO sectores (nombre, slug, imagen_url, link_url, orden, activo)
             VALUES (?, ?, ?, ?, ?, 1)'
        );
        foreach ($seed as $row) {
            $ins->execute($row);
        }
    }

    /** Crea tabla banners + seed del hero actual si aún no existe. */
    public static function ensureBanners(): void
    {
        $pdo = self::pdo();
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS banners (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                titulo VARCHAR(255) NOT NULL DEFAULT \'\',
                subtitulo TEXT NULL,
                imagen_url VARCHAR(500) NOT NULL DEFAULT \'\',
                texto_btn_1 VARCHAR(120) NOT NULL DEFAULT \'\',
                link_btn_1 VARCHAR(500) NOT NULL DEFAULT \'\',
                texto_btn_2 VARCHAR(120) NOT NULL DEFAULT \'\',
                link_btn_2 VARCHAR(500) NOT NULL DEFAULT \'\',
                orden INT NOT NULL DEFAULT 0,
                activo TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_banners_orden (orden, activo)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        $count = (int) $pdo->query('SELECT COUNT(*) FROM banners')->fetchColumn();
        if ($count > 0) {
            return;
        }
        $seed = [
            [
                'Soluciones industriales para optimizar tu línea de producción',
                'Secado · Soplado · Limpieza · Packaging · Fin de línea. Tecnología especializada, ingeniería y soporte técnico local en Chile.',
                'img/hero/line.jpg',
                'Pedir Cotización',
                'contacto.html',
                'Evaluar Mi Aplicación',
                'catalogo.html?tipo=equipo',
                10,
            ],
            [
                'Tecnología especializada para plantas en Chile',
                'Secado, soplado y fin de línea con soporte técnico local. Representantes Sonic Air Systems.',
                'img/hero/3piece_cans.jpg',
                'Pedir Cotización',
                'contacto.html',
                'Ver Catálogo',
                'catalogo.html?tipo=equipo',
                20,
            ],
        ];
        $ins = $pdo->prepare(
            'INSERT INTO banners
             (titulo, subtitulo, imagen_url, texto_btn_1, link_btn_1, texto_btn_2, link_btn_2, orden, activo)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)'
        );
        foreach ($seed as $row) {
            $ins->execute($row);
        }
    }

    /** Asegura columna products.ficha_pdf_url y seed del PDF Columbia HL7200 si existe en disco. */
    public static function ensureProductFichaColumn(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        $pdo = self::pdo();
        try {
            $cols = $pdo->query('SHOW COLUMNS FROM products LIKE \'ficha_pdf_url\'')->fetchAll();
            if (!$cols) {
                $pdo->exec(
                    'ALTER TABLE products
                     ADD COLUMN ficha_pdf_url VARCHAR(500) NULL DEFAULT NULL
                     AFTER image_url'
                );
            }
        } catch (\Throwable $e) {
            // ignore if no permission / already exists
        }
        try {
            $slug = 'paletizador-alto-nivel-columbia-hl7200';
            $url = 'img/fichas/' . $slug . '.pdf';
            $stmt = $pdo->prepare(
                'UPDATE products SET ficha_pdf_url = ?
                 WHERE slug = ? AND (ficha_pdf_url IS NULL OR ficha_pdf_url = \'\')'
            );
            $stmt->execute([$url, $slug]);
        } catch (\Throwable $e) {
            // ignore
        }
    }
}
