<?php

namespace App\Services\Video;

use App\Jobs\AvisarEquipeDaChamada;
use App\Models\Associado;
use App\Models\Notificacao;
use App\Models\User;
use App\Models\Video\Sala;
use App\Services\AuditoriaService;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Videoatendimento: sala de espera (com posição na fila), chamada de vídeo direta entre os navegadores (WebRTC,
 * sinalização por aqui mesmo), modo internet fraca e gravação só com o consentimento do associado.
 */
class VideoService
{
    /** Quem saiu da página da sala de espera há mais que isto não conta na fila */
    public const SEGUNDOS_VIVO = 45;

    /** Sem sinal há mais que isto, o outro lado é avisado de que a pessoa saiu */
    public const SEGUNDOS_AUSENTE = 30;

    /** SeaweedFS (privado): o disco do contêiner se perde a cada deploy */
    public const DISCO = 'documentos';

    /** A chamada da equipe toca na tela do associado enquanto quem chamou está na sala (aba em segundo plano só dá sinal 1 vez por minuto) */
    public const SEGUNDOS_TOCANDO = 75;

    public const TITULO_CHAMADA = 'Videoatendimento: a ASPRA está chamando você';

    public const LIMITE_GRAVACAO_BYTES = 600 * 1024 * 1024;

    public function __construct(private AuditoriaService $auditoria) {}

    // ---------------------------------------------------------------- quem atende

    public function podeAtender(User $u, string $area): bool
    {
        if ($u->hasAnyRole(['presidente', 'presidente_deliberativo'])) {
            return true;
        }

        return match ($area) {
            'juridico' => $u->hasAnyRole(['advogado', 'estagiario', 'secretaria_juridica']),
            'administrativo' => $u->hasRole('moderador') || ($u->hasRole('membro_setor') && $u->unidadesProtocolo()->whereIn('sigla', ['SEC', 'DADM', 'ASSADM'])->exists()),
            'convenios' => $u->hasRole('membro_setor') && $u->unidadesProtocolo()->where('sigla', 'DSOC')->exists(),
            // Plantão: quem estiver de plantão agora (escala ou botão), de qualquer setor
            'plantao' => \Illuminate\Support\Facades\Schema::hasTable('plantao_escalas') && app(\App\Services\Plantao\PlantaoService::class)->deServico($u),
            default => false,
        };
    }

    /** Áreas que este usuário da equipe atende */
    public function areasDe(User $u): array
    {
        return array_values(array_filter(array_keys(Sala::AREAS), fn ($a) => $this->podeAtender($u, $a)));
    }

    public function ehAssociadoDaSala(User $u, Sala $s): bool
    {
        return ($s->user_id && $s->user_id === $u->id) || ($u->associado_id && $s->associado_id === $u->associado_id);
    }

    public function ehAtendenteDaSala(User $u, Sala $s): bool
    {
        return $s->atendente_id === $u->id;
    }

    public function podeVerGravacao(User $u, Sala $s): bool
    {
        return $this->ehAssociadoDaSala($u, $s) || $s->atendente_id === $u->id || $this->podeAtender($u, $s->area);
    }

    // ---------------------------------------------------------------- sala de espera

    public function entrarNaEspera(User $u, string $area, ?string $assunto): Sala
    {
        if (!array_key_exists($area, Sala::AREAS)) {
            throw new DomainException('Escolha o setor.');
        }
        $aberta = Sala::where('user_id', $u->id)->whereIn('status', ['espera', 'chamando', 'em_andamento'])->latest('id')->first();
        if ($aberta) {
            return $aberta; // já está numa fila ou chamada: volta para ela
        }

        $s = Sala::create([
            'codigo' => Str::lower(Str::random(20)), 'area' => $area, 'associado_id' => $u->associado_id, 'user_id' => $u->id,
            'assunto' => $assunto ? mb_substr(trim($assunto), 0, 300) : null, 'status' => 'espera',
            'entrou_espera_em' => now(), 'visto_associado_em' => now(),
        ]);
        // Sair e entrar de novo em seguida não enche o celular da equipe de avisos
        if (Cache::add("chamada-avisada:{$u->id}:{$area}", 1, 120)) {
            AvisarEquipeDaChamada::dispatch($s->id);
        }

        return $s;
    }

