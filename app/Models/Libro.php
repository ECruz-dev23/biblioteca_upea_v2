<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Libro extends Model
{
    protected $table = 'libros';
    protected $primaryKey = 'id_libro';
    public $timestamps = false;

    protected $fillable = [
        'codigo', 'isbn', 'portada', 'titulo', 'autor', 'editorial', 'anio_publicacion', 'id_categoria',
        'descripcion', 'cantidad_total', 'cantidad_disponible', 'ubicacion',
        'contador_vistas', 'estado',
    ];

    // Opciones del filtro de orden (se usan en el <select> de todas las barras de búsqueda de libros)
    public const ORDENES = [
        'titulo_asc'    => 'Título: A - Z',
        'titulo_desc'   => 'Título: Z - A',
        'autor_asc'     => 'Autor: A - Z',
        'autor_desc'    => 'Autor: Z - A',
        'recientes'     => 'Más recientes (descendente)',
        'antiguos'      => 'Más antiguos (ascendente)',
        'mas_buscados'  => 'Más buscados',
        'mas_prestados' => 'Más prestados',
        'disponibles'   => 'Más ejemplares disponibles',
    ];

    // Busca por título, autor, código, ISBN o editorial (escapando comodines % y _)
    public function scopeBuscar($query, string $texto)
    {
        if ($texto === '') {
            return $query;
        }
        $escapado = addcslashes($texto, '%_\\');
        $like = "%$escapado%";

        return $query->where(function ($w) use ($like) {
            $w->where('titulo', 'like', $like)
              ->orWhere('autor', 'like', $like)
              ->orWhere('codigo', 'like', $like)
              ->orWhere('isbn', 'like', $like)
              ->orWhere('editorial', 'like', $like);
        });
    }

    public function scopeOrdenar($query, ?string $orden)
    {
        return match ($orden) {
            'titulo_desc'   => $query->orderByDesc('titulo'),
            'autor_asc'     => $query->orderBy('autor')->orderBy('titulo'),
            'autor_desc'    => $query->orderByDesc('autor')->orderBy('titulo'),
            'recientes'     => $query->orderByDesc('fecha_registro')->orderByDesc('id_libro'),
            'antiguos'      => $query->orderBy('fecha_registro')->orderBy('id_libro'),
            'mas_buscados'  => $query->orderByDesc('contador_vistas')->orderBy('titulo'),
            'mas_prestados' => $query->withCount('prestamos')->orderByDesc('prestamos_count')->orderBy('titulo'),
            'disponibles'   => $query->orderByDesc('cantidad_disponible')->orderBy('titulo'),
            default         => $query->orderBy('titulo'),
        };
    }

    public function getPortadaUrlAttribute(): ?string
    {
        return $this->portada ? asset('img/portadas/' . $this->portada) : null;
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class, 'id_categoria', 'id_categoria');
    }

    public function prestamos(): HasMany
    {
        return $this->hasMany(Prestamo::class, 'id_libro', 'id_libro');
    }
}