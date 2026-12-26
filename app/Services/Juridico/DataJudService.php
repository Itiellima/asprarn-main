<?php

namespace App\Services\Juridico;

use App\Models\Juridico\Caso;
use App\Models\Juridico\Movimento;
use DomainException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Consulta pública de processos no CNJ (API Pública do DataJud): classe, órgão julgador (vara/câmara/turma),
 * grau (instância) e movimentações. É informação pública; não traz o nome do magistrado nem o texto das decisões
 * (esses a equipe informa no caso). Chave: DATAJUD_API_KEY (a chave pública divulgada pelo CNJ na wiki do DataJud).
 */
class DataJudService
{
    /** Justiça Estadual (8): código do tribunal → sigla usada na API */
    private const ESTADUAIS = [1 => 'tjac', 2 => 'tjal', 3 => 'tjap', 4 => 'tjam', 5 => 'tjba', 6 => 'tjce', 7 => 'tjdft', 8 => 'tjes', 9 => 'tjgo', 10 => 'tjma',
        11 => 'tjmt', 12 => 'tjms', 13 => 'tjmg', 14 => 'tjpa', 15 => 'tjpb', 16 => 'tjpr', 17 => 'tjpe', 18 => 'tjpi', 19 => 'tjrj', 20 => 'tjrn',
        21 => 'tjrs', 22 => 'tjro', 23 => 'tjrr', 24 => 'tjsc', 25 => 'tjse', 26 => 'tjsp', 27 => 'tjto'];

    private const GRAUS = ['G1' => '1º grau', 'G2' => '2º grau', 'JE' => 'Juizado Especial', 'TR' => 'Turma Recursal', 'SUP' => 'Tribunal Superior',
        'TRU' => 'Turma Regional de Uniformização', 'TNU' => 'Turma Nacional de Uniformização', 'CJF' => 'Conselho da Justiça Federal'];

    /** Movimentos que o associado vê como "decisão" */
    private const DECISOES = ['senten', 'decis', 'acórdão', 'acordao', 'julgamento', 'procedên', 'procedencia', 'improced', 'homologa', 'liminar',
        'tutela', 'provimento', 'extinç', 'extinc', 'trânsito em julgado', 'transito em julgado'];

    public function disponivel(): bool
    {
        return filled(config('services.datajud.key'));
    }

    /** Sigla do tribunal pelo número CNJ (NNNNNNN-DD.AAAA.J.TR.OOOO) */
    public function tribunal(string $cnj): ?string
    {
        $d = preg_replace('/\D/', '', $cnj);
        if (strlen($d) !== 20) {
            return null;
        }
        $j = (int) $d[13];
        $tr = (int) substr($d, 14, 2);

        return match ($j) {
            8 => self::ESTADUAIS[$tr] ?? null,
            4 => $tr >= 1 && $tr <= 6 ? "trf{$tr}" : null,
            5 => $tr >= 1 && $tr <= 24 ? "trt{$tr}" : null,
            3 => 'stj',
            9 => match ($tr) { 13 => 'tjmmg', 21 => 'tjmrs', 26 => 'tjmsp', default => null }, // Justiça Militar estadual
            default => null,
        };
    }

    /** O CNJ costuma levar de 20 a 30 segundos para responder (o nginx espera até 120) */
    private const ESPERA = 60;

