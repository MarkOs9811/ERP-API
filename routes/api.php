<?php

use App\Http\Controllers\Api\AgenteController;
use Illuminate\Http\Request;
use App\Http\Controllers\Api\AjustesAlmacenController;
use App\Http\Controllers\Api\AjustesPlanillasController;
use App\Http\Controllers\Api\AjustesUniMedidaController;
use App\Http\Controllers\Api\AjusteVentasController;
use App\Http\Controllers\Api\AreaController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\UsuarioController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CargoController;
use App\Http\Controllers\Api\HorarioController;
use App\Http\Controllers\Api\AlmacenController;
use App\Http\Controllers\Api\AsistenciasController;
use App\Http\Controllers\Api\CajaController;
use App\Http\Controllers\Api\CampañasController;
use App\Http\Controllers\Api\CategoriasController;
use App\Http\Controllers\Api\ClienteController;
use App\Http\Controllers\Api\CocinaController;
use App\Http\Controllers\Api\CombosController;
use App\Http\Controllers\Api\ConfiguracionController;
use App\Http\Controllers\Api\GestionMenusController;
use App\Http\Controllers\Api\GestionProveedoresController;
use App\Http\Controllers\Api\InventarioController;
use App\Http\Controllers\Api\KardexController;
use App\Http\Controllers\Api\RegistroCajasController;
use App\Http\Controllers\Api\SolicitudesController;
use App\Http\Controllers\Api\UnidadController;
use App\Http\Controllers\Api\VenderController;
use App\Http\Controllers\Api\VentasController;
use App\Http\Controllers\Api\ComprasController;
use App\Http\Controllers\Api\ConsultasGenericas;
use App\Http\Controllers\Api\DeliveryController;
use App\Http\Controllers\Api\EmpresasAdminController;
use App\Http\Controllers\Api\EventosController;
use App\Http\Controllers\Api\FacturacionSunatController;
use App\Http\Controllers\Api\FeedBacksController;
use App\Http\Controllers\Api\FinanzasController;
use App\Http\Controllers\Api\GestionClienteController;
use App\Http\Controllers\Api\GoogleCalendarController;
use App\Http\Controllers\Api\MesasController;
use App\Http\Controllers\Api\MiPerfilController;
use App\Http\Controllers\Api\MoodleController;
use App\Http\Controllers\Api\NotificacionesController;
use App\Http\Controllers\Api\PedidosAppController;
use App\Http\Controllers\Api\PedidosWebController;
use App\Http\Controllers\Api\PeriodoNominaController;
use App\Http\Controllers\Api\PlanillaController;
use App\Http\Controllers\Api\PreventaController;
use App\Http\Controllers\Api\ReportesController;
use App\Http\Controllers\Api\SedesController;
use App\Http\Controllers\Api\VenderAppCliente;
use App\Http\Controllers\Api\WhatsAppController;
use App\Http\Controllers\Auth\GoogleController;
use Google\Service\AdSenseHost\Report;
use App\Http\Controllers\Api\PromocionesClienteController;
use App\Http\Controllers\Api\ReiniciarSistemaController;
use App\Http\Controllers\Api\ReportesPdfController;
use App\Http\Controllers\Api\ReservaMesasController;
use App\Http\Controllers\Auth\PasswordResetController;

Route::options('/{any}', function () {
    return response()->json([], 200, [
        'Access-Control-Allow-Origin' => '*',
        'Access-Control-Allow-Methods' => 'GET, POST, PUT, DELETE, OPTIONS',
        'Access-Control-Allow-Headers' => 'Content-Type, Authorization',
    ]);
})->where('any', '.*');

// RUTAS PARA LOGEARSE
Route::post('/login', [AuthController::class, 'login'])->name('login');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');

// RECUPERAR CONTRASEÑA
Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLinkEmail']);
Route::post('/reset-password', [PasswordResetController::class, 'reset']);


// RUTAS PARA LOGEARSE CON GOOGLE PARA UNA UNICA VEZ
Route::get('/auth/google/redirect', [GoogleController::class, 'redirectToGoogle']);
Route::get('/auth/google/callback', [GoogleController::class, 'handleGoogleCallback']);


// PARA CREAR EVENTSO CON SERVICIO DE GOOGLE CALENDAR
Route::middleware('auth:sanctum')->post('/crear-evento', [GoogleCalendarController::class, 'crearEvento']);


// Rutas que requieren autenticación mediante Sanctum
Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

Route::post('/webhook/whatsapp', [WhatsAppController::class, 'manejarMensaje']);
Route::get('/pedidosWsp', [WhatsAppController::class, 'obtenerPedidos']);

// PARA ENVIAR  FACTURAS
Route::get('/sunat/enviar-factura', [FacturacionSunatController::class, 'generarFactura']);


// PARA PROBAR REPORTES DE EXCEL
Route::get('/reporteVentas', [ReportesController::class, 'reporteVentasExcel']);
Route::get('/cajas2', [CajaController::class, 'getCajas']);

// RUTA DE PRUEBA SIN AUTH
Route::get('/comprasAll', [ComprasController::class, 'getCompras']);

