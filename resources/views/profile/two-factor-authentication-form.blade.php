<x-action-section>
    <x-slot name="title">
        {{ __('Verificação em duas etapas') }}
    </x-slot>

    <x-slot name="description">
        {{ __('Proteja ainda mais a sua conta com a verificação em duas etapas.') }}
    </x-slot>

    <x-slot name="content">
        {{-- Presidente: a verificação é obrigatória (ExigirDoisFatoresPresidente). O aviso muda sozinho ao confirmar. --}}
        @if ($this->user->hasRole('presidente'))
            @if ($this->user->two_factor_confirmed_at)
                <div class="mb-6 rounded-md border border-green-300 bg-green-50 p-4 text-sm text-green-800">
                    <p class="font-semibold">Verificação em duas etapas ativada. O sistema já está liberado.</p>
                    <p class="mt-1">Antes de sair desta tela, guarde os códigos de recuperação num lugar seguro: eles permitem entrar se você perder o celular.</p>
                    <a href="{{ route('dashboard') }}"
                        class="mt-3 inline-flex items-center px-4 py-2 bg-green-700 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-green-800 transition">
                        Continuar para o painel &rarr;
                    </a>
                </div>
            @else
                <div class="mb-6 rounded-md border border-yellow-300 bg-yellow-50 p-4 text-sm text-yellow-800">
                    Como presidente, você autoriza as ações sensíveis do sistema. Ative a verificação em duas etapas
                    abaixo para continuar: clique em <strong>{{ __('Ativar') }}</strong>, leia o QR Code com o aplicativo
                    autenticador do celular e digite o código de 6 dígitos para confirmar.
                </div>
            @endif
        @endif

        <h3 class="text-lg font-medium text-gray-900">
            @if ($this->enabled)
                @if ($showingConfirmation)
                    {{ __('Conclua a ativação da verificação em duas etapas.') }}
                @else
                    {{ __('A verificação em duas etapas está ativa.') }}
                @endif
            @else
                {{ __('A verificação em duas etapas não está ativa.') }}
            @endif
        </h3>

        <div class="mt-3 max-w-xl text-sm text-gray-600">
            <p>
                {{ __('Com a verificação em duas etapas ativa, ao entrar no sistema será pedido, além da senha, um código gerado pelo aplicativo autenticador do seu celular (Google Authenticator, Microsoft Authenticator ou similar).') }}
            </p>
        </div>

        {{-- Links dos aplicativos autenticadores: só enquanto a verificação não está confirmada --}}
        @unless ($this->user->two_factor_confirmed_at)
            <div class="mt-4 max-w-xl rounded-md border border-gray-200 bg-gray-50 p-4 text-sm text-gray-700">
                <p class="font-semibold">Ainda não tem o aplicativo? Instale um destes no celular (gratuitos):</p>
                <ul class="mt-2 space-y-1">
                    <li>
                        <strong>Google Authenticator:</strong>
                        <a href="https://play.google.com/store/apps/details?id=com.google.android.apps.authenticator2" target="_blank" rel="noopener" class="text-indigo-600 underline hover:text-indigo-800">Android</a>
                        ·
                        <a href="https://apps.apple.com/app/google-authenticator/id388497605" target="_blank" rel="noopener" class="text-indigo-600 underline hover:text-indigo-800">iPhone</a>
                    </li>
                    <li>
                        <strong>Microsoft Authenticator:</strong>
                        <a href="https://play.google.com/store/apps/details?id=com.azure.authenticator" target="_blank" rel="noopener" class="text-indigo-600 underline hover:text-indigo-800">Android</a>
                        ·
                        <a href="https://apps.apple.com/app/microsoft-authenticator/id983156458" target="_blank" rel="noopener" class="text-indigo-600 underline hover:text-indigo-800">iPhone</a>
                    </li>
                </ul>
                <p class="mt-2 text-gray-500">Qualquer aplicativo autenticador que leia QR Code também funciona.</p>
            </div>
        @endunless

        @if ($this->enabled)
            @if ($showingQrCode)
                <div class="mt-4 max-w-xl text-sm text-gray-600">
                    <p class="font-semibold">
                        @if ($showingConfirmation)
                            {{ __('Para concluir a ativação, leia o QR Code abaixo com o aplicativo autenticador do celular (ou digite a chave de configuração) e informe o código de 6 dígitos que aparecer.') }}
                        @else
                            {{ __('A verificação em duas etapas está ativa. Leia o QR Code abaixo com o aplicativo autenticador do celular ou digite a chave de configuração.') }}
                        @endif
                    </p>
                </div>

                <div class="mt-4 p-2 inline-block bg-white">
                    {!! $this->user->twoFactorQrCodeSvg() !!}
                </div>

                <div class="mt-4 max-w-xl text-sm text-gray-600">
                    <p class="font-semibold">
                        {{ __('Chave de configuração') }}: {{ decrypt($this->user->two_factor_secret) }}
                    </p>
                </div>

                @if ($showingConfirmation)
                    <div class="mt-4">
                        <x-label for="code" value="{{ __('Código') }}" />

                        <x-input id="code" type="text" name="code" class="block mt-1 w-1/2" inputmode="numeric" autofocus autocomplete="one-time-code"
                            wire:model="code"
                            wire:keydown.enter="confirmTwoFactorAuthentication" />

                        <x-input-error for="code" class="mt-2" />
                    </div>
                @endif
            @endif

            @if ($showingRecoveryCodes)
                <div class="mt-4 max-w-xl text-sm text-gray-600">
                    <p class="font-semibold">
                        {{ __('Guarde estes códigos de recuperação num lugar seguro (por exemplo, um gerenciador de senhas). Eles permitem entrar na conta se você perder o celular com o aplicativo autenticador.') }}
                    </p>
                </div>

                <div class="grid gap-1 max-w-xl mt-4 px-4 py-4 font-mono text-sm bg-gray-100 rounded-lg">
                    @foreach (json_decode(decrypt($this->user->two_factor_recovery_codes), true) as $code)
                        <div>{{ $code }}</div>
                    @endforeach
                </div>
            @endif
        @endif

        <div class="mt-5">
            @if (! $this->enabled)
                <x-confirms-password wire:then="enableTwoFactorAuthentication">
                    <x-button type="button" wire:loading.attr="disabled">
                        {{ __('Ativar') }}
                    </x-button>
                </x-confirms-password>
            @else
                @if ($showingRecoveryCodes)
                    <x-confirms-password wire:then="regenerateRecoveryCodes">
                        <x-secondary-button class="me-3">
                            {{ __('Gerar novos códigos de recuperação') }}
                        </x-secondary-button>
                    </x-confirms-password>
                @elseif ($showingConfirmation)
                    <x-confirms-password wire:then="confirmTwoFactorAuthentication">
                        <x-button type="button" class="me-3" wire:loading.attr="disabled">
                            {{ __('Confirmar') }}
                        </x-button>
                    </x-confirms-password>
                @else
                    <x-confirms-password wire:then="showRecoveryCodes">
                        <x-secondary-button class="me-3">
                            {{ __('Mostrar códigos de recuperação') }}
                        </x-secondary-button>
                    </x-confirms-password>
                @endif

                @if ($showingConfirmation)
                    <x-confirms-password wire:then="disableTwoFactorAuthentication">
                        <x-secondary-button wire:loading.attr="disabled">
                            {{ __('Cancelar') }}
                        </x-secondary-button>
                    </x-confirms-password>
                @else
                    <x-confirms-password wire:then="disableTwoFactorAuthentication">
                        <x-danger-button wire:loading.attr="disabled">
                            {{ __('Desativar') }}
                        </x-danger-button>
                    </x-confirms-password>
                @endif

            @endif
        </div>
    </x-slot>
</x-action-section>
