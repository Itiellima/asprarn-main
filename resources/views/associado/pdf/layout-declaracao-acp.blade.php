<!DOCTYPE html>
<html lang="pt-BR">

{{--
    Declarações do associado para o cumprimento individual da ACP (08 e 09 da pasta do processo).
    Quem declara é o associado: por isso não levam o cabeçalho nem o rodapé da ASPRA.
--}}

<head>
    <meta charset="UTF-8">
    <title>@yield('titulo') - {{ $associado->nome }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-LN+7fdVzj6u52u30Kp6M/trliBMCMKTyK833zpbD+pXdCLuTusPj697FH4R/5mcr" crossorigin="anonymous">
    <style>
        body {
            background: #e9ecef;
        }

        /* Simula folha A4 */
        .pagina {
            width: 21cm;
            min-height: 29.7cm;
            padding: 3cm 2.5cm 2cm 2.5cm;
            margin: 1cm auto;
            border: 1px solid #ccc;
            background: #fff;
            font-family: 'Times New Roman', Georgia, serif;
            font-size: 12pt;
            box-sizing: border-box;
        }

        .titulo-declaracao {
            text-align: center;
            font-weight: bold;
            text-decoration: underline;
            font-size: 12pt;
            margin-bottom: 2rem;
        }

        .conteudo {
            text-align: justify;
            line-height: 1.8;
        }

        .conteudo p {
            text-indent: 2.5cm;
            margin-bottom: 1rem;
        }

        /* Campos editáveis dentro do texto corrido */
        .campo {
            border-bottom: 1px dotted #333;
            padding: 0 2px;
            outline: none;
            cursor: text;
        }

        .campo:empty::before {
            content: attr(data-placeholder);
            color: #999;
        }

        .campo:focus {
            background: #fff8dc;
        }

        .data-local {
            text-align: center;
            margin-top: 1.5rem;
        }

        .assinatura {
            margin-top: 4.5rem;
            text-align: center;
            line-height: 1.4;
        }

        .assinatura .linha-assinatura {
            width: 9cm;
            margin: 0 auto 0.3rem auto;
            border-top: 1px solid #000;
        }

        .barra-acoes {
            max-width: 21cm;
            margin: 1cm auto 0 auto;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }

        /* Impressão: some com tudo que não é o papel */
        @media print {
            @page {
                size: A4;
                margin: 0;
            }

            body {
                background: #fff;
            }

            .barra-acoes {
                display: none !important;
            }

            .pagina {
                border: none;
                margin: 0;
            }

            .campo {
                border-bottom: none;
            }

            .campo:empty::before {
                content: "";
            }
        }
    </style>
</head>

<body>

    <div class="barra-acoes">
        <button type="button" class="btn btn-secondary" onclick="limparCampos()">Limpar campos</button>
        <button type="button" class="btn btn-primary" onclick="window.print()">Imprimir</button>
    </div>

    <div class="pagina" id="documento">
        <div class="titulo-declaracao">@yield('titulo')</div>

        <div class="conteudo">
            @yield('corpo')
        </div>

        <div class="data-local">
            @include('associado.pdf.partials.data-local')
        </div>

        <div class="assinatura">
            <div class="linha-assinatura"></div>
            <strong><span class="campo" contenteditable="true" data-placeholder="NOME DO ASSOCIADO">{{ mb_strtoupper($associado->nome ?? '') }}</span></strong><br>
            CPF nº <span class="campo" contenteditable="true" data-placeholder="000.000.000-00">{{ $associado->cpf ?? '' }}</span>
        </div>
    </div>

    <script>
        // Limpa todos os campos editáveis, útil para preencher a declaração à mão
        function limparCampos() {
            if (!confirm('Limpar todos os campos preenchidos?')) return;
            document.querySelectorAll('.campo[contenteditable="true"]').forEach(function(campo) {
                campo.textContent = '';
            });
        }
    </script>

</body>

</html>
