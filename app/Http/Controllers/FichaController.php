<?php

namespace App\Http\Controllers;

use App\Models\Prestamo;
use Illuminate\Http\Request;
use App\Support\SimplePDF;
use Carbon\Carbon;

// Ficha de préstamo en formato tarjeta (la ve el dueño de la reserva o el personal)
class FichaController extends Controller
{
    public function show(Request $request, Prestamo $prestamo)
    {
        $usuario = auth()->user();

        if (!$usuario || ($prestamo->id_usuario != $usuario->id_usuario && !$usuario->esStaff())) {
            abort(403);
        }

        $prestamo->load(['libro', 'usuario']);

        return view('ficha', [
            'p'        => $prestamo,
            'embed'    => $request->boolean('embed'),
            'imprimir' => $request->boolean('imprimir'),
        ]);
    }

     // Ficha individual en PDF (tamaño carta). Solo el dueño del registro o el personal.
    public function pdf(Prestamo $prestamo)
    {
        $usuario = auth()->user();
        abort_unless($usuario && ($prestamo->id_usuario == $usuario->id_usuario || $usuario->esStaff()), 403);

        $prestamo->load(['libro', 'usuario']);
        $u = $prestamo->usuario;
        $numero = str_pad($prestamo->id_prestamo, 6, '0', STR_PAD_LEFT);
        $reservaHora = $prestamo->hora_reserva ? Carbon::parse($prestamo->hora_reserva)->format('H:i') : '--';

        $pdf = new SimplePDF();
        $pdf->titulo("Biblioteca Ciencias del Desarrollo - UPEA");
        $pdf->subtitulo("Universidad Publica de El Alto - Carrera de Ciencias del Desarrollo - Biblioteca \"QHANA WILLJTA\"");
        $pdf->titulo("FICHA DE PRESTAMO DE LIBRO  N. " . $numero);
        $pdf->espacio();

        $a = [22, 64];
        $filas = [
            ["USUARIO", ""],
            ["Nombre y Apellidos", $prestamo->prestatario_nombre],
            ["C.I.", $prestamo->prestatario_ci ?: '--'],
            ["Tipo de usuario", ucfirst($u->rol ?? 'visitante')],
            ["Carrera / Paralelo", (($u->carrera ?? $prestamo->carrera_prestatario) ?: '--') . ' / ' . (($u->curso ?? '') ?: '--')],
            ["Matricula", ($u->registro_universitario ?? '') ?: '--'],
            ["Fono/Cel.", (($u->telefono ?? $prestamo->telefono_prestatario) ?: '--')],
            ["LIBRO", ""],
            ["Codigo", $prestamo->libro->codigo],
            ["Titulo", $prestamo->libro->titulo],
            ["Autor", $prestamo->libro->autor],
            ["Sala", "Biblioteca"],
            ["RESERVA", ""],
            ["Fecha de reserva", Carbon::parse($prestamo->fecha_prestamo)->format('d/m/Y')],
            ["Hora de reserva", $reservaHora],
            ["Estado", ucfirst($prestamo->estado)],
        ];
        foreach ($filas as $f) {
            $pdf->filaTabla($f, $a);
        }

        $pdf->espacio();
        $pdf->caja("REQUISITOS OBLIGATORIOS PARA RECOGER EL LIBRO", [
            "ESTUDIANTES: carnet de identidad original y/o matricula universitaria.",
            "DOCENTES: carnet de identidad original y fotocopia de su memorandum de asignacion.",
            "NOTA: todo el proceso de prestamo es estrictamente personal y presencial.",
            "Horario de atencion: " . Prestamo::HORA_APERTURA . " a " . Prestamo::HORA_CIERRE . ". El libro se retira y devuelve el mismo dia.",
        ]);

        return $pdf->descargar("ficha_prestamo_" . $numero . ".pdf");
    }
}
