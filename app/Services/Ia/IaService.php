<?php

namespace App\Services\Ia;

use App\Models\IaConfiguracao;
use App\Models\IaUso;
use App\Models\Juridico\Caso;
use App\Models\ProtocoloProcesso;
use App\Models\User;
use App\Models\Whatsapp\Conversa;
use DomainException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Assistente de IA da equipe. Funciona com o Claude (API da Anthropic) ou com qualquer IA compatível
 * com a API da OpenAI. A chave fica só no .env (IA_ANTHROPIC_KEY ou IA_OPENAI_KEY + IA_OPENAI_URL).
 *
 * Regras:
 * - só perfis e funções ligados na configuração; limite mensal por pessoa;
 * - a pessoa só usa a IA sobre o que ela já pode ver (mesmas regras do Protocolo, WhatsApp e Jurídico);
 * - processos e casos sigilosos não vão para a IA;
 * - CPF, telefone e e-mail são trocados por marcadores antes de enviar (configurável);
 * - o texto não é guardado: só o registro de uso;
 * - a IA sugere; quem usa confere, ajusta e assina ou envia em seu nome.
 */
class IaService
{
    private const MAX_CONTEXTO = 30000; // caracteres enviados como contexto

    public function config(): IaConfiguracao
    {
        return IaConfiguracao::atual();
    }

    public function chaveConfigurada(?IaConfiguracao $c = null): bool
    {
        $c ??= $this->config();

        return $c->provedor === 'openai' ? filled(config('services.ia.openai_key')) : filled(config('services.ia.anthropic_key'));
    }

    /** A pessoa pode usar esta função? (para mostrar ou esconder os botões) */
    public function pode(?User $user, string $funcao): bool
    {
        if (!$user) {
            return false;
        }
        $c = $this->config();

        return $c->ativo && $this->chaveConfigurada($c)
            && in_array($funcao, $c->funcoes ?? [], true)
            && $user->hasAnyRole($c->perfis ?? []);
    }

    public function usosNoMes(User $user): int
    {
        return IaUso::where('user_id', $user->id)->where('sucesso', true)->where('created_at', '>=', now()->startOfMonth())->count();
    }

    /** Troca CPF, telefone e e-mail por marcadores */
    public function mascarar(string $texto): string
    {
        $texto = preg_replace('/\b\d{3}\.?\d{3}\.?\d{3}-?\d{2}\b/u', '[CPF]', $texto);
        $texto = preg_replace('/[\w.+-]+@[\w-]+\.[\w.]+/u', '[E-MAIL]', $texto);
        $texto = preg_replace('/(\+?55\s?)?\(?\b\d{2}\)?\s?9?\d{4}[-\s]?\d{4}\b/u', '[TELEFONE]', $texto);

        return $texto;
    }

    /**
     * @param  array{instrucao?: ?string, texto?: ?string, contexto_tipo?: ?string, contexto_id?: ?int}  $dados
     * @return array{texto: string, html: string}
     */
    public function gerar(User $user, string $funcao, array $dados): array
    {
        $c = $this->config();
        if (!isset(IaConfiguracao::FUNCOES[$funcao])) {
            throw new DomainException('Função de IA desconhecida.');
        }
        if (!$c->ativo || !$this->chaveConfigurada($c)) {
            throw new DomainException('O assistente de IA não está ligado. A Presidência liga em Administração → Inteligência artificial.');
        }
        if (!$this->pode($user, $funcao)) {
            throw new DomainException('Seu perfil não usa esta função da IA. Fale com a Presidência.');
        }
        if ($c->limite_mensal > 0 && $this->usosNoMes($user) >= $c->limite_mensal) {
            throw new DomainException("Você chegou ao limite de {$c->limite_mensal} usos da IA neste mês.");
        }

        $contexto = $this->contexto($user, $dados['contexto_tipo'] ?? null, isset($dados['contexto_id']) ? (int) $dados['contexto_id'] : null);
        [$sistema, $pedido] = $this->montar($c, $funcao, trim((string) ($dados['instrucao'] ?? '')), trim(strip_tags((string) ($dados['texto'] ?? ''))), $contexto);
        if ($c->mascarar_dados) {
            $pedido = $this->mascarar($pedido);
        }

        $uso = ['user_id' => $user->id, 'funcao' => $funcao, 'provedor' => $c->provedor, 'modelo' => $c->modelo,
            'contexto_tipo' => $dados['contexto_tipo'] ?? null, 'contexto_id' => $dados['contexto_id'] ?? null, 'created_at' => now()];
        try {
            [$texto, $entrada, $saida] = $c->provedor === 'openai'
                ? $this->chamarOpenAi($c->modelo, $sistema, $pedido)
                : $this->chamarAnthropic($c->modelo, $sistema, $pedido);
        } catch (Throwable $e) {
            IaUso::create($uso + ['sucesso' => false, 'erro' => Str::limit($e->getMessage(), 290)]);
            throw new DomainException('A IA não respondeu agora. Tente de novo em instantes.' . ($e instanceof DomainException ? ' (' . $e->getMessage() . ')' : ''));
        }
        IaUso::create($uso + ['tokens_entrada' => $entrada, 'tokens_saida' => $saida]);

        return ['texto' => $texto, 'html' => $this->paraHtml($texto)];
    }