    /** Quantas pessoas estão na frente (só conta quem ainda está com a sala de espera aberta) */
    public function posicao(Sala $s): int
    {
        if ($s->status !== 'espera') {
            return 0;
        }

        return $this->filaViva($s->area)->filter(fn ($o) => $o->entrou_espera_em < $s->entrou_espera_em
            || ($o->entrou_espera_em == $s->entrou_espera_em && $o->id < $s->id))->count();
    }

    public function filaViva(string $area): Collection
    {
        return Sala::with(['associado', 'usuario'])->where('area', $area)->where('status', 'espera')
            ->where('visto_associado_em', '>=', now()->subSeconds(self::SEGUNDOS_VIVO))
            ->orderBy('entrou_espera_em')->orderBy('id')->get();
    }

    public function atender(User $u, Sala $s): void
    {
        if (!$this->podeAtender($u, $s->area)) {
            throw new DomainException('Você não atende este setor.');
        }
        DB::transaction(function () use ($u, $s) {
            $s = Sala::lockForUpdate()->find($s->id);
            if ($s->status !== 'espera') {
                throw new DomainException('Este associado já está sendo atendido ou saiu da fila.');
            }
            $s->update(['status' => 'em_andamento', 'atendente_id' => $u->id, 'iniciada_em' => now()]);
        });
        $this->auditoria->registrar('video_atendimento_iniciado', ['sala' => $s->codigo, 'area' => $s->area, 'associado_id' => $s->associado_id], $u);
    }

    /** A equipe chama um associado para o vídeo (ex.: atendimento marcado): ele recebe o aviso com o link */
    public function convidar(User $u, Associado $a, string $area, ?string $assunto): Sala
    {
        if (!$this->podeAtender($u, $area)) {
            throw new DomainException('Você não atende este setor.');
        }
        $userAssociado = User::where('associado_id', $a->id)->first();
        $s = Sala::create([
            'codigo' => Str::lower(Str::random(20)), 'area' => $area, 'associado_id' => $a->id, 'user_id' => $userAssociado?->id,
            'atendente_id' => $u->id, 'convidado_por' => $u->id, 'assunto' => $assunto ? mb_substr($assunto, 0, 300) : null,
            'status' => 'chamando', 'entrou_espera_em' => now(),
        ]);
        Notificacao::create(['associado_id' => $a->id, 'titulo' => self::TITULO_CHAMADA,
            'mensagem' => "{$u->name} ({$this->nomeArea($area)}) chamou você para um atendimento por vídeo" . ($assunto ? ": {$assunto}" : '.') . ' Entre pela Minha Página → Atendimento por vídeo.',
            'link' => route('video.sala', $s), 'lida' => false]);
        $this->auditoria->registrar('video_associado_convidado', ['sala' => $s->codigo, 'associado_id' => $a->id], $u);

        return $s;
    }

    /** Salas em que a equipe está, agora, chamando esta pessoa (a sala aceita a entrada por 24 h, mas só toca com alguém esperando) */
    public function chamandoAgora(User $u): Collection
    {
        $limite = now()->subSeconds(self::SEGUNDOS_TOCANDO);

        return Sala::with('atendente')->where('status', 'chamando')->where('atendente_id', '!=', $u->id)
            ->where(fn ($q) => $q->where('user_id', $u->id)->when($u->associado_id, fn ($q, $id) => $q->orWhere('associado_id', $id)))
            ->where(fn ($q) => $q->where('visto_atendente_em', '>=', $limite)->orWhere('created_at', '>=', $limite))
            ->latest('id')->get();
    }

    public function nomeArea(string $a): string
    {
        return Sala::AREAS[$a] ?? $a;
    }

    // ---------------------------------------------------------------- chamada

