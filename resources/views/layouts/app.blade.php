<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" type="image/png" href="{{ asset('images/logo.png') }}">
    <title>@yield('titulo', 'Biblioteca Ciencias del Desarrollo - UPEA')</title>
    <link rel="stylesheet" href="{{ asset('css/estilo.css') }}">
    <script src="{{ asset('js/responsive.js') }}" defer></script>
    @stack('estilos')
</head>
<body>
    @yield('navbar')

    @yield('contenido')

    <footer>Sistema Bibliotecario - Carrera de Ciencias del Desarrollo - UPEA &copy; {{ date('Y') }}</footer>

        {{-- Modal institucional de confirmación (reemplaza confirm() y alert() nativos) --}}
    <div class="confirmar-overlay" id="confirmar-overlay" aria-hidden="true">
        <div class="confirmar-caja" role="dialog" aria-modal="true" aria-labelledby="confirmar-titulo">
            <div class="confirmar-icono" id="confirmar-icono">?</div>
            <h3 id="confirmar-titulo">Confirmar acción</h3>
            <p id="confirmar-mensaje"></p>
            <div class="confirmar-botones">
                <button type="button" class="btn btn-secundario" id="confirmar-cancelar">Cancelar</button>
                <button type="button" class="btn btn-primario" id="confirmar-aceptar">Sí, continuar</button>
            </div>
        </div>
    </div>

    @verbatim
    <script>
    (function () {
        var overlay = document.getElementById('confirmar-overlay');
        if (!overlay) { return; }
        var elIcono = document.getElementById('confirmar-icono');
        var elTitulo = document.getElementById('confirmar-titulo');
        var elMensaje = document.getElementById('confirmar-mensaje');
        var btnOk = document.getElementById('confirmar-aceptar');
        var btnNo = document.getElementById('confirmar-cancelar');
        var accionOk = null;

        function abrir(op) {
            elTitulo.textContent = op.titulo || 'Confirmar acción';
            elMensaje.textContent = op.mensaje;
            elIcono.textContent = op.informativo ? 'i' : '?';
            btnNo.style.display = op.informativo ? 'none' : '';
            btnOk.textContent = op.informativo ? 'Aceptar' : 'Sí, continuar';
            accionOk = op.onAceptar || null;
            overlay.classList.add('activo');
            overlay.setAttribute('aria-hidden', 'false');
            btnOk.focus();
        }
        function cerrar() {
            overlay.classList.remove('activo');
            overlay.setAttribute('aria-hidden', 'true');
            accionOk = null;
        }
        btnOk.addEventListener('click', function () { var f = accionOk; cerrar(); if (f) { f(); } });
        btnNo.addEventListener('click', cerrar);
        overlay.addEventListener('click', function (e) { if (e.target === overlay) { cerrar(); } });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && overlay.classList.contains('activo')) { cerrar(); }
        });

        // alert() nativo -> modal informativo (un solo botón "Aceptar")
        window.alert = function (msg) { abrir({ titulo: 'Aviso', mensaje: String(msg), informativo: true }); };

        // Extrae el texto de confirm('...') de un atributo onsubmit / onclick
        function extraer(js) {
            var m = /confirm\(\s*'((?:[^'\\]|\\.)*)'\s*\)/.exec(js) || /confirm\(\s*"((?:[^"\\]|\\.)*)"\s*\)/.exec(js);
            if (!m) { return null; }
            return m[1].replace(/\\n/g, '\n').replace(/\\(['"\\])/g, '$1');
        }

        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('[onsubmit],[onclick]').forEach(function (el) {
                ['onsubmit', 'onclick'].forEach(function (attr) {
                    var js = el.getAttribute(attr);
                    if (!js) { return; }
                    var texto = extraer(js);
                    if (texto !== null) {
                        el.setAttribute('data-confirm', texto);
                        el.removeAttribute(attr);
                    } else if (attr === 'onsubmit' && el.tagName === 'FORM') {
                        el.setAttribute('data-no-confirm', ''); // formularios AJAX del catálogo conservan su flujo
                    }
                });
            });
        });

        // Enlaces / botones (que no envían un formulario) con data-confirm
        document.addEventListener('click', function (e) {
            var el = e.target.closest('[data-confirm]');
            if (!el || el.tagName === 'FORM') { return; }
            if (el.form && (el.type === 'submit' || el.type === 'image')) { return; } // lo resuelve el evento submit
            e.preventDefault();
            e.stopPropagation();
            abrir({
                mensaje: el.getAttribute('data-confirm'),
                onAceptar: function () { if (el.href) { window.location.href = el.href; } }
            });
        }, true);

        // Todos los formularios, salvo GET (búsquedas), login/logout y data-no-confirm
        document.addEventListener('submit', function (e) {
            var f = e.target;
            if (!(f instanceof HTMLFormElement) || f.hasAttribute('data-no-confirm')) { return; }
            if (f.dataset.confirmado === '1') { delete f.dataset.confirmado; return; }
            if ((f.getAttribute('method') || 'GET').toUpperCase() === 'GET') { return; }

            var ruta = '';
            try { ruta = new URL(f.action, window.location.href).pathname; } catch (x) { ruta = ''; }
            if (/\/(login|logout)\/?$/.test(ruta)) { return; }

            e.preventDefault();
            var boton = e.submitter || null;
            var texto = f.getAttribute('data-confirm') || (boton && boton.getAttribute('data-confirm'));
            if (!texto) {
                var nombre = boton ? (boton.textContent || boton.value || '').trim() : '';
                texto = '¿Estás seguro de realizar esta acción?' + (nombre ? '\n\nAcción: ' + nombre : '');
            }
            abrir({
                mensaje: texto,
                onAceptar: function () {
                    f.dataset.confirmado = '1';
                    if (f.requestSubmit) { f.requestSubmit(boton || undefined); } else { f.submit(); }
                }
            });
        }, true);
    })();
    </script>
    @endverbatim

    @stack('scripts')
</body>
</html>