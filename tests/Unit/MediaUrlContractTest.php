<?php
declare(strict_types=1);

namespace Lpaezsis\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Contrato espejo de site.js normalizeMediaUrl / resolveProductWebp.
 * Evita regresiones en la política WP→img/products y no-inventar webp en uploads.
 */
final class MediaUrlContractTest extends TestCase
{
    private static function normalizeMediaUrl($url): string
    {
        $u = trim((string) ($url ?? ''));
        if ($u === '') {
            return '';
        }
        if (preg_match('~wp-content/uploads~i', $u)) {
            if (preg_match('~/([^/?#]+\.(?:jpe?g|png|webp|gif))$~i', $u, $m)) {
                return 'img/products/' . $m[1];
            }
        }
        if (preg_match('#^https?://#i', $u)) {
            return $u;
        }
        if (strpos($u, '//') === 0) {
            if (preg_match('#^//img/#i', $u)) {
                $u = ltrim($u, '/');
            } else {
                return $u;
            }
        }
        $u = preg_replace('#^/+#', '', $u) ?? $u;
        $u = preg_replace('#^\./#', '', $u) ?? $u;
        $u = preg_replace('#/{2,}#', '/', $u) ?? $u;
        return $u;
    }

    private static function resolveProductWebp(?array $p, string $imageUrl): string
    {
        $explicit = self::normalizeMediaUrl($p['image_webp'] ?? '');
        if ($explicit !== '') {
            return $explicit;
        }
        $url = self::normalizeMediaUrl($imageUrl);
        if (
            preg_match('#(/|^)img/(products|hero|brand)/#i', $url)
            && preg_match('#\.(jpe?g|png)$#i', $url)
        ) {
            return (string) preg_replace('#\.(jpe?g|png)$#i', '.webp', $url);
        }
        return '';
    }

    public function testWpLegacyRewritesToProducts(): void
    {
        $this->assertSame(
            'img/products/A07-10015.jpg',
            self::normalizeMediaUrl('https://old.example/wp-content/uploads/2022/A07-10015.jpg')
        );
    }

    public function testUploadsDoNotInventWebp(): void
    {
        $img = 'img/uploads/p-123456.jpg';
        $this->assertSame('', self::resolveProductWebp(null, $img));
    }

    public function testProductsInventWebpSibling(): void
    {
        $this->assertSame(
            'img/products/foo.webp',
            self::resolveProductWebp(null, 'img/products/foo.jpg')
        );
    }

    public function testExplicitWebpWins(): void
    {
        $this->assertSame(
            'img/uploads/custom.webp',
            self::resolveProductWebp(['image_webp' => 'img/uploads/custom.webp'], 'img/uploads/x.jpg')
        );
    }
}
