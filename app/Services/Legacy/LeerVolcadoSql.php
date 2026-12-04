<?php

namespace App\Services\Legacy;

use Generator;
use RuntimeException;

/** Lee literales INSERT de phpMyAdmin/mysqldump; nunca ejecuta el SQL recibido. */
class LeerVolcadoSql
{
    public const TABLAS = [
        'personas', 'contactos', 'procedimientos', 'examens', 'municipios', 'prestadors',
        'carnets', 'carnet_taller', 'estados', 'evaluacions', 'fotos', 'persona_taller', 'tallers',
    ];

    public function leer(string $archivo): array
    {
        $sql = file_get_contents($archivo);
        if ($sql === false || trim($sql) === '') {
            throw new RuntimeException('El volcado no existe, no se puede leer o está vacío.');
        }
        $tablas = array_fill_keys(self::TABLAS, []);
        foreach ($this->sentencias($sql) as $sentencia) {
            if (! preg_match('/\AINSERT\s+INTO\s+`([^`]+)`/i', $sentencia, $table)) {
                continue;
            }
            if (! in_array($table[1], self::TABLAS, true)) {
                continue;
            }
            if (! preg_match('/\AINSERT\s+INTO\s+`([^`]+)`\s*\(([^)]+)\)\s+VALUES\s*/i', $sentencia, $match)) {
                throw new RuntimeException('Se requiere INSERT con columnas explícitas para '.$table[1].'.');
            }
            preg_match_all('/`([^`]+)`/', $match[2], $columns);
            $i = strlen($match[0]);
            $length = strlen($sentencia);
            while ($i < $length) {
                $this->espacios($sentencia, $i);
                if (($sentencia[$i] ?? '') !== '(') {
                    throw new RuntimeException('Tupla SQL no válida en '.$table[1].'.');
                }
                $i++;
                $values = [];
                do {
                    $values[] = $this->literal($sentencia, $i);
                    $this->espacios($sentencia, $i);
                    $separator = $sentencia[$i++] ?? '';
                } while ($separator === ',');
                if ($separator !== ')' || count($values) !== count($columns[1])) {
                    throw new RuntimeException('Columnas SQL incompatibles en '.$table[1].'.');
                }
                $row = array_combine($columns[1], $values);
                if (isset($row['id'])) {
                    if (isset($tablas[$table[1]][$row['id']])) {
                        throw new RuntimeException('ID de origen duplicado en '.$table[1].'.');
                    }
                    $tablas[$table[1]][$row['id']] = $row;
                } else {
                    $tablas[$table[1]][] = $row;
                }
                $this->espacios($sentencia, $i);
                if ($i < $length && $sentencia[$i++] !== ',') {
                    throw new RuntimeException('Final SQL no válido en '.$table[1].'.');
                }
            }
        }
        foreach (['personas', 'procedimientos', 'examens'] as $required) {
            if ($tablas[$required] === []) {
                throw new RuntimeException('El volcado no contiene registros de '.$required.'.');
            }
        }

        return $tablas;
    }

    private function sentencias(string $sql): Generator
    {
        $buffer = '';
        $quote = null;
        $length = strlen($sql);
        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $sql[$i + 1] ?? '';
            if ($quote !== null) {
                $buffer .= $char;
                if ($char === '\\') {
                    $buffer .= $sql[++$i] ?? '';
                } elseif ($char === $quote) {
                    if ($next === $quote) {
                        $buffer .= $sql[++$i];
                    } else {
                        $quote = null;
                    }
                }
            } elseif ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                $buffer .= $char;
            } elseif ($char === '#' || ($char === '-' && $next === '-' && ctype_space($sql[$i + 2] ?? ' '))) {
                $end = strpos($sql, "\n", $i);
                $i = $end === false ? $length : $end;
                $buffer .= ' ';
            } elseif ($char === '/' && $next === '*') {
                $end = strpos($sql, '*/', $i + 2);
                if ($end === false) {
                    throw new RuntimeException('Comentario SQL sin cerrar.');
                }
                $i = $end + 1;
                $buffer .= ' ';
            } elseif ($char === ';') {
                yield trim($buffer);
                $buffer = '';
            } else {
                $buffer .= $char;
            }
        }
        if ($quote !== null || trim($buffer) !== '') {
            throw new RuntimeException('El volcado está incompleto o tiene una sentencia sin terminar.');
        }
    }

    private function literal(string $sql, int &$i): ?string
    {
        $this->espacios($sql, $i);
        if (($sql[$i] ?? '') !== "'") {
            $start = $i;
            while (isset($sql[$i]) && $sql[$i] !== ',' && $sql[$i] !== ')') {
                $i++;
            }
            $value = trim(substr($sql, $start, $i - $start));
            if (strtoupper($value) === 'NULL') {
                return null;
            }
            if (! preg_match('/\A-?\d+(?:\.\d+)?(?:[eE][+-]?\d+)?\z/', $value)) {
                throw new RuntimeException('El volcado contiene una expresión SQL; solo se admiten literales.');
            }

            return $value;
        }
        $i++;
        $value = '';
        while (isset($sql[$i])) {
            $char = $sql[$i++];
            if ($char === '\\') {
                $escaped = $sql[$i++] ?? '';
                $value .= match ($escaped) {
                    '0' => "\0", 'n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'Z' => "\x1a",
                    default => $escaped,
                };
            } elseif ($char === "'") {
                if (($sql[$i] ?? '') !== "'") {
                    return $value;
                }
                $value .= "'";
                $i++;
            } else {
                $value .= $char;
            }
        }
        throw new RuntimeException('Literal SQL sin cerrar.');
    }

    private function espacios(string $sql, int &$i): void
    {
        while (isset($sql[$i]) && ctype_space($sql[$i])) {
            $i++;
        }
    }
}