// 🔥 LIMITE AUMENTADO A 500 PETICIONES POR MINUTO
Route::middleware('auth:sanctum', 'throttle:500,1')->group(function () {
    // RUTAS PARA REGISTRAR ASISTENCIA ENTRADA / SALIDA
    Route::post('/asistencia/ingreso', [AsistenciasController::class, 'ingreso']);
    Route::post('/asistencia/salida', [AsistenciasController::class, 'salida']);


    // RUTAS PARA ATENDER UN PEDIDO POR CHAT
    Route::get('/chat/{id}', [WhatsAppController::class, 'obtenerChats']);
    Route::post('/chat', [WhatsAppController::class, 'store']);

    Route::post('/almacen/add-stock', [AlmacenController::class, 'addStock']);

    // RUTAS PARA MIS NOTIFICACIONES
    Route::get('/notificaciones', [NotificacionesController::class, 'getNotificaciones']);
    Route::get('/notificacionesPrivadas', [NotificacionesController::class, 'getNotificacionesPrivadas']);
    Route::put('/notificaciones/cambiarEstado', [NotificacionesController::class, 'cambiarEstadoMisNotificaciones']);

    // MODULO CONFIGURACION
    Route::get('/configuraciones', [ConfiguracionController::class, 'getConfiguracion']);
    Route::get('/miPerfil', [ConfiguracionController::class, 'getMiPerfil']);
    Route::get('/configuracion/getMiEmpresa', [ConfiguracionController::class, 'getEmpresa']);
    Route::post('/configuracion/updateMiempresa', [ConfiguracionController::class, 'actualizarConfiguracion']);
    Route::get('/configuraciones/serieCorrelativo', [ConfiguracionController::class, 'getConfiSerieCorrelativo']);


    // CRUD PARA MI PERFIL ACTUALIZACION
    Route::post('/miPerfilUpdate', [MiPerfilController::class, 'actualizarPerfil']);
    Route::post('/miPerfilUpdate/cambiar-password', [MiPerfilController::class, 'cambiarPassword']);

    // CRUD CONFIGURACIONES GENERALES
    Route::post('/configMoneda', [ConfiguracionController::class, 'actualizarMoneda']);
    Route::post('/configZona', [ConfiguracionController::class, 'actualizarZonaHoraria']);


    // CRUD PARA LA SERIE Y CORRELATIVOS
    Route::get('/configuraciones/serieCorrelativo', [ConfiguracionController::class, 'getConfiSerieCorrelativo']);
    Route::post('/configuraciones/serieCorrelativo', [ConfiguracionController::class, 'saveSerieCorrelativo']);
    Route::put('configuraciones/serieCorrelativoDefault/{id}', [ConfiguracionController::class, 'ponerDefaultSerie']);
    Route::put('configuraciones/serieCorrelativoActivar/{id}', [ConfiguracionController::class, 'activarSerie']);
    Route::put('configuraciones/serieCorrelativoDesactivar/{id}', [ConfiguracionController::class, 'DesactivarSerie']);
    Route::put('configuraciones/serieCorrelativoActualizar', [ConfiguracionController::class, 'actualizarSerie']);

    // RUTAS PARA VENTAS 
    Route::get('/ventas', [VentasController::class, 'getVentas']);

    // RUTAS PARA EL REGISTRO DE CAJAS - MODULO VENTAS
    Route::get('/cajasTools', [RegistroCajasController::class, 'getCajasAll']);
    Route::get('/registrosCajas', [RegistroCajasController::class, 'getRegistrosCajas']);

    // RUTAS PARA  SOLICITUDES  - MODULO VENTAS
    Route::get('/solicitudes', [SolicitudesController::class, 'getSolicitudes']);
    Route::delete('/solicitudes/{id}', [SolicitudesController::class, 'elimiarmiSolicitud']);
    Route::put('/solicitudes/{id}', [SolicitudesController::class, 'actualizarMiSolicitud']);

    // RUTAS PARA AJUSTES DE VENTAS - MODULOS VENTAS
    Route::get('/metodos-pagos', [AjusteVentasController::class, 'getMetodosPagosAll']);
    Route::post('/metodos-pagos', [AjusteVentasController::class, 'guardarMetodoPago']);
    Route::delete('/metodos-pagos/{id}', [AjusteVentasController::class, 'deleteMetodoPago']);
    Route::put('/metodos-pagos/{id}', [AjusteVentasController::class, 'updateMetodoPago']);

    // CAMBIAR ESTADO DE SOLCIITUD -DESDE MODULO ALMACEN 

    Route::post('/solicitudes/cambioEstado', [SolicitudesController::class, 'changeState']);

    // ==========================================================

    Route::get('/misSolicitudes', [SolicitudesController::class, 'getMisSolicitudes']);
    Route::post('/misSolicitudes', [SolicitudesController::class, 'registrarSolicitud']);
    Route::post('/misSolicitudes/solicitudAddExterna', [SolicitudesController::class, 'solicitudAddExterna']);


    // CRUD PARA GESTION DE MESAS
    Route::get('/mesasAll', [MesasController::class, 'getMesasAll']);
    Route::put('/mesas/{id}', [MesasController::class, 'updateMesa']);
    Route::post('/mesas', [MesasController::class, 'storeMesa']);
    Route::delete('/mesas/{id}', [MesasController::class, 'deleteMesas']);
    Route::put('/mesas/plano', [MesasController::class, 'guardarPlano']);


    // =========================FIN RUTAS DE VENTAS====================================

    // RUTAS PARA COMPRAS 
    Route::get('/compras', [ComprasController::class, 'getCompras']);
    Route::post('/compras', [ComprasController::class, 'storeCompra']);
    Route::delete('/compras/{idCompra}', [ComprasController::class, 'eliminarCompra']);


    // RUTAS PARA PEDIDOS WEB KANBAN
    Route::get('/pedidosPendientes', [PedidosWebController::class, 'getPedidosPendientes']);
    Route::get('/pedidosEnProceso', [PedidosWebController::class, 'getPedidosEnProceso']);
    Route::get('/pedidosListos', [PedidosWebController::class, 'getPedidosListos']);

    // RUTAS DE PEDIDOS PARA LE DELIVERY
    Route::get('/pedidosAsignados', [PedidosWebController::class, 'getPedidosAsignados']);
    Route::get('/pedidosEnCamino', [PedidosWebController::class, 'getPedidosEnCamino']);
    Route::put('/pedidosPendientes/cambiarEstado', [PedidosWebController::class, 'cambiarEstado']);
    Route::post('/pedidosWeb/asignarRepartidor', [PedidosWebController::class, 'asignarRepartidor']);
    Route::get('/delivery/pedidos-asignados', [PedidosWebController::class, 'pedidosAsignadosRepartidor']);
    Route::put('/delivery/quitarRider/{id}', [PedidosWebController::class, 'pedidosQuitarRepartidor']);
    Route::put('/delivery/updateUbicacionRider', [PedidosWebController::class, 'pedidoUbicacionRider']);
    Route::get('/delivery/misEntregas', [PedidosWebController::class, 'getMisEntregas']);

    // RUTAS ACCIOENS PEDIDOS
    Route::get('/pedidosWeb/{id}', [PedidosWebController::class, 'getPedidosWeb']);
    Route::post('/pedidosWeb/notificarCliente', [PedidosWebController::class, 'notificarEstadoCliente']);



    // RUTAS PARA KARDEX 
    Route::get('/kardex', [KardexController::class, 'getKardex']);


    //RUTAS PARA INVENTARIO
    Route::get('/inventario', [InventarioController::class, 'getInventario']);
    Route::post('/inventario/{id}', [InventarioController::class, 'updateInventario']);

    Route::put('/inventario/activar/{id}', [InventarioController::class, 'activarInventario']);
    Route::put('/inventario/desactivar/{id}', [InventarioController::class, 'desactivarInventario']);

    Route::delete('/inventario/{id}', [InventarioController::class, 'deleteProduInventario']);



    // RUTAS PARA MODULO USUARIO
    Route::get('/usuarios', [UsuarioController::class, 'showUser']);
    Route::post('/storeUsuario', [UsuarioController::class, 'guardarUsuario']);
    Route::get('/getUsuarioById/{id}', [UsuarioController::class, 'getUsuarioById']);
    Route::post('/updateUsuario/{id}', [UsuarioController::class, 'updateUsuario']);
    Route::post('/usuarios/eliminar/{id}', [UsuarioController::class, 'eliminarUsuario']);
    Route::post('/usuarios/activar/{id}', [UsuarioController::class, 'activarUsuario']);
    Route::get('/usuarios/estadisticas', [UsuarioController::class, 'estadisticas']);
    Route::post('/usuario/cambiar-sede', [UsuarioController::class, 'cambiarSede']);


    // RUTAS PARA ALMACEN
    Route::get('/almacen', [AlmacenController::class, 'showAlmacen']);
    Route::put('/almacen/{id}', [AlmacenController::class, 'acualizarProducto']);
    Route::post('/almacen/save', [AlmacenController::class, 'saveAlmacen']);
    Route::post('/almacen/eliminar/{id}', [AlmacenController::class, 'eliminarActivo']);
    Route::post('/almacen/activar/{id}', [AlmacenController::class, 'activarActivo']);
    Route::post('/almacen/transferirInventario', [AlmacenController::class, 'transferirToinventario']);
    Route::post('/almacen/importar-masivo', [AlmacenController::class, 'importarMasivo']);
    // RUTAS PARA OBTENER CARGOS,SALARIOS,AREAS, UNIDAD, CATEGORIA
    Route::get('/areas', [AreaController::class, 'getAreas']);
    Route::get('/areasAll', [AreaController::class, 'getAreasAll']);
    Route::get('/contrato', [PlanillaController::class, 'getTipoContrato']);
    Route::get('/deducciones', [PlanillaController::class, 'getDeducciones']);
    Route::get('/bonificaciones', [PlanillaController::class, 'getBonificaciones']);


    // RUTAS PARA OBTENER LA CATEGORIAS DE ALMACEN
    Route::get('/categorias', [CategoriasController::class, 'getCategorias']);
    Route::post('/categorias', [CategoriasController::class, 'saveCategorias']);
    Route::get('/categoriasAlmacen', [CategoriasController::class, 'getCategoriasAll']);
    Route::put('/categorias-estado/{id}', [AjustesAlmacenController::class, 'updateCategoriaEstado']);

    // RUTAS PARA OBTENER UNIDADES DE MEDIDA

    Route::get('/unidadMedida', [UnidadController::class, 'getUnidadMedida']);
    Route::post('/unidadMedida', [UnidadController::class, 'saveUnidadMedida']);

    Route::get('/unidadMedidaAll', [UnidadController::class, 'getUnidadMedidaAll']);
    Route::put('/unidadMedida-estado/{id}', [AjustesUniMedidaController::class, 'updateUniMedidaEstado']);


    Route::get('/departamento', [PlanillaController::class, 'getDepartamento']);
    Route::get('/provincia/{idDepartamento}', [PlanillaController::class, 'getProvincia']);
    Route::get('/distrito/{idProvincia}', [PlanillaController::class, 'getDistrito']);

    Route::get('/cargos', [CargoController::class, 'getCargos']);
    Route::get('/getSalarioCargo/{id}', [CargoController::class, 'getSalarioCargo']);
    Route::get('/horarios', [HorarioController::class, 'getHorarios']);

    // RUTAS CRUD PAR AREAS Y CARGOS
    Route::get('/areasAll', [AreaController::class, 'getAreasAll']);
    Route::post('/areasAll', [AreaController::class, 'saveArea']);

    // RUTAS PAARA SEDES

    Route::get('/sedesAll', [SedesController::class, 'getSedes']);
    Route::post('/sedes', [SedesController::class, 'saveSedes']);
    Route::put('/sedes/{id}', [SedesController::class, 'upDateSedes']);
    Route::put('/sedesDesactivar/{id}', [SedesController::class, 'desactivarSede']);
    Route::put('/sedesActivar/{id}', [SedesController::class, 'activarSede']);


    // RUTAS PARA CARGOS Y ROLES
    Route::get('/rolesAll', [CargoController::class, 'getRolesAll']);
    Route::get('/cargosAll', [CargoController::class, 'getCargosAll']);
    Route::post('/cargosAll', [CargoController::class, 'saveCargos']);
    Route::put('/cargosAll', [CargoController::class, 'updateCargos']);


    // RUTAS PARA CAJAS
    Route::get('/cajas', [CajaController::class, 'getCajas']);
    Route::post('/cajas', [CajaController::class, 'saveCaja']);
    Route::put('/cajasUpdate/{id}', [CajaController::class, 'updateCaja']);
    Route::put('/cajas/{id}', [CajaController::class, 'suspenderCaja']);
    Route::put('/cajasActivar/{id}', [CajaController::class, 'activarCaja']);

    Route::get('/cajasAll', [CajaController::class, 'getCajasAll']);

    Route::post('/cajas/storeCajaApertura', [CajaController::class, 'storeCajaApertura']);
    Route::get('/caja/getCajaClose/{id}', [CajaController::class, 'getCajaClose']);
    Route::put('/cajas/closeCaja/{id}', [CajaController::class, 'closeCaja']);
    Route::get('/cajas/verificarActiva', [CajaController::class, 'verificarCajaAbierta']);


    // RUTAS PARA AGREGAR A PREVENTA UNA MESA o RESERVAR
    Route::get('/vender/getMesas', [VenderController::class, 'getMesas']);
    Route::get('/vender/reservas', [ReservaMesasController::class, 'index']);
    Route::post('/vender/reservas', [ReservaMesasController::class, 'store']);
    Route::put('/vender/reservas/{id}', [ReservaMesasController::class, 'update']);
    Route::delete('/vender/reservas/{id}', [ReservaMesasController::class, 'destroy']);
    // ---

    // RUTAS PARA REALIZAR VENTAS O VENDER
    Route::get('/vender/getPlatos', [VenderController::class, 'getPlatos']);
    Route::post('/vender/addPlatosPreVentaMesa', [PreventaController::class, 'addPlatosPreVentaMesa']);
    Route::get('/vender/getPreventaMesa/{idMesa}/{idCaja}', [VenderController::class, 'getPreventaMesa']);
    Route::delete('/vender/eliminarPreventaMesa/{idMesa}', [VenderController::class, 'eliminarPreventaMesa']);
    Route::get('/vender/mesasDisponibles', [VenderController::class, 'getMesasFree']);
    Route::put('/vender/transferirToMesa/{idMesa}', [VenderController::class, 'transferirToMesa']);
    Route::delete('/vender/preventa/deletePlatoPreventa/{idProducto}/{idMesa}', [VenderController::class, 'deletePlatoPreventa']);
    Route::post('/vender/preventa/realizarVenta', [VenderController::class, 'venderTodo']);

    Route::put('/vender/preventa/actualizarCantidad/{idPlato}/{idMesa}', [VenderController::class, 'actualizarCantidad']);

    // IMPRESION NORMAL
    Route::post('/vender/imprimirGenerico', [VenderController::class, 'imprimirGenerico']);
    Route::post('/vender/imprimirCocina', [VenderController::class, 'imprimirCocina']);
    Route::post('/cajas/imprimirCierre', [CajaController::class, 'imprimirCierre']);

    // CONSULTA USUARIO PARA VENDER
    Route::get('/consultar-documento/{tipo}/{numero}', [ConsultasGenericas::class, 'ConsultaDatosUsuario']);
    // RUTAS PARA VISTA DE COCINA
    Route::get('/getPedidoCocina', [CocinaController::class, 'getPedidoCocina']);
    Route::put('/pedidoCocina/{id}', [CocinaController::class, 'cambiarEstadoCocina'])->middleware('throttle:150,1');


    // RUTAS PARA MODULO PLANILLA - RECURSOS HUMANOS

    Route::get('/getPlanilla', [PlanillaController::class, 'getPlanilla']);
    Route::get('/nominaEmpleado/{id}', [PlanillaController::class, 'getEmpleadoPerfil']);
    Route::post('/planilla', [PlanillaController::class, 'registroPlanillaEmpleado']);
    Route::get('/validaNomina', [PeriodoNominaController::class, 'getDatosParaResolverNomina']);
    Route::put('/periodoNomina/iniciarValidacion/{idPeriodo}', [PlanillaController::class, 'iniciarValidacion']);
    Route::post('/periodoNomina/realizarPago/{idPeriodo}', [PlanillaController::class, 'validarNominaCompleta']);

    // RUTAS PARA ASISTENCIA
    Route::get('/asistencia', [AsistenciasController::class, 'getAsistencia']);
    Route::get('/asistenciaList', [AsistenciasController::class, 'getRegistroAsistencias']);

    // RUTAS PARA HORAS EXTRAS - PLANILLA
    Route::get('/horasExtras', [PlanillaController::class, 'getHorasExtras']);
    Route::post('/horasExtras', [PlanillaController::class, 'storeHorasExtras']);
    Route::delete('/horasExtras/{id}', [PlanillaController::class, 'deleteHorasExtras']);
    Route::put('/horasExtras/{id}', [PlanillaController::class, 'upDateHorasExtras']);


    // RUTAS PARA AdelantoSueldo - PLANILLA
    Route::get('/adelantoSueldo', [PlanillaController::class, 'getAdelandoSueldo']);
    Route::post('/adelantoSueldo', [PlanillaController::class, 'storeAdelantoSueldo']);
    Route::post('/adelantoSueldo/pagar', [PlanillaController::class, 'confirmarPagoAdelantoSueldo']);

    // RUTAS PARA VACACIONES - PLANILLA
    Route::get('vacaciones', [PlanillaController::class, 'getVacaciones']);
    Route::post('vacaciones', [PlanillaController::class, 'storeVacaciones']);
    Route::post('vacaciones/venderDias', [PlanillaController::class, 'venderDias']);

    // RUTAS PARA AJUSTES DE PLANILLA
    Route::get('/ajustesPlanilla', [AjustesPlanillasController::class, 'getAjustesPlanilla']);

    // RUTAS PARA AJUSTER DE PRIODOS DE NOMINA
    Route::get('/periodoNomina', [PeriodoNominaController::class, 'getPeriodoNomina']);
    Route::post('/periodoNomina', [PeriodoNominaController::class, 'savePeriodoNomina']);
    Route::put('/periodoNomina/{idPeriodo}', [PeriodoNominaController::class, 'updatePeriodoNomina']);
    Route::delete('/periodoNomina/{idPeriodo}', [PeriodoNominaController::class, 'deletePeriodoNomina']);

    // RUTAS PARA AJUSTER DE bonificaciones - PLANILLA
    Route::get('/bonificacionesAll', [AjustesPlanillasController::class, 'getBonificacionesAll']);
    Route::post('/bonificaciones', [AjustesPlanillasController::class, 'storeBonificaciones']);
    Route::put('/bonificaciones/{id}', [AjustesPlanillasController::class, 'suspendBonificaciones']);
    Route::put('/bonificaciones/activar/{id}', [AjustesPlanillasController::class, 'activarBonificaciones']);
    Route::put('/bonificaciones/editar/{id}', [AjustesPlanillasController::class, 'updateBonificacion']);

    // RUTAS PARA AJUSTER DE DEDUCCION - PLANILLA
    Route::get('/deduccionesAll', [AjustesPlanillasController::class, 'getDeduccionesAll']);
    Route::post('/deducciones', [AjustesPlanillasController::class, 'storeDeducciones']);
    Route::put('/deducciones/{id}', [AjustesPlanillasController::class, 'suspendDeducciones']);
    Route::put('/deducciones/activar/{id}', [AjustesPlanillasController::class, 'activarDeducciones']);
    Route::put('/deducciones/editar/{id}', [AjustesPlanillasController::class, 'updateDeducciones']);

    // RUTAS PARA AJUSTER DE HORARIO - PLANILLA
    Route::get('/horariosAll', [AjustesPlanillasController::class, 'getHorarioAll']);
    Route::post('/horarios', [AjustesPlanillasController::class, 'storeHorarios']);
    Route::put('/horarios/{id}', [AjustesPlanillasController::class, 'suspendHorarios']);
    Route::put('/horarios/activar/{id}', [AjustesPlanillasController::class, 'activarHorarios']);
    Route::put('/horarios/editar/{id}', [AjustesPlanillasController::class, 'updateHorarios']);


    // GESTION DE PLATOS Y CATEGORIAS
    Route::get('/gestionPlatos/getPlatos', [GestionMenusController::class, 'getPlatos']);
    Route::post('/gestionPlatos/addPlatos', [GestionMenusController::class, 'addPlatos']);
    Route::put('/gestionPlatos/updatePlato/{id}', [GestionMenusController::class, 'updatePlato']);
    Route::put('/gestionPlatos/updateEstadoWebPlato/{id}/{estado}', [GestionMenusController::class, 'updateEnWebPlato']);

    Route::get('/gestionPlatos/getCategoria', [GestionMenusController::class, 'getCategoria']);
    Route::get('/gestionPlatos/getCategoriaTrue', [GestionMenusController::class, 'getCategoriaTrue']);
    Route::post('/gestionPlatos/registerCategoria', [GestionMenusController::class, 'registerCategoria']);
    Route::put('/gestionPlatos/updateCategoria/{id}', [GestionMenusController::class, 'updateCategoria']);
    Route::get('/gestionPlatos/deleteCategoria/{id}', [GestionMenusController::class, 'deleteCategoria']);
    Route::get('/gestionPlatos/activarCategoria/{id}', [GestionMenusController::class, 'activarCategoria']);

    // GESTION DE COMBOS
    Route::post('/combos', [CombosController::class, 'registerCombo']);
    Route::put('/combos/{id}', [CombosController::class, 'updateCombo']);

    Route::put('/combos/desactivar/{id}', [CombosController::class, 'desactivarCombo']);
    Route::put('/combos/activar/{id}', [CombosController::class, 'activarCombo']);
    Route::get('/combos/ia', [CombosController::class, 'generarComboIA']);

    // GSTIONDE POROVEDORES
    Route::get('/proveedores/getProveedores', [GestionProveedoresController::class, 'getProveedores']);
    Route::post('/proveedores/addProveedores', [GestionProveedoresController::class, 'addProveedores']);
    Route::put('/proveedores/updateProveedores/{id}', [GestionProveedoresController::class, 'updateProveedores']);
    Route::delete('/proveedores/deleteProveedor/{id}', [GestionProveedoresController::class, 'deleteProveedor']);
    Route::put('/proveedores/activarProveedor/{id}', [GestionProveedoresController::class, 'activarProveedor']);

    // MODULO FINANZAS 
    Route::get('/finazas/getInformes', [FinanzasController::class, 'getInformes']);

    // MODULO FINANZAS - LIBRO DIARIO
    Route::get('/libroDiario', [FinanzasController::class, 'getLibroDiario']);
    Route::post('/finanzas/cargarLibroMayor', [FinanzasController::class, 'cargarLibroMayor']);
    Route::post('/finanzas/cierreVentasAnual', [FinanzasController::class, 'procesarCierreVentasAnual']);
    // MODULO FINANZAS - LIBRO MAYOR
    Route::get('/libroMayor', [FinanzasController::class, 'getLibroMayor']);
    Route::post('/finanzas/cierreEjercicio', [FinanzasController::class, 'cierreEjercicio']);

    // MODULO FINANZAS - CUENTAS POR COBRAR
    Route::get('/cuentasPorCobrar', [FinanzasController::class, 'getCuentasPorCobrar']);
    Route::put('/cuentasPorCobrar/pagarCuota/{id}', [FinanzasController::class, 'marcarPagada']);
    Route::get('/cuentasPorCobrar/descargarDetalles/{id}', [FinanzasController::class, 'descargarDetallesCuentasPorCobrar']);

    // MODULO FINANZAS - CUENTAS POR PAGAR
    Route::get('/cuentasPorPagar', [FinanzasController::class, 'getCuentasPorPagar']);
    Route::put('/cuentasPorPagar/pagarCuota/{id}', [FinanzasController::class, 'pagarCuota']);
    Route::get('/cuentasPorPagar/descargarDetalles/{id}', [FinanzasController::class, 'descargarDetallesCuentasPorPagar']);


    // FINANAS- FIRMAR DOCUMENTOS PDF
    Route::post('/firmar-solicitud', [FinanzasController::class, 'addImageToPdf']);
    Route::get('/getDocFirmados', [FinanzasController::class, 'getDocFirmados']);
    Route::delete('/borrarDocumentoFirmado/{id}', [FinanzasController::class, 'borrarDocumento']);

    // MODULO FINANZAS - PRESUPUESTACION
    Route::get('/presupuestos', [FinanzasController::class, 'getPresupuestacion']);


    // MODULO INCIDENCIAS Y EVENTOS
    Route::get('/eventos', [EventosController::class, 'getEventos']);

    // ENDPOINT PARA TODOS LOS REPORTES DE MODULOS      
    Route::post('/reportes/google-sheet', [ReportesController::class, 'generarReporteGoogleSheets']);
    Route::post('/reportes/clasico', [ReportesController::class, 'generarReporteClasico']);


    // ENDPOINT PARA OBTENER CALCULOS DE IA o LOGICA
    Route::get('/ventasIA', [VentasController::class, 'getVentasIA']);
    Route::post('/recomendaciones', [VentasController::class, 'generarRecomendaciones']);



    // MODULOS PARA DELIVERY
    Route::get('/delivery/promociones', [DeliveryController::class, 'getPromociones']);
    Route::post('/delivery/promociones', [DeliveryController::class, 'savePromociones']);
    Route::post('/delivery/promociones/update/{id}', [DeliveryController::class, 'updatePromociones']);
    Route::put('/delivery/promociones/{id}', [DeliveryController::class, 'updateEstadoPromociones']);
    Route::delete('/delivery/promociones/{id}', [DeliveryController::class, 'deletePromociones']);


    // CRUD ZONA Y TARIFAS

    Route::post('delivery/zona-tarifa', [DeliveryController::class, 'saveConfiguracionZonas']);
    Route::put('delivery/zona-tarifa-estado/{id}', [DeliveryController::class, 'updateEstadoZonas']);
    Route::put('delivery/zona-tarifa/{id}', [DeliveryController::class, 'updateConfiguracionZonas']);
    Route::delete('delivery/zona-tarifa/{id}', [DeliveryController::class, 'deleteConfiguracionZonas']);

    // CRUD REPARTIDORES DELIVERIE
    Route::get('delivery/repartidores', [DeliveryController::class, 'getRepartidores']);
    Route::put('delivery/repartidores-estado/{id}', [DeliveryController::class, 'updateEstadoRepartidores']);
    Route::put('delivery/repartidores/{id}', [DeliveryController::class, 'updateRepartidores']);
    Route::delete('delivery/repartidores/{id}', [DeliveryController::class, 'deleteRepartidores']);

    // CRUD PARA BANNER
    Route::get('delivery/banners', [DeliveryController::class, 'getBanners']);
    Route::post('delivery/bannerPromo', [DeliveryController::class, 'storeBanner']);
    Route::put('delivery/bannerPromo/{id}', [DeliveryController::class, 'updateBanner']);
    Route::patch('delivery/bannerPromo/{id}/status', [DeliveryController::class, 'updateBanner']);
    Route::delete('/delivery/bannerPromo/{id}', [DeliveryController::class, 'deleteBanner']);

    // CRUD PARA CLIENTES - MODULE
    Route::prefix('clientes')->controller(GestionClienteController::class)->group(function () {
        Route::get('/metricas-dashboard', 'getMetricasDashboard');
        Route::get('/', 'getClientes');
    });
    Route::prefix('feedbacks')->controller(FeedBacksController::class)->group(function () {
        Route::get('/', 'getFeedbacks');
        Route::get('/indicadores', 'getAllFeedBack');
    });

    Route::prefix('campanasPromos')->controller(CampañasController::class)->group(function () {
        Route::get('/', 'getCampanasPromo');
        Route::post('/', 'saveCampanasPromo');
        Route::put('/{id}', 'updateCampanasPromo');
        Route::delete('/{id}', 'deleteCampanasPromo');
    });

    // ========================================================

    // RUTAS PARA EL MODULO DE CONFIGURACION

    // INTEGRACIONES
    Route::put('/configuraciones/{id}', [ConfiguracionController::class, 'configurarIntegracion']);
    Route::put('/configuracionesOpenAi/{id}', [ConfiguracionController::class, 'configurarOpenAi']);
    Route::put('/configuracionesGeminiAi/{id}', [ConfiguracionController::class, 'configuracionGeminiAi']);

    Route::put('/configuracionesTwilio/{id}', [ConfiguracionController::class, 'configurarTwilio']);
    Route::post('/configuracionesSunat/{id}', [ConfiguracionController::class, 'configurarSunat']);
    Route::put('/configuracionesTipoVenta/{id}', [ConfiguracionController::class, 'configurarTipoVenta']);


    Route::put('/activarServicio/{id}', [ConfiguracionController::class, 'activarServicio']);

    Route::get('/getEstadoConfig/{nombreConfi}', [ConfiguracionController::class, 'getEstadoConfig']);

    //ESTILOS CONFIGURAICON GENERALES
    Route::put('/estiloGeneral/{temaColor}', [ConfiguracionController::class, 'actualizarColorTema']);
    Route::put('/configIgv/{porcentaje}', [ConfiguracionController::class, 'actualizarIgv']);

    // RUTAS PARA TODOS LOS REPORTES A EXCEL

    Route::get('/reporteVentasTodo', [ReportesController::class, 'reporteVentasExcel']);
    Route::get('/reporteVentasHOY', [ReportesController::class, 'reporteVentasHOY']);
    Route::get('/reporteInventarioTodo', [ReportesController::class, 'reporteInventarioTodo']);
    Route::get('/reportePlatosTodos', [ReportesController::class, 'reportePlatosTodos']);
    Route::get('/reporteAlmacenTodo', [ReportesController::class, 'reporteAlmacenTodo']);
    Route::get('/reporteProveedores', [ReportesController::class, 'reporteProveedores']);
    Route::get('/reporteCompras', [ReportesController::class, 'reporteCompras']);
    Route::get('/reporteHorasExtras', [ReportesController::class, 'reporteHorasExtras']);
    Route::get('/reporteVacaciones', [ReportesController::class, 'reporteVacaciones']);
    Route::get('/reporteNomina/{periodo}', [ReportesController::class, 'reporteNomina']);


    // RUTAS PARA TODOS LOS REPORTESA PDF

    Route::get('/inventario/reporte-pdf', [ReportesPdfController::class, 'getReporteInventario']);

    // REPORTE DE CLIENTES
    Route::get('/reporteClientes', [ReportesController::class, 'reporteClientes']);
    ///////////////////////////////////////

    Route::get('/reporteUsuarios', [ReportesController::class, 'reporteUsuarios']);
    Route::get('/reporteAsistenciaHoy', [ReportesController::class, 'reporteAsistenciaHoy']);
    Route::get('/reporte/AsistenciaPersonalizada', [ReportesController::class, 'reporteAsistenciaPersonalizada']);


    Route::get('/reporteKardexExcelSalida', [ReportesController::class, 'reporteKardexSalida']);
    Route::get('/reporteKardexExcelEntrada', [ReportesController::class, 'reporteKardexEntrada']);



    // CRUD ACTUALIZACIONES PARA EL PROGRESO DE BINVENIDA
    Route::put('/empresasSteps/{estado}', [EmpresasAdminController::class, 'pasosCompletadosTours']);

    // ENDPOINTS PARA LOS AGENTES

    Route::post('/chatAgent/{agente}', [AgenteController::class, 'chatear']);

    // ENDPOINT PARA PRUEBA DE MOODLE
    Route::get('/moodle/consultar-curso', [MoodleController::class, 'generarAcciónConsultarCurso']);
});

