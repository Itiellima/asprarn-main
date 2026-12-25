<?php

namespace App\Services\Juridico;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Unificação (24/12/2026): a antiga lista "Ações judiciais" do sistema administrativo vira casos do Jurídico.
 * Cada ação vira um caso coletivo, com os mesmos associados; a ação antiga guarda o caso (caso_id), então rodar
 * de novo não duplica. Nada é apagado: a tabela antiga fica como histórico.
 */
class ImportarAcoesAntigas
{
    public const TIPO = 'Ação coletiva (lista antiga do administrativo)';

    public function executar(): int
    {
        if (!Schema::hasTable('acao_judicial') || !Schema::hasColumn('acao_judicial', 'caso_id') || !Schema::hasTable('jur_casos')) {
            return 0;
        }

        $acoes = DB::table('acao_judicial')->whereNull('caso_id')->orderBy('id')->get();
        if ($acoes->isEmpty()) {
            return 0;
        }

        $tipoId = DB::table('jur_tipos_caso')->where('nome', self::TIPO)->value('id') ?? DB::table('jur_tipos_caso')->insertGetId([
            'nome' => self::TIPO, 'categoria' => 'coletiva',
            'descricao' => 'Ações que estavam na lista do sistema administrativo antes da unificação.',
            'perguntas' => json_encode([]), 'documentos_exigidos' => json_encode([]),
            'ativo' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $n = 0;
        foreach ($acoes as $acao) {
            // Data zerada (0000-00-00) no cadastro antigo é data não informada
            foreach (['data_inicio', 'data_fim'] as $campo) {
                if (str_starts_with((string) $acao->$campo, '0000')) {
                    $acao->$campo = null;
                }
            }
            DB::transaction(function () use ($acao, $tipoId, &$n) {
                $ano = (int) now()->format('Y');
                $seq = (int) DB::table('jur_casos')->where('ano', $ano)->lockForUpdate()->max('sequencial') + 1;
                $encerrada = !empty($acao->data_fim) && $acao->data_fim <= now()->toDateString();

                $resumo = trim(implode("\n", array_filter([
                    $acao->descricao,
                    $acao->status ? "Situação anotada na lista antiga: {$acao->status}." : null,
                    $acao->data_inicio ? 'Início: ' . date('d/m/Y', strtotime($acao->data_inicio)) . '.' : null,
                    $acao->data_fim ? 'Fim: ' . date('d/m/Y', strtotime($acao->data_fim)) . '.' : null,
                ])));

                $casoId = DB::table('jur_casos')->insertGetId([
                    'ano' => $ano, 'sequencial' => $seq,
                    'numero' => 'JUR-' . str_pad((string) $seq, 6, '0', STR_PAD_LEFT) . '/' . $ano,
                    'titulo' => mb_substr($acao->nome, 0, 250),
                    'tipo_id' => $tipoId, 'categoria' => 'coletiva',
                    'etapa' => $encerrada ? 'encerrado' : 'acompanhamento',
                    'sigiloso' => false, 'resumo' => $resumo ?: null,
                    'encerrado_em' => $encerrada ? $acao->data_fim . ' 00:00:00' : null,
                    'created_at' => $acao->created_at ?? now(), 'updated_at' => now(),
                ]);

                foreach (DB::table('acao_judicial_associado')->where('acao_judicial_id', $acao->id)->pluck('associado_id')->unique() as $associadoId) {
                    DB::table('jur_caso_associado')->insertOrIgnore(['caso_id' => $casoId, 'associado_id' => $associadoId, 'papel' => 'substituido']);
                }

                DB::table('jur_andamentos')->insert([
                    'caso_id' => $casoId, 'tipo' => 'abertura', 'visivel_associado' => true, 'created_at' => now(),
                    'descricao' => 'Caso trazido da antiga lista de ações judiciais do sistema administrativo (unificação dos sistemas).',
                ]);

                DB::table('acao_judicial')->where('id', $acao->id)->update(['caso_id' => $casoId]);
                $n++;
            });
        }

        return $n;
    }
}