    /** Dados do processo, conversa ou caso — só se a pessoa pode ver, e nunca sigiloso */
    private function contexto(User $user, ?string $tipo, ?int $id): string
    {
        if (!$tipo || !$id) {
            return '';
        }
        $linhas = [];
        if ($tipo === 'protocolo_processo') {
            $p = ProtocoloProcesso::with(['tipo', 'andamentos', 'documentos'])->findOrFail($id);
            if (!app(\App\Services\Protocolo\ProtocoloService::class)->podeVer($user, $p)) {
                throw new DomainException('Você não tem acesso a este processo.');
            }
            if ($p->nivel_acesso === 'sigiloso') {
                throw new DomainException('Processo sigiloso não é enviado à IA.');
            }
            $linhas[] = "PROCESSO {$p->numero} – {$p->tipo?->nome}";
            $linhas[] = "Assunto: {$p->assunto}";
            $linhas[] = 'Interessado: ' . ($p->nomeInteressado() ?? '—');
            $linhas[] = 'Situação: ' . $p->statusDescricao();
            $linhas[] = 'Andamentos:';
            foreach ($p->andamentos->sortBy('id')->take(-40) as $a) {
                $linhas[] = '- ' . $a->created_at?->format('d/m/Y') . ': ' . $a->descricao;
            }
            foreach ($p->documentos->whereNull('cancelado_em')->take(-10) as $d) {
                $texto = trim(strip_tags(str_replace(['</p>', '<br>'], "\n", (string) $d->conteudo)));
                if ($texto !== '') {
                    $linhas[] = "Documento: " . ($d->especieDescricao() ?? 'documento') . "\n" . Str::limit($texto, 3000);
                }
            }
        } elseif ($tipo === 'whatsapp_conversa') {
            $c = Conversa::with(['fila'])->findOrFail($id);
            if (!app(\App\Services\Whatsapp\AtendimentoService::class)->podeVer($user, $c)) {
                throw new DomainException('Você não atende nesta conversa.');
            }
            $linhas[] = 'CONVERSA NO WHATSAPP' . ($c->fila ? " – setor {$c->fila->nome}" : '');
            foreach ($c->mensagens()->whereIn('direcao', ['entrada', 'saida'])->latest('id')->limit(25)->get()->reverse() as $m) {
                $linhas[] = ($m->direcao === 'entrada' ? 'Associado: ' : 'ASPRA: ') . trim((string) $m->texto);
            }
        } elseif ($tipo === 'juridico_caso') {
            $caso = Caso::with(['tipo', 'andamentos'])->findOrFail($id);
            if (!app(\App\Services\Juridico\CasoService::class)->podeVer($user, $caso)) {
                throw new DomainException('Você não tem acesso a este caso.');
            }
            if ($caso->sigiloso) {
                throw new DomainException('Caso sigiloso não é enviado à IA.');
            }
            $linhas[] = "CASO {$caso->numero} – {$caso->titulo}";
            $linhas[] = 'Tipo: ' . ($caso->tipo?->nome ?? '—') . ' · Etapa: ' . $caso->etapaDescricao();
            if ($caso->numero_processo) {
                $linhas[] = "Processo judicial: {$caso->numero_processo} " . ($caso->orgao ? "({$caso->orgao})" : '');
            }
            if ($caso->resumo) {
                $linhas[] = "Resumo cadastrado: {$caso->resumo}";
            }
            $linhas[] = 'Andamentos:';
            foreach ($caso->andamentos->sortBy('id')->take(-40) as $a) {
                $linhas[] = '- ' . $a->created_at?->format('d/m/Y') . ': ' . $a->descricao;
            }
        } else {
            throw new DomainException('Contexto desconhecido.');
        }

        return Str::limit(implode("\n", $linhas), self::MAX_CONTEXTO);
    }

