{{-- Ações judiciais: desde a unificação (24/12/2026) ficam no Jurídico, como casos coletivos.
     As que estavam cadastradas aqui foram levadas para lá com os mesmos associados. --}}
<div class="container mb-3">
    <div class="card shadow-sm border-0">
        <div class="card-header bg-primary text-white text-center py-2"><strong>Ações judiciais</strong></div>
        <div class="card-body text-center">
            <p class="mb-2">As ações judiciais agora são <strong>casos do Jurídico</strong>. As que estavam nesta lista foram levadas para lá, com os mesmos associados.</p>
            @if (auth()->user()->ehEquipeJuridica())
                <a href="{{ route('juridico.casos.index') }}" class="btn btn-sm btn-primary">Abrir os casos no Jurídico</a>
            @else
                <p class="text-muted small mb-0">Quem cadastra e acompanha é a equipe jurídica.</p>
            @endif
        </div>
    </div>
</div>
