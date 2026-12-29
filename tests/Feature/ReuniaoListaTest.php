<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\Reuniao\Participante;
use App\Models\Reuniao\Reuniao;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 29/12/2026: lista de participantes da reunião (vínculo da equipe e situação depois de encerrada) */
class ReuniaoListaTest extends TestCase
{
    use RefreshDatabase;

    public function test_vinculo_e_situacao(): void
    {
        $this->seed(RoleSeeder::class);
        $a = Associado::forceCreate(['nome' => 'JENNIFER TESTE', 'cpf' => '52998224725']);
        $jen = User::factory()->create(['associado_id' => $a->id]);
        $jen->assignRole(['moderador', 'associado']);
        $assoc = User::factory()->create(['associado_id' => Associado::forceCreate(['nome' => 'SO ASSOCIADO', 'cpf' => '11144477735'])->id]);
        $assoc->assignRole('associado');

        $r = new Reuniao(['status' => 'encerrada']);
        $p1 = new Participante(['status' => 'admitido', 'externo' => false]); $p1->setRelation('user', $jen);
        $p2 = new Participante(['status' => 'convidado', 'externo' => false]); $p2->setRelation('user', $assoc);

        $this->assertSame('Equipe', $p1->vinculo(), 'quem é da equipe aparece como equipe, mesmo sendo associado');
        $this->assertSame('Associado(a)', $p2->vinculo());
        $this->assertSame('Participou', $p1->situacao($r)[0]);
        $this->assertSame('Não entrou', $p2->situacao($r)[0]);
    }
}
