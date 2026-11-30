<?php

namespace App\Http\Controllers\Ayudante;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

// Pasantes y becari@s administran solo estudiantes y docentes (no personal, no eliminan)
class UsuarioController extends Controller
{
    private const ROLES = ['estudiante', 'docente'];

    private const CAMPOS_COMUNES = [
        'ci', 'registro_universitario', 'carrera', 'telefono', 'direccion',
        'nombre_referencia', 'telefono_referencia', 'direccion_referencia',
    ];

    private function datosPorRol(Request $request, string $rol): array
    {
        $datos = $request->only(self::CAMPOS_COMUNES);
        $datos['materia']  = $rol === 'docente' ? $request->input('materia') : null;
        $datos['semestre'] = $rol === 'estudiante' ? $request->input('semestre') : null;
        $datos['curso']    = $rol === 'estudiante' ? $request->input('curso') : null;

        return $datos;
    }

    public function index(Request $request)
    {
        $busqueda = trim((string) $request->query('q', ''));
        $filtro_rol = (string) $request->query('rol', 'todos');
        $orden = (string) $request->query('orden', 'recientes');

        $usuarios = Usuario::whereIn('rol', self::ROLES)
            ->when($busqueda !== '', function ($q) use ($busqueda) {
                $escapado = addcslashes($busqueda, '%_\\');
                $like = "%$escapado%";
                $q->where(function ($w) use ($like) {
                    $w->where('nombre_completo', 'like', $like)
                      ->orWhere('usuario', 'like', $like)
                      ->orWhere('correo', 'like', $like)
                      ->orWhere('ci', 'like', $like)
                      ->orWhere('registro_universitario', 'like', $like);
                });
            })
            ->when(in_array($filtro_rol, self::ROLES), fn ($q) => $q->where('rol', $filtro_rol))
            ->ordenar($orden)
            ->paginate(15)
            ->withQueryString();

        return view('ayudantes.usuarios.index', compact('usuarios', 'busqueda', 'filtro_rol', 'orden'));
    }

    public function create()
    {
        return view('ayudantes.usuarios.create');
    }

    public function store(Request $request)
    {
        $obligatorios = 'Nombre, usuario, correo, CI, contraseña y rol son obligatorios.';
        $duplicado = 'Error: el usuario o el correo ya están registrados, o hubo un problema al guardar los datos.';

        $request->validate([
            'nombre_completo'        => ['required', 'max:150'],
            'usuario'                => ['required', 'max:60', 'regex:/^\S+$/', 'unique:usuarios,usuario'],
            'correo'                 => ['required', 'email', 'max:150', 'unique:usuarios,correo'],
            'ci'                     => ['required', 'max:20'],
            'contrasena'             => ['required', 'min:6', 'max:100'],
            'rol'                    => ['required', 'in:estudiante,docente'],
            'registro_universitario' => ['nullable', 'max:30'],
            'carrera'                => ['nullable', 'max:100'],
            'telefono'               => ['nullable', 'max:20'],
            'direccion'              => ['nullable', 'max:200'],
            'nombre_referencia'      => ['nullable', 'max:150'],
            'telefono_referencia'    => ['nullable', 'max:20'],
            'direccion_referencia'   => ['nullable', 'max:200'],
            'materia'                => ['required_if:rol,docente', 'nullable', 'max:100'],
            'semestre'               => ['required_if:rol,estudiante', 'nullable', 'max:30'],
            'curso'                  => ['required_if:rol,estudiante', 'nullable', 'max:30'],
        ], [
            'nombre_completo.required' => $obligatorios,
            'usuario.required'         => $obligatorios,
            'correo.required'          => $obligatorios,
            'ci.required'              => $obligatorios,
            'contrasena.required'      => $obligatorios,
            'rol.required'             => $obligatorios,
            'rol.in'                   => $obligatorios,
            'materia.required_if'      => 'La materia que imparte es obligatoria para docentes.',
            'contrasena.min'           => 'La contraseña debe tener al menos 6 caracteres.',
            'usuario.regex'            => 'El nombre de usuario no puede tener espacios.',
            'usuario.unique'           => $duplicado,
            'correo.unique'            => $duplicado,
            'correo.email'             => $duplicado,
            'semestre.required_if'     => 'El semestre es obligatorio para estudiantes.',
            'curso.required_if'        => 'El curso es obligatorio para estudiantes.',
        ]);

        $rol = $request->input('rol');

        try {
            Usuario::create(array_merge([
                'nombre_completo' => $request->input('nombre_completo'),
                'usuario'         => $request->input('usuario'),
                'correo'          => $request->input('correo'),
                'contrasena'      => Hash::make($request->input('contrasena')),
                'rol'             => $rol,
            ], $this->datosPorRol($request, $rol)));
        } catch (\Throwable $e) {
            report($e);
            return back()->withInput()->with('error', $duplicado);
        }

        return redirect()->route('ayudantes.usuarios.index')->with('msg', 'Usuario registrado correctamente');
    }

