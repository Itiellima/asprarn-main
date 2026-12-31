<?php

namespace App\Services\Video;

use App\Helpers\CpfHelper;
use App\Jobs\AvisarReuniaoNoCelular;
use App\Models\Associado;
use App\Models\Juridico\Caso;
use App\Models\Notificacao;
use App\Models\ProtocoloUnidade;
use App\Models\Reuniao\Participante;
use App\Models\Reuniao\Reuniao;
use App\Models\Reuniao\Sinal;
use App\Models\Reuniao\Votacao;
use App\Models\Reuniao\Voto;
use App\Models\User;
use App\Models\Video\Transmissao;
use App\Services\AuditoriaService;
use App\Services\Juridico\CasoService;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Reuniões por vídeo fechadas, com convidados escolhidos.
 *
 * Quem marca: as Presidências (qualquer reunião); diretores, secretários e assessores só no próprio setor;
 * o setor de Convênios (DSOC) com as conveniadas; advogados só nos casos deles e o(a) Coordenador(a) em todos os do Jurídico.
 * Convidado de fora: nome, CPF e código individual, e aguarda na sala de espera até ser aceito.
 */
class ReuniaoService
{
    /** A reunião chama os convidados a partir de tantos minutos antes da hora marcada */
    public const MINUTOS_ANTES = 15;

    public const HORAS_CHAMANDO_AMPLA = 4;

    public const LIMITE_GRAVACAO_BYTES = 800 * 1024 * 1024;

    public function __construct(private AuditoriaService $auditoria, private CasoService $casos)
    {
    }

    // ================================================================= quem pode

    private function presidencia(User $u): bool
    {
        return $u->hasAnyRole(['presidente', 'presidente_deliberativo']);
    }

    /** Setores (Protocolo) em que o usuário pode marcar reunião */
    public function setoresDe(User $u): Collection
    {
        if ($this->presidencia($u)) {
            return ProtocoloUnidade::orderBy('nome')->get();
        }

        return $u->hasRole('membro_setor') ? $u->unidadesProtocolo()->orderBy('nome')->get() : collect();
    }

    /** Tipos de reunião que o usuário pode marcar */
    public function tiposQuePodeMarcar(User $u): array
    {
        if ($this->profissionalConveniado($u)) {
            return ['saude'];
        }
        if ($this->presidencia($u)) {
            return array_values(array_diff(array_keys(Reuniao::TIPOS), ['saude'])); // atendimento é só do profissional
        }
        $tipos = [];
        if ($u->hasRole('membro_setor') && $u->unidadesProtocolo()->exists()) {
            $tipos[] = 'setor';
        }
        if ($u->hasRole('membro_setor') && $u->unidadesProtocolo()->where('sigla', 'DSOC')->exists()) {
            $tipos[] = 'convenio';
        }
        if ($u->ehAdvogado()) {
            $tipos[] = 'juridico';
        }

        return $tipos;
    }

    /** Profissional de empresa conveniada com convênio ativo (acesso criado em Convênios → empresa → "Criar acesso") */
    public function profissionalConveniado(User $u): bool
    {
        return $u->hasRole('conveniado') && $u->empresa_id
            && \App\Models\Empresa::whereKey($u->empresa_id)->where('convenio_ativo', true)->exists();
    }

    public function podeMarcarAlguma(User $u): bool
    {
        return $this->tiposQuePodeMarcar($u) !== [];
    }

    /** Casos do Jurídico em que o usuário pode marcar reunião: o advogado nos dele; Coordenador e Presidências em todos */
    public function casosDe(User $u): Builder
    {
        $q = Caso::query()->where('etapa', '!=', 'encerrado');
        if ($u->gestorDoSetorJuridico()) {
            return $q;
        }

        return $u->ehAdvogado() ? $q->whereHas('responsaveis', fn ($r) => $r->whereKey($u->id)) : $q->whereRaw('1 = 0');
    }

    public function podeMarcarNoCaso(User $u, Caso $c): bool
    {
        return $this->casosDe($u)->whereKey($c->id)->exists();
    }

    /** Organiza a reunião: convida, aceita na sala de espera, abre votação, escreve a ata, encerra e emite o relatório */
    public function podeGerir(User $u, Reuniao $r): bool
    {
        if ($r->privada()) {
            return $r->criada_por === $u->id; // só o profissional que marcou
        }
        if ($this->presidencia($u) || $r->criada_por === $u->id) {
            return true;
        }
        if ($r->participantes()->where('user_id', $u->id)->where('papel', 'organizador')->exists()) {
            return true;
        }

        return $r->tipo === 'juridico' && $r->caso && $u->coordenaJuridico();
    }

    /** Vê a reunião na lista (sem entrar): quem organiza, os convidados e, no setor, os membros do setor */
    public function podeVer(User $u, Reuniao $r): bool
    {
        if ($this->podeGerir($u, $r) || $r->participantes()->where('user_id', $u->id)->whereNotIn('status', ['removido'])->exists()) {
            return true;
        }
        if ($r->privada()) {
            return false;
        }
        if ($r->tipo === 'juridico') {
            return $r->caso !== null && $u->gestorDoSetorJuridico() || ($r->caso && $r->caso->responsaveis()->whereKey($u->id)->exists());
        }

        return $r->unidade_id && $u->unidadesProtocolo()->whereKey($r->unidade_id)->exists();
    }

