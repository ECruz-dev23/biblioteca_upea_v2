<?php

namespace App\Http\Controllers;

use App\Models\Libro;
use App\Models\Prestamo;
use App\Models\Usuario;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReservaController extends Controller
{
    // "Mis reservas" del estudiante
    public function index()
    {
        $usuario = auth()->user();
        if (!$usuario || !$usuario->esEstudiante()) {
            return redirect()->route('catalogo');
        }

        Prestamo::marcarAtrasados();

        $prestamos = Prestamo::with('libro')
            ->where('id_usuario', $usuario->id_usuario)
            ->orderByDesc('id_prestamo')
            ->get();

        return view('catalogo.mis_reservas', compact('prestamos'));
    }

    // Reserva en línea (responde JSON, lo llama catalogo.js)
    // - Queda "reservado" hasta que el personal entregue el libro (botón "Prestar").
    // - Solo se permite UN libro reservado/prestado por usuario; se habilita de nuevo al devolverlo.
    // - Reglamento: atención de 08:00 a 18:30; se retira y devuelve el mismo día.
    public function store(Request $request)
    {
        $usuario = auth()->user();
        if (!$usuario || !$usuario->esEstudiante()) {
            return response()->json(['exito' => false, 'mensaje' => 'Debes iniciar sesión como estudiante para reservar un libro.']);
        }
        
        $forzar = $request->boolean('forzar_horario');
        $fueraDeHorario = !Prestamo::dentroDeHorario();

        if (!Prestamo::dentroDeHorario()) {
            return response()->json(['exito' => false, 'mensaje' => 'Las reservas se atienden de ' . Prestamo::HORA_APERTURA . ' a ' . Prestamo::HORA_CIERRE . '. Intenta nuevamente dentro de ese horario.']);
        }

        Prestamo::marcarAtrasados();

        $mensajeActivo = 'Solo puedes tener un libro reservado o prestado a la vez. Podrás reservar otro cuando devuelvas el que tienes.';

        if (Prestamo::usuarioTieneActivo($usuario->id_usuario)) {
            return response()->json(['exito' => false, 'mensaje' => $mensajeActivo]);
        }

        $id_libro = (int) $request->input('id_libro', 0);
        $observaciones = trim((string) $request->input('observaciones', ''));
        
        // Reserva confirmada fuera de horario (2.º intento): si es después del cierre queda para el
        // siguiente día de atención, para que no se cancele de inmediato por vencimiento del día.
        $ahora = Prestamo::ahora();
        $hoy = ($fueraDeHorario && $ahora->format('H:i') > Prestamo::HORA_CIERRE)
            ? $ahora->copy()->addDay()->toDateString()
            : $ahora->toDateString();

        try {
            $resultado = DB::transaction(function () use ($id_libro, $usuario, $hoy, $observaciones) {
                // Se bloquea al usuario para que dos clics simultáneos no creen dos reservas
                Usuario::where('id_usuario', $usuario->id_usuario)->lockForUpdate()->first();
                if (Prestamo::usuarioTieneActivo($usuario->id_usuario)) {
                    return 'activo';
                }

                // lockForUpdate evita que dos estudiantes tomen el último ejemplar a la vez
                $libro = Libro::where('id_libro', $id_libro)->where('estado', 'activo')->lockForUpdate()->first();
                if (!$libro || $libro->cantidad_disponible < 1) {
                    return null;
                }

                $prestamo = Prestamo::create([
                    'id_libro'                  => $libro->id_libro,
                    'id_usuario'                => $usuario->id_usuario,
                    'id_registrado_por'         => $usuario->id_usuario,
                    'origen'                    => 'estudiante',
                    'fecha_prestamo'            => $hoy,
                    'hora_reserva'              => Prestamo::ahora()->format('H:i:s'),
                    'fecha_devolucion_esperada' => $hoy,
                    'observaciones'             => $observaciones,
                    'estado'                    => 'reservado',
                ]);
                // Se aparta el ejemplar mientras espera ser recogido
                $libro->decrement('cantidad_disponible');

                return ['libro' => $libro, 'prestamo' => $prestamo];
            });
        } catch (\Throwable $e) {
            return response()->json(['exito' => false, 'mensaje' => 'Ocurrió un error al registrar la reserva.']);
        }

        if ($resultado === 'activo') {
            return response()->json(['exito' => false, 'mensaje' => $mensajeActivo]);
        }
        if (!$resultado) {
            return response()->json(['exito' => false, 'mensaje' => 'No hay ejemplares disponibles de este libro.']);
        }

        return response()->json([
            'exito'            => true,
            'mensaje'          => 'Reserva registrada.',
            'titulo'           => $resultado['libro']->titulo,
            'fecha_prestamo'   => Carbon::parse($hoy)->format('d/m/Y'),
            'fecha_devolucion' => Carbon::parse($hoy)->format('d/m/Y'),
            'hora_limite'      => Prestamo::HORA_CIERRE,
            'url_ficha'        => route('ficha', $resultado['prestamo']->id_prestamo),
            'pdf_url'          => route('ficha.pdf', $resultado['prestamo']->id_prestamo),
        ]);
    }
}
