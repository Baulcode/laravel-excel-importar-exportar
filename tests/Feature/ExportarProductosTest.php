<?php

namespace Tests\Feature;

use App\Exports\ProductosExport;
use App\Models\Producto;
use Database\Seeders\ProductoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Excel as ExcelTipos;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class ExportarProductosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductoSeeder::class);
    }

    /** Escribe el contenido en un archivo temporal y lo abre con PhpSpreadsheet. */
    private function leerHoja(string $contenido, string $extension): Spreadsheet
    {
        $ruta = tempnam(sys_get_temp_dir(), 'exp').'.'.$extension;
        file_put_contents($ruta, $contenido);

        try {
            return IOFactory::load($ruta);
        } finally {
            @unlink($ruta);
        }
    }

    public function test_el_listado_muestra_productos_paginados(): void
    {
        $this->get('/productos')
            ->assertOk()
            ->assertSee('PRD-0001')
            ->assertDontSee('PRD-0016') // 15 por página
            ->assertSee('50 productos');
    }

    public function test_el_listado_filtra_por_categoria_y_busqueda(): void
    {
        $this->get('/productos?categoria=Hogar&buscar=cafetera')
            ->assertOk()
            ->assertSee('Cafetera de goteo')
            ->assertDontSee('Tostadora')
            ->assertSee('1 producto');
    }

    public function test_exporta_xlsx_con_cabeceras_formatos_y_todas_las_filas(): void
    {
        $libro = $this->leerHoja((new ProductosExport)->raw(ExcelTipos::XLSX), 'xlsx');
        $hoja = $libro->getActiveSheet();

        $this->assertSame('Productos', $hoja->getTitle());
        $this->assertSame(
            ['ID', 'SKU', 'Nombre', 'Categoría', 'Precio', 'Stock', 'Actualizado'],
            $hoja->rangeToArray('A1:G1')[0],
        );
        $this->assertSame(51, $hoja->getHighestDataRow()); // cabecera + 50
        $this->assertSame('PRD-0001', $hoja->getCell('B2')->getValue());
        $this->assertSame('#,##0.00', $hoja->getStyle('E2')->getNumberFormat()->getFormatCode());
        $this->assertSame('dd/mm/yyyy hh:mm', $hoja->getStyle('G2')->getNumberFormat()->getFormatCode());
        $this->assertTrue($hoja->getStyle('A1')->getFont()->getBold());
        $this->assertSame('A2', $hoja->getFreezePane());
        // ShouldAutoSize calcula el ancho al guardar: la columna "Nombre"
        // queda más ancha que la columna "ID".
        $this->assertGreaterThan(
            $hoja->getColumnDimension('A')->getWidth(),
            $hoja->getColumnDimension('C')->getWidth(),
        );
    }

    public function test_exporta_solo_los_productos_filtrados(): void
    {
        $export = new ProductosExport('Oficina', 'silla');
        $hoja = $this->leerHoja($export->raw(ExcelTipos::XLSX), 'xlsx')->getActiveSheet();

        $this->assertSame(2, $hoja->getHighestDataRow());
        $this->assertSame('Silla ergonómica', $hoja->getCell('C2')->getValue());
    }

    public function test_exporta_csv_con_bom_utf8(): void
    {
        $csv = (new ProductosExport('Electrónica'))->raw(ExcelTipos::CSV);

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lineas = array_filter(explode("\n", trim($csv)));
        $this->assertCount(11, $lineas); // cabecera + 10 de Electrónica
        $this->assertStringContainsString('"Categoría"', $lineas[0]);
    }

    public function test_la_ruta_de_exportacion_descarga_el_archivo_con_filtros(): void
    {
        Excel::fake();

        $this->get('/productos/exportar?formato=csv&categoria=Hogar')->assertOk();

        Excel::matchByRegex();
        Excel::assertDownloaded('/productos-\d{8}-\d{6}\.csv/', function (ProductosExport $export) {
            return $export->categoria === 'Hogar' && $export->query()->count() === 10;
        });
    }

    public function test_la_descarga_real_devuelve_un_xlsx(): void
    {
        $this->get('/productos/exportar?formato=xlsx')
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertDownload();
    }

    public function test_rechaza_un_formato_no_permitido(): void
    {
        $this->get('/productos/exportar?formato=pdf')->assertSessionHasErrors('formato');
    }

    public function test_exportacion_en_cola_se_encola_con_sus_filtros(): void
    {
        Excel::fake();

        $this->post('/productos/exportar-cola', ['formato' => 'xlsx', 'categoria' => 'Papelería'])
            ->assertRedirect()
            ->assertSessionHas('ok');

        Excel::matchByRegex();
        Excel::assertQueued('/exportaciones\/productos-.*\.xlsx/', 'local', function (ProductosExport $export) {
            return $export->categoria === 'Papelería';
        });
    }

    public function test_exportacion_en_cola_genera_el_archivo_al_procesar_la_cola(): void
    {
        // Con la cola "sync" los trabajos se ejecutan al momento, como haría queue:work.
        config(['queue.default' => 'sync']);
        Storage::fake('local');

        $this->post('/productos/exportar-cola', ['formato' => 'csv'])->assertRedirect();

        $archivos = Storage::disk('local')->files('exportaciones');
        $this->assertCount(1, $archivos);
        $this->assertCount(51, array_filter(explode("\n", trim(Storage::disk('local')->get($archivos[0])))));

        $this->get('/exportaciones/'.basename($archivos[0]))->assertOk()->assertDownload(basename($archivos[0]));
        $this->get('/productos')->assertSee(basename($archivos[0]));
    }

    public function test_exportacion_inexistente_devuelve_404(): void
    {
        Storage::fake('local');

        $this->get('/exportaciones/no-existe.xlsx')->assertNotFound();
    }

    public function test_descarga_la_plantilla_vacia_con_las_columnas_de_importacion(): void
    {
        $respuesta = $this->get('/productos/plantilla')->assertOk()->assertDownload('plantilla-productos.xlsx');

        $hoja = IOFactory::load($respuesta->getFile()->getPathname())->getActiveSheet();
        $this->assertSame(['nombre', 'sku', 'precio', 'stock', 'categoria'], $hoja->rangeToArray('A1:E1')[0]);
        $this->assertSame(1, $hoja->getHighestDataRow());
        $this->assertSame(Producto::count(), 50); // la plantilla no toca los datos
    }
}