    /**
     * Atualiza o caso com o que o CNJ tem. Devolve quantos movimentos novos entraram.
     * $tentativas: só repete quando o CNJ não responde ou está fora do ar (na tela é uma só, para a pessoa não esperar demais).
     */
    public function atualizar(Caso $caso, int $tentativas = 1): int
    {
        if (!$this->disponivel()) {
            throw new DomainException('A consulta ao CNJ não está configurada (DATAJUD_API_KEY no servidor).');
        }
        if (!$caso->numero_processo || !($tribunal = $this->tribunal($caso->numero_processo))) {
            throw new DomainException('Número do processo ausente ou de tribunal que a consulta pública não cobre.');
        }
        try {
            $r = Http::timeout(self::ESPERA)->connectTimeout(10)
                ->retry($tentativas, 2000, fn (Throwable $e) => $e instanceof ConnectionException
                    || ($e instanceof RequestException && $e->response->serverError()), throw: false)
                ->withHeaders(['Authorization' => 'APIKey ' . config('services.datajud.key')])
                ->post("https://api-publica.datajud.cnj.jus.br/api_publica_{$tribunal}/_search", [
                    'query' => ['match' => ['numeroProcesso' => preg_replace('/\D/', '', $caso->numero_processo)]], 'size' => 10,
                ]);
            if (!$r->successful()) {
                throw new DomainException('O CNJ não respondeu (erro ' . $r->status() . ').');
            }
            $hits = collect($r->json('hits.hits', []))->pluck('_source');
            if ($hits->isEmpty()) {
                throw new DomainException('O CNJ ainda não tem este processo na consulta pública.');
            }
            // O mesmo processo pode vir por grau (1º e 2º): fica o mais recente como "onde tramita"
            $atual = $hits->sortByDesc(fn ($h) => $h['dataHoraUltimaAtualizacao'] ?? '')->first();
            $novos = 0;
            foreach ($hits as $h) {
                foreach ($h['movimentos'] ?? [] as $m) {
                    $nome = trim((string) ($m['nome'] ?? ''));
                    if ($nome === '') {
                        continue;
                    }
                    $comp = collect($m['complementosTabelados'] ?? [])->map(fn ($c) => trim(($c['nome'] ?? '') . (isset($c['descricao']) ? " ({$c['descricao']})" : '')))->filter()->implode('; ');
                    $data = isset($m['dataHora']) ? Carbon::parse($m['dataHora'])->setTimezone(config('app.timezone')) : null;
                    $chave = hash('sha256', ($m['codigo'] ?? '') . '|' . $nome . '|' . ($m['dataHora'] ?? '') . '|' . ($h['grau'] ?? ''));
                    $criado = Movimento::firstOrCreate(['caso_id' => $caso->id, 'chave' => $chave], [
                        'data_hora' => $data, 'nome' => Str::limit($nome, 250, ''), 'complemento' => $comp ? Str::limit($comp, 495, '') : null,
                        'orgao' => Str::limit((string) ($m['orgaoJulgador']['nome'] ?? $h['orgaoJulgador']['nome'] ?? ''), 195, '') ?: null,
                        'decisao' => $this->ehDecisao($nome . ' ' . $comp), 'origem' => 'datajud',
                    ]);
                    $novos += $criado->wasRecentlyCreated ? 1 : 0;
                }
            }
            $ultimo = Movimento::where('caso_id', $caso->id)->orderByDesc('data_hora')->first();
            $caso->forceFill(array_filter([
                'classe' => $atual['classe']['nome'] ?? null,
                'orgao' => $atual['orgaoJulgador']['nome'] ?? null,
                'instancia' => self::GRAUS[$atual['grau'] ?? ''] ?? ($atual['grau'] ?? null),
            ]) + [
                'ultima_movimentacao' => $ultimo ? Str::limit($ultimo->nome . ($ultimo->complemento ? " – {$ultimo->complemento}" : ''), 295, '') : $caso->ultima_movimentacao,
                'ultima_movimentacao_em' => $ultimo?->data_hora ?? $caso->ultima_movimentacao_em,
                'datajud_atualizado_em' => now(), 'datajud_erro' => null,
            ])->save();

            return $novos;
        } catch (Throwable $e) {
            $caso->forceFill(['datajud_erro' => Str::limit($e->getMessage(), 195, ''), 'datajud_atualizado_em' => now()])->save();
            throw $e instanceof DomainException ? $e : new DomainException('Falha na consulta ao CNJ.');
        }
    }

    public function ehDecisao(string $texto): bool
    {
        $t = mb_strtolower($texto);

        return collect(self::DECISOES)->contains(fn ($p) => str_contains($t, $p));
    }
}
