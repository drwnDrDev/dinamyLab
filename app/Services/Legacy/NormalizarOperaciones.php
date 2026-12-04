<?php

namespace App\Services\Legacy;

use App\Models\Persona;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Construye un plan privado. No escribe ni ejecuta SQL sobre la BD actual. */
class NormalizarOperaciones
{
    public const DESTINOS = ['personas', 'telefonos', 'correos_electronicos', 'direcciones', 'ordenes_medicas', 'orden_examen', 'procedimientos', 'resultados'];

    private array $incidencias = [];

    private array $claves = [];

    private function incidencia(string $codigo, string $tabla, int|string $id, array $detalle = [], bool $bloquea = true): void
    {
        $this->incidencias[] = compact('codigo', 'tabla', 'id', 'detalle', 'bloquea');
    }

    public function preparar(array $origen, array $mapa = []): array
    {
        $this->incidencias = [];
        $this->claves = [];
        $destino = array_fill_keys(self::DESTINOS, []);
        $examenes = DB::table('examenes')->get()->keyBy('id');
        $parametros = DB::table('parametros')->get()->groupBy('examen_id');
        $tipos = DB::table('tipo_documentos')->get();
        $municipios = DB::table('municipios')->get()->groupBy(fn ($m) => $this->codigoMunicipio($m->codigo_departamento, $m->codigo_municipio));
        $municipiosPorId = $municipios->flatten(1)->keyBy('id');
        $bogota = $municipiosPorId->filter(fn ($m) => (int) $m->codigo_departamento === 11);
        $paises = DB::table('paises')->pluck('codigo_iso')->map(fn ($c) => (string) $c)->all();
        $sede = $mapa['sede_id'] ?? null;
        $usuario = $mapa['usuario_id'] ?? null;
        foreach (['sedes' => $sede, 'users' => $usuario] as $tabla => $id) {
            if (! $id || ! DB::table($tabla)->where('id', $id)->exists()) {
                $this->incidencia('destino_obligatorio', $tabla, $id ?? 0);
            }
        }

        $equivalencias = ['personas' => [], 'examenes' => [], 'procedimientos' => [], 'ordenes' => [], 'contactos' => []];
        foreach ($origen['examens'] as $oldId => $old) {
            $explicit = $mapa['examenes'][$oldId] ?? null;
            $porNombre = $examenes->filter(fn ($e) => $this->clave($e->nombre) === $this->clave($old['nombre_examen']));
            $porCup = $examenes->where('cup', $old['CUP']);
            $match = $explicit ? $examenes->get($explicit) : ($porNombre->count() === 1 ? $porNombre->first() : ($porCup->count() === 1 ? $porCup->first() : null));
            if (! $match) {
                $this->incidencia('examen_sin_equivalencia', 'examens', $oldId);

                continue;
            }
            $equivalencias['examenes'][$oldId] = $match->id;
            if (! $explicit && $match->cup !== $old['CUP']) {
                $this->incidencia('cup_discrepante', 'examens', $oldId, ['examen_actual' => $match->id]);
            }
        }

        $basePersona = (int) DB::table('personas')->max('id');
        $documentos = [];
        $correcciones = $mapa['personas'] ?? [];
        foreach ($origen['personas'] as $oldId => $old) {
            // Una fusión de identidades siempre debe indicarse explícitamente.
            $canonical = $mapa['fusionar_personas'][$oldId] ?? $oldId;
            if (! isset($origen['personas'][$canonical]) || isset($mapa['fusionar_personas'][$canonical])) {
                $this->incidencia('fusion_no_valida', 'personas', $oldId);
                $canonical = $oldId;
            }
            $equivalencias['personas'][$oldId] = $basePersona + (int) $canonical;
        }
        foreach ($origen['personas'] as $oldId => $old) {
            if (isset($mapa['fusionar_personas'][$oldId])) {
                continue;
            }
            $override = $correcciones[$oldId] ?? [];
            $tipoId = $mapa['tipos_documento'][$old['tID']] ?? null;
            $matches = $tipos->where('cod_rips', $old['tID']);
            if ($tipoId === null && $matches->count() === 1) {
                $tipoId = $matches->first()->id;
            }
            if (! $tipos->contains('id', $tipoId)) {
                $tipoId = null;
                $this->incidencia('tipo_documento_sin_equivalencia', 'personas', $oldId, ['codigo' => $old['tID']]);
            }
            $numero = trim((string) ($override['numero_documento'] ?? $old['numero_doc']));
            if ($numero === '') {
                $this->incidencia('documento_vacio', 'personas', $oldId);
            }
            if (isset($documentos[$numero])) {
                $this->incidencia('documento_duplicado', 'personas', $oldId, ['otra_persona_origen' => $documentos[$numero]]);
            }
            $documentos[$numero] = $oldId;
            $pais = $override['pais_origen'] ?? ($old['extranjero'] === '0' ? '170' : ($mapa['pais_extranjeros'] ?? null));
            if ($pais === null || ! in_array((string) $pais, $paises, true)) {
                $this->incidencia('pais_origen_desconocido', 'personas', $oldId);
            }
            $nacimiento = $override['fecha_nacimiento'] ?? $old['fecha_nacimiento'];
            if ($nacimiento !== null && (! $this->fechaValida($nacimiento, '1900-01-01') || $nacimiento > now()->format('Y-m-d'))) {
                $this->incidencia('nacimiento_no_valido', 'personas', $oldId);
            }
            $destino['personas'][] = [
                'id' => $equivalencias['personas'][$oldId],
                'primer_nombre' => $old['primer_nombre'], 'segundo_nombre' => $old['segundo_nombre'],
                'primer_apellido' => $old['primer_apellido'], 'segundo_apellido' => $old['segundo_apellido'],
                'tipo_documento_id' => $tipoId, 'numero_documento' => $numero,
                'fecha_nacimiento' => $nacimiento, 'sexo' => $old['sexo'], 'pais_origen' => $pais,
                'created_at' => $old['created_at'], 'updated_at' => $old['updated_at'],
            ];
        }

        $seenPhones = $seenEmails = [];
        $basesContacto = [];
        foreach (['telefonos', 'correos_electronicos', 'direcciones'] as $table) {
            $basesContacto[$table] = (int) DB::table($table)->max('id');
        }
        $direcciones = [];
        $contactos = $origen['contactos'];
        // hasOne: la dirección y correo principales son los más recientes.
        uasort($contactos, fn ($a, $b) => strcmp(($b['updated_at'] ?? '').sprintf('%020d', $b['id']), ($a['updated_at'] ?? '').sprintf('%020d', $a['id'])));
        foreach ($contactos as $oldId => $old) {
            $personaId = $equivalencias['personas'][$old['persona_id']] ?? null;
            if ($personaId === null) {
                $this->incidencia('contacto_huerfano', 'contactos', $oldId);

                continue;
            }
            $timestamps = ['created_at' => $old['created_at'], 'updated_at' => $old['updated_at']];
            $equivalencias['contactos'][$oldId] = array_map(fn ($base) => $base + (int) $oldId, $basesContacto);
            $telefono = trim((string) $old['telefono']);
            if ($telefono !== '' && ! isset($seenPhones[$personaId.'|'.$telefono])) {
                if (mb_strlen($telefono) > 20) {
                    $this->incidencia('telefono_demasiado_largo', 'contactos', $oldId);
                }
                $destino['telefonos'][] = ['id' => $equivalencias['contactos'][$oldId]['telefonos'], 'numero' => $telefono, 'telefonoable_id' => $personaId, 'telefonoable_type' => (new Persona)->getMorphClass(), ...$timestamps];
                $seenPhones[$personaId.'|'.$telefono] = true;
            }
            $email = trim((string) $old['email']);
            if ($email !== '' && ! isset($seenEmails[$personaId])) {
                $destino['correos_electronicos'][] = ['id' => $equivalencias['contactos'][$oldId]['correos_electronicos'], 'email' => $email, 'emailable_id' => $personaId, 'emailable_type' => (new Persona)->getMorphClass(), ...$timestamps];
                $seenEmails[$personaId] = true;
            }
            if (isset($direcciones[$personaId])) {
                continue;
            }
            $oldMunicipio = $origen['municipios'][$old['municipio_id']] ?? null;
            $matches = $oldMunicipio ? ($municipios[$this->codigoMunicipio($oldMunicipio['cod_dep'], $oldMunicipio['cod_mun'])] ?? collect()) : collect();
            $municipio = $matches->count() === 1 ? $matches->first() : null;
            $direccion = $old['direccion'];
            if (! $municipio && $oldMunicipio && (int) $oldMunicipio['cod_dep'] === 11 && $bogota->count() === 1) {
                // El origen usa localidades; el catálogo actual registra el distrito.
                $municipio = $bogota->first();
                $direccion = trim(($direccion ?? '').' · Localidad: '.$oldMunicipio['municipio'], ' ·');
            }
            if (isset($mapa['municipios'][$old['municipio_id']])) {
                $municipio = $municipiosPorId->get($mapa['municipios'][$old['municipio_id']]);
            }
            if (! $municipio) {
                $this->incidencia('municipio_sin_equivalencia', 'contactos', $oldId);
            }
            if (mb_strlen($direccion ?? '') > 255) {
                $this->incidencia('direccion_demasiado_larga', 'contactos', $oldId);
            }
            $destino['direcciones'][] = [
                'id' => $equivalencias['contactos'][$oldId]['direcciones'],
                'direccion' => $direccion, 'municipio_id' => $municipio?->id, 'pais_id' => '170',
                'zona' => $old['rural'] === '1' ? '01' : '02',
                'direccionable_id' => $personaId, 'direccionable_type' => (new Persona)->getMorphClass(), ...$timestamps,
            ];
            $direcciones[$personaId] = true;
        }

        $baseOrden = (int) DB::table('ordenes_medicas')->max('id');
        $baseProcedimiento = (int) DB::table('procedimientos')->max('id');
        $ordenes = $pivots = [];
        $campos = $mapa['campos_operativos'] ?? [];
        foreach (['diagnostico_principal' => 'codigo_diagnosticos', 'codigo_finalidad' => 'finalidades', 'codigo_modalidad' => 'modalidades_atencion', 'codigo_via_ingreso' => 'vias_ingreso', 'codigo_servicio' => 'servicios_habilitados'] as $required => $table) {
            if (! isset($campos[$required]) || $campos[$required] === '' || ! DB::table($table)->where('codigo', $campos[$required])->exists()) {
                $this->incidencia('campo_operativo_ausente', 'procedimientos', 0, ['campo' => $required]);
            }
        }
        foreach ($origen['procedimientos'] as $oldId => $old) {
            $override = $mapa['procedimientos'][$oldId] ?? [];
            $examenId = $override['examen_id'] ?? $equivalencias['examenes'][$old['examen_id']] ?? null;
            $personaId = $equivalencias['personas'][$old['persona_id']] ?? null;
            if (! $personaId || ! $examenId || ! $examenes->has($examenId)) {
                $this->incidencia('procedimiento_sin_vinculo', 'procedimientos', $oldId);

                continue;
            }
            $fecha = $override['fecha'] ?? $old['fecha_procedimiento'];
            if (! $this->fechaValida($fecha, '1970-01-01') || $fecha > now()->format('Y-m-d')) {
                $this->incidencia('fecha_procedimiento_no_valida', 'procedimientos', $oldId);
            }
            $json = json_decode($old['resultado'], true);
            foreach (['factura', 'persona_id', 'examen_id'] as $link) {
                if (isset($json['links'][$link]) && (string) $json['links'][$link] !== (string) $old[$link]) {
                    $this->incidencia('identificadores_resultado_discrepantes', 'procedimientos', $oldId, ['campo' => $link]);
                }
            }
            $data = $json['data'] ?? null;
            if (is_array($data) && array_is_list($data) && count($data) === 1 && is_array($data[0])) {
                $data = $data[0];
            }
            if (! is_array($data) || array_is_list($data)) {
                $this->incidencia('resultado_json_no_admitido', 'procedimientos', $oldId);

                continue;
            }
            $group = $old['factura'].'|'.$personaId;
            if (! isset($ordenes[$group])) {
                $orderId = $baseOrden + count($ordenes) + 1;
                $ordenes[$group] = [
                    'id' => $orderId, 'sede_id' => $sede, 'paciente_id' => $personaId,
                    'numero' => 'LEG-'.$old['factura'].'-'.$old['persona_id'], 'user_id' => $usuario,
                    // Solo se valora a precios actuales cuando se autoriza esa regla en el mapa.
                    'total' => null, 'abono' => null, 'terminada' => null,
                    'observaciones' => 'Histórico de eventos6_lara764; referencia original '.$old['factura'],
                    'created_at' => $old['created_at'], 'updated_at' => $old['updated_at'],
                ];
                $equivalencias['ordenes'][$group] = $orderId;
            }
            $procedimientoId = $baseProcedimiento + (int) $oldId;
            $equivalencias['procedimientos'][$oldId] = $procedimientoId;
            $rows = [];
            $paramsUsados = [];
            foreach ($data as $key => $value) {
                $explicit = $mapa['parametros'][$old['examen_id']][$key] ?? null;
                $params = ($parametros[$examenId] ?? collect())->filter(fn ($p) => $explicit ? $p->id === (int) $explicit : $this->clave($p->slug) === $this->clave($key));
                if (! $explicit && $params->isEmpty() && in_array($this->clave($key), ['observacion', 'observaciones'], true)) {
                    $params = ($parametros[$examenId] ?? collect())->filter(fn ($p) => in_array($this->clave($p->slug), ['observacion', 'observaciones'], true));
                }
                if ($params->count() !== 1) {
                    $this->incidencia('parametro_sin_equivalencia', 'procedimientos', $oldId, ['examen_origen' => $old['examen_id'], 'clave' => $key]);

                    continue;
                }
                $p = $params->first();
                if (isset($paramsUsados[$p->id]) || (! is_scalar($value) && $value !== null) || (is_string($value) && mb_strlen($value) > 255)) {
                    $this->incidencia('valor_resultado_no_admitido', 'procedimientos', $oldId, ['parametro_actual' => $p->id]);

                    continue;
                }
                $paramsUsados[$p->id] = true;
                $rows[] = ['procedimiento_id' => $procedimientoId, 'parametro_id' => $p->id, 'posicion' => $p->posicion,
                    'resultado' => $value === null ? null : (string) $value, 'created_at' => $old['created_at'], 'updated_at' => $old['updated_at']];
            }
            $empleadoId = $mapa['prestadores'][$old['prestador_id']] ?? null;
            if ($empleadoId !== null && ! DB::table('empleados')->where('id', $empleadoId)->exists()) {
                $this->incidencia('prestador_destino_inexistente', 'procedimientos', $oldId);
            }
            $estado = collect($rows)->contains(fn ($r) => $r['resultado'] !== null && trim($r['resultado']) !== '') ? 'terminado' : 'pendiente';
            $destino['procedimientos'][] = [
                'id' => $procedimientoId, 'orden_id' => $ordenes[$group]['id'], 'sede_id' => $sede,
                'examen_id' => $examenId, 'empleado_id' => $empleadoId, 'factura_id' => null,
                'fecha' => $fecha.' 00:00:00', 'estado' => $estado,
                'diagnostico_principal' => $campos['diagnostico_principal'] ?? null,
                'codigo_finalidad' => $campos['codigo_finalidad'] ?? null, 'codigo_modalidad' => $campos['codigo_modalidad'] ?? null,
                'codigo_via_ingreso' => $campos['codigo_via_ingreso'] ?? null, 'codigo_servicio' => $campos['codigo_servicio'] ?? null,
                'created_at' => $old['created_at'], 'updated_at' => $old['updated_at'],
            ];
            array_push($destino['resultados'], ...$rows);
            $pivotKey = $ordenes[$group]['id'].'|'.$examenId;
            $pivots[$pivotKey] ??= ['orden_medica_id' => $ordenes[$group]['id'], 'examen_id' => $examenId, 'cantidad' => 0,
                'created_at' => $old['created_at'], 'updated_at' => $old['updated_at']];
            $pivots[$pivotKey]['cantidad']++;
        }
        if ($ordenes !== []) {
            if (($mapa['valoracion'] ?? null) !== 'precios_actuales') {
                $this->incidencia('total_historico_desconocido', 'ordenes_medicas', 0);
            }
            $this->incidencia('profesional_desconocido_conservado_nulo', 'procedimientos', 0, [], false);
        }
        $destino['ordenes_medicas'] = array_values($ordenes);
        $destino['orden_examen'] = array_values($pivots);
        $legado = array_diff_key($origen, array_flip(['examens', 'municipios']));

        if (($mapa['separar_pendientes'] ?? false) === true) {
            [$destino, $pendientes] = $this->separarPendientes($destino, $origen, $equivalencias);
        } else {
            $pendientes = [];
        }
        // Recalcular total y finalización tras retirar procedimientos pendientes.
        $procedimientosPorOrden = collect($destino['procedimientos'])->groupBy('orden_id');
        foreach ($destino['ordenes_medicas'] as &$orden) {
            $procedimientos = $procedimientosPorOrden[$orden['id']] ?? collect();
            if (($mapa['valoracion'] ?? null) === 'precios_actuales') {
                $centavos = $procedimientos->sum(fn ($p) => (int) round((float) $examenes[$p['examen_id']]->valor * 100));
                $orden['total'] = number_format($centavos / 100, 2, '.', '');
                $orden['observaciones'] .= '; total valorado a precios actuales, sin información de pagos históricos';
            }
            $orden['terminada'] = $procedimientos->isNotEmpty() && $procedimientos->every(fn ($p) => $p['estado'] === 'terminado')
                ? $procedimientos->max('fecha') : null;
        }
        unset($orden);
        $bloqueosGlobales = array_filter($this->incidencias, fn ($i) => $i['bloquea'] && (int) $i['id'] === 0);
        $bloqueos = array_filter($this->incidencias, fn ($i) => $i['bloquea']);

        return [
            'version' => 1, 'modo' => 'reemplazo_operativo', 'apto_para_importar' => count($destino['procedimientos']) > 0 && (($mapa['separar_pendientes'] ?? false) ? $bloqueosGlobales === [] : $bloqueos === []),
            'resumen' => ['origen' => array_map('count', $origen), 'normalizado' => array_map('count', $destino),
                'incidencias_por_codigo' => array_count_values(array_column($this->incidencias, 'codigo'))],
            'incidencias' => $this->incidencias, 'equivalencias' => $equivalencias,
            'tablas' => $destino, 'legado' => $legado, 'pendientes' => $pendientes,
        ];
    }

