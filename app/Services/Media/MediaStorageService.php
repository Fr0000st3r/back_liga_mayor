<?php

namespace App\Services\Media;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class MediaStorageService
{
    /**
     * Variantes cuadradas generadas en WebP (px) para logotipos de equipos y ligas.
     *
     * @var array<int, int>
     */
    public const LOGO_SIZES = [64, 128, 256, 512];

    public const LOGO_WEBP_QUALITY = 85;
    public const PLAYER_PHOTO_MAX_DIMENSION = 800;
    public const PLAYER_PHOTO_WEBP_QUALITY = 82;

    private const CACHE_CONTROL_IMMUTABLE = 'public, max-age=31536000, immutable';

    /**
     * Indica si las credenciales y configuración de Cloudflare R2 están completas.
     */
    public function isR2Configured(): bool
    {
        $cfg = config('filesystems.disks.r2', []);

        return ! empty($cfg['key'])
            && ! empty($cfg['secret'])
            && ! empty($cfg['bucket'])
            && ! empty($cfg['endpoint'])
            && ! empty($cfg['url']);
    }

    /**
     * Nombre del disco efectivo ('r2' si está configurado; 'public' como respaldo local).
     */
    public function targetDisk(): string
    {
        return $this->isR2Configured() ? 'r2' : 'public';
    }

    /**
     * Genera las 4 variantes WebP con transparencia (64, 128, 256, 512 px) de un logotipo,
     * extrae su color dominante y las sube a R2 (reutilizable para 'teams' y futuras 'leagues').
     *
     * @param  string    $folder    Carpeta lógica ('teams', 'leagues', etc.)
     * @param  int       $entityId  ID del equipo o liga
     * @param  string    $imageBytes Bytes de la imagen fuente (PNG/JPEG/WebP)
     * @param  int|null  $timestamp Marca de tiempo opcional para versionado de caché
     * @param  array<string, string>|null $oldVariants Variantes anteriores a limpiar tras subir
     * @param  string|null $oldLogoUrl URL anterior a limpiar tras subir
     * @return array{
     *     logo_url: string,
     *     logo_variants: array<string, string>,
     *     dominant_color: string|null,
     *     disk: string,
     *     bytes_by_size: array<string, int>,
     * }
     */
    public function storeLogoVariants(
        string $folder,
        int $entityId,
        string $imageBytes,
        ?int $timestamp = null,
        ?array $oldVariants = null,
        ?string $oldLogoUrl = null,
    ): array {
        $this->assertGdWebpSupport();

        $source = @imagecreatefromstring($imageBytes);
        if (! $source instanceof GdImage) {
            throw new RuntimeException('No se pudo decodificar la imagen del logotipo.');
        }

        try {
            imagepalettetotruecolor($source);
            imagealphablending($source, true);
            imagesavealpha($source, true);

            $dominantColor = $this->extractDominantColor($source);
            $version = $timestamp ?? time();
            $diskName = $this->targetDisk();
            $folderClean = trim($folder, '/');

            $variants = [];
            $bytesBySize = [];

            foreach (self::LOGO_SIZES as $size) {
                $webpBytes = $this->renderSquareWebp($source, $size, self::LOGO_WEBP_QUALITY);
                $path = "{$folderClean}/{$entityId}/logo_{$version}_{$size}.webp";

                $url = $this->putWebp($diskName, $path, $webpBytes);
                $variants[(string) $size] = $url;
                $bytesBySize[(string) $size] = strlen($webpBytes);
            }
        } finally {
            unset($source);
        }

        $logoUrl = $variants[(string) max(self::LOGO_SIZES)];

        // Limpiar archivos anteriores únicamente después de haber subido todas las nuevas variantes
        $this->cleanupReplacedUrls(
            array_values(array_filter([
                ...array_values($oldVariants ?? []),
                $oldLogoUrl,
            ])),
            array_values($variants),
        );

        return [
            'logo_url'       => $logoUrl,
            'logo_variants'  => $variants,
            'dominant_color' => $dominantColor,
            'disk'           => $diskName,
            'bytes_by_size'  => $bytesBySize,
        ];
    }

