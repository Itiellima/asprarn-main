<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AuditoriaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

/** Recebe as contas exportadas por aspra:exportar-usuario. Se o e-mail já existe, atualiza; o vínculo com o associado é pelo CPF. */
class ImportarUsuario extends Command
{
    protected $signature = 'aspra:importar-usuario {arquivo=storage/app/usuarios-exportados.json}';

    protected $description = 'Importa contas exportadas de outra instalação da ASPRA (mesma senha e duas etapas)';

    public function handle(AuditoriaService $auditoria): int
    {
        $caminho = str_starts_with($this->argument('arquivo'), '/') ? $this->argument('arquivo') : base_path($this->argument('arquivo'));
        $dados = json_decode((string) @file_get_contents($caminho), true);
        if (!is_array($dados)) {
            $this->error('Arquivo não encontrado ou inválido.');

            return self::FAILURE;
        }
        $colunas = Schema::getColumnListing('users');

        foreach ($dados as $item) {
            $linha = array_intersect_key($item['usuario'] ?? [], array_flip($colunas));
            unset($linha['id']);
            if (empty($linha['email'])) {
                continue;
            }
            $cpf = preg_replace('/\D/', '', (string) ($item['cpf_associado'] ?? ''));
            if ($cpf !== '') {
                $linha['associado_id'] = DB::table('associados')->get(['id', 'cpf'])
                    ->first(fn ($a) => preg_replace('/\D/', '', (string) $a->cpf) === $cpf)?->id;
            }
            $linha['updated_at'] = now();

            DB::transaction(function () use ($linha, $item, &$u) {
                $existe = DB::table('users')->where('email', $linha['email'])->value('id');
                if ($existe) {
                    DB::table('users')->where('id', $existe)->update($linha);
                } else {
                    $linha['created_at'] = $linha['created_at'] ?? now();
                    $existe = DB::table('users')->insertGetId($linha);
                }
                $u = User::find($existe);
                $u->syncRoles(collect($item['perfis'] ?? [])->map(fn ($r) => Role::findOrCreate($r)->name)->all());
                if (Schema::hasTable('protocolo_unidade_user') && !empty($item['setores'])) {
                    $ids = DB::table('protocolo_unidades')->whereIn('sigla', $item['setores'])->pluck('id');
                    foreach ($ids as $id) {
                        DB::table('protocolo_unidade_user')->updateOrInsert(['user_id' => $u->id, 'unidade_id' => $id]);
                    }
                }
            });

            $auditoria->registrar('acesso_criado', [
                'recurso_tipo' => 'User', 'recurso_id' => $u->id,
                'recurso_descricao' => "Conta importada de outra instalação: {$u->name} <{$u->email}>",
            ], null, false);
            $this->info("Importada: {$u->name} <{$u->email}>" . ($u->associado_id ? ' (ligada à ficha do associado)' : ''));
        }
        $this->warn('Apague o arquivo agora: ' . $caminho);

        return self::SUCCESS;
    }
}