    /** Reuniões que aparecem na lista do usuário */
    public function visiveis(User $u): Builder
    {
        $q = Reuniao::query()->with(['unidade', 'caso', 'criador', 'empresa'])->withCount('participantes');
        // Atendimentos com profissional conveniado: só para quem marcou e para quem foi atendido, nunca para a ASPRA
        $q->where(fn ($q) => $q->where('tipo', '!=', 'saude')->orWhere('criada_por', $u->id)
            ->orWhereHas('participantes', fn ($p) => $p->where('user_id', $u->id)));
        if ($this->presidencia($u)) {
            return $q;
        }
        $setores = $u->unidadesProtocolo()->pluck('protocolo_unidades.id');

        return $q->where(function ($q) use ($u, $setores) {
            $q->where('criada_por', $u->id)
                ->orWhereHas('participantes', fn ($p) => $p->where('user_id', $u->id))
                ->orWhereIn('unidade_id', $setores->all() ?: [0]);
            if ($u->gestorDoSetorJuridico()) {
                $q->orWhere('tipo', 'juridico');
            } elseif ($u->ehEquipeJuridica()) {
                $q->orWhereHas('caso.responsaveis', fn ($r) => $r->whereKey($u->id));
            }
        });
    }

    // ================================================================= marcar e convidar

    public function criar(User $u, array $d): Reuniao
    {
        $tipo = $d['tipo'] ?? '';
        if (!in_array($tipo, $this->tiposQuePodeMarcar($u), true)) {
            throw new DomainException('Você não pode marcar este tipo de reunião.');
        }
        if ($tipo === 'saude') {
            return $this->criarAtendimento($u, $d);
        }
        $unidade = !empty($d['unidade_id']) ? ProtocoloUnidade::find($d['unidade_id']) : null;
        $caso = null;
        if ($tipo === 'setor') {
            if (!$unidade && !$this->presidencia($u)) {
                throw new DomainException('Escolha o setor da reunião.');
            }
            if ($unidade && !$this->setoresDe($u)->contains('id', $unidade->id)) {
                throw new DomainException('Você só pode marcar reunião do seu setor.');
            }
        } elseif ($tipo === 'convenio') {
            $unidade = ProtocoloUnidade::where('sigla', 'DSOC')->first() ?? $unidade;
        } elseif ($tipo === 'juridico') {
            $caso = !empty($d['caso_id']) ? Caso::find($d['caso_id']) : null;
            if (!$caso) {
                throw new DomainException('A reunião do Jurídico precisa estar ligada a um caso.');
            }
            if (!$this->podeMarcarNoCaso($u, $caso)) {
                throw new DomainException('Você só pode marcar reunião nos casos em que é responsável.');
            }
            $unidade = null;
        } else {
            $unidade = null;
        }
        $modo = ($d['modo'] ?? 'sistema') === 'ampla' ? 'ampla' : 'sistema';
        $link = trim((string) ($d['link_externo'] ?? '')) ?: null;
        if ($link && !preg_match('~^https://~i', $link)) {
            throw new DomainException('O link da videochamada precisa começar com https://');
        }
        if ($modo === 'ampla' && !$link && !config('services.video.servidor_reunioes')) {
            throw new DomainException('Na reunião ampla, informe o link da videochamada (Google Meet, Zoom...). Quando a ASPRA tiver o servidor de vídeo próprio, o link é criado sozinho.');
        }

        return DB::transaction(function () use ($u, $d, $tipo, $unidade, $caso, $modo, $link) {
            $r = Reuniao::create([
                'codigo' => Str::lower(Str::random(16)), 'titulo' => mb_substr(trim($d['titulo']), 0, 200), 'tipo' => $tipo,
                'pauta' => isset($d['pauta']) ? mb_substr(trim($d['pauta']), 0, 5000) ?: null : null,
                'unidade_id' => $unidade?->id, 'regional_id' => $d['regional_id'] ?? $unidade?->regional_id, 'caso_id' => $caso?->id,
                'inicio_previsto' => $d['inicio_previsto'] ?? null, 'modo' => $modo, 'link_externo' => $link,
                // No Jurídico a gravação vem desligada; só fica disponível se quem marca permitir
                'gravacao_permitida' => (bool) ($d['gravacao_permitida'] ?? false), 'criada_por' => $u->id,
            ]);
            $r->participantes()->create(['user_id' => $u->id, 'nome' => $u->name, 'papel' => 'organizador',
                'cpf' => $this->cpfDoUsuario($u), 'status' => 'convidado']);
            $this->auditoria->registrar('reuniao_marcada', ['recurso_tipo' => 'Reuniao', 'recurso_id' => $r->id,
                'recurso_descricao' => $r->descricaoAuditoria() . ($caso ? " – caso {$caso->numero}" : '')], $u);
            if ($caso) {
                $this->casos->andamento($caso, 'reuniao', 'Reunião por vídeo marcada: ' . $r->titulo
                    . ($r->inicio_previsto ? ' (' . $r->inicio_previsto->format('d/m/Y H:i') . ')' : '') . '.', $u);
            }

            return $r;
        });
    }

