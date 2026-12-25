<?php

namespace App\Console\Commands;

use App\Models\Juridico\Caso;
use App\Services\Juridico\DataJudService;
use Illuminate\Console\Command;
use Throwable;

/** Atualiza pelo CNJ (DataJud) os processos acompanhados: ativos e os arquivados há menos de 90 dias */
class AtualizarProcessosCnj extends Command
{
    protected $signature = 'juridico:atualizar-processos {--limite=300}';

    protected $description = 'Busca no CNJ (API pública) a vara, instância e movimentações dos processos do Jurídico';

    public function handle(DataJudService $datajud): int
    {
        if (!$datajud->disponivel()) {
            $this->warn('DATAJUD_API_KEY não configurada: nada a fazer.');

            return self::SUCCESS;
        }
        $casos = Caso::query()->whereNotNull('numero_processo')
            ->where(fn ($q) => $q->where('etapa', '!=', 'encerrado')->orWhere('encerrado_em', '>=', now()->subDays(90)))
            ->orderByRaw('datajud_atualizado_em IS NOT NULL')->orderBy('datajud_atualizado_em')
            ->limit((int) $this->option('limite'))->get();
        $novos = 0;
        foreach ($casos as $c) {
            try {
                $novos += $datajud->atualizar($c, tentativas: 2);
            } catch (Throwable $e) {
                $this->line("{$c->numero}: {$e->getMessage()}");
            }
            usleep(300000); // não sobrecarrega a API pública
        }
        $this->info("{$casos->count()} processo(s) consultado(s), {$novos} movimentação(ões) nova(s).");

        return self::SUCCESS;
    }
}
