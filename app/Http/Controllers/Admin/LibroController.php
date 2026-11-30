<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Categoria;
use App\Models\Libro;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class LibroController extends Controller
{
    private function reglas(?Libro $libro = null): array
    {
        return [
            'codigo'           => ['required', 'max:30', Rule::unique('libros', 'codigo')->ignore($libro?->id_libro, 'id_libro')],
            'isbn'             => ['nullable', 'max:20', Rule::unique('libros', 'isbn')->ignore($libro?->id_libro, 'id_libro')],
            'portada'          => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'titulo'           => ['required', 'max:200'],
            'autor'            => ['required', 'max:150'],
            'editorial'        => ['nullable', 'max:100'],
            'anio_publicacion' => ['nullable', 'date'],
            'id_categoria'     => ['nullable', 'exists:categorias,id_categoria'],
            'descripcion'      => ['nullable', 'max:2000'],
            'cantidad_total'   => ['required', 'integer', 'min:1'],
            'ubicacion'        => ['nullable', 'max:50'],
        ];
    }

    private function mensajes(): array
    {
        $obligatorios = 'Los campos código, título y autor son obligatorios.';
        $invalido = 'Error: el código ya existe o los datos son inválidos.';

        return [
            'codigo.required'       => $obligatorios,
            'titulo.required'       => $obligatorios,
            'autor.required'        => $obligatorios,
            'codigo.unique'         => $invalido,
            'isbn.unique'           => 'Error: ese ISBN ya está registrado en otro libro.',
            'isbn.max'              => $invalido,
            'portada.image'         => 'Error: la portada debe ser una imagen.',
            'portada.mimes'         => 'Error: la portada debe ser JPG, JPEG, PNG o WEBP.',
            'portada.max'           => 'Error: la portada no puede superar los 2 MB.',
            'codigo.max'            => $invalido,
            'titulo.max'            => $invalido,
            'autor.max'             => $invalido,
            'editorial.max'         => $invalido,
            'ubicacion.max'         => $invalido,
            'descripcion.max'       => $invalido,
            'anio_publicacion.date' => $invalido,
            'cantidad_total.*'      => $invalido,
            'id_categoria.exists'   => $invalido,
        ];
    }

    // 'admin' o 'ayudantes' según la ruta (los ayudantes también registran y editan libros)
    private function panel(): string
    {
        return request()->routeIs('admin.*') ? 'admin' : 'ayudantes';
    }

    private function guardarPortada(Request $request, ?string $anterior = null): ?string
    {
        if (!$request->hasFile('portada')) {
            return $anterior;
        }

        $archivo = $request->file('portada');
        $nombre = 'portada_' . Str::random(20) . '.' . $archivo->extension();
        $archivo->move(public_path('img/portadas'), $nombre);

        $this->borrarPortada($anterior);

        return $nombre;
    }

    private function borrarPortada(?string $nombre): void
    {
        if ($nombre && is_file($ruta = public_path('img/portadas/' . $nombre))) {
            @unlink($ruta);
        }
    }

    public function index(Request $request)
    {
        $busqueda = trim((string) $request->query('q', ''));
        $orden = (string) $request->query('orden', 'titulo_asc');
        if (!array_key_exists($orden, Libro::ORDENES)) {
            $orden = 'titulo_asc';
        }

        $libros = Libro::with('categoria')
            ->buscar($busqueda)
            ->ordenar($orden)
            ->paginate(15)
            ->withQueryString();

        $vista = $this->panel() === 'admin' ? 'admin.libros.index' : 'ayudantes.libros.index';

        return view($vista, compact('libros', 'busqueda', 'orden'));
    }

    public function create()
    {
        return view('admin.libros.create', [
            'libro'      => new Libro(['cantidad_total' => 1]),
            'categorias' => Categoria::orderBy('nombre')->get(),
            'panel'      => $this->panel(),
        ]);
    }

    public function store(Request $request)
    {
        $datos = $request->validate($this->reglas(), $this->mensajes());
        $datos['cantidad_disponible'] = $datos['cantidad_total'];
        $datos['portada'] = $this->guardarPortada($request);

        Libro::create($datos);

        return redirect()->route($this->panel() . '.libros.index')->with('msg', 'Libro registrado correctamente');
    }

    public function edit(Libro $libro)
    {
        return view('admin.libros.edit', [
            'libro'      => $libro,
            'categorias' => Categoria::orderBy('nombre')->get(),
            'panel'      => $this->panel(),
        ]);
    }

    public function update(Request $request, Libro $libro)
    {
        $reglas = $this->reglas($libro);
        $reglas['estado'] = ['required', 'in:activo,inactivo'];

        $datos = $request->validate($reglas, $this->mensajes());

        // Se conserva la cantidad de ejemplares que están prestados
        $prestados = $libro->cantidad_total - $libro->cantidad_disponible;
        $datos['cantidad_disponible'] = max(0, $datos['cantidad_total'] - $prestados);
        $datos['portada'] = $this->guardarPortada($request, $libro->portada);

        $libro->update($datos);

        return redirect()->route($this->panel() . '.libros.index')->with('msg', 'Libro actualizado correctamente');
    }

    // Desactiva el libro (nunca se borra: se conserva el historial)
    public function destroy(Libro $libro)
    {
        $libro->update(['estado' => 'inactivo']);

        return redirect()->route('admin.libros.index')
            ->with('msg', 'Libro desactivado correctamente. Ya no aparece en el catálogo, pero su historial se conserva.');
    }

    public function activar(Libro $libro)
    {
        $libro->update(['estado' => 'activo']);

        return redirect()->route('admin.libros.index')->with('msg', 'Libro reactivado correctamente');
    }
}