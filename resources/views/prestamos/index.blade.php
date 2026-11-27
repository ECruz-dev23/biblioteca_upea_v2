@extends('layouts.app')

@section('titulo', 'Préstamos - Biblioteca Ciencias del Desarrollo - UPEA')

@section('navbar')
    @include('partials.navbar_' . $panel)
@endsection

@section('contenido')
    <div class="contenedor">
        <div class="top-acciones">
            <h1>Gestión de Préstamos</h1>
            <a href="{{ route($panel . '.prestamos.create') }}" class="btn btn-primario">+ Registrar Préstamo</a>
        </div>

        @if (session('msg'))
            <div class="alerta alerta-exito">{{ session('msg') }}</div>
        @endif

        <div class="tarjeta">
            <div class="buscador" style="margin-bottom:12px;">
                @foreach (['todos' => 'Todos', 'reservado' => 'Reservados', 'prestado' => 'Prestados', 'atrasado' => 'Atrasados', 'devuelto' => 'Devueltos', 'cancelado' => 'Cancelados'] as $valor => $texto)
                    <a href="{{ route($panel . '.prestamos.index', ['estado' => $valor]) }}" class="btn {{ $filtro == $valor ? 'btn-primario' : 'btn-secundario' }} btn-pequeno">{{ $texto }}</a>
                @endforeach
            </div>

            <form method="GET" action="{{ route($panel . '.prestamos.index') }}" class="buscador">
                <input type="hidden" name="estado" value="{{ $filtro }}">
                <input type="text" name="q" placeholder="Buscar por libro, código, prestatario o CI..." value="{{ $busqueda }}">
                @include('partials.selector_orden', ['opciones' => $ordenes, 'orden' => $orden])
                <button type="submit" class="btn btn-primario">Buscar</button>
                @if ($busqueda !== '' || $orden !== 'recientes')
                    <a href="{{ route($panel . '.prestamos.index', ['estado' => $filtro]) }}" class="btn btn-secundario">Limpiar</a>
                @endif
            </form>

            <table>
                <thead>
                    <tr>
                        <th>Libro</th>
                        <th>{{ $panel === 'admin' ? 'Estudiante' : 'Prestatario' }}</th>
                        <th>CI</th>
                        @if ($panel === 'admin')
                            <th>Origen</th>
                        @endif
                        <th>F. Préstamo</th>
                        <th>Hora reserva</th>
                        <th>F. Esperada</th>
                        <th>F. Devolución</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($prestamos as $p)
                        <tr>
                            <td>{{ $p->libro->titulo }} <br><small style="color:#6c757d;">{{ $p->libro->codigo }}</small></td>
                            <td>{{ $p->prestatario_nombre }}</td>
                            <td>{{ $p->prestatario_ci ?? '—' }}</td>
                            @if ($panel === 'admin')
                                <td>{{ $p->origen === 'estudiante' ? 'Web' : 'Presencial' }}</td>
                            @endif
                            <td>
                                @if ($p->estado === 'reservado')
                                    —<br><small style="color:#6c757d;">Reservó el {{ $p->fecha_prestamo }}</small>
                                @else
                                    {{ $p->fecha_prestamo }}
                                @endif
                            </td>
                            <td>{{ $p->hora_reserva ? \Carbon\Carbon::parse($p->hora_reserva)->format('H:i') : '—' }}</td>
                            <td>{{ $p->fecha_devolucion_esperada }} <small style="color:#6c757d;">{{ \App\Models\Prestamo::HORA_CIERRE }}</small></td>
                            <td>{{ $p->fecha_devolucion_real ?? '—' }}</td>
                            <td><span class="badge badge-{{ $p->estado }}">{{ ucfirst($p->estado) }}</span></td>
                            <td class="acciones">
                                <a href="{{ route('ficha', $p->id_prestamo) }}" target="_blank" class="btn btn-secundario btn-pequeno">Ficha</a>
                                <a href="{{ route('ficha.pdf', $p->id_prestamo) }}" target="_blank" class="btn btn-peligro btn-pequeno">PDF</a>
                                @if ($p->estado === 'reservado')
                                    <form method="POST" action="{{ route($panel . '.prestamos.prestar', $p) }}" onsubmit="return confirm('¿Confirmar que el libro se entrega ahora al estudiante?\n\nLa reserva pasará de RESERVADO a PRESTADO y deberá devolverse hoy hasta las {{ \App\Models\Prestamo::HORA_CIERRE }}.');">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="btn btn-primario btn-pequeno">Prestar</button>
                                    </form>
                                    <form method="POST" action="{{ route($panel . '.prestamos.cancelar', $p) }}" onsubmit="return confirm('¿Cancelar esta reserva? El ejemplar volverá a estar disponible.');">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="btn btn-peligro btn-pequeno">Cancelar</button>
                                    </form>
                                @elseif (in_array($p->estado, ['prestado', 'atrasado']))
                                    <form method="POST" action="{{ route($panel . '.prestamos.devolver', $p) }}" onsubmit="return confirm('¿Confirmar la devolución de este libro?');">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="btn btn-exito btn-pequeno">Devolver</button>
                                    </form>
                                @else
                                    <span style="color:#6c757d; font-size:12px;">Finalizado</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $panel === 'admin' ? 10 : 9 }}">No hay préstamos registrados.</td></tr>
                    @endforelse
                </tbody>
            </table>

            {{ $prestamos->links() }}
        </div>
    </div>
@endsection
