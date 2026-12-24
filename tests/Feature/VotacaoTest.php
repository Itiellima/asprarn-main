<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\Diretoria;
use App\Models\DiretoriaMembro;
use App\Models\Regional;
use App\Models\User;
use App\Models\Votacao\Eleitor;
use App\Models\Votacao\Pleito;
use App\Models\Votacao\Voto;
use App\Services\Votacao\VotacaoService;
use Database\Seeders\RoleSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VotacaoTest extends TestCase
{
    use RefreshDatabase;

    /** Regra de quite usada nos testes: 3 meses pagos até 11/2026 */
    private const QUITE = ['exige_quite' => true, 'quite_referencia' => '2026-11-01', 'quite_meses' => 3];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('documentos');
        Storage::fake('local'); // para provar que nada vai para o disco do container
    }

    private function s(): VotacaoService
    {
        return app(VotacaoService::class);
    }

    private function comissao(): User
    {
        $u = User::factory()->create(['two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('x')]);
        $u->assignRole('comissao_eleitoral');

        return $u;
    }

    /** Associado efetivo e quite (mensalidades de 09, 10 e 11/2026 pagas), a não ser que $meses diga outra coisa */
    private function associado(int $i, array $extra = [], array $meses = ['2026-09-01', '2026-10-01', '2026-11-01']): Associado
    {
        $a = Associado::forceCreate($extra + ['nome' => "ASSOCIADO {$i}", 'cpf' => sprintf('%011d', 20000000000 + $i),
            'dt_inclusao' => '2010-01-01', 'dt_nasc' => '1980-01-01', 'matricula' => "M{$i}"]);
        foreach ($meses as $m) {
            DB::table('pagamentos')->insert(['associado_id' => $a->id, 'valor' => 30, 'data_pagamento' => $m, 'mes_referencia' => $m,
                'tipo' => 'mensalidade', 'status' => 'pago', 'origem' => 'folha_consignacao', 'created_at' => now(), 'updated_at' => now()]);
        }

        return $a->fresh();
    }

    /** Eleição com 2 chapas, folha montada, códigos gerados e zerésima; devolve [pleito, chapa 1, chapa 2, códigos por cpf, comissão] */
    private function eleicaoPronta(int $eleitores = 3): array
    {
        $u = $this->comissao();
        foreach (range(1, $eleitores) as $i) {
            $this->associado($i);
        }
        $p = $this->s()->criar($u, self::QUITE + ['titulo' => 'Eleições 2027', 'tipo' => 'eleicao', 'inicio' => now()->subMinute(), 'fim' => now()->addHour(), 'permite_branco' => true, 'permite_nulo' => true]);
        $c = $p->cedulas()->first();
        $a = $this->s()->salvarOpcao($c, ['numero' => '1', 'nome' => 'Chapa Um']);
        $b = $this->s()->salvarOpcao($c, ['numero' => '2', 'nome' => 'Chapa Dois']);
        $this->s()->montarColegio($u, $p);
        $codigos = $this->s()->gerarCodigos($u, $p)->mapWithKeys(fn ($i) => [$i['eleitor']->associado->cpf => $i['codigo']]);
        $this->s()->emitirZeresima($u, $p);

        return [$p->fresh(), $a, $b, $codigos, $u];
    }

    public function test_folha_de_votacao_so_com_efetivos_nao_desfiliados_e_quites(): void
    {
        $u = $this->comissao();
        $this->associado(1);
        $this->associado(2, [], ['2026-09-01', '2026-11-01']);      // falta outubro
        $this->associado(3, ['categoria' => 'benemerito']);
        $this->associado(4, ['desfiliado_em' => '2026-08-01']);
        $this->associado(5, ['categoria' => 'viuva_efetiva']);         // viúva(o) efetiva(o) vota
        $this->associado(6, [], ['2026-10-01', '2026-11-01', '2026-12-01']); // pagou dezembro, mas não setembro
        DB::table('pagamentos')->insert(['associado_id' => $this->associado(7, [], [])->id, 'valor' => 30, 'data_pagamento' => '2026-11-01',
            'mes_referencia' => '2026-11-01', 'tipo' => 'beneficios', 'status' => 'pago', 'origem' => 'manual']); // benefício não conta

        $p = $this->s()->criar($u, self::QUITE + ['titulo' => 'E', 'tipo' => 'eleicao', 'inicio' => now(), 'fim' => now()->addDay()]);
        $r = $this->s()->montarColegio($u, $p);
        $this->assertSame(2, $r['incluidos']);
        $this->assertSame(['nao_efetivo' => 1, 'desfiliado' => 1, 'nao_quite' => 3, 'sem_regional' => 0], $r['fora']);
        $this->assertEqualsCanonicalizing(['ASSOCIADO 1', 'ASSOCIADO 5'], Eleitor::with('associado')->get()->pluck('associado.nome')->all());
    }

    public function test_quite_exige_mes_de_referencia(): void
    {
        $u = $this->comissao();
        $this->associado(1);
        $p = $this->s()->criar($u, ['titulo' => 'E', 'tipo' => 'eleicao', 'inicio' => now(), 'fim' => now()->addDay(), 'exige_quite' => true]);
        $this->expectExceptionMessage('mês de referência');
        $this->s()->montarColegio($u, $p);
    }

    public function test_inclusao_manual_da_comissao_fica_ao_montar_de_novo(): void
    {
        $u = $this->comissao();
        $this->associado(1);
        $novo = $this->associado(2, [], ['2026-11-01']); // filiado recente
        $p = $this->s()->criar($u, self::QUITE + ['titulo' => 'E', 'tipo' => 'eleicao', 'inicio' => now(), 'fim' => now()->addDay()]);
        $this->assertSame(1, $this->s()->montarColegio($u, $p)['incluidos']);

        $this->actingAs($u)->post(route('votacao.gestao.eleitores.incluir', $p), ['cpf' => '200.000.000-02', 'motivo' => 'Filiado em 11/2026'])->assertSessionHas('success');
        $r = $this->s()->montarColegio($u, $p);
        $this->assertSame(2, $r['incluidos']);
        $this->assertSame(1, $r['manuais']);
        $this->assertSame('Filiado em 11/2026', Eleitor::where('associado_id', $novo->id)->value('incluido_motivo'));
        $this->assertDatabaseHas('auditorias', ['recurso_tipo' => 'Pleito', 'recurso_id' => $p->id]);

        $this->expectExceptionMessage('já está na folha');
        $this->s()->incluirEleitor($u, $p, $novo, 'de novo');
    }

    public function test_regionais_cada_um_vota_na_sua(): void
    {
        $u = $this->comissao();
        $rn = Regional::create(['nome' => 'Natal']);
        $rm = Regional::create(['nome' => 'Mossoró']);
        $rc = Regional::create(['nome' => 'Caicó']);
        $natal = $this->associado(1, ['regional_id' => $rn->id]);
        $mossoro = $this->associado(2, ['regional_id' => $rm->id]);
        $this->associado(3, ['regional_id' => $rc->id]);
        $p = $this->s()->criar($u, self::QUITE + ['titulo' => 'Regionais', 'tipo' => 'regional', 'inicio' => now(), 'fim' => now()->addDay()]);
        $cn = $this->s()->salvarCedula($p, ['titulo' => 'Representante', 'regional_id' => $rn->id]);
        $cm = $this->s()->salvarCedula($p, ['titulo' => 'Representante', 'regional_id' => $rm->id]);
        $r = $this->s()->montarColegio($u, $p);
        $this->assertSame(2, $r['incluidos']);
        $this->assertSame(1, $r['fora']['sem_regional']);
        $this->assertSame($cn->id, Eleitor::where('associado_id', $natal->id)->value('cedula_id'));
        $this->assertSame($cm->id, Eleitor::where('associado_id', $mossoro->id)->value('cedula_id'));

        try {
            $this->s()->salvarCedula($p, ['titulo' => 'Repetida', 'regional_id' => $rn->id]);
            $this->fail('regional repetida');
        } catch (DomainException $e) {
            $this->assertStringContainsString('já tem cédula', $e->getMessage());
        }
        $this->expectException(DomainException::class);
        $this->s()->salvarCedula($p, ['titulo' => 'Sem regional']);
    }

    public function test_zeresima_trava_e_exige_tudo_pronto(): void
    {
        $u = $this->comissao();
        $this->associado(1);
        $p = $this->s()->criar($u, ['titulo' => 'E', 'tipo' => 'eleicao', 'inicio' => now(), 'fim' => now()->addDay(), 'exige_quite' => false]);
        try {
            $this->s()->emitirZeresima($u, $p);
            $this->fail('sem chapas');
        } catch (DomainException $e) {
            $this->assertStringContainsString('não tem chapa', $e->getMessage());
        }
        $this->s()->salvarOpcao($p->cedulas()->first(), ['nome' => 'Chapa']);
        try {
            $this->s()->emitirZeresima($u, $p);
            $this->fail('sem folha');
        } catch (DomainException $e) {
            $this->assertStringContainsString('folha', $e->getMessage());
        }
        $this->s()->montarColegio($u, $p);
        $this->s()->emitirZeresima($u, $p);
        $this->expectException(DomainException::class);
        $this->s()->salvarOpcao($p->fresh()->cedulas()->first(), ['nome' => 'Chapa intrusa']);
    }

    public function test_eleitor_com_codigo_vota_uma_vez_e_voto_e_secreto(): void
    {
        [$p, $a, $b, $codigos] = $this->eleicaoPronta();
        $cpf = (string) $codigos->keys()->first();

        $this->post(route('votacao.entrar.enviar'), ['cpf' => $cpf, 'codigo' => 'ERRADO-00'])->assertSessionHas('error');
        $this->post(route('votacao.entrar.enviar'), ['cpf' => $cpf, 'codigo' => strtolower($codigos[$cpf])])->assertRedirect(route('votacao.lista'));
        $this->get(route('votacao.lista'))->assertOk()->assertSee('VOTAR')->assertSee('sistema automático');
        $this->get(route('votacao.cedula', $p))->assertOk()->assertSee('Chapa Um')->assertSee('VOTO');
        $this->post(route('votacao.confirmar', $p), ['escolha' => $b->id])->assertOk()->assertSee('Confirma o seu voto?')->assertSee('Chapa Dois');
        $this->post(route('votacao.votar', $p), ['escolha' => $b->id])->assertRedirect(route('votacao.comprovante', $p));
        $this->get(route('votacao.comprovante', $p))->assertSee('Seu voto foi computado, obrigado!');

        // segundo voto recusado
        $this->post(route('votacao.votar', $p), ['escolha' => $a->id])->assertSessionHas('error');
        $this->assertSame(1, Voto::count());

        // o voto não liga ao eleitor; a folha guarda só o dia
        $this->assertSame(['cedula_id', 'especial', 'hash', 'id', 'opcao_id', 'pleito_id'], collect(array_keys((array) DB::table('vot_votos')->first()))->sort()->values()->all());
        $this->assertSame('00:00:00', Eleitor::whereNotNull('votou_em')->first()->votou_em->format('H:i:s'));
        $this->assertSame(0, DB::table('vot_votos_nominais')->count());
    }

    public function test_associado_logado_vota_pela_area_do_associado(): void
    {
        [$p, $a] = $this->eleicaoPronta(2);
        $eleitor = Eleitor::where('pleito_id', $p->id)->first();
        $u = User::factory()->create(['associado_id' => $eleitor->associado_id]);
        $u->assignRole('associado');

        $this->actingAs($u)->get(route('dashboard'))->assertOk()->assertSee(route('votacao.lista'));
        $this->actingAs($u)->get(route('votacao.lista'))->assertOk()->assertSee('Eleições 2027')->assertSee('Voltar ao sistema')->assertDontSee('Sessão expira');
        $this->actingAs($u)->post(route('votacao.votar', $p), ['escolha' => $a->id])->assertRedirect(route('votacao.comprovante', $p));
        $this->assertNotNull($eleitor->fresh()->votou_em);

        // quem não está na folha não abre a cédula
        $fora = User::factory()->create(['associado_id' => $this->associado(50, [], [])->id]);
        $fora->assignRole('associado');
        $this->actingAs($fora)->get(route('votacao.cedula', $p))->assertForbidden();
        // e o associado não entra na gestão
        $this->actingAs($u)->get(route('votacao.gestao.index'))->assertRedirect(route('index'));
    }

    public function test_visitante_sem_codigo_vai_para_a_entrada(): void
    {
        [$p] = $this->eleicaoPronta(1);
        $this->get(route('votacao.lista'))->assertRedirect(route('votacao.entrar'));
        $this->get(route('votacao.cedula', $p))->assertRedirect(route('votacao.entrar'));
        $this->get(route('votacao.entrar'))->assertOk()->assertSee('Código de acesso');
    }

    public function test_opcao_de_outra_cedula_e_recusada(): void
    {
        [$p] = $this->eleicaoPronta();
        $u = $this->comissao();
        $outro = $this->s()->criar($u, ['titulo' => 'Outra', 'tipo' => 'eleicao', 'inicio' => now(), 'fim' => now()->addDay(), 'exige_quite' => false]);
        $intrusa = $this->s()->salvarOpcao($outro->cedulas()->first(), ['nome' => 'X']);
        $e = Eleitor::where('pleito_id', $p->id)->first();
        $this->expectException(DomainException::class);
        $this->s()->votar($e, $intrusa->id);
    }

    public function test_nao_vota_fora_do_horario(): void
    {
        [$p, $a] = $this->eleicaoPronta();
        $p->update(['inicio' => now()->addHour(), 'fim' => now()->addHours(2)]);
        $e = Eleitor::where('pleito_id', $p->id)->first();
        $this->expectExceptionMessage('ainda não começou');
        $this->s()->votar($e, $a->id);
    }

    public function test_apuracao_e_resultado(): void
    {
        [$p, $a, $b, , $u] = $this->eleicaoPronta(5);
        $el = Eleitor::where('pleito_id', $p->id)->get();
        $this->s()->votar($el[0], $a->id);
        $this->s()->votar($el[1], $a->id);
        $this->s()->votar($el[2], $b->id);
        $this->s()->votar($el[3], 'branco');

        // ainda no horário e com eleitor faltando: não encerra antes
        try {
            $this->s()->encerrar($u, $p);
            $this->fail();
        } catch (DomainException) {
        }
        $p->update(['fim' => now()->subSecond()]);
        $this->assertSame('encerrada', $p->fresh()->situacao());
        $this->s()->encerrar($u, $p->fresh());
        $r = $this->s()->apurar($u, $p->fresh());

        $c = $r['cedulas'][0];
        $this->assertSame('Chapa Um', $c['vencedor']['nome']);
        $this->assertSame([2, 1], array_column($c['linhas'], 'votos'));
        $this->assertSame(1, $c['branco']);
        $this->assertSame(4, $c['total']);

        $this->actingAs($u)->get(route('votacao.gestao.resultado', $p))->assertOk()->assertSee('Resultado Final')->assertSee('Total Geral de Votos: 4')
            ->assertSee('Comissão Eleitoral')->assertDontSee('TJRN'); // sistema próprio: só a logo da ASPRA
        $this->actingAs($u)->get(route('votacao.gestao.votantes', $p))->assertOk()->assertSee('Votaram: 4');
    }

    public function test_voto_alterado_fora_do_sistema_bloqueia_apuracao(): void
    {
        [$p, $a, $b, , $u] = $this->eleicaoPronta(2);
        $this->s()->votar(Eleitor::where('pleito_id', $p->id)->first(), $a->id);
        DB::table('vot_votos')->update(['opcao_id' => $b->id]);
        $p->update(['fim' => now()->subSecond()]);
        $this->expectExceptionMessage('alterado fora do sistema');
        $this->s()->apurar($u, $p->fresh());
    }

    public function test_voto_apagado_bloqueia_apuracao(): void
    {
        [$p, $a, , , $u] = $this->eleicaoPronta(2);
        $this->s()->votar(Eleitor::where('pleito_id', $p->id)->first(), $a->id);
        DB::table('vot_votos')->delete();
        $p->update(['fim' => now()->subSecond()]);
        $this->expectExceptionMessage('não bate');
        $this->s()->apurar($u, $p->fresh());
    }

    public function test_eleitor_incluido_depois_da_zeresima_bloqueia_apuracao(): void
    {
        [$p, , , , $u] = $this->eleicaoPronta(2);
        DB::table('vot_eleitores')->insert(['pleito_id' => $p->id, 'associado_id' => $this->associado(60)->id, 'cedula_id' => $p->cedulas()->first()->id]);
        $p->update(['fim' => now()->subSecond()]);
        $this->expectExceptionMessage('mudou depois da zerésima');
        $this->s()->apurar($u, $p->fresh());
    }

    public function test_desempate_pelo_mais_antigo_como_associado(): void
    {
        [$p, $a, $b, , $u] = $this->eleicaoPronta(2);
        $antigo = $this->associado(90, ['dt_inclusao' => '2005-03-01', 'dt_nasc' => '1985-01-01']);
        $novo = $this->associado(91, ['dt_inclusao' => '2012-03-01', 'dt_nasc' => '1970-01-01']);
        DB::table('vot_opcoes')->where('id', $a->id)->update(['associado_id' => $novo->id]);
        DB::table('vot_opcoes')->where('id', $b->id)->update(['associado_id' => $antigo->id]);
        $el = Eleitor::where('pleito_id', $p->id)->get();
        $this->s()->votar($el[0], $a->id);
        $this->s()->votar($el[1], $b->id);
        $p->update(['fim' => now()->subSecond()]);
        $r = $this->s()->apurar($u, $p->fresh());
        $this->assertSame('Chapa Dois', $r['cedulas'][0]['vencedor']['nome']);
        $this->assertStringContainsString('mais antigo', $r['cedulas'][0]['criterio']);
    }

    public function test_deliberacao_da_diretoria_com_voto_aberto_para_a_ata(): void
    {
        $u = $this->comissao();
        $dir = Diretoria::create(['nome' => 'Diretoria Executiva', 'sigla' => 'DIREX', 'status' => 'ativo']);
        foreach (range(1, 3) as $i) {
            DiretoriaMembro::create(['diretoria_id' => $dir->id, 'associado_id' => $this->associado($i)->id, 'ativo' => true]);
        }
        DiretoriaMembro::create(['diretoria_id' => $dir->id, 'associado_id' => $this->associado(4)->id, 'ativo' => false]); // ex-membro
        $this->associado(9); // não é da Diretoria
        $p = $this->s()->criar($u, ['titulo' => 'Orçamento 2027', 'tipo' => 'deliberacao', 'pergunta' => 'Aprova o orçamento?', 'diretoria_id' => $dir->id,
            'inicio' => now()->subMinute(), 'fim' => now()->addHour(), 'voto_aberto' => true, 'permite_branco' => true, 'permite_nulo' => false, 'exige_quite' => false]);
        $c = $p->cedulas()->with('opcoes')->first();
        $this->assertSame(['Sim', 'Não'], $c->opcoes->pluck('nome')->all());
        $this->assertSame(3, $this->s()->montarColegio($u, $p)['incluidos']);
        $this->s()->emitirZeresima($u, $p);
        $el = Eleitor::where('pleito_id', $p->id)->get();
        $sim = $c->opcoes[0]->id;
        $this->s()->votar($el[0], $sim);
        $this->s()->votar($el[1], $sim);
        $this->s()->votar($el[2], 'branco');
        $this->s()->encerrar($u, $p->fresh()); // todos votaram: pode encerrar antes do horário
        $r = $this->s()->apurar($u, $p->fresh());
        $this->assertSame('Sim', $r['cedulas'][0]['vencedor']['nome']);
        $this->assertSame(3, DB::table('vot_votos_nominais')->count());
        $this->actingAs($u)->get(route('votacao.gestao.resultado', $p))->assertSee('APROVADO')->assertSee('Votos nominais')->assertSee('Abstenção');
    }

    public function test_telas_da_gestao_e_criar_pela_tela(): void
    {
        [$p] = $this->eleicaoPronta();
        $u = $this->comissao();
        foreach ([route('votacao.gestao.index'), route('votacao.gestao.show', $p), route('votacao.gestao.relatorio-zeresima', $p),
                     route('votacao.gestao.create', ['tipo' => 'regional']), route('votacao.gestao.create', ['tipo' => 'consulta']),
                     route('votacao.gestao.create', ['tipo' => 'deliberacao'])] as $url) {
            $this->actingAs($u)->get($url)->assertOk();
        }

        // consulta exige o mês de referência quando "só quites"
        $dados = ['tipo' => 'consulta', 'titulo' => 'Acordo com o Governo', 'pergunta' => 'Aprova o acordo?',
            'inicio' => now()->addDay()->format('Y-m-d\TH:i'), 'fim' => now()->addDays(3)->format('Y-m-d\TH:i'), 'permite_branco' => 1, 'exige_quite' => 1];
        $this->actingAs($u)->post(route('votacao.gestao.store'), $dados)->assertSessionHasErrors('quite_referencia');
        $this->actingAs($u)->post(route('votacao.gestao.store'), $dados + ['quite_referencia' => '2026-11', 'quite_meses' => 2])->assertRedirect();
        $nova = Pleito::where('tipo', 'consulta')->first();
        $this->assertSame('Aprova o acordo?', $nova->cedulas()->first()->titulo);
        $this->assertFalse($nova->permite_nulo);
        $this->assertSame(['2026-10-01', '2026-11-01'], $nova->mesesQuite());
    }

    public function test_foto_da_chapa_vai_para_o_disco_documentos(): void
    {
        $u = $this->comissao();
        $p = $this->s()->criar($u, ['titulo' => 'E', 'tipo' => 'eleicao', 'inicio' => now(), 'fim' => now()->addDay(), 'exige_quite' => false]);
        $this->actingAs($u)->post(route('votacao.gestao.opcoes.store', $p->cedulas()->first()), ['nome' => 'Chapa Foto', 'numero' => '7',
            'foto' => UploadedFile::fake()->image('chapa.jpg')])->assertSessionHas('success');
        $foto = $p->cedulas()->first()->opcoes()->first()->foto;
        $this->assertStringStartsWith("votacao/{$p->id}/fotos/", $foto);
        Storage::disk('documentos')->assertExists($foto);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_codigos_gerados_so_aparecem_uma_vez(): void
    {
        [$p, , , $codigos, $u] = $this->eleicaoPronta(2);
        $cpf = (string) $codigos->keys()->first();
        $antigo = $codigos[$cpf];
        $this->actingAs($u)->post(route('votacao.gestao.codigos', $p), ['cpfs' => $cpf])->assertOk()->assertSee('Código de acesso')->assertHeader('Cache-Control');
        $this->assertNull($this->s()->entrar($cpf, $antigo), 'o código antigo deixa de valer');
        $this->assertDatabaseMissing('vot_eleitores', ['codigo_hash' => $antigo]);
    }

    public function test_comissao_eleitoral_precisa_de_duas_etapas(): void
    {
        $u = User::factory()->create();
        $u->assignRole('comissao_eleitoral');
        $this->actingAs($u)->get(route('votacao.gestao.index'))->assertRedirect(route('profile.show'));
    }

    public function test_categoria_na_ficha_do_associado(): void
    {
        $a = $this->associado(1);
        $this->assertSame('efetivo', $a->categoria);
        $this->assertSame('Efetivo', $a->categoriaDescricao());
    }
}
