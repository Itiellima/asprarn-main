<?php

namespace App\Http\Controllers\Ia;

use App\Http\Controllers\Controller;
use App\Models\IaConectorToken;
use App\Models\IaConfiguracao;
use App\Models\IaUso;
use App\Services\AuditoriaService;
use App\Services\Ia\IaService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

/** Inteligência artificial: configuração (Presidência), assistente da equipe e chaves do conector */
class IaController extends Controller
{
    public function __construct(private IaService $ia)
    {
    }

    // ---------- Configuração (presidentes e admin) ----------

    public function config()
    {
        $c = $this->ia->config();

        return view('ia.config', [
            'c' => $c,
            'chaveAnthropic' => filled(config('services.ia.anthropic_key')),
            'chaveOpenAi' => filled(config('services.ia.openai_key')),
            'perfis' => Role::whereNotIn('name', ['associado', 'user'])->orderBy('name')->pluck('name'),
            'usosMes' => IaUso::with('user')->where('created_at', '>=', now()->startOfMonth())
                ->selectRaw('user_id, provedor, count(*) as n, sum(tokens_entrada) as entrada, sum(tokens_saida) as saida, sum(case when sucesso then 0 else 1 end) as falhas')
                ->groupBy('user_id', 'provedor')->get(),
            'tokens' => IaConectorToken::with('user')->whereNull('revogado_em')->latest()->get(),
            'liberacoes' => \App\Models\Auditoria::where('evento', 'ia_dados_liberados')->latest('id')->limit(20)->get(),
        ]);
    }

    public function salvarConfig(Request $request, AuditoriaService $auditoria)
    {
        $d = $request->validate([
            'ativo' => ['nullable', 'boolean'],
            'conector_ativo' => ['nullable', 'boolean'],
            'provedor' => ['required', Rule::in(array_keys(IaConfiguracao::PROVEDORES))],
            'modelo' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9._:\/-]+$/'],
            'perfis' => ['array'], 'perfis.*' => ['string', 'exists:roles,name'],
            'funcoes' => ['array'], 'funcoes.*' => [Rule::in(array_keys(IaConfiguracao::FUNCOES))],
            'limite_mensal' => ['required', 'integer', 'min:0', 'max:100000'],
            'mascarar_dados' => ['nullable', 'boolean'],
            'conector_validade_dias' => ['required', 'integer', 'min:0', 'max:365'],
            'instrucoes' => ['nullable', 'string', 'max:4000'],
            'nivel_dados' => ['required', Rule::in(array_keys(IaConfiguracao::NIVEIS))],
            'perfis_liberam_dados' => ['array'], 'perfis_liberam_dados.*' => ['string', 'exists:roles,name'],
        ]);
        $c = $this->ia->config();
        $antes = $c->only(['ativo', 'conector_ativo', 'provedor', 'modelo', 'limite_mensal', 'mascarar_dados', 'nivel_dados', 'perfis_liberam_dados']);
        $c->update([
            'ativo' => (bool) ($d['ativo'] ?? false), 'conector_ativo' => (bool) ($d['conector_ativo'] ?? false),
            'provedor' => $d['provedor'], 'modelo' => $d['modelo'],
            'perfis' => array_values(array_diff($d['perfis'] ?? [], ['associado', 'user'])), // associado nunca usa
            'funcoes' => $d['funcoes'] ?? [], 'limite_mensal' => $d['limite_mensal'],
            'mascarar_dados' => (bool) ($d['mascarar_dados'] ?? false), 'conector_validade_dias' => $d['conector_validade_dias'],
            'instrucoes' => $d['instrucoes'] ?? null, 'nivel_dados' => (int) $d['nivel_dados'],
            'perfis_liberam_dados' => array_values(array_diff($d['perfis_liberam_dados'] ?? [], ['associado', 'user', 'estagiario'])),
        ]);
        $auditoria->registrar('configuracao_alterada', ['recurso_tipo' => 'IaConfiguracao', 'recurso_id' => $c->id,
            'recurso_descricao' => 'Inteligência artificial: ' . json_encode(['antes' => $antes, 'depois' => $c->only(array_keys($antes))], JSON_UNESCAPED_UNICODE)]);

