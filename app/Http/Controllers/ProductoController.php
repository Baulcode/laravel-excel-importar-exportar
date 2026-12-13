<?php

namespace App\Http\Controllers;

use App\Exports\PlantillaProductosExport;
use App\Exports\ProductosExport;
use App\Imports\ProductosImport;
use App\Models\Producto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Maatwebsite\Excel\Excel;
use Maatwebsite\Excel\Validators\Failure;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ProductoController extends Controller
{
    /** Carpeta (en el disco "local") donde se guardan las exportaciones en cola. */
    private const CARPETA_EXPORTACIONES = 'exportaciones';

    /** Máximo de errores que se muestran en pantalla tras una importación. */
    private const MAX_ERRORES_VISIBLES = 200;

    public function index(Request $request): View
    {
        $categoria = $request->string('categoria')->toString() ?: null;
        $buscar = $request->string('buscar')->trim()->toString() ?: null;

        $productos = Producto::query()
            ->filtrar($categoria, $buscar)
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('productos.index', [
            'productos' => $productos,
            'categorias' => Producto::categorias(),
            'categoria' => $categoria,
            'buscar' => $buscar,
            'exportaciones' => $this->exportacionesGeneradas(),
        ]);
    }

    /** Descarga inmediata en XLSX o CSV, respetando los filtros activos. */
    public function exportar(Request $request): BinaryFileResponse
    {
        $datos = $this->validarExportacion($request);
        $formato = $datos['formato'] ?? 'xlsx';

        $export = new ProductosExport($datos['categoria'] ?? null, $datos['buscar'] ?? null);

        return $export->download(
            'productos-'.now()->format('Ymd-His').'.'.$formato,
            $this->tipoEscritor($formato),
        );
    }

    /**
     * Exportación en segundo plano para datasets grandes: se encola un trabajo
     * que va añadiendo bloques de filas al archivo y lo guarda en
     * storage/app/private/exportaciones. Requiere "php artisan queue:work".
     */
    public function exportarEnCola(Request $request): RedirectResponse
    {
        $datos = $this->validarExportacion($request);
        $formato = $datos['formato'] ?? 'xlsx';
        $archivo = 'productos-'.now()->format('Ymd-His').'-'.str()->random(4).'.'.$formato;

        (new ProductosExport($datos['categoria'] ?? null, $datos['buscar'] ?? null))
            ->queue(self::CARPETA_EXPORTACIONES.'/'.$archivo, 'local', $this->tipoEscritor($formato));

        return back()->with('ok', "Exportación «{$archivo}» enviada a la cola. Ejecuta «php artisan queue:work» y aparecerá en la lista de exportaciones generadas.");
    }

    public function descargarExportacion(string $archivo): StreamedResponse
    {
        $ruta = self::CARPETA_EXPORTACIONES.'/'.basename($archivo);

        abort_unless(Storage::disk('local')->exists($ruta), 404);

        return Storage::disk('local')->download($ruta);
    }

    public function plantilla(): BinaryFileResponse
    {
        return (new PlantillaProductosExport)->download('plantilla-productos.xlsx', Excel::XLSX);
    }

    public function importar(Request $request): RedirectResponse
    {
        $request->validate(
            ['archivo' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240']],
            [
                'archivo.required' => 'Selecciona un archivo para importar.',
                'archivo.mimes' => 'El archivo debe ser XLSX, XLS o CSV.',
                'archivo.max' => 'El archivo no puede superar 10 MB.',
            ],
        );

        $import = new ProductosImport;
        $totalAntes = Producto::count();

        try {
            $import->import($request->file('archivo'));
        } catch (Throwable $e) {
            Log::error('Error al importar productos', ['error' => $e->getMessage()]);

            return back()->with('error', 'No se pudo leer el archivo: '.$e->getMessage());
        }

        $creados = Producto::count() - $totalAntes;
        $actualizados = max(0, $import->filasProcesadas - $creados);
        $fallos = $import->failures();

        // Un renglón por fila con error, con todos sus mensajes juntos.
        $errores = $fallos
            ->groupBy(fn (Failure $f) => $f->row())
            ->sortKeys()
            ->map(fn ($porFila, $fila) => [
                'fila' => $fila,
                'sku' => $porFila->first()->values()['sku'] ?? '',
                'errores' => $porFila->map(fn (Failure $f) => $f->attribute().': '.implode(' ', $f->errors()))->all(),
            ])
            ->values();

        return redirect()->route('productos.index')->with([
            'resumen' => [
                'creados' => $creados,
                'actualizados' => $actualizados,
                'filas_con_error' => $errores->count(),
            ],
            'errores_importacion' => $errores->take(self::MAX_ERRORES_VISIBLES)->all(),
        ]);
    }

    private function validarExportacion(Request $request): array
    {
        return $request->validate([
            'formato' => ['nullable', 'in:xlsx,csv'],
            'categoria' => ['nullable', 'string', 'max:100'],
            'buscar' => ['nullable', 'string', 'max:100'],
        ]);
    }

    private function tipoEscritor(string $formato): string
    {
        return $formato === 'csv' ? Excel::CSV : Excel::XLSX;
    }

    /** Archivos ya generados por las exportaciones en cola (más recientes primero). */
    private function exportacionesGeneradas(): array
    {
        $disco = Storage::disk('local');

        return collect($disco->files(self::CARPETA_EXPORTACIONES))
            ->map(fn (string $ruta) => [
                'nombre' => basename($ruta),
                'tamano' => $disco->size($ruta),
                'fecha' => $disco->lastModified($ruta),
            ])
            ->sortByDesc('fecha')
            ->take(10)
            ->values()
            ->all();
    }
}