    public function edit(Usuario $usuario)
    {
        abort_unless(in_array($usuario->rol, self::ROLES), 404);

        return view('ayudantes.usuarios.edit', compact('usuario'));
    }

    public function update(Request $request, Usuario $usuario)
    {
        abort_unless(in_array($usuario->rol, self::ROLES), 404);

        $mensajeDup = 'Error al actualizar. Verifique que el usuario y el correo no estén duplicados.';

        $request->validate([
            'nombre_completo'        => ['required', 'max:150'],
            'usuario'                => ['required', 'max:60', 'regex:/^\S+$/', Rule::unique('usuarios', 'usuario')->ignore($usuario->id_usuario, 'id_usuario')],
            'correo'                 => ['required', 'email', 'max:150', Rule::unique('usuarios', 'correo')->ignore($usuario->id_usuario, 'id_usuario')],
            'ci'                     => ['required', 'max:20'],
            'rol'                    => ['required', 'in:estudiante,docente'],
            'estado'                 => ['required', 'in:activo,inactivo'],
            'nueva_contrasena'       => ['nullable', 'min:6', 'max:100'],
            'registro_universitario' => ['nullable', 'max:30'],
            'carrera'                => ['nullable', 'max:100'],
            'telefono'               => ['nullable', 'max:20'],
            'direccion'              => ['nullable', 'max:200'],
            'nombre_referencia'      => ['nullable', 'max:150'],
            'telefono_referencia'    => ['nullable', 'max:20'],
            'direccion_referencia'   => ['nullable', 'max:200'],
            'materia'                => ['required_if:rol,docente', 'nullable', 'max:100'],
            'semestre'               => ['required_if:rol,estudiante', 'nullable', 'max:30'],
            'curso'                  => ['required_if:rol,estudiante', 'nullable', 'max:30'],
        ], [
            'nombre_completo.required' => 'El nombre completo es obligatorio.',
            'usuario.required'         => 'El usuario es obligatorio.',
            'correo.required'          => 'El correo es obligatorio.',
            'ci.required'              => 'El carnet de identidad (CI) es obligatorio.',
            'usuario.regex'            => 'El nombre de usuario no puede tener espacios.',
            'usuario.unique'           => $mensajeDup,
            'correo.unique'            => $mensajeDup,
            'correo.email'             => 'Correo electrónico no válido.',
            'nueva_contrasena.min'     => 'La contraseña debe tener al menos 6 caracteres.',
            'materia.required_if'      => 'La materia que imparte es obligatoria para docentes.',
            'semestre.required_if'     => 'El semestre es obligatorio para estudiantes.',
            'curso.required_if'        => 'El curso es obligatorio para estudiantes.',
        ]);

        $rol = $request->input('rol');

        $datos = array_merge(
            $request->only(['nombre_completo', 'usuario', 'correo', 'rol', 'estado']),
            $this->datosPorRol($request, $rol)
        );

        if ($request->filled('nueva_contrasena')) {
            $datos['contrasena'] = Hash::make($request->input('nueva_contrasena'));
        }

        try {
            $usuario->update($datos);
        } catch (\Throwable $e) {
            report($e);
            return back()->withInput()->with('error', $mensajeDup);
        }

        return redirect()->route('ayudantes.usuarios.index')->with('msg', 'Usuario actualizado correctamente');
    }
}