    private function montar(IaConfiguracao $c, string $funcao, string $instrucao, string $texto, string $contexto): array
    {
        $sistema = trim(($c->instrucoes ?? '') . "\n\nResponda só com o texto pedido, sem comentários antes ou depois, sem Markdown (nada de #, ** ou listas com *). Separe os parágrafos com uma linha em branco.");
        $partes = [];
        switch ($funcao) {
            case 'redigir':
                if ($instrucao === '') {
                    throw new DomainException('Diga o que o documento deve conter.');
                }
                $partes[] = "Redija o texto de um documento da ASPRA conforme o pedido abaixo.\nPedido: {$instrucao}";
                if ($texto !== '') {
                    $partes[] = "Texto já escrito (aproveite o que servir):\n{$texto}";
                }
                break;
            case 'revisar':
                if ($texto === '') {
                    throw new DomainException('Escreva algum texto para a IA revisar.');
                }
                $partes[] = 'Revise o texto abaixo: corrija português, pontuação, clareza e formalidade, sem mudar o sentido nem acrescentar fatos.'
                    . ($instrucao ? "\nObservação de quem pediu: {$instrucao}" : '') . "\n\nTexto:\n{$texto}";
                break;
            case 'resumir_processo':
            case 'resumir_caso':
                if ($contexto === '') {
                    throw new DomainException('Abra o processo ou caso para pedir o resumo.');
                }
                $partes[] = 'Faça um resumo objetivo, em até 3 parágrafos: do que se trata, o que já foi feito e o que está pendente.'
                    . ($instrucao ? "\nFoco pedido: {$instrucao}" : '');
                break;
            case 'sugerir_resposta':
                $partes[] = 'Sugira a próxima mensagem da ASPRA para o associado nesta conversa: curta, cordial e objetiva. '
                    . 'Não prometa nada que não esteja na conversa, não invente prazos nem valores, não assine nem se apresente com nome (o atendente envia com o nome dele).'
                    . ($instrucao ? "\nO atendente quer dizer: {$instrucao}" : '');
                break;
            default: // assistente
                if ($instrucao === '') {
                    throw new DomainException('Escreva a sua pergunta ou pedido.');
                }
                $partes[] = $instrucao;
                if ($texto !== '') {
                    $partes[] = "Texto de apoio:\n{$texto}";
                }
        }
        if ($contexto !== '') {
            $partes[] = "Informações do sistema:\n{$contexto}";
        }

        return [$sistema, implode("\n\n", $partes)];
    }

    private function chamarAnthropic(string $modelo, string $sistema, string $pedido): array
    {
        $r = Http::timeout(90)->withHeaders([
            'x-api-key' => (string) config('services.ia.anthropic_key'),
            'anthropic-version' => '2023-06-01',
        ])->post('https://api.anthropic.com/v1/messages', [
            'model' => $modelo, 'max_tokens' => 4000, 'system' => $sistema,
            'messages' => [['role' => 'user', 'content' => $pedido]],
        ]);
        if (!$r->successful()) {
            throw new DomainException('erro ' . $r->status() . ': ' . Str::limit((string) ($r->json('error.message') ?? ''), 150));
        }
        $texto = collect($r->json('content', []))->where('type', 'text')->pluck('text')->implode("\n");

        return [trim($texto), (int) $r->json('usage.input_tokens', 0), (int) $r->json('usage.output_tokens', 0)];
    }

    private function chamarOpenAi(string $modelo, string $sistema, string $pedido): array
    {
        $url = rtrim((string) config('services.ia.openai_url', 'https://api.openai.com/v1'), '/') . '/chat/completions';
        $r = Http::timeout(90)->withToken((string) config('services.ia.openai_key'))->post($url, [
            'model' => $modelo,
            'messages' => [['role' => 'system', 'content' => $sistema], ['role' => 'user', 'content' => $pedido]],
        ]);
        if (!$r->successful()) {
            throw new DomainException('erro ' . $r->status() . ': ' . Str::limit((string) ($r->json('error.message') ?? ''), 150));
        }

        return [trim((string) $r->json('choices.0.message.content', '')), (int) $r->json('usage.prompt_tokens', 0), (int) $r->json('usage.completion_tokens', 0)];
    }

    /** Parágrafos em <p> para o editor (texto escapado) */
    public function paraHtml(string $texto): string
    {
        $texto = preg_replace('/^\s*#+\s*/m', '', $texto);
        $texto = str_replace('**', '', $texto);

        return collect(preg_split("/\n\s*\n/", trim($texto)))->filter(fn ($p) => trim($p) !== '')
            ->map(fn ($p) => '<p>' . nl2br(e(trim($p)), false) . '</p>')->implode('');
    }
}