    /**
     * Convierte una fotografía de jugador a WebP optimizada (máx. 800 px) y la almacena en R2.
     */
    public function storePlayerPhoto(
        int $playerId,
        UploadedFile|string $photo,
        ?string $oldUrl = null,
        ?int $maxDimension = self::PLAYER_PHOTO_MAX_DIMENSION,
    ): string {
        $this->assertGdWebpSupport();

        $rawBytes = $photo instanceof UploadedFile
            ? file_get_contents($photo->getRealPath())
            : $photo;

        if ($rawBytes === false || $rawBytes === '') {
            throw new RuntimeException('No se pudieron leer los bytes de la fotografía del jugador.');
        }

        $source = @imagecreatefromstring($rawBytes);
        if (! $source instanceof GdImage) {
            throw new RuntimeException('No se pudo decodificar la fotografía del jugador.');
        }

        try {
            $source = $this->applyExifOrientation($source, $rawBytes);
            imagepalettetotruecolor($source);

            $webpBytes = $this->renderFittedWebp(
                $source,
                $maxDimension ?? self::PLAYER_PHOTO_MAX_DIMENSION,
                self::PLAYER_PHOTO_WEBP_QUALITY,
            );
        } finally {
            unset($source);
        }

        $version = time();
        $diskName = $this->targetDisk();
        $path = "players/{$playerId}/photo_{$version}.webp";

        $newUrl = $this->putWebp($diskName, $path, $webpBytes);

        $this->cleanupReplacedUrls([$oldUrl], [$newUrl]);

        return $newUrl;
    }

    /**
     * Elimina un objeto de R2 únicamente si la URL pertenece al dominio público configurado.
     */
    public function deleteByPublicUrl(?string $url): void
    {
        if (! $url || ! $this->isR2Configured()) {
            return;
        }

        $publicBase = rtrim((string) config('filesystems.disks.r2.url'), '/') . '/';
        if (! str_starts_with($url, $publicBase)) {
            return;
        }

        $relativePath = ltrim(substr($url, strlen($publicBase)), '/');
        if ($relativePath === '') {
            return;
        }

        try {
            Storage::disk('r2')->delete($relativePath);
        } catch (Throwable $e) {
            Log::warning("No se pudo eliminar el objeto anterior en R2 ({$relativePath}): {$e->getMessage()}");
        }
    }

    /**
     * Indica si una URL ya apunta al bucket público de R2 configurado.
     */
    public function isR2Url(?string $url): bool
    {
        if (! $url) {
            return false;
        }

        $publicBase = rtrim((string) config('filesystems.disks.r2.url'), '/');

        return $publicBase !== '' && str_starts_with($url, $publicBase . '/');
    }

    /**
     * Sube un buffer WebP al disco objetivo sin enviar headers ACL incompatibles con R2.
     */
    private function putWebp(string $diskName, string $path, string $webpBytes): string
    {
        $disk = Storage::disk($diskName);

        if ($diskName === 'r2') {
            $ok = $disk->put($path, $webpBytes, [
                'ContentType'  => 'image/webp',
                'CacheControl' => self::CACHE_CONTROL_IMMUTABLE,
            ]);
            if (! $ok) {
                throw new RuntimeException("Fallo al subir {$path} a Cloudflare R2.");
            }

            $publicBase = rtrim((string) config('filesystems.disks.r2.url'), '/');

            return "{$publicBase}/{$path}";
        }

        $ok = $disk->put($path, $webpBytes);
        if (! $ok) {
            throw new RuntimeException("Fallo al guardar {$path} en el disco público local.");
        }

        return $disk->url($path);
    }

    /**
     * Renderiza un lienzo cuadrado transparente de {$size}x{$size} preservando proporción y canal alfa.
     */
    private function renderSquareWebp(GdImage $source, int $size, int $quality): string
    {
        $srcW = imagesx($source);
        $srcH = imagesy($source);

        $canvas = imagecreatetruecolor($size, $size);
        if (! $canvas instanceof GdImage) {
            throw new RuntimeException("No se pudo crear el lienzo de {$size}px.");
        }

        try {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            imagefilledrectangle($canvas, 0, 0, $size, $size, $transparent);

            $scale = min($size / max(1, $srcW), $size / max(1, $srcH));
            $dstW = max(1, (int) round($srcW * $scale));
            $dstH = max(1, (int) round($srcH * $scale));
            $dstX = (int) floor(($size - $dstW) / 2);
            $dstY = (int) floor(($size - $dstH) / 2);

            imagecopyresampled($canvas, $source, $dstX, $dstY, 0, 0, $dstW, $dstH, $srcW, $srcH);

            ob_start();
            $encoded = imagewebp($canvas, null, $quality);
            $buffer = ob_get_clean();

            if (! $encoded || $buffer === false || $buffer === '') {
                throw new RuntimeException("No se pudo codificar la variante WebP de {$size}px.");
            }

            return $buffer;
        } finally {
            unset($canvas);
        }
    }

