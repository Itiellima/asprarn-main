<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Listas do sistema editáveis em Administração → Cadastros do sistema (tabela listas_opcoes).
 * Cada lista tem um padrão (o que estava fixo no código), usado enquanto a tabela não existe ou está vazia.
 * Opção "fixa" é usada pela lógica do sistema: pode mudar o nome, não pode ser desativada nem apagada.
 */
class Opcoes
{
    /** Listas, com título, explicação, se o usuário pode criar opções novas e o padrão (chave => rótulo) */
    public static function catalogo(): array
    {
        return [
            'situacao_militar' => ['Situação militar', 'Situação do militar na corporação (ativa, reserva, reformado, pensionista...), na ficha do associado.', true, [
                'ativo' => 'Militar da ativa', 'reserva' => 'Reserva remunerada', 'reformado' => 'Reformado', 'pensionista' => 'Pensionista']],
            'motivo_desfiliacao' => ['Motivos de desfiliação', 'Oferecidos ao desfiliar um associado e na conferência das desfiliações.', true, [
                'a_pedido' => 'A pedido do associado', 'saiu_folha' => 'Saiu da folha de pagamento', 'falecimento' => 'Falecimento',
                'inadimplencia' => 'Inadimplência', 'outra_entidade' => 'Filiou-se a outra entidade', 'exclusao' => 'Exclusão pela diretoria', 'outro' => 'Outro']],
            'categoria_associado' => ['Categorias de associado', 'Categoria na ficha do associado. Marque "vota" nas que votam nas assembleias e eleições.', true, [
                'efetivo' => 'Efetivo', 'viuva_efetiva' => 'Viúva(o) efetiva(o)', 'benemerito' => 'Benemérito', 'honorario' => 'Honorário', 'aluno' => 'Aluno']],
            'cargo_regional' => ['Cargos nas regionais', 'Sugestões para o cargo de quem atua numa regional (Presidente, Vice, Tesoureiro...).', true, [
                'presidente' => 'Presidente', 'vice' => 'Vice-presidente', 'tesoureiro' => 'Tesoureiro', 'secretario' => 'Secretário']],
            'cargo_conselho' => ['Cargos no Conselho Fiscal', 'Os cargos do Estatuto (arts. 41 e 44). O sistema usa cada um para saber quem vota: pode mudar o nome, não criar nem apagar.', false, [
                'presidente' => 'Presidente do Conselho (vota só no empate)', 'secretario' => 'Secretário (membro efetivo)', 'efetivo' => 'Membro efetivo',
                'suplente_convocado' => 'Suplente convocado (no lugar de efetivo)', 'suplente' => 'Suplente (acompanha, não vota)']],
        ];
    }

    /** Opções que o sistema usa na lógica (não podem ser desativadas) */
    public const FIXAS = [
        'categoria_associado' => ['efetivo', 'viuva_efetiva'],
        'cargo_conselho' => ['presidente', 'secretario', 'efetivo', 'suplente_convocado', 'suplente'],
        'motivo_desfiliacao' => ['outro'],
    ];

    /** Padrão de "extra" (ex.: quais categorias votam) */
    public const EXTRAS = ['categoria_associado' => ['efetivo' => ['vota' => true], 'viuva_efetiva' => ['vota' => true]]];

    /** chave => rótulo, na ordem cadastrada */
    public static function de(string $lista, bool $soAtivas = true): array
    {
        return self::linhas($lista)->filter(fn ($l) => !$soAtivas || $l->ativo)->pluck('rotulo', 'chave')->all();
    }

    /** Só os rótulos (para listas cujo valor gravado é o próprio texto, como motivos e cargos da regional) */
    public static function rotulos(string $lista, bool $soAtivas = true): array
    {
        return array_values(self::de($lista, $soAtivas));
    }

    public static function rotulo(string $lista, ?string $chave): ?string
    {
        return $chave === null ? null : (self::de($lista, false)[$chave] ?? $chave);
    }

    /** Chaves com uma marca no "extra" (ex.: categorias que votam) */
    public static function comMarca(string $lista, string $marca): array
    {
        return self::linhas($lista)->filter(fn ($l) => $l->ativo && !empty($l->extra[$marca]))->pluck('chave')->values()->all();
    }

    private static function linhas(string $lista)
    {
        $todas = once(function () {
            if (!Schema::hasTable('listas_opcoes')) {
                return collect();
            }

            return DB::table('listas_opcoes')->orderBy('ordem')->orderBy('id')->get()
                ->map(function ($l) {
                    $l->ativo = (bool) $l->ativo;
                    $l->extra = $l->extra ? (json_decode($l->extra, true) ?: []) : [];

                    return $l;
                })->groupBy('lista');
        });

        if ($todas->has($lista)) {
            return $todas->get($lista);
        }

        // Sem cadastro ainda: o padrão
        $padrao = self::catalogo()[$lista][3] ?? [];

        return collect($padrao)->map(fn ($rotulo, $chave) => (object) ['chave' => $chave, 'rotulo' => $rotulo, 'ativo' => true,
            'extra' => self::EXTRAS[$lista][$chave] ?? []])->values();
    }
}
