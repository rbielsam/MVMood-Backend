<?php

namespace App\Console\Commands;

use App\Models\Chat;
use App\Support\LimpiezaChats;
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
                if (! LimpiezaChats::debeBorrarse($chat)) {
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
}
