<?php

use App\Http\Controllers\Associado\JogosController;
use App\Http\Controllers\Associado\MinhaAreaController;
use App\Http\Controllers\Atendimento\PedidosAtendimentoController;
use App\Http\Controllers\Convenios\ConveniadoController;
use App\Http\Controllers\Convenios\ConveniosController;
use Illuminate\Support\Facades\Route;

// Minha Página (associado): o que você precisa, pedido de atendimento, convênios e jogos
Route::middleware(['auth', 'role:associado'])->prefix('minha-area')->name('minha-area.')->group(function () {
    Route::get('/servicos', [MinhaAreaController::class, 'servicos'])->name('servicos');
    Route::get('/atendimento', [MinhaAreaController::class, 'atendimento'])->name('atendimento');
    Route::post('/atendimento', [MinhaAreaController::class, 'pedirAtendimento'])->middleware('throttle:10,1,minha-area-atendimento')->name('atendimento.pedir');
    Route::post('/atendimento/{pedido}/cancelar', [MinhaAreaController::class, 'cancelarAtendimento'])->name('atendimento.cancelar');
    Route::get('/convenios', [MinhaAreaController::class, 'convenios'])->name('convenios');
    Route::post('/convenios/{convenioServico}', [MinhaAreaController::class, 'pedirGuia'])->middleware('throttle:20,1,minha-area-convenios')->name('convenios.pedir');
    Route::get('/guias/{guia}', [MinhaAreaController::class, 'guia'])->name('guia');
    Route::get('/jogos', [JogosController::class, 'index'])->name('jogos');
    Route::post('/jogos/pontos', [JogosController::class, 'pontuar'])->middleware('throttle:30,1,minha-area-jogos')->name('jogos.pontuar');
    Route::post('/jogos/ranking', [JogosController::class, 'ranking'])->name('jogos.ranking');
});

// Pedidos de atendimento: quem cuida da agenda
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|moderador|advogado|secretaria_juridica'])->prefix('juridico/pedidos-de-atendimento')->group(function () {
    Route::get('/', [PedidosAtendimentoController::class, 'index'])->name('atendimentos.pedidos');
    Route::post('/{pedido}/responder', [PedidosAtendimentoController::class, 'responder'])->name('atendimentos.pedidos.responder');
});

// Convênios: Diretoria Social (setor DSOC) e Presidência — o controlador confere
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|membro_setor|moderador|financeiro'])->prefix('convenios')->name('convenios.')->group(function () {
    Route::get('/', [ConveniosController::class, 'index'])->name('index');
    Route::post('/servicos', [ConveniosController::class, 'salvarServico'])->name('servicos.store');
    Route::put('/servicos/{convenioServico}', [ConveniosController::class, 'salvarServico'])->name('servicos.update');
    Route::put('/empresas/{empresa}', [ConveniosController::class, 'salvarEmpresa'])->name('empresas.update');
    Route::post('/empresas/{empresa}/acesso', [ConveniosController::class, 'criarAcessoEmpresa'])->middleware('password.confirm')->name('empresas.acesso');
    Route::post('/acessos/{user}/revogar', [ConveniosController::class, 'revogarAcessoEmpresa'])->name('acessos.revogar');
    Route::post('/guias/{guia}', [ConveniosController::class, 'decidir'])->name('guias.decidir');
});

// Área da empresa conveniada: só as guias dela
Route::middleware(['auth', 'role:conveniado'])->prefix('conveniado')->name('conveniado.')->group(function () {
    Route::get('/', [ConveniadoController::class, 'index'])->name('index');
    Route::post('/guias/{guia}/confirmar', [ConveniadoController::class, 'confirmar'])->name('confirmar');
    Route::get('/relatorio', [ConveniadoController::class, 'relatorio'])->name('relatorio');
});

