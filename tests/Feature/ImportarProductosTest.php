<?php

namespace Tests\Feature;

use App\Imports\ProductosImport;
use App\Models\Producto;
use Database\Seeders\ProductoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ImportarProductosTest extends TestCase
{
    use RefreshDatabase;

    private function archivoEjemplo(string $nombre): UploadedFile
    {
        return new UploadedFile(public_path("ejemplos/{$nombre}"), $nombre, null, null, true);
    }

    private function csv(string $contenido, string $nombre = 'productos.csv'): UploadedFile
    {
        $ruta = tempnam(sys_get_temp_dir(), 'imp');
        file_put_contents($ruta, $contenido);

        return new UploadedFile($ruta, $nombre, 'text/csv', null, true);
    }

    public function test_importa_el_xlsx_de_ejemplo_creando_y_actualizando_por_sku(): void
    {
        $this->seed(ProductoSeeder::class);

        $this->post('/productos/importar', ['archivo' => $this->archivoEjemplo('productos-ejemplo.xlsx')])
            ->assertRedirect('/productos')
            ->assertSessionHas('resumen', ['creados' => 8, 'actualizados' => 4, 'filas_con_error' => 0]);

        $this->assertSame(58, Producto::count());

        // PRD-0001 existía: se actualiza, no se duplica.
        $this->assertDatabaseHas('productos', ['sku' => 'PRD-0001', 'nombre' => 'Ratón inalámbrico ergonómico', 'stock' => 150]);
        $this->assertSame(24.90, (float) Producto::firstWhere('sku', 'PRD-0001')->precio);
        $this->assertDatabaseHas('productos', ['sku' => 'PRD-0101', 'nombre' => 'Router Wi-Fi 6', 'categoria' => 'Electrónica']);
    }

    public function test_importar_dos_veces_el_mismo_archivo_no_duplica(): void
    {
        $this->post('/productos/importar', ['archivo' => $this->archivoEjemplo('productos-ejemplo.csv')]);
        $this->post('/productos/importar', ['archivo' => $this->archivoEjemplo('productos-ejemplo.csv')])
            ->assertSessionHas('resumen', ['creados' => 0, 'actualizados' => 12, 'filas_con_error' => 0]);

        $this->assertSame(12, Producto::count());
    }

    public function test_reporta_los_errores_fila_por_fila_e_importa_las_filas_validas(): void
    {
        $respuesta = $this->post('/productos/importar', ['archivo' => $this->archivoEjemplo('productos-con-errores.csv')]);

        $respuesta->assertSessionHas('resumen', ['creados' => 2, 'actualizados' => 0, 'filas_con_error' => 7]);

        $errores = collect(session('errores_importacion'))->keyBy('fila');
        $this->assertSame([3, 4, 5, 6, 7, 9, 10], $errores->keys()->all());
        $this->assertContains('nombre: El nombre es obligatorio.', $errores[3]['errores']);
        $this->assertContains('precio: El precio debe ser un número.', $errores[4]['errores']);
        $this->assertContains('stock: El stock no puede ser negativo.', $errores[5]['errores']);
        $this->assertContains('sku: El SKU es obligatorio.', $errores[6]['errores']);
        $this->assertCount(2, $errores[7]['errores']); // stock decimal + sin categoría
        $this->assertContains('sku: El SKU está repetido en el archivo.', $errores[9]['errores']);
        $this->assertSame('PRD-0207', $errores[10]['sku']);

        // Las filas válidas sí se guardaron; "12,50" se interpretó como 12.50.
        $this->assertDatabaseHas('productos', ['sku' => 'PRD-0201']);
        $this->assertSame(12.5, (float) Producto::firstWhere('sku', 'PRD-0206')->precio);
        $this->assertDatabaseMissing('productos', ['sku' => 'PRD-0203']);

        // Y la vista muestra el reporte.
        $this->followRedirects($respuesta)
            ->assertSee('Errores de importación por fila')
            ->assertSee('El precio debe ser un número.');
    }

    public function test_detecta_csv_con_punto_y_coma_y_normaliza_datos(): void
    {
        $archivo = $this->csv("Nombre;SKU;Precio;Stock;Categoría\n  Papel kraft ;prd-0900;1.234,50;7;Papelería\n");

        $this->post('/productos/importar', ['archivo' => $archivo])
            ->assertSessionHas('resumen', ['creados' => 1, 'actualizados' => 0, 'filas_con_error' => 0]);

        $producto = Producto::firstWhere('sku', 'PRD-0900');
        $this->assertSame('Papel kraft', $producto->nombre);
        $this->assertSame(1234.5, (float) $producto->precio);
    }

    public function test_omite_filas_vacias(): void
    {
        $archivo = $this->csv("nombre,sku,precio,stock,categoria\nA,SKU-A,1,1,X\n,,,,\nB,SKU-B,2,2,X\n");

        $this->post('/productos/importar', ['archivo' => $archivo])
            ->assertSessionHas('resumen', ['creados' => 2, 'actualizados' => 0, 'filas_con_error' => 0]);
    }

    public function test_procesa_archivos_grandes_por_chunks(): void
    {
        $lineas = ['nombre,sku,precio,stock,categoria'];
        for ($i = 1; $i <= 2500; $i++) {
            $lineas[] = "Producto {$i},MAS-{$i},".($i / 10).",{$i},Masivo";
        }
        $lineas[] = 'Producto malo,MAS-MALO,abc,1,Masivo'; // fila 2502

        $import = new ProductosImport;
        $import->import($this->csv(implode("\n", $lineas)));

        // 1000 filas por chunk => 3 chunks; las fallas se acumulan entre chunks.
        $this->assertSame(2500, Producto::where('categoria', 'Masivo')->count());
        $this->assertSame(2500, $import->filasProcesadas);
        $this->assertCount(1, $import->failures());
        $this->assertSame(2502, $import->failures()->first()->row());
    }

    public function test_valida_el_archivo_subido(): void
    {
        $this->post('/productos/importar', [])->assertSessionHasErrors('archivo');

        $pdf = UploadedFile::fake()->create('lista.pdf', 10, 'application/pdf');
        $this->post('/productos/importar', ['archivo' => $pdf])->assertSessionHasErrors('archivo');
    }

    public function test_un_archivo_corrupto_muestra_un_error_amigable(): void
    {
        $archivo = $this->csv('esto no es un excel', 'roto.xlsx');

        // Pasa la regla "mimes" (se detecta como texto), pero el lector falla
        // y el controlador lo convierte en un mensaje de error.
        $this->post('/productos/importar', ['archivo' => $archivo])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(0, Producto::count());
    }
}
