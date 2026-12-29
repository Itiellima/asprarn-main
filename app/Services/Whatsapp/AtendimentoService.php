<?php

namespace App\Services\Whatsapp;

use App\Jobs\EnviarMensagemWhatsapp;
use App\Models\Associado;
use App\Models\User;
use App\Models\Whatsapp\Canal;
use App\Models\Whatsapp\Conversa;
use App\Models\Whatsapp\Fila;
use App\Models\Whatsapp\Mensagem;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Atendimento pelo WhatsApp (presidente, 24/12/2026).
 *
 * Caminho: o associado manda mensagem para um dos números da ASPRA → o robô se apresenta como sistema
 * e mostra o menu dos setores daquele número → a conversa entra na fila do setor → um atendente assume,
 * responde (o associado vê o nome dele e o setor em cada mensagem), pode transferir e encerra.
 * As mensagens chegam e saem pelo n8n (Evolution); o sistema guarda tudo.
 */
class AtendimentoService
{
    /** Veem todas as conversas: só as duas Presidências (níveis de acesso, 25/12/2026); os demais, as do setor deles */
    public const GESTORES = ['presidente', 'presidente_deliberativo'];

    public const NOME_ROBO = 'Atendimento automático ASPRA';

    /** Legenda maior que isto o WhatsApp corta: o texto vai antes, em mensagem separada */
    private const LEGENDA_MAX = 900;

    /** Por quanto tempo a identificação de um atendimento vale para o próximo do mesmo número */
    private const MESES_IDENTIFICACAO = 12;

    public function __construct(private ArquivoAtendimento $arquivos)
    {
    }

    // ================================================================= entrada (n8n → sistema)

    /**
     * Mensagem recebida. $dados: instancia, numero, nome?, texto?, midia_url?, midia_tipo?, id? (do WhatsApp),
     * arquivo? (base64, nome, motivo se não veio).
     *
     * @return Conversa|null null se repetida ou de número desconhecido
     */
    public function receber(array $dados): ?Conversa
    {
        $canal = Canal::where('instancia', (string) ($dados['instancia'] ?? ''))->where('ativo', true)->first();
        $telefone = $this->telefone((string) ($dados['numero'] ?? ''));
        if (!$canal || !$telefone) {
            return null;
        }
        if (!empty($dados['id']) && Mensagem::where('externo_id', $dados['id'])->exists()) {
            return null; // o n8n mandou de novo a mesma mensagem
        }

        // Mídia sem link: ou veio o arquivo, ou fica o aviso (o fluxo antigo do n8n já manda o aviso no texto)
        $arquivo = !empty($dados['midia_tipo']) && empty($dados['midia_url']) && !str_starts_with((string) ($dados['texto'] ?? ''), '[Enviou ')
            ? $this->arquivos->receber($dados['arquivo'] ?? null, $dados['midia_tipo']) : [];

        try {
            return $this->registrarEntrada($canal, $telefone, $dados, $arquivo);
        } catch (\Throwable $e) {
            if (!empty($arquivo['arquivo_caminho'])) {
                rescue(fn () => $this->arquivos->apagar($arquivo['arquivo_caminho'])); // a mensagem não entrou: não deixa arquivo solto
            }

            throw $e;
        }
    }

    private function registrarEntrada(Canal $canal, string $telefone, array $dados, array $arquivo): Conversa
    {
        return DB::transaction(function () use ($canal, $telefone, $dados, $arquivo) {
            $conversa = Conversa::where('canal_id', $canal->id)->where('telefone', $telefone)->where('status', '!=', 'encerrada')
                ->lockForUpdate()->latest('id')->first();
            $nova = !$conversa;
            $conversa ??= $this->abrir($canal, $telefone, $dados['nome'] ?? null);

            $conversa->mensagens()->create([
                'direcao' => 'entrada',
                'texto' => isset($dados['texto']) ? mb_substr((string) $dados['texto'], 0, 10000) : null,
                'midia_url' => $dados['midia_url'] ?? null,
                'midia_tipo' => $dados['midia_tipo'] ?? null,
                'externo_id' => $dados['id'] ?? null,
                'autor_nome' => $conversa->nome_contato,
            ] + $arquivo);
            $conversa->update(['ultima_mensagem_em' => now()]);

            if ($conversa->status === 'robo' || ($conversa->etapa && $conversa->status === 'fila')) {
                $this->robo($conversa, $nova, trim((string) ($dados['texto'] ?? '')));
            }

            return $conversa;
        });
    }