    /**
     * Atendimento com profissional conveniado. O profissional informa o CPF do associado (titular): o sistema só confirma
     * que é associado, sem mostrar dados da ficha. Se o atendido for dependente, ele recebe um código e entra com nome e CPF.
     */
    private function criarAtendimento(User $u, array $d): Reuniao
    {
        $cpf = preg_replace('/\D/', '', (string) ($d['associado_cpf'] ?? ''));
        if (strlen($cpf) !== 11) {
            throw new DomainException('Informe o CPF do associado (titular) com 11 números.');
        }
        $assoc = Associado::withoutGlobalScopes()->whereIn('cpf', [$cpf, CpfHelper::formatar($cpf)])->first();
        if (!$assoc) {
            throw new DomainException('Este CPF não é de um associado da ASPRA. Confira com a pessoa.');
        }
        $dependente = ($d['atendido'] ?? 'titular') === 'dependente';
        $depCpf = $dependente && !empty($d['dependente_cpf']) ? preg_replace('/\D/', '', $d['dependente_cpf']) : null;
        if ($dependente && empty(trim((string) ($d['dependente_nome'] ?? '')))) {
            throw new DomainException('Informe o nome do dependente que será atendido.');
        }
        if ($depCpf && !CpfHelper::validar($depCpf)) {
            throw new DomainException('O CPF do dependente não é válido.');
        }
        $empresa = \App\Models\Empresa::find($u->empresa_id);
        $titularUser = User::where('associado_id', $assoc->id)->first();

        return DB::transaction(function () use ($u, $d, $assoc, $dependente, $depCpf, $empresa, $titularUser, $cpf) {
            $r = Reuniao::create([
                'codigo' => Str::lower(Str::random(16)), 'titulo' => 'Atendimento por vídeo – ' . mb_substr((string) $empresa?->nome, 0, 150),
                'tipo' => 'saude', 'empresa_id' => $empresa?->id, 'inicio_previsto' => $d['inicio_previsto'] ?? null,
                'modo' => 'sistema', 'gravacao_permitida' => false, 'criada_por' => $u->id,
            ]);
            $r->participantes()->create(['user_id' => $u->id, 'nome' => $u->name, 'papel' => 'organizador', 'status' => 'convidado']);
            $codigoDependente = null;
            if ($dependente) {
                $p = $r->participantes()->create(['externo' => true, 'nome' => mb_substr(trim($d['dependente_nome']), 0, 200),
                    'parentesco' => !empty($d['parentesco']) ? mb_substr(trim($d['parentesco']), 0, 50) : null,
                    'cpf' => $depCpf, 'cpf_previo' => (bool) $depCpf,
                    'codigo_convite' => $this->codigoLivre(Participante::class, 'codigo_convite'), 'status' => 'convidado']);
                $codigoDependente = $p->codigo_convite;
            }
            if ($titularUser) {
                // O titular pode acompanhar (ex.: filho menor) e recebe o aviso
                $r->participantes()->create(['user_id' => $titularUser->id, 'nome' => $titularUser->name, 'cpf' => $cpf, 'status' => 'convidado']);
            } elseif (!$dependente) {
                // Associado ainda sem acesso ao sistema: entra como convidado, com o CPF da ficha
                $r->participantes()->create(['externo' => true, 'nome' => $assoc->nome, 'cpf' => $cpf, 'cpf_previo' => true,
                    'codigo_convite' => $this->codigoLivre(Participante::class, 'codigo_convite'), 'status' => 'convidado']);
            }
            $quando = $r->inicio_previsto ? ' em ' . $r->inicio_previsto->format('d/m/Y \à\s H:i') : '';
            Notificacao::create(['associado_id' => $assoc->id, 'titulo' => 'Atendimento por vídeo marcado',
                'mensagem' => "Atendimento por vídeo com {$empresa?->nome}{$quando}"
                    . ($dependente ? " para {$d['dependente_nome']}. Código para o dependente entrar: {$codigoDependente}." : '.')
                    . ' A ASPRA não tem acesso ao conteúdo do atendimento.',
                'link' => route('reuniao.sala', $r->codigo), 'lida' => false, 'tipo' => 'reuniao']);
            $this->auditoria->registrar('reuniao_marcada', ['recurso_tipo' => 'Reuniao', 'recurso_id' => $r->id,
                'recurso_descricao' => $r->descricaoAuditoria()], $u);

            return $r;
        });
    }

    /** Para o controle do convênio: só o número de atendimentos realizados por empresa no mês, sem nomes */
    public function atendimentosPorEmpresa(string $mes): Collection
    {
        $inicio = \Illuminate\Support\Carbon::parse($mes . '-01')->startOfMonth();

        return Reuniao::where('tipo', 'saude')->where('status', 'encerrada')
            ->whereBetween('encerrada_em', [$inicio, $inicio->copy()->endOfMonth()])
            ->selectRaw('empresa_id, count(*) as total')->groupBy('empresa_id')->pluck('total', 'empresa_id');
    }

    private function exigirNaoPrivada(Reuniao $r, string $o): void
    {
        if ($r->privada()) {
            throw new DomainException("Atendimento com profissional conveniado não tem {$o}.");
        }
    }

    private function cpfDoUsuario(User $u): ?string
    {
        $cpf = $u->associado_id ? Associado::withoutGlobalScopes()->whereKey($u->associado_id)->value('cpf') : null;

        return $cpf ? preg_replace('/\D/', '', $cpf) : null;
    }

    private function exigirAberta(Reuniao $r): void
    {
        if ($r->encerrada()) {
            throw new DomainException('Esta reunião já foi encerrada.');
        }
    }

    private function exigirVaga(Reuniao $r): void
    {
        $convidados = $r->participantes()->whereNotIn('status', ['recusado', 'removido'])->count();
        if ($convidados >= $r->limite() + ($r->modo === 'sistema' ? 4 : 5)) {
            throw new DomainException('Já há convidados demais para esta reunião.');
        }
    }

