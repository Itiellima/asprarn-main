<?php

namespace App\Console\Commands;

use App\Models\ProtocoloProcesso;
use App\Services\AuditoriaService;
use App\Services\Protocolo\ProtocoloService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Apaga processos de TESTE do Protocolo (com documentos, andamentos e arquivos) para a numeração recomeçar.
 * O sistema não tem botão de excluir processo, de propósito (como no SEI); isto é só para a limpeza antes de entrar em uso.
 *
 *   php artisan aspra:apagar-processos-de-teste 000001/2026 000002/2026
 *   php artisan aspra:apagar-processos-de-teste --todos   (todos os processos do Protocolo)
 */
class ApagarProcessosDeTeste extends Command
{
    protected $signature = 'aspra:apagar-processos-de-teste {numeros?* : números dos processos, ex.: 000001/2026} {--todos : apaga todos os processos} {--forcar : não pede confirmação}';

    protected $description = 'Apaga processos de teste do Protocolo para zerar a numeração (use só antes de o sistema entrar em uso)';

    public function handle(): int
    {
        $numeros = (array) $this->argument('numeros');
        if (!$numeros && !$this->option('todos')) {
            $this->error('Informe os números dos processos (ex.: 000001/2026) ou use --todos.');

            return self::FAILURE;
        }
        $q = ProtocoloProcesso::query();
        if (!$this->option('todos')) {
            $q->whereIn('numero', $numeros);
        }
        $processos = $q->orderBy('id')->get();
        if ($processos->isEmpty()) {
            $this->warn('Nenhum processo encontrado com esses números.');

            return self::SUCCESS;
        }
        $faltando = array_diff($numeros, $processos->pluck('numero')->all());
        if ($faltando) {
            $this->warn('Não encontrados: ' . implode(', ', $faltando));
        }
        $this->table(['Número', 'Tipo / assunto', 'Aberto em'], $processos->map(fn ($p) => [$p->numero, mb_substr((string) ($p->assunto ?? $p->tipo?->nome ?? ''), 0, 60), $p->created_at?->format('d/m/Y H:i')]));
        if (!$this->option('forcar') && !$this->confirm('Apagar DEFINITIVAMENTE estes ' . $processos->count() . ' processo(s), com documentos e arquivos? Não há como desfazer.')) {
            $this->info('Nada foi apagado.');

            return self::SUCCESS;
        }

        $arquivos = DB::table('protocolo_documentos')->whereIn('processo_id', $processos->pluck('id'))->whereNotNull('arquivo')->pluck('arquivo');
        DB::transaction(function () use ($processos) {
            $ids = $processos->pluck('id');
            DB::table('protocolo_processos')->whereIn('anexado_a_id', $ids)->update(['anexado_a_id' => null]);
            ProtocoloProcesso::whereIn('id', $ids)->get()->each->delete(); // documentos, andamentos, trâmites etc. saem em cascata
        });
        foreach ($arquivos as $a) {
            Storage::disk(ProtocoloService::DISCO)->delete($a);
        }
        app(AuditoriaService::class)->registrar('protocolo_processos_de_teste_apagados', ['numeros' => $processos->pluck('numero')->all(), 'por' => 'comando no servidor']);

        $restam = ProtocoloProcesso::where('ano', now()->year)->max('sequencial');
        $this->info('Apagado(s): ' . $processos->pluck('numero')->join(', ') . '.');
        $this->info('Próximo número do Protocolo: ' . sprintf('%06d/%d', ((int) $restam) + 1, now()->year) . (now()->month === 12 ? ' (em janeiro a numeração recomeça em 000001/' . (now()->year + 1) . ')' : '') . '.');

        return self::SUCCESS;
    }
}