    /**
     * Chat do site: abre (sem conversa) ou continua a conversa do visitante e passa pelo mesmo robô/fila do WhatsApp.
     * $dados: texto, nome, email, telefone, user (logado, opcional).
     */
    public function receberDoSite(Canal $canal, ?Conversa $conversa, array $dados): Conversa
    {
        return DB::transaction(function () use ($canal, $conversa, $dados) {
            $nova = !$conversa;
            if ($nova) {
                $ano = (int) now()->year;
                $seq = (int) Conversa::where('ano', $ano)->lockForUpdate()->max('sequencial') + 1;
                $user = $dados['user'] ?? null;
                $telefone = $this->telefone((string) ($dados['telefone'] ?? ''));
                // Logado: o sistema já sabe quem é. Visitante: o CPF informado identifica o associado, se for um
                $cpf = $user ? null : (preg_replace('/\D/', '', (string) ($dados['cpf'] ?? '')) ?: null);
                $associadoId = $user?->associado_id
                    ?: ($cpf ? Associado::withoutGlobalScopes()->where('cpf', $cpf)->value('id') : null)
                    ?: ($telefone ? $this->associadoPeloTelefone($telefone)?->id : null);
                $conversa = Conversa::create([
                    'ano' => $ano, 'sequencial' => $seq, 'numero' => sprintf('ATD-%06d/%d', $seq, $ano), 'canal_id' => $canal->id,
                    'origem' => 'site', 'token' => \Illuminate\Support\Str::random(48), 'telefone' => $telefone ?: 'site',
                    'nome_contato' => mb_substr((string) ($dados['nome'] ?? ($user?->name ?? 'Visitante')), 0, 120),
                    'email_contato' => $dados['email'] ?? $user?->email, 'user_id' => $user?->id, 'cpf_contato' => $cpf,
                    'associado_id' => $associadoId,
                    'chamar_de' => ($chamar = trim((string) ($dados['chamar_de'] ?? ''))) !== '' ? mb_substr(mb_convert_case($chamar, MB_CASE_TITLE), 0, 60)
                        : ($associadoId ? Associado::withoutGlobalScopes()->whereKey($associadoId)->value('chamar_de') : null),
                    'status' => 'robo', 'ultima_mensagem_em' => now(),
                ]);
            }
            $texto = trim((string) ($dados['texto'] ?? ''));
            if ($texto !== '') {
                $conversa->mensagens()->create(['direcao' => 'entrada', 'texto' => mb_substr($texto, 0, 2000), 'autor_nome' => $conversa->nome_contato]);
            }
            $conversa->update(['ultima_mensagem_em' => now()]);
            if ($conversa->status === 'robo') {
                $this->robo($conversa, $nova, $texto);
            }

            return $conversa;
        });
    }

    /** O robô: apresenta-se como sistema, mostra o menu e põe na fila do setor escolhido */
    private function robo(Conversa $conversa, bool $nova, string $texto): void
    {
        $canal = $conversa->canal;
        $filas = $canal->filas()->where('ativa', true)->get();
        $abertura = $nova ? $this->saudacao($conversa) : null;

        // Número com um setor só (ex.: Plantão Jurídico, urgência): entra na fila na hora e a identificação vem enquanto espera
        if ($filas->count() === 1) {
            if ($nova) {
                $this->falarComoRobo($conversa, $abertura . "\nVocê está falando com o setor *{$filas->first()->nome}*.");
                $this->porNaFila($conversa, $filas->first());
                if ($conversa->etapa) {
                    $this->falarComoRobo($conversa, 'Enquanto a equipe não responde: ' . lcfirst(self::PERGUNTAS[$conversa->etapa]));
                }
            } elseif ($conversa->etapa && $this->identificar($conversa, false, $texto)) {
                $this->falarComoRobo($conversa, "Obrigado, {$conversa->chamar_de}! Seus dados já estão com a equipe.");
            } elseif ($conversa->status === 'robo') {
                $this->porNaFila($conversa, $filas->first());
            }

            return;
        }

        // Antes do menu: nome completo e CPF de quem não foi reconhecido, e como prefere ser chamado(a)
        if ($conversa->etapa) {
            if (!$this->identificar($conversa, $nova, $texto)) {
                return;
            }
            $nova = true; // identificação concluída: agora mostra o menu (sem repetir a saudação)
            $texto = '';
            $abertura = 'Obrigado, ' . $conversa->chamar_de . '!';
        }

        $escolhida = ctype_digit($texto) ? $filas->first(fn ($f) => (int) $f->pivot->opcao === (int) $texto) : null;

        if ($nova || !$escolhida) {
            $this->falarComoRobo($conversa, ($nova ? $abertura : 'Não entendi a opção. ') . "\n" . $this->menu($filas));

            return;
        }

        $this->porNaFila($conversa, $escolhida);
    }