    /** Convida um usuário do sistema (equipe ou associado): ele entra direto, sem sala de espera */
    public function convidarUsuario(User $quem, Reuniao $r, User $convidado): Participante
    {
        $this->exigirNaoPrivada($r, 'convites extras');
        $this->exigirAberta($r);
        if ($p = $r->participantes()->where('user_id', $convidado->id)->first()) {
            if (in_array($p->status, ['removido', 'recusado'], true)) {
                $p->update(['status' => 'convidado']);
            }

            return $p;
        }
        $this->exigirVaga($r);
        $p = $r->participantes()->create(['user_id' => $convidado->id, 'nome' => $convidado->name,
            'cpf' => $this->cpfDoUsuario($convidado), 'status' => 'convidado']);
        if ($convidado->associado_id) {
            Notificacao::create(['associado_id' => $convidado->associado_id, 'titulo' => 'Convite para reunião por vídeo',
                'mensagem' => "{$quem->name} convidou você para a reunião \"{$r->titulo}\""
                    . ($r->inicio_previsto ? ' em ' . $r->inicio_previsto->format('d/m/Y \à\s H:i') : '') . '. Entre pelo link na hora marcada.',
                'link' => route('reuniao.sala', $r->codigo), 'lida' => false, 'tipo' => 'reuniao']);
        } else {
            AvisarReuniaoNoCelular::dispatch($r->id, $convidado->id); // conta da equipe ou do conveniado, sem ficha de associado
        }
        $this->auditoria->registrar('reuniao_convite', ['recurso_tipo' => 'Reuniao', 'recurso_id' => $r->id,
            'recurso_descricao' => $r->descricaoAuditoria() . ' – convidou ' . $convidado->name], $quem);

        return $p;
    }

    /** Convidado de fora: recebe um código só dele; se o CPF já for informado, só entra quem digitar esse CPF */
    public function convidarExterno(User $quem, Reuniao $r, string $nome, ?string $cpf, ?string $telefone): Participante
    {
        $this->exigirNaoPrivada($r, 'convites extras');
        $this->exigirAberta($r);
        $this->exigirVaga($r);
        $cpf = $cpf ? preg_replace('/\D/', '', $cpf) : null;
        if ($cpf && !CpfHelper::validar($cpf)) {
            throw new DomainException('O CPF informado não é válido.');
        }
        if ($cpf && $r->participantes()->where('cpf', $cpf)->whereNotIn('status', ['removido'])->exists()) {
            throw new DomainException('Esta pessoa (mesmo CPF) já foi convidada.');
        }
        $p = $r->participantes()->create([
            'externo' => true, 'nome' => mb_substr(trim($nome), 0, 200), 'cpf' => $cpf, 'cpf_previo' => (bool) $cpf,
            'telefone' => $telefone ? mb_substr(preg_replace('/\D/', '', $telefone), 0, 20) : null,
            'codigo_convite' => $this->codigoLivre(Participante::class, 'codigo_convite'), 'status' => 'convidado',
        ]);
        $this->auditoria->registrar('reuniao_convite', ['recurso_tipo' => 'Reuniao', 'recurso_id' => $r->id,
            'recurso_descricao' => $r->descricaoAuditoria() . ' – convidado(a) de fora: ' . $p->nome . ($cpf ? ' (CPF ' . CpfHelper::mascarar($cpf) . ')' : '')], $quem);

        return $p;
    }

    /** Texto pronto do convite para o organizador mandar por WhatsApp ou e-mail */
    public function textoConvite(Reuniao $r, Participante $p): string
    {
        $quando = $r->inicio_previsto ? $r->inicio_previsto->format('d/m/Y \à\s H:i') : 'na data combinada';
        if ($r->privada()) {
            return "Olá, {$p->nome}! Seu atendimento por vídeo com " . ($r->empresa?->nome ?? 'o profissional conveniado da ASPRA PM/RN') . " está marcado {$quando}.\n"
                . 'Para entrar, abra: ' . route('reuniao.sala', $r->codigo) . "\n"
                . "Seu código: {$p->codigo_convite}\n"
                . 'Na entrada, informe seu nome completo, seu CPF e o código. O atendimento é privado: a ASPRA não tem acesso ao conteúdo. '
                . 'Funciona no celular ou no computador, pelo navegador.';
        }

        return "Olá, {$p->nome}! A ASPRA PM/RN convida você para uma reunião por vídeo {$quando}.\n"
            . 'Assunto: ' . ($r->sigilosa() ? 'reunião do setor Jurídico' : $r->titulo) . "\n"
            . 'Para entrar, abra: ' . route('reuniao.sala', $r->codigo) . "\n"
            . "Seu código de convite: {$p->codigo_convite}\n"
            . 'Na entrada, informe seu nome completo, seu CPF e o código. Sua presença será registrada. '
            . 'Funciona no celular ou no computador, pelo navegador (Chrome, Safari ou Edge).';
    }

    public function retirar(User $quem, Reuniao $r, Participante $p): void
    {
        if ($p->papel === 'organizador') {
            throw new DomainException('Quem organiza não pode ser retirado.');
        }
        $p->update(['status' => 'removido', 'saiu_em' => $p->status === 'admitido' ? now() : $p->saiu_em]);
        Sinal::create(['reuniao_id' => $r->id, 'de_id' => $p->id, 'tipo' => 'sair']);
        $this->auditoria->registrar('reuniao_participante_retirado', ['recurso_tipo' => 'Reuniao', 'recurso_id' => $r->id,
            'recurso_descricao' => $r->descricaoAuditoria() . ' – retirou ' . $p->nomeExibido()], $quem);
    }

