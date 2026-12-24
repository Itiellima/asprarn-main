<?php

namespace Tests\Feature;

use App\Models\Advogado;
use App\Models\Associado;
use App\Models\Atendimento;
use App\Models\Juridico\Caso;
use App\Models\Juridico\TipoCaso;
use App\Models\User;
use App\Models\Votacao\Eleitor;
use App\Models\Votacao\Pleito;
use App\Models\Whatsapp\Canal;
use App\Models\Whatsapp\Conversa;
use App\Models\Whatsapp\Fila;
use App\Services\Whatsapp\AtendimentoService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Unificação do administrativo com o Jurídico e a Votação (24/12/2026) */
class UnificacaoSistemasTest extends TestCase
{
    use RefreshDatabase;

    private Associado $associado;
    private User $advogado;
    private User $moderador;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Queue::fake();
        $this->associado = Associado::forceCreate(['nome' => 'JOSÉ DA SILVA', 'cpf' => '52998224725', 'matricula' => '123456']);
        $this->advogado = $this->usuario('advogado', ['name' => 'Dra. Ana Souza']);
        $this->moderador = $this->usuario('moderador');
    }

    private function usuario(string $perfil, array $extra = []): User
    {
        $u = User::factory()->create($extra + ['two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('x')]);
        $u->assignRole($perfil);

        return $u;
    }

    private function atendimento(): Atendimento
    {
        $adv = Advogado::create(['nome' => 'Dra. Ana Souza', 'oab' => 'RN 1234', 'user_id' => $this->advogado->id]);
        $a = new Atendimento(['associado_id' => $this->associado->id, 'advogado_id' => $adv->id, 'data_hora' => '2026-12-15 14:00',
            'modalidade' => 'presencial', 'local' => 'Sede', 'assunto' => 'Promoção atrasada']);
        $a->forceFill(['status' => Atendimento::ABERTO, 'criado_por' => $this->moderador->id])->save();

        return $a;
    }

    public function test_agenda_fica_no_juridico_e_endereco_antigo_redireciona(): void
    {
        $this->assertStringEndsWith('/juridico/agenda', route('atendimentos.index'));
        $this->actingAs($this->moderador)->get('/atendimentos')->assertRedirect('/juridico/agenda');
        // A secretaria continua marcando, mas não vê os casos
        $this->actingAs($this->moderador)->get(route('atendimentos.index'))->assertOk()->assertSee('Agenda de atendimentos');
        $this->actingAs($this->moderador)->get(route('juridico.casos.index'))->assertRedirect(route('index'));
        // O advogado agora também vê a agenda
        $this->actingAs($this->advogado)->get(route('atendimentos.index'))->assertOk();
    }

    public function test_atendimento_vira_caso_com_associado_e_advogado_responsavel(): void
    {
        $a = $this->atendimento();
        $tipo = TipoCaso::where('categoria', 'individual')->firstOrFail();

        $this->actingAs($this->moderador)->post(route('juridico.caso.atendimento', $a), ['acao' => 'novo', 'tipo_id' => $tipo->id])->assertRedirect(route('index'));

        $this->actingAs($this->advogado)->get(route('atendimentos.show', $a))->assertOk()->assertSee('Caso no Jurídico');
        $this->actingAs($this->advogado)->post(route('juridico.caso.atendimento', $a), ['acao' => 'novo', 'tipo_id' => $tipo->id])->assertRedirect();

        $caso = Caso::firstOrFail();
        $this->assertSame($caso->id, $a->fresh()->caso_id);
        $this->assertSame('Promoção atrasada', $caso->titulo);
        $this->assertTrue($caso->associados->contains($this->associado));
        $this->assertTrue($caso->responsaveis->contains($this->advogado));
        $this->assertTrue($caso->andamentos()->where('visivel_associado', false)->where('descricao', 'like', 'Origem: atendimento da agenda em 15/12/2026 14:00%')->exists());
    }

    public function test_conversa_do_whatsapp_juridico_vira_caso_com_a_conversa_anexada(): void
    {
        Fila::where('nome', 'Jurídico')->first()->atendentes()->attach($this->advogado->id);
        $canal = Canal::create(['nome' => 'Jurídico', 'instancia' => 'AspraJur', 'ativo' => true, 'dias' => '1,2,3,4,5,6,7']);
        $canal->filas()->attach(Fila::where('nome', 'Jurídico')->value('id'), ['opcao' => 1]);
        $this->associado->contato()->create(['tel_celular' => '(84) 99876-5432']);

        $s = app(AtendimentoService::class);
        $c = $s->receber(['instancia' => 'AspraJur', 'numero' => '5584998765432', 'nome' => 'José', 'texto' => 'Fui preso em serviço, preciso de ajuda', 'id' => 'x1']);
        $s->assumir($this->advogado, $c->fresh());

        $this->actingAs($this->advogado)->get(route('atendimento.show', $c))->assertOk()->assertSee('Caso no Jurídico');
        $tipo = TipoCaso::where('categoria', 'individual')->firstOrFail();
        $this->actingAs($this->advogado)->post(route('juridico.caso.conversa', $c), ['acao' => 'novo', 'tipo_id' => $tipo->id])->assertRedirect();

        $caso = Caso::firstOrFail();
        $c->refresh();
        $this->assertSame($caso->id, $c->caso_id);
        $this->assertTrue($caso->associados->contains($this->associado));
        $nota = $caso->andamentos()->where('descricao', 'like', '%Fui preso em serviço%')->first();
        $this->assertNotNull($nota);
        $this->assertFalse($nota->visivel_associado);
        $this->assertTrue($c->mensagens()->where('direcao', 'sistema')->where('texto', 'like', "Caso {$caso->numero}%")->exists());

        // Ligar de novo é recusado
        $this->actingAs($this->advogado)->post(route('juridico.caso.conversa', $c), ['acao' => 'novo', 'tipo_id' => $tipo->id])->assertStatus(409);
    }

    public function test_ficha_do_associado_reune_juridico_votacoes_e_whatsapp_sem_revelar_o_voto(): void
    {
        $presidente = $this->usuario('presidente');
        $tipo = TipoCaso::where('categoria', 'individual')->firstOrFail();
        app(\App\Services\Juridico\CasoService::class)->abrir($presidente, ['tipo_id' => $tipo->id, 'titulo' => 'Revisão de proventos', 'associados' => [$this->associado->id], 'responsaveis' => []]);
        app(\App\Services\Juridico\CasoService::class)->abrir($presidente, ['tipo_id' => $tipo->id, 'titulo' => 'Caso reservado', 'sigiloso' => true, 'associados' => [$this->associado->id], 'responsaveis' => []]);

        $pleito = Pleito::forceCreate(['titulo' => 'Eleição da Diretoria 2027', 'tipo' => 'eleicao', 'inicio' => '2026-12-01 08:00', 'fim' => '2026-12-01 17:00']);
        Eleitor::forceCreate(['pleito_id' => $pleito->id, 'associado_id' => $this->associado->id, 'votou_em' => '2026-12-01 00:00:00']);
        Conversa::forceCreate(['ano' => 2026, 'sequencial' => 7, 'numero' => 'ATD-000007/2026', 'canal_id' => Canal::value('id'), 'telefone' => '5584998765432',
            'associado_id' => $this->associado->id, 'status' => 'encerrada']);

        $this->actingAs($this->moderador)->get(route('associado.show', $this->associado->id))->assertOk()
            ->assertSee('Processos jurídicos')->assertSee('Revisão de proventos')->assertDontSee('Caso reservado')->assertSee('1 caso(s) sigiloso(s)', false)
            ->assertSee('Eleição da Diretoria 2027')->assertSee('Votou em 01/12/2026')->assertSee('Em quem votou é secreto')
            ->assertSee('ATD-000007/2026');

        $this->actingAs($presidente)->get(route('associado.show', $this->associado->id))->assertOk()->assertSee('Caso reservado');
    }

    public function test_advogado_da_agenda_ligado_ao_usuario(): void
    {
        $adv = Advogado::create(['nome' => 'Dr. Sem Usuário']);
        $this->actingAs($this->moderador)->put(route('advogados.update', $adv), ['nome' => 'Dr. Sem Usuário', 'ativo' => 1, 'user_id' => $this->advogado->id])->assertRedirect();
        $this->assertSame($this->advogado->id, $adv->fresh()->user_id);
    }
}
