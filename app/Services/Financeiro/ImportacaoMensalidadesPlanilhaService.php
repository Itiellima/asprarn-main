<?php

namespace App\Services\Financeiro;

use App\Models\Associado;
use App\Models\Pagamento;
use App\Models\User;
use App\Support\LeitorPlanilha;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Importa da planilha financeira antiga (aba "Base de Dados") as mensalidades pagas por Pix,
 * só para saber quem pagou. As mensalidades descontadas em folha vêm da folha do Consig de cada mês
 * (a planilha só tem o total por órgão). Despesas e demais receitas não são importadas.
 *
 * A planilha traz o nome de quem pagou (às vezes abreviado), não o CPF: o sistema sugere o associado
 * e a tesouraria confere antes de gravar.
 */
class ImportacaoMensalidadesPlanilhaService
{
    public const ORIGEM = 'planilha_financeira';

    public const COLUNAS = ['categoria', 'sub_categoria', 'forma_de_pagamento', 'informacoes_adicionais'];

    public function __construct(private LeitorPlanilha $leitor)
    {
    }

    /**
     * @return array{linhas: array<int, array>, ignoradas: array<string, int>}
     */
    public function ler(string $caminho, string $nomeOriginal): array
    {
        $registros = $this->leitor->ler($caminho, $nomeOriginal, self::COLUNAS);

        $associados = Associado::query()->get(['id', 'nome', 'cpf'])
            ->map(fn ($a) => ['id' => $a->id, 'nome' => $a->nome, 'cpf' => $a->cpf, 'tokens' => $this->tokens($a->nome)])
            ->filter(fn ($a) => $a['tokens'] !== []);

        $linhas = [];
        $ignoradas = ['consignacoes' => 0, 'outras' => 0];

        foreach ($registros as $r) {
            $sub = (string) ($r['sub_categoria'] ?? '');
            $valor = is_numeric($r['valor'] ?? null) ? round((float) $r['valor'], 2) : 0.0;

            if (!Str::contains(Str::lower(Str::ascii($sub)), 'mensalidade') || $valor <= 0) {
                $ignoradas['outras']++;
                continue;
            }
            if (Str::contains(Str::lower(Str::ascii($sub)), 'consigna')) {
                $ignoradas['consignacoes']++; // total por órgão: quem pagou vem da folha do Consig
                continue;
            }

            $data = $this->data($r['data'] ?? null);
            if (!$data) {
                $ignoradas['outras']++;
                continue;
            }

            $nome = trim((string) ($r['informacoes_adicionais'] ?? ''));
            [$situacao, $candidatos] = $this->sugerir($nome, $associados);

            $linhas[] = [
                'data' => $data->toDateString(),
                'mes' => $data->format('Y-m'),
                'valor' => $valor,
                'nome' => $nome,
                'forma' => (string) ($r['forma_de_pagamento'] ?? ''),
                'situacao' => $situacao,
                'candidatos' => $candidatos,
            ];
        }

        usort($linhas, fn ($a, $b) => [$a['data'], $a['nome']] <=> [$b['data'], $b['nome']]);

        return ['linhas' => $linhas, 'ignoradas' => $ignoradas];
    }