// Perguntas dos jogos: a equipe edita
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|admin|moderador'])->prefix('jogos/perguntas')->group(function () {
    Route::get('/', [JogosController::class, 'perguntas'])->name('jogos.perguntas');
    Route::post('/', [JogosController::class, 'salvarPergunta'])->name('jogos.perguntas.store');
    Route::put('/{pergunta}', [JogosController::class, 'salvarPergunta'])->name('jogos.perguntas.update');
});

// Avisos: o associado escolhe por onde recebe; a equipe também pode marcar e envia avisos e divulgações
Route::middleware(['auth', 'role:associado'])->prefix('minha-area/avisos')->group(function () {
    Route::get('/', [\App\Http\Controllers\Avisos\AvisosController::class, 'meus'])->name('minha-area.avisos');
    Route::put('/', [\App\Http\Controllers\Avisos\AvisosController::class, 'salvarMeus'])->name('minha-area.avisos.salvar');
});
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|moderador|membro_setor'])->prefix('avisos-aos-associados')->name('avisos.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Avisos\AvisosController::class, 'index'])->name('index');
    Route::post('/', [\App\Http\Controllers\Avisos\AvisosController::class, 'enviar'])->middleware('throttle:10,1,avisos-enviar')->name('enviar');
    Route::put('/associado/{associado}', [\App\Http\Controllers\Avisos\AvisosController::class, 'preferenciasDoAssociado'])->name('preferencias');
});

// Loja da ASPRA: brindes e artigos (associado compra na Minha Página; equipe vende no balcão e cuida do estoque)
Route::middleware(['auth', 'role:associado'])->prefix('minha-area/loja')->group(function () {
    Route::get('/', [\App\Http\Controllers\Loja\MinhaLojaController::class, 'index'])->name('minha-area.loja');
    Route::post('/{produto}', [\App\Http\Controllers\Loja\MinhaLojaController::class, 'comprar'])->middleware('throttle:10,1,minha-area-loja')->name('minha-area.loja.comprar');
    Route::post('/pedidos/{venda}/cancelar', [\App\Http\Controllers\Loja\MinhaLojaController::class, 'cancelar'])->name('minha-area.loja.cancelar');
});
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|financeiro|membro_setor'])->prefix('loja')->name('loja.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Loja\LojaController::class, 'index'])->name('index');
    Route::get('/produtos', [\App\Http\Controllers\Loja\LojaController::class, 'produtos'])->name('produtos');
    Route::post('/produtos', [\App\Http\Controllers\Loja\LojaController::class, 'salvarProduto'])->name('produtos.store');
    Route::put('/produtos/{produto}', [\App\Http\Controllers\Loja\LojaController::class, 'salvarProduto'])->name('produtos.update');
    Route::get('/vender', [\App\Http\Controllers\Loja\LojaController::class, 'nova'])->name('nova');
    Route::post('/vender', [\App\Http\Controllers\Loja\LojaController::class, 'vender'])->name('vender');
    Route::get('/vendas/{venda}', [\App\Http\Controllers\Loja\LojaController::class, 'show'])->name('show');
    Route::post('/vendas/{venda}/cancelar', [\App\Http\Controllers\Loja\LojaController::class, 'cancelar'])->name('cancelar');
    Route::post('/vendas/{venda}/entregar', [\App\Http\Controllers\Loja\LojaController::class, 'entregar'])->name('entregar');
});

