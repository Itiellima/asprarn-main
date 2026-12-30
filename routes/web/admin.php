<?php

use App\Http\Controllers\Admin\Associados\AssociadoController;
use App\Http\Controllers\Admin\Associados\DocumentoAssociadoController;
use App\Http\Controllers\Admin\Associados\HistoricoSituacoesController;
use App\Http\Controllers\Admin\Associados\PastaDocumentoController;
use App\Http\Controllers\Admin\Associados\RequerimentoController;
use App\Http\Controllers\Admin\Associados\SituacaoController;
use App\Http\Controllers\Admin\Conteudo\BannerController;
use App\Http\Controllers\Admin\Conteudo\BeneficioController;
use App\Http\Controllers\Admin\Conteudo\PostController;
use App\Http\Controllers\Admin\Gestao\AutomacaoController;
use App\Http\Controllers\Admin\Gestao\ComoNosEncontrouController;
use App\Http\Controllers\Admin\Gestao\ConfiguracoesController;
use App\Http\Controllers\Admin\Gestao\EmpresaController;
use App\Http\Controllers\Admin\Gestao\FuncionarioController;
use App\Http\Controllers\Admin\Gestao\MovimentacaoAssociadosController;
use App\Http\Controllers\Admin\Gestao\NotificacaoController;
use App\Http\Controllers\Admin\Gestao\OpmController;
use App\Http\Controllers\Admin\Gestao\PrestadorDeServicosController;
use App\Http\Controllers\Admin\Gestao\RelatorioController;
use App\Http\Controllers\Admin\Gestao\SorteioController;
use App\Http\Controllers\Admin\Gestao\UsuariosController;
use App\Http\Controllers\Admin\Controle\AprovacaoController;
use App\Http\Controllers\Admin\Controle\AuditoriaController;
use App\Http\Controllers\Admin\Controle\RegionalController;
use Illuminate\Support\Facades\Route;