    private function porNaFila(Conversa $conversa, Fila $fila): void
    {
        $conversa->update(['fila_id' => $fila->id, 'status' => 'fila', 'na_fila_desde' => now()]);
        $texto = "Pronto! Seu atendimento nº *{$conversa->numero}* está na fila do setor *{$fila->nome}*. " . $this->textoDaFila($conversa)
            . ' Em breve uma pessoa da equipe vai falar com você por aqui.';
        if (!$conversa->canal->noHorario()) {
            $texto .= "\n\n" . ($conversa->canal->fora_do_horario ?: $this->foraDoHorarioPadrao($conversa->canal));
        }
        $this->falarComoRobo($conversa, $texto);
    }

    /** Quantas pessoas estão na frente nesta fila (sala de espera) */
    public function posicaoNaFila(Conversa $c): int
    {
        if ($c->status !== 'fila' || !$c->fila_id) {
            return 0;
        }

        return Conversa::where('fila_id', $c->fila_id)->where('status', 'fila')->whereKeyNot($c->id)
            ->where(fn ($q) => $q->where('na_fila_desde', '<', $c->na_fila_desde ?? now())
                ->orWhere(fn ($w) => $w->where('na_fila_desde', $c->na_fila_desde)->where('id', '<', $c->id)))
            ->count();
    }

    public function textoDaFila(Conversa $c): string
    {
        $n = $this->posicaoNaFila($c);

        return $n === 0 ? 'Você é o(a) próximo(a) a ser atendido(a).' : ($n === 1 ? 'Há 1 pessoa na sua frente.' : "Há {$n} pessoas na sua frente.");
    }