    // ================================================================= entrada

    /** Convidado de fora digita nome, CPF e código; vai para a sala de espera */
    public function entrarExterno(Reuniao $r, string $nome, string $cpf, string $codigo, bool $ciente, ?bool $aceitaGravacao, ?string $ip): Participante
    {
        $this->exigirAberta($r);
        if (!$ciente) {
            throw new DomainException('Para entrar, marque que está ciente do registro da sua presença.');
        }
        $cpf = preg_replace('/\D/', '', $cpf);
        if (!CpfHelper::validar($cpf)) {
            throw new DomainException('O CPF informado não é válido. Confira os números.');
        }
        $codigo = strtoupper(str_replace(' ', '', trim($codigo)));
        $codigo = preg_replace('/^([A-Z0-9]{4})([A-Z0-9]{4})$/', '$1-$2', $codigo);
        $p = $r->participantes()->where('externo', true)->where('codigo_convite', $codigo)->first();
        if (!$p || in_array($p->status, ['removido', 'recusado'], true)) {
            throw new DomainException('Código de convite não encontrado para esta reunião. Confira o código que recebeu.');
        }
        if ($p->cpf_previo && $p->cpf !== $cpf) {
            $this->auditoria->registrar('reuniao_entrada_negada', ['recurso_tipo' => 'Reuniao', 'recurso_id' => $r->id,
                'recurso_descricao' => $r->descricaoAuditoria() . ($r->privada() ? ' – CPF diferente do convite' : " – CPF diferente do convite de {$p->nome}")], null, false);
            throw new DomainException('O CPF não confere com o do convite. Confira os números ou fale com quem convidou você.');
        }
        if (!$p->cpf_previo && $p->cpf && $p->cpf !== $cpf) {
            throw new DomainException('Este código já foi usado por outra pessoa. Cada convite é individual.');
        }
        $this->exigirConsentimentoGravacao($r, $aceitaGravacao);
        $p->fill(['nome_informado' => mb_substr(trim($nome), 0, 200), 'cpf' => $cpf, 'ciente_em' => $p->ciente_em ?? now(),
            'aceitou_gravacao' => $aceitaGravacao, 'ip' => $ip, 'visto_em' => now()]);
        if ($p->status === 'convidado') {
            $p->status = 'espera';
        }
        $p->save();
        $this->auditoria->registrar('reuniao_entrada', ['recurso_tipo' => 'Reuniao', 'recurso_id' => $r->id,
            'recurso_descricao' => $r->descricaoAuditoria() . ($r->privada() ? ' – entrada na sala de espera' : " – {$p->nomeExibido()} (CPF " . CpfHelper::mascarar($cpf) . ') na sala de espera')], null, false);

        return $p;
    }

    /** Usuário do sistema convidado: aceita o aviso e entra direto (sem sala de espera) */
    public function entrarUsuario(User $u, Reuniao $r, bool $ciente, ?bool $aceitaGravacao, ?string $ip): Participante
    {
        $this->exigirAberta($r);
        $p = $r->participantes()->where('user_id', $u->id)->first();
        if (!$p || in_array($p->status, ['removido', 'recusado'], true)) {
            throw new DomainException('Você não está na lista de convidados desta reunião.');
        }
        if (!$ciente) {
            throw new DomainException('Para entrar, marque que está ciente do registro da sua presença.');
        }
        $this->exigirConsentimentoGravacao($r, $aceitaGravacao);
        if ($p->status !== 'admitido') {
            $this->exigirLugar($r);
        }
        $p->fill(['ciente_em' => $p->ciente_em ?? now(), 'aceitou_gravacao' => $aceitaGravacao, 'ip' => $ip,
            'status' => 'admitido', 'entrou_em' => $p->entrou_em ?? now(), 'visto_em' => now()]);
        $p->save();
        if ($p->papel === 'organizador' && $r->status === 'agendada') {
            $r->update(['status' => 'aberta', 'aberta_em' => now()]);
        }

        return $p;
    }

    private function exigirConsentimentoGravacao(Reuniao $r, ?bool $aceita): void
    {
        if ($r->gravacao === 'gravando' && $aceita !== true) {
            throw new DomainException('Esta reunião está sendo gravada. Para entrar agora, é preciso concordar com a gravação.');
        }
    }

    private function exigirLugar(Reuniao $r): void
    {
        $dentro = $r->participantes()->where('status', 'admitido')
            ->where('visto_em', '>=', now()->subSeconds(Participante::SEGUNDOS_VIVO))->count();
        if ($dentro >= $r->limite()) {
            throw new DomainException("A sala está cheia ({$r->limite()} pessoas). "
                . ($r->modo === 'sistema' ? 'Para mais gente, marque a reunião como ampla.' : ''));
        }
    }

    public function admitir(User $quem, Reuniao $r, Participante $p): void
    {
        $this->exigirAberta($r);
        if ($p->status !== 'espera') {
            throw new DomainException('Esta pessoa não está na sala de espera.');
        }
        $this->exigirLugar($r);
        $p->update(['status' => 'admitido', 'entrou_em' => $p->entrou_em ?? now()]);
        if ($r->status === 'agendada') {
            $r->update(['status' => 'aberta', 'aberta_em' => now()]);
        }
        $this->auditoria->registrar('reuniao_admitido', ['recurso_tipo' => 'Reuniao', 'recurso_id' => $r->id,
            'recurso_descricao' => $r->descricaoAuditoria() . ($r->privada() ? ' – entrada aceita' : " – aceitou {$p->nomeExibido()} (CPF {$p->cpfMascarado()})")], $quem);
    }

