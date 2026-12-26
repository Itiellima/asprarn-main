<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\User;
use App\Models\Video\Presenca;
use App\Models\Video\Transmissao;
use App\Models\Video\Votacao;
use App\Models\Video\Voto;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Assembleias e reuniões por vídeo: aviso e registro da presença, votação durante a transmissão, relatório e conferência por código */
class AssembleiaPorVideoTest extends TestCase
{
    use RefreshDatabase;

    private User $pres;

    private Transmissao $t;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->pres = User::factory()->create();
        $this->pres->assignRole('presidente');
        $this->pres->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $this->t = Transmissao::create(['titulo' => 'Assembleia Geral Extraordinária', 'tipo' => 'assembleia', 'publico' => 'associados',
            'inicio_previsto' => now(), 'status' => 'ao_vivo', 'lista_presenca' => true, 'link_ao_vivo' => 'https://www.youtube.com/live/abcdefghijk']);
    }

    private function associado(string $nome, string $cpf, string $matricula = '1234567'): User
    {
        $a = Associado::forceCreate(['nome' => $nome, 'cpf' => $cpf, 'matricula' => $matricula]);
        $u = User::factory()->create(['associado_id' => $a->id, 'name' => $nome]);
        $u->assignRole('associado');

        return $u;
    }

    private function entrar(User $u): Presenca
    {
        $this->actingAs($u)->post(route('minha-area.transmissao.entrar', $this->t), ['ciente' => '1'])->assertSessionHas('success');

        return Presenca::where('user_id', $u->id)->firstOrFail();
    }

    public function test_so_registra_presenca_depois_do_aviso_aceito_e_gera_codigo(): void
    {
        $u = $this->associado('JOSÉ RIBAMAR DA COSTA', '52998224725');
        $this->actingAs($u)->post(route('minha-area.transmissao.entrar', $this->t), [])->assertSessionHasErrors('ciente');
        $this->assertSame(0, Presenca::count());

        $p = $this->entrar($u);
        $this->assertNotNull($p->ciente_em);
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{4}-[A-Z2-9]{4}$/', $p->codigo);

        // Tempo de participação conta de minuto em minuto, no máximo 2 por aviso
        $p->forceFill(['visto_em' => now()->subMinutes(10)])->save();
        $this->actingAs($u)->postJson(route('minha-area.transmissao.presenca', $this->t))->assertOk();
        $this->assertSame(2, $p->fresh()->minutos);
    }

    public function test_votacao_nominal_registra_o_voto_com_codigo(): void
    {
        $u = $this->associado('MARIA DAS GRAÇAS LIMA', '11144477735');
        $this->actingAs($this->pres)->post(route('transmissoes.votacoes.store', $this->t), ['pergunta' => 'Aprova as contas de 2026?', 'opcoes' => "Aprovo\nNão aprovo\nAbstenção", 'modo' => 'nominal'])->assertSessionHas('success');
        $v = Votacao::firstOrFail();

        // Antes de abrir e antes de entrar, não vota
        $this->actingAs($u)->postJson(route('minha-area.transmissao.votar', [$this->t, $v]), ['opcao' => 'Aprovo'])->assertStatus(422);
        $this->actingAs($this->pres)->post(route('transmissoes.votacoes.mudar', [$this->t, $v]), ['acao' => 'abrir'])->assertSessionHas('success');
        $this->actingAs($u)->postJson(route('minha-area.transmissao.votar', [$this->t, $v]), ['opcao' => 'Aprovo'])->assertStatus(422)->assertJsonPath('erro', 'Para votar, entre na transmissão (sua presença precisa estar registrada).');

        $this->entrar($u);
        $this->actingAs($u)->postJson(route('minha-area.transmissao.presenca', $this->t))->assertJsonPath('votacoes.0.pergunta', 'Aprova as contas de 2026?');
        $this->actingAs($u)->postJson(route('minha-area.transmissao.votar', [$this->t, $v]), ['opcao' => 'Aprovo'])->assertOk()->assertJsonPath('ok', true);
        $this->actingAs($u)->postJson(route('minha-area.transmissao.votar', [$this->t, $v]), ['opcao' => 'Não aprovo'])->assertStatus(422);
        $this->assertSame('Aprovo', Voto::firstOrFail()->opcao);
        $this->assertSame(['Aprovo' => 1, 'Não aprovo' => 0, 'Abstenção' => 0], $v->resultado());

        $this->actingAs($this->pres)->post(route('transmissoes.votacoes.mudar', [$this->t, $v]), ['acao' => 'encerrar'])->assertSessionHas('success');
        $this->actingAs($u)->postJson(route('minha-area.transmissao.votar', [$this->t, $v]), ['opcao' => 'Aprovo'])->assertStatus(422);
    }

    public function test_votacao_secreta_nao_liga_o_voto_a_pessoa(): void
    {
        $u = $this->associado('PEDRO ALVES', '39053344705');
        $this->entrar($u);
        $v = Votacao::create(['transmissao_id' => $this->t->id, 'pergunta' => 'Eleição do conselho', 'opcoes' => ['Chapa 1', 'Chapa 2'], 'modo' => 'secreto', 'status' => 'aberta', 'aberta_em' => now()]);
        $this->actingAs($u)->postJson(route('minha-area.transmissao.votar', [$this->t, $v]), ['opcao' => 'Chapa 2'])->assertOk();

        $this->assertNull(Voto::firstOrFail()->opcao);
        $this->assertSame(1, DB::table('transmissao_urna')->where('votacao_id', $v->id)->where('opcao', 'Chapa 2')->count());
        $this->assertSame(['Chapa 1' => 0, 'Chapa 2' => 1], $v->resultado());

        // A urna não guarda nada que acompanhe a ordem de votação: só chave aleatória (UUID v4), votação e escolha
        $linha = (array) DB::table('transmissao_urna')->first();
        $this->assertEqualsCanonicalizing(['id', 'votacao_id', 'opcao'], array_keys($linha));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-/', (string) $linha['id']);

        // Aberta, nem o painel nem o relatório mostram a parcial; encerrada, mostram
        foreach (['transmissoes.painel', 'transmissoes.relatorio'] as $rota) {
            $this->actingAs($this->pres)->get(route($rota, $this->t))->assertOk()->assertSee('o resultado aparece depois de encerrada')->assertDontSee('Chapa 2');
        }
        $this->actingAs($this->pres)->post(route('transmissoes.votacoes.mudar', [$this->t, $v]), ['acao' => 'encerrar'])->assertSessionHas('success');
        foreach (['transmissoes.painel', 'transmissoes.relatorio'] as $rota) {
            $this->actingAs($this->pres)->get(route($rota, $this->t))->assertOk()->assertSee('Chapa 2')->assertDontSee('o resultado aparece depois de encerrada');
        }
    }

    public function test_relatorio_final_e_conferencia_publica_dos_codigos(): void
    {
        $u = $this->associado('JOSÉ RIBAMAR DA COSTA', '52998224725', '7654321');
        $p = $this->entrar($u);
        $v = Votacao::create(['transmissao_id' => $this->t->id, 'pergunta' => 'Aprova a pauta?', 'opcoes' => ['Sim', 'Não'], 'modo' => 'nominal', 'status' => 'aberta', 'aberta_em' => now()]);
        $this->actingAs($u)->postJson(route('minha-area.transmissao.votar', [$this->t, $v]), ['opcao' => 'Sim'])->assertOk();
        $voto = Voto::firstOrFail();

        $this->actingAs($this->pres)->get(route('transmissoes.relatorio', $this->t))->assertOk()
            ->assertSee('Relatório de presença e votações')->assertSee('JOSÉ RIBAMAR DA COSTA')->assertSee($p->codigo)->assertSee($voto->codigo)->assertSee('Código de conferência deste relatório');
        $codigoRelatorio = $this->t->fresh()->codigo_relatorio;
        $this->assertNotNull($codigoRelatorio);
        // Emitir de novo mantém o mesmo código
        $this->actingAs($this->pres)->get(route('transmissoes.relatorio', $this->t));
        $this->assertSame($codigoRelatorio, $this->t->fresh()->codigo_relatorio);

        auth()->logout();
        $this->get(route('transmissao.conferir', ['codigo' => strtolower(str_replace('-', '', $p->codigo))]))->assertOk()
            ->assertSee('Presença confirmada')->assertSee('JOSÉ R. da COSTA')->assertDontSee('7654321');
        $this->get(route('transmissao.conferir', ['codigo' => $voto->codigo]))->assertOk()->assertSee('Voto registrado')->assertSee('Sim');
        $this->get(route('transmissao.conferir', ['codigo' => $codigoRelatorio]))->assertOk()->assertSee('Relatório autêntico')->assertSee('1 presença');
        $this->get(route('transmissao.conferir', ['codigo' => 'ZZZZ-ZZZZ']))->assertOk()->assertSee('Código não encontrado');
    }

    public function test_associado_nao_abre_painel_nem_relatorio(): void
    {
        $u = $this->associado('FULANO', '52998224725');
        $this->assertContains($this->actingAs($u)->get(route('transmissoes.painel', $this->t))->status(), [302, 403]);
        $this->assertContains($this->actingAs($u)->get(route('transmissoes.relatorio', $this->t))->status(), [302, 403]);
        $this->actingAs($this->pres)->get(route('transmissoes.painel', $this->t))->assertOk()->assertSee('Nova votação');
    }
}
