<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Categoria;
use App\Models\Libro;
use App\Models\Prestamo;
use App\Models\Usuario;
use App\Support\SimplePDF;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReporteController extends Controller
{
    public function index()
    {
        Prestamo::marcarAtrasados();

        $mas_prestados = Libro::withCount('prestamos as veces')
            ->has('prestamos')->orderByDesc('veces')->take(10)->get();

        $mas_buscados = Libro::where('contador_vistas', '>', 0)
            ->orderByDesc('contador_vistas')->take(10)->get();

        $atrasados = Prestamo::with(['libro', 'usuario'])
            ->where('estado', 'atrasado')
            ->orderBy('fecha_devolucion_esperada')->get();

        $bajo_stock = Libro::where('cantidad_disponible', 0)->where('estado', 'activo')->get();

        $por_categoria = Categoria::withCount('libros as total')
            ->has('libros')->orderByDesc('total')->get();

        $usuarios_activos = Usuario::where('rol', 'estudiante')
            ->withCount('prestamos as total_prestamos')
            ->has('prestamos')->orderByDesc('total_prestamos')->take(10)->get();

        $en_uso = Prestamo::with(['libro', 'usuario'])
            ->whereIn('estado', Prestamo::ACTIVOS)
            ->orderBy('fecha_prestamo')->orderBy('id_prestamo')->get();

        $total_libros = Libro::count();

        $reg_por_dia  = $this->registrosPor('dia', 10);
        $reg_por_mes  = $this->registrosPor('mes', 12);
        $reg_por_anio = $this->registrosPor('anio', 10);

        $lib_por_dia  = $this->librosPor('dia', 10);
        $lib_por_mes  = $this->librosPor('mes', 12);
        $lib_por_anio = $this->librosPor('anio', 10);

        return view('admin.reportes.index', compact(
            'mas_prestados', 'mas_buscados', 'atrasados', 'bajo_stock', 'por_categoria', 'usuarios_activos',
            'reg_por_dia', 'reg_por_mes', 'reg_por_anio', 'lib_por_dia', 'lib_por_mes', 'lib_por_anio', 'en_uso', 'total_libros'
        ));
    }

    public function pdf(Request $request, string $tipo)
    {
        $pdf = new SimplePDF();
        $generado = now()->format('d/m/Y H:i');

        switch ($tipo) {
            case 'mas_buscados':
                $filas = Libro::where('contador_vistas', '>', 0)->orderByDesc('contador_vistas')->take(30)->get();
                $pdf->titulo("Biblioteca Ciencias del Desarrollo - UPEA - Reporte de Libros Mas Buscados");
                $pdf->subtitulo("Carrera de Ciencias del Desarrollo - Generado: " . $generado);
                $pdf->espacio();
                $anchos = [12, 45, 30, 10];
                $pdf->encabezadoTabla(["Codigo", "Titulo", "Autor", "Vistas"], $anchos);
                if ($filas->count() > 0) {
                    foreach ($filas as $f) {
                        $pdf->filaTabla([$f->codigo, $f->titulo, $f->autor, $f->contador_vistas], $anchos);
                    }
                } else {
                    $pdf->filaTabla(["Sin datos registrados aun.", "", "", ""], $anchos);
                }
                return $pdf->descargar("reporte_libros_mas_buscados.pdf");

            case 'mas_prestados':
                $filas = Libro::withCount('prestamos as veces')->has('prestamos')->orderByDesc('veces')->take(30)->get();
                $pdf->titulo("Biblioteca Ciencias del Desarrollo - UPEA - Reporte de Libros Mas Reservados");
                $pdf->subtitulo("Carrera de Ciencias del Desarrollo - Generado: " . $generado);
                $pdf->espacio();
                $anchos = [12, 45, 30, 10];
                $pdf->encabezadoTabla(["Codigo", "Titulo", "Autor", "Veces"], $anchos);
                if ($filas->count() > 0) {
                    foreach ($filas as $f) {
                        $pdf->filaTabla([$f->codigo, $f->titulo, $f->autor, $f->veces], $anchos);
                    }
                } else {
                    $pdf->filaTabla(["Sin datos registrados aun.", "", "", ""], $anchos);
                }
                return $pdf->descargar("reporte_libros_mas_reservados.pdf");

            case 'usuarios_registrados':
                $periodo = in_array($request->query('periodo'), ['dia', 'mes', 'anio']) ? $request->query('periodo') : 'dia';
                $titulos = ['dia' => 'Por Dia', 'mes' => 'Por Mes', 'anio' => 'Por Anio'];
                $etiquetas = ['dia' => 'Fecha (AAAA-MM-DD)', 'mes' => 'Mes (AAAA-MM)', 'anio' => 'Anio (AAAA)'];
                $filas = $this->registrosPor($periodo);
                $pdf->titulo("Biblioteca Ciencias del Desarrollo - UPEA");
                $pdf->subtitulo("Reporte de Usuarios Registrados (" . $titulos[$periodo] . ") - Generado: " . $generado);
                $pdf->espacio();
                $anchos = [40, 20];
                $pdf->encabezadoTabla([$etiquetas[$periodo], "Registrados"], $anchos);
                if ($filas->count() > 0) {
                    foreach ($filas as $f) {
                        $pdf->filaTabla([$f->fecha_grupo, $f->total], $anchos);
                    }
                } else {
                    $pdf->filaTabla(["Sin registros en este periodo.", "0"], $anchos);
                }
                return $pdf->descargar("reporte_usuarios_registrados_" . $periodo . ".pdf");

            case 'libros_registrados':
                $periodo = in_array($request->query('periodo'), ['dia', 'mes', 'anio']) ? $request->query('periodo') : 'dia';
                $titulos = ['dia' => 'Por Dia', 'mes' => 'Por Mes', 'anio' => 'Por Anio'];
                $etiquetas = ['dia' => 'Fecha (AAAA-MM-DD)', 'mes' => 'Mes (AAAA-MM)', 'anio' => 'Anio (AAAA)'];
                $filas = $this->librosPor($periodo);
                $pdf->titulo("Biblioteca Ciencias del Desarrollo - UPEA");
                $pdf->subtitulo("Reporte de Libros Registrados (" . $titulos[$periodo] . ") - Generado: " . $generado);
                $pdf->espacio();
                $anchos = [40, 20];
                $pdf->encabezadoTabla([$etiquetas[$periodo], "Libros"], $anchos);
                if ($filas->count() > 0) {
                    foreach ($filas as $f) {
                        $pdf->filaTabla([$f->fecha_grupo, $f->total], $anchos);
                    }
                } else {
                    $pdf->filaTabla(["Sin registros en este periodo.", "0"], $anchos);
                }
                return $pdf->descargar("reporte_libros_registrados_" . $periodo . ".pdf");

            case 'inventario_libros':
                $filas = Libro::orderBy('titulo')->get();
                $pdf->titulo("Biblioteca Ciencias del Desarrollo - UPEA");
                $pdf->subtitulo("Inventario General de Libros - Total de titulos: " . $filas->count() . " - Generado: " . $generado);
                $pdf->espacio();
                $anchos = [14, 52, 20];
                $pdf->encabezadoTabla(["Codigo", "Titulo", "Ejemplares"], $anchos);
                if ($filas->count() > 0) {
                    foreach ($filas as $f) {
                        $pdf->filaTabla([$f->codigo, $f->titulo, $f->cantidad_disponible . " de " . $f->cantidad_total . " ejemplares"], $anchos);
                    }
                } else {
                    $pdf->filaTabla(["", "No hay libros registrados.", ""], $anchos);
                }
                return $pdf->descargar("inventario_libros.pdf");

            case 'libros_en_uso':
                Prestamo::marcarAtrasados();
                $filas = Prestamo::with(['libro', 'usuario'])
                    ->whereIn('estado', Prestamo::ACTIVOS)
                    ->orderBy('fecha_prestamo')->orderBy('id_prestamo')->get();
                $pdf->titulo("Biblioteca Ciencias del Desarrollo - UPEA");
                $pdf->subtitulo("Seguimiento general de libros reservados y prestados (" . $filas->count() . ") - Generado: " . $generado);
                $pdf->espacio();
                $anchos = [22, 9, 30, 9, 10];
                $pdf->encabezadoTabla(["Usuario", "CI", "Libro", "Estado", "Fecha"], $anchos);
                if ($filas->count() > 0) {
                    foreach ($filas as $f) {
                        $pdf->filaTabla([$f->prestatario_nombre, $f->prestatario_ci ?? 's/d', $f->libro->titulo, ucfirst($f->estado), $f->fecha_prestamo], $anchos);
                    }
                } else {
                    $pdf->filaTabla(["No hay libros en uso.", "", "", "", ""], $anchos);
                }
                return $pdf->descargar("seguimiento_libros_en_uso.pdf");

            case 'seguimiento_fichas':
                $filas = Prestamo::with(['libro', 'usuario'])->orderBy('id_prestamo')->get();
                $pdf->titulo("Biblioteca Ciencias del Desarrollo - UPEA");
                $pdf->subtitulo("Universidad Publica de El Alto - Biblioteca \"QHANA WILLJTA\"");
                $pdf->subtitulo("Seguimiento de Prestamos por Ficha - Emitido: " . $generado);
                $pdf->espacio();
                $anchos = [8, 22, 30, 9, 10];
                $pdf->encabezadoTabla(["N. Ficha", "Usuario", "Titulo del Libro", "Estado", "Fecha"], $anchos);
                if ($filas->count() > 0) {
                    foreach ($filas as $f) {
                        $pdf->filaTabla([
                            str_pad($f->id_prestamo, 6, '0', STR_PAD_LEFT),
                            $f->prestatario_nombre,
                            $f->libro->titulo,
                            ucfirst($f->estado),
                            $f->fecha_prestamo,
                        ], $anchos);
                    }
                } else {
                    $pdf->filaTabla(["", "No hay fichas registradas.", "", "", ""], $anchos);
                }
                $pdf->espacio();
                $pdf->subtitulo("Total de registros: " . $filas->count());
                return $pdf->descargar("seguimiento_prestamos_por_ficha.pdf");

            case 'usuarios_activos':
                $filas = Usuario::where('rol', 'estudiante')->withCount('prestamos as total_prestamos')
                    ->has('prestamos')->orderByDesc('total_prestamos')->take(30)->get();
                $pdf->titulo("Biblioteca Ciencias del Desarrollo - UPEA - Reporte de Usuarios Mas Activos");
                $pdf->subtitulo("Carrera de Ciencias del Desarrollo - Generado: " . $generado);
                $pdf->espacio();
                $anchos = [30, 12, 30, 10];
                $pdf->encabezadoTabla(["Nombre", "CI", "Correo", "Total"], $anchos);
                if ($filas->count() > 0) {
                    foreach ($filas as $f) {
                        $pdf->filaTabla([$f->nombre_completo, $f->ci ?? 's/d', $f->correo, $f->total_prestamos], $anchos);
                    }
                } else {
                    $pdf->filaTabla(["Sin datos registrados aun.", "", "", ""], $anchos);
                }
                return $pdf->descargar("reporte_usuarios_mas_activos.pdf");
        }

        abort(404);
    }

    // Estudiantes registrados agrupados por día, mes o año
    private function registrosPor(string $periodo, ?int $limite = null)
    {
        $formato = ['dia' => '%Y-%m-%d', 'mes' => '%Y-%m', 'anio' => '%Y'][$periodo] ?? '%Y-%m-%d';

        $consulta = Usuario::where('rol', 'estudiante')
            ->select(DB::raw("DATE_FORMAT(fecha_registro, '$formato') AS fecha_grupo"), DB::raw('COUNT(*) AS total'))
            ->groupBy('fecha_grupo')
            ->orderByDesc('fecha_grupo');

        if ($limite) {
            $consulta->limit($limite);
        }

        return $consulta->get();
    }

    // Libros registrados agrupados por día, mes o año
    private function librosPor(string $periodo, ?int $limite = null)
    {
        $formato = ['dia' => '%Y-%m-%d', 'mes' => '%Y-%m', 'anio' => '%Y'][$periodo] ?? '%Y-%m-%d';

        $consulta = Libro::query()
            ->select(DB::raw("DATE_FORMAT(fecha_registro, '$formato') AS fecha_grupo"), DB::raw('COUNT(*) AS total'))
            ->groupBy('fecha_grupo')
            ->orderByDesc('fecha_grupo');

        if ($limite) {
            $consulta->limit($limite);
        }

        return $consulta->get();
    }
}