    private function separarPendientes(array $destino, array $origen, array $eq): array
    {
        $pendientes = ['personas' => [], 'contactos' => [], 'procedimientos' => [], 'examens' => []];
        foreach ($this->incidencias as $i) {
            if (! $i['bloquea'] || (int) $i['id'] === 0 || ! array_key_exists($i['tabla'], $pendientes)) {
                continue;
            }
            $pendientes[$i['tabla']][$i['id']] = true;
            if ($i['codigo'] === 'documento_duplicado') {
                $pendientes['personas'][$i['detalle']['otra_persona_origen']] = true;
            }
        }
        foreach ($origen['contactos'] as $id => $row) {
            if (isset($pendientes['personas'][$row['persona_id']])) {
                $pendientes['contactos'][$id] = true;
            }
        }
        foreach ($origen['procedimientos'] as $id => $row) {
            if (isset($pendientes['personas'][$row['persona_id']]) || isset($pendientes['examens'][$row['examen_id']])) {
                $pendientes['procedimientos'][$id] = true;
            }
        }
        $personasFuera = array_fill_keys(array_filter(array_map(fn ($id) => $eq['personas'][$id] ?? null, array_keys($pendientes['personas']))), true);
        $procedimientosFuera = array_fill_keys(array_filter(array_map(fn ($id) => $eq['procedimientos'][$id] ?? null, array_keys($pendientes['procedimientos']))), true);
        $destino['personas'] = array_values(array_filter($destino['personas'], fn ($r) => ! isset($personasFuera[$r['id']])));
        foreach (['telefonos' => 'telefonoable_id', 'correos_electronicos' => 'emailable_id', 'direcciones' => 'direccionable_id'] as $table => $fk) {
            $fuera = array_fill_keys(array_filter(array_map(fn ($id) => $eq['contactos'][$id][$table] ?? null, array_keys($pendientes['contactos']))), true);
            $destino[$table] = array_values(array_filter($destino[$table], fn ($r) => ! isset($fuera[$r['id']]) && ! isset($personasFuera[$r[$fk]])));
        }
        $destino['procedimientos'] = array_values(array_filter($destino['procedimientos'], fn ($r) => ! isset($procedimientosFuera[$r['id']])));
        $validos = array_fill_keys(array_column($destino['procedimientos'], 'id'), true);
        $ordenes = array_fill_keys(array_column($destino['procedimientos'], 'orden_id'), true);
        $destino['resultados'] = array_values(array_filter($destino['resultados'], fn ($r) => isset($validos[$r['procedimiento_id']])));
        $destino['ordenes_medicas'] = array_values(array_filter($destino['ordenes_medicas'], fn ($r) => isset($ordenes[$r['id']]) && ! isset($personasFuera[$r['paciente_id']])));
        $pivots = [];
        foreach ($destino['procedimientos'] as $p) {
            $key = $p['orden_id'].'|'.$p['examen_id'];
            $pivots[$key] ??= ['orden_medica_id' => $p['orden_id'], 'examen_id' => $p['examen_id'], 'cantidad' => 0, 'created_at' => $p['created_at'], 'updated_at' => $p['updated_at']];
            $pivots[$key]['cantidad']++;
        }
        $destino['orden_examen'] = array_values($pivots);
        foreach ($pendientes as $table => &$rows) {
            // Los catálogos antiguos solo sirven para resolver equivalencias; no se importan.
            $rows = array_intersect_key($origen[$table], $rows);
        }
        unset($rows);

        return [$destino, $pendientes];
    }

    private function clave(string $value): string
    {
        return $this->claves[$value] ??= Str::slug(trim($value));
    }

    private function codigoMunicipio(string $departamento, string $municipio): string
    {
        return strlen($municipio) > 3 ? str_pad($municipio, 5, '0', STR_PAD_LEFT) : str_pad($departamento, 2, '0', STR_PAD_LEFT).str_pad($municipio, 3, '0', STR_PAD_LEFT);
    }

    private function fechaValida(string $fecha, string $minimo): bool
    {
        $parts = explode('-', $fecha);

        return count($parts) === 3 && ctype_digit(implode('', $parts))
            && checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0]) && $fecha >= $minimo;
    }
}
