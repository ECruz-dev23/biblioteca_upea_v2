<?php

namespace App\Http\Controllers;

use App\Models\Libro;
use App\Models\Prestamo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PrestamoController extends Controller
{
    public const ORDENES = [
        'recientes'        => 'Más recientes (descendente)',
        'antiguos'         => 'Más antiguos (ascendente)',
        'libro_asc'        => 'Libro: A - Z',
        'libro_desc'       => 'Libro: Z - A',
        'prestatario_asc'  => 'Prestatario: A - Z',
        'prestatario_desc' => 'Prestatario: Z - A',
        'vence_asc'        => 'Fecha esperada (ascendente)',
        'vence_desc'       => 'Fecha esperada (descendente)',
    ];

    // 'admin' o 'ayudantes' según la ruta desde la que se llama
    private function panel(): string
    {
        return request()->routeIs('admin.*') ? 'admin' : 'ayudantes';
    }

    public function index(Request $request)
    {
        Prestamo::marcarAtrasados();

        $filtro = (string) $request->query('estado', 'todos');
        $busqueda = trim((string) $request->query('q', ''));
        $orden = (string) $request->query('orden', 'recientes');
        if (!array_key_exists($orden, self::ORDENES)) {
            $orden = 'recientes';
        }

        $prestatario = 'COALESCE(usuarios.nombre_completo, prestamos.nombre_prestatario)';

        $prestamos = Prestamo::with(['libro', 'usuario'])
            ->select('prestamos.*')
            ->join('libros', 'libros.id_libro', '=', 'prestamos.id_libro')
            ->leftJoin('usuarios', 'usuarios.id_usuario', '=', 'prestamos.id_usuario')
            ->when($filtro !== 'todos', fn ($q) => $q->where('prestamos.estado', $filtro))
            ->when($busqueda !== '', function ($q) use ($busqueda) {
                $like = "%$busqueda%";
                $q->where(function ($w) use ($like) {
                    $w->where('libros.titulo', 'like', $like)
                      ->orWhere('libros.codigo', 'like', $like)
                      ->orWhere('usuarios.nombre_completo', 'like', $like)
                      ->orWhere('usuarios.ci', 'like', $like)
                      ->orWhere('prestamos.nombre_prestatario', 'like', $like)
                      ->orWhere('prestamos.ci_prestatario', 'like', $like);
                });
            })
            ->when(true, function ($q) use ($orden, $prestatario) {
                return match ($orden) {
                    'antiguos'         => $q->orderBy('prestamos.id_prestamo'),
                    'libro_asc'        => $q->orderBy('libros.titulo'),
                    'libro_desc'       => $q->orderByDesc('libros.titulo'),
                    'prestatario_asc'  => $q->orderByRaw("$prestatario ASC"),
                    'prestatario_desc' => $q->orderByRaw("$prestatario DESC"),
                    'vence_asc'        => $q->orderBy('prestamos.fecha_devolucion_esperada'),
                    'vence_desc'       => $q->orderByDesc('prestamos.fecha_devolucion_esperada'),
                    default            => $q->orderByDesc('prestamos.id_prestamo'),
                };
            })
            ->paginate(15)
            ->withQueryString();

        return view('prestamos.index', [
            'prestamos' => $prestamos,
            'filtro'    => $filtro,
            'busqueda'  => $busqueda,
            'orden'     => $orden,
            'ordenes'   => self::ORDENES,
            'panel'     => $this->panel(),
        ]);
    }

    public function create()
    {
        $libros = Libro::where('cantidad_disponible', '>', 0)
            ->where('estado', 'activo')
            ->orderBy('titulo')
            ->get();

        return view('prestamos.create', [
            'libros' => $libros,
            'panel'  => $this->panel(),
        ]);
    }

    // Préstamo presencial: la fecha es la de hoy y se devuelve el mismo día (hasta el cierre)
    public function store(Request $request)
    {
        if (!$request->filled('id_libro') || !$request->filled('nombre_prestatario') || !$request->filled('ci_prestatario')) {
            return back()->withInput()->with('error', 'Selecciona un libro y completa al menos el nombre y CI del prestatario.');
        }

        // Validación de longitudes máximas contra columnas VARCHAR (Punto #12)
        $request->validate([
            'id_libro'             => 'required|integer',
            'nombre_prestatario'   => 'required|string|max:150',
            'ci_prestatario'       => 'required|string|max:20',
            'carrera_prestatario'  => 'nullable|string|max:100',
            'telefono_prestatario' => 'nullable|string|max:20',
            'observaciones'        => 'nullable|string|max:255',
        ]);

        $ci = trim($request->input('ci_prestatario'));
        $hoy = Prestamo::ahora()->toDateString();

        try {
            $resultado = DB::transaction(function () use ($request, $ci, $hoy) {
                // Verificar dentro de la transacción para evitar doble préstamo simultáneo al mismo CI (Punto #7)
                $ocupado = Prestamo::whereIn('estado', Prestamo::ACTIVOS)
                    ->where(function ($q) use ($ci) {
                        $q->where('ci_prestatario', $ci)
                          ->orWhereHas('usuario', fn ($u) => $u->where('ci', $ci));
                    })
                    ->lockForUpdate()
                    ->exists();

                if ($ocupado) {
                    return 'ocupado';
                }

                $libro = Libro::where('id_libro', $request->input('id_libro'))
                    ->where('estado', 'activo')
                    ->lockForUpdate()
                    ->first();

                if (!$libro || $libro->cantidad_disponible < 1) {
                    return 'sin_stock';
                }

                Prestamo::create([
                    'id_libro'                  => $libro->id_libro,
                    'id_usuario'                => null,
                    'id_registrado_por'         => auth()->id(),
                    'origen'                    => 'presencial',
                    'nombre_prestatario'        => trim($request->input('nombre_prestatario')),
                    'ci_prestatario'            => $ci,
                    'carrera_prestatario'       => $request->input('carrera_prestatario'),
                    'telefono_prestatario'      => $request->input('telefono_prestatario'),
                    'fecha_prestamo'            => $hoy,
                    'fecha_devolucion_esperada' => $hoy,
                    'observaciones'             => $request->input('observaciones'),
                    'estado'                    => 'prestado',
                ]);
                $libro->decrement('cantidad_disponible');

                return 'ok';
            });
        } catch (\Throwable $e) {
            report($e); // Registra el error real en storage/logs/laravel.log (Punto #8)
            return back()->withInput()->with('error', 'Ocurrió un error al registrar el préstamo.');
        }

        if ($resultado === 'ocupado') {
            return back()->withInput()->with('error', 'Esta persona ya tiene un libro reservado o prestado. Podrá llevar otro cuando lo devuelva.');
        }

        if ($resultado === 'sin_stock') {
            return back()->withInput()->with('error', 'No hay ejemplares disponibles de este libro.');
        }

        return redirect()->route($this->panel() . '.prestamos.index')
            ->with('msg', 'Préstamo registrado correctamente');
    }

    // Reserva web -> Prestado: el personal entrega el libro al estudiante
    public function prestar(Prestamo $prestamo)
    {
        $volver = redirect()->route($this->panel() . '.prestamos.index');

        Prestamo::marcarAtrasados(); // cancela reservas vencidas
        $prestamo->refresh();

        if ($prestamo->estado !== 'reservado') {
            return $volver->with('msg', 'Esta reserva ya no está pendiente (fue entregada, cancelada o venció).');
        }

        $hoy = Prestamo::ahora()->toDateString();

        $prestamo->update([
            'estado'                    => 'prestado',
            'fecha_prestamo'            => $hoy,
            'fecha_devolucion_esperada' => $hoy,
        ]);

        return $volver->with('msg', 'Libro entregado: la reserva pasó a Prestado. Debe devolverse hoy hasta las ' . Prestamo::HORA_CIERRE . '.');
    }

    // Cancela una reserva y libera el ejemplar
    public function cancelar(Prestamo $prestamo)
    {
        $volver = redirect()->route($this->panel() . '.prestamos.index');

        if ($prestamo->estado !== 'reservado') {
            return $volver->with('msg', 'Solo se pueden cancelar reservas pendientes.');
        }

        DB::transaction(function () use ($prestamo) {
            $prestamo->update(['estado' => 'cancelado']);
            Libro::where('id_libro', $prestamo->id_libro)->increment('cantidad_disponible');
        });

        return $volver->with('msg', 'Reserva cancelada. El ejemplar volvió a estar disponible.');
    }

    // Marca un préstamo como devuelto y repone el ejemplar
    public function devolver(Prestamo $prestamo)
    {
        $volver = redirect()->route($this->panel() . '.prestamos.index');

        if (!in_array($prestamo->estado, ['prestado', 'atrasado'])) {
            return $volver->with('msg', 'Este registro no tiene un libro prestado para devolver.');
        }

        try {
            DB::transaction(function () use ($prestamo) {
                $prestamo->update([
                    'estado'                => 'devuelto',
                    'fecha_devolucion_real' => Prestamo::ahora()->toDateString(),
                ]);
                Libro::where('id_libro', $prestamo->id_libro)->increment('cantidad_disponible');
            });
        } catch (\Throwable $e) {
            report($e); // Registra el error real en storage/logs/laravel.log (Punto #8)
            return $volver->with('msg', 'Error al registrar la devolución');
        }

        return $volver->with('msg', 'Devolución registrada correctamente');
    }
}