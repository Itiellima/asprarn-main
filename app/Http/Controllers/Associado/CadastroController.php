<?php

namespace App\Http\Controllers\Associado;

use App\Events\AssociadoCriado;
use App\Events\NotificacaoCriada;
use App\Http\Controllers\Controller;
use App\Http\Requests\Associado\AssociadoRequest;
use App\Http\Requests\Associado\StoreAssociadoRequest;
use App\Models\Associado;
use App\Models\ComoNosEncontrou;
use App\Models\Contato;
use App\Models\DadosBancarios;
use App\Models\Endereco;
use App\Models\Opm;
use App\Models\PedidoFiliacao;
use App\Models\PictureProfile;
use App\Services\AprovacaoService;
use App\Services\Associado\CadastroAssociadoService;
use App\Models\User;
use App\Services\IbgeService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;

/**
 * Cadastro de novo associado: o formulário público do site (/register)
 * e o mesmo formulário usado por admin/moderador.
 */
class CadastroController extends Controller
{
    public function create(IbgeService $ibge)
    {
        $associado = new Associado();
        $ufs = $ibge->estados();
        $opms = Opm::orderBy('nome')->get();

        return view('associado.create', compact('associado', 'ufs', 'opms'));
    }

    // Cidades de uma UF, consultadas pelo formulário ao escolher o estado
    public function cidades($uf)
    {
        $cidades = Http::get("https://servicodados.ibge.gov.br/api/v1/localidades/estados/{$uf}/municipios");

        return $cidades; // sempre retorna ARRAY de cidades
    }

    public function store(StoreAssociadoRequest $request, CadastroAssociadoService $cadastro, AprovacaoService $aprovacoes)
    {
        $dados = $request->only(CadastroAssociadoService::campos());
        $authUser = Auth::user();
        $equipe = $authUser && $authUser->hasAnyRole(['presidente', 'presidente_deliberativo', 'admin', 'moderador']);

        // Um pedido já esperando autorização bloqueia outro com o mesmo CPF ou e-mail
        $cpf = preg_replace('/\D/', '', (string) $request->cpf);
        if (PedidoFiliacao::pendentes()->where(fn ($q) => $q->whereIn('cpf', [$request->cpf, $cpf])->orWhere('email', mb_strtolower($request->email)))->exists()) {
            return back()->withInput()->with('error', 'Já existe um pedido de filiação com este CPF ou e-mail aguardando a análise da ASPRA.');
        }

        try {
            $fotoPath = $request->hasFile('picture_profile') ? $request->file('picture_profile')->store('picture_profiles', 'midia') : null;

            // Equipe cadastrando: o associado nasce na hora (na regional de quem cadastrou)
            if ($equipe) {
                $associado = $cadastro->criar($dados, $fotoPath, $authUser->regionalRestrita());

                return redirect(route('associado.show', $associado->id))->with('msg', 'Associado criado com sucesso');
            }

            // Filiação pelo site: vira pedido e só vira associado com a autorização do presidente (ou de quem ele delegou)
            $pedido = DB::transaction(function () use ($dados, $fotoPath, $request, $aprovacoes) {
                $pedido = PedidoFiliacao::create([
                    'nome' => $request->nome, 'cpf' => $request->cpf, 'email' => mb_strtolower($request->email),
                    'dados' => $dados, 'foto_path' => $fotoPath,
                ]);
                $aprovacoes->registrarPedidoFiliacao($pedido);

                return $pedido;
            });

            // O aviso para a equipe é o número de pedidos em Controle → Autorizações (e o botão em Associados);
            // a tabela de notificações exige um associado, que ainda não existe.


            return redirect()->route('filiacao.recebida')->with('pedidoFiliacao', ['nome' => $pedido->nome, 'email' => $pedido->email]);
        } catch (\Exception $e) {
            report($e); // detalhe técnico vai para o log, não para a tela
            return redirect()->back()->with('error', 'Erro ao enviar o cadastro. Tente novamente.')->withInput();
        }
    }

    /** Página de confirmação do pedido de filiação feito no site */
    public function recebida()
    {
        abort_unless(session('pedidoFiliacao'), 404);

        return view('associado.filiacao-recebida', ['pedido' => session('pedidoFiliacao')]);
    }
}
