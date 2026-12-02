<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Alinea las migraciones con la base de datos que usa el sistema:
 *
 *  - products.id_usuario y customers.id_usuario (dueño del registro)
 *    existían en la BD real pero no en las migraciones.
 *  - products.descripcion e imagen pasan a admitir NULL: el modelo
 *    Producto guarda NULL cuando no se envían y la inserción fallaba.
 *  - invoices.fecha_registro no existe en la BD real y el modelo Venta
 *    no la llena; si existe, se vuelve opcional.
 *
 * Todo es condicional para poder correrla sobre cualquiera de las dos
 * versiones del esquema sin perder datos.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'id_usuario')) {
            Schema::table('products', function (Blueprint $table) {
                $table->foreignId('id_usuario')->nullable()->constrained('users', 'id_usuario')->nullOnDelete();
            });
        }

        Schema::table('products', function (Blueprint $table) {
            $table->string('descripcion')->nullable()->change();
            $table->string('imagen')->nullable()->change();
        });

        if (! Schema::hasColumn('customers', 'id_usuario')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->foreignId('id_usuario')->nullable()->constrained('users', 'id_usuario')->nullOnDelete();
            });
        }

        if (Schema::hasColumn('invoices', 'fecha_registro')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->date('fecha_registro')->nullable()->change();
            });
        }
    }

    /**
     * No se revierte: quitar id_usuario borraría a quién pertenece cada
     * registro y volver a NOT NULL fallaría con los datos existentes.
     */
    public function down(): void
    {
        //
    }
};