    public function recusar(User $quem, Reuniao $r, Participante $p): void
    {
        if ($p->status !== 'espera') {
            throw new DomainException('Esta pessoa não está na sala de espera.');
        }
        $p->update(['status' => 'recusado']);
        $this->auditoria->registrar('reuniao_recusado', ['recurso_tipo' => 'Reuniao', 'recurso_id' => $r->id,
            'recurso_descricao' => $r->descricaoAuditoria() . ($r->privada() ? ' – entrada recusada' : " – recusou a entrada de {$p->nomeExibido()}")], $quem);
    }

    // ================================================================= durante a reunião

    /**
     * Reuniões que estão chamando os convidados agora: abertas, com alguém dentro. Aberta muito antes da hora marcada
     * (o organizador testando) ainda não chama. Na ampla a pessoa pode estar na chamada com a página do sistema fechada:
     * vale por um tempo depois do início.
     */
    public function chamando(): Builder
    {
        $recente = now()->subHours(self::HORAS_CHAMANDO_AMPLA);

        return Reuniao::query()->where('status', 'aberta')
            ->where(fn ($q) => $q->whereNull('inicio_previsto')->orWhere('inicio_previsto', '<=', now()->addMinutes(self::MINUTOS_ANTES)))
            ->where(fn ($q) => $q
                ->whereHas('participantes', fn ($p) => $p->where('status', 'admitido')->where('visto_em', '>=', now()->subSeconds(VideoService::SEGUNDOS_TOCANDO)))
                ->orWhere(fn ($q) => $q->where('modo', 'ampla')->where(fn ($q) => $q->where('aberta_em', '>=', $recente)->orWhere('inicio_previsto', '>=', $recente))));
    }

    /** As que chamam esta pessoa: foi convidada e ainda não entrou */
    public function chamandoAgora(User $u): Collection
    {
        return $this->chamando()->whereHas('participantes', fn ($p) => $p->where('user_id', $u->id)->where('status', 'convidado'))->latest('aberta_em')->get();
    }

    /** Uma notificação por reunião no celular dos convidados, na primeira vez em que ela chama */
    private function avisarInicio(Reuniao $r): void
    {
        $chave = "reuniao-avisada:{$r->id}";
        if ($r->status === 'aberta' && !Cache::has($chave) && $this->chamando()->whereKey($r->id)->exists() && Cache::add($chave, 1, now()->addDays(2))) {
            AvisarReuniaoNoCelular::dispatch($r->id);
        }
    }

    /** A página avisa a cada poucos segundos: marca quem está dentro e soma o tempo de participação */
    public function marcarVisto(Reuniao $r, Participante $p): void
    {
        $agora = now();
        if ($p->status === 'admitido' && $r->status === 'aberta' && $p->visto_em) {
            $p->segundos += min(10, max(0, $p->visto_em->diffInSeconds($agora))); // fechou a página: não acumula
            $p->saiu_em = null;
        }
        $p->visto_em = $agora;
        $p->saveQuietly();
    }

    public function sinal(Reuniao $r, Participante $de, ?int $para, string $tipo, ?string $dados): void
    {
        if ($r->status !== 'aberta' || $de->status !== 'admitido') {
            throw new DomainException('A reunião não está aberta para você.');
        }
        if ($para && !$r->participantes()->whereKey($para)->exists()) {
            throw new DomainException('Participante inválido.');
        }
        Sinal::create(['reuniao_id' => $r->id, 'de_id' => $de->id, 'para_id' => $para, 'tipo' => $tipo,
            'dados' => $dados !== null ? mb_substr($dados, 0, 60000) : null]);
    }

    /** O que a página de cada participante precisa saber agora */
    public function estado(Reuniao $r, Participante $eu, int $depois, bool $gestor): array
    {
        $this->marcarVisto($r, $eu);
        if ($gestor) {
            $this->avisarInicio($r);
        }
        $todos = $r->participantes()->get();
        $dentro = $todos->filter(fn ($p) => $p->dentro())->values();

        $dados = [
            'status' => $r->status,
            'eu' => ['id' => $eu->id, 'status' => $eu->status],
            'participantes' => $dentro->map(fn ($p) => ['id' => $p->id, 'nome' => $p->nomeExibido(), 'papel' => $p->papel])->all(),
            'gravacao' => $r->gravacao,
            'sinais' => $eu->status === 'admitido'
                ? Sinal::where('reuniao_id', $r->id)->where('id', '>', $depois)->where('de_id', '!=', $eu->id)
                    ->where(fn ($q) => $q->whereNull('para_id')->orWhere('para_id', $eu->id))
                    ->orderBy('id')->limit(200)->get(['id', 'de_id', 'tipo', 'dados'])->toArray()
                : [],
            'votacoes' => $r->votacoes()->where('status', 'aberta')->get()->map(fn ($v) => [
                'id' => $v->id, 'pergunta' => $v->pergunta, 'opcoes' => $v->opcoes, 'modo' => $v->modo,
                'votei' => Voto::where('votacao_id', $v->id)->where('participante_id', $eu->id)->value('codigo'),
            ])->all(),
            'meu_codigo' => $eu->codigo_presenca,
            'pedido_gravacao' => $r->gravacao === 'pedida' && $eu->status === 'admitido' && $eu->aceitou_gravacao === null,
        ];
        if ($gestor) {
            $vivosEspera = $todos->where('status', 'espera')
                ->filter(fn ($p) => $p->visto_em && $p->visto_em->gt(now()->subSeconds(Participante::SEGUNDOS_VIVO)));
            $dados['espera'] = $vivosEspera->map(fn ($p) => ['id' => $p->id, 'nome' => $p->nomeExibido(),
                'convite' => $p->nome, 'cpf' => $p->cpfMascarado(), 'cpf_confere' => $p->cpf_previo])->values()->all();
            $dados['grava_aqui'] = !$r->gravacao_por || $r->gravacao_por === $eu->user_id;
            $dados['consentimentos'] = $dentro->map(fn ($p) => ['nome' => $p->nomeExibido(), 'aceitou' => $p->aceitou_gravacao])->all();
        }

        return $dados;
    }