    /**
     * @param  array<int, array{associado_id: int|null, mes: string}>  $decisoes  por índice da linha
     */
    public function gravar(array $linhas, array $decisoes, User $usuario): array
    {
        $resultado = ['criados' => 0, 'ja_existiam' => 0, 'puladas' => 0];

        DB::transaction(function () use ($linhas, $decisoes, $usuario, &$resultado) {
            foreach ($linhas as $i => $linha) {
                $d = $decisoes[$i] ?? null;
                $associadoId = (int) ($d['associado_id'] ?? 0);
                if ($associadoId <= 0) {
                    $resultado['puladas']++;
                    continue;
                }

                $associado = Associado::withoutGlobalScopes()->find($associadoId);
                // O "!" põe no dia 1º: sem ele, no dia 31, um mês de 30 dias vira o mês seguinte
                $mes = Carbon::createFromFormat('!Y-m', $d['mes'] ?? $linha['mes'])->startOfMonth();

                if (!$associado || Pagamento::existeNoMes($associado->id, 'mensalidade', $mes)) {
                    $resultado['ja_existiam']++;
                    continue;
                }

                Pagamento::create([
                    'associado_id' => $associado->id,
                    'associado_nome' => $associado->nome,
                    'associado_cpf' => $associado->cpf,
                    'user_id' => $usuario->id,
                    'valor' => $linha['valor'],
                    'mes_referencia' => $mes->toDateString(),
                    'data_pagamento' => $linha['data'],
                    'metodo_pagamento' => 'pix',
                    'tipo' => 'mensalidade',
                    'status' => 'pago',
                    'origem' => self::ORIGEM,
                    'observacao' => 'Importado da planilha financeira (Pix)' . ($linha['nome'] !== '' ? " – nome na planilha: {$linha['nome']}" : ''),
                ]);
                $resultado['criados']++;
            }
        });

        return $resultado;
    }

    /**
     * exato: nome igual ao do cadastro; provavel: só um associado combina; varios: mais de um; nao_encontrado.
     * "Combina": o primeiro nome é igual e cada parte seguinte aparece no nome do cadastro, na ordem
     * (uma letra sozinha vale como inicial).
     */
    private function sugerir(string $nome, Collection $associados): array
    {
        $t = $this->tokens($nome);
        if ($t === []) {
            return ['nao_encontrado', []];
        }

        $exatos = $associados->filter(fn ($a) => $a['tokens'] === $t);
        if ($exatos->count() === 1) {
            return ['exato', $this->resumo($exatos)];
        }

        $combinam = $associados->filter(fn ($a) => $this->combina($t, $a['tokens']));

        // Sem resultado: tenta sem as siglas de 2 letras que às vezes vêm no fim (ex.: "-CE", "PM")
        $semSiglas = array_values(array_filter($t, fn ($p) => strlen($p) !== 2));
        if ($combinam->isEmpty() && $semSiglas !== [] && $semSiglas !== $t) {
            $combinam = $associados->filter(fn ($a) => $this->combina($semSiglas, $a['tokens']));
        }

        return match (true) {
            $combinam->count() === 1 => ['provavel', $this->resumo($combinam)],
            $combinam->count() > 1 => ['varios', $this->resumo($combinam->take(8))],
            default => ['nao_encontrado', []],
        };
    }

    private function combina(array $procurado, array $cadastro): bool
    {
        if ($procurado[0] !== $cadastro[0]) {
            return false;
        }

        $pos = 1;
        foreach (array_slice($procurado, 1) as $parte) {
            $achou = false;
            for (; $pos < count($cadastro); $pos++) {
                $ok = strlen($parte) === 1 ? str_starts_with($cadastro[$pos], $parte) : $cadastro[$pos] === $parte;
                if ($ok) {
                    $achou = true;
                    $pos++;
                    break;
                }
            }
            if (!$achou) {
                return false;
            }
        }

        return true;
    }

    private function resumo(Collection $lista): array
    {
        return $lista->map(fn ($a) => ['id' => $a['id'], 'nome' => $a['nome'], 'cpf_final' => substr((string) $a['cpf'], -4)])->values()->all();
    }

    /** "JOSÉ DA SILVA-CE" -> ['jose', 'silva', 'ce'] (sem "da", "de", "dos"...) */
    private function tokens(?string $nome): array
    {
        $limpo = Str::of((string) $nome)->ascii()->lower()->replaceMatches('/[^a-z ]+/', ' ')->squish()->toString();

        return array_values(array_filter(explode(' ', $limpo), fn ($p) => $p !== '' && !in_array($p, ['da', 'de', 'do', 'das', 'dos', 'e'], true)));
    }

    private function data($valor): ?Carbon
    {
        if (is_numeric($valor)) {
            return Carbon::parse(LeitorPlanilha::dataExcel((float) $valor));
        }
        try {
            return $valor ? Carbon::parse((string) $valor) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