// Painel administrativo: presidente, admin ou moderador
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|admin|moderador'])->group(function () {

    //////////////////////////////// ********* ASSOCIADO ********* \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\
    Route::get('/associado', [AssociadoController::class, 'index'])->name('associado.index');
    Route::get('/associado/show/{id}', [AssociadoController::class, 'show'])->name('associado.show');
    Route::get('/associado/edit/{id}', [AssociadoController::class, 'edit'])->name('associado.edit');
    Route::put('/associado/update/{id}', [AssociadoController::class, 'update'])->name('associado.update');
    Route::delete('/associado/delete/{id}', [AssociadoController::class, 'destroy'])->name('associado.destroy');
    Route::post('/associado/resetpassword/{id}', [AssociadoController::class, 'resetPassword'])->name('associado.reset.password');
    Route::post('/associado/{id}/criar-acesso', [AssociadoController::class, 'criarAcesso'])->name('associado.criarAcesso');
    //////////////////////////////// ********* SITUACAO ********* \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\
    Route::post('/situacao/store', [SituacaoController::class, 'store'])->name('situacao.store');
    Route::post('/situacao/update/{associadoId}', [SituacaoController::class, 'update'])->name('situacao.update');
    Route::post('/associado/{associadoId}/desfiliar', [SituacaoController::class, 'desfiliar'])->name('associado.desfiliar');
    Route::post('/associado/{associadoId}/refiliar', [SituacaoController::class, 'refiliar'])->name('associado.refiliar');
    Route::post('/associado/{associadoId}/situacao-militar', [SituacaoController::class, 'militar'])->name('associado.situacao-militar');
    Route::delete('/situacao/destroy/{id}', [SituacaoController::class, 'destroy'])->name('situacao.destroy');
    Route::put('/situacao/edit/{id}', [SituacaoController::class, 'edit'])->name('situacao.edit');

    //////////////////////////////// ********* HISTORICO ********* \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\
    Route::post('/associado/{id}/historico', [HistoricoSituacoesController::class, 'storeHistorico'])->name('associado.historico.store');
    Route::delete('/associado/{id}/historico/{historico}', [HistoricoSituacoesController::class, 'destroyHistorico'])->name('associado.historico.destroy');
    Route::put('/associado/{id}/historico/{historico}', [HistoricoSituacoesController::class, 'update'])->name('associado.historico.update');

    //////////////////////////////// ********* PASTAS E DOCUMENTOS ********* \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\
    Route::get('/associado/pasta/index/{associadoId}', [PastaDocumentoController::class, 'index'])->name('associado.pasta.index');
    Route::post('/associado/pasta/store/{associadoId}', [PastaDocumentoController::class, 'store'])->name('associado.pasta.store');
    Route::get('/associado/pasta/show/{associadoId}/{pastaId}', [PastaDocumentoController::class, 'show'])->name('associado.pasta.show');
    Route::delete('/associado/pasta/destroy/{associadoId}/{pastaId}', [PastaDocumentoController::class, 'destroy'])->name('associado.pasta.destroy');

    Route::post('/associado/pasta/documentos/store/{pastaId}', [DocumentoAssociadoController::class, 'store'])->name('associado.pasta.documentos.store');
    Route::get('/associado/pasta/documentos/show/{pastaId}/{fileId}', [DocumentoAssociadoController::class, 'show'])->name('associado.pasta.documentos.show');
    Route::delete('/associado/pasta/documentos/destroy/{pastaId}/{fileId}', [DocumentoAssociadoController::class, 'destroy'])->name('associado.pasta.documentos.destroy');
    Route::patch('/associado/pasta/documentos/update/{pastaId}/{fileId}', [DocumentoAssociadoController::class, 'update'])->name('associado.documentos.update');

    //////////////////////////////// ********* DOCUMENTOS PARA IMPRESSÃO ********* \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\
    Route::get('/pdf.requerimento/{id}', [RequerimentoController::class, 'show'])->name('associado.pdf.requerimento');
    Route::get('/pdf.sesc/{id}', [RequerimentoController::class, 'sesc'])->name('associado.pdf.sesc');
    Route::get('/pdf.unp/{id}', [RequerimentoController::class, 'unp'])->name('associado.pdf.unp');
    Route::get('/pdf.declaracao/{id}', [RequerimentoController::class, 'declaracao'])->name('associado.pdf.declaracao');
    Route::get('/pdf.desfiliacao/{id}', [RequerimentoController::class, 'desfiliacao'])->name('associado.pdf.desfiliacao');
    Route::get('/pdf.termo-de-adesao-acp/{id}', [RequerimentoController::class, 'termoDeAdesaoAcp'])->name('associado.pdf.termo-de-adesao-acp');
    Route::get('/pdf.beneficiarios-procuracao/{id}', [RequerimentoController::class, 'beneficiariosProcuracao'])->name('associado.pdf.beneficiarios-procuracao');
    Route::get('/pdf.declaracao-associado-promocao/{id}', [RequerimentoController::class, 'declaracaoAssociadoPromocao'])->name('associado.pdf.declaracao-associado-promocao');
    Route::get('/pdf.declaracao-hipossuficiencia-acp/{id}', [RequerimentoController::class, 'declaracaoHipossuficienciaAcp'])->name('associado.pdf.declaracao-hipossuficiencia-acp');
    Route::get('/pdf.declaracao-inexistencia-duplicidade-acp/{id}', [RequerimentoController::class, 'declaracaoInexistenciaDuplicidadeAcp'])->name('associado.pdf.declaracao-inexistencia-duplicidade-acp');

    //////////////////////////////// ********* SITE: POSTS, BENEFÍCIOS E BANNERS ********* \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\
    Route::get('posts', [PostController::class, 'index'])->name('posts.index');
    Route::get('posts/create', [PostController::class, 'create'])->name('posts.create');
    Route::post('posts', [PostController::class, 'store'])->name('posts.store');
    Route::get('posts/{post}/edit', [PostController::class, 'edit'])->name('posts.edit');
    Route::put('posts/{post}', [PostController::class, 'update'])->name('posts.update');
    Route::delete('posts/{post}', [PostController::class, 'destroy'])->name('posts.destroy');

    Route::get('beneficio/create', [BeneficioController::class, 'create'])->name('beneficio.create');
    Route::post('beneficio/store', [BeneficioController::class, 'store'])->name('beneficio.store');
    Route::get('beneficio/edit/{beneficio}', [BeneficioController::class, 'edit'])->name('beneficio.edit');
    Route::put('beneficio/update/{beneficio}', [BeneficioController::class, 'update'])->name('beneficio.update');
    Route::delete('beneficio/destroy/{beneficio}', [BeneficioController::class, 'destroy'])->name('beneficio.destroy');
    Route::post('beneficio/ordenar', [BeneficioController::class, 'ordenar'])->name('beneficio.ordenar');
    Route::get('beneficio/order', [BeneficioController::class, 'order'])->name('beneficio.order');

    Route::get('/banner/create', [BannerController::class, 'create'])->name('banner.create');
    Route::post('/banner/store', [BannerController::class, 'store'])->name('banner.store');
    Route::delete('/banner/destroy/{id}', [BannerController::class, 'destroy'])->name('banner.destroy');

    //////////////////////////////// ********* CADASTROS DA ASSOCIAÇÃO ********* \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\
    Route::get('/funcionarios', [FuncionarioController::class, 'index'])->name('funcionarios.index');
    Route::get('/funcionarios/create', [FuncionarioController::class, 'create'])->name('funcionarios.create');
    Route::post('/funcionarios/store', [FuncionarioController::class, 'store'])->name('funcionarios.store');
    Route::delete('/funcionarios/destroy/{id}', [FuncionarioController::class, 'destroy'])->name('funcionarios.destroy');
    Route::get('/funcionarios/show/{id}', [FuncionarioController::class, 'show'])->name('funcionarios.show');
    Route::put('/funcionarios/update/{id}', [FuncionarioController::class, 'update'])->name('funcionarios.update');

    Route::get('/prestador-de-servicos-autonomos', [PrestadorDeServicosController::class, 'index'])->name('prestador-de-servicos-autonomos.index');
    Route::get('/prestador-de-servicos-autonomos/create', [PrestadorDeServicosController::class, 'create'])->name('prestador-de-servicos-autonomos.create');
    Route::post('/prestador-de-servicos-autonomos/store', [PrestadorDeServicosController::class, 'store'])->name('prestador-de-servicos-autonomos.store');
    Route::get('/prestador-de-servicos-autonomos/edit/{id}', [PrestadorDeServicosController::class, 'edit'])->name('prestador-de-servicos-autonomos.edit');
    Route::put('/prestador-de-servicos-autonomos/update/{id}', [PrestadorDeServicosController::class, 'update'])->name('prestador-de-servicos-autonomos.update');
    Route::delete('/prestador-de-servicos-autonomos/destroy/{id}', [PrestadorDeServicosController::class, 'destroy'])->name('prestador-de-servicos-autonomos.destroy');

    Route::get('/empresas', [EmpresaController::class, 'index'])->name('empresas.index');
    Route::get('/empresas/create', [EmpresaController::class, 'create'])->name('empresas.create');
    Route::post('/empresas/store', [EmpresaController::class, 'store'])->name('empresas.store');
    Route::get('/empresas/show/{id}', [EmpresaController::class, 'show'])->name('empresas.show');
    Route::put('/empresas/update/{id}', [EmpresaController::class, 'update'])->name('empresas.update');
    Route::delete('/empresas/destroy/{id}', [EmpresaController::class, 'destroy'])->name('empresas.destroy');

    //////////////////////////////// ********* CONFIGURAÇÕES ********* \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\
    Route::get('/configuracoes', [ConfiguracoesController::class, 'index'])->name('configuracoes.index');

    Route::post('/configuracoes/opms/store', [OpmController::class, 'store'])->name('opms.store');
    Route::delete('/configuracoes/opms/destroy/{id}', [OpmController::class, 'destroy'])->name('opms.destroy');


    Route::get('/automacoes/index', [AutomacaoController::class, 'index'])->name('automacoes.index');
    Route::post('/automacoes/create', [AutomacaoController::class, 'create'])->name('automacoes.create');
    Route::delete('/automacoes/destroy/{id}', [AutomacaoController::class, 'destroy'])->name('automacoes.destroy');

    //////////////////////////////// ********* NOTIFICAÇÕES E RELATÓRIOS ********* \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\
    Route::get('/notificacoes/index', [NotificacaoController::class, 'index'])->name('notificacoes.index');
    Route::post('/notificacoes/marcar-como-lida/{id}', [NotificacaoController::class, 'marcarComoLida'])->name('notificacoes.marcarComoLida');

    Route::get('/relatorios', [RelatorioController::class, 'index'])->name('relatorios.index');
    Route::get('/relatorios/gerar/todos', [RelatorioController::class, 'gerarRelatorio'])->name('relatorios.gerar.todos');
    Route::get('/relatorios/filiacoes-desfiliacoes', [MovimentacaoAssociadosController::class, 'index'])->name('relatorios.movimentacao');
    Route::get('/relatorios/filiacoes-desfiliacoes/exportar', [MovimentacaoAssociadosController::class, 'exportar'])->name('relatorios.movimentacao.exportar');
    Route::get('/como-nos-encontrou', [ComoNosEncontrouController::class, 'index'])->name('como-nos-encontrou.index');

    //////////////////////////////// ********* SORTEIOS ********* \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\
    // Sorteio não é editado depois de criado (não há edit/update no controller)
    Route::resource('sorteios', SorteioController::class)->except(['edit', 'update']);
    Route::post('/sorteios/{id}/participante', [SorteioController::class, 'adicionarParticipante'])->name('sorteios.participante.store');
    Route::post('/sorteios/{id}/sortear', [SorteioController::class, 'sortear'])->name('sorteios.sortear');
    Route::post('/sorteios/{id}/encerrar', [SorteioController::class, 'encerrar'])->name('sorteios.encerrar');

    // Atendimentos com advogados e cadastro de advogados: agora no Jurídico (routes/web/juridico.php)

    //////////////////////////////// ********* USUÁRIOS ********* \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\
    // Moderador também reseta (o controller impede resetar a senha de um admin)
    Route::post('/usuarios/{id}/reset-password', [UsuariosController::class, 'resetPassword'])->name('usuarios.resetPassword');

});

