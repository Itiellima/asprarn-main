<?php

namespace Tests\Feature;

use App\Models\ProtocoloUnidade;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Timbre dos documentos do Protocolo por setor: modelo geral x Jurídico, nome do departamento e contatos editáveis */
class TimbreSetorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function u(array $perfis): User
    {
        $u = User::factory()->create(['two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('x')]);
        $u->assignRole($perfis);

        return $u;
    }

    public function test_padroes_do_modelo_geral_e_do_juridico(): void
    {
        $geral = ProtocoloUnidade::where('sigla', 'DADM')->first() ?? ProtocoloUnidade::where('sigla', 'SEC')->firstOrFail();
        $t = $geral->timbre();
        $this->assertSame('geral', $t['brasao']);
        $this->assertSame($geral->nome, $t['departamento']);
        $this->assertSame(['asprarn@gmail.com', 'contatoasprarn@gmail.com'], $t['emails']);
        $this->assertSame(['(84) 98823-0100'], $t['telefones']);
        $this->assertSame('@associacaosdospracas', $t['instagram']);
        $this->assertSame('www.asprarn.com.br', $t['site']);
        $this->assertNull($geral->timbre(false)['departamento'], 'No documento dá para esconder o nome do departamento');

        $jur = ProtocoloUnidade::where('sigla', 'JUR')->firstOrFail()->timbre();
        $this->assertSame('juridico', $jur['brasao']);
        $this->assertSame('Departamento Jurídico', $jur['departamento']);
        $this->assertSame(['juridicoasprarn@gmail.com'], $jur['emails']);
        $this->assertSame(['(84) 98102-3844'], $jur['telefones']);
        $this->assertNull($jur['instagram'], 'O Jurídico sai sem o Instagram (pode ligar na tela do timbre)');
    }

    public function test_quem_e_do_setor_edita_e_quem_nao_e_nao(): void
    {
        $sec = ProtocoloUnidade::where('sigla', 'SEC')->firstOrFail();
        $membro = $this->u(['membro_setor']);
        $sec->usuarios()->attach($membro->id);
        $outro = $this->u(['membro_setor']);

        $this->actingAs($outro)->get(route('protocolo.timbre.edit', $sec))->assertForbidden();
        $this->actingAs($membro)->get(route('protocolo.timbre.edit', $sec))->assertOk()->assertSee('Timbre dos documentos');
        $this->actingAs($membro)->put(route('protocolo.timbre.update', $sec), ['timbre_brasao' => 'geral', 'timbre_emails' => 'nao-e-email'])
            ->assertSessionHasErrors('timbre_emails');
        $this->actingAs($membro)->put(route('protocolo.timbre.update', $sec), ['timbre_brasao' => 'geral', 'timbre_departamento' => 'Secretaria-Geral da ASPRA',
            'timbre_emails' => 'secretaria@exemplo.com', 'timbre_telefones' => '(84) 3201-0100, (84) 98823-0100'])->assertSessionHas('success');
        $t = $sec->fresh()->timbre();
        $this->assertNull($t['departamento'], 'Desmarcou "mostrar o nome por padrão"');
        $this->assertSame('Secretaria-Geral da ASPRA', $sec->fresh()->timbre(true)['departamento']);
        $this->assertSame(['secretaria@exemplo.com'], $t['emails']);
        $this->assertSame(['(84) 3201-0100', '(84) 98823-0100'], $t['telefones']);
        $this->assertNull($t['instagram']);
    }
}
