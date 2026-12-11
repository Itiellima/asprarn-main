<?php

namespace Tests\Feature;

use App\Models\Advogado;
use App\Models\Associado;
use App\Models\Atendimento;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Atendimentos com advogados: só admin e moderador mexem; o associado vê os dele
 * (e dos dependentes) no painel, com o assunto e sem o resumo.
 */
class AtendimentoTest extends TestCase
{
    use RefreshDatabase;

    private User $moderador;
    private Associado $associado;
    private Advogado $advogado;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->moderador = $this->usuario('moderador');
        $this->associado = Associado::forceCreate(['nome' => 'Fulano de Tal', 'cpf' => '52998224725', 'matricula' => '123456']);
        $this->advogado = Advogado::create(['nome' => 'Dra. Ana Souza', 'oab' => 'RN 1234']);

        // Hoje às 10h, para os horários dos testes não dependerem da hora em que rodam
        $this->travelTo(Carbon::parse('2026-12-14 10:00'));
    }

    private function usuario(string $perfil, array $dados = []): User
    {
        $usuario = User::factory()->create($dados);
        $usuario->assignRole($perfil);

        return $usuario;
    }

    private function dados(array $extras = []): array
    {
        return array_merge([
            'associado_id' => $this->associado->id,
            'para' => 'associado',
            'advogado_id' => $this->advogado->id,
            'data_hora' => '2026-12-15 14:00',
            'modalidade' => 'presencial',
            'local' => '',
            'assunto' => 'Dúvida sobre ação de promoção',
        ], $extras);
    }

    private function marcar(array $extras = [], ?User $usuario = null)
    {
        return $this->actingAs($usuario ?? $this->moderador)->post(route('atendimentos.store'), $this->dados($extras));
    }

    private function atendimento(array $extras = []): Atendimento
    {
        $atendimento = new Atendimento(array_merge([
            'associado_id' => $this->associado->id,
            'advogado_id' => $this->advogado->id,
            'data_hora' => '2026-12-15 14:00',
            'modalidade' => 'presencial',
            'local' => 'Sede',
            'assunto' => 'Assunto do atendimento',
        ], $extras));
        $atendimento->status = $extras['status'] ?? Atendimento::ABERTO;
        $atendimento->resumo = $extras['resumo'] ?? null;
        $atendimento->motivo_cancelamento = $extras['motivo_cancelamento'] ?? null;
        $atendimento->save();

        return $atendimento;
    }

    // ---------------------------------------------------------------- permissões

    public function test_financeiro_associado_e_user_nao_acessam(): void
    {
        $atendimento = $this->atendimento();
        $associadoLogin = $this->usuario('associado', ['associado_id' => $this->associado->id]);

        foreach ([$this->usuario('financeiro'), $associadoLogin, $this->usuario('user')] as $usuario) {
            $this->actingAs($usuario)->get(route('atendimentos.index'))->assertRedirect(route('index'));
            $this->actingAs($usuario)->get(route('atendimentos.show', $atendimento))->assertRedirect(route('index'));
            $this->actingAs($usuario)->get(route('advogados.index'))->assertRedirect(route('index'));
            $this->marcar([], $usuario)->assertRedirect(route('index'));
        }

        $this->assertSame(1, Atendimento::count());
    }

    public function test_admin_e_moderador_acessam_as_telas(): void
    {
        $atendimento = $this->atendimento();

        foreach ([$this->usuario('admin'), $this->moderador] as $usuario) {
            $this->actingAs($usuario)->get(route('atendimentos.index'))->assertOk()->assertSee('Fulano de Tal');
            $this->actingAs($usuario)->get(route('atendimentos.show', $atendimento))->assertOk()->assertSee('Assunto do atendimento');
            $this->actingAs($usuario)->get(route('atendimentos.create'))->assertOk();
            $this->actingAs($usuario)->get(route('advogados.index'))->assertOk()->assertSee('Dra. Ana Souza');
        }
    }

    // ---------------------------------------------------------------- advogados

    public function test_advogado_so_precisa_do_nome(): void
    {
        $this->actingAs($this->moderador)->post(route('advogados.store'), ['nome' => 'Dr. Carlos', 'ativo' => '1'])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('advogados', ['nome' => 'Dr. Carlos', 'oab' => null, 'ativo' => true]);
    }

    public function test_advogado_com_atendimento_nao_e_excluido_so_desativado(): void
    {
        $this->atendimento();

        $this->actingAs($this->moderador)->delete(route('advogados.destroy', $this->advogado))->assertSessionHas('error');
        $this->assertModelExists($this->advogado);

        $this->actingAs($this->moderador)->put(route('advogados.update', $this->advogado), ['nome' => 'Dra. Ana Souza'])
            ->assertRedirect(route('advogados.index'));
        $this->assertFalse($this->advogado->refresh()->ativo);
    }

    public function test_advogado_inativo_nao_aparece_nem_aceita_marcacao(): void
    {
        $this->advogado->update(['ativo' => false]);

        $this->actingAs($this->moderador)->get(route('atendimentos.create', ['associado' => $this->associado->id]))
            ->assertOk()->assertDontSee('Dra. Ana Souza')->assertSee('Nenhum advogado ativo');

        $this->marcar()->assertSessionHasErrors('advogado_id');
        $this->assertSame(0, Atendimento::count());
    }

    // ---------------------------------------------------------------- marcar

    public function test_busca_o_associado_por_nome_cpf_ou_matricula(): void
    {
        foreach (['Fulano', '529.982', '123456'] as $busca) {
            $this->actingAs($this->moderador)->get(route('atendimentos.create', ['busca' => $busca]))
                ->assertOk()->assertSee('Fulano de Tal')->assertSee('529.982.247-25');
        }
    }

    public function test_marca_para_o_titular_com_sede_como_local_padrao(): void
    {
        $this->marcar()->assertRedirect();

        $atendimento = Atendimento::firstOrFail();
        $this->assertSame(Atendimento::ABERTO, $atendimento->status);
        $this->assertSame('Sede', $atendimento->local);
        $this->assertNull($atendimento->dependente_nome);
        $this->assertSame($this->moderador->id, $atendimento->criado_por);
    }

    public function test_marca_para_dependente_e_exige_o_nome(): void
    {
        $this->marcar(['para' => 'dependente'])->assertSessionHasErrors('dependente_nome');

        $this->marcar(['para' => 'dependente', 'dependente_nome' => 'Joãozinho', 'dependente_parentesco' => 'Filho(a)'])
            ->assertRedirect();

        $this->assertSame('Joãozinho', Atendimento::firstOrFail()->dependente_nome);
    }

    public function test_dados_de_dependente_sao_ignorados_quando_e_para_o_titular(): void
    {
        $this->marcar(['para' => 'associado', 'dependente_nome' => 'Sobrou no formulário']);

        $this->assertNull(Atendimento::firstOrFail()->dependente_nome);
    }

    public function test_online_guarda_o_link_e_nao_o_local(): void
    {
        $this->marcar(['modalidade' => 'online', 'local' => 'Sede', 'link' => 'https://meet.google.com/abc-defg-hij']);

        $atendimento = Atendimento::firstOrFail();
        $this->assertNull($atendimento->local);
        $this->assertSame('https://meet.google.com/abc-defg-hij', $atendimento->link);

        $this->marcar(['modalidade' => 'online', 'link' => 'javascript:alert(1)', 'data_hora' => '2026-12-16 14:00'])
            ->assertSessionHasErrors('link');
    }

    public function test_nao_marca_no_passado(): void
    {
        $this->marcar(['data_hora' => '2026-12-14 09:00'])->assertSessionHasErrors('data_hora');
        $this->assertSame(0, Atendimento::count());
    }

    public function test_associado_precisa_estar_cadastrado(): void
    {
        $this->marcar(['associado_id' => 999])->assertSessionHasErrors('associado_id');
    }

    // ---------------------------------------------------------------- conflito de horário

    public function test_conflito_avisa_e_marcar_mesmo_assim_grava(): void
    {
        $this->atendimento(['data_hora' => '2026-12-15 14:00']);

        $this->marcar(['data_hora' => '2026-12-15 14:20'])
            ->assertSessionHas('conflitos', ['15/12/2026 14:00 — Fulano de Tal']);
        $this->assertSame(1, Atendimento::count());

        $this->marcar(['data_hora' => '2026-12-15 14:20', 'confirmar_conflito' => '1'])->assertSessionHas('success');
        $this->assertSame(2, Atendimento::count());
    }

    public function test_sem_conflito_com_30_minutos_outro_advogado_ou_cancelado(): void
    {
        $this->atendimento(['data_hora' => '2026-12-15 14:00']);
        $this->atendimento(['data_hora' => '2026-12-15 16:00', 'status' => Atendimento::CANCELADO]);
        $outro = Advogado::create(['nome' => 'Dr. Outro']);

        $this->marcar(['data_hora' => '2026-12-15 14:30'])->assertSessionMissing('conflitos');
        $this->marcar(['data_hora' => '2026-12-15 13:30'])->assertSessionMissing('conflitos');
        $this->marcar(['data_hora' => '2026-12-15 14:00', 'advogado_id' => $outro->id])->assertSessionMissing('conflitos');
        $this->marcar(['data_hora' => '2026-12-15 16:00'])->assertSessionMissing('conflitos');

        $this->assertSame(6, Atendimento::count());
    }

    // ---------------------------------------------------------------- remarcar, editar e cancelar

    public function test_remarcar_guarda_o_historico(): void
    {
        $atendimento = $this->atendimento(['data_hora' => '2026-12-15 14:00']);
        $outro = Advogado::create(['nome' => 'Dr. Outro']);

        $this->actingAs($this->moderador)->put(route('atendimentos.remarcar', $atendimento), [
            'advogado_id' => $outro->id,
            'data_hora' => '2026-12-17 09:00',
        ])->assertSessionHas('success');

        $atendimento->refresh();
        $this->assertSame('2026-12-17 09:00', $atendimento->data_hora->format('Y-m-d H:i'));
        $this->assertSame($outro->id, $atendimento->advogado_id);

        $remarcacao = $atendimento->remarcacoes()->firstOrFail();
        $this->assertSame('2026-12-15 14:00', $remarcacao->data_hora_anterior->format('Y-m-d H:i'));
        $this->assertSame($this->advogado->id, $remarcacao->advogado_anterior_id);
        $this->assertSame($this->moderador->id, $remarcacao->user_id);

        $this->actingAs($this->moderador)->get(route('atendimentos.show', $atendimento))
            ->assertSee('Remarcações')->assertSee('15/12/2026 14:00');
    }

    public function test_remarcar_confere_conflito_mas_ignora_o_proprio_atendimento(): void
    {
        $atendimento = $this->atendimento(['data_hora' => '2026-12-15 14:00']);
        $this->atendimento(['data_hora' => '2026-12-15 16:00']);

        // Mudar 10 minutos o próprio horário não é conflito com ele mesmo
        $this->actingAs($this->moderador)->put(route('atendimentos.remarcar', $atendimento), [
            'advogado_id' => $this->advogado->id, 'data_hora' => '2026-12-15 14:10',
        ])->assertSessionHas('success');

        $this->actingAs($this->moderador)->put(route('atendimentos.remarcar', $atendimento), [
            'advogado_id' => $this->advogado->id, 'data_hora' => '2026-12-15 16:15',
        ])->assertSessionHas('conflitos');

        $this->assertSame('14:10', $atendimento->refresh()->data_hora->format('H:i'));
    }

    public function test_editar_detalhes_para_mandar_o_link_depois(): void
    {
        $atendimento = $this->atendimento(['modalidade' => 'online', 'local' => null]);

        $this->actingAs($this->moderador)->put(route('atendimentos.update', $atendimento), [
            'modalidade' => 'online',
            'link' => 'https://meet.google.com/xyz',
            'assunto' => 'Assunto do atendimento',
        ])->assertSessionHas('success');

        $this->assertSame('https://meet.google.com/xyz', $atendimento->refresh()->link);
    }

    public function test_cancelar_exige_motivo_e_so_aberto(): void
    {
        $atendimento = $this->atendimento();

        $this->actingAs($this->moderador)->post(route('atendimentos.cancelar', $atendimento), [])
            ->assertSessionHasErrors('motivo_cancelamento');

        $this->actingAs($this->moderador)->post(route('atendimentos.cancelar', $atendimento), [
            'motivo_cancelamento' => 'Associado avisou que não poderá vir.',
        ])->assertSessionHas('success');

        $atendimento->refresh();
        $this->assertSame(Atendimento::CANCELADO, $atendimento->status);
        $this->assertSame($this->moderador->id, $atendimento->fechado_por);

        // Encerrado: não remarca, não edita, não cancela de novo
        $this->actingAs($this->moderador)->put(route('atendimentos.remarcar', $atendimento), [
            'advogado_id' => $this->advogado->id, 'data_hora' => '2026-12-20 10:00',
        ])->assertSessionHas('error', 'Só atendimento aberto pode ser remarcado.');
        $this->actingAs($this->moderador)->post(route('atendimentos.cancelar', $atendimento), [
            'motivo_cancelamento' => 'De novo, por engano.',
        ])->assertSessionHas('error');
        $this->actingAs($this->moderador)->put(route('atendimentos.update', $atendimento), [
            'modalidade' => 'presencial', 'assunto' => 'Outro',
        ])->assertSessionHas('error');

        $this->assertSame('Assunto do atendimento', $atendimento->refresh()->assunto);
    }

    // ---------------------------------------------------------------- concluído e faltou

    public function test_concluido_e_faltou_so_a_partir_do_horario(): void
    {
        $atendimento = $this->atendimento(['data_hora' => '2026-12-14 11:00']);

        $this->actingAs($this->moderador)->post(route('atendimentos.faltou', $atendimento))
            ->assertSessionHas('error', 'Só é possível registrar concluído ou faltou a partir do horário marcado.');
        $this->actingAs($this->moderador)->post(route('atendimentos.concluir', $atendimento))->assertSessionHas('error');

        $this->travelTo(Carbon::parse('2026-12-14 11:00'));

        $this->actingAs($this->moderador)->post(route('atendimentos.concluir', $atendimento), [
            'resumo' => 'Orientado a juntar contracheques.',
        ])->assertSessionHas('success');

        $atendimento->refresh();
        $this->assertSame(Atendimento::CONCLUIDO, $atendimento->status);
        $this->assertSame('Orientado a juntar contracheques.', $atendimento->resumo);
    }

    public function test_encerrado_nao_reabre_nem_muda_de_status(): void
    {
        $atendimento = $this->atendimento(['data_hora' => '2026-12-14 09:00']);

        $this->actingAs($this->moderador)->post(route('atendimentos.faltou', $atendimento))->assertSessionHas('success');
        $this->actingAs($this->moderador)->post(route('atendimentos.concluir', $atendimento))->assertSessionHas('error');

        $this->assertSame(Atendimento::FALTOU, $atendimento->refresh()->status);
    }

    public function test_agenda_destaca_os_pendentes_de_fechar(): void
    {
        $this->atendimento(['data_hora' => '2026-12-13 09:00']);

        $this->actingAs($this->moderador)->get(route('atendimentos.index'))
            ->assertOk()->assertSee('Pendentes de fechar (1)');
    }

    // ---------------------------------------------------------------- painel do associado

    public function test_associado_ve_os_proprios_e_dos_dependentes_com_assunto_sem_resumo(): void
    {
        $login = $this->usuario('associado', ['associado_id' => $this->associado->id]);

        $this->atendimento([
            'data_hora' => '2026-12-15 14:00',
            'modalidade' => 'online', 'local' => null, 'link' => 'https://meet.google.com/abc',
        ]);
        $this->atendimento([
            'data_hora' => '2026-12-16 09:00',
            'dependente_nome' => 'Joãozinho', 'dependente_parentesco' => 'Filho(a)',
            'assunto' => 'Pensão do filho',
        ]);
        $this->atendimento([
            'data_hora' => '2026-12-01 09:00', 'status' => Atendimento::CONCLUIDO,
            'resumo' => 'ANOTACAO SIGILOSA DA DIRETORIA',
        ]);

        $outro = Associado::forceCreate(['nome' => 'Outro Associado', 'cpf' => '11144477735']);
        $this->atendimento(['associado_id' => $outro->id, 'assunto' => 'ASSUNTO DE OUTRO ASSOCIADO']);

        $this->actingAs($login)->get('/dashboard')
            ->assertOk()
            ->assertSee('Meus atendimentos')
            ->assertSee('15/12/2026 às 14:00')
            ->assertSee('Dra. Ana Souza')
            ->assertSee('https://meet.google.com/abc')
            ->assertSee('Joãozinho')
            ->assertSee('Pensão do filho')
            ->assertSee('Concluído')
            ->assertDontSee('ANOTACAO SIGILOSA DA DIRETORIA')
            ->assertDontSee('ASSUNTO DE OUTRO ASSOCIADO');
    }

    public function test_cancelado_aparece_com_o_motivo_no_painel(): void
    {
        $login = $this->usuario('associado', ['associado_id' => $this->associado->id]);
        $this->atendimento(['status' => Atendimento::CANCELADO, 'motivo_cancelamento' => 'Advogado em audiência']);

        $this->actingAs($login)->get('/dashboard')->assertOk()->assertSee('Cancelado')->assertSee('Advogado em audiência');
    }

    public function test_resumo_nao_sai_quando_o_model_vira_json(): void
    {
        $atendimento = $this->atendimento(['resumo' => 'Sigiloso']);

        $this->assertArrayNotHasKey('resumo', $atendimento->toArray());
    }

    public function test_ficha_do_associado_mostra_atendimentos_e_botao_de_agendar(): void
    {
        $this->atendimento(['dependente_nome' => 'Joãozinho']);

        $this->actingAs($this->moderador)->get(route('associado.show', $this->associado->id))
            ->assertOk()
            ->assertSee('Atendimentos com advogado')
            ->assertSee('Joãozinho (dependente)')
            ->assertSee(route('atendimentos.create', ['associado' => $this->associado->id]), false);
    }
}