    public function sinal(Sala $s, string $de, string $tipo, ?string $dados): void
    {
        if (!$s->aberta()) {
            throw new DomainException('O atendimento já foi encerrado.');
        }
        $s->sinais()->create(['de' => $de, 'tipo' => $tipo, 'dados' => $dados !== null ? mb_substr($dados, 0, 60000) : null]);
    }

    /** O que o navegador de cada lado precisa saber agora */
    public function estado(Sala $s, string $lado, int $depois): array
    {
        if ($lado === 'associado' && $s->aberta()) {
            $s->forceFill(['visto_associado_em' => now()])->saveQuietly();
            if ($s->status === 'chamando' && $s->atendente_id) {
                $s->update(['status' => 'em_andamento', 'iniciada_em' => now()]); // associado atendeu ao chamado
            }
        }
        if ($lado === 'atendente' && $s->aberta()) {
            $s->forceFill(['visto_atendente_em' => now()])->saveQuietly();
        }
        $outro = $lado === 'atendente' ? 'associado' : 'atendente';

        return [
            'status' => $s->status,
            'na_frente' => $this->posicao($s),
            'aviso_plantao' => $s->status === 'espera' && $s->area === 'plantao' ? app(\App\Services\Plantao\PlantaoService::class)->avisoSemPlantonista() : null,
            'atendente' => $s->atendente?->name,
            'setor' => $this->nomeArea($s->area),
            'gravacao' => $s->gravacao,
            'outro_ausente' => $s->status === 'em_andamento' && $s->ultimoSinal($outro)->lt(now()->subSeconds(self::SEGUNDOS_AUSENTE)),
            'duracao' => $s->duracao(),
            'sinais' => $s->sinais()->where('de', $outro)->where('id', '>', $depois)->orderBy('id')->get(['id', 'tipo', 'dados'])->toArray(),
        ];
    }

    public function encerrar(User $u, Sala $s, string $lado): void
    {
        if (!$s->aberta()) {
            return;
        }
        $s->update(['status' => $s->status === 'espera' ? 'cancelada' : 'encerrada', 'encerrada_em' => now()] + $s->camposAoParar());
        $s->sinais()->create(['de' => $lado, 'tipo' => 'sair']);
        $this->registrarNoPlantao($s);
        $this->auditoria->registrar('video_atendimento_encerrado', ['sala' => $s->codigo, 'por' => $lado, 'duracao' => $s->duracao()], $u);
    }

    /** Sem ninguém clicar em encerrar (EncerramentoAutomatico): o fim é o do último sinal */
    public function encerrarVazia(Sala $s, \DateTimeInterface $fim, string $motivo): void
    {
        $s->update(['status' => $s->status === 'em_andamento' ? 'encerrada' : 'cancelada', 'encerrada_em' => $fim] + $s->camposAoParar());
        $this->auditoria->registrar('video_encerrado_automatico', ['recurso_tipo' => 'Sala', 'recurso_id' => $s->id,
            'recurso_descricao' => $s->descricaoAuditoria() . ": {$motivo}"], null, false);
        $this->registrarNoPlantao($s);
    }

    /** Chamada do Plantão encerrada vira caso para distribuir. Um erro aqui não desfaz o encerramento */
    private function registrarNoPlantao(Sala $s): void
    {
        if ($s->area === 'plantao') {
            DB::afterCommit(fn () => rescue(fn () => app(\App\Services\Plantao\PlantaoService::class)->casoDaChamada($s->fresh())));
        }
    }

    // ---------------------------------------------------------------- gravação (só com consentimento)

    public function pedirGravacao(User $u, Sala $s): void
    {
        if ($s->status !== 'em_andamento' || $s->atendente_id !== $u->id) {
            throw new DomainException('Só quem está atendendo pode pedir para gravar.');
        }
        if (in_array($s->gravacao, ['pedida', 'aceita', 'gravando'], true)) {
            return;
        }
        $s->update(['gravacao' => 'pedida']);
        $this->sinal($s, 'atendente', 'gravar', null);
    }

