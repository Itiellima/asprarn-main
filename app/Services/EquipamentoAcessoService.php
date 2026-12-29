<?php

namespace App\Services;

use App\Models\EquipamentoAcesso;
use App\Models\SessaoAcesso;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Identifica o aparelho de cada entrada no sistema. O navegador recebe uma marca (cookie de 5 anos, só leitura
 * do servidor); o banco guarda só o hash dela. Com a marca, o acesso aparece com o nome que a Presidência deu.
 */
class EquipamentoAcessoService
{
    public const COOKIE = 'aspra_aparelho';

    /** Hash da marca deste navegador; cria a marca se ainda não houver */
    public function marcaDoNavegador(Request $r): string
    {
        $marca = (string) $r->cookie(self::COOKIE);
        if (strlen($marca) < 32) {
            $marca = Str::random(48);
            Cookie::queue(Cookie::make(self::COOKIE, $marca, 60 * 24 * 365 * 5, null, null, null, true, false, 'lax'));
        }

        return hash('sha256', $marca);
    }

    /** Dados da entrada: marca, aparelho com nome e IP com nome */
    public function identificar(Request $r): array
    {
        if (!Schema::hasTable('equipamentos_acesso')) {
            return [];
        }
        $hash = $this->marcaDoNavegador($r);

        return [
            'marca_hash' => $hash,
            'equipamento_id' => EquipamentoAcesso::where('tipo', 'aparelho')->where('ativo', true)->where('marca_hash', $hash)->value('id'),
            'rede_id' => $r->ip() ? EquipamentoAcesso::where('tipo', 'ip')->where('ativo', true)->where('ip', $r->ip())->value('id') : null,
        ];
    }

    /** Dá nome ao aparelho de uma entrada (e aplica o nome às entradas anteriores do mesmo aparelho) */
    public function nomearAparelho(SessaoAcesso $s, string $nome, bool $daAspra, ?int $por): EquipamentoAcesso
    {
        abort_unless($s->marca_hash, 422, 'Esta entrada é anterior à marcação dos aparelhos.');
        $e = EquipamentoAcesso::updateOrCreate(['marca_hash' => $s->marca_hash],
            ['tipo' => 'aparelho', 'nome' => $nome, 'da_aspra' => $daAspra, 'ativo' => true, 'cadastrado_por' => $por]);
        SessaoAcesso::where('marca_hash', $s->marca_hash)->update(['equipamento_id' => $e->id]);

        return $e;
    }

    public function nomearIp(string $ip, string $nome, bool $daAspra, ?int $por): EquipamentoAcesso
    {
        $e = EquipamentoAcesso::where('tipo', 'ip')->where('ip', $ip)->first() ?? new EquipamentoAcesso(['tipo' => 'ip', 'ip' => $ip]);
        $e->fill(['nome' => $nome, 'da_aspra' => $daAspra, 'ativo' => true, 'cadastrado_por' => $por])->save();
        SessaoAcesso::where('ip', $ip)->update(['rede_id' => $e->id]);

        return $e;
    }
}
