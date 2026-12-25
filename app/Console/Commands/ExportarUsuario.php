<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Leva a conta de uma pessoa de uma instalação para outra (ex.: do sistema de testes para o oficial),
 * com a mesma senha, as duas etapas, os perfis e os setores, para ela não precisar criar novo acesso.
 * O arquivo gerado contém a senha cifrada e o segredo das duas etapas: guardar só no servidor e apagar depois.
 */
class ExportarUsuario extends Command
{
    protected $signature = 'aspra:exportar-usuario {email*} {--arquivo=storage/app/usuarios-exportados.json}';

    protected $description = 'Exporta contas (senha cifrada, duas etapas, perfis, setores) para aspra:importar-usuario';

    public function handle(): int
    {
        $saida = [];
        foreach ($this->argument('email') as $email) {
            $u = User::where('email', $email)->first();
            if (!$u) {
                $this->error("Não achei a conta {$email}.");
                continue;
            }
            $linha = (array) DB::table('users')->where('id', $u->id)->first();
            unset($linha['id'], $linha['associado_id'], $linha['current_team_id'], $linha['profile_photo_path']);
            $saida[] = [
                'usuario' => $linha,
                'cpf_associado' => $u->associado_id ? DB::table('associados')->where('id', $u->associado_id)->value('cpf') : null,
                'perfis' => $u->getRoleNames()->values()->all(),
                'setores' => Schema::hasTable('protocolo_unidade_user')
                    ? DB::table('protocolo_unidade_user')->join('protocolo_unidades', 'protocolo_unidades.id', '=', 'protocolo_unidade_user.unidade_id')
                        ->where('user_id', $u->id)->pluck('protocolo_unidades.sigla')->all()
                    : [],
            ];
            $this->info("Exportada: {$u->name} <{$email}>");
        }
        $arquivo = base_path($this->option('arquivo'));
        file_put_contents($arquivo, json_encode($saida, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        @chmod($arquivo, 0600);
        $this->warn("Arquivo: {$arquivo} (tem a senha cifrada e o segredo das duas etapas: apague depois de importar).");

        return $saida ? self::SUCCESS : self::FAILURE;
    }
}
