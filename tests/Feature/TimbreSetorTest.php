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
        $this->assertSame(['contatoasprarn@gmail.com'], $t['emails']);
        $this->assertSame(['(84) 98823-0100'], $t['telefones']);
        $this->assertSame('@associacaosdospracas', $t['instagram']);
        $this->assertSame('www.asprarn.com.br', $t['site']);
        $this->assertNull($geral->timbre(false)['departamento'], 'No documento dá para esconder o nome do departamento');

        $jur = ProtocoloUnidade::where('sigla', 'JUR')->firstOrFail()->timbre();
        $this->assertSame('juridico', $jur['brasao']);
        $this->assertSame('Departamento Jurídico', $jur['departamento']);
        $this->assertSame(['juridicoasprarn@gmail.com'], $jur['emails']);
        $this->assertSame(['(84) 98102-3844'], $jur['telefones']);
        $this->assertSame('@associacaosdospracas', $jur['instagram'], 'O Jurídico também mostra o Instagram');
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

        // Outro setor não consegue usar o modelo do Jurídico, mesmo tentando
        $this->actingAs($membro)->put(route('protocolo.timbre.update', $sec), ['timbre_brasao' => 'juridico'])->assertSessionHas('success');
        $this->assertSame('geral', $sec->fresh()->timbre()['brasao']);
    }

    public function test_equipe_do_juridico_edita_o_timbre_do_juridico(): void
    {
        $jur = ProtocoloUnidade::where('sigla', 'JUR')->firstOrFail();
        $adv = $this->u(['advogado']);
        $this->actingAs($adv)->get(route('juridico.painel'))->assertOk()->assertSee('Timbre do Jurídico');
        $this->actingAs($adv)->get(route('protocolo.timbre.edit', $jur))->assertOk()->assertSee('Jurídico (brasão com a balança)');
        $this->actingAs($adv)->put(route('protocolo.timbre.update', $jur), ['timbre_departamento' => 'Departamento Jurídico', 'timbre_mostrar_departamento' => 1,
            'timbre_emails' => 'juridicoasprarn@gmail.com', 'timbre_telefones' => '(84) 98102-3844', 'timbre_mostrar_instagram' => 1])->assertSessionHas('success');
        $this->assertSame('juridico', $jur->fresh()->timbre()['brasao']);
        // Mas não edita o timbre de outro setor
        $sec = ProtocoloUnidade::where('sigla', 'SEC')->firstOrFail();
        $this->actingAs($adv)->get(route('protocolo.timbre.edit', $sec))->assertForbidden();
    }
}
