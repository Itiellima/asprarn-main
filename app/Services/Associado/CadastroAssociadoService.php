<?php

namespace App\Services\Associado;

use App\Events\AssociadoCriado;
use App\Events\NotificacaoCriada;
use App\Http\Requests\Associado\AssociadoRequest;
use App\Models\Associado;
use App\Models\ComoNosEncontrou;
use App\Models\Contato;
use App\Models\DadosBancarios;
use App\Models\Endereco;
use App\Models\PictureProfile;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Cria o associado com endereço, contato, dados bancários, foto e login (e-mail + CPF como senha inicial).
 * Usado pela equipe (na hora) e pela autorização de um pedido de filiação feito no site.
 */
class CadastroAssociadoService
{
    /** Campos do formulário que vão para o pedido de filiação e voltam para cá */
    public static function campos(): array
    {
        return array_merge(AssociadoRequest::DADOS_PESSOAIS, AssociadoRequest::ENDERECO, AssociadoRequest::CONTATO,
            AssociadoRequest::DADOS_BANCARIOS, ['como_nos_encontrou_descricao', 'como_nos_encontrou_indicacao']);
    }

    public function criar(array $dados, ?string $fotoPath = null, ?int $regionalId = null): Associado
    {
        $associado = DB::transaction(function () use ($dados, $fotoPath, $regionalId) {
            $associado = new Associado(Arr::only($dados, AssociadoRequest::DADOS_PESSOAIS));
            $associado->regional_id = $regionalId;
            $associado->save();

            Endereco::create(Arr::only($dados, AssociadoRequest::ENDERECO) + ['associado_id' => $associado->id]);
            Contato::create(Arr::only($dados, AssociadoRequest::CONTATO) + ['associado_id' => $associado->id]);
            DadosBancarios::create(Arr::only($dados, AssociadoRequest::DADOS_BANCARIOS) + ['associado_id' => $associado->id]);

            // Login do associado: e-mail + CPF como senha inicial (a troca é exigida no primeiro acesso)
            $user = User::create([
                'name' => $associado->nome,
                'email' => $dados['email'],
                'password' => Hash::make($dados['cpf']),
                'associado_id' => $associado->id,
            ]);
            $user->syncRoles(['associado', 'user']);

            if ($fotoPath) {
                PictureProfile::create(['associado_id' => $associado->id, 'path' => $fotoPath]);
            }

            ComoNosEncontrou::create([
                'associado_id' => $associado->id,
                'nome' => $dados['nome'] ?? null,
                'descricao' => $dados['como_nos_encontrou_descricao'] ?? null,
                'indicacao' => $dados['como_nos_encontrou_indicacao'] ?? null,
            ]);

            return $associado;
        });

        event(new NotificacaoCriada([
            'titulo' => 'Novo asssociado cadastrado',
            'mensagem' => 'Novo asssociado cadastrado com sucesso, ' . $associado->nome . ' - ' . $associado->cpf,
            'associado_id' => $associado->id,
        ]));
        event(new AssociadoCriado($associado));

        return $associado;
    }
}
