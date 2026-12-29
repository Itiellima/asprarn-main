@extends('layouts.main')

@section('title', 'ASPRA-RN - Conectar ao Claude')

@section('content')
    @include('dashboard.layouts.nav-dashboard')

    <div class="container py-4" style="max-width: 980px">
        <h3 class="mb-1">Conectar o sistema ao seu Claude</h3>
        <p class="text-muted small">Com o conector, você pergunta no Claude coisas como "quais processos estão no meu setor?", "resuma o processo 000012/2026", "procure o ofício do Comando-Geral", "prepare uma reunião da Diretoria amanhã às 9h" ou "faça um rascunho de ofício no processo 000012/2026", e o Claude consulta o sistema da ASPRA em seu nome. Ele vê só o que o seu perfil vê, e só cria <strong>rascunhos</strong>: assinar, enviar, tramitar e marcar a reunião continua sendo com você, no sistema.</p>


        @if ($novaChave)
            <div class="alert alert-warning">
                <strong>Copie agora: esta chave aparece só uma vez.</strong> Não mande por WhatsApp nem e-mail; quem tiver a chave age no sistema em seu nome.
                <div class="mt-2"><label class="small fw-semibold">Endereço do conector (cole no Claude):</label>
                    <div class="input-group input-group-sm"><input id="url-conector" class="form-control font-monospace" readonly value="{{ url('/api/mcp/' . $novaChave) }}">
                        <button type="button" class="btn btn-outline-dark" onclick="navigator.clipboard.writeText(document.getElementById('url-conector').value); this.textContent='Copiado'">Copiar</button></div></div>
            </div>
        @endif

        <div class="card shadow-sm mb-4">
            <div class="card-header bg-primary text-white"><strong>Como adicionar no Claude</strong></div>
            <div class="card-body small">
                <ol class="mb-0">
                    <li>Gere a sua chave aqui embaixo e copie o endereço que aparecer.</li>
                    <li>No Claude (site ou aplicativo), abra <strong>Configurações → Conectores → Adicionar conector personalizado</strong>.</li>
                    <li>Nome: <strong>ASPRA PM/RN</strong>. URL: cole o endereço copiado. Salve.</li>
                    <li>Numa conversa, ligue o conector "ASPRA PM/RN" no menu de ferramentas e peça o que precisar.</li>
                </ol>
                <div class="text-muted mt-2">Outras IAs compatíveis com MCP (e o Claude Code) também podem usar o endereço <code>{{ url('/api/mcp') }}</code> com o cabeçalho <code>Authorization: Bearer &lt;sua chave&gt;</code>. Na conta do Claude que é usada por mais de uma pessoa, cada pessoa deve usar a própria chave, numa conta só dela.</div>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header d-flex justify-content-between align-items-center"><strong>Minhas chaves</strong>
                <form method="POST" action="{{ route('ia.conector.gerar') }}" class="d-flex gap-1">@csrf
                    <input name="nome" class="form-control form-control-sm" placeholder="Nome (ex.: Claude do notebook)" maxlength="80">
                    <button class="btn btn-sm btn-primary text-nowrap">Gerar chave</button></form>
            </div>
            <table class="table table-sm small mb-0"><thead class="table-light"><tr><th>Nome</th><th>Criada</th><th>Último uso</th><th>Vence</th><th>Situação</th><th></th></tr></thead><tbody>
                @forelse ($tokens as $t)
                    <tr><td>{{ $t->nome }} (…{{ $t->final }})</td><td>{{ $t->created_at->format('d/m/Y') }}</td><td>{{ $t->ultimo_uso_em?->format('d/m/Y H:i') ?? '—' }}</td>
                        <td>{{ $t->expira_em?->format('d/m/Y') ?? 'não vence' }}</td>
                        <td>@if ($t->revogado_em)<span class="badge bg-secondary">revogada</span>@elseif (!$t->valida())<span class="badge bg-warning text-dark">vencida</span>@else<span class="badge bg-success">ativa</span>@endif</td>
                        <td>@if ($t->valida())<form method="POST" action="{{ route('ia.conector.revogar', $t) }}">@csrf<button class="btn btn-sm btn-outline-danger py-0">Revogar</button></form>@endif</td></tr>
                @empty<tr><td colspan="6" class="text-muted">Você ainda não tem chave.</td></tr>@endforelse
            </tbody></table>
        </div>
        <p class="small text-muted mt-2">A chave vale por {{ $validade ?: 'tempo indeterminado' }}{{ $validade ? ' dias' : '' }}. Perdeu o computador ou saiu da equipe? Revogue a chave: o acesso acaba na hora. Cada consulta fica registrada.</p>
    </div>
@endsection
