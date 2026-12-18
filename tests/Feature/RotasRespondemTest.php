<?php

namespace Tests\Feature;

use App\Models\Associado;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

// Rede de proteção das telas: abre toda rota GET do projeto e falha se alguma der erro 500
// (view com layout errado, método que não existe no controller, SQL que só roda no MySQL...).
// Parâmetros da URL recebem o id de um associado: rotas de outros cadastros dão 404, o que é aceito.
class RotasRespondemTest extends TestCase
{
    use RefreshDatabase;

    public function test_nenhuma_rota_get_do_projeto_da_erro_500(): void
    {
        Storage::fake('documentos');
        Storage::fake('midia');
        Http::fake();
        config(['services.n8n.token' => 'chave-teste']);

        $this->seed(RoleSeeder::class);
        $associado = Associado::forceCreate(['nome' => 'Fulano de Tal', 'cpf' => '52998224725', 'matricula' => '123456']);
        $associado->contato()->create(['email' => 'fulano@exemplo.com']);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $erros = [];
        $testadas = 0;

        foreach (Route::getRoutes() as $rota) {
            $controller = ltrim((string) $rota->getControllerClass(), '\\');

            if (! Str::startsWith($controller, 'App\\Http\\Controllers\\') || ! in_array('GET', $rota->methods())) {
                continue;
            }

            $uri = '/'.ltrim(preg_replace('/\{[^}]+\}/', (string) $associado->id, $rota->uri()), '/');

            if (Str::startsWith($rota->uri(), 'api/')) {
                // Rotas do n8n: chave no cabeçalho, sem login
                $resposta = $this->withHeaders(['x-api-key' => 'chave-teste'])->get($uri);
            } elseif (in_array('auth', $rota->gatherMiddleware())) {
                $resposta = $this->actingAs($admin)->get($uri);
            } else {
                // Rota pública: abre como visitante
                $this->app['auth']->forgetGuards();
                $resposta = $this->get($uri);
            }

            $testadas++;

            if ($resposta->getStatusCode() >= 500) {
                $erros[] = "{$uri} ({$controller}): ".($resposta->exception?->getMessage() ?? $resposta->getStatusCode());
            }
        }

        $this->assertGreaterThan(50, $testadas, 'A lista de rotas veio vazia demais');
        $this->assertSame([], $erros);
    }
}
