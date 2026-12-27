<?php

use App\Http\Controllers\Admin\Conteudo\BeneficioController;
use App\Http\Controllers\Admin\Conteudo\PostController;
use App\Http\Controllers\Associado\CadastroController;
use App\Http\Controllers\Associado\CarteirinhaController;
use App\Http\Controllers\Publico\BuscaPostsController;
use App\Http\Controllers\Publico\IndexController;
use App\Http\Controllers\Publico\PerguntasFrequentesController;
use Illuminate\Support\Facades\Route;

// Rotas abertas a visitantes. Antes de colocar uma rota aqui, inclua o nome dela
// na lista de públicas do tests/Feature/RotasProtegidasTest.php.

//////////////////////////////// ********* SITE ********* \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\
Route::get('/', [IndexController::class, 'index'])->name('index');
Route::get('/search', [BuscaPostsController::class, 'index'])->name('search');
Route::view('/contatos', 'contato.index')->name('contato.index');
Route::view('/Quem_Somos', 'quem-somos.index')->name('quem.somos');
Route::get('/perguntasfrequentes/index', [PerguntasFrequentesController::class, 'index'])->name('perguntasfrequentes.index');

// Só números: "posts/create" fica no admin.php e não pode cair aqui
Route::get('posts/{post}', [PostController::class, 'show'])->whereNumber('post')->name('posts.show');
Route::get('beneficio', [BeneficioController::class, 'index'])->name('beneficio.index');

//////////////////////////////// ********* CADASTRO ********* \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\
// O próprio associado se cadastra pelo site; o store também é usado pelo admin
Route::get('/register', [CadastroController::class, 'create'])->name('register.view');
Route::get('/associado/create', [CadastroController::class, 'create'])->name('associado.create');
Route::post('/associado/store', [CadastroController::class, 'store'])->name('associado.store');
Route::get('/filiacao/recebida', [CadastroController::class, 'recebida'])->name('filiacao.recebida');
Route::get('/api/cidades/{uf}', [CadastroController::class, 'cidades']);

//////////////////////////////// ********* VERIFICAÇÃO DA CARTEIRINHA ********* \\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\\
// Endereço impresso no QR code das carteirinhas: nunca mudar
Route::get('/carteira-associado-verificacao/{id}', [CarteirinhaController::class, 'validar'])->name('validar-carteirinha');

// Conferência pública da assinatura de uma prestação de contas (pelo código impresso no documento)
Route::get('/verificar-assinatura/{codigo}', [\App\Http\Controllers\Financeiro\PrestacaoContasController::class, 'verificar'])
    ->where('codigo', '[A-Za-z0-9-]{4,20}')
    ->middleware('throttle:30,1,verificar-codigo') // evita testar códigos em massa
    ->name('prestacoes.verificar');

// Chat do site: visitante ou associado logado conversa com a equipe (o token da conversa identifica o visitante)
Route::prefix('chat')->name('chat.')->group(function () {
    Route::post('/iniciar', [\App\Http\Controllers\Whatsapp\ChatSiteController::class, 'iniciar'])->middleware('throttle:20,10,chat-iniciar')->name('iniciar');
    Route::get('/{token}', [\App\Http\Controllers\Whatsapp\ChatSiteController::class, 'mensagens'])->middleware('throttle:60,1,chat-mensagens')->name('mensagens');
    Route::post('/{token}', [\App\Http\Controllers\Whatsapp\ChatSiteController::class, 'enviar'])->middleware('throttle:20,1,chat-enviar')->name('enviar');
});

// Transmissão aberta ao público (assembleia/movimento marcado como "aberto")
// "Jurídico informa" no site: só as publicações marcadas como abertas
Route::get('/juridico-informa', [\App\Http\Controllers\Juridico\PublicacaoController::class, 'listaPublica'])->name('juridico-informa.publico');
Route::get('/juridico-informa/{publicacao}', [\App\Http\Controllers\Juridico\PublicacaoController::class, 'mostrarPublica'])->name('juridico-informa.publico.show');

// Conferência dos códigos de presença, de voto e do relatório das assembleias e reuniões por vídeo
Route::get('/conferir-presenca', [\App\Http\Controllers\Video\TransmissaoController::class, 'conferir'])->middleware('throttle:30,1,conferir-presenca')->name('transmissao.conferir');
Route::get('/ao-vivo/{transmissao}', [\App\Http\Controllers\Video\TransmissaoController::class, 'publica'])->name('transmissao.publica');

// Sala da reunião por vídeo: usuário convidado (logado) ou convidado de fora (nome + CPF + código, guardado na sessão)
Route::prefix('reuniao/{reuniao:codigo}')->name('reuniao.')->group(function () {
    $c = \App\Http\Controllers\Video\ReuniaoController::class;
    Route::get('/', [$c, 'sala'])->middleware('throttle:60,1,reuniao-sala')->name('sala');
    Route::post('/entrar', [$c, 'entrar'])->middleware('throttle:10,1,reuniao-entrar')->name('entrar');
    Route::get('/estado', [$c, 'estado'])->middleware('throttle:200,1,reuniao-estado')->name('estado');
    Route::post('/sinal', [$c, 'sinal'])->middleware('throttle:600,1,reuniao-sinal')->name('sinal');
    Route::post('/votar/{votacao}', [$c, 'votar'])->middleware('throttle:20,1,reuniao-votar')->name('votar');
    Route::post('/gravacao', [$c, 'responderGravacao'])->middleware('throttle:10,1,reuniao-gravacao')->name('gravacao');
    Route::post('/sair', [$c, 'sair'])->name('sair');
});

// Primeiro acesso pelo CPF: confirma a data de nascimento da ficha antes de criar a conta
Route::middleware('guest')->group(function () {
    Route::get('/primeiro-acesso', [\App\Http\Controllers\PrimeiroAcessoController::class, 'show'])->name('primeiro-acesso');
    Route::post('/primeiro-acesso', [\App\Http\Controllers\PrimeiroAcessoController::class, 'confirmar'])->middleware('throttle:5,10,primeiro-acesso')->name('primeiro-acesso.confirmar');
});