// Plano do associado: a administração (Associados → Editar) e o Financeiro (Financeiro → Planos → Planos dos associados)
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|admin|moderador|financeiro'])->group(function () {
    Route::post('/associado/{id}/plano', [\App\Http\Controllers\Admin\Associados\AssociadoPlanoController::class, 'store'])->whereNumber('id')->name('associado.plano.store');
    Route::post('/associado/{id}/plano/{vinculo}/encerrar', [\App\Http\Controllers\Admin\Associados\AssociadoPlanoController::class, 'encerrar'])->whereNumber('id')->whereNumber('vinculo')->name('associado.plano.encerrar');
});

// Autorizações: cada um vê os próprios pedidos e os que pode decidir (presidente, delegado, presidente do CF).
// Equipe da administração: o controller filtra o que cada um vê.
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|admin|moderador|financeiro|conselho_fiscal'])->group(function () {
    Route::get('/aprovacoes', [AprovacaoController::class, 'index'])->name('aprovacoes.index');
    Route::post('/aprovacoes/{aprovacao}/cancelar', [AprovacaoController::class, 'cancelar'])->name('aprovacoes.cancelar');
    // Dados do pedido de filiação feito no site (só quem pode decidir esse tipo; o controller confere)
    Route::get('/filiacoes/{pedido}', [AprovacaoController::class, 'filiacao'])->name('filiacoes.show');
});

