<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class Prestamo extends Model
{
    // Reglamento: el préstamo es del día. Se atiende de 08:00 a 18:30 y se devuelve el mismo día.
    public const HORA_APERTURA = '08:00';
    public const HORA_CIERRE   = '18:30';

    // Estados en los que el usuario tiene un libro "en su poder" (solo se permite uno a la vez)
    public const ACTIVOS = ['reservado', 'prestado', 'atrasado'];

    protected $table = 'prestamos';
    protected $primaryKey = 'id_prestamo';
    public $timestamps = false;

    protected $fillable = [
        'id_libro', 'id_usuario', 'id_registrado_por', 'origen', 'nombre_prestatario',
        'ci_prestatario', 'carrera_prestatario', 'telefono_prestatario', 'fecha_prestamo',
        'hora_reserva','fecha_devolucion_esperada', 'fecha_devolucion_real', 'estado', 'observaciones',
    ];

    public function libro(): BelongsTo
    {
        return $this->belongsTo(Libro::class, 'id_libro', 'id_libro');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_registrado_por', 'id_usuario');
    }

    // Nombre del prestatario: cuenta del estudiante o datos del préstamo presencial
    public function getPrestatarioNombreAttribute(): ?string
    {
        return $this->usuario?->nombre_completo ?? $this->nombre_prestatario;
    }

    public function getPrestatarioCiAttribute(): ?string
    {
        return $this->usuario?->ci ?? $this->ci_prestatario;
    }

    // ¿El usuario ya tiene un libro reservado o prestado? Se libera al devolverlo (o cancelarse la reserva)
    public static function usuarioTieneActivo(int $idUsuario): bool
    {
        return static::where('id_usuario', $idUsuario)->whereIn('estado', self::ACTIVOS)->exists();
    }

    public static function ahora(): Carbon
    {
        return Carbon::now('America/La_Paz');
    }

    public static function dentroDeHorario(): bool
    {
        $hora = static::ahora()->format('H:i');

        return $hora >= self::HORA_APERTURA && $hora <= self::HORA_CIERRE;
    }

    // 1) Cancela las reservas no recogidas (y libera el ejemplar)
    // 2) Marca como "atrasado" lo que no se devolvió el mismo día antes del cierre
    public static function marcarAtrasados(): void
    {
        $ahora = static::ahora();
        $hoy = $ahora->toDateString();
        $cerrado = $ahora->format('H:i') > self::HORA_CIERRE;
        $operador = $cerrado ? '<=' : '<';

        $vencidas = static::where('estado', 'reservado')->where('fecha_prestamo', $operador, $hoy)->get();

        foreach ($vencidas as $reserva) {
            DB::transaction(function () use ($reserva) {
                $fila = static::lockForUpdate()->find($reserva->id_prestamo);
                if (!$fila || $fila->estado !== 'reservado') {
                    return;
                }
                $fila->update([
                    'estado'        => 'cancelado',
                    'observaciones' => mb_substr(trim(($fila->observaciones ?? '') . ' [Reserva no recogida]'), 0, 255),
                ]);
                Libro::where('id_libro', $fila->id_libro)->increment('cantidad_disponible');
            });
        }

        static::where('estado', 'prestado')
            ->where('fecha_devolucion_esperada', $operador, $hoy)
            ->update(['estado' => 'atrasado']);
    }
}