        return redirect()->route('ia.config')->with('success', 'Configuração da IA salva.');
    }

    /** A Presidência revoga a chave de qualquer pessoa (ex.: saiu da equipe) */
    public function revogarQualquer(AuditoriaService $auditoria, IaConectorToken $token)
    {
        $token->update(['revogado_em' => now()]);
        $auditoria->registrar('configuracao_alterada', ['recurso_tipo' => 'IaConectorToken', 'recurso_id' => $token->id,
            'recurso_descricao' => "Chave do conector revogada: {$token->nome} de {$token->user?->name}"]);

        return back()->with('success', 'Chave revogada.');
    }

    // ---------- Assistente (equipe) ----------

    public function assistente(Request $request)
    {
        abort_unless($this->ia->pode($request->user(), 'assistente'), 403, 'O assistente de IA não está ligado para o seu perfil.');

        return view('ia.assistente', ['usos' => $this->ia->usosNoMes($request->user()), 'limite' => $this->ia->config()->limite_mensal]);
    }

    public function gerar(Request $request)
    {
        $d = $request->validate([
            'funcao' => ['required', Rule::in(array_keys(IaConfiguracao::FUNCOES))],
            'instrucao' => ['nullable', 'string', 'max:4000'],
            'texto' => ['nullable', 'string', 'max:60000'],
            'contexto_tipo' => ['nullable', Rule::in(['protocolo_processo', 'whatsapp_conversa', 'juridico_caso'])],
            'contexto_id' => ['nullable', 'integer'],
            'liberar_dados' => ['nullable', 'boolean'],
            'motivo_liberacao' => ['nullable', 'string', 'max:500'],
        ]);
        try {
            $r = $this->ia->gerar($request->user(), $d['funcao'], $d);
        } catch (DomainException $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }

        return response()->json($r + ['aviso' => 'Texto gerado por IA: confira tudo antes de usar. Quem assina ou envia é você.']);
    }

    // ---------- Conector: as chaves da própria pessoa ----------

    public function conector(Request $request)
    {
        $c = $this->ia->config();
        abort_unless($c->conector_ativo && $request->user()->hasAnyRole($c->perfis ?? []), 403, 'O conector não está ligado para o seu perfil.');

        return view('ia.conector', [
            'tokens' => IaConectorToken::where('user_id', $request->user()->id)->latest()->get(),
            'novaChave' => session('nova_chave'),
            'validade' => $c->conector_validade_dias,
        ]);
    }

    public function gerarChave(Request $request, AuditoriaService $auditoria)
    {
        $c = $this->ia->config();
        abort_unless($c->conector_ativo && $request->user()->hasAnyRole($c->perfis ?? []), 403);
        $d = $request->validate(['nome' => ['nullable', 'string', 'max:80']]);
        [$token, $chave] = IaConectorToken::gerar($request->user(), $d['nome'] ?? 'Claude', (int) $c->conector_validade_dias);
        $auditoria->registrar('acesso_criado', ['recurso_tipo' => 'IaConectorToken', 'recurso_id' => $token->id,
            'recurso_descricao' => "Chave do conector de IA criada: {$token->nome}"]);

        // A chave aparece só uma vez (fica na sessão só para a próxima tela)
        return redirect()->route('ia.conector')->with('nova_chave', $chave);
    }

    public function revogarMinha(Request $request, AuditoriaService $auditoria, IaConectorToken $token)
    {
        abort_unless((int) $token->user_id === (int) $request->user()->id, 403);
        $token->update(['revogado_em' => now()]);
        $auditoria->registrar('configuracao_alterada', ['recurso_tipo' => 'IaConectorToken', 'recurso_id' => $token->id,
            'recurso_descricao' => "Chave do conector revogada pelo dono: {$token->nome}"]);

        return back()->with('success', 'Chave revogada. O Claude que usava essa chave perde o acesso na hora.');
    }
}
