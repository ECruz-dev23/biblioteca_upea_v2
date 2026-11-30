<?php

namespace App\Http\Controllers;

use App\Models\BusquedaLog;
use App\Models\Categoria;
use App\Models\Libro;
use App\Models\Prestamo;
use Illuminate\Http\Request;

class CatalogoController extends Controller
{
    public function index(Request $request)
    {
        $categorias_lista = Categoria::orderBy('nombre')->get();

        $busqueda = trim((string) $request->query('q', ''));
        $categoria_id = (string) $request->query('categoria', '');
        $vista = (string) $request->query('vista', 'todos');
        $titulo_seccion = 'Catálogo General';

        $orden = (string) $request->query('orden', $vista === 'mas_buscados' ? 'mas_buscados' : 'titulo_asc');
        if (!array_key_exists($orden, Libro::ORDENES)) {
            $orden = 'titulo_asc';
        }

        $query = Libro::with('categoria')->where('estado', 'activo');

        if ($busqueda === '') {
            session()->forget('ultima_busqueda');
        }

        if ($busqueda !== '') {
            // Se registra la búsqueda una sola vez (no al cambiar de página u orden)
            if (session('ultima_busqueda') !== $busqueda) {
                BusquedaLog::create(['termino' => mb_substr($busqueda, 0, 150)]);
                session(['ultima_busqueda' => $busqueda]);
            }

            $query->buscar($busqueda);
            $titulo_seccion = 'Resultados para: "' . $busqueda . '"';

        } elseif ($vista === 'mas_buscados') {
            $query->where('contador_vistas', '>', 0);
            $titulo_seccion = 'Libros Más Buscados';

        } elseif ($categoria_id !== '') {
            $query->where('id_categoria', $categoria_id);
            $cat = $categorias_lista->firstWhere('id_categoria', (int) $categoria_id);
            if ($cat) {
                $titulo_seccion = 'Categoría: ' . $cat->nombre;
            }
        }

        $libros = $query->ordenar($orden)->paginate(12)->withQueryString();

        return view('catalogo.index', compact(
            'libros', 'categorias_lista', 'busqueda', 'categoria_id', 'vista', 'titulo_seccion', 'orden'
        ));
    }

    // Devuelve el detalle de un libro en JSON (lo usa el modal) y suma una vista
    public function detalle($id)
    {
        $libro = Libro::with('categoria')
            ->where('id_libro', $id)
            ->where('estado', 'activo')
            ->first();

        if (!$libro) {
            return response()->json(['exito' => false, 'mensaje' => 'Libro no encontrado.']);
        }

        $libro->increment('contador_vistas');

        $datos = array_merge($libro->attributesToArray(), [
            'categoria' => $libro->categoria->nombre ?? null,
        ]);

        $usuario = auth()->user();

        return response()->json([
            'exito'         => true,
            'libro'         => $datos,
            'sesion_activa' => (bool) $usuario,
            'es_estudiante' => $usuario ? $usuario->esEstudiante() : false,
            'tiene_activo'  => ($usuario && $usuario->esEstudiante()) ? Prestamo::usuarioTieneActivo($usuario->id_usuario) : false,
        ]);
    }
}