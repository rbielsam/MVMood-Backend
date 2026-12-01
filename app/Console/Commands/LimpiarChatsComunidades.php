<?php

namespace App\Console\Commands;

use App\Models\Chat;
use App\Support\Comunidades;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class LimpiarChatsComunidades extends Command
{
    protected $signature = 'comunidades:limpiar-chats {--dry-run : Solo informa, no borra nada}';

    protected $description = 'Borra los chats sin comunidad en común, excepto los que incluyen al administrador';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $total = 0;

        Chat::with('usuarios')->chunkById(100, function ($chats) use ($dryRun, &$total) {
            foreach ($chats as $chat) {
                if ($chat->usuarios->contains(fn ($usuario) => $usuario->isAdmin())) {
                    continue;
                }

                if ($this->compartenComunidad($chat)) {
                    continue;
                }

                $total++;

                if (! $dryRun) {
                    $chat->delete();
                }
            }
        });

        $modo = $dryRun ? 'simulación (--dry-run)' : 'real';
        $mensaje = "Limpieza de chats en modo {$modo}: {$total} chat(s) ".($dryRun ? 'se borrarían' : 'borrados');

        Log::warning($mensaje);
        $this->info($mensaje);

        return self::SUCCESS;
    }

    private function compartenComunidad(Chat $chat): bool
    {
        $comunes = null;

        foreach ($chat->usuarios as $usuario) {
            $propias = Comunidades::delUsuario($usuario);

            $comunes = $comunes === null
                ? $propias
                : array_intersect($comunes, $propias);
        }

        return ! empty($comunes);
    }
}
