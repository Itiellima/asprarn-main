<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Grupos de despesa (25/12/2026): a tesouraria nomeia os grupos e marca quais são benefício ao associado.
 * Cada categoria de despesa fica num grupo; a Transparência mostra o gasto por grupo e destaca os benefícios.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financeiro_grupos_despesa', function (Blueprint $t) {
            $t->id();
            $t->string('nome', 100);
            $t->boolean('beneficio_associado')->default(false);
            $t->string('descricao', 255)->nullable();
            $t->unsignedSmallInteger('ordem')->default(100);
            $t->boolean('ativo')->default(true);
            $t->timestamps();
        });
        Schema::table('financeiro_categorias', function (Blueprint $t) {
            $t->string('codigo', 10)->nullable()->after('id');   // código do plano de contas (1.1, 3.4, 6.3...)
            $t->foreignId('grupo_id')->nullable()->after('tipo')->constrained('financeiro_grupos_despesa')->nullOnDelete();
        });

        // Plano de contas da tesouraria (planilha de controle financeiro): grupos e nomes de entradas e saídas.
        // Os modelos sem nome da planilha ("Custo 2", "Personalizado 14"...) e os itens de outro ramo
        // (matéria-prima, embalagem, insumos) ficaram de fora. Tudo pode ser renomeado no sistema.
        $agora = now();
        $grupos = [];
        foreach ([
            ['Custos', false], ['Despesas fixas', false], ['Despesas variáveis', false], ['Outras despesas', false],
            ['Benefício ao associado', true],
        ] as $i => [$nome, $beneficio]) {
            $grupos[$nome] = DB::table('financeiro_grupos_despesa')->insertGetId(['nome' => $nome, 'beneficio_associado' => $beneficio,
                'descricao' => $beneficio ? 'Serviços e auxílios que chegam ao associado (jurídico, saúde, convênios...)' : null,
                'ordem' => ($i + 1) * 10, 'created_at' => $agora, 'updated_at' => $agora]);
        }

        $receitas = ['1.1' => 'Mensalidade - Consignações', '1.2' => 'Mensalidade social - PIX', '1.3' => 'Mensalidade social - BOLETO',
            '1.4' => 'Rendimento de Aplicações', '1.5' => 'Capital Social', '1.6' => 'Venda de produtos', '1.7' => 'Doação', '1.8' => 'Complemento',
            '1.9' => 'Sobra exercício anterior', '1.10' => 'Sobra mês anterior', '1.11' => 'Empréstimo', '1.12' => 'Débito em conta', '1.13' => 'Outro'];
        $despesas = [
            'Custos' => ['2.4' => 'FUNDEB'],
            'Despesas fixas' => ['3.1' => 'Aluguel', '3.2' => 'Luz', '3.3' => 'Água e esgoto', '3.4' => 'Folha de Pagamento', '3.5' => 'Vale Transporte/Combustível',
                '3.6' => 'INSS/FGTS', '3.7' => 'Material de Escritório', '3.8' => 'Assessoria Contábil', '3.9' => 'Pró-Labore', '3.10' => 'Internet e Telefone', '3.11' => 'Taxa Condomínio'],
            'Despesas variáveis' => ['4.1' => 'Impostos', '4.2' => 'Marketing/Publicidade', '4.3' => 'Comissão de parceiros', '4.4' => 'Serviços de Terceiros',
                '4.5' => 'Manutenção ASPRA', '4.6' => 'Refeição'],
            'Outras despesas' => ['5.1' => 'Investimentos', '5.2' => 'Tarifas Bancárias', '5.3' => 'Juros', '5.4' => 'Descontos', '5.5' => 'Restituição'],
            'Benefício ao associado' => ['6.1' => 'Farmácia', '6.2' => 'Combustível', '6.3' => 'Honorários Advogado(a)', '6.4' => 'Honorários Psicólogo(a)',
                '6.5' => 'Redes sociais', '6.6' => 'Busca processual inteligente', '6.7' => 'Assistência médica', '6.8' => 'Atendimento virtual associados',
                '6.9' => 'IA - Assistência jurídica virtual', '6.10' => 'Total Pass', '6.11' => 'Serviço Odontológico', '6.12' => 'Doação'],
        ];
        $gravar = function (string $codigo, string $nome, string $tipo, ?int $grupo) use ($agora) {
            $existe = DB::table('financeiro_categorias')->where('tipo', $tipo)->whereRaw('LOWER(nome) = ?', [mb_strtolower($nome)])->first();
            if ($existe) {
                // Categoria que já existia: ganha o código e o grupo, sem mudar o nome
                DB::table('financeiro_categorias')->where('id', $existe->id)->update(array_filter(['codigo' => $existe->codigo ?: $codigo,
                    'grupo_id' => $existe->grupo_id ?: $grupo, 'updated_at' => $agora]));
            } else {
                DB::table('financeiro_categorias')->insert(['codigo' => $codigo, 'nome' => $nome, 'tipo' => $tipo, 'grupo_id' => $grupo,
                    'descricao' => $nome === 'FUNDEB'
                        ? 'Taxa que o Governo do RN cobra para descontar as mensalidades em folha e repassar à ASPRA (lançada sozinha ao confirmar a folha de consignações)'
                        : 'Plano de contas da tesouraria', 'created_at' => $agora, 'updated_at' => $agora]);
            }
        };
        foreach ($receitas as $codigo => $nome) {
            $gravar($codigo, $nome, 'receita', null);
        }
        foreach ($despesas as $grupo => $itens) {
            foreach ($itens as $codigo => $nome) {
                $gravar($codigo, $nome, 'despesa', $grupos[$grupo]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('financeiro_categorias', function (Blueprint $t) {
            $t->dropConstrainedForeignId('grupo_id');
            $t->dropColumn('codigo');
        });
        Schema::dropIfExists('financeiro_grupos_despesa');
    }
};
