<div class="container py-3">

<div class="text-center mb-3">
    <h3 class="fw-bold mb-1">Dashboard</h3>
    <small class="text-muted">
        Bem-vindo, {{ auth()->user()->name }}
    </small>
</div>

@auth
    {{-- Cada botão aparece só para os perfis que as rotas dele aceitam (ver routes/web/) --}}
    @hasanyrole('presidente|presidente_deliberativo|admin|moderador|financeiro|conselho_fiscal|coordenador_juridico|advogado|estagiario|secretaria_juridica|comissao_eleitoral|comissao|membro_setor')
        @include('dashboard.layouts._busca')
    @endhasanyrole
    <div class="row g-2 justify-content-center" id="menu-painel">

        <div class="col-12 col-sm-6 col-lg-3">
            <a href="{{ route('dashboard') }}" class="btn btn-success w-100">
                <i class="bi bi-house me-1"></i> Início
            </a>
        </div>

        @if (auth()->user()->hasRole('associado') && auth()->user()->associado_id)
            <div class="col-12 col-sm-6 col-lg-3">
                <a href="{{ route('associado.informacoes', auth()->user()->associado_id) }}" class="btn btn-primary w-100">
                    <i class="bi bi-person me-1"></i> Meus Dados
                </a>
            </div>
        @endif

        @if (auth()->user()->hasRole('associado') && auth()->user()->associado_id)
            <div class="col-12 col-sm-6 col-lg-3">
                <a href="{{ route('meus-protocolos.index') }}" class="btn btn-primary w-100">
                    <i class="bi bi-folder2-open me-1"></i> Meus protocolos
                </a>
            </div>
            {{-- Comunicados da ASPRA (editais, convocações, cartas): mostra quantos faltam dar ciência --}}
            @php
                $comunicadosPendentes = \App\Models\ProtocoloPublicacaoDestinatario::where('associado_id', auth()->user()->associado_id)->whereNull('ciente_em')
                    ->whereHas('publicacao', fn ($q) => $q->whereNull('retirada_em'))->count();
            @endphp
            <div class="col-12 col-sm-6 col-lg-3">
                <a href="{{ route('comunicados.index') }}" class="btn btn-primary w-100">
                    <i class="bi bi-megaphone me-1"></i> Comunicados
                    @if ($comunicadosPendentes)<span class="badge bg-warning text-dark">{{ $comunicadosPendentes }}</span>@endif
                </a>
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <a href="{{ route('meus-documentos.index') }}" class="btn btn-primary w-100">
                    <i class="bi bi-file-earmark-text me-1"></i> Meus documentos
                </a>
            </div>
            @if (\Illuminate\Support\Facades\Schema::hasTable('cobranca_config') && \App\Models\CobrancaConfig::atual()->associado_ve)
                @php $cobAbertas = \App\Models\Cobranca::where('associado_id', auth()->user()->associado_id)->where('status', 'pendente')->count(); @endphp
                <div class="col-12 col-sm-6 col-lg-3">
                    <a href="{{ route('minhas-cobrancas.index') }}" class="btn btn-primary w-100">
                        <i class="bi bi-cash-coin me-1"></i> Minhas cobranças
                        @if ($cobAbertas)<span class="badge bg-warning text-dark">{{ $cobAbertas }}</span>@endif
                    </a>
                </div>
            @endif
        @endif

        {{-- Assistente de IA e conector com o Claude: só para os perfis ligados em Administração → Inteligência artificial --}}
        @php
            $iaCfg = \Illuminate\Support\Facades\Schema::hasTable('ia_configuracao') ? \App\Models\IaConfiguracao::atual() : null;
            $iaAssistente = $iaCfg && app(\App\Services\Ia\IaService::class)->pode(auth()->user(), 'assistente');
            $iaConector = $iaCfg && $iaCfg->conector_ativo && auth()->user()->hasAnyRole($iaCfg->perfis ?? []);
        @endphp
        @if ($iaAssistente)
            <div class="col-12 col-sm-6 col-lg-3">
                <a href="{{ route('ia.assistente') }}" class="btn btn-primary w-100"><i class="bi bi-stars me-1"></i> Assistente de IA</a>
            </div>
        @endif
        @if ($iaConector)
            <div class="col-12 col-sm-6 col-lg-3">
                <a href="{{ route('ia.conector') }}" class="btn btn-primary w-100"><i class="bi bi-plug me-1"></i> Conectar ao Claude</a>
            </div>
        @endif

        {{-- Convênios (Diretoria Social e Presidência) e pedidos de atendimento feitos pela Minha Página --}}
        @if (\Illuminate\Support\Facades\Schema::hasTable('convenio_guias'))
            @if (app(\App\Services\Convenios\ConvenioService::class)->podeAutorizar(auth()->user()))
                @php $guiasPend = \App\Models\ConvenioGuia::where('status', 'pendente')->count(); @endphp
                <div class="col-12 col-sm-6 col-lg-3"><a href="{{ route('convenios.index') }}" class="btn btn-primary w-100"><i class="bi bi-heart-pulse me-1"></i> Convênios @if ($guiasPend)<span class="badge bg-warning text-dark">{{ $guiasPend }}</span>@endif</a></div>
            @endif
            @hasanyrole('presidente|presidente_deliberativo|moderador|advogado|secretaria_juridica')
                @php $pedAt = \App\Models\AtendimentoPedido::where('status', 'pendente')->count(); @endphp
                @if ($pedAt)<div class="col-12 col-sm-6 col-lg-3"><a href="{{ route('atendimentos.pedidos') }}" class="btn btn-primary w-100"><i class="bi bi-calendar-plus me-1"></i> Pedidos de atendimento <span class="badge bg-warning text-dark">{{ $pedAt }}</span></a></div>@endif
            @endhasanyrole
        @endif

        {{-- Videoatendimento e transmissões --}}
        @if (\Illuminate\Support\Facades\Schema::hasTable('video_salas'))
            @if (app(\App\Services\Video\VideoService::class)->areasDe(auth()->user()))
                @php $vEspera = \App\Models\Video\Sala::whereIn('area', app(\App\Services\Video\VideoService::class)->areasDe(auth()->user()))->where('status', 'espera')->where('visto_associado_em', '>=', now()->subSeconds(45))->count(); @endphp
                <div class="col-12 col-sm-6 col-lg-3"><a href="{{ route('video.painel') }}" class="btn btn-primary w-100"><i class="bi bi-camera-video me-1"></i> Videoatendimento @if ($vEspera)<span class="badge bg-warning text-dark" title="na sala de espera">{{ $vEspera }}</span>@endif</a></div>
            @endif
            @if (app(\App\Http\Controllers\Video\TransmissaoController::class)->podeGerir(auth()->user()))
                <div class="col-12 col-sm-6 col-lg-3"><a href="{{ route('transmissoes.index') }}" class="btn btn-primary w-100"><i class="bi bi-broadcast me-1"></i> Transmissões</a></div>
            @endif
        @endif
        @if (\Illuminate\Support\Facades\Schema::hasTable('recado_conversas') && app(\App\Services\RecadoService::class)->ehEquipe(auth()->user()))
            @php $recNaoLidos = app(\App\Services\RecadoService::class)->naoLidos(auth()->user()); @endphp
            <div class="col-12 col-sm-6 col-lg-3"><a href="{{ route('recados.index') }}" class="btn btn-primary w-100"><i class="bi bi-chat-dots me-1"></i> Recados da equipe @if ($recNaoLidos)<span class="badge bg-danger" title="recados não lidos">{{ $recNaoLidos }}</span>@endif</a></div>
        @endif
        @if (\Illuminate\Support\Facades\Schema::hasTable('reunioes'))
            @php
                $reuServ = app(\App\Services\Video\ReuniaoService::class);
                $reuConvites = \App\Models\Reuniao\Participante::where('user_id', auth()->id())->whereIn('status', ['convidado', 'admitido'])
                    ->whereHas('reuniao', fn ($q) => $q->whereIn('status', ['agendada', 'aberta']))->count();
            @endphp
            @if ($reuServ->podeMarcarAlguma(auth()->user()) || $reuConvites)
                <div class="col-12 col-sm-6 col-lg-3"><a href="{{ route('reunioes.index') }}" class="btn btn-primary w-100"><i class="bi bi-people me-1"></i> Reuniões por vídeo @if ($reuConvites)<span class="badge bg-warning text-dark" title="reuniões marcadas para você">{{ $reuConvites }}</span>@endif</a></div>
            @endif
        @endif

        {{-- Plantão: qualquer pessoa da equipe (escala, chamadas fora do expediente e distribuição dos casos) --}}
        @if (\Illuminate\Support\Facades\Schema::hasTable('plantao_casos') && auth()->user()->hasAnyRole(\App\Services\Plantao\PlantaoService::PERFIS_EQUIPE))
            @php
                $plServ = app(\App\Services\Plantao\PlantaoService::class);
                $plAguardando = $plServ->gerencia(auth()->user()) ? \App\Models\Plantao\Caso::where('status', 'aguardando')->count() : 0;
                $plDeServico = $plServ->deServico(auth()->user());
            @endphp
            <div class="col-12 col-sm-6 col-lg-3"><a href="{{ route('plantao.index') }}" class="btn {{ $plDeServico ? 'btn-success' : 'btn-primary' }} w-100"><i class="bi bi-shield-plus me-1"></i> Plantão{{ $plDeServico ? ' (você está de plantão)' : '' }} @if ($plAguardando)<span class="badge bg-danger" title="casos aguardando distribuição">{{ $plAguardando }}</span>@endif</a></div>
        @endif

        {{-- Loja da ASPRA (Presidência, Financeiro e setores Financeiro/Administrativo) --}}
        @if (\Illuminate\Support\Facades\Schema::hasTable('loja_vendas') && app(\App\Services\Loja\LojaService::class)->podeVender(auth()->user()))
            @php $lojaEntregar = \App\Models\Loja\Venda::where('status', 'paga')->whereNull('entregue_em')->count(); @endphp
            <div class="col-12 col-sm-6 col-lg-3"><a href="{{ route('loja.index') }}" class="btn btn-primary w-100"><i class="bi bi-bag me-1"></i> Loja @if ($lojaEntregar)<span class="badge bg-warning text-dark" title="pagas a entregar">{{ $lojaEntregar }}</span>@endif</a></div>
        @endif

        {{-- Avisos e divulgações aos associados (Presidência, Secretaria, Relações Públicas, Imprensa, Social) --}}
        @if (\Illuminate\Support\Facades\Schema::hasColumn('notificacoes', 'tipo') && app(\App\Services\Avisos\AvisoService::class)->podeGerir(auth()->user()))
            <div class="col-12 col-sm-6 col-lg-3"><a href="{{ route('avisos.index') }}" class="btn btn-primary w-100"><i class="bi bi-megaphone me-1"></i> Avisos aos associados</a></div>
        @endif

        {{-- Pedidos de documentos dos associados: só para quem autoriza algum (Presidência ou diretor responsável) --}}
        @php
            $docServico = app(\App\Services\Documentos\DocumentoAssociadoService::class);
            $docAutoriza = \Illuminate\Support\Facades\Schema::hasTable('documentos_associado_tipos') && $docServico->tiposQueAutoriza(auth()->user())->isNotEmpty();
        @endphp
        @if ($docAutoriza)
            @php $docPendentes = $docServico->pendentesPara(auth()->user()); @endphp
            <div class="col-12 col-sm-6 col-lg-3">
                <a href="{{ route('pedidos-documentos.index') }}" class="btn btn-primary w-100">
                    <i class="bi bi-file-earmark-check me-1"></i> Pedidos de documentos
                    @if ($docPendentes)<span class="badge bg-warning text-dark">{{ $docPendentes }}</span>@endif
                </a>
            </div>
        @endif

        {{-- Protocolo ASPRA: a caixa mostra quantos processos chegaram aos setores do usuário e ainda não foram recebidos --}}
        @hasanyrole('presidente|presidente_deliberativo|admin|moderador|financeiro|conselho_fiscal|comissao')
            @php
                $setoresProtocolo = auth()->user()->unidadesProtocolo()->pluck('protocolo_unidades.id');
                $protocoloNovos = $setoresProtocolo->isEmpty() ? 0 : \Illuminate\Support\Facades\DB::table('protocolo_processo_unidade')
                    ->whereIn('unidade_id', $setoresProtocolo)->whereNull('recebido_em')->count();
            @endphp
            @if ($setoresProtocolo->isNotEmpty() || auth()->user()->hasAnyRole(['presidente', 'presidente_deliberativo', 'admin', 'comissao']))
                <div class="col-12 col-sm-6 col-lg-3">
                    <a href="{{ route('protocolo.index') }}" class="btn btn-primary w-100">
                        <i class="bi bi-folder2-open me-1"></i> Protocolo
                        @if ($protocoloNovos > 0)<span class="badge bg-warning text-dark ms-1">{{ $protocoloNovos }}</span>@endif
                    </a>
                </div>
            @endif
        @endhasanyrole

        {{-- Jurídico ASPRA: casos, triagem, documentos e peças --}}
        {{-- Jurídico ASPRA (unificado): casos, agenda de atendimentos com advogado e advogados.
             A secretaria (moderador) e o presidente do CD entram direto na agenda. --}}
        @hasanyrole('presidente|presidente_deliberativo|admin|moderador|advogado|estagiario|secretaria_juridica')
            <div class="col-12 col-sm-6 col-lg-3">
                <a href="{{ auth()->user()->ehEquipeJuridica() ? route('juridico.painel') : route('atendimentos.index') }}" class="btn btn-primary w-100">
                    <i class="bi bi-bank2 me-1"></i> Jurídico
                </a>
            </div>
        @endhasanyrole

        {{-- Atendimento por WhatsApp: equipe dos setores --}}
        @hasanyrole('presidente|presidente_deliberativo|admin|moderador|financeiro|advogado|estagiario|secretaria_juridica')
            @php
                $wppServico = app(\App\Services\Whatsapp\AtendimentoService::class);
                $naFila = \App\Models\Whatsapp\Conversa::where('status', 'fila')->whereIn('fila_id', $wppServico->filasDo(auth()->user()))->count();
            @endphp
            <div class="col-12 col-sm-6 col-lg-3">
                <a href="{{ route('atendimento.index') }}" class="btn btn-primary w-100">
                    <i class="bi bi-whatsapp me-1"></i> Atendimento WhatsApp
                    @if ($naFila > 0)<span class="badge bg-warning text-dark ms-1">{{ $naFila }}</span>@endif
                </a>
            </div>
        @endhasanyrole

        {{-- Votação ASPRA: gestão (Comissão Eleitoral) --}}
        @hasanyrole('presidente|admin|comissao_eleitoral')
            <div class="col-12 col-sm-6 col-lg-3">
                <a href="{{ route('votacao.gestao.index') }}" class="btn btn-primary w-100">
                    <i class="bi bi-check2-square me-1"></i> Gestão das votações
                </a>
            </div>
        @endhasanyrole

        {{-- Votação ASPRA: o associado vê o botão quando está na folha de votação (depois da zerésima; some 30 dias após a apuração) --}}
        @if (auth()->user()->associado_id)
            @php
                $minhasVotacoes = \App\Models\Votacao\Eleitor::where('associado_id', auth()->user()->associado_id)
                    ->whereHas('pleito', fn ($q) => $q->whereNull('cancelado_em')->whereNotNull('zeresima_em')
                        ->where(fn ($q) => $q->whereNull('apurado_em')->orWhere('apurado_em', '>=', now()->subDays(30))))
                    ->with('pleito')->get();
                $votarAgora = $minhasVotacoes->filter(fn ($e) => !$e->votou_em && $e->pleito->situacao() === 'aberta')->count();
            @endphp
            @if ($minhasVotacoes->isNotEmpty())
                <div class="col-12 col-sm-6 col-lg-3">
                    <a href="{{ route('votacao.lista') }}" class="btn btn-primary w-100">
                        <i class="bi bi-check2-square me-1"></i> Votações
                        @if ($votarAgora > 0)<span class="badge bg-warning text-dark ms-1" title="Votação aberta esperando o seu voto">{{ $votarAgora }}</span>@endif
                    </a>
                </div>
            @endif
        @endif

        <div class="col-12 col-sm-6 col-lg-3">
            <a href="{{ route('profile.show') }}" class="btn btn-primary w-100">
                <i class="bi bi-person-gear me-1"></i> Perfil
            </a>
        </div>

        @hasanyrole('presidente|presidente_deliberativo|admin|moderador')
            <div class="col-12 col-sm-6 col-lg-3">
                <a href="{{ route('associado.index') }}" class="btn btn-primary w-100">
                    <i class="bi bi-people me-1"></i> Associados
                </a>
            </div>

            {{-- Atendimentos com advogados: agora dentro do Jurídico (agenda) --}}
        @endhasanyrole

        @hasanyrole('presidente|presidente_deliberativo|admin')
            <div class="col-12 col-sm-6 col-lg-3">
                <a href="{{ route('diretoria.index') }}" class="btn btn-primary w-100">
                    <i class="bi bi-bank me-1"></i> Diretorias
                </a>
            </div>
        @endhasanyrole

        @hasanyrole('presidente|presidente_deliberativo|admin|financeiro')
            {{-- Financeiro --}}
            <div class="col-12 col-sm-6 col-lg-3">
                <div class="dropdown">
                    <button class="btn btn-primary dropdown-toggle w-100" data-bs-toggle="dropdown">
                        <i class="bi bi-credit-card me-1"></i> Financeiro
                    </button>

                    <ul class="dropdown-menu w-100">
                        <li><a href="{{ route('financeiro.index') }}" class="dropdown-item">Gestão Financeira</a></li>
                        <li><a href="{{ route('folhas.index') }}" class="dropdown-item">Folha de consignações (governo)</a></li>
                        {{-- "Importar Pagamentos" (CSV antigo) saiu do menu: a Folha de consignações faz o mesmo com conferência.
                             A tela ainda existe em /importar-pagamentos; remover de vez depois de algumas folhas confirmadas. --}}
                        <li><a href="{{ route('importar-planilha.index') }}" class="dropdown-item">Importar mensalidades da planilha antiga (Pix)</a></li>
                        <li><a href="{{ route('pagamentos.index') }}" class="dropdown-item">Pagamentos</a></li>
                        <li><a href="{{ route('planos.index') }}" class="dropdown-item">Planos</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a href="{{ route('financeiro.relatorios.resultado') }}" class="dropdown-item">Resultado do período</a></li>
                        <li><a href="{{ route('financeiro.relatorios.fluxo') }}" class="dropdown-item">Fluxo de caixa</a></li>
                    </ul>
                </div>
            </div>
        @endhasanyrole

        @hasanyrole('presidente|presidente_deliberativo|admin|financeiro|conselho_fiscal')
            {{-- Prestação de contas ao Conselho Fiscal --}}
            @php
                $prestacoesAbertas = \App\Models\PrestacaoContas::where('status', \App\Models\PrestacaoContas::EM_ANALISE)->count();
            @endphp
            <div class="col-12 col-sm-6 col-lg-3">
                <a href="{{ route('prestacoes.index') }}" class="btn btn-primary w-100">
                    <i class="bi bi-journal-check me-1"></i> Prestação de contas
                    @if ($prestacoesAbertas > 0)
                        <span class="badge bg-warning text-dark ms-1" title="Em análise pelo Conselho Fiscal">{{ $prestacoesAbertas }}</span>
                    @endif
                </a>
            </div>
        @endhasanyrole

        @hasanyrole('associado|conselho_fiscal')
            <div class="col-12 col-sm-6 col-lg-3">
                <a href="{{ route('transparencia.index') }}" class="btn btn-primary w-100">
                    <i class="bi bi-pie-chart me-1"></i> Transparência
                </a>
            </div>
        @endhasanyrole

        @hasanyrole('presidente|presidente_deliberativo|admin|moderador')
            {{-- Gestão --}}
            <div class="col-12 col-sm-6 col-lg-3">
                <div class="dropdown">
                    <button class="btn btn-primary dropdown-toggle w-100" data-bs-toggle="dropdown">
                        <i class="bi bi-person-workspace me-1"></i> Gestão
                    </button>

                    <ul class="dropdown-menu w-100">
                        <li><a href="{{ route('funcionarios.index') }}" class="dropdown-item">Funcionários</a></li>
                        <li><a href="{{ route('prestador-de-servicos-autonomos.index') }}" class="dropdown-item">Prestadores</a></li>
                        <li><a href="{{ route('empresas.index') }}" class="dropdown-item">Empresas</a></li>
                    </ul>
                </div>
            </div>

            {{-- Administração --}}
            <div class="col-12 col-sm-6 col-lg-3">
                <div class="dropdown">
                    <button class="btn btn-primary dropdown-toggle w-100" data-bs-toggle="dropdown">
                        <i class="bi bi-gear me-1"></i> Administração
                    </button>

                    <ul class="dropdown-menu w-100">
                        <li><a href="{{ route('sorteios.index') }}" class="dropdown-item">Sorteios</a></li>
                        <li><a href="{{ route('automacoes.index') }}" class="dropdown-item">Mensagens WhatsApp</a></li>
                        @hasanyrole('presidente|presidente_deliberativo|admin')
                            <li><a href="{{ route('usuarios.index') }}" class="dropdown-item">Controle de Acesso</a></li>
                            <li><a href="{{ route('cadastros.index') }}" class="dropdown-item">Cadastros do sistema</a></li>
                            <li><a href="{{ route('ia.config') }}" class="dropdown-item">Inteligência artificial</a></li>
                        @endhasanyrole
                        <li><a href="{{ route('posts.index') }}" class="dropdown-item">Comunicação</a></li>
                        <li><a href="{{ route('banner.create') }}" class="dropdown-item">Banner</a></li>
                        <li><a href="{{ route('configuracoes.index') }}" class="dropdown-item">Configurações</a></li>
                        <li><a href="{{ route('notificacoes.index') }}" class="dropdown-item">Notificações</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a href="{{ route('como-nos-encontrou.index') }}" class="dropdown-item">Como nos encontrou</a></li>
                    </ul>
                </div>
            </div>

            {{-- Controle: autorizações do presidente, auditoria, acessos e regionais --}}
            @php
                $tiposQueDecido = app(\App\Services\AprovacaoService::class)->tiposQueDecide(auth()->user());
                $pedidosPendentes = \App\Models\Aprovacao::pendentes()
                    ->where(fn ($q) => $q->whereIn('tipo', $tiposQueDecido)->orWhere('solicitado_por', auth()->id()))->count();
            @endphp
            <div class="col-12 col-sm-6 col-lg-3">
                <div class="dropdown">
                    <button class="btn btn-primary dropdown-toggle w-100" data-bs-toggle="dropdown">
                        <i class="bi bi-shield-check me-1"></i> Controle
                        @if ($pedidosPendentes > 0)
                            <span class="badge bg-warning text-dark ms-1">{{ $pedidosPendentes }}</span>
                        @endif
                    </button>

                    <ul class="dropdown-menu w-100">
                        <li>
                            <a href="{{ route('aprovacoes.index') }}" class="dropdown-item d-flex justify-content-between">
                                Autorizações
                                @if ($pedidosPendentes > 0)
                                    <span class="badge bg-warning text-dark">{{ $pedidosPendentes }}</span>
                                @endif
                            </a>
                        </li>
                        <li><a href="{{ route('relatorios.movimentacao') }}" class="dropdown-item">Filiações e desfiliações</a></li>
                        @php $aConferir = \App\Models\MovimentacaoAssociado::where('conferir', true)->count(); @endphp
                        @if ($aConferir > 0 && app(\App\Services\AprovacaoService::class)->podeDecidir(auth()->user(), 'associado_desfiliacao'))
                            <li><a href="{{ route('desfiliacoes.conferir') }}" class="dropdown-item d-flex justify-content-between">Conferir desfiliações (INATIVO)
                                <span class="badge bg-warning text-dark">{{ $aConferir }}</span></a></li>
                        @endif
                        <li><a href="{{ route('assinaturas.index') }}" class="dropdown-item">Assinaturas de documentos</a></li>
                        @hasanyrole('presidente|presidente_deliberativo|admin')
                            <li><hr class="dropdown-divider"></li>
                            <li><a href="{{ route('auditoria.index') }}" class="dropdown-item">Auditoria</a></li>
                            <li><a href="{{ route('auditoria.acessos') }}" class="dropdown-item">Acessos ao sistema</a></li>
                            <li><a href="{{ route('regionais.index') }}" class="dropdown-item">Regionais</a></li>
                        @endhasanyrole
                    </ul>
                </div>
            </div>
        @endhasanyrole

    </div>

    {{-- Pedidos que este usuário pode autorizar (delegado ou presidente do CF), quando ele não vê o menu Controle --}}
    @unlessrole('presidente|presidente_deliberativo|admin|moderador')
        @php
            $tiposDecido = app(\App\Services\AprovacaoService::class)->tiposQueDecide(auth()->user());
            $paraAutorizar = $tiposDecido ? \App\Models\Aprovacao::pendentes()->whereIn('tipo', $tiposDecido)->count() : 0;
        @endphp
        @if ($paraAutorizar > 0)
            <div class="alert alert-warning d-flex justify-content-between align-items-center mt-3 mb-0 py-2">
                <span><i class="bi bi-shield-check me-1"></i> {{ $paraAutorizar }} pedido(s) esperando a sua autorização.</span>
                <a href="{{ route('aprovacoes.index') }}" class="btn btn-sm btn-warning">Ver pedidos</a>
            </div>
        @endif
    @endunlessrole

    {{-- Documentos esperando a assinatura (gov.br) do usuário logado --}}
    @php $paraAssinar = app(\App\Services\Assinaturas\AssinaturaService::class)->pendentesDoUsuario(auth()->user())->count(); @endphp
    @if ($paraAssinar > 0)
        <div class="alert alert-warning d-flex justify-content-between align-items-center mt-3 mb-0 py-2">
            <span><i class="bi bi-pen me-1"></i> {{ $paraAssinar }} documento(s) esperando a sua assinatura.</span>
            <a href="{{ route('assinaturas.minhas') }}" class="btn btn-sm btn-warning">Assinar</a>
        </div>
    @endif
@endauth

</div>