    /**
     * Identificação pelo robô (uma pergunta por vez). Devolve true quando terminou.
     * nome → cpf → chamar. O CPF pode ser pulado com 0 (ex.: urgência), e depois de 3 tentativas erradas segue sem ele.
     */
    private function identificar(Conversa $c, bool $nova, string $texto): bool
    {
        $perguntas = self::PERGUNTAS;
        if ($nova) {
            $this->falarComoRobo($c, $this->saudacao($c) . "\n" . $perguntas[$c->etapa]);

            return false;
        }

        switch ($c->etapa) {
            case 'nome':
                $nome = trim(preg_replace('/\s+/', ' ', $texto));
                if (mb_strlen($nome) < 5 || !str_contains($nome, ' ') || preg_match('/\d/', $nome)) {
                    $this->falarComoRobo($c, 'Por favor, escreva o seu *nome completo* (nome e sobrenome).');

                    return false;
                }
                $c->update(['nome_contato' => mb_substr(self::nomeProprio($nome), 0, 120), 'etapa' => 'cpf']);
                $this->falarComoRobo($c, $perguntas['cpf']);

                return false;

            case 'cpf':
                $cpf = preg_replace('/\D/', '', $texto);
                if ($cpf === '0') {
                    $c->update(['etapa' => 'chamar']);
                    $this->falarComoRobo($c, 'Tudo bem. ' . $perguntas['chamar']);

                    return false;
                }
                // CPF que está no cadastro vale mesmo se a ficha antiga tiver dígito errado
                $associado = strlen($cpf) === 11 ? Associado::withoutGlobalScopes()->where('cpf', $cpf)->first() : null;
                if (!$associado && !\App\Helpers\CpfHelper::validar($cpf)) {
                    $c->increment('tentativas_cpf');
                    if ($c->tentativas_cpf >= 3) {
                        $c->update(['etapa' => 'chamar']);
                        $this->falarComoRobo($c, 'Não consegui conferir o CPF, mas a equipe confirma com você. ' . $perguntas['chamar']);
                    } else {
                        $this->falarComoRobo($c, 'Esse CPF não confere. Digite de novo, só os números (ou responda *0* para pular).');
                    }

                    return false;
                }
                $c->update(['cpf_contato' => $cpf, 'associado_id' => $associado?->id ?? $c->associado_id,
                    'etapa' => $associado?->chamar_de ? null : 'chamar', 'chamar_de' => $associado?->chamar_de]);
                if ($associado?->chamar_de) {
                    return true;
                }
                $this->falarComoRobo($c, ($associado ? 'Encontrei o seu cadastro de associado(a). ' : 'Não encontrei esse CPF entre os associados, mas tudo bem: a equipe vai atender você. ') . $perguntas['chamar']);

                return false;

            default: // chamar
                $chamar = trim(mb_substr(preg_replace("/[^\\p{L}\\p{M} .'-]/u", '', $texto), 0, 60));
                if (mb_strlen($chamar) < 2) {
                    $this->falarComoRobo($c, $perguntas['chamar']);

                    return false;
                }
                $chamar = mb_convert_case($chamar, MB_CASE_TITLE);
                $c->update(['chamar_de' => $chamar, 'etapa' => null]);
                $c->unsetRelation('associado');
                if ($c->associado && !$c->associado->chamar_de) {
                    $c->associado->forceFill(['chamar_de' => $chamar])->saveQuietly();
                }

                return true;
        }
    }

    /** "josé ribamar da costa" → "José Ribamar da Costa" */
    public static function nomeProprio(string $nome): string
    {
        $nome = mb_convert_case(mb_strtolower(trim($nome)), MB_CASE_TITLE);

        return preg_replace_callback('/ (Da|De|Do|Das|Dos|E)(?= )/u', fn ($m) => ' ' . mb_strtolower($m[1]), $nome);
    }

    private const PERGUNTAS = [
        'nome' => 'Para a equipe saber com quem está falando, qual é o seu *nome completo*?',
        'cpf' => 'Agora informe o seu *CPF* (só os números). Se preferir não informar agora, responda *0*.',
        'chamar' => 'Como você prefere ser chamado(a)?',
    ];

    /** Etapa inicial da identificação: só pergunta o que o sistema ainda não sabe */
    private function etapaInicial(?Associado $a): ?string
    {
        if (!$a) {
            return 'nome';
        }

        return $a->chamar_de ? null : 'chamar';
    }

    public function saudacao(Conversa $conversa): string
    {
        if ($conversa->canal->boas_vindas) {
            return $conversa->canal->boas_vindas;
        }
        $nome = $conversa->chamar_de ?: ($conversa->associado ? mb_convert_case(explode(' ', trim($conversa->associado->nome))[0], MB_CASE_TITLE) : null);

        return 'Olá' . ($nome ? ", {$nome}" : '') . '! Aqui é o *atendimento automático* da ASPRA PM/RN: você está falando com um sistema, não com uma pessoa.';
    }

    public function menu(Collection $filas): string
    {
        return "Para começar, responda com o *número* do assunto:\n"
            . $filas->map(fn ($f) => "*{$f->pivot->opcao}* – {$f->nome}" . ($f->descricao ? " ({$f->descricao})" : ''))->join("\n")
            . "\n\nDepois disso, uma pessoa do setor continua o atendimento.";
    }

    private function foraDoHorarioPadrao(Canal $canal): string
    {
        $dias = ['1,2,3,4,5' => 'de segunda a sexta', '1,2,3,4,5,6' => 'de segunda a sábado', '1,2,3,4,5,6,7' => 'todos os dias'][$canal->dias] ?? 'nos dias de expediente';
        $horas = $canal->hora_inicio && $canal->hora_fim ? ', das ' . substr($canal->hora_inicio, 0, 5) . ' às ' . substr($canal->hora_fim, 0, 5) : '';

        return "No momento estamos fora do horário de atendimento ({$dias}{$horas}). Sua mensagem fica registrada e respondemos no próximo horário.";
    }

