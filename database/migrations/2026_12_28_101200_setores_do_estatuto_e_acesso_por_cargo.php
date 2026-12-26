<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

/**
 * Níveis de acesso por setor (decisão do presidente em 25/12/2026): cada diretor, secretário, assessor e funcionário
 * vê só os documentos do próprio setor; só o Presidente Executivo e o Presidente do Conselho Deliberativo veem todos.
 * - setores da estrutura do Estatuto (arts. 26 a 48): diretorias, Secretaria-Geral, assessorias, conselhos, órgãos de apoio;
 * - cada setor pode ser ligado a cargos da Diretoria: quem ocupa o cargo (mandato em vigor) entra no setor sozinho e sai
 *   quando o mandato acaba (protocolo_unidade_user.por_cargo);
 * - perfil "membro_setor": entra no Protocolo só pelos setores dele.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('protocolo_unidades', function (Blueprint $t) {
            $t->string('tipo', 20)->default('setor')->after('nome'); // diretoria | secretaria | assessoria | conselho | apoio | regional | setor
            $t->json('cargos')->nullable()->after('tipo');           // ids de diretoria_funcoes
        });
        Schema::table('protocolo_unidade_user', function (Blueprint $t) {
            $t->boolean('por_cargo')->default(false);
        });

        $agora = now();
        $renomear = [
            'PRES' => ['Gabinete da Presidência Executiva', 'diretoria'],
            'SEC' => ['Secretaria-Geral', 'secretaria'],
            'FIN' => ['Diretoria Financeira (Tesouraria)', 'diretoria'],
            'JUR' => ['Departamento Jurídico', 'apoio'],
            'CF' => ['Conselho Fiscal', 'conselho'],
            'CD' => ['Conselho Deliberativo', 'conselho'],
            'DE' => ['Diretoria Executiva (colegiado)', 'conselho'],
            'AG' => ['Assembleia Geral', 'conselho'],
            'DSOC' => ['Diretoria Social', 'diretoria'],
            'PROTOCOLO' => ['Atendimento e Protocolo', 'setor'],
        ];
        foreach ($renomear as $sigla => [$nome, $tipo]) {
            DB::table('protocolo_unidades')->where('sigla', $sigla)->update(['nome' => $nome, 'tipo' => $tipo, 'updated_at' => $agora]);
        }
        DB::table('protocolo_unidades')->whereNotNull('regional_id')->update(['tipo' => 'regional']);
        // O Estatuto (art. 39) fala em Diretor de Relações Públicas: a antiga "Comunicação Social" vira essa diretoria
        if (DB::table('protocolo_unidades')->where('sigla', 'DCS')->exists() && !DB::table('protocolo_unidades')->where('sigla', 'DRP')->exists()) {
            DB::table('protocolo_unidades')->where('sigla', 'DCS')->update(['sigla' => 'DRP', 'nome' => 'Diretoria de Relações Públicas', 'tipo' => 'diretoria', 'updated_at' => $agora]);
        }
        $novos = [
            ['VICE', 'Vice-Presidência Executiva', 'diretoria'],
            ['DADM', 'Diretoria Administrativa', 'diretoria'],
            ['DRP', 'Diretoria de Relações Públicas', 'diretoria'],
            ['DEGRP', 'Diretoria Especial de Gestão dos Recursos Públicos', 'diretoria'],
            ['ASSIMP', 'Assessoria de Imprensa', 'assessoria'],
            ['ASSADM', 'Assessoria Administrativa', 'assessoria'],
        ];
        foreach ($novos as [$sigla, $nome, $tipo]) {
            if (!DB::table('protocolo_unidades')->where('sigla', $sigla)->exists()) {
                DB::table('protocolo_unidades')->insert(['sigla' => $sigla, 'nome' => $nome, 'tipo' => $tipo, 'recebe_do_associado' => false, 'ativa' => true,
                    'created_at' => $agora, 'updated_at' => $agora]);
            }
        }

        // Liga os cargos já cadastrados em Diretorias aos setores, pelo nome (a Presidência ajusta depois em Protocolo → Configurar)
        $mapa = ['VICE' => ['vice'], 'SEC' => ['secret'], 'DADM' => ['administrativ'], 'FIN' => ['financ', 'tesour'], 'DSOC' => ['social'],
            'DRP' => ['rela', 'comunica'], 'DEGRP' => ['recursos p', 'gestao dos rec', 'gestão dos rec'], 'ASSIMP' => ['imprensa'], 'CF' => ['fiscal'], 'CD' => ['deliberativ']];
        if (Schema::hasTable('diretoria_funcoes')) {
            $funcoes = DB::table('diretoria_funcoes')->get(['id', 'nome']);
            foreach ($mapa as $sigla => $trechos) {
                $ids = $funcoes->filter(function ($f) use ($trechos, $sigla) {
                    $n = mb_strtolower($f->nome);
                    if ($sigla !== 'VICE' && str_contains($n, 'vice')) {
                        return false; // vice-presidente não vira membro de outra diretoria por causa do nome
                    }
                    if ($sigla === 'DSOC' && (str_contains($n, 'comunica') || str_contains($n, 'conselho'))) {
                        return false;
                    }

                    return collect($trechos)->contains(fn ($t) => str_contains($n, $t));
                })->pluck('id')->values()->all();
                if ($ids) {
                    DB::table('protocolo_unidades')->where('sigla', $sigla)->update(['cargos' => json_encode($ids)]);
                }
            }
        }

        Role::findOrCreate('membro_setor', 'web');
    }

    public function down(): void
    {
        Schema::table('protocolo_unidade_user', fn (Blueprint $t) => $t->dropColumn('por_cargo'));
        Schema::table('protocolo_unidades', fn (Blueprint $t) => $t->dropColumn(['tipo', 'cargos']));
    }
};
