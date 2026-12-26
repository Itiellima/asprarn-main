<x-guest-layout>
    <x-authentication-card>
        <x-slot name="logo">
            <x-authentication-card-logo />
        </x-slot>

        <h2 class="text-lg font-semibold mb-1">Primeiro acesso</h2>
        <p class="text-sm text-gray-600 mb-4">CPF {{ $cpf }}. Para a sua segurança, confirme a sua <strong>data de nascimento</strong>. Depois você cria a sua senha.</p>

        @if ($semData)
            <div class="mb-4 text-sm text-red-700">A sua ficha na ASPRA está sem a data de nascimento. Fale com a ASPRA pelo WhatsApp ou na sede para liberar o seu acesso.</div>
        @else
            <x-validation-errors class="mb-4" />
            <form method="POST" action="{{ route('primeiro-acesso.confirmar') }}">
                @csrf
                <x-label for="nascimento" value="Data de nascimento" />
                <x-input id="nascimento" class="block mt-1 w-full" type="date" name="nascimento" :value="old('nascimento')" required autofocus />
                <div class="flex items-center justify-between mt-4">
                    <a class="underline text-sm text-gray-600" href="{{ route('login') }}">Voltar</a>
                    <x-button>Continuar</x-button>
                </div>
            </form>
        @endif
    </x-authentication-card>
</x-guest-layout>
