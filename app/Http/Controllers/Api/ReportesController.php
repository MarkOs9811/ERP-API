<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ConfiguracionHelper;
use App\Http\Controllers\Controller;
use App\Models\AdelantoSueldo;
use App\Models\Almacen;
use App\Models\Asistencia;
use App\Models\Caja;
use App\Models\Cliente;
use App\Models\Compra;
use App\Models\Empleado;
use App\Models\HoraExtras;
use App\Models\Inventario;
use App\Models\Kardex;
use App\Models\Movimiento;
use App\Models\PedidosWebRegistro;
use App\Models\Plato;
use App\Models\Proveedore;
use App\Models\RegistrosCajas;
use App\Models\Solicitud;
use App\Models\User;
use App\Models\Vacacione;
use App\Models\Venta;
use App\Services\GoogleSheetsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Rap2hpoutre\FastExcel\FastExcel;

class ReportesController extends Controller
{
    public function generarReporteGoogleSheets(Request $request)
    {
        try {
            $request->validate([
                'fechaInicio' => 'nullable|date',
                'fechaFin'    => 'nullable|date|after_or_equal:fechaInicio',
                'tipo'        => 'required|string',
            ]);

            Log::info('Datos recibidos para generar reporte Google Sheets:', $request->all());

            $tieneFechas = $request->filled('fechaInicio') && $request->filled('fechaFin');
            $inicio = $tieneFechas ? Carbon::parse($request->fechaInicio)->startOfDay() : null;
            $fin    = $tieneFechas ? Carbon::parse($request->fechaFin)->endOfDay() : null;

            $headers = [];
            $filas   = [];

            switch ($request->tipo) {
                case 'almacen':
                    $query = Almacen::with('unidad', 'categoria', 'proveedor');
                    if ($tieneFechas) {
                        $query->whereBetween('created_at', [$inicio, $fin]);
                    }
                    $datos = $query->get();

                    $headers = [
                        'ID',
                        'Nombre',
                        'Unidad',
                        'Categoría',
                        'Proveedor',
                        'Marca',
                        'Presentación',
                        'Descripción',
                        'Precio Unitario',
                        'Cantidad',
                        'Fecha de Vencimiento',
                    ];

                    $filas = $datos->map(function ($item) {
                        return [
                            $item->id ?? '',
                            $item->nombre ?? '',
                            $item->unidad?->nombre ?? '',
                            $item->categoria?->nombre ?? '',
                            $item->proveedor?->nombre ?? '',
                            $item->marca ?? '',
                            $item->presentacion ?? '',
                            $item->descripcion ?? '',
                            $item->precioUnit ?? '',
                            $item->cantidad ?? '',
                            $item->fecha_vencimiento ?? '',
                        ];
                    })->values()->toArray();
                    break;

                case 'planilla':
                    $datos = Empleado::with([
                        'cargo',
                        'contrato',
                        'area',
                        'persona',
                        'horario',
                        'usuario',
                    ])->where('estado', 1)->get();

                    $headers = [
                        'ID',
                        'Nombre',
                        'Apellido',
                        'DNI',
                        'Cargo',
                        'Tipo Contrato',
                        'Salario',
                        'Área',
                        'Horario',
                        'Email Usuario',
                        'Fecha de Ingreso',
                    ];

                    $filas = $datos->map(function ($item) {
                        $horario = trim(
                            ($item->horario?->horaEntrada ?? '') . ' - ' . ($item->horario?->horaSalida ?? ''),
                            ' -'
                        );

                        return [
                            $item->id ?? '',
                            $item->persona?->nombre ?? '',
                            $item->persona?->apellidos ?? '',
                            $item->persona?->documento_identidad ?? '',
                            $item->cargo?->nombre ?? '',
                            $item->contrato?->nombre ?? '',
                            $item->salario ?? '',
                            $item->area?->nombre ?? '',
                            $horario,
                            $item->usuario?->email ?? '',
                            $item->created_at?->format('Y-m-d') ?? '',
                        ];
                    })->values()->toArray();
                    break;

                case 'horasExtras':
                    $datos = HoraExtras::with('usuario.empleado.persona')->get();

                    $headers = [
                        'ID',
                        'Email',
                        'Nombre',
                        'Apellidos',
                        'Documento',
                        'Fecha',
                        'Horas Extras',
                        'Pago Extras',
                        'Estado',
                    ];

                    $filas = $datos->map(function ($item) {
                        return [
                            $item->id ?? '',
                            $item->usuario?->email ?? '',
                            $item->usuario?->empleado?->persona?->nombre ?? '',
                            $item->usuario?->empleado?->persona?->apellidos ?? '',
                            $item->usuario?->empleado?->persona?->documento_identidad ?? '',
                            $item->fecha ?? '',
                            $item->horas_trabajadas ?? '',
                            $item->pagoTotal ?? '',
                            match (true) {
                                $item->estado === null || $item->estado === '' => 'Pendiente',
                                (int) $item->estado === 1 => 'Completado',
                                (int) $item->estado === 0 => 'Rechazado',
                                default => 'Pendiente',
                            },
                        ];
                    })->values()->toArray();
                    break;

                case 'adelantoSueldo':
                    $datos = AdelantoSueldo::with('usuario.empleado.persona')->get();

                    $headers = [
                        'ID',
                        'Email',
                        'Nombre',
                        'Apellidos',
                        'Documento',
                        'Fecha Pago',
                        'Monto Adelantado',
                        'Descripción',
                        'Estado',
                    ];

                    $filas = $datos->map(function ($item) {
                        return [
                            $item->id ?? '',
                            $item->usuario?->email ?? '',
                            $item->usuario?->empleado?->persona?->nombre ?? '',
                            $item->usuario?->empleado?->persona?->apellidos ?? '',
                            $item->usuario?->empleado?->persona?->documento_identidad ?? '',
                            $item->fecha ?? '',
                            $item->monto ?? '',
                            $item->descripcion ?? '',
                            match (true) {
                                $item->estado === null || $item->estado === '' => 'Pendiente',
                                (int) $item->estado === 1 => 'Pago confirmado',
                                (int) $item->estado === 0 => 'Rechazado',
                                default => 'Pendiente',
                            },
                        ];
                    })->values()->toArray();
                    break;

                case 'asistencias':
                    $query = Asistencia::with('empleado');
                    if ($tieneFechas) {
                        $query->whereBetween('created_at', [$inicio, $fin]);
                    }
                    $datos = $query->get();

                    $headers = [
                        'ID',
                        'Email',
                        'Nombre',
                        'Apellidos',
                        'Documento',
                        'Fecha Entrada',
                        'Hora Entrada',
                        'Fecha Salida',
                        'Hora Salida',
                        'Horas Trabajadas',
                        'Estado Asistencia',
                        'Estado',
                    ];

                    $filas = $datos->map(function ($item) {
                        return [
                            $item->id ?? '',
                            $item->empleado?->usuario?->email
                                ?? $item->empleado?->empleado?->usuario?->email
                                ?? '',
                            $item->empleado?->nombre ?? '',
                            $item->empleado?->apellidos ?? '',
                            $item->empleado?->documento_identidad ?? '',
                            $item->fechaEntrada ?? '',
                            $item->horaEntrada ?? '',
                            $item->fechaSalida ?? '',
                            $item->horaSalida ?? '',
                            $item->horasTrabajadas ?? '',
                            $item->estadoAsistencia ?? '',
                            (int) $item->estado === 1 ? 'Activo' : 'Inactivo',
                        ];
                    })->values()->toArray();
                    break;

                case 'movimiento':
                    $query = Movimiento::with('areaOrigen', 'usuario', 'areaDestino', 'producto');
                    if ($tieneFechas) {
                        $query->whereBetween('created_at', [$inicio, $fin]);
                    }
                    $datos = $query->get();

                    $headers = [
                        'ID',
                        'Área Origen',
                        'Área Destino',
                        'Usuario',
                        'Tipo Movimiento',
                        'Producto',
                        'Cantidad',
                        'Fecha',
                    ];

                    $filas = $datos->map(function ($item) {
                        return [
                            $item->id ?? '',
                            $item->areaOrigen?->nombre ?? '',
                            $item->areaDestino?->nombre ?? '',
                            $item->usuario?->email ?? '',
                            $item->tipo_movimiento ?? '',
                            $item->producto?->nombre ?? '',
                            $item->cantidad ?? '',
                            $item->created_at?->format('Y-m-d') ?? '',
                        ];
                    })->values()->toArray();
                    break;

                case 'vacaciones':
                    $query = Vacacione::with('usuario.empleado.persona');
                    if ($tieneFechas) {
                        $query->whereBetween('created_at', [$inicio, $fin]);
                    }
                    $datos = $query->get();

                    $headers = [
                        'ID',
                        'Usuario',
                        'Nombre',
                        'Apellidos',
                        'Documento',
                        'Fecha Inicio',
                        'Fecha Fin',
                        'Días Solicitados',
                        'Días utilizados',
                        'Días vendidos',
                        'Estado',
                    ];

                    $filas = $datos->map(function ($item) {
                        return [
                            $item->id ?? '',
                            $item->usuario?->email ?? '',
                            $item->usuario?->empleado?->persona?->nombre ?? '',
                            $item->usuario?->empleado?->persona?->apellidos ?? '',
                            $item->usuario?->empleado?->persona?->documento_identidad ?? '',
                            $item->fecha_inicio ?? '',
                            $item->fecha_fin ?? '',
                            $item->dias_totales ?? '',
                            $item->dias_utilizados ?? '',
                            $item->dias_vendidos ?? '',
                            match (true) {
                                $item->estado === null || $item->estado === '' => 'Pendiente',
                                (int) $item->estado === 1 => 'Completado',
                                (int) $item->estado === 0 => 'Rechazado',
                                default => 'Pendiente',
                            },
                        ];
                    })->values()->toArray();
                    break;

                case 'kardex':
                    $query = Kardex::with('producto', 'usuario');
                    if ($tieneFechas) {
                        $query->whereBetween('created_at', [$inicio, $fin]);
                    }
                    $datos = $query->get();

                    $headers = [
                        'ID',
                        'Nombre Producto',
                        'Usuario',
                        'Cantidad',
                        'Tipo de Movimiento',
                        'Descripción',
                        'Stock Anterior',
                        'Stock Actual',
                        'Fecha del Movimiento',
                    ];

                    $filas = $datos->map(function ($item) {
                        return [
                            $item->id ?? '',
                            $item->producto?->nombre ?? '',
                            $item->usuario?->email ?? '',
                            $item->cantidad ?? '',
                            $item->tipo_movimiento ?? '',
                            $item->descripcion ?? '',
                            $item->stock_anterior ?? '',
                            $item->stock_actual ?? '',
                            $item->fecha_movimiento ?? '',
                        ];
                    })->values()->toArray();
                    break;

                case 'ventas':
                    $query = Venta::with('usuario', 'cliente.persona', 'cliente.empresa');
                    if ($tieneFechas) {
                        $query->whereDate('fechaVenta', '>=', $inicio->toDateString())
                            ->whereDate('fechaVenta', '<=', $fin->toDateString());
                    }
                    $datos = $query->get();

                    $headers = [
                        'ID',
                        'Usuario',
                        'Cliente',
                        'Fecha Venta',
                        'Total',
                        'Tipo de Pago',
                        'Documento',
                        'Estado',
                        'Fecha y Hora',
                    ];

                    $filas = $datos->map(function ($item) {
                        $clienteNombre = 'Público general';

                        if ($item->cliente) {
                            if ($item->cliente->persona) {
                                $clienteNombre = ucwords(trim(
                                    ($item->cliente->persona->nombre ?? '') . ' ' . ($item->cliente->persona->apellidos ?? '')
                                ));
                            } elseif ($item->cliente->empresa) {
                                $clienteNombre = $item->cliente->empresa->nombre ?? 'Público general';
                            }
                        }

                        return [
                            $item->id ?? '',
                            $item->usuario?->email ?? '',
                            $clienteNombre ?: 'Público general',
                            $item->fechaVenta ?? '',
                            (float) ($item->total ?? 0),
                            $item->idMetodo ? ucfirst(strtolower((string) $item->idMetodo)) : '',
                            match (strtoupper((string) $item->documento)) {
                                'B' => 'Boleta',
                                'F' => 'Factura',
                                'S' => 'Boleta Simple', // Cambia a 'Nota de venta' si aplica a tu catálogo
                                default => $item->documento ?? 'Sin especificar',
                            },
                            match (true) {
                                $item->estado === null || $item->estado === '' => 'Desconocido',
                                (int) $item->estado === 1 => 'Pagado',
                                (int) $item->estado === 0 => 'Pendiente',
                                default => 'Desconocido',
                            },
                            $item->created_at?->format('Y-m-d H:i:s') ?? '',
                        ];
                    })->values()->toArray();
                    break;

                case 'compras':
                    $query = Compra::with('usuario', 'proveedor');
                    if ($tieneFechas) {
                        $query->whereBetween('created_at', [$inicio, $fin]);
                    }
                    $datos = $query->get();

                    $headers = [
                        'ID',
                        'Usuario',
                        'Proveedor',
                        'Fecha Compra',
                        'Total',
                        'Tipo',
                        'Observaciones',
                    ];

                    $filas = $datos->map(function ($item) {
                        return [
                            $item->id ?? '',
                            $item->usuario?->email ?? '',
                            $item->proveedor?->nombre ?? '',
                            $item->fecha_compra ?? '',
                            $item->totalPagado ?? '',
                            $item->tipoCompra ?? '',
                            $item->observaciones ?? '',
                        ];
                    })->values()->toArray();
                    break;

                case 'solicitudes':
                    $query = Solicitud::with('usuario', 'area', 'unidad', 'categoria');
                    if ($tieneFechas) {
                        $query->whereBetween('created_at', [$inicio, $fin]);
                    }
                    $datos = $query->get();

                    $headers = [
                        'ID',
                        'Usuario',
                        'Nombre Solicitante',
                        'Área',
                        'Unidad',
                        'Categoría',
                        'Producto',
                        'Marca',
                        'Descripción',
                        'Cantidad',
                        'Precio Estimado',
                        'Motivo',
                        'Uso Previsto',
                        'Prioridad',
                        'Estado',
                    ];

                    $filas = $datos->map(function ($item) {
                        return [
                            $item->id ?? '',
                            $item->usuario?->email ?? '',
                            $item->nombre_solicitante ?? '',
                            $item->area?->nombre ?? '',
                            $item->unidad?->nombre ?? '',
                            $item->categoria?->nombre ?? '',
                            $item->nombre_producto ?? '',
                            $item->marcaProd ?? '',
                            $item->descripcion ?? '',
                            $item->cantidad ?? '',
                            $item->precio_estimado ?? '',
                            $item->motivo ?? '',
                            $item->uso_previsto ?? '',
                            $item->prioridad ?? '',
                            match (true) {
                                $item->estado === null || $item->estado === '' => 'Pendiente',
                                (int) $item->estado === 1 => 'Aprobado',
                                (int) $item->estado === 0 => 'Rechazado',
                                default => 'Pendiente',
                            },
                        ];
                    })->values()->toArray();
                    break;

                case 'cajas':
                    $query = RegistrosCajas::with('usuario', 'caja');
                    if ($tieneFechas) {
                        $query->whereBetween('created_at', [$inicio, $fin]);
                    }
                    $datos = $query->get();

                    $headers = [
                        'ID',
                        'Usuario',
                        'Caja',
                        'Monto Inicial',
                        'Monto Final',
                        'Monto Dejado',
                        'Fecha Apertura',
                        'Hora Apertura',
                        'Fecha Cierre',
                        'Hora Cierre',
                        'Estado',
                    ];

                    $filas = $datos->map(function ($item) {
                        return [
                            $item->id ?? '',
                            $item->usuario?->email ?? '',
                            $item->caja?->nombreCaja ?? '',
                            $item->montoInicial ?? '',
                            $item->montoFinal ?? '',
                            $item->montoDejado ?? '',
                            $item->fechaApertura ?? '',
                            $item->horaApertura ?? '',
                            $item->fechaCierre ?? '',
                            $item->horaCierre ?? '',
                            (int) $item->estado === 1 ? 'Caja Cerrada' : 'Caja Abierta',
                        ];
                    })->values()->toArray();
                    break;

                case 'inventario':
                    $query = Inventario::with('categoria', 'unidad');
                    if ($tieneFechas) {
                        $query->whereBetween('created_at', [$inicio, $fin]);
                    }
                    $datos = $query->get();

                    $headers = [
                        'ID',
                        'Producto',
                        'Categoría',
                        'Unidad',
                        'Stock',
                        'Precio Unitario',
                        'Fecha Vencimiento',
                    ];

                    $filas = $datos->map(function ($item) {
                        return [
                            $item->id ?? '',
                            $item->nombre ?? '',
                            $item->categoria?->nombre ?? '',
                            $item->unidad?->nombre ?? '',
                            $item->stock ?? '',
                            $item->precio ?? '',
                            $item->fecha_vencimiento ?? '',
                        ];
                    })->values()->toArray();
                    break;

                default:
                    return response()->json([
                        'success' => false,
                        'message' => 'Tipo de reporte no válido',
                    ], 400);
            }

            if (empty($filas)) {
                Log::warning('DEBUG GOOGLE SHEETS SIN REGISTROS', [
                    'tipo'   => $request->tipo,
                    'inicio' => $inicio?->toDateTimeString(),
                    'fin'    => $fin?->toDateTimeString(),
                ]);

                // HTTP 200 con success: false para que el frontend muestre el mensaje exacto
                return response()->json([
                    'success' => false,
                    'message' => 'No hay registros en el rango de fechas seleccionado.',
                ], 200);
            }

            // Garantiza que cada celda sea un valor escalar válido para la API de Google Sheets
            $values = array_merge([$headers], $filas);
            $values = array_values(array_map(function ($fila) {
                return array_values(array_map(function ($celda) {
                    if ($celda instanceof \DateTimeInterface) {
                        return $celda->format('H:i:s') === '00:00:00'
                            ? $celda->format('Y-m-d')
                            : $celda->format('Y-m-d H:i:s');
                    }
                    if ($celda === null) {
                        return '';
                    }
                    if (is_bool($celda)) {
                        return $celda ? 'Sí' : 'No';
                    }
                    if (is_array($celda) || is_object($celda)) {
                        return json_encode($celda, JSON_UNESCAPED_UNICODE);
                    }
                    return $celda;
                }, $fila));
            }, $values));

            Log::info('DEBUG GOOGLE SHEETS PAYLOAD', [
                'tipo'        => $request->tipo,
                'inicio'      => $inicio?->toDateTimeString(),
                'fin'         => $fin?->toDateTimeString(),
                'total_filas' => count($values),
                'headers'     => $values[0] ?? [],
                'fila_1'      => $values[1] ?? null,
            ]);

            $sheetService  = new GoogleSheetsService();
            $spreadsheetId = $sheetService->getOrCreateSystemSpreadsheet('Reportes del Sistema');
            $url           = $sheetService->updateSheet($spreadsheetId, $values);

            Log::info('DEBUG GOOGLE SHEETS RESULTADO', [
                'spreadsheetId' => $spreadsheetId,
                'url'           => $url,
            ]);

            if (empty($url)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No se pudo actualizar la hoja de Google Sheets.',
                ], 500);
            }

