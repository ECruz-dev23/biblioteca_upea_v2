<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1) Nuevos estados: "reservado" (reserva web aún no entregada) y "cancelado" (reserva vencida)
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE prestamos MODIFY estado ENUM('reservado','prestado','devuelto','atrasado','cancelado') NOT NULL DEFAULT 'prestado'");
        }

        // 2) ISBN en libros
        if (!Schema::hasColumn('libros', 'isbn')) {
            Schema::table('libros', function (Blueprint $table) {
                $table->string('isbn', 20)->nullable()->after('codigo');
            });
        }

        // 3) Índices sobre las claves de búsqueda principales (ISBN, título, autor)
        Schema::table('libros', function (Blueprint $table) {
            $table->unique('isbn', 'libros_isbn_unique');
            $table->index('titulo', 'libros_titulo_index');
            $table->index('autor', 'libros_autor_index');
            $table->index(['estado', 'id_categoria'], 'libros_estado_categoria_index');
            $table->index('fecha_registro', 'libros_fecha_registro_index');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE libros ADD FULLTEXT libros_titulo_autor_fulltext (titulo, autor)');
        }

        Schema::table('prestamos', function (Blueprint $table) {
            $table->index('estado', 'prestamos_estado_index');
            $table->index(['estado', 'fecha_devolucion_esperada'], 'prestamos_estado_fecha_index');
            $table->index('fecha_prestamo', 'prestamos_fecha_prestamo_index');
        });

        Schema::table('usuarios', function (Blueprint $table) {
            $table->index('rol', 'usuarios_rol_index');
            $table->index('nombre_completo', 'usuarios_nombre_index');
            $table->index('fecha_registro', 'usuarios_fecha_registro_index');
        });
    }

    public function down(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropIndex('usuarios_rol_index');
            $table->dropIndex('usuarios_nombre_index');
            $table->dropIndex('usuarios_fecha_registro_index');
        });

        Schema::table('prestamos', function (Blueprint $table) {
            $table->dropIndex('prestamos_estado_index');
            $table->dropIndex('prestamos_estado_fecha_index');
            $table->dropIndex('prestamos_fecha_prestamo_index');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE libros DROP INDEX libros_titulo_autor_fulltext');
        }

        Schema::table('libros', function (Blueprint $table) {
            $table->dropIndex('libros_fecha_registro_index');
            $table->dropIndex('libros_estado_categoria_index');
            $table->dropIndex('libros_autor_index');
            $table->dropIndex('libros_titulo_index');
            $table->dropUnique('libros_isbn_unique');
            $table->dropColumn('isbn');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("UPDATE prestamos SET estado = 'devuelto' WHERE estado IN ('reservado','cancelado')");
            DB::statement("ALTER TABLE prestamos MODIFY estado ENUM('prestado','devuelto','atrasado') NOT NULL DEFAULT 'prestado'");
        }
    }
};