    public function sair(Reuniao $r, Participante $p): void
    {
        if ($p->status === 'admitido') {
            $p->update(['saiu_em' => now(), 'visto_em' => now()->subMinutes(5)]);
            if ($r->status === 'aberta') {
                Sinal::create(['reuniao_id' => $r->id, 'de_id' => $p->id, 'tipo' => 'sair']);
            }
        }
    }

    // ================================================================= votação

    public function criarVotacao(User $u, Reuniao $r, string $pergunta, array $opcoes, string $modo): Votacao
    {
        $this->exigirNaoPrivada($r, 'votação');
        if ($r->status !== 'aberta') {
            throw new DomainException('Abra a votação com a reunião acontecendo.');
        }
        $opcoes = array_values(array_unique(array_filter(array_map(fn ($o) => trim(mb_substr((string) $o, 0, 200)), $opcoes))));
        if (count($opcoes) < 2) {
            throw new DomainException('A votação precisa de pelo menos duas opções.');
        }
        $v = $r->votacoes()->create(['pergunta' => mb_substr(trim($pergunta), 0, 500), 'opcoes' => $opcoes,
            'modo' => $modo === 'secreto' ? 'secreto' : 'nominal', 'status' => 'aberta', 'aberta_em' => now(), 'criada_por' => $u->id]);
        $this->auditoria->registrar('reuniao_votacao_aberta', ['recurso_tipo' => 'Reuniao', 'recurso_id' => $r->id,
            'recurso_descricao' => $r->descricaoAuditoria() . " – votação: {$v->pergunta} (" . implode(' / ', $opcoes) . ", {$v->modo})"], $u);

        return $v;
    }

    public function encerrarVotacao(?User $u, Votacao $v): void
    {
        if ($v->status !== 'aberta') {
            throw new DomainException('Esta votação já foi encerrada.');
        }
        $v->update(['status' => 'encerrada', 'encerrada_em' => now()]);
        $res = collect($v->resultado())->map(fn ($n, $o) => "{$o}: {$n}")->join('; ');
        $this->auditoria->registrar('reuniao_votacao_encerrada', ['recurso_tipo' => 'Reuniao', 'recurso_id' => $v->reuniao_id,
            'recurso_descricao' => "{$v->pergunta} – resultado: {$res}"], $u, $u !== null);
    }

    public function votar(Reuniao $r, Participante $p, Votacao $v, string $opcao): Voto
    {
        if ($v->reuniao_id !== $r->id || $v->status !== 'aberta' || $r->status !== 'aberta') {
            throw new DomainException('Esta votação não está aberta.');
        }
        if ($p->status !== 'admitido') {
            throw new DomainException('Só quem está participando da reunião pode votar.');
        }
        if (!in_array($opcao, $v->opcoes, true)) {
            throw new DomainException('Opção inválida.');
        }

        return DB::transaction(function () use ($p, $v, $opcao) {
            if (Voto::where('votacao_id', $v->id)->where('participante_id', $p->id)->lockForUpdate()->exists()) {
                throw new DomainException('Seu voto nesta votação já foi registrado.');
            }
            $voto = Voto::create(['votacao_id' => $v->id, 'participante_id' => $p->id,
                'opcao' => $v->modo === 'nominal' ? $opcao : null, 'codigo' => $this->codigoLivre(Voto::class), 'votado_em' => now()]);
            if ($v->modo === 'secreto') {
                DB::table('reuniao_urna')->insert(['id' => (string) Str::uuid(), 'votacao_id' => $v->id, 'opcao' => $opcao]);
            }

            return $voto;
        });
    }

    // ================================================================= gravação (só com a concordância de todos)

    public function pedirGravacao(User $u, Reuniao $r): void
    {
        $this->exigirNaoPrivada($r, 'gravação');
        if (!$r->gravacao_permitida) {
            throw new DomainException('A gravação não foi permitida quando a reunião foi marcada.');
        }
        if ($r->status !== 'aberta' || $r->modo !== 'sistema') {
            throw new DomainException('A gravação só funciona na reunião dentro do sistema, com ela acontecendo.');
        }
        if (in_array($r->gravacao, ['pedida', 'gravando'], true)) {
            return;
        }
        $r->participantes()->where('status', 'admitido')->update(['aceitou_gravacao' => null]);
        $r->participantes()->where('user_id', $u->id)->update(['aceitou_gravacao' => true]);
        $r->update(['gravacao' => 'pedida', 'gravacao_por' => $u->id]);
        $this->auditoria->registrar('reuniao_gravacao_pedida', ['recurso_tipo' => 'Reuniao', 'recurso_id' => $r->id, 'recurso_descricao' => $r->descricaoAuditoria()], $u);
    }

