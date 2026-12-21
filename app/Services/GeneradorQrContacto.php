<?php

namespace App\Services;

use App\Models\Sede;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

class GeneradorQrContacto
{
    public function paraSede(?Sede $sede): ?array
    {
        if (! $sede) {
            return null;
        }

        $empresa = $sede->empresa;
        $telefonos = $empresa
            ? $sede->telefonos->pluck('numero')->filter()->unique()->values()->all()
            : [];

        $direccion = null;
        $ciudad = null;
        if ($empresa) {
            $direccionModelo = $sede->direccion()->with('municipio')->first();
            $ciudad = $direccionModelo?->municipio?->municipio;
            $direccion = collect([$direccionModelo?->direccion, $ciudad])->filter()->implode(', ');
        }

        $datos = [
            'nombre' => $sede->nombre,
            'empresa' => $empresa?->razon_social,
            'nit' => $empresa?->nit,
            'telefonos' => $telefonos,
            'direccion' => $direccion ?: null,
            'contenido_qr' => null,
            'qr' => null,
        ];

        if ($telefonos === []) {
            return $datos;
        }

        $datos['contenido_qr'] = $this->vcard($datos);
        $datos['qr'] = $this->generarDataUri($datos['contenido_qr']);

        return $datos;
    }

    private function vcard(array $datos): string
    {
        $lineas = [
            'BEGIN:VCARD',
            'VERSION:3.0',
            'FN:'.$this->escaparVcard((string) $datos['nombre']),
        ];

        if (filled($datos['empresa'] ?? null)) {
            $lineas[] = 'ORG:'.$this->escaparVcard((string) $datos['empresa']);
        }

        foreach ($datos['telefonos'] as $telefono) {
            $lineas[] = 'TEL;TYPE=WORK,VOICE:'.$this->escaparVcard((string) $telefono);
        }

        if (filled($datos['direccion'] ?? null)) {
            $lineas[] = 'ADR;TYPE=WORK:;;'.$this->escaparVcard((string) $datos['direccion']).';;;;';
        }

        $lineas[] = 'END:VCARD';

        return implode("\r\n", $lineas);
    }

    private function escaparVcard(string $valor): string
    {
        return str_replace(
            ['\\', "\r\n", "\n", "\r", ';', ','],
            ['\\\\', '\\n', '\\n', '\\n', '\\;', '\\,'],
            $valor
        );
    }

    private function generarDataUri(string $contenido): string
    {
        $opciones = new QROptions([
            'eccLevel' => EccLevel::M,
            'outputBase64' => true,
        ]);

        return (new QRCode($opciones))->render($contenido);
    }
}
