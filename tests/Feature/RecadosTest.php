<?php

namespace Tests\Feature;

use App\Models\ProtocoloUnidade;
use App\Models\Recado\Conversa;
use App\Models\Recado\Mensagem;
use App\Models\User;
use App\Services\RecadoService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Recados da equipe: conversa direta, grupo do setor, grupos da Presidência, quem lê o quê, anexos e apagar */
class RecadosTest extends TestCase
{
    use RefreshDatabase;

    private User $pres;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->pres = $this->u(['presidente'], 'Fulano Presidente');
    }

    private function u(array $perfis, string $nome): User
    {
        $u = User::factory()->create(['name' => $nome, 'two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('x')]);
        $u->assignRole($perfis);

        return $u;
    }

    public function test_conversa_direta_lida_e_aviso_de_nao_lidos(): void
    {
        $sec = $this->u(['moderador'], 'Ana Secretaria');
        $this->actingAs($this->pres)->post(route('recados.direta'), ['user_id' => $sec->id])->assertRedirect();
        $c = Conversa::where('tipo', 'direta')->firstOrFail();
        $this->actingAs($this->pres)->postJson(route('recados.enviar', $c), ['texto' => 'Ana, ligue para o associado do processo 000123/2026, por favor.'])->assertOk();
        // Abrir de novo a conversa direta com a mesma pessoa reaproveita a mesma
        $this->actingAs($sec)->post(route('recados.direta'), ['user_id' => $this->pres->id]);
        $this->assertSame(1, Conversa::where('tipo', 'direta')->count());

        $this->assertSame(1, app(RecadoService::class)->naoLidos($sec));
        $this->actingAs($sec)->get(route('dashboard'))->assertSee('Recados da equipe');
        $this->actingAs($sec)->getJson(route('recados.lista', $c))->assertOk()->assertJsonPath('recados.0.autor', 'Fulano Presidente')->assertJsonPath('recados.0.meu', false);
        $this->assertSame(0, app(RecadoService::class)->naoLidos($sec));
        $msg = Mensagem::first();
        $this->actingAs($this->pres)->getJson(route('recados.lista', $c))->assertJsonPath('lido_pelo_outro', $msg->id);
    }

    public function test_quem_nao_participa_nao_le_nem_o_admin(): void
    {
        $a = $this->u(['moderador'], 'A');
        $b = $this->u(['financeiro'], 'B');
        $admin = $this->u(['admin'], 'Técnico');
        $c = app(RecadoService::class)->direta($a, $b);
        app(RecadoService::class)->enviar($a, $c, 'assunto entre os dois');
        $this->actingAs($admin)->getJson(route('recados.lista', $c))->assertForbidden();
        $this->actingAs($this->pres)->getJson(route('recados.lista', $c))->assertForbidden();
        $this->actingAs($admin)->postJson(route('recados.enviar', $c), ['texto' => 'x'])->assertStatus(422);

        // Associado comum e conveniado não usam os recados
        $assoc = $this->u(['associado'], 'Associado');
        $this->assertContains($this->actingAs($assoc)->get(route('recados.index'))->status(), [302, 403]);
        $this->actingAs($assoc)->get(route('dashboard'))->assertDontSee('Recados da equipe');
    }

    public function test_grupo_do_setor_segue_a_lista_do_protocolo_e_inclui_as_presidencias(): void
    {
        $sec = ProtocoloUnidade::where('sigla', 'SEC')->firstOrFail();
        $m1 = $this->u(['membro_setor'], 'Membro Um');
        $m2 = $this->u(['membro_setor'], 'Membro Dois');
        $fora = $this->u(['membro_setor'], 'De Outro Setor');
        $sec->usuarios()->attach([$m1->id, $m2->id]);

        $this->actingAs($m1)->get(route('recados.index'))->assertOk()->assertSee('Setor: SEC');
        $c = Conversa::where('unidade_id', $sec->id)->firstOrFail();
        $this->assertEqualsCanonicalizing([$m1->id, $m2->id, $this->pres->id], $c->membros()->pluck('user_id')->all());
        $this->actingAs($fora)->getJson(route('recados.lista', $c))->assertForbidden();

        // Saiu do setor: deixa de ver o grupo
        $sec->usuarios()->detach($m2->id);
        $this->actingAs($m1)->get(route('recados.index'));
        $this->assertFalse($c->membros()->where('user_id', $m2->id)->exists());
    }

    public function test_so_presidencia_cria_grupo_e_administra(): void
    {
        $d1 = $this->u(['membro_setor'], 'Diretor Caicó');
        $d2 = $this->u(['membro_setor'], 'Diretor Mossoró');
        $this->actingAs($d1)->post(route('recados.grupo'), ['nome' => 'Diretores', 'membros' => [$d2->id]])->assertSessionHas('error');
        $this->actingAs($this->pres)->post(route('recados.grupo'), ['nome' => 'Diretores das regionais', 'membros' => [$d1->id]])->assertRedirect();
        $g = Conversa::where('tipo', 'grupo')->firstOrFail();
        $this->actingAs($this->pres)->post(route('recados.membros', $g), ['user_id' => $d2->id, 'acao' => 'incluir'])->assertSessionHas('success');
        $this->assertSame(3, $g->membros()->count());
        $this->actingAs($d1)->post(route('recados.membros', $g), ['user_id' => $d2->id, 'acao' => 'retirar'])->assertSessionHas('error');
        $this->actingAs($d1)->post(route('recados.membros', $g), ['user_id' => $d1->id, 'acao' => 'retirar'])->assertRedirect(route('recados.index'));
        $this->assertSame(2, $g->membros()->count());
        $this->assertTrue(Mensagem::where('conversa_id', $g->id)->whereNull('user_id')->where('texto', 'like', '%saiu do grupo%')->exists());
    }

    public function test_anexo_link_de_processo_importante_e_apagar(): void
    {
        $sec = $this->u(['moderador'], 'Ana');
        $c = app(RecadoService::class)->direta($this->pres, $sec);
        $this->actingAs($this->pres)->post(route('recados.enviar', $c), ['texto' => 'Segue o ofício', 'importante' => '1',
            'anexo' => UploadedFile::fake()->create('oficio.pdf', 120, 'application/pdf')], ['Accept' => 'application/json'])->assertOk();
        $m = Mensagem::firstOrFail();
        $this->assertTrue($m->importante);
        Storage::disk('documentos')->assertExists($m->anexo_caminho);
        $this->actingAs($sec)->get(route('recados.anexo', $m))->assertOk()->assertHeader('content-type', 'application/pdf');
        $outro = $this->u(['moderador'], 'Outro');
        $this->actingAs($outro)->get(route('recados.anexo', $m))->assertNotFound();
        $this->actingAs($this->pres)->post(route('recados.enviar', $c), ['texto' => 'x', 'anexo' => UploadedFile::fake()->create('virus.exe', 10)], ['Accept' => 'application/json'])->assertStatus(422);

        // Só quem escreveu apaga, e só nos primeiros 15 minutos
        $this->actingAs($sec)->postJson(route('recados.apagar', $m))->assertStatus(422);
        $this->actingAs($this->pres)->postJson(route('recados.apagar', $m))->assertOk();
        $this->actingAs($sec)->getJson(route('recados.lista', $c))->assertJsonPath('recados.0.apagada', true)->assertJsonPath('recados.0.texto', null)->assertJsonPath('recados.0.anexo', null);
        $m2 = app(RecadoService::class)->enviar($this->pres, $c, 'antigo');
        $m2->forceFill(['created_at' => now()->subMinutes(20)])->save();
        $this->actingAs($this->pres)->postJson(route('recados.apagar', $m2))->assertStatus(422);
    }

    public function test_silenciar_e_tela_abre(): void
    {
        $sec = $this->u(['moderador'], 'Ana');
        $c = app(RecadoService::class)->direta($this->pres, $sec);
        app(RecadoService::class)->enviar($this->pres, $c, 'oi');
        $this->actingAs($sec)->post(route('recados.silenciar', $c), ['silenciar' => 1])->assertSessionHas('success');
        $this->assertSame(0, app(RecadoService::class)->naoLidos($sec), 'Conversa silenciada não conta no aviso do painel');
        $this->actingAs($sec)->get(route('recados.index', ['c' => $c->id]))->assertOk()->assertSee('Fulano Presidente')->assertSee('rc-recados', false);
    }
}
