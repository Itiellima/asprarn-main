<?php

namespace App\Services;

use App\Models\ProtocoloProcesso;
use App\Models\ProtocoloUnidade;
use App\Models\Recado\Conversa;
use App\Models\Recado\Membro;
use App\Models\Recado\Mensagem;
use App\Models\User;
use App\Services\App\NotificacaoCelular;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Recados da equipe: conversa rápida dentro do sistema, no lugar dos grupos de celular.
 * - conversa direta entre duas pessoas da equipe;
 * - grupo do setor (quem está no setor pelo Protocolo; as Presidências participam de todos);
 * - grupos criados pelas Presidências (ex.: Diretoria, diretores das regionais).
 * Ninguém lê conversa de que não participa (nem o Admin). O aviso no celular não mostra o texto do recado.
 */
class RecadoService
{
    /** Perfis da equipe (associado comum, conveniado e contador não usam os recados) */
    public const PERFIS_EQUIPE = ['presidente', 'presidente_deliberativo', 'admin', 'moderador', 'financeiro', 'conselho_fiscal',
        'coordenador_juridico', 'advogado', 'estagiario', 'secretaria_juridica', 'comissao_eleitoral', 'comissao', 'membro_setor'];

    /** Anexos no SeaweedFS (bucket privado), para não sumirem quando o contêiner é trocado */
    public const DISCO = 'documentos';

    public const ANEXO_MAX_KB = 10240;

    public function __construct(private AuditoriaService $auditoria, private NotificacaoCelular $celular)
    {
    }

    public function ehEquipe(?User $u): bool
    {
        return $u !== null && $u->hasAnyRole(self::PERFIS_EQUIPE);
    }

    private function presidencia(User $u): bool
    {
        return $u->hasAnyRole(['presidente', 'presidente_deliberativo']);
    }

    /** Pessoas da equipe com quem se pode conversar */
    public function equipe(): Collection
    {
        return User::role(self::PERFIS_EQUIPE)->orderBy('name')->get(['id', 'name', 'email'])->unique('id')->values();
    }

    /** Mantém o grupo de cada setor igual à lista de membros do setor no Protocolo (+ Presidências) */
    public function sincronizarSetores(User $u): void
    {
        $unidades = $this->presidencia($u) ? ProtocoloUnidade::all() : $u->unidadesProtocolo()->get();
        if ($unidades->isEmpty()) {
            return;
        }
        $presidentes = User::role(['presidente', 'presidente_deliberativo'])->pluck('id');
        foreach ($unidades as $un) {
            $membrosSetor = $un->usuarios()->pluck('users.id');
            if ($membrosSetor->isEmpty()) {
                continue; // setor sem ninguém: não cria grupo
            }
            $c = Conversa::firstOrCreate(['unidade_id' => $un->id], ['tipo' => 'setor', 'nome' => $un->rotulo()]);
            $desejados = $membrosSetor->merge($presidentes)->unique();
            $atuais = $c->membros()->pluck('user_id');
            foreach ($desejados->diff($atuais) as $id) {
                $c->membros()->create(['user_id' => $id, 'lido_ate' => (int) $c->mensagens()->max('id')]);
            }
            $sairam = $atuais->diff($desejados);
            if ($sairam->isNotEmpty()) {
                $c->membros()->whereIn('user_id', $sairam)->delete(); // saiu do setor: deixa de ver o grupo
            }
        }
    }

