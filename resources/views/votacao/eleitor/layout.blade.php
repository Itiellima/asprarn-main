<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Votação ASPRA')</title>
    <link rel="shortcut icon" href="/img/aspra-logo-noname.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body { background: #fff; display: flex; flex-direction: column; min-height: 100vh; font-family: Verdana, Tahoma, sans-serif; }
        .barra-topo { background: #000; color: #fff; font-size: .8rem; }
        .barra-topo a, .barra-topo button { color: #fff; text-decoration: none; background: none; border: 0; padding: 0; font-size: .8rem; }
        .barra-topo .sep { border-left: 1px solid #fff; margin: 0 .6rem; }
        .cabecalho { background: #0a499c; color: #fff; }
        .cabecalho h1 { font-size: 1.9rem; font-weight: 700; margin: 0; }
        .cabecalho .logo { background: #fff; padding: 6px; border-radius: 4px; height: 76px; }
        .menu { background: #083b7e; }
        .menu a { color: #fff; font-weight: 700; font-size: .85rem; text-decoration: none; padding: .9rem 1.4rem; display: inline-block; letter-spacing: .03em; }
        .menu a.ativo, .menu a:hover { background: rgba(255,255,255,.15); }
        .trilha { font-size: .85rem; color: #555; }
        .trilha a { color: #555; }
        .aviso-sistema { background: #eef4fb; border-left: 4px solid #0a499c; font-size: .85rem; }
        table.cedula th { background: #0a499c; color: #fff; text-align: center; text-transform: uppercase; font-size: .85rem; }
        table.cedula td { vertical-align: middle; }
        .foto { width: 90px; height: 90px; object-fit: cover; background: #fff; border: 1px solid #ddd; }
        .foto-texto { width: 90px; height: 90px; display: flex; align-items: center; justify-content: center; text-align: center; font-size: 1.15rem; line-height: 1.1; border: 1px solid #ddd; background: #fff; }
        .btn-votar { background: #0a499c; color: #fff; font-weight: 700; padding: .7rem 1.6rem; }
        .btn-votar:hover { background: #083b7e; color: #fff; }
        .rodape { background: #0a499c; color: #fff; font-size: .75rem; margin-top: auto; }
        .rodape a { color: #fff; }
    </style>
</head>
<body>
    @php
        // Associado logado (área do associado) ou sessão aberta com CPF + código
        $conta = auth()->user()?->associado_id ? auth()->user() : null;
        $votante = $conta ? ['nome' => $conta->name] : session('votante');
    @endphp
    <div class="barra-topo py-1"><div class="container-fluid px-4 d-flex justify-content-end align-items-center">
        @if ($votante)
            <span>Acessando como: <strong>{{ $votante['nome'] }}</strong></span><span class="sep"></span>
            @unless ($conta)<span>Sessão expira em: <strong id="expira">{{ \App\Http\Middleware\VotanteAutenticado::MINUTOS }}m00s</strong></span><span class="sep"></span>@endunless
        @endif
        <a href="#ajuda" data-bs-toggle="modal">Ajuda</a>
        @if ($conta)<span class="sep"></span><a href="{{ route('dashboard') }}">Voltar ao sistema</a>
        @elseif ($votante)<span class="sep"></span><form method="POST" action="{{ route('votacao.sair') }}" class="d-inline">@csrf<button>Sair</button></form>@endif
    </div></div>

    <div class="cabecalho"><div class="container-fluid px-4 py-3 d-flex justify-content-between align-items-center">
        <div><h1>Votação ASPRA</h1><div class="small">{{ config('votacao.entidade') }}</div></div>
        <img src="/img/Aspra.png" alt="ASPRA PM/RN" class="logo d-none d-sm-block">
    </div></div>
    <div class="menu"><div class="container-fluid px-3">
        @if ($votante)<a href="{{ route('votacao.lista') }}" class="{{ request()->routeIs('votacao.lista', 'votacao.cedula', 'votacao.confirmar', 'votacao.comprovante') ? 'ativo' : '' }}">VOTAÇÃO</a>@else<a class="ativo">ENTRAR</a>@endif
    </div></div>

    <main class="container-fluid px-4 py-3">
        <div class="aviso-sistema p-2 mb-3"><i class="bi bi-robot"></i> Este é um <strong>sistema automático</strong> de votação da ASPRA PM/RN, não um atendimento por pessoa. Em caso de dúvida, procure a Comissão Eleitoral.</div>
        @if (session('success'))<div class="alert alert-info py-2 fw-semibold">{{ session('success') }}</div>@endif
        @if (session('error'))<div class="alert alert-danger py-2">{{ session('error') }}</div>@endif
        @if (session('aviso'))<div class="alert alert-warning py-2">{{ session('aviso') }}</div>@endif
        @if ($errors->any())<div class="alert alert-danger py-2"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
        @yield('content')
    </main>

    <footer class="rodape"><div class="container-fluid px-4 py-3 d-flex justify-content-between">
        <div><strong>Votação ASPRA</strong><br>Associação dos Praças da Polícia Militar do RN</div>
        <div><a href="#topo" onclick="scrollTo(0,0);return false">Topo da página</a></div>
    </div></footer>

    <div class="modal fade" id="ajuda" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title">Como votar</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body small">
            <ol>
                <li>Entre no sistema da ASPRA com a sua senha (área do associado) ou, se não tiver acesso, com o seu CPF e o código que a Comissão Eleitoral lhe entregou.</li>
                <li>Clique em <strong>VOTAÇÃO</strong>, no alto, à esquerda.</li>
                <li>Escolha a votação e clique em <strong>VOTAR</strong> ao lado da chapa, do candidato ou da resposta.</li>
                <li>Confira e confirme. Depois de confirmado, o voto não pode ser mudado.</li>
                <li>Guarde o comprovante. Ele não mostra em quem você votou.</li>
            </ol>
            O voto é secreto: o sistema registra que você votou, mas não em quem. Não existe voto por procuração.
        </div>
    </div></div></div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/js/bootstrap.bundle.min.js"></script>
    @if ($votante && !$conta)
        <script>
            (() => { let s = {{ \App\Http\Middleware\VotanteAutenticado::MINUTOS * 60 }}; const el = document.getElementById('expira');
                setInterval(() => { s = Math.max(0, s - 1); el.textContent = Math.floor(s / 60) + 'm' + String(s % 60).padStart(2, '0') + 's'; if (!s) location.reload(); }, 1000); })();
        </script>
    @endif
</body>
</html>
