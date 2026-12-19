<?php

namespace App\Imports;

use App\Models\Almacen;
use App\Models\Inventario;
use App\Models\Kardex;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class AlmacenImport implements ToCollection, WithHeadingRow
{
    public array $resultados = [
        'subidos'      => [],
        'actualizados' => [],
        'no_subidos'   => [],
    ];

    protected bool $transferirInventario;
    protected bool $actualizarExistentes;
    protected string $modoActualizacion; // 'sumar' | 'reemplazar'
    protected ?int $idUsuario;

    public function __construct(
        bool $transferirInventario = false,
        bool $actualizarExistentes = false,
        string $modoActualizacion = 'sumar',
        ?int $idUsuario = null
    ) {
        $this->transferirInventario = $transferirInventario;
        $this->actualizarExistentes = $actualizarExistentes;
        $this->modoActualizacion    = $modoActualizacion;
        $this->idUsuario            = $idUsuario ?? auth()->id();
    }

    public function collection(Collection $rows)
    {
        $procesadosEnArchivo = [];

        foreach ($rows as $row) {
            if (empty($row['nombre'])) {
                continue;
            }

            $nombreExcel       = trim($row['nombre']);
            $laboratorioExcel  = !empty($row['laboratorio']) ? trim($row['laboratorio']) : 'N/A';
            $presentacionExcel = !empty($row['presentacion']) ? trim($row['presentacion']) : 'N/A';
            $marcaExcel        = !empty($row['marca']) ? trim($row['marca']) : 'N/A';
            $loteExcel         = !empty($row['lote']) ? trim((string) $row['lote']) : null;

            // Precio flexible ('precio', 'precioUnit', 'precio_unit')
            $precioRaw = $row['precio'] ?? $row['preciounit'] ?? $row['precio_unit'] ?? 0;
            $precioLimpio = floatval(preg_replace('/[^0-9.]/', '', str_replace(',', '.', (string) $precioRaw)));

            // Cantidad/stock flexible ('cantidad' o 'stock')
            $cantidadRaw = $row['cantidad'] ?? $row['stock'] ?? 0;
            $cantidadLimpia = max(0, intval($cantidadRaw));

            // Evitar filas repetidas dentro del mismo archivo
            $huellaFila = strtolower($nombreExcel . '|' . $laboratorioExcel . '|' . $presentacionExcel . '|' . $marcaExcel);

            if (in_array($huellaFila, $procesadosEnArchivo)) {
                $this->resultados['no_subidos'][] = [
                    'nombre'       => $nombreExcel,
                    'laboratorio'  => $laboratorioExcel,
                    'presentacion' => $presentacionExcel,
                    'motivo'       => 'Fila repetida dentro del mismo archivo'
                ];
                continue;
            }

            // Buscar coincidencia en Almacén
            $almacenExistente = Almacen::whereRaw('LOWER(TRIM(nombre)) = ?', [strtolower($nombreExcel)])
                ->whereRaw('LOWER(TRIM(COALESCE(NULLIF(laboratorio, ""), "N/A"))) = ?', [strtolower($laboratorioExcel)])
                ->whereRaw('LOWER(TRIM(COALESCE(NULLIF(presentacion, ""), "N/A"))) = ?', [strtolower($presentacionExcel)])
                ->whereRaw('LOWER(TRIM(COALESCE(NULLIF(marca, ""), "N/A"))) = ?', [strtolower($marcaExcel)])
                ->first();

            if ($almacenExistente) {
                if (!$this->actualizarExistentes) {
                    $this->resultados['no_subidos'][] = [
                        'nombre'       => $nombreExcel,
                        'laboratorio'  => $laboratorioExcel,
                        'presentacion' => $presentacionExcel,
                        'motivo'       => 'Ya existe (activa "Actualizar" para modificarlo)'
                    ];
                    continue;
                }

                $procesadosEnArchivo[] = $huellaFila;

                // Proteger precio: solo actualizar si viene un monto > 0
                if ($precioLimpio > 0) {
                    $almacenExistente->precioUnit = $precioLimpio;
                }
                if ($loteExcel !== null) {
                    $almacenExistente->lote = $loteExcel;
                }

                $precioFinal = $precioLimpio > 0 ? $precioLimpio : floatval($almacenExistente->precioUnit);

                if ($this->transferirInventario) {
                    $almacenExistente->save();

                    [$stockAnterior, $stockNuevo] = $this->sincronizarInventario(
                        $almacenExistente->codigoProd,
                        $nombreExcel,
                        $laboratorioExcel,
                        $presentacionExcel,
                        $marcaExcel,
                        $precioFinal,
                        $cantidadLimpia
                    );

                    // Registrar en Kardex el ingreso y salida inmediata hacia Inventario
                    $stockAlmacenActual = intval($almacenExistente->cantidad ?? 0);
                    $cantidadTransferida = $this->modoActualizacion === 'reemplazar'
                        ? max(0, $stockNuevo - $stockAnterior)
                        : $cantidadLimpia;

                    if ($cantidadTransferida > 0) {
                        $this->registrarKardex(
                            $almacenExistente->id,
                            $cantidadTransferida,
                            'entrada',
                            'Ingreso por importación masiva (Reposición a Ventas)',
                            $stockAlmacenActual,
                            $stockAlmacenActual + $cantidadTransferida
                        );

                        $this->registrarKardex(
                            $almacenExistente->id,
                            $cantidadTransferida,
                            'salida',
                            'Transferencia directa a Inventario / Ventas (Importación masiva)',
                            $stockAlmacenActual + $cantidadTransferida,
                            $stockAlmacenActual
                        );
                    }

                    $destino = 'Ventas';
                } else {
                    $stockAnterior = intval($almacenExistente->cantidad ?? 0);
                    $stockNuevo = $this->modoActualizacion === 'reemplazar'
                        ? $cantidadLimpia
                        : ($stockAnterior + $cantidadLimpia);

                    $almacenExistente->cantidad = $stockNuevo;
                    $almacenExistente->save();

                    // Registrar en Kardex según el modo de actualización
                    $diferencia = $stockNuevo - $stockAnterior;

                    if ($diferencia > 0) {
                        $desc = $this->modoActualizacion === 'reemplazar'
                            ? 'Ajuste de stock por reemplazo en Almacén (Importación masiva)'
                            : 'Reposición de stock en Almacén (Importación masiva)';

                        $this->registrarKardex(
                            $almacenExistente->id,
                            $diferencia,
                            'entrada',
                            $desc,
                            $stockAnterior,
                            $stockNuevo
                        );
                    } elseif ($diferencia < 0) {
                        $this->registrarKardex(
                            $almacenExistente->id,
                            abs($diferencia),
                            'salida',
                            'Ajuste de stock por reemplazo en Almacén (Importación masiva)',
                            $stockAnterior,
                            $stockNuevo
                        );
                    }

                    $destino = 'Almacén';
                }

                $this->resultados['actualizados'][] = [
                    'nombre'         => $nombreExcel,
                    'laboratorio'    => $laboratorioExcel,
                    'presentacion'   => $presentacionExcel,
                    'marca'          => $marcaExcel,
                    'stock_anterior' => $stockAnterior,
                    'stock_nuevo'    => $stockNuevo,
                    'destino'        => $destino,
                    'codigo'         => $almacenExistente->codigoProd,
                ];
            } else {
                // Producto nuevo
                $procesadosEnArchivo[] = $huellaFila;

                $cantidadAlmacen = $this->transferirInventario ? 0 : $cantidadLimpia;

                $datosCrear = [
                    'codigoProd'   => 'TEMP',
                    'nombre'       => $nombreExcel,
                    'laboratorio'  => $laboratorioExcel,
                    'presentacion' => $presentacionExcel,
                    'marca'        => $marcaExcel,
                    'precioUnit'   => $precioLimpio,
                    'cantidad'     => $cantidadAlmacen,
                    'estado'       => '1',
                ];

                if ($loteExcel !== null) {
                    $datosCrear['lote'] = $loteExcel;
                }

                $nuevoAlmacen = Almacen::create($datosCrear);

                $codigoGenerado = 'PROD-' . str_pad($nuevoAlmacen->id, 5, '0', STR_PAD_LEFT);
                $nuevoAlmacen->update(['codigoProd' => $codigoGenerado]);

                if ($this->transferirInventario) {
                    [$stockAnterior, $stockNuevo] = $this->sincronizarInventario(
                        $codigoGenerado,
                        $nombreExcel,
                        $laboratorioExcel,
                        $presentacionExcel,
                        $marcaExcel,
                        $precioLimpio,
                        $cantidadLimpia
                    );

                    // Kardex: Entrada inicial + Salida inmediata a Inventario
                    if ($cantidadLimpia > 0) {
                        $this->registrarKardex(
                            $nuevoAlmacen->id,
                            $cantidadLimpia,
                            'entrada',
                            'Ingreso por importación masiva (Nuevo producto)',
                            0,
                            $cantidadLimpia
                        );

                        $this->registrarKardex(
                            $nuevoAlmacen->id,
                            $cantidadLimpia,
                            'salida',
                            'Transferencia directa a Inventario / Ventas (Importación masiva)',
                            $cantidadLimpia,
                            0
                        );
                    }

                    $destino = 'Ventas';
                } else {
                    $stockAnterior = 0;
                    $stockNuevo    = $cantidadLimpia;
                    $destino       = 'Almacén';

                    // Kardex: Nuevo ingreso que permanece en Almacén
                    if ($cantidadLimpia > 0) {
                        $this->registrarKardex(
                            $nuevoAlmacen->id,
                            $cantidadLimpia,
                            'entrada',
                            'Nuevo ingreso a Almacén (Importación masiva)',
                            0,
                            $cantidadLimpia
                        );
                    }
                }

                $this->resultados['subidos'][] = [
                    'nombre'         => $nombreExcel,
                    'laboratorio'    => $laboratorioExcel,
                    'presentacion'   => $presentacionExcel,
                    'marca'          => $marcaExcel,
                    'stock_anterior' => $stockAnterior,
                    'stock_nuevo'    => $stockNuevo,
                    'destino'        => $destino,
                    'codigo'         => $codigoGenerado,
                ];
            }
        }
    }

    /**
     * Registra un movimiento en la tabla Kardex
     */
    private function registrarKardex(
        int $idProducto,
        int $cantidad,
        string $tipoMovimiento,
        string $descripcion,
        int $stockAnterior,
        int $stockActual
    ): void {
        if ($cantidad <= 0) {
            return;
        }

        $kardex = new Kardex();
        $kardex->idProducto       = $idProducto;
        $kardex->idUsuario        = $this->idUsuario;
        $kardex->cantidad         = $cantidad;
        $kardex->tipo_movimiento  = $tipoMovimiento;
        $kardex->descripcion      = $descripcion;
        $kardex->stock_anterior   = $stockAnterior;
        $kardex->stock_actual     = $stockActual;
        $kardex->fecha_movimiento = now();
        $kardex->documento        = null;
        $kardex->save();
    }

    /**
     * Crea o actualiza el stock en Inventario y retorna [stockAnterior, stockNuevo]
     */
    private function sincronizarInventario(
        string $codigoProd,
        string $nombre,
        string $laboratorio,
        string $presentacion,
        string $marca,
        float $precio,
        int $cantidad
    ): array {
        $inventarioExistente = Inventario::where('codigoProd', $codigoProd)
            ->orWhere(function ($query) use ($nombre, $laboratorio, $presentacion, $marca) {
                $query->whereRaw('LOWER(TRIM(nombre)) = ?', [strtolower($nombre)])
                    ->whereRaw('LOWER(TRIM(COALESCE(NULLIF(laboratorio, ""), "N/A"))) = ?', [strtolower($laboratorio)])
                    ->whereRaw('LOWER(TRIM(COALESCE(NULLIF(presentacion, ""), "N/A"))) = ?', [strtolower($presentacion)])
                    ->whereRaw('LOWER(TRIM(COALESCE(NULLIF(marca, ""), "N/A"))) = ?', [strtolower($marca)]);
            })
            ->first();

        if (!$inventarioExistente) {
            Inventario::create([
                'codigoProd'   => $codigoProd,
                'nombre'       => $nombre,
                'laboratorio'  => $laboratorio,
                'presentacion' => $presentacion,
                'marca'        => $marca,
                'precio'       => $precio,
                'stock'        => $cantidad,
                'estado'       => '1',
            ]);

            return [0, $cantidad];
        }

        $stockAnterior = intval($inventarioExistente->stock ?? 0);
        $stockNuevo = $this->modoActualizacion === 'reemplazar'
            ? $cantidad
            : ($stockAnterior + $cantidad);

        if ($precio > 0) {
            $inventarioExistente->precio = $precio;
        }
        $inventarioExistente->stock = $stockNuevo;
        $inventarioExistente->save();

        return [$stockAnterior, $stockNuevo];
    }
}
