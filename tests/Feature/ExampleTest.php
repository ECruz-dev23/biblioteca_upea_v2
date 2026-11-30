<?php

namespace Tests\Feature;

use App\Models\Libro;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalogo_publico_carga_correctamente(): void
    {
        $response = $this->get('/');
        $response->assertStatus(200);
    }

    public function test_login_devuelve_mensaje_generico_ante_credenciales_invalidas(): void
    {
        Usuario::create([
            'nombre_completo' => 'Admin Prueba',
            'ci'              => '1234567',
            'correo'          => 'admin_test@upea.bo',
            'usuario'         => 'admin_test',
            'contrasena'      => Hash::make('ClaveSegura2026!'),
            'rol'             => 'administrador',
            'estado'          => 'activo',
        ]);

        // Usuario inexistente
        $resInexistente = $this->post('/auth/login', [
            'usuario'    => 'no_existe',
            'contrasena' => 'cualquiera',
        ]);
        $resInexistente->assertSessionHas('error', 'Credenciales inválidas.');

        // Usuario real con contraseña incorrecta (mismo mensaje, sin enumeración)
        $resClaveMala = $this->post('/auth/login', [
            'usuario'    => 'admin_test',
            'contrasena' => 'incorrecta',
        ]);
        $resClaveMala->assertSessionHas('error', 'Credenciales inválidas.');
    }

public function test_estudiante_no_puede_acceder_al_panel_admin(): void
    {
        $estudiante = Usuario::create([
            'nombre_completo' => 'Estudiante Prueba',
            'ci'              => '7654321',
            'correo'          => 'est_test@upea.bo',
            'usuario'         => 'est_test',
            'contrasena'      => Hash::make('ClaveSegura2026!'),
            'rol'             => 'estudiante',
            'estado'          => 'activo',
        ]);

        $response = $this->actingAs($estudiante)->get('/admin');
        $response->assertRedirect();
    }
    public function test_prestamo_descuenta_stock_y_rechaza_sin_disponibilidad(): void
    {
        $admin = Usuario::create([
            'nombre_completo' => 'Admin Prueba',
            'ci'              => '1112223',
            'correo'          => 'admin_stock@upea.bo',
            'usuario'         => 'admin_stock',
            'contrasena'      => Hash::make('ClaveSegura2026!'),
            'rol'             => 'administrador',
            'estado'          => 'activo',
        ]);

        $libro = Libro::create([
            'codigo'              => 'LIB-001',
            'titulo'              => 'Ingeniería de Software',
            'autor'               => 'Sommerville',
            'cantidad_total'      => 1,
            'cantidad_disponible' => 1,
            'estado'              => 'activo',
        ]);

        // Primer préstamo válido: descuenta stock a 0
        $this->actingAs($admin)->post('/admin/prestamos', [
            'id_libro'           => $libro->id_libro,
            'nombre_prestatario' => 'Juan Pérez',
            'ci_prestatario'     => '9988776',
        ])->assertRedirect();

        $this->assertEquals(0, $libro->fresh()->cantidad_disponible);

        // Segundo préstamo sin stock: debe rechazarse y mantener stock en 0
        $this->actingAs($admin)->post('/admin/prestamos', [
            'id_libro'           => $libro->id_libro,
            'nombre_prestatario' => 'María López',
            'ci_prestatario'     => '5544332',
        ])->assertSessionHas('error');

        $this->assertEquals(0, $libro->fresh()->cantidad_disponible);
    }
}