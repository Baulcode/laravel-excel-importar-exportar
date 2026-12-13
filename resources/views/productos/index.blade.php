@extends('layouts.app')

@section('contenido')

    {{-- Mensajes generales --}}
    @if (session('ok'))
        <div class="alert alert-success">{{ session('ok') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger mb-3">
            @foreach ($errors->all() as $mensaje)
                <div>{{ $mensaje }}</div>
            @endforeach
        </div>
    @endif

    {{-- Resultado de la última importación --}}
    @if ($resumen = session('resumen'))
        <div class="alert {{ $resumen['filas_con_error'] ? 'alert-warning' : 'alert-success' }}">
            <strong>Importación terminada.</strong>
            {{ $resumen['creados'] }} productos creados,
            {{ $resumen['actualizados'] }} actualizados
            y {{ $resumen['filas_con_error'] }} filas con errores (no importadas).
        </div>
    @endif

    @if ($erroresImportacion = session('errores_importacion'))
        <div class="card border-danger mb-4">
            <div class="card-header bg-danger text-white">Errores de importación por fila</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th style="width:80px">Fila</th><th style="width:160px">SKU</th><th>Errores</th></tr></thead>
                    <tbody>
                    @foreach ($erroresImportacion as $error)
                        <tr>
                            <td>{{ $error['fila'] }}</td>
                            <td><code>{{ $error['sku'] }}</code></td>
                            <td>
                                <ul class="mb-0 ps-3">
                                    @foreach ($error['errores'] as $mensaje)
                                        <li>{{ $mensaje }}</li>
                                    @endforeach
                                </ul>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="row g-4 mb-4">
        {{-- Importar --}}
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header fw-semibold">Importar productos (XLSX o CSV)</div>
                <div class="card-body">
                    <form action="{{ route('productos.importar') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        <div class="mb-3">
                            <input type="file" name="archivo" class="form-control" accept=".xlsx,.xls,.csv" required>
                            <div class="form-text">
                                Columnas: <code>nombre, sku, precio, stock, categoria</code>.
                                Si el SKU ya existe, el producto se actualiza.
                            </div>
                        </div>
                        <button class="btn btn-primary">Importar</button>
                        <a href="{{ route('productos.plantilla') }}" class="btn btn-outline-secondary">Descargar plantilla vacía</a>
                    </form>
                    <hr>
                    <p class="small mb-0">
                        Archivos de prueba:
                        <a href="{{ asset('ejemplos/productos-ejemplo.xlsx') }}">productos-ejemplo.xlsx</a> ·
                        <a href="{{ asset('ejemplos/productos-ejemplo.csv') }}">productos-ejemplo.csv</a> ·
                        <a href="{{ asset('ejemplos/productos-con-errores.csv') }}">productos-con-errores.csv</a>
                    </p>
                </div>
            </div>
        </div>

        {{-- Exportar --}}
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header fw-semibold">Exportar</div>
                <div class="card-body">
                    @php($filtros = array_filter(['categoria' => $categoria, 'buscar' => $buscar]))
                    <p class="small text-muted">
                        Se exportan los productos que coinciden con los filtros actuales
                        ({{ $productos->total() }} {{ $productos->total() === 1 ? 'producto' : 'productos' }}).
                    </p>
                    <div class="mb-3">
                        <a href="{{ route('productos.exportar', $filtros + ['formato' => 'xlsx']) }}" class="btn btn-success">Descargar XLSX</a>
                        <a href="{{ route('productos.exportar', $filtros + ['formato' => 'csv']) }}" class="btn btn-outline-success">Descargar CSV</a>
                    </div>
                    <form action="{{ route('productos.exportar-cola') }}" method="POST" class="d-flex gap-2 align-items-center">
                        @csrf
                        @foreach ($filtros as $clave => $valor)
                            <input type="hidden" name="{{ $clave }}" value="{{ $valor }}">
                        @endforeach
                        <select name="formato" class="form-select form-select-sm w-auto">
                            <option value="xlsx">XLSX</option>
                            <option value="csv">CSV</option>
                        </select>
                        <button class="btn btn-sm btn-outline-dark">Generar en cola (datasets grandes)</button>
                    </form>

                    @if ($exportaciones)
                        <h6 class="mt-3">Exportaciones generadas</h6>
                        <ul class="small mb-0">
                            @foreach ($exportaciones as $exp)
                                <li>
                                    <a href="{{ route('exportaciones.descargar', $exp['nombre']) }}">{{ $exp['nombre'] }}</a>
                                    <span class="text-muted">({{ number_format($exp['tamano'] / 1024, 1) }} KB)</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Filtros --}}
    <form method="GET" action="{{ route('productos.index') }}" class="row g-2 mb-3">
        <div class="col-md-5">
            <input type="search" name="buscar" value="{{ $buscar }}" class="form-control" placeholder="Buscar por nombre o SKU">
        </div>
        <div class="col-md-4">
            <select name="categoria" class="form-select">
                <option value="">Todas las categorías</option>
                @foreach ($categorias as $cat)
                    <option value="{{ $cat }}" @selected($cat === $categoria)>{{ $cat }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button class="btn btn-secondary flex-fill">Filtrar</button>
            <a href="{{ route('productos.index') }}" class="btn btn-outline-secondary">Limpiar</a>
        </div>
    </form>

    {{-- Listado --}}
    <div class="card">
        <div class="table-responsive">
            <table class="table table-striped table-hover mb-0 align-middle">
                <thead class="table-light">
                <tr>
                    <th>ID</th><th>SKU</th><th>Nombre</th><th>Categoría</th>
                    <th class="text-end">Precio</th><th class="text-end">Stock</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($productos as $producto)
                    <tr>
                        <td>{{ $producto->id }}</td>
                        <td><code>{{ $producto->sku }}</code></td>
                        <td>{{ $producto->nombre }}</td>
                        <td><span class="badge text-bg-secondary">{{ $producto->categoria }}</span></td>
                        <td class="text-end">{{ number_format($producto->precio, 2, ',', '.') }}</td>
                        <td class="text-end">{{ $producto->stock }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">No hay productos.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">
        {{ $productos->links('pagination::bootstrap-5') }}
    </div>
@endsection
