<?php
declare(strict_types=1);

namespace Lpaezsis\Support;

/**
 * Utilidades HTTP compartidas por PublicApi / AdminApi / index.php.
 * Una sola fuente de verdad para path y body JSON.
 */
final class Http
{
    /**
     * Normaliza paths de rewrite Apache (/api/foo.php → /api/foo).
     * Garantiza prefijo /api y colapsa slashes.
     */
    public static function normalizeApiPath(string $path): string
    {
        $path = str_replace('\\', '/', (string) ($path ?? ''));
        $path = '/' . trim($path, '/');
        if ($path === '/' || $path === '') {
            return '/api';
        }
        if (strlen($path) > 4 && substr($path, -4) === '.php') {
            $path = substr($path, 0, -4);
        }
        $path = preg_replace('#/+#', '/', $path) ?? $path;
        if (strncmp($path, '/api', 4) !== 0) {
            $path = '/api' . ($path === '/' ? '' : $path);
        }
        return $path === '/api/' ? '/api' : $path;
    }

    /**
     * Lee php://input como JSON asociativo.
     * JSON inválido o no-array → [] (misma semántica previa).
     *
     * @return array<mixed>
     */
    public static function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || $raw === '') {
            return [];
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }
}
