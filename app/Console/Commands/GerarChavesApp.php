<?php

namespace App\Console\Commands;

use App\Services\App\WebPush;
use Illuminate\Console\Command;

/** Gera o par de chaves das notificações no celular (VAPID). Rode uma vez e cole no .env do servidor. */
class GerarChavesApp extends Command
{
    protected $signature = 'aspra:gerar-chaves-app';

    protected $description = 'Gera as chaves das notificações no celular (VAPID) para o .env';

    public function handle(): int
    {
        if (config('services.webpush.publica')) {
            $this->warn('Já existe VAPID_PUBLIC_KEY no .env. Trocar as chaves desativa as notificações de todos os aparelhos (cada associado terá de ativar de novo).');
            if (!$this->confirm('Gerar chaves novas mesmo assim?')) {
                return self::SUCCESS;
            }
        }
        $c = WebPush::gerarChaves();
        $this->line('Cole no .env do servidor (a privada é secreta: não mande por WhatsApp/e-mail nem ponha no GitHub):');
        $this->line('VAPID_PUBLIC_KEY=' . $c['publica']);
        $this->line('VAPID_PRIVATE_KEY=' . $c['privada']);

        return self::SUCCESS;
    }
}