    // ================================================================= equipe

    public function ehGestor(User $u): bool
    {
        return $u->hasAnyRole(self::GESTORES);
    }

    /** Ids dos setores em que o usuário atende (gestor: todos) */
    public function filasDo(User $u): Collection
    {
        return $this->ehGestor($u) ? Fila::pluck('id') : Fila::whereHas('atendentes', fn ($q) => $q->whereKey($u->id))->pluck('id');
    }

    public function podeVer(User $u, Conversa $c): bool
    {
        return $this->ehGestor($u) || (int) $c->atendente_id === (int) $u->id || ($c->fila_id && $this->filasDo($u)->contains($c->fila_id));
    }

    public function assumir(User $u, Conversa $c): void
    {
        $this->exigirAberta($c);
        if (!$this->podeVer($u, $c)) {
            throw new DomainException('Você não atende neste setor.');
        }
        if ($c->atendente_id && (int) $c->atendente_id !== (int) $u->id && $c->status === 'atendimento') {
            throw new DomainException('Este atendimento já está com ' . $c->atendente?->name . '.');
        }

        // etapa: com uma pessoa atendendo, o robô não retoma as perguntas de identificação (nem se voltar para a fila)
        $c->update(['atendente_id' => $u->id, 'status' => 'atendimento', 'assumida_em' => now(), 'etapa' => null]);
        $this->falar($c, "Olá! Meu nome é *{$u->name}*, do setor *" . ($c->fila?->nome ?? 'Atendimento') . '*, e vou continuar o seu atendimento.', $u);
    }

    /** Resposta do atendente: o associado vê o nome e o setor em cada mensagem */
    public function responder(User $u, Conversa $c, ?string $texto, ?UploadedFile $arquivo = null, bool $gravado = false): Mensagem
    {
        $this->exigirAberta($c);
        $texto = trim((string) $texto);
        if ($texto === '' && !$arquivo) {
            throw new DomainException('Escreva a mensagem ou escolha um arquivo.');
        }
        if ($arquivo) {
            if ($c->origem === 'site') {
                throw new DomainException('O chat do site só aceita texto. Peça um e-mail ou WhatsApp para enviar o arquivo.');
            }
            $bytes = (string) $arquivo->get();
            $info = $this->arquivos->identificar($bytes, $arquivo->getClientOriginalName(), $gravado);
            if (!$info) {
                throw new DomainException('Tipo de arquivo não aceito. Envie foto (JPG, PNG), PDF, Word, Excel, LibreOffice, texto ou áudio.');
            }
        }
        if ((int) $c->atendente_id !== (int) $u->id) {
            if (!$this->podeVer($u, $c)) {
                throw new DomainException('Você não atende neste setor.');
            }
            $this->assumir($u, $c->fresh());
        }

        $c = $c->fresh();
        if (!$arquivo) {
            return $this->falar($c, $texto, $u);
        }
        if ($texto !== '' && ($info['tipo'] === 'audio' || mb_strlen($texto) > self::LEGENDA_MAX)) {
            $this->falar($c, $texto, $u); // áudio não tem legenda
            $texto = '';
        }

        return $this->falar($c, $texto, $u, $this->arquivos->guardar($bytes, $info, $arquivo->getClientOriginalName()));
    }

    /** Marca (ou desmarca) o arquivo para ficar fora da limpeza por prazo */
    public function guardarArquivo(User $u, Conversa $c, Mensagem $m): bool
    {
        if (!$this->podeVer($u, $c)) {
            throw new DomainException('Você não atende neste setor.');
        }
        if (!$m->arquivo_caminho) {
            throw new DomainException('Este arquivo já foi removido.');
        }
        $guardar = !$m->arquivo_guardado_em;
        $m->update(['arquivo_guardado_em' => $guardar ? now() : null, 'arquivo_guardado_por' => $guardar ? $u->id : null]);
        $this->registro($c, "{$u->name} " . ($guardar ? 'guardou' : 'deixou de guardar') . " o arquivo {$m->arquivo_nome}.", $u);

        return $guardar;
    }