// ======================================
// LOGIN Y CRUD PARA EL SUPERADMIN
// ======================================
Route::post('/login/superadmin', [AuthController::class, 'loginSuperAdmin']);

//  LIMITE AUMENTADO A 500 PETICIONES POR MINUTO
Route::middleware('auth:sanctum', 'throttle:500,1')->group(
    function () {
        Route::get('/superadmin/empresas', [EmpresasAdminController::class, 'getEmpresas']);
        Route::get('/superadmin/empresas/{id}', [EmpresasAdminController::class, 'getEmpresasId']);

        Route::post('/superadmin/empresas', [EmpresasAdminController::class, 'storeEmpresa']);
        Route::put('/superadmin/empresas/{id}', [EmpresasAdminController::class, 'updateEmpresa']);
        Route::post('/superadmin/empresas/{id}/modulos', [EmpresasAdminController::class, 'updateEmpresaModulos']);

        Route::post('/superadmin/reiniciarSistema', [ReiniciarSistemaController::class, 'reiniciarSistema']);

        // TERMINAR TUTORIAL
        Route::put('/superadmin/empresasSteps/complete-setup', [EmpresasAdminController::class, 'completeSetup']);
    }
);

// CONSULTAS PARA consutla y logearse con cliente google gmail
Route::get('/auth/google/redirect/cliente', [GoogleController::class, 'redirectToGoogleCliente']);
Route::get('/auth/google/callback/cliente', [GoogleController::class, 'handleGoogleCallbackCliente']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/cliente/direcciones', [ClienteController::class, 'getDirecciones']);

    Route::get('/cliente/perfil', [ClienteController::class, 'perfil']);
    Route::post('/cliente/logout', [ClienteController::class, 'logout']);
    Route::get('/cliente/metodosPagos', [ClienteController::class, 'getMetodosPagos']);
    Route::get('/cliente/direcciones', [ClienteController::class, 'getDirecciones']);

    // RUTAS PARA REALZIAR PAGO Y PEDIDOS
    Route::post('/cliente/pedidos/crear', [VenderAppCliente::class, 'Pagar']);
    Route::get('/cliente/misPedidos', [VenderAppCliente::class, 'getMisPedidos']);
    Route::get('/cliente/aplicarCupon/{codigo_cupon}', [VenderAppCliente::class, 'aplicarCupon']);

    // GESTION DE DIRECCIONES
    Route::post('/cliente/direcciones', [ClienteController::class, 'addDireccion']);
    Route::put('/cliente/direcciones/{id}', [ClienteController::class, 'updateDireccion']);
    Route::put('/cliente/direccionesPredeterminada/{id}', [ClienteController::class, 'updateDireccionPredeterminada']);
    Route::delete('/cliente/direcciones/{id}', [ClienteController::class, 'deleteDireccion']);

    // GESTION DATOS PERFIL CLIENTE
    Route::put('/cliente/telefono', [ClienteController::class, 'updateTelefono']);
    Route::get('/cliente/sedes', [SedesController::class, 'getSedesCliente']);

    // SELECCIONAR SEDE POR DEFECTO DEL CLIENTE
    Route::put('/cliente/seleccionar-sede/{id}', [ClienteController::class, 'updateSedePredeterminada']);


    // RUTAS PARA PROMOCIONES
    Route::get('/cliente/promociones/{idSede}', [PromocionesClienteController::class, 'getPromociones']);
    // RUTA PARA LOS BANNER
    Route::get('/cliente/bannerPromo/{idSede}', [PromocionesClienteController::class, 'getBannerPromo']);
    // RUTAS PARA NOTIFICACIONES
    Route::get('/cliente/notificaciones', [NotificacionesController::class, 'getNotificacionesCliente']);
    Route::put('/cliente/notificaciones/cambiarEstado', [NotificacionesController::class, 'cambiarEstadoNotificacion']);
});
Route::get('/cliente/configDeliveryEmpresa/{idSede}', [ConfiguracionController::class, 'getConfigDeliveryEmpresa']);
Route::get('/cliente/categoriasPlatos', [PedidosAppController::class, 'getCategorias']);
Route::get('/cliente/menu', [PedidosAppController::class, 'getMenu']);
Route::get('/cliente/empresa-datos', [ClienteController::class, 'getEmpresaDatos']);
