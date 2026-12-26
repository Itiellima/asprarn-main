<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\Auditoria;
use App\Models\Juridico\Publicacao;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** "Jurídico informa": equipe escreve, Coordenador(a) publica; Minha Página, site (se aberta) e aviso opcional */
class JuridicoInformaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Queue::fake();
    }

    private function equipe(array $perfis): User
    {
        $u = User::factory()->create(['two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('x'), 'oab' => '1234']);
        $u->assignRole($perfis);

        return $u;
    }

    private function associado(): User
    {
        $a = Associado::forceCreate(['nome' => 'JOSÉ DA SILVA', 'cpf' => '52998224725']);
        $u = User::factory()->create(['associado_id' => $a->id]);
        $u->assignRole('associado');

        return $u;
    }

    public function test_advogado_escreve_e_envia_coordenador_publica_e_avisa(): void
    {
        $adv = $this->equipe(['advogado']);
        $coord = $this->equipe(['advogado', 'coordenador_juridico']);
        $associado = $this->associado();

        $this->actingAs($adv)->post(route('juridico.publicacoes.store'), ['tipo' => 'orientacao', 'titulo' => 'Como pedir a revisão da promoção', 'texto' => 'Passo a passo...', 'depois' => 'enviar'])
            ->assertSessionHas('success');
        $p = Publicacao::firstOrFail();
        $this->assertSame('aguardando', $p->status);
        // Advogado não publica
        $this->actingAs($adv)->post(route('juridico.publicacoes.decidir', $p), ['acao' => 'publicar'])->assertSessionHas('error');
        $this->actingAs($associado)->get(route('minha-area.juridico-informa'))->assertOk()->assertDontSee('Como pedir a revisão da promoção');

        $this->actingAs($coord)->post(route('juridico.publicacoes.decidir', $p), ['acao' => 'publicar', 'avisar' => '1'])->assertSessionHas('success');
        $p->refresh();
        $this->assertSame('publicada', $p->status);
        $this->assertSame(1, $p->avisados);
        $this->assertTrue(Auditoria::where('evento', 'juridico_publicacao_publicar')->where('user_id', $coord->id)->exists());

        $this->actingAs($associado)->get(route('minha-area.juridico-informa'))->assertOk()->assertSee('Como pedir a revisão da promoção');
        $this->actingAs($associado)->get(route('minha-area.juridico-informa.show', $p))->assertOk()->assertSee('Passo a passo...');
    }

    public function test_site_publico_so_mostra_as_abertas(): void
    {
        $coord = $this->equipe(['advogado', 'coordenador_juridico']);
        $this->actingAs($coord)->post(route('juridico.publicacoes.store'), ['tipo' => 'video', 'titulo' => 'Vídeo: seus direitos na reforma', 'link_video' => 'https://www.youtube.com/watch?v=abcdefghijk', 'aberta' => '1', 'depois' => 'publicar'])->assertSessionHas('success');
        $this->actingAs($coord)->post(route('juridico.publicacoes.store'), ['tipo' => 'aviso', 'titulo' => 'Aviso interno aos associados', 'depois' => 'publicar'])->assertSessionHas('success');
        auth()->logout();

        $this->get(route('juridico-informa.publico'))->assertOk()->assertSee('Vídeo: seus direitos na reforma')->assertDontSee('Aviso interno aos associados');
        $video = Publicacao::where('tipo', 'video')->first();
        $this->get(route('juridico-informa.publico.show', $video))->assertOk()->assertSee('youtube-nocookie.com/embed/abcdefghijk');
        $this->get(route('juridico-informa.publico.show', Publicacao::where('tipo', 'aviso')->first()))->assertNotFound();
    }

    public function test_devolver_e_retirar_do_ar_com_motivo(): void
    {
        $sec = $this->equipe(['secretaria_juridica']);
        $coord = $this->equipe(['advogado', 'coordenador_juridico']);
        $this->actingAs($sec)->post(route('juridico.publicacoes.store'), ['tipo' => 'divulgacao', 'titulo' => 'Vitória na ação das promoções', 'depois' => 'enviar']);
        $p = Publicacao::firstOrFail();

        $this->actingAs($coord)->post(route('juridico.publicacoes.decidir', $p), ['acao' => 'devolver'])->assertSessionHasErrors('motivo');
        $this->actingAs($coord)->post(route('juridico.publicacoes.decidir', $p), ['acao' => 'devolver', 'motivo' => 'Tirar o nome do associado'])->assertSessionHas('success');
        $this->assertSame('recusada', $p->fresh()->status);

        // Autor ajusta e reenvia; coordenação publica e depois retira
        $this->actingAs($sec)->put(route('juridico.publicacoes.update', $p), ['tipo' => 'divulgacao', 'titulo' => 'Vitória na ação das promoções (ajustado)', 'depois' => 'enviar'])->assertSessionHas('success');
        $this->assertSame('aguardando', $p->fresh()->status);
        $this->actingAs($coord)->post(route('juridico.publicacoes.decidir', $p), ['acao' => 'publicar'])->assertSessionHas('success');
        $this->actingAs($coord)->post(route('juridico.publicacoes.decidir', $p), ['acao' => 'retirar', 'motivo' => 'Decisão foi reformada'])->assertSessionHas('success');
        $this->assertSame('arquivada', $p->fresh()->status);
    }

    public function test_associado_nao_entra_na_area_da_equipe(): void
    {
        $this->assertContains($this->actingAs($this->associado())->get(route('juridico.publicacoes.index'))->status(), [302, 403]);
        $this->actingAs($this->equipe(['estagiario']))->get(route('juridico.publicacoes.index'))->assertOk()->assertSee('Enviar ao Coordenador');
    }
}
