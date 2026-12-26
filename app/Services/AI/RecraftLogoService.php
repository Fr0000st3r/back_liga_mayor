<?php

namespace App\Services\AI;

use App\Models\Team;
use App\Services\Media\MediaStorageService;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class RecraftLogoService
{
    public function __construct(
        private readonly MediaStorageService $mediaStorage,
    ) {}

    /**
     * Genera un escudo estilo mascota con IA (Recraft) y almacena sus 4 variantes WebP
     * en Cloudflare R2 (o disco público local si R2 no está configurado).
     * Si la API no está disponible o falla, aplica un fallback con avatar vectorial elegante.
     *
     * @param  Team  $team
     * @return string URL pública del logo generado o fallback
     */
    public function generateAndStoreLogo(Team $team): string
    {
        $apiKey = config('services.recraft.api_key');
        $baseUrl = rtrim(config('services.recraft.base_url', 'https://external.api.recraft.ai/v1'), '/');

        if (! empty($apiKey)) {
            try {
                $logoUrl = $this->callRecraftApiAndStore($team, $apiKey, $baseUrl);
                if ($logoUrl) {
                    return $logoUrl;
                }
            } catch (Throwable $e) {
                Log::warning("Fallo al generar logo con Recraft para el equipo #{$team->id} ({$team->name}): {$e->getMessage()}");
            }
        } else {
            Log::info("RECRAFT_API_KEY no configurada. Aplicando logo generado por fallback para el equipo #{$team->id} ({$team->name}).");
        }

        // Fallback resiliente
        $fallbackUrl = $this->generateFallbackLogoUrl($team);
        $team->update([
            'logo_url'       => $fallbackUrl,
            'logo_variants'  => null,
            'dominant_color' => null,
        ]);

        return $fallbackUrl;
    }

    /**
     * Envía la petición a la API de Recraft y almacena la imagen resultante.
     */
    private function callRecraftApiAndStore(Team $team, string $apiKey, string $baseUrl): ?string
    {
        $prompt = $this->buildPrompt($team->name);

        $response = Http::withToken($apiKey)
            ->withoutVerifying()
            ->timeout(45)
            ->post("{$baseUrl}/images/generations", [
                'prompt'   => $prompt,
                'model'    => 'recraftv3',
                'style'    => 'digital_illustration',
                'substyle' => '2d_art_poster',
                'size'     => '1024x1024',
            ]);

        if (! $response->successful()) {
            throw new Exception("Recraft API respondió con código {$response->status()}: {$response->body()}");
        }

        $responseData = $response->json();
        $imageUrl = $responseData['data'][0]['url'] ?? $responseData['image']['url'] ?? null;

        if (! $imageUrl) {
            throw new Exception('No se encontró URL de imagen en la respuesta de Recraft: ' . json_encode($responseData));
        }

        // Descarga de los bytes de la imagen
        $imageBytes = Http::withoutVerifying()->timeout(30)->get($imageUrl)->body();

        if (empty($imageBytes)) {
            throw new Exception('No se pudieron descargar los bytes de la imagen generada por Recraft.');
        }

        return $this->storeImageFile($team, $imageBytes, 'png');
    }

    /**
     * Construye un prompt optimizado para escudos deportivos estilo mascota / esports de alta calidad.
     */
    public function buildPrompt(string $teamName): string
    {
        $sanitizedName = strtoupper(trim($teamName));

        return "A high quality professional sports esports mascot crest logo for a football soccer club named '{$sanitizedName}'. Featuring a fierce aggressive mascot, bold shield badge crest background with subtle textures, bold metallic gold and dark styling, a classic soccer ball at the bottom, dynamic sharp lighting, modern sports club emblem, clean sticker contour outline on solid black background.";
    }

    /**
     * Genera las 4 variantes WebP (64, 128, 256, 512 px), las almacena en R2 (o disco público local)
     * y actualiza el equipo con sus URLs y color dominante.
     */
    private function storeImageFile(Team $team, string $fileBytes, string $extension = 'png'): string
    {
        $stored = $this->mediaStorage->storeLogoVariants(
            folder: 'teams',
            entityId: $team->id,
            imageBytes: $fileBytes,
            oldVariants: $team->logo_variants,
            oldLogoUrl: $team->logo_url,
        );

        $team->update([
            'logo_url'       => $stored['logo_url'],
            'logo_variants'  => $stored['logo_variants'],
            'dominant_color' => $stored['dominant_color'],
        ]);

        return $stored['logo_url'];
    }

    /**
     * Genera una URL de escudo/avatar vectorial elegante de respaldo cuando no se usa la IA.
     */
    public function generateFallbackLogoUrl(Team $team): string
    {
        $seed = urlencode($team->name);
        
        // Generador SVG estilo bot/badge deportivo determinista basado en el nombre del equipo
        return "https://api.dicebear.com/9.x/bottts-neutral/svg?seed={$seed}&backgroundColor=0f172a,1e293b,334155,1e1b4b,172554";
    }
}
