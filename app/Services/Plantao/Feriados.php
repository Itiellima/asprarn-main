<?php

namespace App\Services\Plantao;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dias sem expediente na ASPRA (Natal/RN): feriados nacionais, o estadual do RN (Mártires de Cunhaú e Uruaçu)
 * e os municipais de Natal (Santos Reis, Paixão de Cristo, Corpus Christi e N. Sra. da Apresentação), conforme o
 * decreto de feriados da Prefeitura do Natal, mais a segunda e a terça de Carnaval (pontos facultativos). A Presidência ou a Diretoria Administrativa acrescenta ou
 * tira dias na tela do Plantão (ex.: ponto facultativo decretado, emenda de feriado).
 */
class Feriados
{
    /** @return array<string, string> 'Y-m-d' => nome */
    public static function padrao(int $ano): array
    {
        $fixos = [
            '01-01' => 'Confraternização Universal', '01-06' => 'Santos Reis (Natal)', '04-21' => 'Tiradentes', '05-01' => 'Dia do Trabalho',
            '09-07' => 'Independência do Brasil',
            '10-03' => 'Mártires de Cunhaú e Uruaçu (RN)', '10-12' => 'Nossa Senhora Aparecida', '11-02' => 'Finados',
            '11-15' => 'Proclamação da República', '11-20' => 'Dia da Consciência Negra', '11-21' => 'Nossa Senhora da Apresentação (Natal)',
            '12-25' => 'Natal',
        ];
        $lista = [];
        foreach ($fixos as $md => $nome) {
            $lista["{$ano}-{$md}"] = $nome;
        }
        $pascoa = self::pascoa($ano);
        $lista[$pascoa->subDays(48)->toDateString()] = 'Carnaval (segunda-feira, ponto facultativo)';
        $lista[$pascoa->subDays(47)->toDateString()] = 'Carnaval (terça-feira, ponto facultativo)';
        $lista[$pascoa->subDays(2)->toDateString()] = 'Paixão de Cristo (Natal)';
        $lista[$pascoa->addDays(60)->toDateString()] = 'Corpus Christi (Natal)';
        ksort($lista);

        return $lista;
    }

    /** Domingo de Páscoa (cálculo de Meeus/Jones/Butcher; não depende da extensão calendar do PHP) */
    public static function pascoa(int $y): CarbonImmutable
    {
        $a = $y % 19; $b = intdiv($y, 100); $c = $y % 100; $d = intdiv($b, 4); $e = $b % 4; $f = intdiv($b + 8, 25); $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30; $i = intdiv($c, 4); $k = $c % 4; $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451); $mes = intdiv($h + $l - 7 * $m + 114, 31); $dia = (($h + $l - 7 * $m + 114) % 31) + 1;

        return CarbonImmutable::create($y, $mes, $dia, 0, 0, 0);
    }

    /** @return array<string, string> lista do ano já com os ajustes da ASPRA */
    public static function doAno(int $ano): array
    {
        $lista = self::padrao($ano);
        if (Schema::hasTable('plantao_feriados')) {
            foreach (DB::table('plantao_feriados')->whereYear('data', $ano)->get() as $f) {
                $d = substr((string) $f->data, 0, 10);
                if ($f->sem_expediente) {
                    $lista[$d] = $f->nome;
                } else {
                    unset($lista[$d]);
                }
            }
        }
        ksort($lista);

        return $lista;
    }

    public static function nome(CarbonInterface $dia): ?string
    {
        return self::doAno($dia->year)[$dia->toDateString()] ?? null;
    }
}