    /** Conversas do usuário, da mais recente para a mais antiga, com o número de recados não lidos */
    public function conversasDe(User $u): Collection
    {
        $minhas = Membro::where('user_id', $u->id)->get()->keyBy('conversa_id');
        if ($minhas->isEmpty()) {
            return collect();
        }
        $conversas = Conversa::with(['usuarios:id,name', 'unidade'])->whereIn('id', $minhas->keys())
            ->orderByDesc(DB::raw('COALESCE(ultima_em, created_at)'))->get();
        $ultimas = Mensagem::whereIn('id', Mensagem::selectRaw('MAX(id)')->whereIn('conversa_id', $conversas->pluck('id'))->groupBy('conversa_id'))
            ->with('autor:id,name')->get()->keyBy('conversa_id');

        return $conversas->map(function (Conversa $c) use ($u, $minhas, $ultimas) {
            $m = $minhas[$c->id];
            $ult = $ultimas[$c->id] ?? null;
            $c->setAttribute('nao_lidos', Mensagem::where('conversa_id', $c->id)->where('id', '>', $m->lido_ate)
                ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $u->id))->whereNull('apagada_em')->count());
            $c->setAttribute('previa', $ult ? (($ult->user_id === $u->id ? 'Você' : explode(' ', (string) $ult->autor?->name)[0]) . ': '
                . ($ult->apagada_em ? 'recado apagado' : ($ult->texto ? mb_strimwidth($ult->texto, 0, 60, '…') : '📎 ' . $ult->anexo_nome))) : 'Sem recados ainda');
            $c->setAttribute('silenciada', $m->silenciada);

            return $c;
        });
    }

    public function naoLidos(User $u): int
    {
        return (int) DB::table('recado_mensagens as m')
            ->join('recado_membros as b', fn ($j) => $j->on('b.conversa_id', '=', 'm.conversa_id')->where('b.user_id', $u->id))
            ->whereColumn('m.id', '>', 'b.lido_ate')->where('b.silenciada', false)
            ->where(fn ($q) => $q->whereNull('m.user_id')->orWhere('m.user_id', '!=', $u->id))->whereNull('m.apagada_em')->count();
    }

    public function membro(User $u, Conversa $c): ?Membro
    {
        return $c->membros()->where('user_id', $u->id)->first();
    }

    public function exigirMembro(User $u, Conversa $c): Membro
    {
        $m = $this->membro($u, $c);
        if (!$m) {
            throw new DomainException('Você não participa desta conversa.');
        }

        return $m;
    }

    // ================================================================= abrir conversas

    public function direta(User $u, User $outro): Conversa
    {
        if ($outro->id === $u->id || !$this->ehEquipe($outro)) {
            throw new DomainException('Escolha uma pessoa da equipe.');
        }
        $chave = min($u->id, $outro->id) . '-' . max($u->id, $outro->id);

        return DB::transaction(function () use ($u, $outro, $chave) {
            $c = Conversa::firstOrCreate(['chave_direta' => $chave], ['tipo' => 'direta', 'criada_por' => $u->id]);
            foreach ([$u->id, $outro->id] as $id) {
                $c->membros()->firstOrCreate(['user_id' => $id]);
            }

            return $c;
        });
    }

    /** Grupo livre (ex.: Diretoria, diretores das regionais): só as Presidências criam */
    public function criarGrupo(User $u, string $nome, array $ids): Conversa
    {
        if (!$this->presidencia($u)) {
            throw new DomainException('Só as Presidências criam grupos. Os grupos dos setores são criados sozinhos.');
        }
        $pessoas = User::whereIn('id', $ids)->get()->filter(fn ($p) => $this->ehEquipe($p));

        return DB::transaction(function () use ($u, $nome, $pessoas) {
            $c = Conversa::create(['tipo' => 'grupo', 'nome' => mb_substr(trim($nome), 0, 120), 'criada_por' => $u->id]);
            $c->membros()->create(['user_id' => $u->id, 'administra' => true]);
            foreach ($pessoas as $p) {
                $c->membros()->firstOrCreate(['user_id' => $p->id]);
            }
            $this->auditoria->registrar('recado_grupo', ['recurso_tipo' => 'Recados', 'recurso_id' => $c->id,
                'recurso_descricao' => "Criou o grupo de recados \"{$c->nome}\" com " . ($pessoas->count() + 1) . ' pessoa(s)'], $u);

            return $c;
        });
    }

    public function podeAdministrar(User $u, Conversa $c): bool
    {
        return $c->tipo === 'grupo' && ($this->presidencia($u) && $this->membro($u, $c) || $c->membros()->where('user_id', $u->id)->where('administra', true)->exists());
    }

    public function incluir(User $u, Conversa $c, User $p): void
    {
        if (!$this->podeAdministrar($u, $c) || !$this->ehEquipe($p)) {
            throw new DomainException('Não é possível incluir esta pessoa.');
        }
        $c->membros()->firstOrCreate(['user_id' => $p->id], ['lido_ate' => (int) $c->mensagens()->max('id')]);
        $this->aviso($c, "{$u->name} incluiu {$p->name} no grupo.");
    }

    public function retirar(User $u, Conversa $c, User $p): void
    {
        if (!$this->podeAdministrar($u, $c) && $u->id !== $p->id) {
            throw new DomainException('Não é possível retirar esta pessoa.');
        }
        if ($c->tipo !== 'grupo') {
            throw new DomainException('Só dá para sair de grupos criados pela Presidência.');
        }
        $c->membros()->where('user_id', $p->id)->delete();
        $this->aviso($c, $u->id === $p->id ? "{$p->name} saiu do grupo." : "{$u->name} retirou {$p->name} do grupo.");
    }

    /** Linha de aviso dentro da conversa (sem autor) */
    private function aviso(Conversa $c, string $texto): void
    {
        $c->mensagens()->create(['texto' => $texto]);
        $c->update(['ultima_em' => now()]);
    }

    // ================================================================= recados

    public function enviar(User $u, Conversa $c, ?string $texto, bool $importante = false, ?UploadedFile $anexo = null): Mensagem
    {
        $this->exigirMembro($u, $c);
        $texto = $texto !== null ? trim(mb_substr($texto, 0, 4000)) : null;
        if (($texto === null || $texto === '') && !$anexo) {
            throw new DomainException('Escreva o recado ou anexe um arquivo.');
        }
        $dados = ['user_id' => $u->id, 'texto' => $texto ?: null, 'importante' => $importante];
        if ($anexo) {
            $dados += ['anexo_caminho' => $anexo->store('recados/' . now()->format('Y/m'), self::DISCO),
                'anexo_nome' => mb_substr($anexo->getClientOriginalName(), 0, 200), 'anexo_tipo' => mb_substr((string) $anexo->getMimeType(), 0, 100),
                'anexo_bytes' => $anexo->getSize()];
        }
        $m = $c->mensagens()->create($dados);
        $c->update(['ultima_em' => now()]);
        $c->membros()->where('user_id', $u->id)->update(['lido_ate' => $m->id]);

        // Aviso no celular para quem não silenciou a conversa (sem o texto, que pode ter dado de associado)
        $titulo = $c->tipo === 'direta' ? "Recado de {$u->name}" : "Recado em {$c->nomePara($u)}";
        $c->membros()->where('user_id', '!=', $u->id)->where('silenciada', false)->with('user')->get()
            ->each(fn ($mb) => $mb->user && $this->celular->enviar($mb->user, $importante ? "Importante – {$titulo}" : $titulo,
                $c->tipo === 'direta' ? 'Toque para ler no sistema da ASPRA.' : "{$u->name} mandou um recado. Toque para ler.", route('recados.index', ['c' => $c->id])));

        return $m;
    }

    /** Recados depois de um id, e marca como lidos */
    public function recados(User $u, Conversa $c, int $depois = 0, int $limite = 200): Collection
    {
        $m = $this->exigirMembro($u, $c);
        $q = $c->mensagens()->with('autor:id,name')->where('id', '>', $depois);
        $lista = $depois === 0 ? $q->orderByDesc('id')->limit($limite)->get()->reverse()->values() : $q->orderBy('id')->limit($limite)->get();
        if ($lista->isNotEmpty() && $lista->last()->id > $m->lido_ate) {
            $m->update(['lido_ate' => $lista->last()->id]);
        }

        return $lista;
    }

    /** Na conversa direta: até onde a outra pessoa já leu (para mostrar "lido") */
    public function lidoPeloOutro(User $u, Conversa $c): int
    {
        return $c->tipo === 'direta' ? (int) $c->membros()->where('user_id', '!=', $u->id)->value('lido_ate') : 0;
    }

    public function apagar(User $u, Mensagem $m): void
    {
        if ($m->user_id !== $u->id) {
            throw new DomainException('Só quem escreveu pode apagar o recado.');
        }
        if ($m->created_at->lt(now()->subMinutes(Mensagem::MINUTOS_PARA_APAGAR))) {
            throw new DomainException('O recado só pode ser apagado até ' . Mensagem::MINUTOS_PARA_APAGAR . ' minutos depois de enviado.');
        }
        $m->update(['apagada_em' => now()]); // o conteúdo fica guardado, mas some para todos
        $this->auditoria->registrar('recado_apagado', ['recurso_tipo' => 'Recados', 'recurso_id' => $m->conversa_id,
            'recurso_descricao' => 'Apagou um recado enviado às ' . $m->created_at->format('d/m/Y H:i')], $u);
    }

    public function silenciar(User $u, Conversa $c, bool $silenciar): void
    {
        $this->exigirMembro($u, $c)->update(['silenciada' => $silenciar]);
    }

    public function caminhoAnexo(User $u, Mensagem $m): string
    {
        $this->exigirMembro($u, $m->conversa);
        if (!$m->anexo_caminho || $m->apagada_em || !Storage::disk(self::DISCO)->exists($m->anexo_caminho)) {
            throw new DomainException('Arquivo não disponível.');
        }

        return $m->anexo_caminho;
    }

    /** Números de processo do Protocolo citados no texto viram link (o Protocolo confere se a pessoa pode abrir) */
    public function processosCitados(Collection $mensagens): array
    {
        $nums = [];
        foreach ($mensagens as $m) {
            if ($m->texto && preg_match_all('~\b(\d{6}/\d{4})\b~', $m->texto, $mm)) {
                $nums = array_merge($nums, $mm[1]);
            }
        }

        return $nums ? ProtocoloProcesso::whereIn('numero', array_unique($nums))->pluck('id', 'numero')->all() : [];
    }
}