    public function nota(User $u, Conversa $c, string $texto): Mensagem
    {
        if (!$this->podeVer($u, $c)) {
            throw new DomainException('Você não atende neste setor.');
        }

        return $c->mensagens()->create(['direcao' => 'nota', 'texto' => $texto, 'user_id' => $u->id, 'autor_nome' => $u->name]);
    }

    public function transferirParaSetor(User $u, Conversa $c, Fila $fila, ?string $motivo = null): void
    {
        $this->exigirAberta($c);
        $this->exigirPodeMexer($u, $c);
        $de = $c->fila?->nome;
        $c->update(['fila_id' => $fila->id, 'atendente_id' => null, 'status' => 'fila', 'na_fila_desde' => now(), 'etapa' => null]);
        $this->registro($c, "{$u->name} transferiu de " . ($de ?? '—') . " para {$fila->nome}" . ($motivo ? ": {$motivo}" : '.'), $u);
        $this->falarComoRobo($c, "Seu atendimento foi transferido para o setor *{$fila->nome}*. " . $this->textoDaFila($c->fresh()) . ' Em breve uma pessoa de lá vai falar com você.');
    }

    public function transferirParaAtendente(User $u, Conversa $c, User $para, ?string $motivo = null): void
    {
        $this->exigirAberta($c);
        $this->exigirPodeMexer($u, $c);
        if (!$this->ehGestor($para) && !($c->fila_id && $this->filasDo($para)->contains($c->fila_id))) {
            throw new DomainException("{$para->name} não atende neste setor. Transfira para o setor dele.");
        }
        $c->update(['atendente_id' => $para->id, 'status' => 'atendimento', 'assumida_em' => now(), 'etapa' => null]);
        $this->registro($c, "{$u->name} transferiu para {$para->name}" . ($motivo ? ": {$motivo}" : '.'), $u);
        $this->falar($c, "Olá! Meu nome é *{$para->name}* e vou continuar o seu atendimento.", $para);
    }

    public function encerrar(User $u, Conversa $c): void
    {
        $this->exigirAberta($c);
        $this->exigirPodeMexer($u, $c);
        $this->falarComoRobo($c, "Seu atendimento nº *{$c->numero}* foi encerrado. Obrigado por falar com a ASPRA PM/RN! Se precisar, é só mandar uma nova mensagem.");
        $c->update(['status' => 'encerrada', 'encerrada_em' => now(), 'encerrada_por' => $u->id]);
        $this->registro($c, "{$u->name} encerrou o atendimento.", $u);
    }

    public function vincularAssociado(User $u, Conversa $c, Associado $a): void
    {
        $this->exigirPodeMexer($u, $c);
        $c->update(['associado_id' => $a->id, 'etapa' => null, 'chamar_de' => $a->chamar_de ?: $c->chamar_de]);
        $this->registro($c, "{$u->name} identificou o contato como {$a->nome}.", $u);
    }

    public function marcarLida(Conversa $c): void
    {
        $c->forceFill(['ultima_leitura_em' => now()])->save();
    }

    // ================================================================= saída (sistema → n8n)

    /** Mensagem de uma pessoa da equipe: vai com o nome e o setor no começo */
    public function falar(Conversa $c, string $texto, User $u, array $arquivo = []): Mensagem
    {
        $assinatura = "*{$u->name}" . ($c->fila ? " – {$c->fila->nome}" : '') . '*';

        return $this->enviar($c, $texto, trim("{$assinatura}\n{$texto}"), $u->name, $u, $arquivo);
    }

    public function falarComoRobo(Conversa $c, string $texto): Mensagem
    {
        return $this->enviar($c, $texto, '*' . self::NOME_ROBO . "*\n{$texto}", self::NOME_ROBO);
    }

    private function enviar(Conversa $c, string $texto, string $paraEnviar, string $autor, ?User $u = null, array $arquivo = []): Mensagem
    {
        $m = $c->mensagens()->create([
            'direcao' => 'saida', 'texto' => $texto !== '' ? $texto : null, 'user_id' => $u?->id, 'autor_nome' => $autor, 'envio' => 'pendente',
        ] + $arquivo);
        $c->update(['ultima_mensagem_em' => now()]);
        if ($c->origem === 'site') {
            // Chat do site: a mensagem fica aqui e o navegador do visitante busca; não passa pelo n8n
            $m->forceFill(['envio' => 'enviada', 'enviada_em' => now()])->save();
        } else {
            EnviarMensagemWhatsapp::dispatch($m->id, $paraEnviar);
        }

        return $m;
    }

