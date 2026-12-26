<?php

namespace App\Console\Commands;

use App\Models\Player;
use App\Models\Team;
use App\Services\Media\MediaStorageService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MigrateMediaToR2Command extends Command
{
    /**
     * Excluye por defecto el equipo #17 (Manchester) porque su logo actual tiene fondo.
     */
    protected $signature = 'media:migrate-r2
        {--only=all : Alcance a migrar: all, teams o players}
        {--skip-teams=17 : IDs de equipos a omitir separados por coma}
        {--logos-dir= : Carpeta origen de los PNG locales (default: ../front_ligamayor/public/logos/teams)}
        {--force : Re-subir aunque el registro ya apunte a R2}
        {--dry-run : Simular sin subir archivos ni modificar la base de datos}';

    protected $description = 'Optimiza a WebP y migra los logos de equipos (64/128/256/512 px) y fotos de jugadores locales a Cloudflare R2.';

    public function handle(MediaStorageService $mediaStorage): int
    {
        $only = strtolower((string) $this->option('only'));
        if (! in_array($only, ['all', 'teams', 'players'], true)) {
            $this->error("Valor inválido para --only: '{$only}'. Usa all, teams o players.");

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');
        $skipTeamIds = $this->parseSkipIds((string) $this->option('skip-teams'));

        if (! $dryRun && ! $mediaStorage->isR2Configured()) {
            $this->error('Cloudflare R2 no está configurado completamente en .env (revisa R2_ACCESS_KEY_ID, R2_SECRET_ACCESS_KEY, R2_BUCKET, R2_ENDPOINT y R2_PUBLIC_URL).');

            return self::FAILURE;
        }

        if ($dryRun) {
            $this->warn('Modo --dry-run activo: no se subirán archivos ni se modificará la base de datos.');
        }

        $hasErrors = false;

        if ($only === 'all' || $only === 'teams') {
            $hasErrors = ! $this->migrateTeams($mediaStorage, $skipTeamIds, $dryRun, $force) || $hasErrors;
        }

        if ($only === 'all' || $only === 'players') {
            $hasErrors = ! $this->migratePlayers($mediaStorage, $dryRun, $force) || $hasErrors;
        }

        return $hasErrors ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @param  array<int, int> $skipTeamIds
     */
    private function migrateTeams(
        MediaStorageService $mediaStorage,
        array $skipTeamIds,
        bool $dryRun,
        bool $force,
    ): bool {
        $this->newLine();
        $this->info('=== Migrando logotipos de equipos (WebP 64 / 128 / 256 / 512 px) ===');

        $logosDir = (string) ($this->option('logos-dir') ?: base_path('../front_ligamayor/public/logos/teams'));
        if (! File::isDirectory($logosDir)) {
            $this->warn("No se encontró el directorio de logos: {$logosDir}");

            return true;
        }

        $files = collect(File::files($logosDir))
            ->filter(fn ($f) => strtolower($f->getExtension()) === 'png')
            ->sortBy(fn ($f) => $f->getFilename())
            ->values();

        $seenTeamIds = [];
        $migrated = 0;
        $skipped = 0;
        $failed = 0;
        $totalBefore = 0;
        $totalAfter = 0;

        foreach ($files as $file) {
            $filename = $file->getFilename();

            // Ignorar duplicados con sufijo "__" (ej. 017_manchester__.png)
            if (str_contains($filename, '__')) {
                $this->line("  [OMITIDO - duplicado] {$filename}");
                $skipped++;
                continue;
            }

            if (! preg_match('/^(\d+)_/', $filename, $matches)) {
                $this->line("  [OMITIDO - nombre inválido] {$filename}");
                $skipped++;
                continue;
            }

            $teamId = (int) $matches[1];

            if (in_array($teamId, $skipTeamIds, true)) {
                $this->warn("  [OMITIDO - excluido] Team #{$teamId} ({$filename})");
                $skipped++;
                continue;
            }

            if (isset($seenTeamIds[$teamId])) {
                $this->line("  [OMITIDO - ya procesado] Team #{$teamId} ({$filename})");
                $skipped++;
                continue;
            }
            $seenTeamIds[$teamId] = true;

            $team = Team::find($teamId);
            if (! $team) {
                $this->warn("  [OMITIDO - no existe en BD] Team #{$teamId} ({$filename})");
                $skipped++;
                continue;
            }

            if (! $force && $mediaStorage->isR2Url($team->logo_url) && ! empty($team->logo_variants)) {
                $this->line("  [OMITIDO - ya en R2] Team #{$team->id} {$team->name}");
                $skipped++;
                continue;
            }

            $sizeBytes = $file->getSize();
            $totalBefore += $sizeBytes;

            if ($dryRun) {
                $this->info(sprintf(
                    '  [DRY-RUN] Team #%d %s <- %s (%.1f KB)',
                    $team->id,
                    $team->name,
                    $filename,
                    $sizeBytes / 1024,
                ));
                $migrated++;
                continue;
            }

            try {
                $rawBytes = File::get($file->getPathname());
                $stored = $mediaStorage->storeLogoVariants(
                    folder: 'teams',
                    entityId: $team->id,
                    imageBytes: $rawBytes,
                    oldVariants: $team->logo_variants,
                    oldLogoUrl: $team->logo_url,
                );

                $team->update([
                    'logo_url'       => $stored['logo_url'],
                    'logo_variants'  => $stored['logo_variants'],
                    'dominant_color' => $stored['dominant_color'],
                ]);

                $afterBytes = array_sum($stored['bytes_by_size']);
                $totalAfter += $afterBytes;
                $migrated++;

                $this->info(sprintf(
                    '  [OK] Team #%d %s | %.1f KB -> %.1f KB (64/128/256/512) | color: %s',
                    $team->id,
                    $team->name,
                    $sizeBytes / 1024,
                    $afterBytes / 1024,
                    $stored['dominant_color'] ?? 'n/a',
                ));
            } catch (Throwable $e) {
                $failed++;
                $this->error("  [ERROR] Team #{$team->id} ({$filename}): {$e->getMessage()}");
            }
        }

        $this->line(sprintf(
            'Resumen equipos: %d migrados, %d omitidos, %d con error.',
            $migrated,
            $skipped,
            $failed,
        ));

        if (! $dryRun && $totalBefore > 0 && $totalAfter > 0) {
            $saving = (1 - ($totalAfter / $totalBefore)) * 100;
            $this->line(sprintf(
                'Peso total logos: %.2f MB (PNG) -> %.2f MB (4 variantes WebP) | Ahorro: %.1f%%',
                $totalBefore / 1048576,
                $totalAfter / 1048576,
                $saving,
            ));
        }

        return $failed === 0;
    }

    private function migratePlayers(
        MediaStorageService $mediaStorage,
        bool $dryRun,
        bool $force,
    ): bool {
        $this->newLine();
        $this->info('=== Migrando fotografías de jugadores (WebP máx. 800 px) ===');

        $players = Player::whereNotNull('photo')
            ->where('photo', '!=', '')
            ->orderBy('id')
            ->get();

        if ($players->isEmpty()) {
            $this->line('  No hay jugadores con fotografía registrada.');

            return true;
        }

        $migrated = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($players as $player) {
            $currentPhoto = (string) $player->photo;

            if (! $force && $mediaStorage->isR2Url($currentPhoto)) {
                $this->line("  [OMITIDO - ya en R2] Player #{$player->id}");
                $skipped++;
                continue;
            }

            if (str_starts_with($currentPhoto, 'http://') || str_starts_with($currentPhoto, 'https://')) {
                $this->line("  [OMITIDO - URL externa] Player #{$player->id} ({$currentPhoto})");
                $skipped++;
                continue;
            }

            $relativePath = ltrim(
                preg_replace('#^/?storage/#', '', parse_url($currentPhoto, PHP_URL_PATH) ?? $currentPhoto) ?? '',
                '/',
            );

            if ($relativePath === '' || ! Storage::disk('public')->exists($relativePath)) {
                $this->warn("  [OMITIDO - archivo no encontrado] Player #{$player->id} ({$relativePath})");
                $skipped++;
                continue;
            }

            if ($dryRun) {
                $sizeKb = Storage::disk('public')->size($relativePath) / 1024;
                $this->info(sprintf('  [DRY-RUN] Player #%d <- %s (%.1f KB)', $player->id, $relativePath, $sizeKb));
                $migrated++;
                continue;
            }

            try {
                $rawBytes = Storage::disk('public')->get($relativePath);
                $newUrl = $mediaStorage->storePlayerPhoto(
                    playerId: $player->id,
                    photo: $rawBytes,
                    oldUrl: $player->photo,
                );

                $player->update(['photo' => $newUrl]);
                $migrated++;
                $this->info("  [OK] Player #{$player->id} -> {$newUrl}");
            } catch (Throwable $e) {
                $failed++;
                $this->error("  [ERROR] Player #{$player->id} ({$relativePath}): {$e->getMessage()}");
            }
        }

        $this->line(sprintf(
            'Resumen jugadores: %d migrados, %d omitidos, %d con error.',
            $migrated,
            $skipped,
            $failed,
        ));

        return $failed === 0;
    }

    /**
     * @return array<int, int>
     */
    private function parseSkipIds(string $raw): array
    {
        if (trim($raw) === '') {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map(static fn (string $v) => (int) trim($v), explode(',', $raw)),
            static fn (int $id) => $id > 0,
        )));
    }
}
