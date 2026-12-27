<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * No Laravel, "throttle:X,Y" sem o 3º parâmetro soma os acessos de todas as rotas num contador só, por pessoa ou por IP.
 * Quem deixava o chat do site aberto, por exemplo, podia ser bloqueado no "Primeiro acesso".
 */
class LimitesDeAcessoTest extends TestCase
{
    public function test_toda_rota_do_sistema_com_limite_tem_contador_proprio(): void
    {
        $semNome = [];
        foreach (Route::getRoutes() as $rota) {
            foreach ($rota->gatherMiddleware() as $m) {
                if (is_string($m) && preg_match('/^throttle:\d+,\d+$/', $m) && str_starts_with($rota->getActionName(), 'App\\')) {
                    $semNome[] = $rota->uri();
                }
            }
        }
        $this->assertSame([], $semNome, 'Dê um nome ao limite destas rotas (ex.: throttle:10,1,nome-da-rota)');
    }

    public function test_uso_de_uma_rota_nao_bloqueia_outra(): void
    {
        foreach (range(1, 12) as $i) {
            $this->get('/conferir-presenca')->assertOk();
        }
        $this->assertNotSame(429, $this->post(route('primeiro-acesso.confirmar'), [])->status());
    }
}
