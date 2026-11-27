<?php

namespace App\Http\Controllers\Ayudante;

use App\Http\Controllers\Admin\LibroController as LibroAdmin;

// Los ayudantes (pasantes / becari@s) también registran y editan libros.
// Reutiliza la lógica del administrador; las rutas de ayudantes no incluyen eliminar/desactivar.
class LibroController extends LibroAdmin
{
}