// Quem pode decidir (presidente, delegado ou presidente do CF), confirmando a própria senha (a "senha master") a cada 15 minutos.
// O AprovacaoService confere se a pessoa pode decidir aquele tipo de pedido.
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|admin|moderador|financeiro|conselho_fiscal', 'password.confirm'])->group(function () {
    Route::post('/aprovacoes/{aprovacao}/aprovar', [AprovacaoController::class, 'aprovar'])->name('aprovacoes.aprovar');
    Route::post('/aprovacoes/{aprovacao}/recusar', [AprovacaoController::class, 'recusar'])->name('aprovacoes.recusar');
});

// Conferência das desfiliações da carga inicial (situação INATIVO): presidente ou delegado (o controller confere)
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|admin|moderador|financeiro|conselho_fiscal'])->group(function () {
    Route::get('/associados/conferir-desfiliacoes', [\App\Http\Controllers\Admin\Associados\ConferenciaDesfiliacaoController::class, 'index'])->name('desfiliacoes.conferir');
    Route::post('/associados/conferir-desfiliacoes/{movimentacao}/confirmar', [\App\Http\Controllers\Admin\Associados\ConferenciaDesfiliacaoController::class, 'confirmar'])->name('desfiliacoes.confirmar');
    Route::post('/associados/conferir-desfiliacoes/{movimentacao}/manter', [\App\Http\Controllers\Admin\Associados\ConferenciaDesfiliacaoController::class, 'manter'])->name('desfiliacoes.manter');
});

