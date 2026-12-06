<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

/** Gera o par de chaves VAPID das notificações push (faz-se uma vez só). */
class GeneratePushKeys extends Command
{
    protected $signature = 'truco:push-chaves';

    protected $description = 'Gera as chaves VAPID para as notificações push';

    public function handle(): int
    {
        $keys = VAPID::createVapidKeys();

        $this->info('Copia estas duas linhas para as variáveis de ambiente (.env ou Dokploy):');
        $this->newLine();
        $this->line('VAPID_PUBLIC_KEY='.$keys['publicKey']);
        $this->line('VAPID_PRIVATE_KEY='.$keys['privateKey']);
        $this->newLine();
        $this->warn('Guarda a chave privada em segredo. Se a trocares, quem já tinha notificações ligadas tem de as ligar outra vez.');

        return self::SUCCESS;
    }
}
