<!DOCTYPE html>
<html lang="pt-br" data-bs-theme="light">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">

    <link rel="shortcut icon" href="/img/Escudo-pm.png" type="image/x-icon">

    <title>@yield('title')</title>

    {{-- Descrição e prévia ao compartilhar o link (WhatsApp, Facebook...).
         Cada página pode trocar com @section('meta_description'), @section('og_image') e @section('og_type') --}}
    @php($descricaoPadrao = 'Associação dos Praças da Polícia Militar do Rio Grande do Norte (ASPRA PM/RN): notícias, convênios e benefícios para os associados.')
    <meta name="description" content="@yield('meta_description', $descricaoPadrao)">
    <meta property="og:site_name" content="ASPRA PM/RN">
    <meta property="og:locale" content="pt_BR">
    <meta property="og:type" content="@yield('og_type', 'website')">
    <meta property="og:title" content="@yield('title', 'ASPRA PM/RN')">
    <meta property="og:description" content="@yield('meta_description', $descricaoPadrao)">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="@yield('og_image', asset('img/Aspra.png'))">

    {{-- link bootstrap --}}
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-LN+7fdVzj6u52u30Kp6M/trliBMCMKTyK833zpbD+pXdCLuTusPj697FH4R/5mcr" crossorigin="anonymous">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-ndDqU0Gzau9qJ1lfW4pNLlhNTkCfHzAVBReH9diLvGRem5+R9g2FzA8ZGN954O5Q" crossorigin="anonymous">
    </script>

    {{-- link font Roboto --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:ital,wght@0,100..900;1,100..900&display=swap"
        rel="stylesheet">

    <link rel="stylesheet" href="/css/style.css">

    <!-- CKEditor com sua chave -->
    <script src="https://cdn.tiny.cloud/1/upncklldk8fd5828pgscoflojmf8t2bd82ejr0orc4r417us/tinymce/8/tinymce.min.js"
        referrerpolicy="origin" crossorigin="anonymous"></script>
    <script>
        tinymce.init({
            selector: '#editor'
        });
    </script>

    <style>
        body {
            font-family: Montserrat;
            /* Lista de fontes */
        }
    </style>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:ital,wght@0,100..900;1,100..900&display=swap"
        rel="stylesheet">

    {{-- owl css --}}
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/OwlCarousel2/2.3.4/assets/owl.carousel.min.css">
    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/OwlCarousel2/2.3.4/assets/owl.theme.default.min.css">

    {{-- AOS link --}}
    <link rel="stylesheet" href="https://unpkg.com/aos@next/dist/aos.css" />

    {{-- manifest pwa --}}
    <link rel="manifest" href="/manifest.json">
    {{-- App no iPhone/iPad (Adicionar à Tela de Início) e cor da barra no Android --}}
    <meta name="theme-color" content="#0a499c">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="ASPRA">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <link rel="apple-touch-icon" href="/icons/icon-192.png">

    {{-- selecet2 --}}
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

</head>

<body>
    {{-- Header --}}
    <header>
        @include('layouts.header')
    </header>

    {{-- Alertas --}}
    <div class="container px-3 py-3">
        @if (session('msg'))
            <div class="container alert alert-success">
                {{ session('msg') }}
            </div>
        @endif
        @if (session('error'))
            <div class="container alert alert-danger">
                {{ session('error') }}
            </div>
        @endif
        @if (session('warning'))
            <div class="container alert alert-warning">
                {{ session('warning') }}
            </div>
        @endif
        @if (session('success'))
            <div class="container alert alert-success">
                {{ session('success') }}
            </div>
        @endif
        @if ($errors->any())
            <div class="container alert alert-danger">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>


    {{-- Conteúdo principal --}}
    <div>
        <main class="">
            @yield('content')
        </main>
    </div>

    {{-- Footer --}}
    <footer class="text-center footer-bg">
        @include('layouts.footer')
    </footer>

    {{-- Chat do site com a equipe (visitante ou associado logado) --}}
    @include('chat._widget')
    @include('video._aviso_chamada')

    <!-- Botão Flutuante WhatsApp HTML -->
    <a href="https://wa.me/message/ABFVUULB5HXIK1" class="whatsapp-btn" target="_blank">
        <img src="/img/whatsapp.png" alt="WhatsApp">
    </a>




    {{-- Impede varios clicks --}}
    <script src="{{ asset('js/form-double-click.js') }}"></script>

    {{-- AOS script --}}
    <script src="https://unpkg.com/aos@next/dist/aos.js"></script>
    <script>
        AOS.init();
    </script>


    {{-- owl js --}}
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/OwlCarousel2/2.3.4/owl.carousel.min.js"></script>





    @stack('scripts')

    <script>
        if ("serviceWorker" in navigator) {
            navigator.serviceWorker.register("/service-worker.js");
        }
    </script>
    <script>
        const toggleBtn = document.getElementById('theme-toggle');
        const html = document.documentElement;

        // Carrega tema salvo
        const savedTheme = localStorage.getItem('theme') || 'light';
        html.setAttribute('data-bs-theme', savedTheme);
        toggleBtn.textContent = savedTheme === 'dark' ? '☀️' : '🌙';

        toggleBtn.addEventListener('click', () => {
            const currentTheme = html.getAttribute('data-bs-theme');
            const newTheme = currentTheme === 'dark' ? 'light' : 'dark';

            html.setAttribute('data-bs-theme', newTheme);
            localStorage.setItem('theme', newTheme);

            toggleBtn.textContent = newTheme === 'dark' ? '☀️' : '🌙';
        });
    </script>
</body>

</html>