    /** Cada presente responde; se alguém não concordar, não grava. Começa quando todos os presentes concordaram */
    public function responderGravacao(Reuniao $r, Participante $p, bool $aceito): void
    {
        if ($r->gravacao !== 'pedida') {
            throw new DomainException('Não há pedido de gravação.');
        }
        $p->update(['aceitou_gravacao' => $aceito]);
        $this->auditoria->registrar($aceito ? 'reuniao_gravacao_aceita' : 'reuniao_gravacao_recusada', ['recurso_tipo' => 'Reuniao', 'recurso_id' => $r->id,
            'recurso_descricao' => $r->descricaoAuditoria() . ' – ' . $p->nomeExibido()], $p->user, false);
        if (!$aceito) {
            $r->update(['gravacao' => 'recusada']);

            return;
        }
        $faltam = $r->participantes()->get()->filter(fn ($x) => $x->dentro() && $x->aceitou_gravacao !== true)->count();
        if ($faltam === 0) {
            $r->update(['gravacao' => 'gravando']);
        }
    }

    public function receberPedaco(User $u, Reuniao $r, UploadedFile $pedaco, bool $inicio = false): void
    {
        if (!$this->podeGerir($u, $r) || !$r->aceitaTrecho() || ($r->gravacao_por && $r->gravacao_por !== $u->id)) {
            throw new DomainException('Gravação não autorizada por todos os presentes.');
        }
        app(VideoService::class)->guardarPedaco($r, $pedaco, $inicio, 'reunioes', self::LIMITE_GRAVACAO_BYTES);
    }

    public function pararGravacao(?User $u, Reuniao $r): void
    {
        $r->update($r->camposAoParar());
    }

    // ================================================================= ata, encerramento e relatório

    public function salvarAta(User $u, Reuniao $r, ?string $ata): void
    {
        $this->exigirNaoPrivada($r, 'ata no sistema (as anotações ficam com o profissional)');
        $r->update(['ata' => $ata !== null ? mb_substr($ata, 0, 60000) : null]);
    }

    /** Sem $u: encerrada pelo sistema porque ficou vazia, com o fim em $fim (o último sinal) */
    public function encerrar(?User $u, Reuniao $r, ?\DateTimeInterface $fim = null): void
    {
        if ($r->encerrada()) {
            return;
        }
        DB::transaction(function () use ($u, $r, $fim) {
            $r->votacoes()->where('status', 'aberta')->get()->each(fn ($v) => $this->encerrarVotacao($u, $v));
            $this->pararGravacao($u, $r);
            $r->participantes()->where('status', 'admitido')->whereNull('saiu_em')
                ->update(['saiu_em' => $fim ? DB::raw('visto_em') : now()]);
            $r->privada() ? null : $r->participantes()->where('status', 'admitido')->whereNull('codigo_presenca')->get()
                ->each(fn ($p) => $p->update(['codigo_presenca' => $this->codigoLivre(Participante::class, 'codigo_presenca')]));
            $r->update(['status' => $r->aberta_em ? 'encerrada' : 'cancelada', 'encerrada_em' => $fim ?? now()]);
            Sinal::where('reuniao_id', $r->id)->delete(); // mensagens de conexão não servem mais
        });
        $presentes = $r->participantes()->where('status', 'admitido')->count();
        $this->auditoria->registrar($u ? 'reuniao_encerrada' : 'reuniao_encerrada_automatica', ['recurso_tipo' => 'Reuniao', 'recurso_id' => $r->id,
            'recurso_descricao' => $r->descricaoAuditoria() . ($r->privada() ? '' : " – {$presentes} participante(s)")], $u, $u !== null);
        if ($r->caso) {
            $andamento = $this->casos->andamento($r->caso, 'reuniao', "Reunião por vídeo realizada: {$r->titulo}, com {$presentes} participante(s). "
                . 'O relatório de presença, votações e ata está na reunião (Reuniões por vídeo).', $u);
            $u ?: $andamento->update(['user_nome' => 'Sistema']);
        }
    }

    public function emitirRelatorio(User $u, Reuniao $r): void
    {
        $this->exigirNaoPrivada($r, 'relatório');
        if (!$r->codigo_relatorio) {
            $r->update(['codigo_relatorio' => $this->codigoLivre(Reuniao::class, 'codigo_relatorio'), 'relatorio_em' => now(), 'relatorio_por' => $u->id]);
            $this->auditoria->registrar('reuniao_relatorio', ['recurso_tipo' => 'Reuniao', 'recurso_id' => $r->id,
                'recurso_descricao' => $r->descricaoAuditoria() . " – relatório (código {$r->codigo_relatorio})"], $u);
        }
    }

    /** Os códigos de conferência não se repetem entre presenças, votos e relatórios (transmissões e reuniões) */
    private function codigoEmUso(string $c): bool
    {
        return \App\Models\Video\Presenca::where('codigo', $c)->exists()
            || \App\Models\Video\Voto::where('codigo', $c)->exists()
            || Transmissao::where('codigo_relatorio', $c)->exists()
            || Participante::where('codigo_presenca', $c)->orWhere('codigo_convite', $c)->exists()
            || Voto::where('codigo', $c)->exists()
            || Reuniao::where('codigo_relatorio', $c)->exists();
    }

    private function codigoLivre(string $model, string $coluna = 'codigo'): string
    {
        do {
            $c = Transmissao::novoCodigo();
        } while ($model::where($coluna, $c)->exists() || $this->codigoEmUso($c));

        return $c;
    }
}
