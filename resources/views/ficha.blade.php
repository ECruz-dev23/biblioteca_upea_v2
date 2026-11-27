@php
    $u = $p->usuario;
    $numero = str_pad($p->id_prestamo, 6, '0', STR_PAD_LEFT);
    $nombre = $p->prestatario_nombre;
    $carrera = $u->carrera ?? $p->carrera_prestatario;
    $paralelo = $u->curso ?? '';
    $matricula = $u->registro_universitario ?? '';
    $ci = $p->prestatario_ci;
    $fono = $u->telefono ?? $p->telefono_prestatario;
    $fecha = \Carbon\Carbon::parse($p->fecha_prestamo)->format('d/m/Y');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ficha de Préstamo N.º {{ $numero }}</title>
    <style>
        :root { --naranja:#ea580c; --naranja-osc:#c2410c; --verde:#15803d; --verde-osc:#14532d; --verde-claro:#e8f5ec; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', Arial, sans-serif; background: #f4f8f5; color: #1f2d24; padding: 16px; }
        body.embed { background: #fff; padding: 8px; }
        .ficha { max-width: 640px; margin: 0 auto; background: #fff; border: 3px solid var(--verde-osc); border-radius: 12px; overflow: hidden; }
        .cab { background: var(--verde-osc); color: #fff; text-align: center; padding: 14px 16px 12px; border-bottom: 5px solid var(--naranja); }
        .cab p { font-size: 13px; line-height: 1.5; }
        .cab h1 { font-size: 17px; letter-spacing: .6px; margin-top: 8px; color: #fff; }
        .cuerpo { padding: 14px 18px 18px; }
        .num { text-align: right; font-size: 14px; margin-bottom: 6px; }
        .num strong { color: var(--naranja-osc); font-size: 18px; letter-spacing: 1px; }
        .fila { display: flex; gap: 16px; }
        .campo { flex: 1; min-width: 0; padding: 7px 0 4px; border-bottom: 1.5px dotted #8fb59d; font-size: 14px; }
        .campo b { color: var(--verde-osc); font-size: 12px; text-transform: uppercase; letter-spacing: .3px; margin-right: 4px; }
        .campo span { word-break: break-word; }
        .acciones { max-width: 640px; margin: 14px auto 0; display: flex; gap: 10px; flex-wrap: wrap; }
        .btn { flex: 1; min-width: 140px; padding: 11px 16px; border-radius: 8px; border: 1.5px solid transparent; font-size: 14px; font-weight: 600; cursor: pointer; text-align: center; text-decoration: none; font-family: inherit; }
        .btn-p { background: var(--naranja); color: #fff; }
        .btn-s { background: #fff; color: var(--verde-osc); border-color: var(--verde); }
        .libro-datos { display: flex; gap: 14px; align-items: flex-start; margin-top: 4px; }
        .libro-textos { flex: 1; min-width: 0; }
        .portada-ficha { flex: 0 0 74px; }
        .portada-ficha img, .portada-ficha .portada-vacia { width: 74px; height: 100px; object-fit: cover; border-radius: 3px 8px 8px 3px; border: 1px solid #cfdcd3; display: block; }
        .portada-ficha .portada-vacia { background: linear-gradient(90deg, var(--naranja) 0 12px, var(--verde) 12px); }
        @media (max-width: 480px) { .fila { flex-direction: column; gap: 0; } .cab h1 { font-size: 15px; } }
        @page { size: letter; margin: 15mm; }
        @media print {
            body { background: #fff; padding: 0; }
            .no-imprimir { display: none !important; }
            .ficha { border-width: 2px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body class="{{ $embed ? 'embed' : '' }}">
    <div class="ficha">
        <div class="cab">
            <p><b>Institución:</b> Universidad Pública de El Alto</p>
            <p><b>Carrera:</b> Ciencias del Desarrollo</p>
            <p><b>Biblioteca:</b> &quot;QHANA WILLJTA&quot;</p>
            <h1>FICHA DE PRÉSTAMO DE LIBRO</h1>
        </div>
        <div class="cuerpo">
            <div class="num">N.º <strong>{{ $numero }}</strong></div>
            
            <div class="libro-datos">
                <div class="portada-ficha">
                     @if ($p->libro->portada_url)
                        <img src="{{ $p->libro->portada_url }}" alt="Portada">
                    @else
                        <div class="portada-vacia"></div>
                    @endif
                </div>
                <div class="libro-textos">
                    <div class="campo"><b>Autor:</b> <span>{{ $p->libro->autor }}</span></div>
                    <div class="campo"><b>Título:</b> <span>{{ $p->libro->titulo }}</span></div>
                </div>
            </div>

            <div class="campo"><b>Sala:</b> <span>Biblioteca</span></div>
            <div class="campo"><b>Nombre y Apellidos:</b> <span>{{ $nombre }}</span></div>
            <div class="fila">
                <div class="campo"><b>Carrera:</b> <span>{{ $carrera ?: '—' }}</span></div>
                <div class="campo"><b>Paralelo:</b> <span>{{ $paralelo ?: '—' }}</span></div>
            </div>
            <div class="fila">
                <div class="campo"><b>Matrícula:</b> <span>{{ $matricula ?: '—' }}</span></div>
                <div class="campo"><b>C.I.:</b> <span>{{ $ci ?: '—' }}</span></div>
            </div>
            <div class="fila">
                <div class="campo"><b>Fono/Cel.:</b> <span>{{ $fono ?: '—' }}</span></div>
                <div class="campo"><b>Fecha:</b> <span>{{ $fecha }}</span></div>
            </div>
        </div>
    </div>

    @unless ($embed)
        <div class="acciones no-imprimir">
            <button type="button" class="btn btn-p" onclick="window.print()">Imprimir ficha</button>
            <a href="javascript:history.length > 1 ? history.back() : window.close()" class="btn btn-s">Volver</a>
        </div>
    @endunless

    @if ($imprimir)
        <script>window.addEventListener('load', function () { window.print(); });</script>
    @endif
</body>
</html>