// Delegação das autorizações: só os presidentes
Route::middleware(['auth', 'role:presidente|presidente_deliberativo', 'password.confirm'])->group(function () {
    Route::post('/aprovacoes/delegar', [AprovacaoController::class, 'delegar'])->name('aprovacoes.delegar');
    // Quem perdeu o acesso ao aplicativo autenticador volta a configurar no próximo login (registrado na auditoria)
    Route::post('/usuarios/{user}/zerar-duas-etapas', [UsuariosController::class, 'zerarDuasEtapas'])->name('usuarios.zerarDuasEtapas');
    // Quem tem conta da equipe e conta pessoal: o cargo dá acesso só na da equipe
    Route::post('/usuarios/{user}/cargo-em-outra-conta', [UsuariosController::class, 'cargoEmOutraConta'])->name('usuarios.cargoEmOutraConta');
    // Usuário da equipe que não é associado (advogado contratado, estagiário, secretaria jurídica...)
    Route::post('/usuarios/equipe', [UsuariosController::class, 'criarEquipe'])->name('usuarios.criarEquipe');
    Route::post('/usuarios/{user}/reenviar-acesso', [UsuariosController::class, 'reenviarAcesso'])->name('usuarios.reenviarAcesso');
});

// Somente presidente e admin
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|admin'])->group(function () {
    Route::get('/usuarios', [UsuariosController::class, 'index'])->name('usuarios.index');
    Route::post('/usuarios/{user}/regional', [UsuariosController::class, 'updateRegional'])->name('usuarios.updateRegional');
    Route::post('/usuarios/{user}/conselho-cargo', [UsuariosController::class, 'updateConselhoCargo'])->name('usuarios.updateConselhoCargo');
    Route::post('/usuarios/{user}/regional-cargo', [UsuariosController::class, 'updateRegionalCargo'])->name('usuarios.updateRegionalCargo');

    //////////////////////////////// ********* AUDITORIA E ACESSOS ********* \\\\\\\\\\\\\\\\\\\
    // Só consulta: os registros nunca são alterados nem apagados
    Route::get('/auditoria', [AuditoriaController::class, 'index'])->name('auditoria.index');
    Route::get('/auditoria/exportar', [AuditoriaController::class, 'exportar'])->name('auditoria.exportar');
    Route::get('/auditoria/acessos', [AuditoriaController::class, 'acessos'])->name('auditoria.acessos');
    // Nomes dos aparelhos e dos IPs (da ASPRA ou pessoais)
    Route::get('/auditoria/equipamentos', [\App\Http\Controllers\Admin\Controle\EquipamentosAcessoController::class, 'index'])->name('auditoria.equipamentos');
    Route::post('/auditoria/acessos/{sessao}/nome-aparelho', [\App\Http\Controllers\Admin\Controle\EquipamentosAcessoController::class, 'nomearAparelho'])->name('auditoria.nomearAparelho');
    Route::post('/auditoria/acessos/{sessao}/nome-ip', [\App\Http\Controllers\Admin\Controle\EquipamentosAcessoController::class, 'nomearIp'])->name('auditoria.nomearIp');
    Route::put('/auditoria/equipamentos/{equipamento}', [\App\Http\Controllers\Admin\Controle\EquipamentosAcessoController::class, 'update'])->name('auditoria.equipamentos.update');
    Route::post('/auditoria/equipamentos/{equipamento}/ativo', [\App\Http\Controllers\Admin\Controle\EquipamentosAcessoController::class, 'ativar'])->name('auditoria.equipamentos.ativar');
    Route::get('/auditoria/{auditoria}', [AuditoriaController::class, 'show'])->whereNumber('auditoria')->name('auditoria.show');

    //////////////////////////////// ********* REGIONAIS ********* \\\\\\\\\\\\\\\\\\\
    Route::get('/regionais', [RegionalController::class, 'index'])->name('regionais.index');
    Route::post('/regionais', [RegionalController::class, 'store'])->name('regionais.store');
    Route::get('/regionais/{regional}/edit', [RegionalController::class, 'edit'])->name('regionais.edit');
    Route::put('/regionais/{regional}', [RegionalController::class, 'update'])->name('regionais.update');
    Route::delete('/regionais/{regional}', [RegionalController::class, 'destroy'])->name('regionais.destroy');
    Route::post('/usuarios/{user}/role', [UsuariosController::class, 'updateRole'])->name('usuarios.updateRole');
    Route::delete('/usuarios/{user}', [UsuariosController::class, 'destroy'])->name('usuarios.destroy');
});

