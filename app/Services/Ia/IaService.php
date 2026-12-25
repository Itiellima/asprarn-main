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

    /** Nomes de associados que aparecem no contexto (no nível 1 viram marcador) */
    private array $nomesEsconder = [];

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

    /** Confere se a pessoa pode liberar e se deu o motivo; devolve true quando a liberação vale para este pedido */
    public function liberacao(User $user, IaConfiguracao $c, bool $quer, ?string $motivo): bool
    {
        if (!$quer) {
            return false;
        }
        if (!$c->podeLiberar($user)) {
            throw new DomainException('Seu perfil não pode liberar dados pessoais para a IA. Quem libera está em Administração → Inteligência artificial.');
        }
        if (mb_strlen(trim((string) $motivo)) < 10) {
            throw new DomainException('Para liberar os dados pessoais para a IA, escreva o motivo (fica na auditoria).');
        }

        return true;
    }

    /** Auditoria da liberação: quem, quando, para quê, sobre qual processo/caso/associado e o motivo */
    public function registrarLiberacao(User $user, string $funcao, ?string $tipo, $id, ?\App\Models\Associado $associado, string $motivo, string $canal = 'assistente'): void
    {
        $alvo = match ($tipo) {
            'protocolo_processo' => 'processo ' . (ProtocoloProcesso::find($id)?->numero ?? $id),
            'juridico_caso' => 'caso ' . (Caso::find($id)?->numero ?? $id),
            'whatsapp_conversa' => 'conversa ' . (Conversa::find($id)?->numero ?? $id),
            default => null,
        };
        app(\App\Services\AuditoriaService::class)->registrar('ia_dados_liberados', [
            'recurso_tipo' => $associado ? 'Associado' : ($tipo ?? 'IA'), 'recurso_id' => $associado?->id ?? $id,
            'recurso_descricao' => Str::limit("Dados pessoais liberados para a IA ({$canal}, função {$funcao})"
                . ($associado ? " – associado {$associado->nome}" : '') . ($alvo ? " – {$alvo}" : '') . ". Motivo: " . trim($motivo), 480),
        ], $user);
    }

    /** Níveis de segurança: no nível 1 nomes de associados viram marcador e CPF/telefone/e-mail sempre saem */
    private function protegerDados(IaConfiguracao $c, string $texto): string
    {
        if ($c->nivel() === 1) {
            foreach (array_unique(array_filter($this->nomesEsconder, fn ($n) => mb_strlen(trim((string) $n)) >= 5)) as $nome) {
                $texto = str_ireplace($nome, '[ASSOCIADO]', $texto);
            }
        }

        return ($c->mascarar_dados || $c->nivel() === 1) ? $this->mascarar($texto) : $texto;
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

        $liberado = $this->liberacao($user, $c, (bool) ($dados['liberar_dados'] ?? false), $dados['motivo_liberacao'] ?? null);
        $this->nomesEsconder = [];
        $contexto = $this->contexto($user, $dados['contexto_tipo'] ?? null, isset($dados['contexto_id']) ? (int) $dados['contexto_id'] : null);
        [$sistema, $pedido] = $this->montar($c, $funcao, trim((string) ($dados['instrucao'] ?? '')), trim(strip_tags((string) ($dados['texto'] ?? ''))), $contexto);
        if ($liberado) {
            $this->registrarLiberacao($user, $funcao, $dados['contexto_tipo'] ?? null, $dados['contexto_id'] ?? null, null, (string) $dados['motivo_liberacao']);
        } else {
            $pedido = $this->protegerDados($c, $pedido);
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
            $this->nomesEsconder[] = $p->nomeInteressado();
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
            $this->nomesEsconder[] = $c->nome_contato ?? null;
            if (!app(\App\Services\Whatsapp\AtendimentoService::class)->podeVer($user, $c)) {
                throw new DomainException('Você não atende nesta conversa.');
            }
            $linhas[] = 'CONVERSA NO WHATSAPP' . ($c->fila ? " – setor {$c->fila->nome}" : '');
            foreach ($c->mensagens()->whereIn('direcao', ['entrada', 'saida'])->latest('id')->limit(25)->get()->reverse() as $m) {
                $linhas[] = ($m->direcao === 'entrada' ? 'Associado: ' : 'ASPRA: ') . trim((string) $m->texto);
            }
        } elseif ($tipo === 'juridico_caso') {
            $caso = Caso::with(['tipo', 'andamentos', 'associados'])->findOrFail($id);
            if (!app(\App\Services\Juridico\CasoService::class)->podeVer($user, $caso)) {
                throw new DomainException('Você não tem acesso a este caso.');
            }
            if ($caso->sigiloso) {
                throw new DomainException('Caso sigiloso não é enviado à IA.');
            }
            $this->nomesEsconder = array_merge($this->nomesEsconder, $caso->associados->pluck('nome')->all());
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

    private function chamarAnthropic(string $modelo, string $sistema, string $pedido, int $maxTokens = 4000): array
    {
        $r = Http::timeout(180)->withHeaders([
            'x-api-key' => (string) config('services.ia.anthropic_key'),
            'anthropic-version' => '2023-06-01',
        ])->post('https://api.anthropic.com/v1/messages', [
            'model' => $modelo, 'max_tokens' => $maxTokens, 'system' => $sistema,
            'messages' => [['role' => 'user', 'content' => $pedido]],
        ]);
        if (!$r->successful()) {
            throw new DomainException('erro ' . $r->status() . ': ' . Str::limit((string) ($r->json('error.message') ?? ''), 150));
        }
        $texto = collect($r->json('content', []))->where('type', 'text')->pluck('text')->implode("\n");

        return [trim($texto), (int) $r->json('usage.input_tokens', 0), (int) $r->json('usage.output_tokens', 0)];
    }

    private function chamarOpenAi(string $modelo, string $sistema, string $pedido, int $maxTokens = 4000): array
    {
        $url = rtrim((string) config('services.ia.openai_url', 'https://api.openai.com/v1'), '/') . '/chat/completions';
        $r = Http::timeout(180)->withToken((string) config('services.ia.openai_key'))->post($url, [
            'model' => $modelo, 'max_tokens' => $maxTokens,
            'messages' => [['role' => 'system', 'content' => $sistema], ['role' => 'user', 'content' => $pedido]],
        ]);
        if (!$r->successful()) {
            throw new DomainException('erro ' . $r->status() . ': ' . Str::limit((string) ($r->json('error.message') ?? ''), 150));
        }

        return [trim((string) $r->json('choices.0.message.content', '')), (int) $r->json('usage.prompt_tokens', 0), (int) $r->json('usage.completion_tokens', 0)];
    }

    /**
     * Redige uma peça jurídica do caso. Os dados pessoais do associado NUNCA vão para a IA: ela escreve
     * com os campos ${associado.nome}, ${associado.cpf}... e o sistema troca pelos dados do cadastro aqui.
     * No nível 2 vão também nome, graduação, matrícula, OPM e situação militar (para a IA usar no texto).
     *
     * @return array{texto: string, html: string, faltando: string[]}
     */
    public function redigirPeca(User $user, Caso $caso, ?\App\Models\Associado $associado, ?User $advogado, ?\App\Models\Juridico\Modelo $modelo, string $instrucao, string $fatos, ?string $motivoLiberacao = null): array
    {
        $c = $this->config();
        $liberado = $this->liberacao($user, $c, $motivoLiberacao !== null, $motivoLiberacao);
        if (!$c->ativo || !$this->chaveConfigurada($c)) {
            throw new DomainException('O assistente de IA não está ligado. A Presidência liga em Administração → Inteligência artificial.');
        }
        if (!$this->pode($user, 'redigir_peca')) {
            throw new DomainException('Seu perfil não usa a redação de peças com IA. Fale com a Presidência.');
        }
        if ($c->limite_mensal > 0 && $this->usosNoMes($user) >= $c->limite_mensal) {
            throw new DomainException("Você chegou ao limite de {$c->limite_mensal} usos da IA neste mês.");
        }
        if (trim($instrucao) === '' && !$modelo) {
            throw new DomainException('Diga qual peça a IA deve redigir (ou escolha um modelo).');
        }

        $gerador = app(\App\Services\Juridico\GeradorPeca::class);
        $this->nomesEsconder = [];
        $contexto = $this->contexto($user, 'juridico_caso', $caso->id); // já confere acesso e sigilo
        $campos = collect(\App\Services\Juridico\GeradorPeca::CAMPOS)->map(fn ($d, $k) => '${' . $k . '} = ' . $d)->implode("\n");

        $partes = [];
        $partes[] = 'Redija a peça jurídica pedida abaixo, completa e pronta para revisão do advogado, em português do Brasil, linguagem forense formal.';
        $partes[] = "Pedido do advogado: " . (trim($instrucao) ?: 'redigir a peça do modelo indicado, adaptada a este caso');
        if (trim($fatos) !== '') {
            $partes[] = "Fatos e informações adicionais do advogado:\n" . trim($fatos);
        }
        if ($modelo) {
            $base = $this->textoDoModelo($modelo);
            $partes[] = "Use como base o modelo validado da ASPRA \"{$modelo->nome}\" (siga a estrutura, as teses e os pedidos; adapte ao caso):\n" . Str::limit($base, 25000);
            if (filled($modelo->instrucoes_ia)) {
                $partes[] = "Orientações da equipe para este modelo:\n" . $modelo->instrucoes_ia;
            }
        }
        if ($c->nivel() === 2 && $associado) {
            $partes[] = 'Dados funcionais do associado (pode usar no texto): nome ' . $associado->nome . '; graduação ' . ($associado->graduacao ?: '___')
                . '; matrícula ' . ($associado->matricula ?: '___') . '; OPM ' . ($associado->opm ?: '___') . '; situação militar '
                . (\App\Support\Opcoes::rotulo('situacao_militar', $associado->situacao_militar) ?? '___') . '.';
        }
        if ($liberado && $associado) {
            $dadosAssoc = collect(app(\App\Services\Juridico\GeradorPeca::class)->valores($caso, $associado, $advogado, now()))
                ->filter(fn ($v, $k) => str_starts_with($k, 'associado') && filled($v))->map(fn ($v, $k) => "{$k}: {$v}")->implode("\n");
            $partes[] = "Dados do associado LIBERADOS para esta peça por {$user->name} (registrado na auditoria):\n{$dadosAssoc}";
        }
        $partes[] = "REGRA DE SEGURANÇA: você não recebe os dados pessoais do associado. Onde a peça precisar deles (qualificação, assinatura etc.), "
            . "escreva exatamente o campo correspondente, que o sistema troca depois pelos dados do cadastro:\n{$campos}";
        if ($contexto !== '') {
            $partes[] = "Informações do caso no sistema:\n{$contexto}";
        }
        $sistema = trim(($c->instrucoes ?? '') . "\n\nVocê redige peças jurídicas para o Jurídico da ASPRA PM/RN, que defende policiais e bombeiros militares do RN. "
            . "Nunca invente fatos, números de processo, datas, valores, artigos de lei ou julgados. Se citar lei ou jurisprudência, cite só o que tiver certeza e marque cada citação com [CONFERIR] para o advogado verificar o texto e a vigência. "
            . "Quando faltar informação, deixe ___. Escreva só a peça, sem comentários antes ou depois. Sem Markdown: título de seção numa linha própria começando com '# '; parágrafos separados por linha em branco.");
        $pedido = implode("\n\n", $partes);
        if ($liberado) {
            $this->registrarLiberacao($user, 'redigir_peca', 'juridico_caso', $caso->id, $associado, (string) $motivoLiberacao);
        } else {
            $pedido = $this->protegerDados($c, $pedido);
        }

        $uso = ['user_id' => $user->id, 'funcao' => 'redigir_peca', 'provedor' => $c->provedor, 'modelo' => $c->modelo,
            'contexto_tipo' => 'juridico_caso', 'contexto_id' => $caso->id, 'created_at' => now()];
        try {
            [$texto, $entrada, $saida] = $c->provedor === 'openai'
                ? $this->chamarOpenAi($c->modelo, $sistema, $pedido, 12000)
                : $this->chamarAnthropic($c->modelo, $sistema, $pedido, 12000);
        } catch (Throwable $e) {
            IaUso::create($uso + ['sucesso' => false, 'erro' => Str::limit($e->getMessage(), 290)]);
            throw new DomainException('A IA não respondeu agora. Tente de novo em instantes.' . ($e instanceof DomainException ? ' (' . $e->getMessage() . ')' : ''));
        }
        IaUso::create($uso + ['tokens_entrada' => $entrada, 'tokens_saida' => $saida]);

        // Aqui, dentro do sistema, os campos viram os dados do cadastro
        $valores = $gerador->valores($caso, $associado, $advogado, now());
        $faltando = [];
        $html = $this->pecaParaHtml($texto, $valores, $faltando);

        return ['texto' => $texto, 'html' => $html, 'faltando' => array_values(array_unique($faltando))];
    }

    /** Texto do modelo (em texto, ou o do Word) para servir de base à IA — os campos ${...} ficam como estão */
    public function textoDoModelo(\App\Models\Juridico\Modelo $modelo): string
    {
        if (filled($modelo->conteudo_html)) {
            return trim(html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '</h3>', '</li>'], "\n", $modelo->conteudo_html))));
        }
        if (!$modelo->arquivo_word) {
            return '';
        }
        $servico = app(\App\Services\Juridico\CasoService::class);
        $local = $servico->copiaLocal($modelo->arquivo_word);
        try {
            $zip = new \ZipArchive();
            if ($zip->open($local) !== true) {
                return '';
            }
            $xml = app(\App\Services\Juridico\GeradorPeca::class)->juntarCampos((string) $zip->getFromName('word/document.xml'));
            $zip->close();
        } finally {
            @unlink($local);
        }
        $xml = preg_replace('/<\/w:p>/', "\n", $xml);

        return trim(html_entity_decode(strip_tags($xml)));
    }

    /** Texto da IA → HTML do editor, com os campos ${...} trocados pelos dados (escapados) */
    public function pecaParaHtml(string $texto, array $valores, array &$faltando = []): string
    {
        $texto = str_replace('**', '', $texto);
        $blocos = preg_split("/\n\s*\n/", trim($texto));
        $html = '';
        foreach ($blocos as $b) {
            $b = trim($b);
            if ($b === '') {
                continue;
            }
            $titulo = str_starts_with($b, '#');
            $b = ltrim($b, "# \t");
            $seguro = nl2br(e($b), false);
            $seguro = preg_replace_callback('/\$\{([a-z_.]+)\}/i', function ($m) use ($valores, &$faltando) {
                $k = strtolower($m[1]);
                if (!array_key_exists($k, $valores)) {
                    return $m[0];
                }
                if ($valores[$k] === null || $valores[$k] === '') {
                    $faltando[] = $k;

                    return '________';
                }

                return e($valores[$k]);
            }, $seguro);
            $html .= $titulo ? "<h3 style=\"text-align: center\">{$seguro}</h3>" : "<p>{$seguro}</p>";
        }

        return $html;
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
