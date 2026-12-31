<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\Auditoria;
use App\Models\Juridico\Andamento;
use App\Models\Juridico\Caso;
use App\Models\Juridico\TipoCaso;
use App\Models\ProtocoloUnidade;
use App\Models\Reuniao\Participante;
use App\Models\Reuniao\Reuniao;
use App\Models\Reuniao\Sinal;
use App\Models\Reuniao\Voto;
use App\Models\User;
use App\Services\Juridico\CasoService;
use App\Services\Video\ReuniaoService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Reuniões por vídeo fechadas: quem pode marcar, convite de dentro e de fora (nome + CPF + código), sala de espera,
 * limite de pessoas, presença, votação, gravação só com todos de acordo, relatório e conferência por código.
 */
class ReuniaoPorVideoTest extends TestCase
{
    use RefreshDatabase;

    private User $pres;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->pres = $this->usuario(['presidente'], ['name' => 'Fulano Presidente de Souza']);
    }

    private function usuario(array $perfis, array $extra = []): User
    {
        $u = User::factory()->create($extra + ['two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('x'), 'oab' => '1234', 'oab_uf' => 'RN']);
        $u->assignRole($perfis);

        return $u;
    }

    private function marcar(User $u, array $d = []): Reuniao
    {
        $this->actingAs($u)->post(route('reunioes.store'), $d + ['titulo' => 'Reunião com os diretores das regionais', 'tipo' => 'diretoria', 'modo' => 'sistema'])
            ->assertRedirect();

        return Reuniao::latest('id')->firstOrFail();
    }

    private function caso(User $adv): Caso
    {
        return app(CasoService::class)->abrir($adv, ['tipo_id' => TipoCaso::where('categoria', 'individual')->firstOrFail()->id,
            'titulo' => 'Posse de terra – família do associado', 'associados' => [], 'responsaveis' => [$adv->id => null], 'sigiloso' => true]);
    }

    public function test_quem_pode_marcar_cada_tipo_de_reuniao(): void
    {
        $servico = app(ReuniaoService::class);
        $this->assertSame(['diretoria', 'setor', 'convenio', 'juridico'], $servico->tiposQuePodeMarcar($this->pres));

        $diretor = $this->usuario(['membro_setor']);
        $sec = ProtocoloUnidade::where('sigla', 'SEC')->firstOrFail();
        $diretor->unidadesProtocolo()->attach($sec->id);
        $this->assertSame(['setor'], $servico->tiposQuePodeMarcar($diretor));

        // Diretor só marca no próprio setor
        $outro = ProtocoloUnidade::where('id', '!=', $sec->id)->firstOrFail();
        $this->actingAs($diretor)->post(route('reunioes.store'), ['titulo' => 'X', 'tipo' => 'setor', 'unidade_id' => $outro->id, 'modo' => 'sistema'])
            ->assertSessionHas('error');
        $r = $this->marcar($diretor, ['tipo' => 'setor', 'unidade_id' => $sec->id]);
        $this->assertSame($sec->id, $r->unidade_id);
        $this->actingAs($diretor)->post(route('reunioes.store'), ['titulo' => 'X', 'tipo' => 'diretoria', 'modo' => 'sistema'])->assertSessionHas('error');

        // Associado comum não marca
        $assoc = $this->usuario(['associado']);
        $this->assertSame([], $servico->tiposQuePodeMarcar($assoc));
        $this->actingAs($assoc)->get(route('reunioes.index'))->assertForbidden();
    }

    public function test_advogado_so_marca_nos_casos_dele_e_coordenador_em_todos(): void
    {
        $adv = $this->usuario(['advogado']);
        $outroAdv = $this->usuario(['advogado']);
        $coord = $this->usuario(['advogado', 'coordenador_juridico']);
        $caso = $this->caso($adv);

        $this->actingAs($outroAdv)->post(route('reunioes.store'), ['titulo' => 'Orientação de testemunhas', 'tipo' => 'juridico', 'caso_id' => $caso->id, 'modo' => 'sistema'])
            ->assertSessionHas('error');
        $r = $this->marcar($adv, ['titulo' => 'Reunião com a família', 'tipo' => 'juridico', 'caso_id' => $caso->id]);
        $this->assertFalse($r->gravacao_permitida, 'No Jurídico a gravação vem desligada');
        $this->assertTrue(Andamento::where('caso_id', $caso->id)->where('tipo', 'reuniao')->exists(), 'Fica registrada no andamento do caso');

        $this->marcar($coord, ['titulo' => 'Conciliação', 'tipo' => 'juridico', 'caso_id' => $caso->id]);
        $this->assertFalse(app(ReuniaoService::class)->podeVer($outroAdv, $r), 'Sigilo do caso: outro advogado não vê');
        $this->actingAs($outroAdv)->get(route('reunioes.show', $r))->assertForbidden();
    }

    public function test_convidado_de_fora_entra_com_nome_cpf_e_codigo_e_aguarda_na_sala_de_espera(): void
    {
        $r = $this->marcar($this->pres);
        $this->actingAs($this->pres)->post(route('reunioes.convidar-externo', $r), ['nome' => 'João da Silva', 'cpf' => '529.982.247-25', 'telefone' => '84999990000'])
            ->assertSessionHas('success');
        $conv = Participante::where('externo', true)->firstOrFail();
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{4}-[A-Z2-9]{4}$/', $conv->codigo_convite);
        $this->assertStringContainsString($conv->codigo_convite, app(ReuniaoService::class)->textoConvite($r, $conv));

        auth()->logout();
        $this->get(route('reuniao.sala', $r->codigo))->assertOk()->assertSee('Código do convite')->assertSee('registrada');
        // Sem ciência, CPF inválido, CPF diferente do convite, código errado: não entra
        $base = ['nome' => 'João da Silva', 'cpf' => '52998224725', 'codigo' => $conv->codigo_convite, 'ciente' => '1'];
        $this->post(route('reuniao.entrar', $r->codigo), ['ciente' => null] + $base)->assertSessionHas('error');
        $this->post(route('reuniao.entrar', $r->codigo), ['cpf' => '12345678900'] + $base)->assertSessionHas('error');
        $this->post(route('reuniao.entrar', $r->codigo), ['cpf' => '11144477735'] + $base)->assertSessionHas('error');
        $this->post(route('reuniao.entrar', $r->codigo), ['codigo' => 'AAAA-BBBB'] + $base)->assertSessionHas('error');
        $this->assertTrue(Auditoria::where('evento', 'reuniao_entrada_negada')->exists());

        $this->post(route('reuniao.entrar', $r->codigo), $base)->assertRedirect(route('reuniao.sala', $r->codigo));
        $conv->refresh();
        $this->assertSame('espera', $conv->status);
        $this->assertNotNull($conv->ciente_em);
        $this->get(route('reuniao.sala', $r->codigo))->assertOk()->assertSee('sala de espera');
        $this->getJson(route('reuniao.estado', $r->codigo))->assertOk()->assertJsonPath('eu.status', 'espera')->assertJsonPath('sinais', []);
        // Na espera não manda sinal de vídeo
        $this->postJson(route('reuniao.sinal', $r->codigo), ['tipo' => 'pronto'])->assertStatus(422);

        // Quem organiza vê na sala de espera (CPF mascarado) e aceita
        $this->actingAs($this->pres)->post(route('reuniao.entrar', $r->codigo), ['ciente' => '1'])->assertRedirect();
        $this->assertSame('aberta', $r->fresh()->status);
        $this->getJson(route('reuniao.estado', $r->codigo))->assertJsonPath('espera.0.cpf', '***.982.247-**')->assertJsonPath('espera.0.cpf_confere', true);
        $this->postJson(route('reunioes.admitir', [$r, $conv]), ['acao' => 'aceitar'])->assertOk();
        $this->assertSame('admitido', $conv->fresh()->status);
    }

    public function test_convite_sem_cpf_previo_fica_preso_ao_primeiro_cpf_usado(): void
    {
        $r = $this->marcar($this->pres);
        $conv = app(ReuniaoService::class)->convidarExterno($this->pres, $r, 'Testemunha', null, null);
        $svc = app(ReuniaoService::class);
        $svc->entrarExterno($r, 'Testemunha Um', '52998224725', $conv->codigo_convite, true, null, '1.1.1.1');
        $this->expectException(\DomainException::class);
        $svc->entrarExterno($r, 'Outra pessoa', '11144477735', $conv->codigo_convite, true, null, '1.1.1.2');
    }

    public function test_usuario_do_sistema_convidado_entra_direto_e_nao_convidado_nao_entra(): void
    {
        $r = $this->marcar($this->pres);
        $a = Associado::forceCreate(['nome' => 'MARIA DAS GRAÇAS LIMA', 'cpf' => '11144477735', 'matricula' => '7654321']);
        $assoc = User::factory()->create(['associado_id' => $a->id, 'name' => 'MARIA DAS GRAÇAS LIMA', 'email' => 'maria@exemplo.com']);
        $assoc->assignRole('associado');
        $intruso = $this->usuario(['associado']);

        $this->actingAs($this->pres)->post(route('reunioes.convidar', $r), ['busca' => '111.444.777-35'])->assertSessionHas('success');
        $p = Participante::where('user_id', $assoc->id)->firstOrFail();
        $this->assertSame('11144477735', $p->cpf);
        $this->assertDatabaseHas('notificacoes', ['associado_id' => $a->id, 'titulo' => 'Convite para reunião por vídeo']);

        $this->actingAs($intruso)->post(route('reuniao.entrar', $r->codigo), ['ciente' => '1'])->assertSessionHas('error');
        $this->actingAs($intruso)->getJson(route('reuniao.estado', $r->codigo))->assertForbidden();

        $this->actingAs($this->pres)->post(route('reuniao.entrar', $r->codigo), ['ciente' => '1']);
        $this->actingAs($assoc)->post(route('reuniao.entrar', $r->codigo), ['ciente' => '1'])->assertRedirect(route('reuniao.sala', $r->codigo));
        $this->assertSame('admitido', $p->fresh()->status);
        $this->actingAs($assoc)->get(route('reuniao.sala', $r->codigo))->assertOk()->assertSee('r-grade', false)
            ->assertSee("addTransceiver('video', {direction: 'recvonly'})", false)->assertSee('r-sem-camera', false);
    }

    public function test_sinais_de_video_vao_so_para_quem_esta_na_reuniao(): void
    {
        $r = $this->marcar($this->pres);
        $u2 = $this->usuario(['moderador']);
        $u3 = $this->usuario(['moderador']);
        foreach ([$u2, $u3] as $u) {
            app(ReuniaoService::class)->convidarUsuario($this->pres, $r, $u);
        }
        foreach ([$this->pres, $u2, $u3] as $u) {
            $this->actingAs($u)->post(route('reuniao.entrar', $r->codigo), ['ciente' => '1']);
        }
        $p1 = Participante::where('user_id', $this->pres->id)->first();
        $p2 = Participante::where('user_id', $u2->id)->first();
        $this->actingAs($this->pres)->postJson(route('reuniao.sinal', $r->codigo), ['tipo' => 'oferta', 'para' => $p2->id, 'dados' => '{"sdp":"x"}'])->assertOk();
        $this->actingAs($u2)->getJson(route('reuniao.estado', $r->codigo))->assertJsonCount(1, 'sinais')->assertJsonPath('sinais.0.de_id', $p1->id)
            ->assertJsonCount(3, 'participantes');
        $this->actingAs($u3)->getJson(route('reuniao.estado', $r->codigo))->assertJsonCount(0, 'sinais');

        // Compartilhar a tela: todos os outros recebem o aviso
        $this->actingAs($this->pres)->postJson(route('reuniao.sinal', $r->codigo), ['tipo' => 'tela', 'dados' => '{"on":true}'])->assertOk();
        $this->actingAs($u3)->getJson(route('reuniao.estado', $r->codigo))->assertJsonCount(1, 'sinais')->assertJsonPath('sinais.0.tipo', 'tela');
        $this->actingAs($this->pres)->postJson(route('reuniao.sinal', $r->codigo), ['tipo' => 'outro'])->assertStatus(422);
    }

    public function test_sala_do_sistema_tem_limite_de_seis_pessoas(): void
    {
        $r = $this->marcar($this->pres);
        $this->actingAs($this->pres)->post(route('reuniao.entrar', $r->codigo), ['ciente' => '1']);
        $svc = app(ReuniaoService::class);
        for ($i = 0; $i < 5; $i++) {
            $u = $this->usuario(['moderador']);
            $svc->convidarUsuario($this->pres, $r, $u);
            $svc->entrarUsuario($u, $r, true, null, null);
        }
        $setimo = $this->usuario(['moderador']);
        $svc->convidarUsuario($this->pres, $r, $setimo);
        $this->expectExceptionMessage('A sala está cheia');
        $svc->entrarUsuario($setimo, $r, true, null, null);
    }

    public function test_reuniao_ampla_exige_link_ou_servidor_proprio(): void
    {
        $this->actingAs($this->pres)->post(route('reunioes.store'), ['titulo' => 'Ampla', 'tipo' => 'diretoria', 'modo' => 'ampla'])->assertSessionHas('error');
        $r = $this->marcar($this->pres, ['modo' => 'ampla', 'link_externo' => 'https://meet.google.com/abc-defg-hij']);
        $this->assertSame(20, $r->limite());
        $this->assertSame('https://meet.google.com/abc-defg-hij', $r->linkVideochamada());

        config(['services.video.servidor_reunioes' => 'https://video.asprarn.com.br/']);
        $r2 = $this->marcar($this->pres, ['modo' => 'ampla']);
        $this->assertSame('https://video.asprarn.com.br/aspra-' . $r2->codigo, $r2->linkVideochamada());
    }

    public function test_votacao_nominal_presenca_encerramento_relatorio_e_conferencia(): void
    {
        $r = $this->marcar($this->pres);
        $svc = app(ReuniaoService::class);
        $conv = $svc->convidarExterno($this->pres, $r, 'José Ribamar', '52998224725', null);
        $this->actingAs($this->pres)->post(route('reuniao.entrar', $r->codigo), ['ciente' => '1']);
        $svc->entrarExterno($r, 'José Ribamar da Costa', '52998224725', $conv->codigo_convite, true, null, null);
        $svc->admitir($this->pres, $r, $conv->fresh());

        // Tempo de participação: no máximo 10 s por aviso da página
        $conv->refresh()->forceFill(['visto_em' => now()->subMinutes(3)])->save();
        $svc->marcarVisto($r->fresh(), $conv->fresh());
        $this->assertSame(10, $conv->fresh()->segundos);

        $this->actingAs($this->pres)->postJson(route('reunioes.votacoes.store', $r), ['pergunta' => 'Todos concordam com o acordo?', 'opcoes' => "Concordo\nNão concordo", 'modo' => 'nominal'])->assertOk();
        $v = $r->votacoes()->firstOrFail();
        $session = ['reuniao_participante.' . $r->id => $conv->id];
        auth()->logout();
        $this->withSession($session)->postJson(route('reuniao.votar', [$r->codigo, $v->id]), ['opcao' => 'Talvez'])->assertStatus(422);
        $codigoVoto = $this->withSession($session)->postJson(route('reuniao.votar', [$r->codigo, $v->id]), ['opcao' => 'Concordo'])->assertOk()->json('codigo');
        $this->withSession($session)->postJson(route('reuniao.votar', [$r->codigo, $v->id]), ['opcao' => 'Concordo'])->assertStatus(422);
        $this->assertSame('Concordo', Voto::where('codigo', $codigoVoto)->value('opcao'));

        $this->actingAs($this->pres)->post(route('reunioes.ata', $r), ['ata' => 'As partes concordaram com o acordo.'])->assertSessionHas('success');
        $this->actingAs($this->pres)->post(route('reunioes.encerrar', $r))->assertRedirect();
        $r->refresh();
        $this->assertSame('encerrada', $r->status);
        $this->assertSame('encerrada', $v->fresh()->status);
        $this->assertSame(0, Sinal::where('reuniao_id', $r->id)->count());
        $codigoPresenca = $conv->fresh()->codigo_presenca;
        $this->assertNotNull($codigoPresenca);

        $this->actingAs($this->pres)->get(route('reunioes.relatorio', $r))->assertOk()
            ->assertSee('529.982.247-25')->assertSee('José Ribamar da Costa')->assertSee('As partes concordaram')->assertSee($codigoVoto);
        $codigoRel = $r->fresh()->codigo_relatorio;
        auth()->logout();
        foreach ([$codigoPresenca => 'Presença confirmada', $codigoVoto => 'Voto registrado', $codigoRel => 'Relatório autêntico'] as $codigo => $texto) {
            $this->get(route('transmissao.conferir', ['codigo' => $codigo]))->assertOk()->assertSee($texto);
        }
        // Na conferência pública aparece só o nome parcial, nunca o CPF
        $this->get(route('transmissao.conferir', ['codigo' => $codigoPresenca]))->assertDontSee('529.982');
        // Depois de encerrada, a sala mostra o comprovante
        $this->withSession($session)->get(route('reuniao.sala', $r->codigo))->assertSee($codigoPresenca);
    }

    public function test_reuniao_do_juridico_nao_mostra_o_assunto_na_conferencia_publica(): void
    {
        $adv = $this->usuario(['advogado']);
        $caso = $this->caso($adv);
        $r = $this->marcar($adv, ['titulo' => 'Acordo da família Souza', 'tipo' => 'juridico', 'caso_id' => $caso->id]);
        $this->actingAs($adv)->post(route('reuniao.entrar', $r->codigo), ['ciente' => '1']);
        $this->actingAs($adv)->post(route('reunioes.encerrar', $r));
        $codigo = Participante::where('user_id', $adv->id)->value('codigo_presenca');
        auth()->logout();
        $this->get(route('transmissao.conferir', ['codigo' => $codigo]))->assertSee('sigilosa')->assertDontSee('família Souza');
        $this->assertSame(2, Andamento::where('caso_id', $caso->id)->where('tipo', 'reuniao')->count());
    }

    public function test_gravacao_so_comeca_com_todos_de_acordo_e_quem_entra_depois_precisa_concordar(): void
    {
        $r = $this->marcar($this->pres);
        $svc = app(ReuniaoService::class);
        $this->actingAs($this->pres)->post(route('reuniao.entrar', $r->codigo), ['ciente' => '1']);
        $this->expectsNoGravacaoSemPermissao($r);

        $r2 = $this->marcar($this->pres, ['gravacao_permitida' => '1']);
        $u = $this->usuario(['moderador']);
        $svc->convidarUsuario($this->pres, $r2, $u);
        $this->actingAs($this->pres)->post(route('reuniao.entrar', $r2->codigo), ['ciente' => '1']);
        $svc->entrarUsuario($u, $r2, true, null, null);

        $this->actingAs($this->pres)->postJson(route('reunioes.gravar', $r2))->assertOk();
        $this->assertSame('pedida', $r2->fresh()->gravacao);
        $this->actingAs($u)->getJson(route('reuniao.estado', $r2->codigo))->assertJsonPath('pedido_gravacao', true);
        $this->actingAs($u)->postJson(route('reuniao.gravacao', $r2->codigo), ['aceito' => true])->assertOk();
        $this->assertSame('gravando', $r2->fresh()->gravacao);

        // Quem chega depois com a gravação em andamento só entra concordando
        $tarde = $this->usuario(['moderador']);
        $svc->convidarUsuario($this->pres, $r2, $tarde);
        $this->actingAs($tarde)->get(route('reuniao.sala', $r2->codigo))->assertSee('está sendo gravada');
        $this->actingAs($tarde)->post(route('reuniao.entrar', $r2->codigo), ['ciente' => '1'])->assertSessionHas('error');
        $this->actingAs($tarde)->post(route('reuniao.entrar', $r2->codigo), ['ciente' => '1', 'gravacao' => 'sim'])->assertRedirect(route('reuniao.sala', $r2->codigo));
    }

    private function expectsNoGravacaoSemPermissao(Reuniao $r): void
    {
        $this->actingAs($this->pres)->postJson(route('reunioes.gravar', $r))->assertStatus(422);
    }

    public function test_gravacao_vai_em_partes_para_o_seaweed_e_volta_na_ordem(): void
    {
        $r = $this->marcar($this->pres, ['gravacao_permitida' => '1']);
        $r->update(['gravacao' => 'gravando']);
        foreach (['parte-um|', 'parte-dois'] as $texto) {
            $this->actingAs($this->pres)->post(route('reunioes.pedaco', $r),
                ['pedaco' => \Illuminate\Http\UploadedFile::fake()->createWithContent('p.webm', $texto)], ['Accept' => 'application/json'])->assertOk();
        }
        $r->refresh();
        $this->assertSame(2, $r->gravacao_partes);
        $this->assertCount(2, \Illuminate\Support\Facades\Storage::disk('documentos')->files($r->gravacao_arquivo));
        $this->assertSame('parte-um|parte-dois', $this->actingAs($this->pres)->get(route('reunioes.gravacao', $r))->assertOk()->streamedContent());
    }

    public function test_reuniao_com_duas_gravacoes_e_so_quem_pediu_grava(): void
    {
        $r = $this->marcar($this->pres, ['gravacao_permitida' => '1']);
        $outro = $this->usuario(['presidente_deliberativo']);
        $r->update(['status' => 'aberta', 'gravacao' => 'gravando', 'gravacao_por' => $this->pres->id]);
        $trecho = fn (User $u, string $texto, bool $inicio) => $this->actingAs($u)->post(route('reunioes.pedaco', $r),
            ['pedaco' => \Illuminate\Http\UploadedFile::fake()->createWithContent('p.webm', $texto)] + ($inicio ? ['inicio' => '1'] : []), ['Accept' => 'application/json']);

        $trecho($this->pres, 'um', true)->assertOk();
        $this->assertNotSame(200, $trecho($outro, 'misturado', false)->status());
        $this->actingAs($this->pres)->postJson(route('reunioes.parar', $r))->assertOk();
        $this->assertSame('gravada', $r->fresh()->gravacao);

        $r->refresh()->update(['gravacao' => 'gravando']);
        $trecho($this->pres, 'dois|', true)->assertOk();
        $this->actingAs($this->pres)->post(route('reunioes.encerrar', $r))->assertRedirect();
        $trecho($this->pres, 'final', false)->assertOk();

        $this->assertSame('um', $this->actingAs($this->pres)->get(route('reunioes.gravacao', [$r, 'n' => 1]))->assertOk()->streamedContent());
        $this->assertSame('dois|final', $this->actingAs($this->pres)->get(route('reunioes.gravacao', [$r, 'n' => 2]))->assertOk()->streamedContent());
        $this->actingAs($this->pres)->get(route('reunioes.show', $r))->assertOk()->assertSee('Gravação 1')->assertSee('Gravação 2');
    }

    public function test_urna_da_votacao_secreta_nao_guarda_a_ordem_dos_votos(): void
    {
        $r = $this->marcar($this->pres);
        $v = $r->votacoes()->create(['pergunta' => 'Aprova?', 'opcoes' => ['Sim', 'Não'], 'modo' => 'secreto', 'status' => 'aberta', 'aberta_em' => now()]);
        $r->update(['status' => 'aberta']);
        foreach (range(1, 4) as $i) {
            $p = $r->participantes()->create(['nome' => "Pessoa {$i}", 'externo' => true, 'status' => 'admitido', 'papel' => 'participante']);
            app(ReuniaoService::class)->votar($r, $p, $v, $i === 1 ? 'Não' : 'Sim');
        }
        $urna = \Illuminate\Support\Facades\DB::table('reuniao_urna')->get();
        $this->assertCount(4, $urna);
        $urna->each(fn ($l) => $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4/', $l->id));
        $this->assertSame(['id', 'votacao_id', 'opcao'], array_keys((array) $urna->first()));
        $this->assertSame(['Sim' => 3, 'Não' => 1], $v->resultado());
    }

    public function test_alguem_nao_concordar_impede_a_gravacao(): void
    {
        $r = $this->marcar($this->pres, ['gravacao_permitida' => '1']);
        $svc = app(ReuniaoService::class);
        $u = $this->usuario(['moderador']);
        $svc->convidarUsuario($this->pres, $r, $u);
        $svc->entrarUsuario($this->pres, $r, true, null, null);
        $svc->entrarUsuario($u, $r, true, null, null);
        $svc->pedirGravacao($this->pres, $r->fresh());
        $svc->responderGravacao($r->fresh(), Participante::where('user_id', $u->id)->first(), false);
        $this->assertSame('recusada', $r->fresh()->gravacao);
    }

    public function test_paginas_de_gestao_abrem(): void
    {
        $r = $this->marcar($this->pres);
        app(ReuniaoService::class)->convidarExterno($this->pres, $r, 'Empresa Conveniada Ltda', null, '84988887777');
        $this->actingAs($this->pres)->get(route('reunioes.index'))->assertOk()->assertSee('Marcar reunião');
        $this->actingAs($this->pres)->get(route('reunioes.show', $r))->assertOk()->assertSee('Convidado de fora')->assertSee('Copiar convite');
        $this->actingAs($this->pres)->get(route('dashboard'))->assertOk()->assertSee('Reuniões por vídeo');
    }

    // ================================================================= atendimento com profissional conveniado

    private function psicologa(): User
    {
        $e = \App\Models\Empresa::forceCreate(['nome' => 'Psicóloga Dra. Ana Lima', 'tipo_convenio' => 'Saúde', 'convenio_ativo' => true]);
        $u = User::factory()->create(['name' => 'Dra. Ana Lima', 'empresa_id' => $e->id]);
        $u->assignRole('conveniado');

        return $u;
    }

    private function titular(): User
    {
        $a = Associado::forceCreate(['nome' => 'SARGENTO FULANO DE TAL', 'cpf' => '52998224725', 'matricula' => '1112223']);
        $u = User::factory()->create(['associado_id' => $a->id, 'name' => 'SARGENTO FULANO DE TAL']);
        $u->assignRole('associado');

        return $u;
    }

    public function test_reuniao_que_comeca_chama_os_convidados_com_conta_que_nao_entraram(): void
    {
        $chaves = \App\Services\App\WebPush::gerarChaves();
        config(['services.webpush.publica' => $chaves['publica'], 'services.webpush.privada' => $chaves['privada']]);
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response('', 201)]);
        $celular = function (User $u, string $nome) {
            $k = \App\Services\App\WebPush::gerarChaves();
            app(\App\Services\App\NotificacaoCelular::class)->inscrever($u, ['endpoint' => "https://push.exemplo.test/{$nome}", 'keys' => ['p256dh' => $k['publica'], 'auth' => \App\Services\App\WebPush::b64(random_bytes(16))]], null);
        };
        $recebeu = fn (string $nome) => \Illuminate\Support\Facades\Http::recorded(fn ($q) => $q->url() === "https://push.exemplo.test/{$nome}")->count();
        $fin = $this->usuario(['financeiro']); // conta da equipe sem ficha de associado
        $assoc = $this->titular();
        $semAviso = $this->usuario(['associado'], ['associado_id' => Associado::forceCreate(['nome' => 'SEM AVISO', 'cpf' => '11144477735', 'aviso_app' => false])->id]);
        $celular($fin, 'equipe');
        $celular($assoc, 'associado');
        $celular($semAviso, 'desligado');

        $r = $this->marcar($this->pres, ['inicio_previsto' => now()->addDay()->format('Y-m-d H:i')]);
        $this->actingAs($this->pres)->post(route('reunioes.convidar', $r), ['usuarios' => [$fin->id, $assoc->id, $semAviso->id]])->assertSessionHas('success');
        $this->assertSame([1, 1, 0], [$recebeu('equipe'), $recebeu('associado'), $recebeu('desligado')], 'o convite chega também à equipe');

        // O organizador entra um dia antes para testar: ninguém é chamado
        $this->actingAs($this->pres)->post(route('reuniao.entrar', $r->codigo), ['ciente' => '1']);
        $this->actingAs($this->pres)->getJson(route('reuniao.estado', $r->codigo))->assertOk();
        $this->actingAs($fin)->getJson(route('video.para-mim'))->assertExactJson(['chamadas' => [], 'reunioes' => []]);
        $this->assertSame(1, $recebeu('equipe'));

        // Na hora: chama na tela e manda uma notificação só, por mais que a página pergunte
        $this->travel(1)->days();
        $this->actingAs($this->pres)->getJson(route('reuniao.estado', $r->codigo));
        $this->actingAs($this->pres)->getJson(route('reuniao.estado', $r->codigo));
        $this->assertSame([2, 2, 0], [$recebeu('equipe'), $recebeu('associado'), $recebeu('desligado')]);
        foreach ([$fin, $assoc, $semAviso] as $u) {
            $this->actingAs($u)->getJson(route('video.para-mim'))->assertJsonPath('reunioes.0.codigo', $r->codigo)
                ->assertJsonPath('reunioes.0.titulo', 'A reunião "Reunião com os diretores das regionais" começou');
        }
        $this->actingAs($this->pres)->getJson(route('video.para-mim'))->assertJsonCount(0, 'reunioes'); // já está dentro
        $this->actingAs($this->usuario(['moderador']))->getJson(route('video.para-mim'))->assertJsonCount(0, 'reunioes'); // não foi convidado
        $this->actingAs($fin)->get(route('reuniao.sala', $r->codigo))->assertOk()->assertSee('nesta = ' . json_encode($r->codigo), false);

        // Quem entrou não é mais chamado; sala vazia ou reunião encerrada também não chama
        $this->actingAs($fin)->post(route('reuniao.entrar', $r->codigo), ['ciente' => '1']);
        $this->actingAs($fin)->getJson(route('video.para-mim'))->assertJsonCount(0, 'reunioes');
        $this->travel(3)->minutes();
        $this->actingAs($assoc)->getJson(route('video.para-mim'))->assertJsonCount(0, 'reunioes');
        $this->actingAs($this->pres)->getJson(route('reuniao.estado', $r->codigo));
        $this->actingAs($assoc)->getJson(route('video.para-mim'))->assertJsonCount(1, 'reunioes');
        $this->actingAs($this->pres)->post(route('reunioes.encerrar', $r));
        $this->actingAs($assoc)->getJson(route('video.para-mim'))->assertJsonCount(0, 'reunioes');
    }

    public function test_reuniao_ampla_chama_mesmo_com_a_pagina_do_organizador_fechada(): void
    {
        $fin = $this->usuario(['financeiro']);
        $r = $this->marcar($this->pres, ['modo' => 'ampla', 'link_externo' => 'https://meet.google.com/abc-defg-hij']);
        $this->actingAs($this->pres)->post(route('reunioes.convidar', $r), ['usuarios' => [$fin->id]]);
        $this->actingAs($this->pres)->post(route('reuniao.entrar', $r->codigo), ['ciente' => '1']);
        $this->travel(1)->hours();
        $this->actingAs($fin)->getJson(route('video.para-mim'))->assertJsonCount(1, 'reunioes');
        $this->travel(4)->hours();
        $this->actingAs($fin)->getJson(route('video.para-mim'))->assertJsonCount(0, 'reunioes');
    }

    public function test_atendimento_de_saude_chama_o_associado_sem_mostrar_o_profissional(): void
    {
        $psi = $this->psicologa();
        $tit = $this->titular();
        $r = $this->marcar($psi, ['tipo' => 'saude', 'associado_cpf' => '529.982.247-25', 'atendido' => 'titular', 'titulo' => null]);
        $this->actingAs($psi)->post(route('reuniao.entrar', $r->codigo), ['ciente' => '1']);
        $this->actingAs($tit)->getJson(route('video.para-mim'))->assertExactJson(['chamadas' => [], 'reunioes' => [['codigo' => $r->codigo, 'titulo' => 'Seu atendimento por vídeo começou']]]);
        $this->actingAs($this->pres)->getJson(route('video.para-mim'))->assertJsonCount(0, 'reunioes');
    }

    public function test_profissional_conveniado_marca_atendimento_privado_que_a_aspra_nao_ve(): void
    {
        $psi = $this->psicologa();
        $tit = $this->titular();
        $this->assertSame(['saude'], app(ReuniaoService::class)->tiposQuePodeMarcar($psi));
        $this->assertNotContains('saude', app(ReuniaoService::class)->tiposQuePodeMarcar($this->pres));

        // CPF que não é de associado: não marca e não revela nada
        $this->actingAs($psi)->post(route('reunioes.store'), ['tipo' => 'saude', 'modo' => 'sistema', 'associado_cpf' => '11144477735'])->assertSessionHas('error');
        $r = $this->marcar($psi, ['tipo' => 'saude', 'associado_cpf' => '529.982.247-25', 'atendido' => 'titular', 'titulo' => null]);
        $this->assertTrue($r->privada());
        $this->assertFalse($r->gravacao_permitida);
        $this->assertTrue(Participante::where('reuniao_id', $r->id)->where('user_id', $tit->id)->exists());
        $this->assertDatabaseHas('notificacoes', ['associado_id' => $tit->associado_id, 'titulo' => 'Atendimento por vídeo marcado']);

        // Presidência não vê nem na lista, nem abrindo
        $this->actingAs($this->pres)->get(route('reunioes.index'))->assertOk()->assertDontSee('Atendimento por vídeo');
        $this->actingAs($this->pres)->get(route('reunioes.show', $r))->assertForbidden();
        $this->actingAs($this->pres)->getJson(route('reuniao.estado', $r->codigo))->assertForbidden();
        // Na auditoria, sem o nome do atendido
        $this->assertFalse(Auditoria::where('evento', 'like', 'reuniao_%')->where('recurso_descricao', 'like', '%FULANO%')->exists());

        // Sem votação, ata, relatório nem gravação
        $this->actingAs($psi)->post(route('reuniao.entrar', $r->codigo), ['ciente' => '1']);
        $this->actingAs($psi)->postJson(route('reunioes.votacoes.store', $r), ['pergunta' => 'x', 'opcoes' => "a\nb", 'modo' => 'nominal'])->assertStatus(422);
        $this->actingAs($psi)->post(route('reunioes.ata', $r), ['ata' => 'anotações clínicas'])->assertSessionHas('error');
        $this->actingAs($psi)->postJson(route('reunioes.gravar', $r))->assertStatus(422);
        $this->actingAs($tit)->get(route('reuniao.sala', $r->codigo))->assertSee('Atendimento privado');
        $this->actingAs($tit)->post(route('reuniao.entrar', $r->codigo), ['ciente' => '1'])->assertRedirect(route('reuniao.sala', $r->codigo));
        $this->actingAs($psi)->post(route('reunioes.encerrar', $r));
        $this->assertNull(Participante::where('reuniao_id', $r->id)->where('user_id', $tit->id)->value('codigo_presenca'));
        $this->actingAs($psi)->get(route('reunioes.relatorio', $r))->assertNotFound();

        // A ASPRA vê só o número no mês, na tela de Convênios
        $this->assertSame(1, (int) app(ReuniaoService::class)->atendimentosPorEmpresa(now()->format('Y-m'))[$psi->empresa_id]);

        // Financeiro: número de atendimentos por profissional no mês, para pagamento, sem o nome do atendido
        $this->actingAs($this->pres)->get(route('financeiro.atendimentos.index', ['mes' => now()->format('Y-m')]))->assertOk()
            ->assertSee('Psicóloga Dra. Ana Lima')->assertSee('Dra. Ana Lima')->assertDontSee('FULANO');
        $linha = app(\App\Http\Controllers\Financeiro\AtendimentosProfissionaisController::class)->linhas(now()->format('Y-m'))->first();
        $this->assertSame([1, 0, 1], [$linha['video'], $linha['faltas'], $linha['total']]);
        $csv = $this->actingAs($this->pres)->get(route('financeiro.atendimentos.exportar', ['mes' => now()->format('Y-m')]))->assertOk()->getContent();
        $this->assertStringContainsString('Psicóloga Dra. Ana Lima', $csv);
        $this->assertStringNotContainsString('FULANO', $csv);
        $this->assertTrue(Auditoria::where('evento', 'exportou')->where('recurso_descricao', 'like', 'Atendimentos dos profissionais%')->exists());
        $assocComum = $this->usuario(['associado']);
        $this->assertContains($this->actingAs($assocComum)->get(route('financeiro.atendimentos.index'))->status(), [302, 403]);
        // Por padrão abre o mês anterior (o pagamento é feito até o dia 15 do mês seguinte)
        $this->actingAs($this->pres)->get(route('financeiro.atendimentos.index'))->assertSee(now()->subMonthNoOverflow()->format('Y-m'));
        $this->actingAs($this->pres)->get(route('financeiro.atendimentos.index', ['mes' => now()->format('Y-m')]))
            ->assertSee('Pagamento até 15/' . now()->addMonthNoOverflow()->format('m/Y'));
    }

    public function test_dependente_entra_com_codigo_e_o_titular_pode_acompanhar(): void
    {
        $psi = $this->psicologa();
        $tit = $this->titular();
        $r = $this->marcar($psi, ['tipo' => 'saude', 'associado_cpf' => '52998224725', 'atendido' => 'dependente',
            'dependente_nome' => 'Maria Fulana', 'parentesco' => 'filha', 'dependente_cpf' => '111.444.777-35']);
        $dep = Participante::where('reuniao_id', $r->id)->where('externo', true)->firstOrFail();
        $this->assertSame('filha', $dep->parentesco);
        $this->assertTrue($dep->cpf_previo);
        $this->assertStringContainsString($dep->codigo_convite, \App\Models\Notificacao::where('associado_id', $tit->associado_id)->value('mensagem'));
        $this->assertStringContainsString('privado', app(ReuniaoService::class)->textoConvite($r, $dep));

        auth()->logout();
        $this->post(route('reuniao.entrar', $r->codigo), ['nome' => 'Maria Fulana', 'cpf' => '52998224725', 'codigo' => $dep->codigo_convite, 'ciente' => '1'])->assertSessionHas('error');
        $this->post(route('reuniao.entrar', $r->codigo), ['nome' => 'Maria Fulana', 'cpf' => '11144477735', 'codigo' => $dep->codigo_convite, 'ciente' => '1'])->assertRedirect();
        $this->assertSame('espera', $dep->fresh()->status);
        $this->actingAs($tit)->post(route('reuniao.entrar', $r->codigo), ['ciente' => '1'])->assertRedirect(route('reuniao.sala', $r->codigo));
        $this->actingAs($psi)->get(route('reunioes.show', $r))->assertOk()->assertSee('Maria Fulana')->assertSee('filha')->assertDontSee('Votações');
    }
}
