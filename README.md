# Importar y exportar Excel en Laravel con Laravel Excel (Maatwebsite)

Proyecto de ejemplo en Laravel 13 que muestra cómo importar y exportar archivos Excel (XLSX) y CSV con el paquete [Laravel Excel](https://laravel-excel.com) (`maatwebsite/excel` 4.x). Trabaja sobre un módulo de **Productos** (nombre, SKU único, precio, stock y categoría): exporta con filtros, formato de columnas y autoajuste de ancho, importa con validación fila por fila, actualiza los productos cuyo SKU ya existe (upsert) y muestra un reporte con los errores de cada fila.

Usa SQLite y Bootstrap por CDN: no hace falta configurar MySQL ni ejecutar npm.

## Características

- Exportación a **XLSX** y **CSV** con cabeceras, cabecera en negrita con fondo, fila de cabecera fija, formato numérico y de fecha por columna, y autoajuste de ancho (`ShouldAutoSize`).
- CSV con BOM UTF-8, para que Excel muestre bien las tildes y la ñ.
- Exportación **con filtros** (categoría y búsqueda por nombre o SKU): se descarga exactamente lo que se ve en el listado.
- Exportación **por chunks** (`FromQuery` + `WithCustomChunkSize`) y **en cola** (`->queue()`) para datasets grandes; los archivos generados se listan en la página para descargarlos.
- Importación desde **XLSX, XLS o CSV** con `WithHeadingRow` y `WithValidation`: cada fila se valida por separado y las filas válidas se guardan aunque otras fallen (`SkipsOnFailure`).
- **Upsert por SKU** (`WithUpserts`): si el SKU ya existe, el producto se actualiza en vez de duplicarse.
- **Reporte de errores por fila**: número de fila, SKU y mensajes de error en español.
- Lectura por bloques (`WithChunkReading`) e inserción por lotes (`WithBatchInserts`) para archivos grandes.
- Normalización antes de validar: recorta espacios, pone el SKU en mayúsculas y acepta precios con coma decimal (`12,50` o `1.234,50`). Detecta automáticamente CSV separados por coma o por punto y coma.
- Descarga de una **plantilla Excel vacía** con las columnas que espera la importación.
- Seeder con **50 productos** de ejemplo y archivos de prueba en `public/ejemplos/`.
- 26 pruebas con PHPUnit de importación, exportación, cola y plantilla.

## Requisitos

- PHP 8.2+ (el proyecto usa Laravel 13 y Laravel Excel 4, que piden PHP 8.3 o superior)
- Composer
- Extensión SQLite de PHP (`pdo_sqlite`)
- Extensiones de PHP que necesita PhpSpreadsheet: `zip`, `gd`, `xml`, `mbstring`

## Instalación

1. Clona el repositorio:

   ```bash
   git clone https://github.com/Baulcode/laravel-excel-importar-exportar.git
   ```

2. Entra en la carpeta del proyecto:

   ```bash
   cd laravel-excel-importar-exportar
   ```

3. Instala las dependencias:

   ```bash
   composer install
   ```

4. Copia el archivo de entorno:

   ```bash
   cp .env.example .env
   ```

5. Genera la clave de la aplicación:

   ```bash
   php artisan key:generate
   ```

6. Crea la base de datos SQLite vacía (si no existe):

   ```bash
   touch database/database.sqlite
   ```

7. Crea las tablas y carga los 50 productos de ejemplo:

   ```bash
   php artisan migrate --seed
   ```

8. Arranca el servidor:

   ```bash
   php artisan serve
   ```

9. Abre http://127.0.0.1:8000 en el navegador.

No hay usuario ni contraseña: la aplicación no tiene login.

Para usar la **exportación en cola**, abre otra terminal en la carpeta del proyecto y deja corriendo el worker:

```bash
php artisan queue:work
```

Para ejecutar las pruebas:

```bash
php artisan test
```

## Uso

Toda la aplicación está en una sola pantalla (`/productos`):

- **Importar productos**: elige un archivo XLSX, XLS o CSV con las columnas `nombre, sku, precio, stock, categoria` y pulsa *Importar*. Al terminar verás cuántos productos se crearon, cuántos se actualizaron y una tabla con los errores de cada fila. Con *Descargar plantilla vacía* obtienes un XLSX con las columnas correctas.
- **Archivos de prueba** (`public/ejemplos/`):
  - `productos-ejemplo.xlsx` y `productos-ejemplo.csv`: 12 productos; 4 SKU ya existen en el seeder (se actualizan) y 8 son nuevos.
  - `productos-con-errores.csv`: 2 filas válidas y 7 con errores (nombre vacío, precio no numérico, stock negativo, SKU vacío o repetido…) para ver el reporte por fila.
- **Exportar**: *Descargar XLSX* y *Descargar CSV* descargan al momento los productos que coinciden con los filtros. *Generar en cola* envía la exportación a la cola; cuando el worker la termina, el archivo aparece en *Exportaciones generadas* (se guarda en `storage/app/private/exportaciones`).
- **Listado**: tabla paginada (15 por página) con búsqueda por nombre o SKU y filtro por categoría.

Archivos principales:

| Archivo | Qué hace |
|---|---|
| `app/Exports/ProductosExport.php` | Exportación con filtros, formatos, estilos, autoajuste y chunks |
| `app/Exports/PlantillaProductosExport.php` | Plantilla vacía para importar |
| `app/Imports/ProductosImport.php` | Importación con validación por fila, upsert, lotes y chunks |
| `app/Http/Controllers/ProductoController.php` | Listado, exportar, exportar en cola, plantilla e importar |
| `resources/views/productos/index.blade.php` | Interfaz con Bootstrap |
| `tests/Feature/` | Pruebas de importación y exportación |

## Artículos relacionados

| Artículos relacionados | |
|---|---|
| [Laravel Excel: aprende a importar y exportar archivos Excel fácilmente con Laravel](https://www.baulphp.com/blog/laravel-excel-importar-exportar/) | [¿Cómo instalar el paquete laravel-excel?](https://www.baulphp.com/blog/como-instalar-el-paquete-laravel-excel/) |
| [Importar archivo de Excel en Laravel](https://www.baulphp.com/blog/importar-archivo-de-excel-en-laravel/) | [Agregar encabezados en Laravel Excel](https://www.baulphp.com/blog/agregar-encabezados-en-laravel-excel/) |
| [Tamaño automático de celdas al exportar con Laravel-Excel](https://www.baulphp.com/blog/tamano-automatico-de-celdas-al-exportar-con-laravel-excel/) | [Solución: Error al instalar maatwebsite/excel laravel](https://www.baulphp.com/blog/solucion-error-al-instalar-maatwebsite-excel-laravel/) |
| [Generar Excel con PhpSpreadsheet y PHP & MySQL](https://www.baulphp.com/blog/generar-excel-con-phpspreadsheet-y-php-mysql/) | [Exportar archivos CSV PHP usando fputcsv()](https://www.baulphp.com/blog/exportar-archivos-csv-php-usando-fputcsv/) |

## Licencia

Este proyecto se distribuye bajo la licencia [MIT](https://opensource.org/licenses/MIT).
