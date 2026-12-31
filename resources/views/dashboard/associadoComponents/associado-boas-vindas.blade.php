{{-- Início acolhedor da Minha Página: saudação e atalhos grandes, com palavras simples --}}
@php
    $hora = (int) now()->format('H');
    $saudacao = $hora < 12 ? 'Bom dia' : ($hora < 18 ? 'Boa tarde' : 'Boa noite');
    $primeiro = \Illuminate\Support\Str::of(auth()->user()->name)->lower()->title()->explode(' ')->first();
    $assocId = auth()->user()->associado_id;
    $abertas = \Illuminate\Support\Facades\Schema::hasTable('cobrancas') ? \App\Models\Cobranca::where('associado_id', $assocId)->where('status', 'pendente')->count() : 0;
    $guias = \Illuminate\Support\Facades\Schema::hasTable('convenio_guias') ? \App\Models\ConvenioGuia::where('associado_id', $assocId)->where('status', 'autorizada')->whereDate('validade', '>=', today())->count() : 0;
    $avisos = \App\Models\Notificacao::where('associado_id', $assocId)->where('lida', false)->count();
@endphp
<div class="mb-4">
    <div class="p-4 rounded-4 text-white mb-3 shadow-sm" style="background: linear-gradient(135deg, #0a499c, #1565c0);">
        <div class="fs-3 fw-semibold">{{ $saudacao }}, {{ $primeiro }}! 👋</div>
        <div>Que bom ter você aqui. A ASPRA cuida de quem cuida e protege a nossa sociedade.</div>
        @if ($avisos)<a href="{{ route('minha-area.avisos') }}" class="btn btn-warning fw-semibold mt-3"><i class="bi bi-bell-fill"></i> Você tem {{ $avisos }} {{ $avisos === 1 ? 'aviso novo' : 'avisos novos' }} · Ver <i class="bi bi-chevron-right"></i></a>@endif
    </div>
    <div class="row g-3">
        @foreach ([
            ['minha-area.servicos', 'bi-ui-checks-grid', 'O que você precisa?', 'Serviços e pedidos', null],
            ['minha-area.atendimento', 'bi-calendar-check', 'Marcar atendimento', 'Advogado, secretaria…', null],
            ['minha-area.convenios', 'bi-heart-pulse', 'Convênios', $guias ? "{$guias} guia(s) válida(s)" : 'Clínica, dentista…', null],
            ['minhas-cobrancas.index', 'bi-cash-coin', 'Mensalidade', $abertas ? "{$abertas} em aberto" : 'Tudo em dia', $abertas ? 'warning' : null],
            ['meus-processos.index', 'bi-bank2', 'Meus processos', 'Acompanhe aqui', null],
            ['minha-area.jogos', 'bi-controller', 'Espaço de lazer', 'Jogos para toda a família', null],
        ] as [$rota, $icone, $titulo, $sub, $cor])
            @if (\Illuminate\Support\Facades\Route::has($rota))
                <div class="col-6 col-md-4 col-lg-2">
                    <a href="{{ route($rota) }}" class="card h-100 text-center text-decoration-none shadow-sm boas-card {{ $cor ? 'border-' . $cor : '' }}">
                        <div class="card-body py-3"><div class="fs-1 text-primary"><i class="bi {{ $icone }}"></i></div><div class="fw-semibold text-dark">{{ $titulo }}</div><div class="small {{ $cor ? 'text-' . $cor . ' fw-semibold' : 'text-muted' }}">{{ $sub }}</div></div>
                    </a>
                </div>
            @endif
        @endforeach
    </div>
</div>
<style>.boas-card{transition:transform .15s, box-shadow .15s}.boas-card:hover{transform:translateY(-3px);box-shadow:0 .5rem 1rem rgba(10,73,156,.15)!important}</style>
{{-- Convite para instalar o app da ASPRA (some quando já está instalado ou quando o associado dispensa) --}}
<div class="alert shadow-sm d-none mt-2 mb-3" id="instalar-app" style="background:#0a499c;color:#fff">
    <div class="d-flex align-items-center gap-3 flex-wrap">
        <img src="/icons/icon-192.png" alt="" width="48" height="48" class="rounded">
        <div class="flex-grow-1"><b>Tenha a ASPRA no seu celular</b>
            <div class="small" id="instalar-texto">Instale o app: abre direto na sua Minha Página e avisa você das novidades.</div></div>
        <button class="btn btn-light btn-sm d-none" id="instalar-botao"><i class="bi bi-download"></i> Instalar o app</button>
        <button class="btn btn-sm btn-outline-light" id="instalar-fechar" aria-label="Agora não">Agora não</button>
    </div>
</div>
<script>
(function () {
    const box = document.getElementById('instalar-app');
    const instalado = window.matchMedia('(display-mode: standalone)').matches || window.matchMedia('(display-mode: fullscreen)').matches || navigator.standalone || document.referrer.startsWith('android-app://');
    let dispensado = false; try { dispensado = localStorage.getItem('aspraAppDispensado') === '1'; } catch (e) {}
    if (instalado || dispensado) return;
    const ios = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    if (ios) {
        document.getElementById('instalar-texto').innerHTML = 'No iPhone: abra no <b>Safari</b>, toque em <b>Compartilhar</b> <i class="bi bi-box-arrow-up"></i> e depois em <b>Adicionar à Tela de Início</b>.';
        box.classList.remove('d-none');
    }
    let pedido = null;
    window.addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); pedido = e; box.classList.remove('d-none'); document.getElementById('instalar-botao').classList.remove('d-none'); });
    document.getElementById('instalar-botao').onclick = async () => { if (!pedido) return; pedido.prompt(); await pedido.userChoice; pedido = null; box.classList.add('d-none'); };
    document.getElementById('instalar-fechar').onclick = () => { box.classList.add('d-none'); try { localStorage.setItem('aspraAppDispensado', '1'); } catch (e) {} };
})();
</script>
