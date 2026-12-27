{{-- Ativar notificações no celular (app/navegador) neste aparelho: usado na Minha Página e nos Recados da equipe --}}
        <div class="card shadow-sm mb-4" id="app-celular" data-chave="{{ config('services.webpush.publica') }}" data-inscrever="{{ route('app.notificacoes.inscrever') }}" data-sair="{{ route('app.notificacoes.sair') }}" data-testar="{{ route('app.notificacoes.testar') }}">
            <div class="card-body">
                <h5 class="mb-1"><i class="bi bi-phone"></i> Notificações no celular</h5>
                <p class="small text-muted mb-2">{{ $textoCelular ?? 'Ative neste aparelho para receber os avisos da ASPRA' }} como notificação, mesmo com o app fechado. No iPhone, primeiro instale o app na Tela de Início (veja na Minha Página).</p>
                <div id="app-estado" class="small mb-2"></div>
                <button class="btn btn-sm btn-primary d-none" id="app-ativar"><i class="bi bi-bell"></i> Ativar neste aparelho</button>
                <button class="btn btn-sm btn-outline-primary d-none" id="app-testar">Mandar uma notificação de teste</button>
                <button class="btn btn-sm btn-outline-secondary d-none" id="app-desativar">Desativar neste aparelho</button>
            </div>
        </div>
        <script>
        (function () {
            const box = document.getElementById('app-celular'), D = box.dataset, est = document.getElementById('app-estado');
            const csrf = '{{ csrf_token() }}';
            const b = (id) => document.getElementById(id);
            const post = (url, dados) => fetch(url, {method: 'POST', headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, Accept: 'application/json'}, body: JSON.stringify(dados || {}), credentials: 'same-origin'}).then((r) => r.json());
            const chave = (s) => { const p = '='.repeat((4 - s.length % 4) % 4); const r = atob((s + p).replace(/-/g, '+').replace(/_/g, '/')); return Uint8Array.from([...r].map((c) => c.charCodeAt(0))); };
            if (!D.chave) { est.textContent = 'As notificações no celular ainda não foram ligadas pela ASPRA.'; return; }
            if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
                const ios = /iphone|ipad|ipod/i.test(navigator.userAgent);
                est.innerHTML = ios ? 'No iPhone/iPad, instale o app: toque em <b>Compartilhar</b> <i class="bi bi-box-arrow-up"></i> e depois em <b>Adicionar à Tela de Início</b>. Abra pelo ícone da ASPRA e volte aqui.' : 'Este navegador não recebe notificações. Use o Chrome no Android ou o app da ASPRA.';
                return;
            }
            async function mostrar() {
                const reg = await navigator.serviceWorker.ready, sub = await reg.pushManager.getSubscription();
                const negado = Notification.permission === 'denied';
                est.innerHTML = sub ? '<span class="text-success"><i class="bi bi-check-circle"></i> Ativadas neste aparelho.</span>' : (negado ? '<span class="text-danger">As notificações estão bloqueadas nas configurações do aparelho para este site/app.</span>' : 'Ainda não ativadas neste aparelho.');
                b('app-ativar').classList.toggle('d-none', !!sub || negado); b('app-testar').classList.toggle('d-none', !sub); b('app-desativar').classList.toggle('d-none', !sub);
            }
            b('app-ativar').onclick = async () => {
                if (await Notification.requestPermission() !== 'granted') { mostrar(); return; }
                const reg = await navigator.serviceWorker.ready;
                const sub = await reg.pushManager.subscribe({userVisibleOnly: true, applicationServerKey: chave(D.chave)});
                await post(D.inscrever, sub.toJSON()); mostrar();
            };
            b('app-testar').onclick = async () => { const r = await post(D.testar); est.innerHTML = r.ok ? '<span class="text-success">Notificação enviada. Confira o aparelho.</span>' : '<span class="text-danger">Não foi possível enviar agora.</span>'; };
            b('app-desativar').onclick = async () => { const reg = await navigator.serviceWorker.ready, sub = await reg.pushManager.getSubscription(); if (sub) { await post(D.sair, {endpoint: sub.endpoint}); await sub.unsubscribe(); } mostrar(); };
            mostrar();
        })();
        </script>