    public function consentir(User $u, Sala $s, bool $aceito): void
    {
        if ($s->gravacao !== 'pedida') {
            throw new DomainException('Não há pedido de gravação.');
        }
        $s->update(['gravacao' => $aceito ? 'aceita' : 'recusada', 'consentimento_em' => $aceito ? now() : null]);
        $this->auditoria->registrar($aceito ? 'video_gravacao_autorizada' : 'video_gravacao_recusada', ['sala' => $s->codigo, 'associado_id' => $s->associado_id], $u);
    }

    /** Pedaços da gravação chegam a cada 10 s (se o navegador cair, o que já chegou fica salvo). $inicio: começa outra gravação */
    public function receberPedaco(User $u, Sala $s, UploadedFile $pedaco, bool $inicio = false): void
    {
        if ($s->atendente_id !== $u->id || !$s->aceitaTrecho()) {
            throw new DomainException('Gravação não autorizada pelo associado.');
        }
        $this->guardarPedaco($s, $pedaco, $inicio, 'videoatendimentos', self::LIMITE_GRAVACAO_BYTES);
    }

    /** Cada pedaço vira um arquivo numerado (o S3 não acrescenta no fim de um arquivo). A trava evita dois com o mesmo número */
    public function guardarPedaco(Sala|\App\Models\Reuniao\Reuniao $s, UploadedFile $pedaco, bool $inicio, string $raiz, int $limite): void
    {
        DB::transaction(function () use ($s, $pedaco, $inicio, $raiz, $limite) {
            $atual = $s->newQuery()->lockForUpdate()->findOrFail($s->id);
            if (!$atual->aceitaTrecho()) {
                throw new DomainException('A gravação já foi encerrada.');
            }
            if ($atual->gravacao_bytes + $pedaco->getSize() > $limite) {
                throw new DomainException('A gravação chegou ao limite de tamanho.');
            }
            $pasta = $atual->gravacao_arquivo ?: $raiz . '/' . now()->format('Y/m') . '/' . $atual->codigo;
            $parte = $atual->gravacao_partes + 1;
            $gravacoes = $atual->gravacoesSalvas();
            if ($inicio || !$gravacoes) {
                $gravacoes[] = ['parte' => $parte, 'em' => now()->toDateTimeString()];
            }
            Storage::disk(self::DISCO)->putFileAs($pasta, $pedaco, self::nomeParte($parte));
            $atual->update(['gravacao_arquivo' => $pasta, 'gravacao_partes' => $parte, 'gravacoes' => $gravacoes,
                'gravacao' => in_array($atual->gravacao, ['aceita', 'gravando'], true) ? 'gravando' : 'gravada',
                'gravacao_bytes' => $atual->gravacao_bytes + $pedaco->getSize()]);
        });
        $s->refresh();
    }

    public static function nomeParte(int $n): string
    {
        return sprintf('%06d.webm', $n);
    }

    /** Manda a gravação nº $n para a saída, parte por parte, na ordem em que foi gravada */
    public function transmitirGravacao(Sala|\App\Models\Reuniao\Reuniao $s, int $n = 1): void
    {
        foreach ($s->partesDaGravacao($n) as $i) {
            // Falta um trecho no meio: o resto ainda pode ser visto
            $parte = rescue(fn () => Storage::disk(self::DISCO)->readStream($s->gravacao_arquivo . '/' . self::nomeParte($i)));
            if ($parte) {
                fpassthru($parte);
                fclose($parte);
            }
        }
    }

    public function pararGravacao(User $u, Sala $s): void
    {
        if ($s->atendente_id === $u->id && $s->gravacao !== 'pedida') {
            $s->update($s->camposAoParar());
        }
    }

    public function iceServers(): array
    {
        $lista = [];
        foreach (array_filter(explode(',', (string) config('services.video.stun'))) as $url) {
            $lista[] = ['urls' => trim($url)];
        }
        if (config('services.video.turn_url')) {
            $lista[] = ['urls' => array_map('trim', explode(',', config('services.video.turn_url'))),
                'username' => (string) config('services.video.turn_usuario'), 'credential' => (string) config('services.video.turn_senha')];
        }

        return $lista;
    }
}
