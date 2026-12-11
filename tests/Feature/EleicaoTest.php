<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\Eleicao;
use App\Models\EleicaoCandidato;
use App\Models\EleicaoVoto;
use App\Models\Situacao;
use App\Models\User;
use App\Services\EleicaoService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Eleição oficial com voto secreto: lista congelada, voto único, prazo,
 * segredo do voto, apuração com conferência e código de verificação.
 */
class EleicaoTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Situacao $ativo;
    private Situacao $pensionista;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');

        $this->ativo = Situacao::create(['nome' => 'Ativo']);
        $this->pensionista = Situacao::create(['nome' => 'Pensionista']);
    }

    private function associado(string $nome, ?Situacao $situacao = null, bool $comLogin = true): User|Associado
    {
        $associado = Associado::forceCreate(['nome' => $nome, 'cpf' => (string) random_int(10000000000, 99999999999)]);
        $associado->situacoes()->attach(($situacao ?? $this->ativo)->id);

        if (!$comLogin) {
            return $associado;
        }

        $usuario = User::factory()->create(['associado_id' => $associado->id, 'password' => bcrypt('senha-do-eleitor')]);
        $usuario->assignRole('associado');

        return $usuario;
    }

    /** Eleição em rascunho, de agora até amanhã, para a situação Ativo, com dois candidatos */
    private function eleicao(): Eleicao
    {
        $eleicao = new Eleicao([
            'titulo' => 'Eleição para Presidente',
            'cargo' => 'Presidente',
            'inicio' => now()->subMinute(),
            'fim' => now()->addDay(),
        ]);
        $eleicao->criada_por = $this->admin->id;
        $eleicao->save();
        $eleicao->situacoes()->attach($this->ativo->id);
        $eleicao->candidatos()->create(['nome' => 'Maria Pereira']);
        $eleicao->candidatos()->create(['nome' => 'João Silva']);

        return $eleicao;
    }

    private function aberta(): Eleicao
    {
        $eleicao = $this->eleicao();
        app(EleicaoService::class)->abrir($eleicao, $this->admin);

        return $eleicao->refresh();
    }

    private function candidato(Eleicao $eleicao, string $nome): EleicaoCandidato
    {
        return $eleicao->candidatos()->where('nome', $nome)->firstOrFail();
    }

    private function votar(User $eleitor, Eleicao $eleicao, EleicaoCandidato $candidato, string $senha = 'senha-do-eleitor')
    {
        return $this->actingAs($eleitor)->post(route('votacao.votar', $eleicao), [
            'candidato_id' => $candidato->id,
            'password' => $senha,
        ]);
    }

    // ---------------------------------------------------------------- gestão (diretoria)

    public function test_admin_cria_eleicao_em_rascunho_com_registro(): void
    {
        $this->actingAs($this->admin)->get(route('eleicoes.create'))->assertOk()->assertSee('Pensionista');

        $this->actingAs($this->admin)->post(route('eleicoes.store'), [
            'titulo' => 'Eleição 2027',
            'cargo' => 'Presidente',
            'inicio' => now()->addDay()->format('Y-m-d H:i'),
            'fim' => now()->addDays(2)->format('Y-m-d H:i'),
            'situacoes' => [$this->ativo->id],
        ])->assertRedirect();

        $eleicao = Eleicao::firstOrFail();
        $this->assertTrue($eleicao->emRascunho());
        $this->assertSame([$this->ativo->id], $eleicao->situacoes->pluck('id')->all());
        $this->assertSame('criacao', $eleicao->registros()->first()->acao);

        $this->actingAs($this->admin)->get(route('eleicoes.index'))->assertOk()->assertSee('Eleição 2027')->assertSee('Rascunho');
        $this->actingAs($this->admin)->get(route('eleicoes.show', $eleicao))->assertOk()->assertSee('Abrir eleição');
    }

    public function test_associado_e_moderador_nao_acessam_a_gestao(): void
    {
        $eleicao = $this->eleicao();
        $moderador = User::factory()->create();
        $moderador->assignRole('moderador');

        // Sem o perfil exigido, o projeto manda de volta para a página inicial (bootstrap/app.php)
        foreach ([$this->associado('Fulano'), $moderador] as $usuario) {
            $this->actingAs($usuario)->get(route('eleicoes.index'))->assertRedirect(route('index'));
            $this->actingAs($usuario)->get(route('eleicoes.show', $eleicao))->assertRedirect(route('index'));
            $this->actingAs($usuario)->post(route('eleicoes.abrir', $eleicao))->assertRedirect(route('index'));
        }

        $this->assertTrue($eleicao->refresh()->emRascunho());
    }

    public function test_candidato_com_foto_vai_para_o_bucket_de_midia(): void
    {
        $eleicao = $this->eleicao();

        $this->actingAs($this->admin)->post(route('eleicoes.candidatos.store', $eleicao), [
            'nome' => 'Carlos Lima',
            'foto' => UploadedFile::fake()->image('carlos.jpg', 300, 300),
        ])->assertSessionHas('success');

        $foto = $this->candidato($eleicao, 'Carlos Lima')->foto;
        Storage::disk('midia')->assertExists($foto->path);

        // Remover o candidato apaga a foto do bucket
        $this->actingAs($this->admin)->delete(route('eleicoes.candidatos.destroy', [$eleicao, $this->candidato($eleicao, 'Carlos Lima')]));
        Storage::disk('midia')->assertMissing($foto->path);
    }

    public function test_tela_de_rascunho_avisa_eleitores_sem_login(): void
    {
        $eleicao = $this->eleicao();
        $this->associado('Com Login');
        $this->associado('Sem Login Nenhum', comLogin: false);

        $this->actingAs($this->admin)->get(route('eleicoes.show', $eleicao))
            ->assertOk()
            ->assertSee('não têm login no sistema')
            ->assertSee('Sem Login Nenhum');
    }

    public function test_abrir_congela_a_lista_e_registra_a_zeresima(): void
    {
        $this->associado('Ativo Um');
        $this->associado('Ativo Dois');
        $this->associado('Pensionista', $this->pensionista);

        $eleicao = $this->aberta();

        $this->assertSame(Eleicao::ABERTA, $eleicao->status);
        $this->assertSame(['Ativo Dois', 'Ativo Um'], $eleicao->eleitores->pluck('nome')->all());
        $this->assertStringContainsString('Zerésima: 0 votos na urna', $eleicao->registros()->where('acao', 'abertura')->value('detalhes'));

        // Quem vira Ativo depois da abertura não entra na lista
        $this->associado('Chegou Depois');
        $this->assertSame(2, $eleicao->eleitores()->count());
    }

    public function test_depois_de_aberta_nao_edita_nem_exclui(): void
    {
        $this->associado('Eleitor');
        $eleicao = $this->aberta();

        $this->actingAs($this->admin)->put(route('eleicoes.update', $eleicao), [
            'titulo' => 'Outro título',
            'cargo' => 'Presidente',
            'inicio' => now()->format('Y-m-d H:i'),
            'fim' => now()->addDay()->format('Y-m-d H:i'),
            'situacoes' => [$this->ativo->id, $this->pensionista->id],
        ])->assertSessionHas('error');

        $this->actingAs($this->admin)->post(route('eleicoes.candidatos.store', $eleicao), ['nome' => 'Intruso'])
            ->assertSessionHas('error');
        $this->actingAs($this->admin)->delete(route('eleicoes.destroy', $eleicao))->assertSessionHas('error');

        $this->assertSame('Eleição para Presidente', $eleicao->refresh()->titulo);
        $this->assertSame(2, $eleicao->candidatos()->count());
    }

    public function test_nao_abre_sem_eleitores(): void
    {
        $eleicao = $this->eleicao();

        $this->actingAs($this->admin)->post(route('eleicoes.abrir', $eleicao))
            ->assertSessionHas('error', 'Nenhum associado tem as situações marcadas. Não há eleitores.');

        $this->assertTrue($eleicao->refresh()->emRascunho());
        $this->assertSame(0, $eleicao->eleitores()->count());
    }

    // ---------------------------------------------------------------- voto

    public function test_eleitor_vota_e_ve_o_comprovante_sem_o_candidato(): void
    {
        $eleitor = $this->associado('Pedro Eleitor');
        $eleicao = $this->aberta();

        $this->actingAs($eleitor)->get(route('votacao.show', $eleicao))
            ->assertOk()->assertSee('Maria Pereira')->assertSee('João Silva');

        $maria = $this->candidato($eleicao, 'Maria Pereira');

        $this->actingAs($eleitor)->get(route('votacao.confirmar', [$eleicao, 'candidato' => $maria->id]))
            ->assertOk()->assertSee('não pode ser alterado');

        $this->votar($eleitor, $eleicao, $maria)->assertSessionHas('success');

        $this->assertSame(1, $eleicao->votos()->where('candidato_id', $maria->id)->count());
        $this->assertNotNull($eleicao->eleitores()->first()->votou_em);

        $this->actingAs($eleitor)->get(route('votacao.show', $eleicao))
            ->assertOk()
            ->assertSee('Voto registrado')
            ->assertDontSee('Maria Pereira');
    }

    public function test_nao_vota_duas_vezes(): void
    {
        $eleitor = $this->associado('Pedro Eleitor');
        $eleicao = $this->aberta();

        $this->votar($eleitor, $eleicao, $this->candidato($eleicao, 'Maria Pereira'));
        $this->votar($eleitor, $eleicao, $this->candidato($eleicao, 'João Silva'))
            ->assertSessionHas('error', 'Você já votou nesta eleição.');

        $this->assertSame(1, $eleicao->votos()->count());
    }

    public function test_senha_errada_nao_registra_voto(): void
    {
        $eleitor = $this->associado('Pedro Eleitor');
        $eleicao = $this->aberta();

        $this->votar($eleitor, $eleicao, $this->candidato($eleicao, 'Maria Pereira'), 'senha-errada')
            ->assertSessionHasErrors('password');

        $this->assertSame(0, $eleicao->votos()->count());
        $this->assertNull($eleicao->eleitores()->first()->votou_em);
    }

    public function test_quem_nao_esta_na_lista_nao_vota(): void
    {
        $this->associado('Eleitor');
        $eleicao = $this->aberta();
        $depois = $this->associado('Chegou Depois');
        $pensionista = $this->associado('Pensionista', $this->pensionista);

        foreach ([$depois, $pensionista] as $usuario) {
            $this->actingAs($usuario)->get(route('votacao.show', $eleicao))->assertNotFound();
            $this->votar($usuario, $eleicao, $this->candidato($eleicao, 'Maria Pereira'))->assertNotFound();
        }

        $this->assertSame(0, $eleicao->votos()->count());
    }

    public function test_nao_vota_antes_do_inicio_nem_depois_do_fim(): void
    {
        $eleitor = $this->associado('Pedro Eleitor');
        $eleicao = $this->eleicao();
        $eleicao->update(['inicio' => now()->addHour(), 'fim' => now()->addHours(5)]);
        app(EleicaoService::class)->abrir($eleicao, $this->admin);

        $this->votar($eleitor, $eleicao, $this->candidato($eleicao, 'Maria Pereira'))
            ->assertSessionHas('error', 'Esta eleição não está recebendo votos agora.');

        $this->travel(6)->hours();

        $this->votar($eleitor, $eleicao, $this->candidato($eleicao, 'Maria Pereira'))
            ->assertSessionHas('error', 'Esta eleição não está recebendo votos agora.');

        $this->assertSame(0, $eleicao->votos()->count());
    }

    public function test_nao_vota_em_candidato_de_outra_eleicao(): void
    {
        $eleitor = $this->associado('Pedro Eleitor');
        $eleicao = $this->aberta();
        $outra = $this->eleicao();

        $this->votar($eleitor, $eleicao, $this->candidato($outra, 'Maria Pereira'))
            ->assertSessionHas('error', 'Candidato inválido.');

        $this->assertSame(0, EleicaoVoto::count());
    }

    // ---------------------------------------------------------------- segredo do voto

    public function test_a_urna_nao_tem_como_ligar_o_voto_ao_eleitor(): void
    {
        // Se alguém acrescentar uma destas colunas, o voto deixa de ser secreto
        $this->assertSame(
            ['candidato_id', 'eleicao_id', 'id'],
            collect(Schema::getColumnListing('eleicao_votos'))->sort()->values()->all()
        );
    }

    public function test_ids_dos_votos_sao_aleatorios_e_nao_seguem_a_ordem(): void
    {
        $eleicao = $this->aberta_com_eleitores(30);
        $maria = $this->candidato($eleicao, 'Maria Pereira');

        $ids = collect(range(1, 30))->map(function () use ($eleicao, $maria) {
            $voto = new EleicaoVoto(['candidato_id' => $maria->id]);
            $voto->eleicao_id = $eleicao->id;
            $voto->save();

            return $voto->id;
        });

        // UUID v4 (o "4" na versão) e fora de ordem: a ordem do banco não revela a ordem dos votos
        $ids->each(fn ($id) => $this->assertSame('4', $id[14]));
        $this->assertNotSame($ids->all(), $ids->sort()->values()->all());
    }

    public function test_diretoria_nao_ve_parcial_durante_a_votacao(): void
    {
        $eleitor = $this->associado('Pedro Eleitor');
        $this->associado('Ana Eleitora');
        $eleicao = $this->aberta();
        $this->votar($eleitor, $eleicao, $this->candidato($eleicao, 'Maria Pereira'));

        $this->actingAs($this->admin)->get(route('eleicoes.show', $eleicao))
            ->assertOk()
            ->assertSee('1</strong> de 2 eleitores votaram', false)
            ->assertSee('só aparecem depois da apuração')
            ->assertDontSee('voto(s)');

        $this->actingAs($this->admin)->get(route('eleicoes.ata', $eleicao))->assertRedirect(route('eleicoes.show', $eleicao));
    }

    // ---------------------------------------------------------------- apuração

    public function test_apuracao_so_depois_do_fim(): void
    {
        $this->associado('Eleitor');
        $eleicao = $this->aberta();

        $this->actingAs($this->admin)->post(route('eleicoes.apurar', $eleicao))
            ->assertSessionHas('error', 'A apuração só pode ser feita depois do fim da votação.');

        $this->assertFalse($eleicao->refresh()->apurada());
    }

    public function test_apuracao_conta_os_votos_e_gera_ata_verificavel(): void
    {
        $pedro = $this->associado('Pedro');
        $ana = $this->associado('Ana');
        $jose = $this->associado('José');
        $this->associado('Abstencionista');
        $eleicao = $this->aberta();

        $maria = $this->candidato($eleicao, 'Maria Pereira');
        $joao = $this->candidato($eleicao, 'João Silva');
        $this->votar($pedro, $eleicao, $maria);
        $this->votar($ana, $eleicao, $maria);
        $this->votar($jose, $eleicao, $joao);

        $this->travel(2)->days();
        $this->actingAs($this->admin)->post(route('eleicoes.apurar', $eleicao))->assertSessionHas('success');

        $eleicao->refresh();
        $this->assertTrue($eleicao->apurada());
        $this->assertSame(4, $eleicao->resultado['eleitores']);
        $this->assertSame(3, $eleicao->resultado['votantes']);
        $this->assertSame(1, $eleicao->resultado['abstencoes']);
        $this->assertSame(
            [['Maria Pereira', 2], ['João Silva', 1]],
            collect($eleicao->resultado['candidatos'])->map(fn ($c) => [$c['nome'], $c['votos']])->all()
        );
        $this->assertSame(64, strlen($eleicao->hash_apuracao));
        $this->assertTrue(app(EleicaoService::class)->integra($eleicao));

        $resposta = $this->actingAs($this->admin)->get(route('eleicoes.ata', $eleicao))
            ->assertOk()
            ->assertSee($eleicao->hash_apuracao);

        // Na ata, a lista de votantes tem quem votou e não tem quem se absteve
        $ata = $resposta->getContent();
        $votantes = substr($ata, strpos($ata, 'Lista de votantes'));
        $this->assertStringContainsString('Pedro', $votantes);
        $this->assertStringNotContainsString('Abstencionista', $votantes);

        // Associado vê o resultado no painel da votação
        $this->actingAs($pedro)->get(route('votacao.show', $eleicao))
            ->assertOk()->assertSee('Maria Pereira')->assertSee('2 voto(s)');
    }

    public function test_voto_incluido_no_banco_depois_da_apuracao_e_detectado(): void
    {
        $pedro = $this->associado('Pedro');
        $eleicao = $this->aberta();
        $this->votar($pedro, $eleicao, $this->candidato($eleicao, 'Maria Pereira'));
        $this->travel(2)->days();
        app(EleicaoService::class)->apurar($eleicao, $this->admin);

        // Alguém com acesso ao banco coloca um voto a mais na urna
        DB::table('eleicao_votos')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'eleicao_id' => $eleicao->id,
            'candidato_id' => $this->candidato($eleicao, 'João Silva')->id,
        ]);

        $this->assertFalse(app(EleicaoService::class)->integra($eleicao->refresh()));
        $this->actingAs($this->admin)->get(route('eleicoes.show', $eleicao))
            ->assertSee('a urna não bate com o resultado apurado');
    }

    public function test_divergencia_bloqueia_a_apuracao_e_fica_registrada(): void
    {
        $this->associado('Pedro');
        $eleicao = $this->aberta();

        // Voto sem eleitor marcado como votante
        DB::table('eleicao_votos')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'eleicao_id' => $eleicao->id,
            'candidato_id' => $this->candidato($eleicao, 'Maria Pereira')->id,
        ]);

        $this->travel(2)->days();
        $this->actingAs($this->admin)->post(route('eleicoes.apurar', $eleicao))
            ->assertSessionHas('error', 'Divergência entre votos e votantes. A apuração foi bloqueada e registrada.');

        $this->assertFalse($eleicao->refresh()->apurada());
        $this->assertSame(1, $eleicao->registros()->where('acao', 'divergencia')->count());
    }

    // ---------------------------------------------------------------- cancelamento

    private function cancelar(Eleicao $eleicao, string $motivo = 'Eleição aberta com a data de fim errada.', string $senha = 'password')
    {
        return $this->actingAs($this->admin)->post(route('eleicoes.cancelar', $eleicao), [
            'motivo' => $motivo,
            'password' => $senha,
        ]);
    }

    public function test_cancelar_para_os_votos_e_nao_apaga_nada(): void
    {
        $pedro = $this->associado('Pedro');
        $ana = $this->associado('Ana');
        $eleicao = $this->aberta();
        $this->votar($pedro, $eleicao, $this->candidato($eleicao, 'Maria Pereira'));

        $this->cancelar($eleicao)->assertSessionHas('success');

        $eleicao->refresh();
        $this->assertTrue($eleicao->cancelada());
        $this->assertFalse($eleicao->anulada());
        $this->assertSame($this->admin->id, $eleicao->cancelada_por);

        // Nada foi apagado
        $this->assertSame(1, $eleicao->votos()->count());
        $this->assertSame(2, $eleicao->eleitores()->count());
        $this->assertSame(2, $eleicao->candidatos()->count());

        // E não recebe mais votos
        $this->votar($ana, $eleicao, $this->candidato($eleicao, 'João Silva'))
            ->assertSessionHas('error', 'Esta eleição não está recebendo votos agora.');
        $this->assertSame(1, $eleicao->votos()->count());

        $registro = $eleicao->registros()->where('acao', 'cancelamento')->value('detalhes');
        $this->assertStringContainsString('Votantes até o cancelamento: 1 de 2', $registro);
        $this->assertStringContainsString('data de fim errada', $registro);
    }

    public function test_cancelada_antes_da_apuracao_nunca_mostra_a_contagem(): void
    {
        $pedro = $this->associado('Pedro');
        $eleicao = $this->aberta();
        $this->votar($pedro, $eleicao, $this->candidato($eleicao, 'Maria Pereira'));
        $this->cancelar($eleicao);

        $this->travel(2)->days();

        // Não dá mais para apurar
        $this->actingAs($this->admin)->post(route('eleicoes.apurar', $eleicao))->assertSessionHas('error');
        $this->assertNull($eleicao->refresh()->resultado);

        // Nenhuma tela mostra votos por candidato
        $this->actingAs($this->admin)->get(route('eleicoes.show', $eleicao))
            ->assertOk()->assertSee('Os votos não foram contados')->assertDontSee('voto(s)');

        $this->actingAs($this->admin)->get(route('eleicoes.ata', $eleicao))
            ->assertOk()->assertSee('ATA DE CANCELAMENTO')->assertSee('Não contados')->assertDontSee('voto(s)');

        $this->actingAs($pedro)->get(route('votacao.show', $eleicao))
            ->assertOk()->assertSee('Eleição cancelada')->assertSee('data de fim errada')->assertDontSee('voto(s)');
    }

    public function test_anular_depois_da_apuracao_mantem_o_resultado_marcado(): void
    {
        $pedro = $this->associado('Pedro');
        $eleicao = $this->aberta();
        $this->votar($pedro, $eleicao, $this->candidato($eleicao, 'Maria Pereira'));
        $this->travel(2)->days();
        app(EleicaoService::class)->apurar($eleicao, $this->admin);

        $this->cancelar($eleicao, 'Anulada por decisão da comissão eleitoral.')->assertSessionHas('success');

        $eleicao->refresh();
        $this->assertTrue($eleicao->anulada());
        $this->assertSame(1, $eleicao->resultado['votantes']);
        $this->assertTrue(app(EleicaoService::class)->integra($eleicao));
        $this->assertSame(1, $eleicao->registros()->where('acao', 'anulacao')->count());

        $this->actingAs($this->admin)->get(route('eleicoes.ata', $eleicao))
            ->assertOk()->assertSee('ELEIÇÃO ANULADA')->assertSee('Votos por candidato')->assertSee($eleicao->hash_apuracao);

        $this->actingAs($pedro)->get(route('votacao.show', $eleicao))
            ->assertOk()->assertSee('ANULADO')->assertSee('decisão da comissão');
    }

    public function test_cancelamento_exige_motivo_e_senha(): void
    {
        $this->associado('Pedro');
        $eleicao = $this->aberta();

        $this->cancelar($eleicao, 'curto')->assertSessionHasErrors('motivo');
        $this->cancelar($eleicao, senha: 'senha-errada')->assertSessionHasErrors('password');

        $this->assertSame(Eleicao::ABERTA, $eleicao->refresh()->status);
    }

    public function test_nao_cancela_rascunho_nem_cancela_duas_vezes(): void
    {
        $rascunho = $this->eleicao();
        $this->cancelar($rascunho)->assertSessionHas('error', 'Eleição em rascunho não é cancelada: exclua o rascunho.');
        $this->assertTrue($rascunho->refresh()->emRascunho());

        $this->associado('Pedro');
        $eleicao = $this->aberta();
        $this->cancelar($eleicao);
        $this->cancelar($eleicao)->assertSessionHas('error', 'Esta eleição já foi cancelada.');
        $this->assertSame(1, $eleicao->registros()->where('acao', 'cancelamento')->count());
    }

    public function test_so_admin_cancela(): void
    {
        $eleitor = $this->associado('Pedro');
        $eleicao = $this->aberta();

        $this->actingAs($eleitor)->post(route('eleicoes.cancelar', $eleicao), [
            'motivo' => 'Tentativa de cancelar sem ser admin.',
            'password' => 'senha-do-eleitor',
        ])->assertRedirect(route('index'));

        $this->assertSame(Eleicao::ABERTA, $eleicao->refresh()->status);
    }

    public function test_cancelada_aparece_no_painel_do_eleitor(): void
    {
        $pedro = $this->associado('Pedro');
        $eleicao = $this->aberta();
        $this->cancelar($eleicao);

        $this->actingAs($pedro)->get('/dashboard')
            ->assertOk()->assertSee('Eleição cancelada')->assertSee('data de fim errada')->assertDontSee('>Votar<', false);
    }

    // ---------------------------------------------------------------- painel

    public function test_card_no_painel_do_associado(): void
    {
        $eleitor = $this->associado('Pedro Eleitor');
        $eleicao = $this->aberta();

        $this->actingAs($eleitor)->get('/dashboard')
            ->assertOk()->assertSee('Eleição para Presidente')->assertSee(route('votacao.show', $eleicao));

        $this->votar($eleitor, $eleicao, $this->candidato($eleicao, 'Maria Pereira'));

        $this->actingAs($eleitor)->get('/dashboard')->assertOk()->assertSee('Você votou em');
    }

    public function test_rascunho_nao_aparece_para_o_associado(): void
    {
        $eleitor = $this->associado('Pedro Eleitor');
        $eleicao = $this->eleicao();

        $this->actingAs($eleitor)->get('/dashboard')->assertOk()->assertDontSee('Eleição para Presidente');
        $this->actingAs($eleitor)->get(route('votacao.show', $eleicao))->assertNotFound();
    }

    private function aberta_com_eleitores(int $quantidade): Eleicao
    {
        foreach (range(1, $quantidade) as $i) {
            $this->associado("Eleitor {$i}", comLogin: false);
        }

        return $this->aberta();
    }
}
