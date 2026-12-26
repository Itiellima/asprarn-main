<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * Coordenador(a) Jurídico(a) (25/12/2026): advogado(a) que coordena o setor.
 * Vê todos os casos do Jurídico (inclusive sigilosos), distribui os casos, dá e tira os perfis da equipe
 * (advogado, estagiário, secretaria jurídica) e libera, caso a caso, dados à IA. Não vê os outros setores.
 */
return new class extends Migration
{
    public function up(): void
    {
        Role::firstOrCreate(['name' => 'coordenador_juridico', 'guard_name' => 'web']);
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (DB::table('ia_configuracao')->get() as $c) {
            $dados = [];
            foreach (['perfis', 'perfis_liberam_dados'] as $campo) {
                $lista = json_decode($c->{$campo} ?? '[]', true) ?: [];
                if (in_array('advogado', $lista, true) && !in_array('coordenador_juridico', $lista, true)) {
                    $lista[] = 'coordenador_juridico';
                    $dados[$campo] = json_encode(array_values($lista));
                }
            }
            if ($dados) {
                DB::table('ia_configuracao')->where('id', $c->id)->update($dados);
            }
        }
    }

    public function down(): void
    {
        Role::where('name', 'coordenador_juridico')->delete();
    }
};
