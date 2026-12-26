<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quem tem duas contas (a da equipe/presidência e a pessoal de associado): os acessos do cargo na Diretoria
 * ficam só na conta da equipe. A conta de associado só recebe setor se a Presidência marcar à mão.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->boolean('cargo_em_outra_conta')->default(false));
        // Qual conta fica marcada: Usuários → "Cargo na outra conta" (só presidentes). O repositório é público: sem e-mails aqui.
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('cargo_em_outra_conta'));
    }
};
