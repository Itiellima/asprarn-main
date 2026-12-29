<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\Juridico\TipoCaso;
use App\Models\ProtocoloDocumento;
use App\Models\ProtocoloProcesso;
use App\Models\ProtocoloTipo;
use App\Models\ProtocoloUnidade;
use App\Models\Reuniao\Reuniao;
use App\Models\User;
use App\Services\Juridico\CasoService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Caixa "O que você quer fazer?" do painel: acha só o que a pessoa já pode abrir */
class BuscaPainelTest extends TestCase
{
    use RefreshDatabase;

    private User $pres;
    private User $atendente;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Queue::fake();
        $this->pres = $this->membro('presidente', 'PRES');
        $this->atendente = $this->membro('moderador', 'PROTOCOLO');
    }

    private function membro(string $perfil, ?string $setor = null): User
    {
        $u = User::factory()->create(['two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('x'), 'oab' => '1234', 'oab_uf' => 'RN']);
        $u->assignRole($perfil);
        if ($setor) {
            ProtocoloUnidade::where('sigla', $setor)->firstOrFail()->usuarios()->attach($u->id);
        }

        return $u;
    }

    /** @return array<string, string[]> grupo => títulos */
    private function buscar(User $u, string $texto): array
    {
        return collect($this->actingAs($u)->postJson(route('busca'), ['texto' => $texto])->assertOk()->json('grupos'))
            ->mapWithKeys(fn ($g) => [$g['grupo'] => array_column($g['itens'], 'titulo')])->all();
    }

    private function processo(string $assunto, string $nivel = 'restrito'): ProtocoloProcesso
    {
        $this->actingAs($this->atendente)->post('/protocolo', ['tipo_id' => ProtocoloTipo::where('nome', 'Comunicação interna')->firstOrFail()->id,
            'assunto' => $assunto, 'nivel_acesso' => $nivel])->assertRedirect();

        return ProtocoloProcesso::latest('id')->firstOrFail();
    }

    public function test_acha_associado_por_frase_matricula_e_cpf(): void
    {
        $a = Associado::forceCreate(['nome' => 'João Teste da Silva', 'cpf' => '52998224725', 'matricula' => '9876543']);
        Associado::forceCreate(['nome' => 'João Teste de Souza', 'cpf' => '11144477735']);

        foreach (['quero ver o associado João da Silva', '9876543', '529.982.247-25', '52998224725'] as $texto) {
            $this->assertSame(['João Teste da Silva'], $this->buscar($this->pres, $texto)['Associados'] ?? null, $texto);
        }
        $r = $this->actingAs($this->pres)->postJson(route('busca'), ['texto' => 'João Silva']);
        $this->assertSame(route('associado.show', $a->id), $r->json('grupos.0.itens.0.link'));
        $this->assertStringNotContainsString('52998224725', $r->getContent()); // CPF não aparece

        // Financeiro não vê a lista de associados; texto curto demais não traz nada
        $this->assertArrayNotHasKey('Associados', $this->buscar($this->membro('financeiro'), 'João Silva'));
        $this->assertSame([], $this->buscar($this->pres, 'o jo'));
    }

    public function test_processos_e_documentos_respeitam_setor_e_sigilo(): void
    {
        $p = $this->processo('Audiência com o Comando');
        $sig = $this->processo('Apuração reservada Comando', 'sigiloso');
        foreach ([[$p, 'Pedido de audiência'], [$sig, 'Peça reservada']] as [$proc, $titulo]) {
            ProtocoloDocumento::forceCreate(['processo_id' => $proc->id, 'ordem' => 50, 'especie' => 'oficio', 'titulo' => $titulo, 'conteudo' => 'x', 'status' => 'assinado']);
        }

        $r = $this->buscar($this->atendente, 'documento ofício do Comando');
        $this->assertSame('Documentos do Protocolo', array_key_first($r)); // o grupo dito na frase vem primeiro
        $this->assertEqualsCanonicalizing(['Pedido de audiência', 'Peça reservada'], $r['Documentos do Protocolo']); // sigiloso aberto no setor dele
        $this->assertCount(2, $this->buscar($this->pres, 'processo Comando')['Processos do Protocolo']);

        // Outro gestor, fora do setor e sem credencial: nada do sigiloso
        $r = $this->buscar($this->membro('admin'), 'Comando');
        $this->assertStringNotContainsString('reservada', json_encode($r, JSON_UNESCAPED_UNICODE));
        // Outro setor e perfil que não abre o Protocolo: nada
        $setor = ProtocoloUnidade::whereNotIn('id', $p->tramitou()->pluck('protocolo_unidades.id'))->where('sigla', '!=', 'PRES')->firstOrFail();
        $this->assertSame([], $this->buscar($this->membro('financeiro', $setor->sigla), 'Comando'));
        $this->assertSame([], $this->buscar($this->membro('advogado', 'PROTOCOLO'), 'Comando'));
    }

    public function test_casos_e_reunioes_so_para_quem_pode(): void
    {
        $adv = $this->membro('advogado');
        app(CasoService::class)->abrir($adv, ['tipo_id' => TipoCaso::where('categoria', 'individual')->firstOrFail()->id,
            'titulo' => 'Posse de terra', 'associados' => [], 'responsaveis' => [$adv->id => null], 'sigiloso' => true]);
        $this->assertCount(1, $this->buscar($adv, 'caso posse')['Casos do Jurídico']);
        $this->assertSame([], $this->buscar($this->membro('advogado'), 'caso posse'));

        $this->actingAs($this->pres)->post(route('reunioes.store'), ['titulo' => 'Planejamento anual', 'tipo' => 'diretoria', 'modo' => 'sistema'])->assertRedirect();
        $this->assertSame(1, Reuniao::count());
        $this->assertSame(['Planejamento anual'], $this->buscar($this->pres, 'reunião planejamento')['Reuniões por vídeo']);
        $this->assertSame([], $this->buscar($this->atendente, 'reunião planejamento'));
    }

    public function test_so_a_equipe_ve_a_caixa_e_usa_a_busca(): void
    {
        $this->postJson(route('busca'), ['texto' => 'João'])->assertStatus(401);
        $this->actingAs($this->pres)->get(route('dashboard'))->assertOk()->assertSee('id="busca-painel"', false)->assertSee('id="menu-painel"', false);

        $assoc = User::factory()->create();
        $assoc->assignRole('associado');
        $this->assertNotSame(200, $this->actingAs($assoc)->postJson(route('busca'), ['texto' => 'João'])->status());
        $this->actingAs($this->pres)->postJson(route('busca'), ['texto' => ''])->assertStatus(422);
    }
}