// Videoatendimento (sala de espera com posição na fila) e transmissões ao vivo
Route::middleware(['auth', 'role:associado'])->prefix('minha-area')->group(function () {
    Route::get('/video', [\App\Http\Controllers\Video\VideoController::class, 'minhaArea'])->name('minha-area.video');
    Route::post('/video', [\App\Http\Controllers\Video\VideoController::class, 'entrar'])->middleware('throttle:10,1,minha-area-video-entrar')->name('minha-area.video.entrar');
    Route::post('/video/{sala}/consentimento', [\App\Http\Controllers\Video\VideoController::class, 'consentimento'])->name('video.consentimento');
    Route::get('/transmissoes', [\App\Http\Controllers\Video\TransmissaoController::class, 'lista'])->name('minha-area.transmissoes');
    Route::get('/juridico-informa', [\App\Http\Controllers\Juridico\PublicacaoController::class, 'lista'])->name('minha-area.juridico-informa');
    Route::get('/juridico-informa/{publicacao}', [\App\Http\Controllers\Juridico\PublicacaoController::class, 'mostrar'])->name('minha-area.juridico-informa.show');
    Route::get('/transmissoes/{transmissao}', [\App\Http\Controllers\Video\TransmissaoController::class, 'assistir'])->name('minha-area.transmissao');
    Route::post('/transmissoes/{transmissao}/presenca', [\App\Http\Controllers\Video\TransmissaoController::class, 'presenca'])->middleware('throttle:20,1,minha-area-transmissao-presenca')->name('minha-area.transmissao.presenca');
    Route::post('/transmissoes/{transmissao}/entrar', [\App\Http\Controllers\Video\TransmissaoController::class, 'entrar'])->middleware('throttle:10,1,minha-area-transmissao-entrar')->name('minha-area.transmissao.entrar');
    Route::post('/transmissoes/{transmissao}/votacoes/{votacao}', [\App\Http\Controllers\Video\TransmissaoController::class, 'votar'])->middleware('throttle:20,1,minha-area-transmissao-votar')->name('minha-area.transmissao.votar');
});
$equipeVideo = 'role:presidente|presidente_deliberativo|advogado|estagiario|secretaria_juridica|moderador|membro_setor|admin|financeiro|coordenador_juridico|conselho_fiscal';
Route::middleware(['auth', $equipeVideo])->prefix('videoatendimento')->name('video.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Video\VideoController::class, 'painel'])->name('painel');
    Route::get('/fila', [\App\Http\Controllers\Video\VideoController::class, 'filaJson'])->name('fila');
    Route::post('/convidar', [\App\Http\Controllers\Video\VideoController::class, 'convidar'])->name('convidar');
    Route::post('/{sala}/atender', [\App\Http\Controllers\Video\VideoController::class, 'atender'])->name('atender');
    Route::post('/{sala}/anotacoes', [\App\Http\Controllers\Video\VideoController::class, 'anotacoes'])->name('anotacoes');
    Route::post('/{sala}/gravar', [\App\Http\Controllers\Video\VideoController::class, 'pedirGravacao'])->name('gravar');
    Route::post('/{sala}/gravacao', [\App\Http\Controllers\Video\VideoController::class, 'pedaco'])->name('pedaco');
    Route::delete('/{sala}/gravacoes/{n}', [\App\Http\Controllers\Video\VideoController::class, 'excluirGravacao'])->whereNumber('n')->name('gravacao.excluir');
    Route::post('/{sala}/parar-gravacao', [\App\Http\Controllers\Video\VideoController::class, 'pararGravacao'])->name('parar');
});
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|moderador|membro_setor'])->prefix('transmissoes')->name('transmissoes.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Video\TransmissaoController::class, 'index'])->name('index');
    Route::post('/', [\App\Http\Controllers\Video\TransmissaoController::class, 'salvar'])->name('store');
    Route::put('/{transmissao}', [\App\Http\Controllers\Video\TransmissaoController::class, 'salvar'])->name('update');
    Route::post('/{transmissao}/avisar', [\App\Http\Controllers\Video\TransmissaoController::class, 'avisar'])->middleware('throttle:5,1,transmissoes-avisar')->name('avisar');
    Route::get('/{transmissao}/presencas', [\App\Http\Controllers\Video\TransmissaoController::class, 'presencas'])->name('presencas');
    Route::get('/{transmissao}/painel', [\App\Http\Controllers\Video\TransmissaoController::class, 'painel'])->name('painel');
    Route::post('/{transmissao}/votacoes', [\App\Http\Controllers\Video\TransmissaoController::class, 'criarVotacao'])->name('votacoes.store');
    Route::post('/{transmissao}/votacoes/{votacao}', [\App\Http\Controllers\Video\TransmissaoController::class, 'mudarVotacao'])->name('votacoes.mudar');
    Route::get('/{transmissao}/relatorio', [\App\Http\Controllers\Video\TransmissaoController::class, 'relatorio'])->name('relatorio');
});
// Quem está chamando a pessoa logada (chamada da equipe ou reunião em que foi convidada); antes de /video/{sala}
Route::middleware(['auth'])->get('/video/para-mim', [\App\Http\Controllers\Video\VideoController::class, 'paraMim'])->name('video.para-mim');
// A sala da chamada: associado e atendente (o controlador confere quem é quem)
Route::middleware(['auth', 'role:associado|' . substr($equipeVideo, 5)])->prefix('video')->name('video.')->group(function () {
    Route::get('/{sala}', [\App\Http\Controllers\Video\VideoController::class, 'sala'])->name('sala');
    Route::get('/{sala}/estado', [\App\Http\Controllers\Video\VideoController::class, 'estado'])->middleware('throttle:120,1,video-estado')->name('estado');
    Route::post('/{sala}/sinal', [\App\Http\Controllers\Video\VideoController::class, 'sinal'])->middleware('throttle:300,1,video-sinal')->name('sinal');
    Route::post('/{sala}/sair', [\App\Http\Controllers\Video\VideoController::class, 'sair'])->name('sair');
    Route::get('/{sala}/gravacao', [\App\Http\Controllers\Video\VideoController::class, 'gravacao'])->name('gravacao');
});