    public function registro(Conversa $c, string $texto, ?User $u): void
    {
        $c->mensagens()->create(['direcao' => 'sistema', 'texto' => $texto, 'user_id' => $u?->id]);
    }

    // ================================================================= apoio

    private function abrir(Canal $canal, string $telefone, ?string $nome): Conversa
    {
        $ano = (int) now()->year;
        $seq = (int) Conversa::where('ano', $ano)->lockForUpdate()->max('sequencial') + 1;

        $associado = $this->associadoPeloTelefone($telefone);
        $anterior = $associado ? null : $this->identificacaoAnterior($telefone);
        $associado ??= $anterior?->associado;
        $chamarDe = $associado?->chamar_de ?: $anterior?->chamar_de;

        $c = Conversa::create([
            'ano' => $ano, 'sequencial' => $seq, 'numero' => sprintf('ATD-%06d/%d', $seq, $ano),
            'canal_id' => $canal->id, 'telefone' => $telefone, 'nome_contato' => $anterior?->nome_contato ?: ($nome ? mb_substr($nome, 0, 120) : null),
            'associado_id' => $associado?->id, 'cpf_contato' => $anterior?->cpf_contato, 'chamar_de' => $chamarDe,
            'etapa' => $chamarDe ? null : $this->etapaInicial($associado),
            'status' => 'robo', 'ultima_mensagem_em' => now(),
        ]);
        if ($anterior) {
            $this->registro($c, "Identificação aproveitada do atendimento {$anterior->numero}. Confirme com a pessoa antes de tratar de dados pessoais.", null);
        }

        return $c;
    }

    /**
     * Último atendimento deste número em que a pessoa se identificou (ou a equipe a identificou).
     * Só dos últimos meses: o número pode ter mudado de dono.
     */
    private function identificacaoAnterior(string $telefone): ?Conversa
    {
        return Conversa::with('associado')->where('telefone', $telefone)->where('origem', 'whatsapp')
            ->where('ultima_mensagem_em', '>=', now()->subMonths(self::MESES_IDENTIFICACAO))
            ->where(fn ($q) => $q->whereNotNull('associado_id')->orWhereNotNull('chamar_de'))
            ->latest('id')->first();
    }

    /** Acha o associado pelo celular (compara os 8 últimos dígitos: cadastros têm o número de vários jeitos) */
    public function associadoPeloTelefone(string $telefone): ?Associado
    {
        $fim = substr($telefone, -8);
        if (strlen($fim) < 8) {
            return null;
        }
        $candidatos = Associado::withoutGlobalScope('regional')
            ->whereHas('contato', fn ($q) => $q->where('tel_celular', 'like', '%' . substr($fim, -4) . '%'))
            ->with('contato')->limit(50)->get()
            ->filter(fn ($a) => str_ends_with(preg_replace('/\D/', '', (string) $a->contato?->tel_celular), $fim));

        return $candidatos->count() === 1 ? $candidatos->first() : null; // dois com o mesmo número: o atendente identifica
    }

    /** Só dígitos, com 55 na frente */
    public function telefone(string $numero): ?string
    {
        $d = preg_replace('/\D/', '', explode('@', $numero)[0]);
        if (strlen($d) < 10) {
            return null;
        }

        return str_starts_with($d, '55') && strlen($d) >= 12 ? $d : '55' . $d;
    }

    private function exigirAberta(Conversa $c): void
    {
        if (!$c->aberta()) {
            throw new DomainException('Este atendimento já foi encerrado.');
        }
    }

    private function exigirPodeMexer(User $u, Conversa $c): void
    {
        if (!$this->ehGestor($u) && (int) $c->atendente_id !== (int) $u->id && !($c->status === 'fila' && $this->podeVer($u, $c))) {
            throw new DomainException('Só quem está atendendo (ou um gestor) pode fazer isso.');
        }
    }
}
