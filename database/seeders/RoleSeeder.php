<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Lista única dos perfis: o RoleAndAdminSeeder e os testes usam este seeder
        Role::firstOrCreate(['name' => 'admin']);
        Role::firstOrCreate(['name' => 'moderador']);
        Role::firstOrCreate(['name' => 'associado']);
        Role::firstOrCreate(['name' => 'user']);
        Role::firstOrCreate(['name' => 'financeiro']);
        Role::firstOrCreate(['name' => 'presidente']);
        Role::firstOrCreate(['name' => 'presidente_deliberativo']);
        // Jurídico (também criados pela migration do jurídico)
        Role::firstOrCreate(['name' => 'advogado']);
        Role::firstOrCreate(['name' => 'estagiario']);
        Role::firstOrCreate(['name' => 'secretaria_juridica']);
        // Coordenador(a) Jurídico(a): advogado que coordena o setor (casos, equipe, liberação de dados à IA)
        Role::firstOrCreate(['name' => 'coordenador_juridico']);
        Role::firstOrCreate(['name' => 'comissao_eleitoral']);
        // Designado em processo (sindicância/PAD) que não é da equipe: entra no Protocolo só para os processos dele
        Role::firstOrCreate(['name' => 'comissao']);
        Role::firstOrCreate(['name' => 'contador']);
        Role::firstOrCreate(['name' => 'membro_setor']);
        // Empresa conveniada: só confirma as guias de autorização dela
        Role::firstOrCreate(['name' => 'conveniado']);
    }
}
