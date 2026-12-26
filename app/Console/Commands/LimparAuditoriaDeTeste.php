<?php

namespace App\Console\Commands;

use App\Models\Auditoria;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Apaga a auditoria (e o histórico de acessos) gerada durante os TESTES, antes de o sistema entrar em uso.
 * Depois disso a auditoria é permanente: o sistema não tem tela para apagar registros, de propósito.
 *
 *   php artisan aspra:limpar-auditoria-de-teste            (tudo até agora)
 *   php artisan aspra:limpar-auditoria-de-teste --ate=2026-12-31
 */
class LimparAuditoriaDeTeste extends Command
{
    protected $signature = 'aspra:limpar-auditoria-de-teste {--ate= : apaga só até esta data (AAAA-MM-DD)} {--forcar : não pede confirmação}';

    protected $description = 'Apaga a auditoria e os acessos gerados nos testes (use só antes de o sistema entrar em uso)';

    public function handle(): int
    {
        $ate = $this->option('ate') ? \Illuminate\Support\Carbon::parse($this->option('ate'))->endOfDay() : now();
        $qtdAuditoria = Auditoria::where('created_at', '<=', $ate)->count();
        $qtdAcessos = DB::getSchemaBuilder()->hasTable('sessoes_acesso') ? DB::table('sessoes_acesso')->where('entrou_em', '<=', $ate)->count() : 0;
        $this->info("Registros de auditoria até {$ate->format('d/m/Y H:i')}: {$qtdAuditoria}. Acessos (entradas no sistema): {$qtdAcessos}.");
        if ($qtdAuditoria + $qtdAcessos === 0) {
            return self::SUCCESS;
        }
        if (!$this->option('forcar') && !$this->confirm('Apagar DEFINITIVAMENTE esses registros de teste? Não há como desfazer.')) {
            $this->info('Nada foi apagado.');

            return self::SUCCESS;
        }
        DB::transaction(function () use ($ate) {
            // Direto na tabela: pelo sistema, registro de auditoria não pode ser apagado
            DB::table('auditorias')->where('created_at', '<=', $ate)->delete();
            if (DB::getSchemaBuilder()->hasTable('sessoes_acesso')) {
                DB::table('sessoes_acesso')->where('entrou_em', '<=', $ate)->delete();
            }
        });
        // Um único registro marca o começo da auditoria oficial, para ninguém achar que faltam dados
        Auditoria::create(['evento' => 'auditoria_iniciada', 'user_nome' => 'Sistema', 'recurso_descricao' => 'Registros dos testes apagados antes de o sistema entrar em uso',
            'depois' => ['auditoria_apagada' => $qtdAuditoria, 'acessos_apagados' => $qtdAcessos]]);
        $this->info('Pronto. A auditoria começa limpa a partir de agora.');

        return self::SUCCESS;
    }
}
