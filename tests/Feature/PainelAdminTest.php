<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PainelAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_grafico_conta_os_associados_cadastrados_por_mes_no_ano(): void
    {
        $this->travelTo(Carbon::parse('2026-12-18 10:00'));
        $this->seed(RoleSeeder::class);

        $cadastros = [
            '2026-01-10', '2026-01-25',  // 2 em janeiro
            '2026-03-05',                // 1 em março
            '2026-12-01', '2026-12-17', '2026-12-18', // 3 em dezembro
            '2025-12-20',                // ano passado: fora do gráfico
        ];

        foreach ($cadastros as $n => $data) {
            Associado::forceCreate(['nome' => "Associado {$n}", 'cpf' => str_pad((string) $n, 11, '0', STR_PAD_LEFT)])
                ->forceFill(['created_at' => Carbon::parse($data.' 12:00')])->save();
        }

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)->get('/dashboard')
            ->assertOk()
            ->assertViewHas('ano', 2026)
            ->assertViewHas('dadosMes', [2, 0, 1, 0, 0, 0, 0, 0, 0, 0, 0, 3]);
    }
}