// Cadastros do sistema: listas editáveis (situação militar, motivos de desfiliação, categorias, cargos...)
Route::middleware(['auth', 'role:presidente|presidente_deliberativo|admin'])->group(function () {
    Route::get('/cadastros-do-sistema', [\App\Http\Controllers\Admin\Gestao\CadastrosController::class, 'index'])->name('cadastros.index');
    Route::get('/cadastros-do-sistema/documentos-do-associado/novo', [\App\Http\Controllers\Admin\Gestao\CadastrosController::class, 'novoDocumento'])->name('cadastros.documentos.novo');
    Route::post('/cadastros-do-sistema/documentos-do-associado/novo', [\App\Http\Controllers\Admin\Gestao\CadastrosController::class, 'criarDocumento'])->name('cadastros.documentos.criar');
    Route::get('/cadastros-do-sistema/documentos-do-associado/{tipo}/texto', [\App\Http\Controllers\Admin\Gestao\CadastrosController::class, 'editarModelo'])->name('cadastros.documentos.modelo');
    Route::post('/cadastros-do-sistema/documentos-do-associado/{tipo}/texto', [\App\Http\Controllers\Admin\Gestao\CadastrosController::class, 'salvarModelo'])->name('cadastros.documentos.salvarModelo');
    Route::delete('/cadastros-do-sistema/documentos-do-associado/{tipo}', [\App\Http\Controllers\Admin\Gestao\CadastrosController::class, 'excluirDocumento'])->name('cadastros.documentos.excluir');
    Route::post('/cadastros-do-sistema/documentos-do-associado', [\App\Http\Controllers\Admin\Gestao\CadastrosController::class, 'salvarDocumentos'])->name('cadastros.documentos');
    Route::post('/cadastros-do-sistema/{lista}', [\App\Http\Controllers\Admin\Gestao\CadastrosController::class, 'salvar'])->name('cadastros.salvar');
});
