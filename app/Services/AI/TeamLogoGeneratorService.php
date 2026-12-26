<?php

namespace App\Services\AI;

use App\Models\Team;
use App\Services\Media\MediaStorageService;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TeamLogoGeneratorService
{
    public function __construct(
        private readonly MediaStorageService $mediaStorage,
    ) {}

    /**
     * Genera un escudo de alta calidad para el equipo con IA y almacena sus 4 variantes WebP
     * (64, 128, 256, 512 px) en Cloudflare R2 (o disco público local si R2 no está configurado).
     * Prioriza OpenAI (DALL-E 3) si está configurado, luego Recraft V3, y finalmente fallback resiliente.
     *
     * @param  Team  $team
     * @return string URL pública del logo principal (512 px)
     */
    public function generateAndStoreLogo(Team $team): string
    {
        $openaiKey = config('services.openai.api_key');
        $recraftKey = config('services.recraft.api_key');

        // 1. Intentar con OpenAI (DALL-E 3)
        if (! empty($openaiKey)) {
            try {
                $logoUrl = $this->callOpenAiDalle3AndStore($team, $openaiKey);
                if ($logoUrl) {
                    return $logoUrl;
                }
            } catch (Throwable $e) {
                Log::warning("Fallo al generar logo con OpenAI DALL-E 3 para el equipo #{$team->id} ({$team->name}): {$e->getMessage()}");
            }
        }

        // 2. Intentar con Recraft V3
        if (! empty($recraftKey)) {
            try {
                $logoUrl = $this->callRecraftV3AndStore($team, $recraftKey);
                if ($logoUrl) {
                    return $logoUrl;
                }
            } catch (Throwable $e) {
                Log::warning("Fallo al generar logo con Recraft V3 para el equipo #{$team->id} ({$team->name}): {$e->getMessage()}");
            }
        }

        // 3. Fallback determinista
        $fallbackUrl = $this->generateFallbackLogoUrl($team);
        $team->update([
            'logo_url'       => $fallbackUrl,
            'logo_variants'  => null,
            'dominant_color' => null,
        ]);

        return $fallbackUrl;
    }

    /**
     * Genera el escudo utilizando los modelos de imagen de OpenAI (chatgpt-image-latest / gpt-image-1 / dall-e-3).
     */
    private function callOpenAiDalle3AndStore(Team $team, string $apiKey): ?string
    {
        $baseUrl = rtrim(config('services.openai.base_url', 'https://api.openai.com/v1'), '/');
        $prompt = "Crea un sticker estilo mascot logo para un equipo llamado \"{$team->name}\" utiliza un fondo de color negro";

        $candidateModels = ['gpt-image-1', 'chatgpt-image-latest', 'dall-e-3'];
        $lastError = null;

        foreach ($candidateModels as $model) {
            $response = Http::withToken($apiKey)
                ->withoutVerifying()
                ->timeout(60)
                ->post("{$baseUrl}/images/generations", [
                    'model'   => $model,
                    'prompt'  => $prompt,
                    'n'       => 1,
                    'size'    => '1024x1024',
                ]);

            if ($response->successful()) {
                $responseData = $response->json();
                $imageRef = $responseData['data'][0]['url'] ?? $responseData['data'][0]['b64_json'] ?? null;

                if (! $imageRef) {
                    continue;
                }

                if (str_starts_with($imageRef, 'http')) {
                    $imageBytes = Http::withoutVerifying()->timeout(30)->get($imageRef)->body();
                } else {
                    $imageBytes = base64_decode($imageRef);
                }

                if (! empty($imageBytes)) {
                    return $this->storeImageFile($team, $imageBytes, 'png');
                }
            } else {
                $lastError = $response->body();
            }
        }

        throw new Exception("OpenAI API falló con todos los modelos: {$lastError}");
    }

    /**
     * Genera el escudo utilizando Recraft V3.
     */
    private function callRecraftV3AndStore(Team $team, string $apiKey): ?string
    {
        $baseUrl = rtrim(config('services.recraft.base_url', 'https://external.api.recraft.ai/v1'), '/');
        $prompt = "Crea un sticker estilo mascot logo para un equipo llamado \"{$team->name}\" utiliza un fondo de color negro";

        $response = Http::withToken($apiKey)
            ->withoutVerifying()
            ->timeout(45)
            ->post("{$baseUrl}/images/generations", [
                'prompt'   => $prompt,
                'model'    => 'recraftv3',
                'style'    => 'digital_illustration',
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

        $imageBytes = Http::withoutVerifying()->timeout(30)->get($imageUrl)->body();

        if (empty($imageBytes)) {
            throw new Exception('No se pudieron descargar los bytes de la imagen generada por Recraft.');
        }

        return $this->storeImageFile($team, $imageBytes, 'png');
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

        return "https://api.dicebear.com/9.x/bottts-neutral/svg?seed={$seed}&backgroundColor=0f172a,1e293b,334155,1e1b4b,172554";
    }
}