// Reuniões por vídeo fechadas (Diretoria, setor/regional, convênio, Jurídico): o serviço confere quem pode marcar e organizar
Route::middleware(['auth'])->prefix('reunioes')->name('reunioes.')->group(function () {
    $c = \App\Http\Controllers\Video\ReuniaoController::class;
    Route::get('/', [$c, 'index'])->name('index');
    Route::post('/', [$c, 'store'])->name('store');
    Route::get('/{reuniao}', [$c, 'show'])->whereNumber('reuniao')->name('show');
    Route::post('/{reuniao}/convidar', [$c, 'convidarUsuario'])->name('convidar');
    Route::post('/{reuniao}/convidar-de-fora', [$c, 'convidarExterno'])->name('convidar-externo');
    Route::post('/{reuniao}/participantes/{participante}/retirar', [$c, 'retirar'])->name('retirar');
    Route::post('/{reuniao}/participantes/{participante}/admitir', [$c, 'admitir'])->name('admitir');
    Route::post('/{reuniao}/votacoes', [$c, 'criarVotacao'])->name('votacoes.store');
    Route::post('/{reuniao}/votacoes/{votacao}/encerrar', [$c, 'encerrarVotacao'])->name('votacoes.encerrar');
    Route::post('/{reuniao}/ata', [$c, 'ata'])->name('ata');
    Route::post('/{reuniao}/encerrar', [$c, 'encerrar'])->name('encerrar');
    Route::get('/{reuniao}/relatorio', [$c, 'relatorio'])->name('relatorio');
    Route::post('/{reuniao}/gravar', [$c, 'pedirGravacao'])->name('gravar');
    Route::post('/{reuniao}/gravacao', [$c, 'pedaco'])->middleware('throttle:30,1,reuniao-pedaco')->name('pedaco');
    Route::post('/{reuniao}/parar-gravacao', [$c, 'pararGravacao'])->name('parar');
    Route::get('/{reuniao}/gravacao', [$c, 'gravacao'])->name('gravacao');
    Route::delete('/{reuniao}/gravacoes/{n}', [$c, 'excluirGravacao'])->whereNumber('n')->name('gravacao.excluir');
});

