<?php

namespace App\Jobs;

use App\Models\Team;
use App\Services\AI\TeamLogoGeneratorService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateTeamLogoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Número de intentos del Job.
     */
    public int $tries = 3;

    /**
     * Tiempo de espera antes de reintentar (segundos).
     */
    public int $backoff = 10;

    /**
     * Crea una nueva instancia del Job.
     */
    public function __construct(
        public Team $team
    ) {}

    /**
     * Ejecuta el Job en segundo plano.
     */
    public function handle(TeamLogoGeneratorService $logoService): void
    {
        $logoService->generateAndStoreLogo($this->team);
    }
}
