<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** O layout principal já mostra as mensagens de sucesso e de erro: a tela que repete faz a mensagem aparecer duas vezes */
class MensagemUnicaTest extends TestCase
{
    use RefreshDatabase;

    public function test_mensagem_da_loja_aparece_uma_vez(): void
    {
        $this->seed(RoleSeeder::class);
        $pres = User::factory()->create();
        $pres->assignRole('presidente');
        $pres->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();

        foreach (['success' => 'Produto salvo.', 'error' => 'Não foi possível salvar.'] as $tipo => $texto) {
            $html = $this->actingAs($pres)->withSession([$tipo => $texto])->get(route('loja.produtos'))->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, $texto));
        }
    }

    public function test_tela_que_herda_do_layout_principal_nao_repete_a_mensagem(): void
    {
        $repetem = collect(File::allFiles(resource_path('views')))
            ->filter(fn ($f) => preg_match('/@extends\([\'"](layouts\.main|contador\._layout|diretoria\.components\.layout|financeiro\.components\.layout)[\'"]\)/', $f->getContents())
                && preg_match('/\{\{\s*session\(\'(success|error)\'\)\s*\}\}/', $f->getContents()))
            ->map(fn ($f) => $f->getRelativePathname())->values()->all();

        $this->assertSame([], $repetem);
    }
}