// Busca do painel ("O que você quer fazer?"): equipe; o BuscaService mostra só o que cada um já pode abrir
Route::post('/busca', \App\Http\Controllers\BuscaController::class)
    ->middleware(['auth', 'role:presidente|presidente_deliberativo|admin|moderador|financeiro|conselho_fiscal|coordenador_juridico|advogado|estagiario|secretaria_juridica|comissao_eleitoral|comissao|membro_setor', 'throttle:60,1,busca'])->name('busca');

// Recados da equipe: conversa rápida dentro do sistema (no lugar dos grupos de celular); o serviço confere quem participa
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|admin|moderador|financeiro|conselho_fiscal|coordenador_juridico|advogado|estagiario|secretaria_juridica|comissao_eleitoral|comissao|membro_setor'])->prefix('recados')->name('recados.')->group(function () {
    $c = \App\Http\Controllers\RecadosController::class;
    Route::get('/', [$c, 'index'])->name('index');
    Route::post('/direta', [$c, 'direta'])->name('direta');
    Route::post('/grupos', [$c, 'grupo'])->name('grupo');
    Route::get('/{conversa}/recados', [$c, 'lista'])->middleware('throttle:120,1,recados-lista')->name('lista');
    Route::post('/{conversa}/recados', [$c, 'enviar'])->middleware('throttle:60,1,recados-enviar')->name('enviar');
    Route::post('/{conversa}/membros', [$c, 'membros'])->name('membros');
    Route::post('/{conversa}/silenciar', [$c, 'silenciar'])->name('silenciar');
    Route::post('/mensagens/{mensagem}/apagar', [$c, 'apagar'])->name('apagar');
    Route::get('/mensagens/{mensagem}/anexo', [$c, 'anexo'])->name('anexo');
});

// App no celular: notificações neste aparelho (na Minha Página do associado e nos Recados da equipe)
Route::middleware(['auth', 'role:associado|presidente|presidente_deliberativo|admin|moderador|financeiro|conselho_fiscal|coordenador_juridico|advogado|estagiario|secretaria_juridica|comissao_eleitoral|comissao|membro_setor', 'throttle:20,1,app-notificacoes'])->prefix('app/notificacoes')->name('app.notificacoes.')->group(function () {
    Route::post('/', [\App\Http\Controllers\AppCelularController::class, 'inscrever'])->name('inscrever');
    Route::post('/sair', [\App\Http\Controllers\AppCelularController::class, 'desinscrever'])->name('sair');
    Route::post('/testar', [\App\Http\Controllers\AppCelularController::class, 'testar'])->name('testar');
});

// PLANTÃO: escala, casos fora do expediente e distribuição manual a advogado ou setor
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|admin|moderador|financeiro|conselho_fiscal|coordenador_juridico|advogado|estagiario|secretaria_juridica|membro_setor'])
    ->prefix('plantao')->name('plantao.')->controller(\App\Http\Controllers\Plantao\PlantaoController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/entrar', 'entrar')->name('entrar');
        Route::post('/sair', 'sair')->name('sair');
        Route::post('/escala', 'escalar')->name('escalar');
        Route::delete('/escala/{escala}', 'tirarDaEscala')->name('escala.tirar');
        Route::post('/casos', 'registrar')->name('registrar');
        Route::post('/whatsapp/{conversa}', 'daConversa')->name('daConversa');
        Route::get('/casos/{caso}', 'caso')->name('caso');
        Route::post('/casos/{caso}/distribuir', 'distribuir')->name('distribuir');
        Route::post('/casos/{caso}/arquivar', 'arquivar')->name('arquivar');
        Route::post('/feriados', 'feriado')->name('feriado');
        Route::delete('/feriados/{data}', 'desfazerFeriado')->where('data', '\d{4}-\d{2}-\d{2}')->name('feriado.desfazer');
    });
