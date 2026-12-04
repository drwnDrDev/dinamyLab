<?php

namespace App\Services;

use Illuminate\Support\Str;

class SimilitudNombres
{
    public static function normalizar(string $texto): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii($texto, 'es'))));
    }

    /** Menor costo significa mayor cercanía; null indica que no hay coincidencia. */
    public function comparar(string $termino, string $palabra, bool $aproximada): ?int
    {
        if ($termino === $palabra) {
            return 0;
        }
        if (str_starts_with($palabra, $termino)) {
            return 1;
        }
        if (str_contains($palabra, $termino)) {
            return 2;
        }
        $longitud = min(strlen($termino), strlen($palabra));
        if (! $aproximada || $longitud < 4) {
            return null;
        }

        $limite = $longitud < 6 ? 1 : ($longitud < 9 ? 2 : 3);
        $distancia = $this->distancia($termino, $palabra, $limite);
        $fonetica = $this->distancia($this->fonetica($termino), $this->fonetica($palabra), $limite);
        $mejor = min($distancia, $fonetica);

        return $mejor <= $limite ? 3 + $mejor : null;
    }

    private function fonetica(string $texto): string
    {
        // Variantes frecuentes del español: B/V, S/Z/C suave, Y/LL y H muda.
        $texto = preg_replace('/c(?=[ei])/', 's', $texto);
        $texto = preg_replace('/(?<!c)h/', '', $texto);

        return strtr($texto, ['v' => 'b', 'z' => 's', 'll' => 'y']);
    }

    private function distancia(string $a, string $b, int $limite): int
    {
        $largoA = strlen($a);
        $largoB = strlen($b);
        if (abs($largoA - $largoB) > $limite) {
            return $limite + 1;
        }
        if ($a === $b) {
            return 0;
        }
        // Una transposición ahorra como máximo una edición frente a Levenshtein.
        if (levenshtein($a, $b) > 2 * $limite) {
            return $limite + 1;
        }

        // Distancia de edición con inserciones, omisiones, sustituciones y transposiciones.
        $anterior = range(0, $largoB);
        $anteanterior = [];
        for ($i = 1; $i <= $largoA; $i++) {
            $actual = [$i];
            for ($j = 1; $j <= $largoB; $j++) {
                $actual[$j] = min(
                    $anterior[$j] + 1,
                    $actual[$j - 1] + 1,
                    $anterior[$j - 1] + ($a[$i - 1] === $b[$j - 1] ? 0 : 1),
                );
                if ($i > 1 && $j > 1 && $a[$i - 1] === $b[$j - 2] && $a[$i - 2] === $b[$j - 1]) {
                    $actual[$j] = min($actual[$j], $anteanterior[$j - 2] + 1);
                }
            }
            $anteanterior = $anterior;
            $anterior = $actual;
        }

        return $anterior[$largoB];
    }
}