    /**
     * Redimensiona una fotografía manteniendo su relación de aspecto sin agrandar imágenes pequeñas.
     */
    private function renderFittedWebp(GdImage $source, int $maxDimension, int $quality): string
    {
        $srcW = imagesx($source);
        $srcH = imagesy($source);
        $longest = max(1, $srcW, $srcH);
        $scale = min(1.0, $maxDimension / $longest);

        $dstW = max(1, (int) round($srcW * $scale));
        $dstH = max(1, (int) round($srcH * $scale));

        $canvas = imagecreatetruecolor($dstW, $dstH);
        if (! $canvas instanceof GdImage) {
            throw new RuntimeException('No se pudo crear el lienzo para la fotografía.');
        }

        try {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            imagefilledrectangle($canvas, 0, 0, $dstW, $dstH, $transparent);

            imagecopyresampled($canvas, $source, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);

            ob_start();
            $encoded = imagewebp($canvas, null, $quality);
            $buffer = ob_get_clean();

            if (! $encoded || $buffer === false || $buffer === '') {
                throw new RuntimeException('No se pudo codificar la fotografía en WebP.');
            }

            return $buffer;
        } finally {
            unset($canvas);
        }
    }

    /**
     * Extrae el color dominante vivo del escudo ignorando transparencias, blancos y negros.
     */
    private function extractDominantColor(GdImage $source): ?string
    {
        $sampleSize = 32;
        $sample = imagecreatetruecolor($sampleSize, $sampleSize);
        if (! $sample instanceof GdImage) {
            return null;
        }

        try {
            imagealphablending($sample, false);
            imagesavealpha($sample, true);
            $transparent = imagecolorallocatealpha($sample, 0, 0, 0, 127);
            imagefilledrectangle($sample, 0, 0, $sampleSize, $sampleSize, $transparent);

            imagecopyresampled(
                $sample,
                $source,
                0,
                0,
                0,
                0,
                $sampleSize,
                $sampleSize,
                imagesx($source),
                imagesy($source),
            );

            $rSum = 0.0;
            $gSum = 0.0;
            $bSum = 0.0;
            $weightSum = 0.0;

            for ($y = 0; $y < $sampleSize; $y++) {
                for ($x = 0; $x < $sampleSize; $x++) {
                    $rgba = imagecolorat($sample, $x, $y);
                    // GD alpha: 0 opaco, 127 completamente transparente
                    $alphaGd = ($rgba >> 24) & 0x7F;
                    $alpha = 1.0 - ($alphaGd / 127.0);
                    if ($alpha < 0.35) {
                        continue;
                    }

                    $r = ($rgba >> 16) & 0xFF;
                    $g = ($rgba >> 8) & 0xFF;
                    $b = $rgba & 0xFF;

                    $max = max($r, $g, $b);
                    $min = min($r, $g, $b);
                    $sat = $max === 0 ? 0.0 : ($max - $min) / $max;
                    $lum = ($r + $g + $b) / 3.0;

                    if ($lum > 240 || $lum < 18) {
                        continue;
                    }

                    $weight = (0.25 + $sat * 2.5) * $alpha;
                    $rSum += $r * $weight;
                    $gSum += $g * $weight;
                    $bSum += $b * $weight;
                    $weightSum += $weight;
                }
            }

            if ($weightSum <= 0.0) {
                return null;
            }

            return sprintf(
                '#%02x%02x%02x',
                max(0, min(255, (int) round($rSum / $weightSum))),
                max(0, min(255, (int) round($gSum / $weightSum))),
                max(0, min(255, (int) round($bSum / $weightSum))),
            );
        } finally {
            unset($sample);
        }
    }

    /**
     * Corrige la rotación EXIF en fotos JPEG tomadas desde celular.
     */
    private function applyExifOrientation(GdImage $image, string $rawBytes): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $stream = @fopen('php://memory', 'r+');
        if (! $stream) {
            return $image;
        }

        fwrite($stream, $rawBytes);
        rewind($stream);
        $exif = @exif_read_data($stream);
        fclose($stream);

        $orientation = (int) ($exif['Orientation'] ?? 1);

        $rotated = match ($orientation) {
            3       => imagerotate($image, 180, 0),
            6       => imagerotate($image, -90, 0),
            8       => imagerotate($image, 90, 0),
            default => null,
        };

        return $rotated instanceof GdImage ? $rotated : $image;
    }

    /**
     * @param  array<int, string|null> $oldUrls
     * @param  array<int, string>      $keepUrls
     */
    private function cleanupReplacedUrls(array $oldUrls, array $keepUrls): void
    {
        $keep = array_flip($keepUrls);

        foreach (array_unique(array_filter($oldUrls)) as $oldUrl) {
            if (isset($keep[$oldUrl])) {
                continue;
            }
            $this->deleteByPublicUrl($oldUrl);
        }
    }

    private function assertGdWebpSupport(): void
    {
        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            throw new RuntimeException(
                'La extensión PHP "gd" con soporte WebP es requerida. Habilita "extension=gd" en tu php.ini.'
            );
        }
    }
}
