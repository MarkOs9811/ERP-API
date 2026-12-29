<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdelantoSueldo;
use App\Models\AjustesPlanilla;
use App\Models\Asistencia;
use App\Models\Bonificacione;
use App\Models\CuentasContables;
use App\Models\Deduccione;
use App\Models\Departamento;
use App\Models\DetalleLibro;
use App\Models\Distrito;
use App\Models\Empleado;
use App\Models\EmpleadoBonificacione;
use App\Models\EmpleadoDeduccione;
use App\Models\HoraExtras;
use App\Models\LibroDiario;
use App\Models\Pago;
use App\Models\PeriodoNomina;
use App\Models\Persona;
use App\Models\Provincia;
use App\Models\TipoContrato;
use App\Models\User;
use App\Models\Vacacione;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class PlanillaController extends Controller
{
   public function registroPlanillaEmpleado(Request $request)
    {
        $validator = Validator::make($request->all(), [
            // Datos personales
            'nombre' => 'required|string|max:255',
            'apellidos' => 'required|string|max:255',
            'tipo_documento' => 'required|string|in:DNI,Carnet De Extranjeria',
            'num_documento' => 'required|numeric|unique:personas,documento_identidad|digits_between:8,10',
            'telefono' => 'required|numeric|unique:personas,telefono',
            'correo' => 'required|email|unique:personas,correo',
            'direccion' => 'required|string|max:255',
            'fecha_nacimiento' => 'required|date|before_or_equal:-18 years',

            // Ubicación
            'departamento' => 'required|integer|exists:departamentos,id',
            'provincia' => 'required|integer|exists:provincias,id',
            'distrito' => 'required|integer|exists:distritos,id',

            // Contrato
            'contrato' => 'required|integer|exists:tipo_contratos,id',
            'fecha_contrato' => 'required|date',
            'fecha_fin_contrato' => 'required|date|after_or_equal:fecha_contrato',

            // Datos laborales
            'area' => 'required|integer|exists:areas,id',
            'cargo' => 'required|integer|exists:cargos,id',
            'horario' => 'required|exists:horarios,id',
            'salario' => 'required|numeric|min:1025|regex:/^\d+(\.\d{1,2})?$/',

            // Beneficios
            'deducciones' => 'nullable|array',
            'deducciones.*' => 'integer|exists:deducciones,id',
            'bonificaciones' => 'nullable|array',
            'bonificaciones.*' => 'integer|exists:bonificaciones,id',

            'fotoPerfil' => [
                'required',
                'image',
                'mimes:jpeg,png,jpg',
                'max:2048',
            ],
        ]);

        if ($validator->fails()) {
            Log::error('Validación fallida', ['errors' => $validator->errors()]);
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $userAuth = Auth::user();
        $idEmpresa = $userAuth?->idEmpresa;
        $idSede = $userAuth?->idSede;

        if (!$idEmpresa) {
            return response()->json([
                'success' => false,
                'message' => 'El usuario autenticado no tiene una empresa asignada (idEmpresa).',
            ], 422);
        }

        $path = null;
        $pdfPathDB = null;
        $pdfSubido = false;

        DB::beginTransaction();

        try {
            // Guardar imagen en S3 (R2)
            $path = $request->file('fotoPerfil')->store('fotos', 's3');

            // Crear persona
            $persona = Persona::create([
                'idEmpresa' => $idEmpresa,
                'idDistrito' => $request->input('distrito'),
                'nombre' => $request->input('nombre'),
                'apellidos' => $request->input('apellidos'),
                'fecha_nacimiento' => $request->input('fecha_nacimiento'),
                'tipo_documento' => $request->input('tipo_documento'),
                'documento_identidad' => $request->input('num_documento'),
                'direccion' => $request->input('direccion'),
                'telefono' => $request->input('telefono'),
                'correo' => $request->input('correo'),
                'estado' => 1,
            ]);

            // Definir nombre y ruta corta del archivo PDF
            $pdfFileName = 'contrato_' . $request->input('num_documento') . '_' . time() . '.pdf';
            $pdfPathDB = 'contratos/' . $pdfFileName;

            // Crear empleado
            $empleadoData = [
                'idEmpresa' => $idEmpresa,
                'idPersona' => $persona->id,
                'idArea' => $request->input('area'),
                'idCargo' => $request->input('cargo'),
                'idHorario' => $request->input('horario'),
                'idContrato' => $request->input('contrato'),
                'fecha_contrato' => $request->input('fecha_contrato'),
                'fecha_fin_contrato' => $request->input('fecha_fin_contrato'),
                'salario' => $request->input('salario'),
                'docContrato' => $pdfPathDB,
                'estado' => 1,
            ];
            if ($idSede) {
                $empleadoData['idSede'] = $idSede;
            }
            $empleado = Empleado::create($empleadoData);

            // Generar y guardar el PDF directamente en Cloudflare R2
            $dataPdf = [
                'nombre_completo' => $request->input('nombre') . ' ' . $request->input('apellidos'),
                'tipo_documento' => $request->input('tipo_documento'),
                'num_documento' => $request->input('num_documento'),
                'direccion' => $request->input('direccion'),
                'salario' => $request->input('salario'),
                'fecha_inicio' => $request->input('fecha_contrato'),
                'fecha_fin' => $request->input('fecha_fin_contrato'),
            ];

            $pdf = Pdf::loadView('contrato', $dataPdf);
            Storage::disk('s3')->put($pdfPathDB, $pdf->output());
            $pdfSubido = true;

            // Registrar deducciones y bonificaciones
            foreach ($request->input('deducciones') ?? [] as $deduccion) {
                EmpleadoDeduccione::create([
                    'idEmpresa' => $idEmpresa,
                    'idEmpleado' => $empleado->id,
                    'idDeduccion' => $deduccion,
                ]);
            }

            foreach ($request->input('bonificaciones') ?? [] as $bonificacion) {
                EmpleadoBonificacione::create([
                    'idEmpresa' => $idEmpresa, // Quítalo si la tabla no tiene esta columna
                    'idEmpleado' => $empleado->id,
                    'idBonificaciones' => $bonificacion,
                ]);
            }

            // Crear usuario
            $userData = [
                'idEmpresa' => $idEmpresa,
                'idEmpleado' => $empleado->id,
                'email' => $request->input('correo'),
                'password' => Hash::make('123'),
                'estadoIncidencia' => 'libre',
                'estado' => 1,
                'fotoPerfil' => $path,
            ];
            if ($idSede) {
                $userData['idSede'] = $idSede;
            }
            $user = User::create($userData);

            
            // Obtener roles asociados al cargo
            $roles = DB::table('cargo_roles')->where('idCargo', $request->input('cargo'))->pluck('idRole');

            foreach ($roles as $roleId) {
                $roleUser = DB::table('role_users')->insertGetId([
                    'idUsuarios' => $user->id,
                    'idRole' => $roleId,
                ]);
                Log::info('Role asignado a usuario', ['role_user_id' => $roleUser]);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Empleado registrado exitosamente',
                'pdf_url' => Storage::disk('s3')->url($pdfPathDB),
            ], 200);
        } catch (\Throwable $e) {
            DB::rollBack();

            // Limpiar archivos subidos a R2 si falló el registro en BD
            try {
                if ($path) {
                    Storage::disk('s3')->delete($path);
                }
                if ($pdfSubido && $pdfPathDB) {
                    Storage::disk('s3')->delete($pdfPathDB);
                }
            } catch (\Throwable $cleanupError) {
                Log::warning('No se pudieron limpiar archivos de R2 tras rollback', [
                    'error' => $cleanupError->getMessage(),
                ]);
            }

            Log::error('Error en el proceso de registro', ['exception' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'errors' => ['exception' => [$e->getMessage()]],
            ], 500);
        }
    }

    public function getPlanilla(Request $request)
    {
        try {
            $userAuth = Auth::user();

            if (!$userAuth) {
                return response()->json(['success' => false, 'message' => 'No autenticado.'], 401);
            }

            $parametroPeriodo = $request->query('periodo'); // Formato esperado: "YYYY-MM"
            $periodoConsulta = null;

            if ($parametroPeriodo) {
                $year = (int) substr($parametroPeriodo, 0, 4);
                $month = (int) substr($parametroPeriodo, 5, 2);

                $fechaReferencia = Carbon::createFromDate($year, $month, 15)->format('Y-m-d');

                $periodoConsulta = PeriodoNomina::where('idEmpresa', $userAuth->idEmpresa)
                    ->where('idSede', $userAuth->idSede)
                    ->whereDate('fecha_inicio', '<=', $fechaReferencia)
                    ->whereDate('fecha_fin', '>=', $fechaReferencia)
                    ->first();
            } else {
                $periodoConsulta = PeriodoNomina::where('idEmpresa', $userAuth->idEmpresa)
                    ->where('idSede', $userAuth->idSede)
                    ->whereIn('estado', [1, 2])
                    ->orderBy('id', 'desc')
                    ->first();
            }

            if (!$periodoConsulta) {
                return response()->json([
                    'success' => true,
                    'data' => [
                        'resumen' => [
                            'totalEmpleados' => 0,
                            'totalPagar' => 0,
                            'estado' => 'SIN DATOS',
                        ],
                        'detalles' => [],
                    ],
                    'message' => 'No se encontraron registros para el periodo solicitado.',
                ], 200);
            }

            $usuarios = User::with([
                'empleado.persona',
                'empleado.cargo',
                'empleado.area',
                'empleado.contrato',
                'empleado.pagos' => function ($q) use ($periodoConsulta) {
                    $q->where('idPeriodo', $periodoConsulta->id);
                },
                'empleado.asistencias' => function ($q) use ($periodoConsulta) {
                    $q->where('idPeriodo', $periodoConsulta->id);
                },
            ])
                ->where('idEmpresa', $userAuth->idEmpresa)
                ->where('idSede', $userAuth->idSede)
                ->whereHas('empleado', function ($q) {
                    $q->where('estado', 1);
                })
                ->get();

            $detalles = [];
            $totalPagarMes = 0;
            $empleadosEnPlanilla = 0;

            foreach ($usuarios as $user) {
                $empleado = $user->empleado;
                if (!$empleado) {
                    continue;
                }

                $pago = $empleado->pagos->first();

                // CASO A: EL PERIODO YA FUE PAGADO (Histórico)
                if ((int) $periodoConsulta->estado === 3 && !$pago) {
                    continue;
                }

                // CASO B: EL PERIODO ESTÁ ABIERTO (Proyección)
                if ((int) $periodoConsulta->estado < 3) {
                    $fechaInicio = !empty($empleado->contrato?->fecha_inicio)
                        ? Carbon::parse($empleado->contrato->fecha_inicio)
                        : (!empty($empleado->fecha_contrato)
                            ? Carbon::parse($empleado->fecha_contrato)
                            : Carbon::parse($user->created_at));
                    $fechaFinPeriodo = Carbon::parse($periodoConsulta->fecha_fin);

                    if ($fechaInicio->gt($fechaFinPeriodo)) {
                        continue;
                    }
                }

                $montoBonificaciones = $pago ? floatval($pago->bonificaciones) : 0;
                $montoHorasExtras = $pago ? floatval($pago->horas_extras) : 0;
                $totalBonos = $montoBonificaciones + $montoHorasExtras;

                $montoDeducciones = $pago ? floatval($pago->deducciones) : 0;
                $montoAdelantos = $pago ? floatval($pago->adelantoSueldo) : 0;
                $totalDescuentos = $montoDeducciones + $montoAdelantos;

                $sueldoBase = $pago ? floatval($pago->salario_base) : floatval($empleado->salario ?? 0);
                $netoPagar = $pago ? floatval($pago->salario_neto) : ($sueldoBase + $totalBonos - $totalDescuentos);

                $estadoEmpleado = $pago ? 'PAGADO' : 'PENDIENTE';

                $totalPagarMes += $netoPagar;
                $empleadosEnPlanilla++;

                $detalles[] = [
                    'id' => $user->id,
                    'nombre_completo' => trim(($empleado->persona?->nombre ?? '') . ' ' . ($empleado->persona?->apellidos ?? '')),
                    'cargo' => $empleado->cargo?->nombre ?? 'Sin cargo',
                    'sueldo_base' => $sueldoBase,
                    'total_bonificaciones' => $totalBonos,
                    'total_descuentos' => $totalDescuentos,
                    'neto_pagar' => $netoPagar,
                    'estado_pago' => $estadoEmpleado,
                    'dias_trabajados' => $empleado->asistencias->count(),
                ];
            }

            $estadoTexto = 'PENDIENTE';
            if ((int) $periodoConsulta->estado === 3) {
                $estadoTexto = 'PAGADO';
            } elseif ((int) $periodoConsulta->estado === 2) {
                $estadoTexto = 'EN VALIDACIÓN';
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'resumen' => [
                        'totalEmpleados' => $empleadosEnPlanilla,
                        'totalPagar' => round($totalPagarMes, 2),
                        'estado' => $estadoTexto,
                        'periodo_id' => $periodoConsulta->id,
                    ],
                    'detalles' => $detalles,
                ],
                'message' => 'Datos obtenidos correctamente.',
            ], 200);
        } catch (\Throwable $e) {
            Log::error('getPlanilla Error: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Error interno.'], 500);
        }
    }

    public function getEmpleadoPerfil($idEmpleado)
    {
        try {
            $usuario = User::with(
                'empleado.persona',
                'empleado.cargo',
                'empleado.area',
                'empleado.pagos',
                'empleado.contrato',
                'empleado.horario',
                'empleado.asistencias'
            )->find($idEmpleado);

            if (!$usuario || !$usuario->empleado) {
                return response()->json(['success' => false, 'message' => 'Empleado no encontrado'], 404);
            }

            $empleado = $usuario->empleado;
            $ultimoPago = $empleado->pagos->sortByDesc('fecha_pago')->first();

            $montoUltimaBonificacion = $ultimoPago ? $ultimoPago->bonificaciones : 0;
            $montoUltimaDeduccion = $ultimoPago ? $ultimoPago->deducciones : 0;
            $sueldoNeto = $ultimoPago ? $ultimoPago->salario_neto : 0;
            $sueldoBase = $ultimoPago ? $ultimoPago->salario_base : 0;

            $diasTrabajados = $empleado->asistencias
                ->filter(fn ($a) => $a->fechaEntrada && Carbon::parse($a->fechaEntrada)->isSameMonth(now()))
                ->count();

            $porcentajeDiasTrabajados = min(100, ($diasTrabajados / 30) * 100);

            $vacaciones = Vacacione::where('idUsuario', $usuario->id)
                ->whereYear('fecha_inicio', Carbon::now()->year)
                ->get();

            $listaBonificacionesConfig = $empleado->bonificaciones()->where('estado', 1)->get();
            $listaDeduccionesConfig = $empleado->deducciones()->where('estado', 1)->get();

            $data = [
                'usuario' => $usuario,
                'dias_trabajados' => $diasTrabajados,
                'porcentaje_dias_trabajados' => $porcentajeDiasTrabajados,
                'vacacionesContados' => $vacaciones,
                'totalBonificaciones' => $montoUltimaBonificacion,
                'totalDeducciones' => $montoUltimaDeduccion,
                'bonificaciones' => $listaBonificacionesConfig,
                'deducciones' => $listaDeduccionesConfig,
                'sueldoBase' => $sueldoBase,
                'sueldoNeto' => $sueldoNeto,
            ];

            return response()->json(['success' => true, 'data' => $data], 200);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'error: ' . $e->getMessage()], 500);
        }
    }

    public function getTipoContrato()
    {
        try {
            $contratos = TipoContrato::where('estado', 1)->get();
            return response()->json(['success' => true, 'data' => $contratos], 200);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'error: ' . $e->getMessage()], 500);
        }
    }

    public function getBonificaciones()
    {
        try {
            $bonificacion = Bonificacione::where('estado', 1)->get();
            return response()->json(['success' => true, 'data' => $bonificacion], 200);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'error: ' . $e->getMessage()], 500);
        }
    }

    public function getDeducciones()
    {
        try {
            $deducciones = Deduccione::where('estado', 1)->get();
            return response()->json(['success' => true, 'data' => $deducciones], 200);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'error: ' . $e->getMessage()], 500);
        }
    }

    public function getDepartamento()
    {
        try {
            $departamento = Departamento::where('estado', 1)->get();
            return response()->json(['success' => true, 'data' => $departamento], 200);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'error: ' . $e->getMessage()], 500);
        }
    }

    public function getProvincia($idDepartamento)
    {
        try {
            $provincias = Provincia::where('estado', 1)->where('idDepartamento', $idDepartamento)->get();
            return response()->json(['success' => true, 'data' => $provincias], 200);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'error: ' . $e->getMessage()], 500);
        }
    }

    public function getDistrito($idProvincia)
    {
        try {
            $distritos = Distrito::where('estado', 1)->where('idProvincia', $idProvincia)->get();
            return response()->json(['success' => true, 'data' => $distritos], 200);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'error: ' . $e->getMessage()], 500);
        }
    }

    public function getHorasExtras()
    {
        try {
            $horasExtras = HoraExtras::with('usuario.empleado.persona')->get();
            return response()->json(['success' => true, 'data' => $horasExtras], 200);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'error: ' . $e->getMessage()], 500);
        }
    }

    public function storeHorasExtras(Request $request)
    {
        try {
            // Acepta tanto array de objetos [{id: 1}] como array de IDs [1]
            $usuarios = collect($request->input('empleados', []))
                ->map(fn ($item) => is_array($item) ? ($item['id'] ?? null) : $item)
                ->filter(fn ($id) => !is_null($id) && $id !== '')
                ->values()
                ->toArray();

            $request->merge(['empleados' => $usuarios]);

            $validator = Validator::make($request->all(), [
                'empleados' => 'required|array|min:1',
                'empleados.*' => 'required|exists:users,id',
                'fecha' => 'required|date',
                'horas_trabajadas' => 'required|numeric|min:1',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Errores de validación',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $fecha = $request->fecha;
            $horasTrabajadas = $request->horas_trabajadas;
            $fechaCarbon = Carbon::parse($fecha);

            $resultados = [];

            foreach ($request->empleados as $usuario_id) {
                try {
                    $fecha_repetida = HoraExtras::where('idUsuario', $usuario_id)
                        ->where('fecha', $fecha)
                        ->exists();

                    if ($fecha_repetida) {
                        Log::warning('Horas extras ya registradas para la fecha', ['usuario_id' => $usuario_id, 'fecha' => $fecha]);
                        $resultados[] = [
                            'usuario_id' => $usuario_id,
                            'success' => false,
                            'message' => 'El usuario ya tiene registrada una hora extra para la fecha indicada.',
                        ];
                        continue;
                    }

                    $horas_en_el_mes = HoraExtras::where('idUsuario', $usuario_id)
                        ->whereYear('fecha', $fechaCarbon->year)
                        ->whereMonth('fecha', $fechaCarbon->month)
                        ->sum('horas_trabajadas');

                    Log::info('Horas acumuladas en el mes', ['usuario_id' => $usuario_id, 'horas_en_el_mes' => $horas_en_el_mes]);

                    if ($horas_en_el_mes + $horasTrabajadas > 6) {
                        Log::warning('Límite de horas extras excedido', ['usuario_id' => $usuario_id, 'horas_en_el_mes' => $horas_en_el_mes, 'horas_trabajadas' => $horasTrabajadas]);
                        $resultados[] = [
                            'usuario_id' => $usuario_id,
                            'success' => false,
                            'message' => 'El usuario no puede tener más de 6 horas extras en el presente mes.',
                        ];
                        continue;
                    }

                    $usuario = User::with('empleado.cargo')->find($usuario_id);
                    if (!$usuario || !$usuario->empleado || !$usuario->empleado->cargo) {
                        $resultados[] = [
                            'usuario_id' => $usuario_id,
                            'success' => false,
                            'message' => 'El usuario no tiene empleado o cargo configurado.',
                        ];
                        continue;
                    }

                    $pagoPorHora = $usuario->empleado->cargo->pagoPorHoras;
                    Log::info('Información del usuario obtenida', ['usuario_id' => $usuario_id, 'pagoPorHora' => $pagoPorHora]);

                    $estado = $fechaCarbon->isBefore(Carbon::today()) ? 1 : 0;

                    if ($horasTrabajadas <= 2) {
                        $totalPagoHorasExtras = $horasTrabajadas * ($pagoPorHora * 1.25);
                    } else {
                        $totalPagoHorasExtras = (2 * ($pagoPorHora * 1.25)) + (($horasTrabajadas - 2) * ($pagoPorHora * 1.35));
                    }
                    Log::info('Pago total calculado', ['usuario_id' => $usuario_id, 'totalPagoHorasExtras' => $totalPagoHorasExtras]);

                    $horasExtra = new HoraExtras();
                    $horasExtra->idUsuario = $usuario_id;
                    $horasExtra->idSede = auth()->user()?->idSede;
                    $horasExtra->fecha = $fecha;
                    $horasExtra->horas_trabajadas = $horasTrabajadas;
                    $horasExtra->pagoTotal = $totalPagoHorasExtras;
                    $horasExtra->estado = $estado;
                    $horasExtra->save();

                    Log::info('Horas extras registradas', ['usuario_id' => $usuario_id, 'horasExtra' => $horasExtra]);

                    $resultados[] = [
                        'usuario_id' => $usuario_id,
                        'success' => true,
                        'message' => 'Horas extras agregadas correctamente.',
                    ];
                } catch (\Throwable $e) {
                    Log::error('Error al procesar horas extras', ['usuario_id' => $usuario_id, 'error' => $e->getMessage()]);
                    $resultados[] = [
                        'usuario_id' => $usuario_id,
                        'success' => false,
                        'message' => 'Error al crear la hora extra: ' . $e->getMessage(),
                    ];
                }
            }

            if (count($resultados) === 1) {
                return response()->json($resultados[0], $resultados[0]['success'] ? 200 : 422);
            }

            return response()->json([
                'success' => true,
                'resultados' => $resultados,
            ], 200);
        } catch (\Throwable $e) {
            Log::error('Error inesperado en el método storeHorasExtras', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Ocurrió un error inesperado al procesar las horas extras.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function upDateHorasExtras(Request $request, $id)
    {
        $datosValidados = $request->validate([
            'fecha' => 'required|date',
            'horas_trabajadas' => 'required|numeric|min:1',
        ]);

        try {
            $horasExtra = HoraExtras::find($id);

            if (!$horasExtra) {
                return response()->json([
                    'success' => false,
                    'message' => 'El registro de horas extras no fue encontrado.',
                ], 404);
            }

            $fecha = $datosValidados['fecha'];
            $horasTrabajadas = $datosValidados['horas_trabajadas'];
            $usuario_id = $horasExtra->idUsuario;

            $fecha_repetida = HoraExtras::where('idUsuario', $usuario_id)
                ->where('fecha', $fecha)
                ->where('id', '!=', $id)
                ->exists();

            if ($fecha_repetida) {
                return response()->json([
                    'success' => false,
                    'message' => 'El usuario ya tiene registrada una hora extra para la fecha indicada.',
                ], 422);
            }

            $mes_a_validar = Carbon::parse($fecha);

            $horas_en_el_mes = HoraExtras::where('idUsuario', $usuario_id)
                ->whereYear('fecha', $mes_a_validar->year)
                ->whereMonth('fecha', $mes_a_validar->month)
                ->where('id', '!=', $id)
                ->sum('horas_trabajadas');

            if (($horas_en_el_mes + $horasTrabajadas) > 6) {
                return response()->json([
                    'success' => false,
                    'message' => 'El usuario no puede tener más de 6 horas extras en el presente mes.',
                ], 422);
            }

            $usuario = User::with('empleado.cargo')->find($usuario_id);

            if (!$usuario || !$usuario->empleado || !$usuario->empleado->cargo) {
                return response()->json([
                    'success' => false,
                    'message' => 'No se pudo encontrar la información del empleado o su cargo.',
                ], 404);
            }

            $pagoPorHora = $usuario->empleado->cargo->pagoPorHoras;

            if ($horasTrabajadas <= 2) {
                $totalPagoHorasExtras = $horasTrabajadas * ($pagoPorHora * 1.25);
            } else {
                $totalPagoHorasExtras = (2 * ($pagoPorHora * 1.25)) + (($horasTrabajadas - 2) * ($pagoPorHora * 1.35));
            }

            $estado = Carbon::parse($fecha)->isBefore(Carbon::today()) ? 1 : 0;

            $horasExtra->fecha = $fecha;
            $horasExtra->horas_trabajadas = $horasTrabajadas;
            $horasExtra->pagoTotal = $totalPagoHorasExtras;
            $horasExtra->estado = $estado;
            $horasExtra->save();

            Log::info('Horas extras actualizadas correctamente', ['horasExtra_id' => $id]);

            return response()->json([
                'success' => true,
                'message' => 'Horas extras actualizadas correctamente.',
                'data' => $horasExtra,
            ], 200);
        } catch (\Throwable $e) {
            Log::error('Error inesperado en el método update HorasExtras', ['error' => $e->getMessage(), 'id' => $id]);
            return response()->json([
                'success' => false,
                'message' => 'Ocurrió un error inesperado al actualizar las horas extras.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function deleteHorasExtras($id)
    {
        try {
            $horasExtras = HoraExtras::where('estado', 0)->findOrFail($id);
            $horasExtras->delete();
            return response()->json(['success' => true, 'message' => 'Se eliminó correctamente'], 200);
        } catch (ModelNotFoundException $e) {
            return response()->json(['success' => false, 'message' => 'No se encontró un registro pendiente'], 404);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Error: ' . $e->getMessage()], 500);
        }
    }

    public function getAdelandoSueldo()
    {
        try {
            $adelandoSueldos = AdelantoSueldo::with('usuario.empleado.persona')->get();
            return response()->json(['success' => true, 'data' => $adelandoSueldos], 200);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'error: ' . $e->getMessage()], 500);
        }
    }

    public function storeAdelantoSueldo(Request $request)
    {
        try {
            Log::info('Inicio del método storeAdelantoSueldo', ['request' => $request->all()]);

            $validator = Validator::make($request->all(), [
                'empleados' => 'required|array|min:1',
                'empleados.*' => 'required|exists:users,id',
                'fecha' => 'required|date',
                'monto' => 'required|numeric|min:0',
                'documento' => 'nullable|file|mimes:pdf|max:2048',
                'descripcion' => 'nullable|string',
            ]);

            if ($validator->fails()) {
                Log::error('Errores de validación', ['errors' => $validator->errors()]);
                return response()->json([
                    'success' => false,
                    'message' => 'Errores de validación',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $fecha = $request->fecha;
            $monto = $request->monto;
            $errores = [];
            $usuariosValidos = [];

            foreach ($request->empleados as $usuario_id) {
                Log::info('Validando usuario', ['usuario_id' => $usuario_id]);

                $user = User::with('empleado.persona', 'empleado.cargo')->find($usuario_id);

                if (!$user || !$user->empleado || !$user->empleado->persona || (int) $user->empleado->estado !== 1) {
                    $errores[] = [
                        'usuario_id' => $usuario_id,
                        'message' => 'El empleado no está activo o no tiene datos personales completos.',
                    ];
                    continue;
                }

                $documentoIdentidad = $user->empleado->persona->documento_identidad;

                $asistencias = Asistencia::where('codigoUsuario', $documentoIdentidad)->count();
                if ($asistencias < 5) {
                    $errores[] = [
                        'usuario_id' => $usuario_id,
                        'message' => 'El empleado debe tener al menos 5 asistencias.',
                    ];
                    continue;
                }

                $existeAdelanto = AdelantoSueldo::where('idUsuario', $usuario_id)
                    ->whereMonth('fecha', date('m', strtotime($fecha)))
                    ->whereYear('fecha', date('Y', strtotime($fecha)))
                    ->exists();

                if ($existeAdelanto) {
                    $errores[] = [
                        'usuario_id' => $usuario_id,
                        'message' => 'El empleado ya recibió un adelanto este mes.',
                    ];
                    continue;
                }

                $fechaRepetida = AdelantoSueldo::where('idUsuario', $usuario_id)
                    ->where('fecha', $fecha)
                    ->exists();

                if ($fechaRepetida) {
                    $errores[] = [
                        'usuario_id' => $usuario_id,
                        'message' => 'La fecha del adelanto ya existe.',
                    ];
                    continue;
                }

                $salarioMensual = $user->empleado->cargo?->salario ?? 0;
                if ($salarioMensual <= 0) {
                    $errores[] = [
                        'usuario_id' => $usuario_id,
                        'message' => 'El salario del empleado no está definido.',
                    ];
                    continue;
                }

                $maxAdelanto = $salarioMensual * 0.50;
                if ($monto > $maxAdelanto) {
                    $errores[] = [
                        'usuario_id' => $usuario_id,
                        'message' => 'El monto no puede superar el 50% del salario mensual.',
                    ];
                    continue;
                }

                $usuariosValidos[] = $user;
            }

            if (!empty($errores)) {
                Log::warning('Errores en la validación de usuarios', ['errores' => $errores]);
                return response()->json([
                    'success' => false,
                    'message' => 'Algunos usuarios no cumplen con las condiciones.',
                    'errors' => $errores,
                ], 422);
            }

            $rutaDocumento = null;
            if ($request->hasFile('documento')) {
                $rutaDocumento = $request->file('documento')->store('doc_justificacion_sueldo', 's3');
            }

            foreach ($usuariosValidos as $user) {
                $adelanto = new AdelantoSueldo();
                $adelanto->idUsuario = $user->id;
                $adelanto->fecha = $fecha;
                $adelanto->monto = $monto;
                $adelanto->descripcion = $request->descripcion;
                $adelanto->justificacion = $rutaDocumento;
                $adelanto->estado = 0;
                $adelanto->save();

                Log::info('Adelanto de sueldo registrado', ['usuario_id' => $user->id, 'adelanto' => $adelanto]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Adelantos de sueldo registrados exitosamente.',
            ], 200);
        } catch (\Throwable $e) {
            Log::error('Error inesperado en el método storeAdelantoSueldo', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Ocurrió un error inesperado al procesar los adelantos de sueldo.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function confirmarPagoAdelantoSueldo(Request $request)
    {
        $request->validate([
            'id' => 'required|integer',
        ]);

        $usuario = Auth::user();
        $idEmpresa = $usuario?->idEmpresa;

        if (!$idEmpresa) {
            return response()->json([
                'success' => false,
                'message' => 'El usuario autenticado no tiene una empresa asignada (idEmpresa).',
            ], 422);
        }

        DB::beginTransaction();
        try {
            $adelantoSueldo = AdelantoSueldo::lockForUpdate()->findOrFail($request->id);

            if ((int) $adelantoSueldo->estado === 1) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Este adelanto de sueldo ya fue pagado anteriormente.',
                ], 409);
            }

            $idEmpresa = $adelantoSueldo->idEmpresa ?? $idEmpresa;

            $adelantoSueldo->estado = 1;
            $adelantoSueldo->save();

            $monto = $adelantoSueldo->monto;

            // Crear el registro en LIBRO_DIARIO
            $libroDiario = new LibroDiario();
            $libroDiario->idEmpresa = $idEmpresa;
            $libroDiario->idUsuario = $usuario->id;
            $libroDiario->fecha = Carbon::now();
            $libroDiario->estado = 0;
            $libroDiario->descripcion = 'Adelanto de sueldo';
            $libroDiario->save();

            // Obtener las cuentas contables
            $cuentaAdelanto = CuentasContables::where('codigo', '1412')->firstOrFail();
            $cuentaCaja = CuentasContables::where('codigo', '101')->firstOrFail();

            // Crear los detalles del libro diario
            $detalleDebe = new DetalleLibro();
            $detalleDebe->idEmpresa = $idEmpresa;
            $detalleDebe->idLibroDiario = $libroDiario->id;
            $detalleDebe->idCuenta = $cuentaAdelanto->id;
            $detalleDebe->tipo = 'DEBE';
            $detalleDebe->monto = $monto;
            $detalleDebe->accion = $this->determinarAccion($cuentaAdelanto->tipo, 'debe');
            $detalleDebe->estado = 1;
            $detalleDebe->save();

            $detalleHaber = new DetalleLibro();
            $detalleHaber->idEmpresa = $idEmpresa;
            $detalleHaber->idLibroDiario = $libroDiario->id;
            $detalleHaber->idCuenta = $cuentaCaja->id;
            $detalleHaber->tipo = 'HABER';
            $detalleHaber->monto = $monto;
            $detalleHaber->accion = $this->determinarAccion($cuentaCaja->tipo, 'haber');
            $detalleHaber->estado = 1;
            $detalleHaber->save();

            DB::commit();
            return response()->json([
                'success' => true,
                'message' => 'Adelanto de sueldo pagado y registrado con éxito',
            ], 200);
        } catch (ModelNotFoundException $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'No se encontró el adelanto de sueldo o alguna cuenta contable requerida (1412 / 101).',
            ], 404);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error al registrar el pago del adelanto de sueldo: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error al registrar el adelanto de sueldo: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function getVacaciones()
    {
        try {
            $vacaciones = Vacacione::with('usuario.empleado.persona', 'usuario.empleado.cargo')->get();
            return response()->json(['success' => true, 'data' => $vacaciones], 200);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'error: ' . $e->getMessage()], 500);
        }
    }

    public function storeVacaciones(Request $request)
    {
        try {
            $datosValidados = $request->validate([
                'empleados' => 'required|array|min:1',
                'empleados.*' => 'required|exists:users,id',
                'fechaInicio' => 'required|date',
                'fechaFin' => 'required|date|after_or_equal:fechaInicio',
                'diasTotales' => 'required|integer|min:7',
                'observaciones' => 'nullable|string',
            ]);

            $fechaInicio = $datosValidados['fechaInicio'];
            $fechaFin = $datosValidados['fechaFin'];
            $diasTotales = $datosValidados['diasTotales'];
            $observaciones = $datosValidados['observaciones'] ?? null;

            $errores = [];
            $usuariosValidos = [];

            foreach ($datosValidados['empleados'] as $usuario_id) {
                $usuario = User::with('empleado.persona')->find($usuario_id);

                if (!$usuario || !$usuario->empleado || !$usuario->empleado->persona) {
                    $errores[] = ['usuario_id' => $usuario_id, 'message' => 'No se encontró un empleado o persona asociada a este usuario.'];
                    continue;
                }

                $documentoIdentidad = $usuario->empleado->persona->documento_identidad;

                $asistencias = Asistencia::where('codigoUsuario', $documentoIdentidad)->count();
                if ($asistencias < 1) {
                    $errores[] = ['usuario_id' => $usuario_id, 'message' => 'El empleado no tiene registros de asistencia.'];
                    continue;
                }

                $vacacionesPendientes = Vacacione::where('idUsuario', $usuario_id)
                    ->where('estado', 0)
                    ->exists();

                if ($vacacionesPendientes) {
                    $errores[] = ['usuario_id' => $usuario_id, 'message' => 'El usuario ya tiene una vacación pendiente.'];
                    continue;
                }

                $usuariosValidos[] = $usuario;
            }

            if (!empty($errores)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Algunos usuarios no cumplen con las condiciones.',
                    'errors' => $errores,
                ], 422);
            }

            foreach ($usuariosValidos as $usuario) {
                $vacacion = new Vacacione();
                $vacacion->idUsuario = $usuario->id;
                $vacacion->fecha_inicio = $fechaInicio;
                $vacacion->fecha_fin = $fechaFin;
                $vacacion->dias_totales = $diasTotales;
                $vacacion->observaciones = $observaciones;
                $vacacion->estado = 0;
                $vacacion->save();

                $usuario->estado = 0;
                $usuario->save();
            }

            return response()->json([
                'success' => true,
                'message' => 'Vacaciones registradas exitosamente para todos los usuarios.',
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Error en storeVacaciones: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage(),
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function venderDias(Request $request)
    {
        try {
            $request->validate([
                'id' => 'required|exists:vacaciones,id',
                'diasVender' => 'required|integer|min:1',
            ], [
                'id.required' => 'El ID de la vacación es obligatorio.',
                'id.exists' => 'La vacación especificada no existe.',
                'diasVender.required' => 'Debe especificar los días a vender.',
                'diasVender.min' => 'Debe vender al menos 1 día.',
            ]);

            $vacacion = Vacacione::findOrFail($request->input('id'));
            $diasVender = $request->input('diasVender');

            $diasDisponibles = $vacacion->dias_totales - $vacacion->dias_utilizados - $vacacion->dias_vendidos;

            if ($diasVender > $diasDisponibles) {
                return response()->json([
                    'success' => false,
                    'message' => "No puedes vender $diasVender días. Días disponibles reales: $diasDisponibles.",
                ], 422);
            }

            $vacacion->dias_vendidos += $diasVender;
            $vacacion->estadoPagado = 1;

            $diasConsumidos = $vacacion->dias_utilizados + $vacacion->dias_vendidos;

            if ($diasConsumidos >= $vacacion->dias_totales) {
                $vacacion->estado = 1;

                if (!empty($vacacion->idUsuario)) {
                    $usuario = User::find($vacacion->idUsuario);
                    if ($usuario && (int) $usuario->estado === 0) {
                        $usuario->estado = 1;
                        $usuario->save();
                    }
                }
            }

            $vacacion->save();

            return response()->json(['success' => true, 'message' => 'Días vendidos con éxito.']);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Error al vender días de vacaciones: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Ocurrió un error al vender la vacación. Detalles: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function generarPagosMensuales()
    {
        $usuarioAuth = Auth::user();
        $idEmpresa = $usuarioAuth?->idEmpresa;

        if (!$idEmpresa) {
            return response()->json([
                'success' => false,
                'message' => 'El usuario autenticado no tiene una empresa asignada (idEmpresa).',
            ], 422);
        }

        $ajustes = AjustesPlanilla::first();
        $diaPago = $ajustes?->diaPago;

        $mesActual = Carbon::now()->month;
        $anioActual = Carbon::now()->year;

        if (Carbon::now()->day != $diaPago) {
            return response()->json([
                'success' => false,
                'message' => 'Hoy no es el día de pago establecido.',
            ], 400);
        }

        DB::beginTransaction();
        try {
            $mesAnterior = Carbon::now()->subMonth()->month;
            $anioAnterior = Carbon::now()->subMonth()->year;

            $pagosMesAnterior = Pago::whereMonth('fecha_pago', $mesAnterior)
                ->whereYear('fecha_pago', $anioAnterior)
                ->exists();

            $mesParaCalcular = $pagosMesAnterior ? $mesActual : $mesAnterior;
            $anioParaCalcular = $pagosMesAnterior ? $anioActual : $anioAnterior;

            $empleados = Empleado::with([
                'cargo',
                'asistencias' => function ($query) use ($mesParaCalcular, $anioParaCalcular) {
                    $query->whereMonth('fechaEntrada', $mesParaCalcular)
                        ->whereYear('fechaEntrada', $anioParaCalcular);
                },
                'bonificaciones',
                'deducciones',
            ])
                ->where('idEmpresa', $idEmpresa)
                ->get();

            $pagoTotales = 0;
            $pagosGenerados = 0;

            foreach ($empleados as $empleado) {
                $pagoExistente = Pago::where('idEmpleado', $empleado->id)
                    ->whereMonth('fecha_pago', $mesParaCalcular)
                    ->whereYear('fecha_pago', $anioParaCalcular)
                    ->exists();

                if ($pagoExistente) {
                    continue;
                }

                $asistenciasDelMes = $empleado->asistencias;

                if ($asistenciasDelMes->isEmpty()) {
                    continue;
                }

                foreach ($asistenciasDelMes as $asistencia) {
                    if (is_null($asistencia->fechaSalida) || is_null($asistencia->horaSalida)) {
                        DB::rollBack();
                        return response()->json([
                            'success' => false,
                            'message' => 'Todavía existen empleados sin marcar hora de salida.',
                        ], 400);
                    }
                }

                $totalDiasTrabajados = $asistenciasDelMes->count();
                $totalHorasTrabajadas = $totalDiasTrabajados * 8;

                $salarioBase = $empleado->cargo?->salario ?? 0;
                $pagoPorHora = $empleado->cargo?->pagoPorHoras ?? 0;
                $salarioTotal = round($pagoPorHora * $totalHorasTrabajadas, 2);

                $totalBonificaciones = $empleado->bonificaciones->sum('monto');
                $totalDeduccionesPorcentajes = $empleado->deducciones->sum('porcentaje');
                $totalDeducciones = round($salarioTotal * $totalDeduccionesPorcentajes, 2);

                if ($totalDeducciones > $salarioTotal) {
                    $totalDeducciones = $salarioTotal;
                }

                $usuario = User::where('idEmpleado', $empleado->id)->first();
                $totalPagoHorasExtras = 0;
                $adelantosSueldo = 0;
                $diasVacacionesUtilizados = 0;
                $diasVacacionesVendidos = 0;
                $pagoPorDiasVendidos = 0;

                if ($usuario) {
                    $totalPagoHorasExtras = HoraExtras::where('idUsuario', $usuario->id)
                        ->whereMonth('fecha', $mesParaCalcular)
                        ->whereYear('fecha', $anioParaCalcular)
                        ->sum('pagoTotal');

                    $adelantosSueldo = AdelantoSueldo::where('idUsuario', $usuario->id)
                        ->where('estado', 1)
                        ->whereMonth('fecha', $mesParaCalcular)
                        ->whereYear('fecha', $anioParaCalcular)
                        ->sum('monto');

                    $vacaciones = Vacacione::where('idUsuario', $usuario->id)
                        ->whereYear('fecha_inicio', $anioParaCalcular)
                        ->where('estadoPagado', 0)
                        ->first();

                    if ($vacaciones) {
                        $diasVacacionesUtilizados = $vacaciones->dias_utilizados ?? 0;
                        $diasVacacionesVendidos = $vacaciones->dias_vendidos ?? 0;
                        $pagoPorDiasVendidos = round(($salarioBase / 30) * $diasVacacionesVendidos, 2);

                        $vacaciones->estadoPagado = 1;
                        $vacaciones->save();
                    }
                }

                $salarioNeto = $salarioTotal
                    + $totalBonificaciones
                    - $totalDeducciones
                    + $totalPagoHorasExtras
                    - $adelantosSueldo
                    + $pagoPorDiasVendidos;

                $pago = new Pago();
                $pago->idEmpleado = $empleado->id;
                $pago->idEmpresa = $empleado->idEmpresa ?? $idEmpresa;
                $pago->fecha_pago = Carbon::create($anioParaCalcular, $mesParaCalcular, $diaPago);
                $pago->salario_base = $salarioTotal;
                $pago->deducciones = $totalDeducciones;
                $pago->bonificaciones = $totalBonificaciones;
                $pago->salario_neto = round($salarioNeto, 2);
                $pago->horas_extras = round($totalPagoHorasExtras, 2);
                $pago->adelantoSueldo = round($adelantosSueldo, 2);
                $pago->dias_vendidos = $diasVacacionesVendidos;
                $pago->dias_utilizados = $diasVacacionesUtilizados;
                $pago->save();

                $pagoTotales += round($salarioNeto, 2);
                $pagosGenerados++;
            }

            if ($pagosGenerados === 0) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'No hay empleados con asistencias pendientes de pago en este periodo.',
                ], 400);
            }

            if ($pagoTotales > 0) {
                $this->RegistrarTransaccion($pagoTotales, $idEmpresa);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Pagos generados exitosamente ({$pagosGenerados} colaborador(es)).",
            ], 200);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error al generar los pagos', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al generar los pagos: ' . $e->getMessage(),
            ], 500);
        }
    }

    // Función auxiliar para determinar la acción según el tipo de cuenta y la ubicación (DEBE o HABER)
    private function determinarAccion($tipoCuenta, $ubicacion)
    {
        $tipoCuenta = strtolower(trim((string) $tipoCuenta));
        $ubicacion = strtolower(trim((string) $ubicacion));

        if (in_array($tipoCuenta, ['activo', 'activos'], true)) {
            return $ubicacion === 'debe' ? 'aumento' : ($ubicacion === 'haber' ? 'disminucion' : 'desconocido');
        }

        if (in_array($tipoCuenta, ['pasivo', 'pasivos', 'patrimonio', 'patrimonio neto', 'ingreso', 'ingresos'], true)) {
            return $ubicacion === 'debe' ? 'disminucion' : ($ubicacion === 'haber' ? 'aumento' : 'desconocido');
        }

        if (in_array($tipoCuenta, ['gasto', 'gastos', 'egreso', 'egresos', 'costo', 'costos'], true)) {
            return $ubicacion === 'debe' ? 'aumento' : ($ubicacion === 'haber' ? 'disminucion' : 'desconocido');
        }

        return 'desconocido';
    }

    // Método para registrar la transacción
    private function RegistrarTransaccion($pagoTotales, $idEmpresa = null)
    {
        if ($pagoTotales <= 0) {
            return;
        }

        $idEmpresa = $idEmpresa ?? Auth::user()?->idEmpresa;

        if (!$idEmpresa) {
            throw new \RuntimeException(
                'No se pudo determinar la empresa (idEmpresa) para registrar el pago de planilla.'
            );
        }

        // Crear registro en libro_diarios
        $libroDiario = new LibroDiario();
        $libroDiario->idEmpresa = $idEmpresa;
        $libroDiario->idUsuario = Auth::id();
        $libroDiario->fecha = now();
        $libroDiario->estado = 0;
        $libroDiario->descripcion = 'Pago de Planilla';
        $libroDiario->save();

        // Obtener las cuentas contables
        $cuentaContableDebe = CuentasContables::where('codigo', '6211')->first();
        if (!$cuentaContableDebe) {
            throw new \RuntimeException('No se encontró la cuenta contable 6211 (Sueldos y Salarios).');
        }

        $cuentaContableHaber = CuentasContables::where('codigo', '101')->first();
        if (!$cuentaContableHaber) {
            throw new \RuntimeException('No se encontró la cuenta contable 101 (Caja y Bancos).');
        }

        $accionDebe = $this->determinarAccion($cuentaContableDebe->tipo, 'debe');
        if ($accionDebe === 'desconocido') {
            Log::warning('determinarAccion devolvió desconocido (DEBE)', [
                'codigo' => $cuentaContableDebe->codigo,
                'tipo' => $cuentaContableDebe->tipo,
            ]);
        }

        $accionHaber = $this->determinarAccion($cuentaContableHaber->tipo, 'haber');
        if ($accionHaber === 'desconocido') {
            Log::warning('determinarAccion devolvió desconocido (HABER)', [
                'codigo' => $cuentaContableHaber->codigo,
                'tipo' => $cuentaContableHaber->tipo,
            ]);
        }

        // Registrar detalle en el DEBE para Gasto de Sueldos y Salarios
        $detalleDebe = new DetalleLibro();
        $detalleDebe->idEmpresa = $idEmpresa;
        $detalleDebe->idLibroDiario = $libroDiario->id;
        $detalleDebe->idCuenta = $cuentaContableDebe->id;
        $detalleDebe->tipo = 'debe';
        $detalleDebe->accion = $accionDebe;
        $detalleDebe->monto = $pagoTotales;
        $detalleDebe->estado = 1;
        $detalleDebe->save();

        // Registrar detalle en el HABER para la salida de Caja
        $detalleHaber = new DetalleLibro();
        $detalleHaber->idEmpresa = $idEmpresa;
        $detalleHaber->idLibroDiario = $libroDiario->id;
        $detalleHaber->idCuenta = $cuentaContableHaber->id;
        $detalleHaber->tipo = 'haber';
        $detalleHaber->accion = $accionHaber;
        $detalleHaber->monto = $pagoTotales;
        $detalleHaber->estado = 1;
        $detalleHaber->save();
    }

    public function iniciarValidacion($idPeriodo)
    {
        Log::info("Iniciando SUBSANACIÓN (V-Final + HE) para Periodo ID: $idPeriodo");

        try {
            $periodoPreliminar = PeriodoNomina::findOrFail($idPeriodo);

            if (Carbon::now()->startOfDay()->lt(Carbon::parse($periodoPreliminar->fecha_fin)->startOfDay())) {
                return response()->json([
                    'success' => false,
                    'message' => 'No es posible iniciar la validación. El periodo finaliza el ' . Carbon::parse($periodoPreliminar->fecha_fin)->format('d/m/Y') . '. Debes esperar al cierre.',
                ], 400);
            }

            return DB::transaction(function () use ($idPeriodo) {
                $periodo = PeriodoNomina::where('id', $idPeriodo)
                    ->where('estado', 1)
                    ->lockForUpdate()
                    ->first();

                if (!$periodo) {
                    throw new \Exception("El periodo no se encuentra en estado 'Abierto' (1) o ya está siendo procesado.");
                }

                $idEmpresa = $periodo->idEmpresa;
                $idSede = $periodo->idSede;

                $mapEmpleados = Empleado::where('estado', 1)
                    ->where('idEmpresa', $idEmpresa)
                    ->where('idSede', $idSede)
                    ->with(['horario', 'persona', 'usuario'])
                    ->get()
                    ->keyBy('persona.documento_identidad');

                Log::info('Cargados ' . $mapEmpleados->count() . " empleados válidos de la Sede $idSede.");

                // PASO 1: Subsanar Asistencias Existentes (Completar salidas)
                $asistenciasDelPeriodo = Asistencia::where('idPeriodo', $periodo->id)->get();

                foreach ($asistenciasDelPeriodo as $asistencia) {
                    if ((int) $asistencia->estado === 1) {
                        continue;
                    }

                    if (!$mapEmpleados->has($asistencia->codigoUsuario)) {
                        continue;
                    }

                    $empleado = $mapEmpleados->get($asistencia->codigoUsuario);

                    if (!$empleado || !$empleado->horario || !$empleado->horario->horaSalida) {
                        Log::warning("Asistencia ID {$asistencia->id}: Empleado sin horario definido. Omitiendo.");
                        continue;
                    }

                    $estadosIntocables = ['falta', 'justificada'];
                    if (in_array($asistencia->estadoAsistencia, $estadosIntocables, true)) {
                        $asistencia->estado = 1;
                        $asistencia->save();
                        continue;
                    }

                    if ($asistencia->horaEntrada && !$asistencia->horaSalida) {
                        $hora_salida_prog = $empleado->horario->horaSalida;

                        $entrada_dt = Carbon::parse($asistencia->fechaEntrada . ' ' . $asistencia->horaEntrada);
                        $salida_dt = Carbon::parse($asistencia->fechaEntrada . ' ' . $hora_salida_prog);

                        if ($salida_dt->lt($entrada_dt)) {
                            $salida_dt->addDay();
                        }

                        $asistencia->horaSalida = $hora_salida_prog;
                        $asistencia->fechaSalida = $salida_dt->toDateString();
                        $asistencia->horas_extras = '00:00:00';
                        $asistencia->estado = 1;

                        try {
                            $segundos = (int) $salida_dt->diffInSeconds($entrada_dt);
                            $asistencia->horasTrabajadas = gmdate('H:i:s', $segundos);
                        } catch (\Throwable $e) {
                            $asistencia->horasTrabajadas = '00:00:00';
                        }
                        $asistencia->save();
                    }
                }
                Log::info('PASO 1: Subsanación completada.');

                // PASO 2: Crear Asistencias desde Vacaciones
                $rangoFechas = CarbonPeriod::create($periodo->fecha_inicio, $periodo->fecha_fin);

                foreach ($mapEmpleados as $documentoEmpleado => $empleado) {
                    if (!$empleado->usuario) {
                        continue;
                    }

                    $idUsuario = $empleado->usuario->id;

                    foreach ($rangoFechas as $date) {
                        $fechaActual = $date->toDateString();

                        $vacacionAprobada = Vacacione::where('idUsuario', $idUsuario)
                            ->where('estado', 0)
                            ->where('fecha_inicio', '<=', $fechaActual)
                            ->where('fecha_fin', '>=', $fechaActual)
                            ->exists();

                        if ($vacacionAprobada) {
                            Asistencia::updateOrCreate(
                                [
                                    'codigoUsuario' => $documentoEmpleado,
                                    'fechaEntrada' => $fechaActual,
                                ],
                                [
                                    'idPeriodo' => $periodo->id,
                                    'idEmpresa' => $idEmpresa,
                                    'idSede' => $idSede,
                                    'estadoAsistencia' => 'justificada',
                                    'horasTrabajadas' => '00:00:00',
                                    'horas_extras' => '00:00:00',
                                    'fechaSalida' => $fechaActual,
                                    'horaEntrada' => null,
                                    'horaSalida' => null,
                                    'estado' => 1,
                                ]
                            );
                        }
                    }
                }
                Log::info('PASO 2: Vacaciones procesadas.');

                // PASO 3: Recolectar IDs de Usuario (Filtrados)
                $listaIdsUnicos = [];
                $mapIdUsuarioADni = [];

                foreach ($mapEmpleados as $dni => $empleado) {
                    if ($empleado->usuario) {
                        $idUsuario = $empleado->usuario->id;
                        $listaIdsUnicos[] = $idUsuario;
                        $mapIdUsuarioADni[$idUsuario] = $dni;
                    }
                }
                $listaIdsUnicos = array_unique($listaIdsUnicos);

                // PASO 4: Aprobar Horas Extra Pendientes (Masivo)
                if (count($listaIdsUnicos) > 0) {
                    HoraExtras::where('fecha', '>=', $periodo->fecha_inicio)
                        ->where('fecha', '<=', $periodo->fecha_fin)
                        ->where('estado', 0)
                        ->whereIn('idUsuario', $listaIdsUnicos)
                        ->update(['estado' => 1]);
                }
                Log::info('PASO 4: Horas extras pendientes aprobadas.');

                // PASO 5: Aplicar Horas Extra a Asistencias (Formato H:i:s)
                if (count($listaIdsUnicos) > 0) {
                    $horasExtrasAprobadas = HoraExtras::where('estado', 1)
                        ->whereIn('idUsuario', $listaIdsUnicos)
                        ->where('fecha', '>=', $periodo->fecha_inicio)
                        ->where('fecha', '<=', $periodo->fecha_fin)
                        ->get();

                    foreach ($horasExtrasAprobadas as $horaExtra) {
                        if (isset($mapIdUsuarioADni[$horaExtra->idUsuario])) {
                            $dni = $mapIdUsuarioADni[$horaExtra->idUsuario];
                            try {
                                $segundosTotales = (int) round(((float) $horaExtra->horas_trabajadas) * 3600);
                                $formatoHis = gmdate('H:i:s', $segundosTotales);

                                Asistencia::where('codigoUsuario', $dni)
                                    ->where('fechaEntrada', $horaExtra->fecha)
                                    ->update(['horas_extras' => $formatoHis]);
                            } catch (\Throwable $e) {
                                // Continuar si falla formato
                            }
                        }
                    }
                }
                Log::info('PASO 5: Horas extras aplicadas a asistencias.');

                // PASO 6: Finalizar Transición
                $periodo->estado = 2;
                $periodo->save();

                Log::info("Validación completada. Periodo ID: $idPeriodo movido a Estado 2.");

                return response()->json([
                    'success' => true,
                    'message' => 'Validación iniciada correctamente. Se han procesado incidencias, vacaciones y horas extra.',
                ], 200);
            });
        } catch (\Throwable $e) {
            Log::error("Error crítico en validación (Periodo $idPeriodo): " . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Ocurrió un error al procesar la validación: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function validarNominaCompleta(Request $request, $idPeriodo)
    {
        Log::info("Iniciando CIERRE (Generar Pagos) para Periodo ID: $idPeriodo");

        try {
            DB::beginTransaction();

            // 1. Busca el periodo EN VALIDACIÓN (Estado 2)
            $periodo = PeriodoNomina::where('id', $idPeriodo)
                ->where('estado', 2)
                ->lockForUpdate()
                ->firstOrFail();

            // 2. Verifica horas extras pendientes
            $horasExtraPendientes = HoraExtras::where('idPeriodo', $periodo->id)
                ->where('estado', 0)
                ->count();

            if ($horasExtraPendientes > 0) {
                throw new \Exception("No se puede cerrar. Aún existen $horasExtraPendientes horas extra pendientes de aprobación.");
            }

            // 3. Generación de pagos masivos
            Log::info("Verificación OK. Generando pagos para Periodo ID: $idPeriodo...");
            $totalNomina = $this->calcularPagosMasivos($periodo);

            // 4. Actualizar el estado del periodo actual a CERRADO (3)
            $periodo->estado = 3;
            $periodo->save();

            // 4.5. Aperturar el siguiente periodo
            $siguientePeriodo = PeriodoNomina::where('idEmpresa', $periodo->idEmpresa)
                ->where('idSede', $periodo->idSede)
                ->where('fecha_inicio', '>', $periodo->fecha_inicio)
                ->orderBy('fecha_inicio', 'asc')
                ->first();

            $mensajeExtra = '';

            if ($siguientePeriodo) {
                if ((int) $siguientePeriodo->estado === 1) {
                    Log::info("El periodo siguiente ({$siguientePeriodo->nombrePeriodo}) ya se encontraba abierto.");
                    $mensajeExtra = " (El periodo de {$siguientePeriodo->nombrePeriodo} ya estaba abierto).";
                } elseif ((int) $siguientePeriodo->estado === 0) {
                    if ($siguientePeriodo->fecha_inicio <= now()->toDateString()) {
                        $siguientePeriodo->estado = 1;
                        $siguientePeriodo->save();
                        Log::info("Transición Automática: Se aperturó '{$siguientePeriodo->nombrePeriodo}'.");
                        $mensajeExtra = ' Y se ha aperturado el periodo: ' . $siguientePeriodo->nombrePeriodo;
                    } else {
                        Log::info("El periodo '{$siguientePeriodo->nombrePeriodo}' es futuro. El Evento de MySQL lo abrirá el {$siguientePeriodo->fecha_inicio}.");
                        $mensajeExtra = " El periodo de {$siguientePeriodo->nombrePeriodo} se abrirá automáticamente el " . Carbon::parse($siguientePeriodo->fecha_inicio)->format('d/m/Y') . '.';
                    }
                }
            } else {
                Log::warning('Cierre completado, pero no se encontró un periodo futuro configurado.');
                $mensajeExtra = ' (Atención: No hay más periodos configurados en el sistema).';
            }

            // 5. Registrar en Contabilidad (Libro Diario) usando la empresa del periodo
            if ($totalNomina > 0) {
                $this->RegistrarTransaccion($totalNomina, $periodo->idEmpresa);
            }

            DB::commit();
            Log::info("Cierre completo. Periodo ID: $idPeriodo movido a Estado 3.");

            return response()->json([
                'success' => true,
                'message' => 'Nómina cerrada y pagos generados exitosamente.' . $mensajeExtra,
            ], 200);
        } catch (ModelNotFoundException $e) {
            DB::rollBack();
            Log::error('Error al cerrar periodo: Periodo no encontrado o estado incorrecto.');
            return response()->json(['success' => false, 'message' => 'Error: No se encontró el periodo en validación.'], 404);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error("Error crítico al cerrar periodo (ID: $idPeriodo): " . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }

    private function calcularPagosMasivos($periodo)
    {
        Log::info("--- [DEBUG-PAGOS] INICIO del cálculo para Periodo ID: {$periodo->id} ---");

        $fechaInicio = $periodo->fecha_inicio;
        $fechaFin = $periodo->fecha_fin;
        $idEmpresa = $periodo->idEmpresa;
        $idSede = $periodo->idSede;

        Log::info("[DEBUG-PAGOS] Filtros -> Empresa: {$idEmpresa}, Sede: {$idSede}, Fechas: {$fechaInicio} al {$fechaFin}");

        $empleados = Empleado::with([
            'cargo',
            'bonificaciones',
            'deducciones',
            'usuario',
        ])
            ->where('estado', 1)
            ->where('idEmpresa', $idEmpresa)
            ->where('idSede', $idSede)
            ->get();

        $cantidad = $empleados->count();
        Log::info("[DEBUG-PAGOS] Empleados encontrados: {$cantidad}");

        if ($empleados->isEmpty()) {
            Log::warning('[DEBUG-PAGOS] ALERTA: No se encontraron empleados para esta Empresa/Sede. Retornando 0.');
            return 0;
        }

        $pagoTotalPlanilla = 0;
        $contadorProcesados = 0;

        foreach ($empleados as $empleado) {
            Log::info("[DEBUG-PAGOS] > Procesando Empleado ID: {$empleado->id}");

            $pagoExistente = Pago::where('idEmpleado', $empleado->id)
                ->where('idPeriodo', $periodo->id)
                ->exists();

            if ($pagoExistente) {
                Log::info("[DEBUG-PAGOS] SKIP: El empleado {$empleado->id} ya tiene pago registrado en este periodo.");
                continue;
            }

            // A. Sueldo base y bonos
            $salarioBase = $empleado->cargo?->salario ?? 0;
            $totalBonificaciones = $empleado->bonificaciones->sum('monto');

            // B. Variables (Horas Extra)
            $totalPagoHorasExtras = 0;
            if ($empleado->usuario) {
                $totalPagoHorasExtras = HoraExtras::where('idUsuario', $empleado->usuario->id)
                    ->where('idPeriodo', $periodo->id)
                    ->where('estado', 1)
                    ->sum('pagoTotal');
            }

            // C. Deducciones y adelantos
            $porcentajeDeduccion = $empleado->deducciones->sum('porcentaje');
            $montoDeduccionesFijas = round($salarioBase * $porcentajeDeduccion, 2);

            $adelantosSueldo = 0;
            if ($empleado->usuario) {
                $adelantosSueldo = AdelantoSueldo::where('idUsuario', $empleado->usuario->id)
                    ->where('estado', 1)
                    ->whereBetween('fecha', [$fechaInicio, $fechaFin])
                    ->sum('monto');
            }

            // D. Vacaciones
            $pagoPorDiasVendidos = 0;
            $diasVendidos = 0;
            $diasUtilizados = 0;

            if ($empleado->usuario) {
                $vacaciones = Vacacione::where('idUsuario', $empleado->usuario->id)
                    ->where('estado', 1)
                    ->whereBetween('fecha_inicio', [$fechaInicio, $fechaFin])
                    ->first();

                if ($vacaciones) {
                    $diasUtilizados = $vacaciones->dias_utilizados ?? 0;
                    $diasVendidos = $vacaciones->dias_vendidos ?? 0;

                    if ($diasVendidos > 0) {
                        $pagoPorDiasVendidos = round(($salarioBase / 30) * $diasVendidos, 2);
                    }
                }
            }

            // E. Cálculo neto
            $totalIngresos = $salarioBase + $totalBonificaciones + $totalPagoHorasExtras + $pagoPorDiasVendidos;
            $totalEgresos = $montoDeduccionesFijas + $adelantosSueldo;

            if ($totalEgresos > $totalIngresos) {
                $totalEgresos = $totalIngresos;
            }

            $salarioNeto = round($totalIngresos - $totalEgresos, 2);

            Log::info("[DEBUG-PAGOS] Datos Calc -> Base: {$salarioBase}, Ingresos: {$totalIngresos}, Egresos: {$totalEgresos}, Neto: {$salarioNeto}");

            // F. Guardar pago
            try {
                $pago = new Pago();
                $pago->idEmpleado = $empleado->id;
                $pago->idEmpresa = $idEmpresa;
                $pago->idPeriodo = $periodo->id;
                $pago->fecha_pago = Carbon::now();
                $pago->salario_base = $salarioBase;
                $pago->deducciones = $montoDeduccionesFijas;
                $pago->bonificaciones = $totalBonificaciones;
                $pago->horas_extras = round($totalPagoHorasExtras, 2);
                $pago->adelantoSueldo = round($adelantosSueldo, 2);
                $pago->dias_vendidos = $diasVendidos;
                $pago->dias_utilizados = $diasUtilizados;
                $pago->salario_neto = $salarioNeto;
                $pago->save();

                Log::info("[DEBUG-PAGOS] OK: Pago guardado correctamente (ID Pago: {$pago->id})");
                $contadorProcesados++;
            } catch (\Throwable $e) {
                Log::error("[DEBUG-PAGOS] ERROR FATAL al guardar pago empleado {$empleado->id}: " . $e->getMessage());
                throw $e;
            }

            $pagoTotalPlanilla += $salarioNeto;
        }

        Log::info("--- [DEBUG-PAGOS] FIN. Total procesados: {$contadorProcesados}. Monto Total: {$pagoTotalPlanilla} ---");

        return $pagoTotalPlanilla;
    }
}