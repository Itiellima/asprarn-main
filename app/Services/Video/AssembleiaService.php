<?php

namespace App\Services\Video;

use App\Models\User;
use App\Models\Video\Presenca;
use App\Models\Video\Transmissao;
use App\Models\Video\Votacao;
use App\Models\Video\Voto;
use App\Services\AuditoriaService;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Assembleias e reuniões por vídeo: presença (com aviso prévio e código), votações durante a transmissão
 * (nominal ou secreta, com código do voto) e relatório final com código de conferência.
 */
class AssembleiaService
{
    public function __construct(private AuditoriaService $auditoria)
    {
    }

    public function presenca(User $u, Transmissao $t): ?Presenca
    {
        return Presenca::where('transmissao_id', $t->id)->where('user_id', $u->id)->whereNotNull('ciente_em')->first();
    }

    /** O associado aceitou o aviso e entrou: a presença passa a ser registrada */
    public function entrar(User $u, Transmissao $t, ?string $ip): Presenca
    {
        if (!$t->lista_presenca || $t->status !== 'ao_vivo') {
            throw new DomainException('A lista de presença só funciona com a transmissão ao vivo.');
        }
        $p = Presenca::firstOrNew(['transmissao_id' => $t->id, 'user_id' => $u->id]);
        if (!$p->exists) {
            $p->fill(['associado_id' => $u->associado_id, 'entrou_em' => now(), 'visto_em' => now()]);
        }
        $p->ciente_em ??= now();
        $p->codigo ??= $this->codigoLivre(Presenca::class);
        $p->ip ??= $ip;
        $p->save();

        return $p;
    }

    /** A cada minuto a página avisa que o associado continua assistindo */
    public function continuar(User $u, Transmissao $t): void
    {
        $p = $this->presenca($u, $t);
        if (!$p || $t->status !== 'ao_vivo') {
            return;
        }
        $segundos = $p->visto_em ? $p->visto_em->diffInSeconds(now()) : 60;
        if ($segundos < 60) {
            return; // a página avisa a cada 30 s; o minuto conta quando completa
        }
        $p->minutos += min(2, (int) floor($segundos / 60)); // no máximo 2 min por aviso: quem fechou a página não acumula
        $p->visto_em = now();
        $p->save();
    }

    public function criarVotacao(User $u, Transmissao $t, string $pergunta, array $opcoes, string $modo): Votacao
    {
        $opcoes = array_values(array_unique(array_filter(array_map(fn ($o) => trim(mb_substr($o, 0, 200)), $opcoes))));
        if (count($opcoes) < 2) {
            throw new DomainException('A votação precisa de pelo menos duas opções.');
        }
        $v = Votacao::create(['transmissao_id' => $t->id, 'pergunta' => $pergunta, 'opcoes' => $opcoes, 'modo' => $modo, 'status' => 'rascunho', 'criada_por' => $u->id]);
        $this->auditoria->registrar('transmissao_votacao_criada', ['recurso_tipo' => 'Votacao', 'recurso_id' => $v->id,
            'recurso_descricao' => "{$t->titulo}: {$pergunta} (" . implode(' / ', $opcoes) . ", {$modo})"], $u);

        return $v;
    }

    public function abrir(User $u, Votacao $v): void
    {
        if ($v->status !== 'rascunho') {
            throw new DomainException('Esta votação já foi aberta.');
        }
        if ($v->transmissao->status !== 'ao_vivo') {
            throw new DomainException('Abra a votação com a transmissão ao vivo.');
        }
        $v->update(['status' => 'aberta', 'aberta_em' => now()]);
        $this->auditoria->registrar('transmissao_votacao_aberta', ['recurso_tipo' => 'Votacao', 'recurso_id' => $v->id, 'recurso_descricao' => $v->pergunta], $u);
    }

    public function encerrar(User $u, Votacao $v): void
    {
        if ($v->status !== 'aberta') {
            throw new DomainException('Esta votação não está aberta.');
        }
        $v->update(['status' => 'encerrada', 'encerrada_em' => now()]);
        $res = collect($v->resultado())->map(fn ($n, $o) => "{$o}: {$n}")->join('; ');
        $this->auditoria->registrar('transmissao_votacao_encerrada', ['recurso_tipo' => 'Votacao', 'recurso_id' => $v->id,
            'recurso_descricao' => "{$v->pergunta} – resultado: {$res}"], $u);
    }

    public function votar(User $u, Votacao $v, string $opcao): Voto
    {
        $t = $v->transmissao;
        if ($v->status !== 'aberta' || $t->status !== 'ao_vivo') {
            throw new DomainException('Esta votação não está aberta.');
        }
        if (!$u->associado_id) {
            throw new DomainException('Só associados votam.');
        }
        if (!$this->presenca($u, $t)) {
            throw new DomainException('Para votar, entre na transmissão (sua presença precisa estar registrada).');
        }
        if (!in_array($opcao, $v->opcoes, true)) {
            throw new DomainException('Opção inválida.');
        }
        if (Voto::where('votacao_id', $v->id)->where('user_id', $u->id)->exists()) {
            throw new DomainException('Seu voto nesta votação já foi registrado.');
        }

        return DB::transaction(function () use ($u, $v, $opcao) {
            $voto = Voto::create(['votacao_id' => $v->id, 'user_id' => $u->id, 'associado_id' => $u->associado_id,
                'opcao' => $v->modo === 'nominal' ? $opcao : null, 'codigo' => $this->codigoLivre(Voto::class), 'votado_em' => now()]);
            if ($v->modo === 'secreto') {
                // Chave aleatória (v4): a ordem da urna não pode acompanhar a ordem de quem votou
                DB::table('transmissao_urna')->insert(['id' => (string) Str::uuid(), 'votacao_id' => $v->id, 'opcao' => $opcao]);
            }

            return $voto;
        });
    }

    /** Relatório final: ganha um código de conferência (o mesmo em todas as impressões) */
    public function emitirRelatorio(User $u, Transmissao $t): void
    {
        if (!$t->codigo_relatorio) {
            $t->update(['codigo_relatorio' => $this->codigoLivre(Transmissao::class, 'codigo_relatorio'), 'relatorio_em' => now(), 'relatorio_por' => $u->id]);
            $this->auditoria->registrar('transmissao_relatorio', ['recurso_tipo' => 'Transmissao', 'recurso_id' => $t->id,
                'recurso_descricao' => "Relatório de presença e votações: {$t->titulo} (código {$t->codigo_relatorio})"], $u);
        }
    }

    private function codigoLivre(string $model, string $coluna = 'codigo'): string
    {
        do {
            $c = Transmissao::novoCodigo();
        } while ($model::where($coluna, $c)->exists());

        return $c;
    }

    /** Nome para mostrar na conferência pública: primeiro e último nome, iniciais no meio */
    public static function nomeParcial(?string $nome): string
    {
        $p = preg_split('/\s+/', trim((string) $nome)) ?: [];
        if (count($p) <= 2) {
            return implode(' ', $p);
        }
        $meio = array_map(fn ($x) => mb_strlen($x) <= 3 ? mb_strtolower($x) : mb_substr($x, 0, 1) . '.', array_slice($p, 1, -1));

        return implode(' ', [$p[0], ...$meio, end($p)]);
    }
}