            return response()->json([
                'success' => true,
                'data'    => $url,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error de validación.',
                'errors'  => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Error al generar reporte Google Sheets', [
                'tipo'    => $request->tipo,
                'message' => $e->getMessage(),
                'file'    => $e->getFile(),
                'line'    => $e->getLine(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al generar el reporte: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function generarReporteClasico(Request $request)
    {
        Log::info('--- INICIO generarReporteClasico ---', [
            'payload' => $request->all(),
        ]);

        try {
            $validated = $request->validate([
                'fechaInicio' => 'required|date',
                'fechaFin'    => 'required|date|after_or_equal:fechaInicio',
                'tipo'        => 'required|string',
            ]);

            Log::info('1. Validación OK', $validated);

            $modelosPermitidos = [
                'pedidosWebRegistros' => PedidosWebRegistro::class,
                'almacen'             => Almacen::class,
                'kardex'              => Kardex::class,
                'inventario'          => Inventario::class,
                'ventas'              => Venta::class,
                'cajas'               => RegistrosCajas::class,
                'compras'             => Compra::class,
                'vacaciones'          => Vacacione::class,
                'adelantoSueldo'      => AdelantoSueldo::class,
                'asistencias'         => Asistencia::class,
                'planilla'            => Empleado::class,
                'movimiento'          => Movimiento::class,
            ];

            if (!array_key_exists($request->tipo, $modelosPermitidos)) {
                Log::warning('2. Tipo de reporte no válido', ['tipo' => $request->tipo]);
                return response()->json([
                    'success' => false,
                    'message' => 'Tipo de reporte no válido o no autorizado.',
                ], 400);
            }

            $modeloClase = $modelosPermitidos[$request->tipo];
            Log::info('2. Modelo seleccionado', ['modelo' => $modeloClase]);

            if (!class_exists($modeloClase)) {
                Log::error('3. La clase del modelo NO existe o falta el use', ['modelo' => $modeloClase]);
                return response()->json([
                    'success' => false,
                    'message' => "El modelo {$modeloClase} no existe.",
                ], 500);
            }

            $inicio = Carbon::parse($request->fechaInicio)->startOfDay();
            $fin    = Carbon::parse($request->fechaFin)->endOfDay();

            Log::info('3. Rango de fechas procesado', [
                'inicio' => $inicio->toDateTimeString(),
                'fin'    => $fin->toDateTimeString(),
            ]);

            $resultado = $modeloClase::whereBetween('created_at', [$inicio, $fin])->get();

            Log::info('4. Consulta ejecutada', [
                'cantidad_registros' => $resultado->count(),
                'primer_registro'    => $resultado->first()?->toArray(),
            ]);

            if ($resultado->isEmpty()) {
                Log::warning('5. Sin registros en el rango indicado');
                return response()->json([
                    'success' => false,
                    'message' => 'No hay registros en el rango de fechas seleccionado.',
                ], 404);
            }

            $filename = 'reporte_' . $request->tipo . '_' . now()->format('Ymd_His') . '.xlsx';
            Log::info('5. Generando Excel con FastExcel', ['filename' => $filename]);

            return (new FastExcel($resultado))->download($filename);
        } catch (ValidationException $e) {
            Log::warning('ERROR DE VALIDACIÓN en generarReporteClasico', [
                'errors' => $e->errors(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Error de validación.',
                'errors'  => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('ERROR CRÍTICO en generarReporteClasico', [
                'message' => $e->getMessage(),
                'file'    => $e->getFile(),
                'line'    => $e->getLine(),
                'trace'   => $e->getTraceAsString(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Error al generar el reporte: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function reporteVentasExcel(Request $request)
    {
        try {
            $query = Venta::with('usuario.sede', 'usuario.empleado.persona', 'cliente.persona', 'cliente.empresa');

            if ($request->filled('fecha')) {
                $query->whereDate('fechaVenta', $request->fecha);
            }

            $ventas = $query->get();

            $data = $ventas->map(function ($venta) {
                $vendedor = trim(
                    ($venta->usuario?->empleado?->persona?->nombre ?? '') . ' ' .
                    ($venta->usuario?->empleado?->persona?->apellidos ?? '')
                );

                return [
                    'ID Venta'       => $venta->id,
                    'Sede'           => $venta->usuario?->sede?->nombre ?? '-',
                    'Fecha'          => $venta->fechaVenta,
                    'Hora'           => $venta->created_at?->format('H:i:s') ?? '-',
                    'Cliente'        => $venta->cliente?->persona?->nombre ?? '-',
                    'Documento'      => $venta->cliente?->persona?->documento_identidad ?? 'N/A',
                    'Empresa'        => $venta->cliente?->empresa?->ruc ?? '-',
                    'N° Pedido'      => $venta->idPedido ?? '-',
                    'Método Pago'    => $venta->idMetodo ?? '-',
                    'Moneda'         => 'Soles',
                    'Total'          => (float) $venta->total,
                    'Tipo Documento' => match ($venta->documento) {
                        'B' => 'Boleta',
                        'F' => 'Factura',
                        default => 'Boleta Simple',
                    },
                    'Estado'         => $venta->estado,
                    'Vendedor'       => $vendedor !== '' ? $vendedor : '-',
                ];
            });

            $filename = 'reporte_ventas_' . now()->format('Ymd_His') . '.xlsx';

            (new FastExcel($data))->export($filename);

            return response()->download($filename)->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            Log::error('Error al generar reporte: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al generar el reporte: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function reporteVentasHOY()
    {
        try {
            $hoy = now()->format('Y-m-d');
            $ventas = Venta::with('usuario.sede', 'usuario.empleado.persona', 'cliente.persona', 'cliente.empresa')
                ->whereDate('fechaVenta', $hoy)
                ->get();

            $data = $ventas->map(function ($venta) {
                $vendedor = trim(
                    ($venta->usuario?->empleado?->persona?->nombre ?? '') . ' ' .
                    ($venta->usuario?->empleado?->persona?->apellidos ?? '')
                );

                return [
                    'ID Venta'       => $venta->id,
                    'Sede'           => $venta->usuario?->sede?->nombre ?? '-',
                    'Fecha'          => $venta->fechaVenta,
                    'Hora'           => $venta->created_at?->format('H:i:s') ?? '-',
                    'Cliente'        => $venta->cliente?->persona?->nombre ?? '-',
                    'Documento'      => $venta->cliente?->persona?->documento_identidad ?? 'N/A',
                    'Empresa'        => $venta->cliente?->empresa?->ruc ?? '-',
                    'N° Pedido'      => $venta->idPedido ?? '-',
                    'Método Pago'    => $venta->idMetodo ?? '-',
                    'Moneda'         => 'Soles',
                    'Total'          => (float) $venta->total,
                    'Tipo Documento' => match ($venta->documento) {
                        'B' => 'Boleta',
                        'F' => 'Factura',
                        default => 'Boleta Simple',
                    },
                    'Estado'         => $venta->estado,
                    'Vendedor'       => $vendedor !== '' ? $vendedor : '-',
                ];
            });

            $filename = 'reporte_ventas_hoy_' . now()->format('Ymd_His') . '.xlsx';

            (new FastExcel($data))->export($filename);

            return response()->download($filename)->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            Log::error('Error al generar reporte: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al generar el reporte: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function reporteKardexSalida()
    {
        try {
            $kardex = Kardex::with('producto', 'usuario')
                ->where('tipo_movimiento', 'salida')
                ->get();

            $data = $kardex->map(function ($item) {
                return [
                    'ID'                   => $item->id,
                    'Nombre Producto'      => $item->producto?->nombre ?? '',
                    'Usuario'              => $item->usuario?->email ?? '',
                    'Cantidad'             => $item->cantidad,
                    'Tipo de Movimiento'   => $item->tipo_movimiento,
                    'Descripción'          => $item->descripcion,
                    'Stock Anterior'       => $item->stock_anterior,
                    'Stock Actual'         => $item->stock_actual,
                    'Fecha del Movimiento' => $item->fecha_movimiento,
                    'Hora del Movimiento'  => $item->created_at?->format('H:i:s') ?? '-',
                ];
            });

            $filename = 'reporte_kardex_salida_' . now()->format('Ymd_His') . '.xlsx';

            return (new FastExcel($data))->download($filename);
        } catch (\Throwable $e) {
            Log::error('Error al generar reporte: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al generar el reporte: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function reporteKardexEntrada()
    {
        try {
            $kardex = Kardex::with('producto', 'usuario')
                ->where('tipo_movimiento', 'entrada')
                ->get();

            $data = $kardex->map(function ($item) {
                return [
                    'ID'                   => $item->id,
                    'Nombre Producto'      => $item->producto?->nombre ?? '',
                    'Usuario'              => $item->usuario?->email ?? '',
                    'Cantidad'             => $item->cantidad,
                    'Tipo de Movimiento'   => $item->tipo_movimiento,
                    'Descripción'          => $item->descripcion,
                    'Stock Anterior'       => $item->stock_anterior,
                    'Stock Actual'         => $item->stock_actual,
                    'Fecha del Movimiento' => $item->fecha_movimiento,
                    'Hora del Movimiento'  => $item->created_at?->format('H:i:s') ?? '-',
                ];
            });

            $filename = 'reporte_kardex_entrada_' . now()->format('Ymd_His') . '.xlsx';

            return (new FastExcel($data))->download($filename);
        } catch (\Throwable $e) {
            Log::error('Error al generar reporte: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al generar el reporte: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function reporteInventarioTodo()
    {
        try {
            $inventario = Inventario::with('categoria', 'unidad')->get();

            $data = $inventario->map(function ($item) {
                return [
                    'ID'                => $item->id,
                    'Producto'          => $item->nombre,
                    'Categoría'         => $item->categoria?->nombre ?? '',
                    'Unidad'            => $item->unidad?->nombre ?? '',
                    'Stock'             => $item->stock,
                    'Precio Unitario'   => $item->precio,
                    'Fecha Vencimiento' => $item->fecha_vencimiento,
                ];
            });

            $filename = 'reporte_inventario_' . now()->format('Ymd_His') . '.xlsx';

            return (new FastExcel($data))->download($filename);
        } catch (\Throwable $e) {
            Log::error('Error al generar reporte: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al generar el reporte: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function reportePlatosTodos()
    {
        try {
            $platos = Plato::with('sede', 'categoria')->get();

            $data = $platos->map(function ($item) {
                return [
                    'ID'          => $item->id,
                    'Nombre'      => $item->nombre,
                    'Sede'        => $item->sede?->nombre ?? '',
                    'Categoría'   => $item->categoria?->nombre ?? '',
                    'Descripción' => $item->descripcion ?? '',
                    'Precio'      => $item->precio ?? '',
                ];
            });

            $filename = 'reporte_platos_' . now()->format('Ymd_His') . '.xlsx';

            return (new FastExcel($data))->download($filename);
        } catch (\Throwable $e) {
            Log::error('Error al generar reporte: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al generar el reporte: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function reporteAlmacenTodo()
    {
        try {
            $almacen = Almacen::with('sede', 'unidad', 'categoria', 'proveedor')->where('estado', 1)->get();

            $data = $almacen->map(function ($item) {
                return [
                    'ID'                   => $item->id,
                    'Sede'                 => $item->sede?->nombre ?? '-',
                    'Nombre'               => $item->nombre,
                    'Unidad'               => $item->unidad?->nombre ?? '',
                    'Categoría'            => $item->categoria?->nombre ?? '',
                    'Proveedor'            => $item->proveedor?->nombre ?? '',
                    'Marca'                => $item->marca ?? '',
                    'Presentación'         => $item->presentacion ?? '',
                    'Descripción'          => $item->descripcion ?? '',
                    'Precio Unitario'      => $item->precioUnit ?? '',
                    'Cantidad'             => $item->cantidad ?? '',
                    'Fecha de Vencimiento' => $item->fecha_vencimiento ?? '',
                ];
            });

            $filename = 'reporte_almacen_' . now()->format('Ymd_His') . '.xlsx';

            return (new FastExcel($data))->download($filename);
        } catch (\Throwable $e) {
            Log::error('Error al generar reporte: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al generar el reporte: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function reporteProveedores()
    {
        try {
            $proveedores = Proveedore::get();

            $data = $proveedores->map(function ($item) {
                return [
                    'ID'             => $item->id,
                    'Nombre'         => $item->nombre,
                    'Contacto'       => $item->contacto ?? '',
                    'Tipo Documento' => $item->tipo_documento ?? '',
                    'RUC'            => $item->numero_documento ?? '',
                    'Teléfono'       => $item->telefono ?? '',
                    'Email'          => $item->email ?? '',
                    'Dirección'      => $item->direccion ?? '',
                    'Estado'         => (int) $item->estado === 1 ? 'Activo' : 'Inactivo',
                ];
            });

            $filename = 'reporte_proveedores_' . now()->format('Ymd_His') . '.xlsx';

            return (new FastExcel($data))->download($filename);
        } catch (\Throwable $e) {
            Log::error('Error al generar reporte: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al generar el reporte: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function reporteCompras()
    {
        try {
            $compras = Compra::with('usuario', 'proveedor', 'cuentaPorPagar')->get();

            $data = $compras->map(function ($item) {
                return [
                    'ID'                  => $item->id,
                    'Usuario'             => $item->usuario?->email ?? '',
                    'Proveedor'           => $item->proveedor?->nombre ?? '',
                    'N° Cuenta por Pagar' => $item->cuentaPorPagar?->id ?? 'N/A',
                    'N° Compra'           => $item->numero_compra ?? '',
                    'Fecha Compra'        => $item->fecha_compra,
                    'Total'               => (float) $item->totalPagado,
                    'Tipo'                => $item->tipoCompra,
                    'Observaciones'       => $item->observaciones ?? '',
                    'Estado'              => match (true) {
                        $item->estado === null || $item->estado === '' => 'Cancelado',
                        (int) $item->estado === 1 => 'Completado',
                        (int) $item->estado === 0 => 'Pendiente',
                        default => 'Cancelado',
                    },
                ];
            });

            $filename = 'reporte_compras_' . now()->format('Ymd_His') . '.xlsx';

            return (new FastExcel($data))->download($filename);
        } catch (\Throwable $e) {
            Log::error('Error al generar reporte: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al generar el reporte: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function reporteClientes()
    {
        try {
            $clientes = Cliente::with(['persona', 'empresa'])
                ->withCount('ventas')
                ->withSum('ventas', 'total')
                ->withMax('ventas', 'created_at')
                ->get();

            $filename = 'reporte_clientes_' . now()->format('Ymd_His') . '.xlsx';

            $generadorDatos = function () use ($clientes) {
                foreach ($clientes as $item) {
                    $fechaUltimaCompra = $item->ventas_max_created_at
                        ? Carbon::parse($item->ventas_max_created_at)->format('d/m/Y H:i A')
                        : 'Sin compras';

                    yield [
                        'ID'            => $item->id,
                        'Nombre'        => $item->persona?->nombre ?? '',
                        'Apellidos'     => $item->persona?->apellidos ?? '',
                        'Documento'     => $item->persona?->documento_identidad ?? '',
                        'Empresa'       => $item->empresa?->nombre ?? '',
                        'RUC'           => $item->empresa?->ruc ?? '',
                        'Email'         => $item->email ?? '',
                        'Teléfono'      => $item->telefono ?? '',
                        'Dirección'     => $item->direccion ?? '',
                        'Estado'        => (int) $item->estado === 1 ? 'Activo' : 'Inactivo',
                        'Cant. Compras' => $item->ventas_count ?? 0,
                        'Total Ventas'  => (float) ($item->ventas_sum_total ?? 0),
                        'Última Compra' => $fechaUltimaCompra,
                    ];
                }
            };

            return (new FastExcel($generadorDatos()))->download($filename);
        } catch (\Throwable $e) {
            Log::error('Error al generar reporte de clientes: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al generar el reporte, contacte a soporte.',
            ], 500);
        }
    }

    public function reporteUsuarios()
    {
        try {
            $usuarios = User::with('empleado.persona', 'empleado.cargo', 'empleado.area', 'roles', 'sede')->get();

            $data = $usuarios->map(function ($item) {
                return [
                    'ID'        => $item->id,
                    'Email'     => $item->email,
                    'Nombre'    => $item->empleado?->persona?->nombre ?? '',
                    'Apellidos' => $item->empleado?->persona?->apellidos ?? '',
                    'Documento' => $item->empleado?->persona?->documento_identidad ?? '',
                    'Cargo'     => $item->empleado?->cargo?->nombre ?? '',
                    'Área'      => $item->empleado?->area?->nombre ?? '',
                    'Sede'      => $item->sede?->nombre ?? '',
                    'Roles'     => $item->roles->pluck('nombre')->join(', '),
                    'Estado'    => (int) $item->estado === 1 ? 'Activo' : 'Inactivo',
                ];
            });

            $filename = 'reporte_usuarios_' . now()->format('Ymd_His') . '.xlsx';

            return (new FastExcel($data))->download($filename);
        } catch (\Throwable $e) {
            Log::error('Error al generar reporte: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al generar el reporte: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function reporteHorasExtras()
    {
        try {
            $horasExtras = HoraExtras::with('usuario.empleado.persona', 'usuario.empleado.cargo')->get();

            $data = $horasExtras->map(function ($item) {
                return [
                    'ID'               => $item->id,
                    'Email'            => $item->usuario?->email ?? '',
                    'Nombre'           => $item->usuario?->empleado?->persona?->nombre ?? '',
                    'Apellidos'        => $item->usuario?->empleado?->persona?->apellidos ?? '',
                    'Documento'        => $item->usuario?->empleado?->persona?->documento_identidad ?? '',
                    'Cargo'            => $item->usuario?->empleado?->cargo?->nombre ?? '',
                    'Horas trabajadas' => $item->horas_trabajadas,
                    'Pago total'       => $item->pagoTotal,
                    'Estado'           => (int) $item->estado === 1 ? 'Trabajado' : 'Pendiente',
                ];
            });

            $filename = 'reporte_horasExtras_' . now()->format('Ymd_His') . '.xlsx';

            return (new FastExcel($data))->download($filename);
        } catch (\Throwable $e) {
            Log::error('Error al generar reporte: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al generar el reporte: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function reporteVacaciones()
    {
        try {
            $vacaciones = Vacacione::with('usuario.empleado.persona', 'usuario.empleado.cargo')->get();

            $data = $vacaciones->map(function ($item) {
                return [
                    'ID'                => $item->id,
                    'Email'             => $item->usuario?->email ?? '',
                    'Nombre'            => $item->usuario?->empleado?->persona?->nombre ?? '',
                    'Apellidos'         => $item->usuario?->empleado?->persona?->apellidos ?? '',
                    'Documento'         => $item->usuario?->empleado?->persona?->documento_identidad ?? '',
                    'Cargo'             => $item->usuario?->empleado?->cargo?->nombre ?? '',
                    'Fecha Inicio'      => $item->fecha_inicio,
                    'Fecha Fin'         => $item->fecha_fin,
                    'Días total'        => $item->dias_totales,
                    'Días utilizados'   => $item->dias_utilizados,
                    'Días vendidos'     => $item->dias_vendidos,
                    'Estado pago/venta' => (int) $item->estado === 1 ? 'Vacaciones vendidas' : 'NO vendidas',
                    'Estado'            => (int) $item->estado === 1 ? 'Completado' : 'Pendiente',
                ];
            });

            $filename = 'reporte_vacaciones_' . now()->format('Ymd_His') . '.xlsx';

            return (new FastExcel($data))->download($filename);
        } catch (\Throwable $e) {
            Log::error('Error al generar reporte: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al generar el reporte: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function reporteAsistenciaHoy()
    {
        try {
            $hoy = Carbon::today();
            $asistencias = Asistencia::with('empleado')
                ->whereDate('fechaEntrada', $hoy)
                ->orderBy('horaEntrada', 'asc')
                ->get();

            $data = $asistencias->map(function ($item) {
                $nombre    = $item->empleado?->nombre ?? 'Desconocido';
                $apellidos = $item->empleado?->apellidos ?? '';

                return [
                    'ID Asistencia' => $item->id,
                    'DNI'           => $item->empleado?->documento_identidad ?? '-',
                    'Empleado'      => trim("$nombre $apellidos"),
                    'Fecha'         => $item->fechaEntrada,
                    'Hora Entrada'  => $item->horaEntrada,
                    'Hora Salida'   => $item->horaSalida ?? 'Sin Marcar',
                    'Estado'        => ucfirst($item->estadoAsistencia ?? 'N/A'),
                ];
            });

            $filename = 'reporte_asistencia_dia_' . now()->format('d-m-Y_His') . '.xlsx';

            return (new FastExcel($data))->download($filename);
        } catch (\Throwable $e) {
            Log::error('Error reporte asistencia: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al generar excel: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function reporteAsistenciaPersonalizada(Request $request)
    {
        try {
            $fechaInicio = $request->input('fecha_inicio');
            $fechaFin    = $request->input('fecha_fin');

            $query = Asistencia::with('empleado')
                ->orderBy('fechaEntrada', 'desc')
                ->orderBy('horaEntrada', 'asc');

            $textoArchivo = '';

            if ($fechaInicio && $fechaFin) {
                $query->whereBetween('fechaEntrada', [$fechaInicio, $fechaFin]);
                $textoArchivo = "del_{$fechaInicio}_al_{$fechaFin}";
            } elseif ($fechaInicio) {
                $query->where('fechaEntrada', '>=', $fechaInicio);
                $textoArchivo = "desde_{$fechaInicio}";
            } else {
                $query->whereDate('fechaEntrada', Carbon::today());
                $textoArchivo = 'dia_' . now()->format('d-m-Y');
            }

            $asistencias = $query->get();

            $data = $asistencias->map(function ($item) {
                $nombre    = $item->empleado?->nombres ?? $item->empleado?->nombre ?? 'Desconocido';
                $apellidos = $item->empleado?->apellidos ?? '';

                return [
                    'ID'           => $item->id,
                    'DNI'          => $item->empleado?->documento_identidad ?? '-',
                    'Empleado'     => trim("$nombre $apellidos"),
                    'Fecha'        => $item->fechaEntrada,
                    'Hora Entrada' => $item->horaEntrada,
                    'Hora Salida'  => $item->horaSalida ?? 'Sin Marcar',
                    'Estado'       => ucfirst($item->estadoAsistencia ?? 'N/A'),
                ];
            });

            $filename = "reporte_asistencia_{$textoArchivo}_" . now()->format('His') . '.xlsx';

            return (new FastExcel($data))->download($filename);
        } catch (\Throwable $e) {
            Log::error('Error reporte asistencia: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al generar excel: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function reporteNomina($periodo)
    {
        try {
            $nomina = Empleado::with(['persona', 'usuario', 'cargo', 'area', 'sede'])
                ->where('estado', 1)
                ->get();

            $data = $nomina->map(function ($item) use ($periodo) {
                return [
                    'ID'           => $item->id,
                    'Nombre'       => $item->persona?->nombre ?? '-',
                    'Apellidos'    => $item->persona?->apellidos ?? '-',
                    'Documento'    => $item->persona?->documento_identidad ?? '-',
                    'Cargo'        => $item->cargo?->nombre ?? '-',
                    'Área'         => $item->area?->nombre ?? '-',
                    'Sede'         => $item->sede?->nombre ?? '-',
                    'Salario Base' => $item->salario ?? 0,
                    'Periodo'      => $periodo,
                ];
            });

            $filename = "reporte_nomina_{$periodo}_" . now()->format('Ymd_His') . '.xlsx';

            return (new FastExcel($data))->download($filename);
        } catch (\Throwable $e) {
            Log::error('Error al generar reporte de nómina: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al generar el reporte de nómina: ' . $e->getMessage(),
            ], 500);
        }
    }
}