<?php

use App\Http\Controllers\AccessCodeController;
use App\Http\Controllers\Admin\AccessController;
use App\Http\Controllers\AdminAppController;
use App\Http\Controllers\RondaAuthController;
use App\Http\Controllers\StaffNoticeController;
use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\CleanupController;
use App\Http\Controllers\Admin\ComboController;
use App\Http\Controllers\Admin\CoreExtraController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\CustomerBehaviorController;
use App\Http\Controllers\Admin\CustomerController as AdminCustomerController;
use App\Http\Controllers\Admin\ExtrasByMonthController;
use App\Http\Controllers\Admin\FurnitureController;
use App\Http\Controllers\Admin\ConversationController;
use App\Http\Controllers\Admin\GhlTestController;
use App\Http\Controllers\Admin\HistoricalCustomersController;
use App\Http\Controllers\Admin\HistoricalImportController;
use App\Http\Controllers\Admin\ClosingExtensionController;
use App\Http\Controllers\Admin\LateArrivalSettingController;
use App\Http\Controllers\Admin\OfferController;
use App\Http\Controllers\Admin\PastSaleController;
use App\Http\Controllers\Admin\ProductAnalyticsController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\RateRuleController;
use App\Http\Controllers\Admin\RoomCategoryController;
use App\Http\Controllers\Admin\RoomController as AdminRoomController;
use App\Http\Controllers\Admin\SalesAnalystController;
use App\Http\Controllers\Admin\SalesRecordsController;
use App\Http\Controllers\Admin\ShiftController;
use App\Http\Controllers\Admin\ShortStaySettingController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\TvScreenSettingController;
use App\Http\Controllers\Admin\UpsellController;
use App\Http\Controllers\AseoSummaryController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BookingAddonController;
use App\Http\Controllers\BookingCancelController;
use App\Http\Controllers\BookingCheckInController;
use App\Http\Controllers\BookingCouponController;
use App\Http\Controllers\BookingDeleteController;
use App\Http\Controllers\BookingFinalizeController;
use App\Http\Controllers\BookingHoldController;
use App\Http\Controllers\BookingPassController;
use App\Http\Controllers\BookingPaymentInstructionsController;
use App\Http\Controllers\BookingReactivateController;
use App\Http\Controllers\BookingRealTimesController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CashRegisterController;
use App\Http\Controllers\CounterSaleController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\ContadorController;
use App\Http\Controllers\DailySalesDetailController;
use App\Http\Controllers\CouponProofController;
use App\Http\Controllers\CustomerLoyaltyController;
use App\Http\Controllers\DailyAseoController;
use App\Http\Controllers\DailySalesController;
use App\Http\Controllers\AttentionRequestController;
use App\Http\Controllers\GhlWebhookController;
use App\Http\Controllers\GuestReviewController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\HistoricalSaleDetailController;
use App\Http\Controllers\ImageResizeController;
use App\Http\Controllers\MercadoPagoController;
use App\Http\Controllers\MonthlySalesController;
use App\Http\Controllers\MucamaActivityController;
use App\Http\Controllers\MucamaAuthController;
use App\Http\Controllers\MucamaWorkController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PaymentDateController;
use App\Http\Controllers\PaymentDocumentController;
use App\Http\Controllers\PaymentRefundController;
use App\Http\Controllers\PublicBookingController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\RoomChangeController;
use App\Http\Controllers\ReservationSearchController;
use App\Http\Controllers\RoomBoardController;
use App\Http\Controllers\RoomClosingController;
use App\Http\Controllers\RoomInspectionController;
use App\Http\Controllers\RoomQrController;
use App\Http\Controllers\SaleDetailController;
use App\Http\Controllers\ShiftHandoverController;
use App\Http\Controllers\ShiftRoundController;
use App\Http\Controllers\ShiftNoteController;
use App\Http\Controllers\TvScreenController;
use App\Http\Middleware\ApplyHostView;
use App\Http\Middleware\CaptureAttribution;
use App\Services\Customers\NameSuggestions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('rooms.board');
});

// Público -- sin login, pensado para compartir el link con clientes.
Route::get('/img', [ImageResizeController::class, 'show'])->middleware('throttle:240,1,img.resize')->name('img.resize');
// Las páginas de entrada al catálogo guardan de dónde llegó el visitante (utm,
// anuncio de Meta, página de origen) para atribuirle la reserva.
Route::middleware(CaptureAttribution::class)->group(function () {
    Route::get('/catalogo', [CatalogController::class, 'index'])->name('catalog.index');
    Route::get('/catalogo/habitacion/{room}', [CatalogController::class, 'room'])->name('catalog.room');
    Route::get('/catalogo/reservar', [PublicBookingController::class, 'create'])->name('catalog.reserve');
});
Route::get('/catalogo/reservar/horarios', [PublicBookingController::class, 'times'])->middleware('throttle:30,1,catalog.reserve.times')->name('catalog.reserve.times');
Route::get('/catalogo/reservar/disponibilidad', [PublicBookingController::class, 'checkAvailability'])->middleware('throttle:30,1,catalog.reserve.availability')->name('catalog.reserve.availability');
Route::view('/privacidad', 'catalog.privacidad')->name('catalog.privacy');
// Pantalla del TV de recepción (combos y QR en loop): pública, solo lectura.
Route::get('/pantalla', [TvScreenController::class, 'show'])->name('tv.show');
Route::get('/pantalla/foto/{photo}', [TvScreenController::class, 'photo'])->name('tv.photo');
Route::post('/catalogo/reservar', [PublicBookingController::class, 'store'])->middleware('throttle:8,1,catalog.reserve.store')->name('catalog.reserve.store');
// pass_token, no code -- el código es secuencial por día (fácil de
// adivinar) y esta página muestra habitación, fecha, consumo y saldo sin
// pedir sesión.
Route::get('/catalogo/pagar/{token}', [MercadoPagoController::class, 'pay'])->middleware('throttle:10,1,catalog.pay')->name('catalog.pay');
Route::post('/webhooks/mercadopago', [MercadoPagoController::class, 'webhook'])->middleware('throttle:120,1,webhooks.mercadopago')->name('webhooks.mercadopago');
Route::post('/webhooks/ghl/marketing-baja', [GhlWebhookController::class, 'marketingOptOut'])->middleware('throttle:60,1,webhooks.ghl')->name('webhooks.ghl.marketing_optout');
Route::post('/webhooks/ghl/atencion', [AttentionRequestController::class, 'store'])->middleware('throttle:60,1,webhooks.ghl.attention')->name('webhooks.ghl.attention');
// Cotización de grupo que se le manda al cliente, con su botón de pago.
Route::get('/cotizacion/{token}', [App\Http\Controllers\QuotePublicController::class, 'show'])->middleware('throttle:30,1,quotes.show')->name('quotes.show');
Route::get('/cotizacion/{token}/pagar', [App\Http\Controllers\QuotePublicController::class, 'pay'])->middleware('throttle:10,1,quotes.pay')->name('quotes.pay');
Route::get('/catalogo/reservado/{token}', [PublicBookingController::class, 'booked'])->name('catalog.booked');
// El pase PDF se manda directo al cliente por WhatsApp (ver el botón de
// "instrucciones de pago" en reservations/show) -- tiene que poder abrirlo
// sin loguearse. Usa pass_token (aleatorio) y NO code (secuencial por día,
// fácil de adivinar probando números cercanos) como token de acceso.
Route::get('/reservas/pase/{token}', [BookingPassController::class, 'preview'])->name('bookings.pass.preview');
Route::get('/reservas/pase/{token}/pdf', [BookingPassController::class, 'download'])->name('bookings.pass.pdf');

// Opinión del huésped -- 4-5 estrellas va directo a Google, 0-3 se queda
// adentro (ver GuestReviewController). {token} (pass_token, no el código) es
// opcional: el QR fijo de recepción no viene de una reserva puntual, el link
// post-check-out sí.
Route::get('/opinion/{token?}', [GuestReviewController::class, 'create'])->name('reviews.create');
Route::post('/opinion/{token?}', [GuestReviewController::class, 'store'])->middleware('throttle:10,1,reviews.store')->name('reviews.store');
Route::get('/opinion/{review}/comentario', [GuestReviewController::class, 'editComment'])->name('reviews.comment.edit');
Route::post('/opinion/{review}/comentario', [GuestReviewController::class, 'updateComment'])->middleware('throttle:10,1,reviews.comment.update')->name('reviews.comment.update');
Route::get('/opinion/{review}/gracias', [GuestReviewController::class, 'thanks'])->name('reviews.thanks');
Route::get('/opinion/{review}/google', [GuestReviewController::class, 'toGoogle'])->middleware('throttle:20,1,reviews.google')->name('reviews.google');

// QR pegado en la puerta de cada habitación + panel general de mucamas --
// login liviano por PIN (ver MucamaAuthController), no el guard de auth()
// del panel interno (Staff no es un usuario del sistema).
Route::get('/qr/mucamas/entrar', [MucamaAuthController::class, 'showLogin'])->name('mucamas.login');
Route::post('/qr/mucamas/entrar', [MucamaAuthController::class, 'login'])->middleware('throttle:15,1,mucamas.login.store')->name('mucamas.login.store');
Route::post('/qr/mucamas/salir', [MucamaAuthController::class, 'logout'])->name('mucamas.logout');

// Foto de la credencial desde el celular: el QR del check-in lleva un enlace firmado y temporal, sin iniciar sesión.
Route::get('/credencial/{code}', [CouponProofController::class, 'create'])->middleware(['signed', 'throttle:30,1,coupon_proof.phone'])->name('coupon_proof.phone');
Route::post('/credencial/{code}', [CouponProofController::class, 'store'])->middleware(['signed', 'throttle:10,1,coupon_proof.phone.store'])->name('coupon_proof.phone.store');
Route::get('/qr/habitacion/{room}', [RoomQrController::class, 'show'])->name('rooms.qr.show');
Route::get('/qr/habitacion/{room}/imagen.png', [RoomQrController::class, 'image'])->name('rooms.qr.image');
Route::post('/qr/habitacion/{room}/aseo', [RoomQrController::class, 'reportAseo'])->middleware(['throttle:20,1,rooms.qr.report_aseo', 'mucama'])->name('rooms.qr.report_aseo');
Route::post('/qr/habitacion/{room}/confirmar', [RoomQrController::class, 'confirmRoomReady'])->middleware(['throttle:20,1,rooms.qr.confirm_ready', 'mucama'])->name('rooms.qr.confirm_ready');
Route::get('/qr/mucamas/turno/{accion}/escanear', [App\Http\Controllers\MucamaShiftController::class, 'scan'])->where('accion', 'iniciar|terminar')->middleware('mucama')->name('mucamas.shift.scan');
Route::post('/qr/mucamas/turno/escaneo', [App\Http\Controllers\MucamaShiftController::class, 'confirmScan'])->middleware(['throttle:30,1,mucamas.shift.scan.confirm', 'mucama'])->name('mucamas.shift.scan.confirm');
Route::post('/qr/mucamas/turno/iniciar', [App\Http\Controllers\MucamaShiftController::class, 'start'])->middleware(['throttle:30,1,mucamas.shift.start', 'mucama'])->name('mucamas.shift.start');
Route::post('/qr/mucamas/turno/terminar', [App\Http\Controllers\MucamaShiftController::class, 'end'])->middleware(['throttle:30,1,mucamas.shift.end', 'mucama'])->name('mucamas.shift.end');
Route::get('/qr/mucamas/aseo/{room}/escanear/{accion}', [MucamaWorkController::class, 'scan'])->where('accion', 'empezar|terminar')->middleware('mucama')->name('mucamas.work.scan');
Route::post('/qr/mucamas/aseo/{room}/escaneo', [MucamaWorkController::class, 'confirmScan'])->middleware(['throttle:30,1,mucamas.work.scan.confirm', 'mucama'])->name('mucamas.work.scan.confirm');
Route::post('/qr/mucamas/aseo/{room}/empezar', [MucamaWorkController::class, 'start'])->middleware(['throttle:30,1,mucamas.work.start', 'mucama'])->name('mucamas.work.start');
Route::post('/qr/mucamas/aseo/{room}/terminar', [MucamaWorkController::class, 'finish'])->middleware(['throttle:30,1,mucamas.work.finish', 'mucama'])->name('mucamas.work.finish');
Route::post('/qr/mucamas/mantencion/{inspection}/corregido', [MucamaWorkController::class, 'resolveMaintenance'])->middleware(['throttle:20,1,mucamas.maintenance.resolve', 'mucama'])->name('mucamas.maintenance.resolve');
Route::post('/qr/mucamas/mantencion/{inspection}/faltan-insumos', [MucamaWorkController::class, 'reportShortage'])->middleware(['throttle:20,1,mucamas.maintenance.shortage', 'mucama'])->name('mucamas.maintenance.shortage');
Route::post('/qr/mucamas/novedad/{note}/entendido', [MucamaWorkController::class, 'acknowledgeNote'])->middleware(['throttle:40,1,mucamas.note.ack', 'mucama'])->name('mucamas.work.note.ack');
Route::post('/qr/mucamas/novedad', [MucamaWorkController::class, 'note'])->middleware(['throttle:20,1,mucamas.note', 'mucama'])->name('mucamas.work.note');
Route::get('/qr/mucamas', [RoomQrController::class, 'mucamaPanel'])->middleware('mucama')->name('rooms.qr.mucama_panel');
Route::get('/qr/mucamas/imagen.png', [RoomQrController::class, 'mucamaPanelImage'])->name('rooms.qr.mucama_panel_image');
Route::get('/avisos/pendientes', [StaffNoticeController::class, 'pending'])->middleware('throttle:60,1,staff_notices.pending')->name('staff_notices.pending');
Route::post('/avisos/{notice}/leido', [StaffNoticeController::class, 'read'])->middleware('throttle:60,1,staff_notices.read')->name('staff_notices.read');
Route::get('/ronda-de-turno/entrar', [RondaAuthController::class, 'showLogin'])->name('ronda.login');
Route::post('/ronda-de-turno/entrar', [RondaAuthController::class, 'login'])->middleware('throttle:10,1,ronda.login.store')->name('ronda.login.store');
Route::post('/ronda-de-turno/salir', [RondaAuthController::class, 'logout'])->name('ronda.logout');
Route::get('/qr/ronda-de-turno/imagen.png', [RoomQrController::class, 'shiftRoundImage'])->name('rooms.qr.shift_round_image');

Route::get('/login', [LoginController::class, 'create'])->middleware('guest')->name('login');
Route::post('/login', [LoginController::class, 'store'])->middleware(['guest', 'throttle:8,1,login.store'])->name('login.store');
Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

// Vista de anfitrión: ver ApplyHostView. Entrar exige ser soporte; salir solo devuelve a la cuenta real.
Route::post('/vista-anfitrion', function (Request $request) {
    $request->session()->put(ApplyHostView::SESSION_KEY, true);

    return redirect()->route('rooms.board');
})->middleware(['auth', 'role:soporte'])->name('host_view.start');
Route::post('/vista-anfitrion/salir', function (Request $request) {
    $request->session()->forget(ApplyHostView::SESSION_KEY);

    return redirect()->route('rooms.board');
})->middleware('auth')->name('host_view.stop');

// Entrega de turno del anfitrión (caja chica + stock). Fuera de 'section':
// tiene que poder hacerla aunque su perfil no vea Caja ni Productos.
Route::middleware(['auth', 'role:administrador'])->group(function () {
    Route::get('/panel', [AdminAppController::class, 'index'])->name('admin_app.index');
    Route::get('/panel/pulso', [AdminAppController::class, 'pulse'])->name('admin_app.pulse');
    Route::post('/panel/push', [AdminAppController::class, 'subscribe'])->middleware('throttle:10,1,admin_app.push')->name('admin_app.push');
    Route::post('/panel/avisos', [AdminAppController::class, 'notify'])->middleware('throttle:20,1,admin_app.notify')->name('admin_app.notify');
});

Route::middleware('auth')->group(function () {
    Route::get('/turno/recibir', [ShiftHandoverController::class, 'receive'])->name('shift.receive');
    Route::get('/turno/entregar', [ShiftHandoverController::class, 'deliver'])->name('shift.deliver');
    Route::get('/cierres-pendientes', [App\Http\Controllers\PendingCloseController::class, 'index'])->name('stays.pending');
    Route::post('/cierres-pendientes/{code}/liberar', [App\Http\Controllers\PendingCloseController::class, 'release'])->middleware('role:administrador')->name('stays.release');
    Route::get('/cobros-maquina', [App\Http\Controllers\MachineChargeController::class, 'index'])->name('machine.pending');
    Route::get('/ingresos-sin-checkin', [App\Http\Controllers\PendingCheckInController::class, 'index'])->name('checkin.pending');
    Route::post('/ingresos-sin-checkin/{code}/liberar', [App\Http\Controllers\PendingCheckInController::class, 'release'])->middleware('role:administrador')->name('checkin.release');
    Route::post('/cobros-maquina/{id}/liberar', [App\Http\Controllers\MachineChargeController::class, 'release'])->where('id', '[0-9]+')->middleware('role:administrador')->name('machine.release');
    Route::post('/turno/recibir/despues', [ShiftHandoverController::class, 'later'])->name('shift.later');
    Route::post('/turno/entregando', [ShiftHandoverController::class, 'delivering'])->middleware('throttle:10,1,shift.delivering')->name('shift.delivering');
    Route::post('/turno/{kind}', [ShiftHandoverController::class, 'store'])->whereIn('kind', ['recibir', 'entregar'])->name('shift.store');
    Route::get('/mi-cuenta/clave', [PasswordController::class, 'edit'])->name('account.password');
    Route::put('/mi-cuenta/clave', [PasswordController::class, 'update'])->middleware('throttle:6,1,account.password')->name('account.password.update');
});

// Asistente de ayuda (botón "Ayuda" de todas las pantallas del equipo).
Route::post('/ayuda', [HelpController::class, 'ask'])->middleware(['auth', 'ai:ayuda', 'throttle:30,1,help.ask'])->name('help.ask');

Route::middleware(['auth', 'section'])->group(function () {

    Route::get('/reservar', [ReservationController::class, 'create'])->name('reservations.create');
    Route::get('/novedades', [ShiftNoteController::class, 'index'])->name('shift_notes.index');
    Route::post('/novedades', [ShiftNoteController::class, 'store'])->name('shift_notes.store');
    Route::post('/novedades/leidas', [ShiftNoteController::class, 'markRead'])->name('shift_notes.read');
    Route::post('/novedades/{note}/resolver', [ShiftNoteController::class, 'resolve'])->name('shift_notes.resolve');
    Route::post('/novedades/{note}/quitar-fija', [ShiftNoteController::class, 'unpin'])->name('shift_notes.unpin');
    Route::patch('/novedades/{note}', [ShiftNoteController::class, 'update'])->name('shift_notes.update');
    Route::delete('/novedades/{note}', [ShiftNoteController::class, 'destroy'])->name('shift_notes.destroy');
    Route::get('/clientes/buscar', [ReservationController::class, 'lookupCustomer'])->middleware('throttle:40,1,customers.lookup')->name('customers.lookup');
    Route::get('/clientes/nombres', fn (NameSuggestions $names) => response()->json($names->lists())->header('Cache-Control', 'private, max-age=3600'))->name('customers.names');
    Route::get('/reservar/precio', [ReservationController::class, 'priceQuote'])->middleware('throttle:80,1,reservations.price')->name('reservations.price');
    Route::get('/buscar', [ReservationSearchController::class, 'index'])->name('reservations.search');
    Route::get('/calendario', [CalendarController::class, 'index'])->name('calendar.index');
    Route::post('/reservar', [ReservationController::class, 'store'])->name('reservations.store');
    Route::get('/reservas/escanear', [ReservationController::class, 'scan'])->name('reservations.scan');
    Route::get('/reservas/escanear/qr.png', [ReservationController::class, 'scanQrImage'])->name('reservations.scan_qr_image');
    Route::get('/reservas/{code}', [ReservationController::class, 'show'])->name('reservations.show');
    Route::get('/reservas/{code}/editar', [ReservationController::class, 'edit'])->name('reservations.edit');
    Route::put('/reservas/{code}', [ReservationController::class, 'update'])->name('reservations.update');
    Route::get('/reservas/{code}/cambiar-pieza', [RoomChangeController::class, 'show'])->name('reservations.change_room');
    Route::post('/reservas/{code}/cambiar-pieza', [RoomChangeController::class, 'store'])->name('reservations.change_room.store');

    Route::get('/ventas/reserva/{code}', [SaleDetailController::class, 'show'])->name('sales.detail');
    Route::get('/ventas/planilla/{sale}', [HistoricalSaleDetailController::class, 'show'])->name('sales.historical');
    Route::get('/ventas/{date?}', [DailySalesController::class, 'show'])->name('sales.daily');
    Route::post('/reservas/{code}/horas-reales', [BookingRealTimesController::class, 'update'])->middleware('role:administrador')->name('bookings.real_times');
    Route::post('/reservas/{code}/corregir-venta', [App\Http\Controllers\BookingSaleCorrectionController::class, 'update'])->middleware('role:administrador')->name('bookings.sale_correction');
    Route::post('/reservas/{code}/pagos/{payment}/devolver', [PaymentRefundController::class, 'store'])->middleware('role:administrador')->name('payments.refund');
    Route::post('/reservas/{code}/pagos/{payment}/fecha', [PaymentDateController::class, 'update'])->middleware('role:administrador')->name('payments.date');
    Route::post('/reservas/{code}/pagos/{payment}/medio', [App\Http\Controllers\PaymentMethodCorrectionController::class, 'update'])->middleware('role:administrador')->name('payments.method');
    Route::post('/reservas/{code}/pagos/{payment}/anular', [App\Http\Controllers\PaymentEntryVoidController::class, 'store'])->name('payments.void_entry');
    Route::put('/pagos/{payment}/documento', [PaymentDocumentController::class, 'update'])->name('payments.document');
    Route::get('/resumen-mensual/{month?}', [MonthlySalesController::class, 'show'])->name('sales.monthly');
    Route::get('/claves', [AccessCodeController::class, 'index'])->name('access_codes.index');
    Route::post('/claves/ver', [AccessCodeController::class, 'reveal'])->middleware('throttle:30,1,access_codes.reveal')->name('access_codes.reveal');
    Route::middleware('role:administrador')->group(function () {
        Route::put('/claves/habitacion/{room}', [AccessCodeController::class, 'saveRoom'])->name('access_codes.room');
        Route::post('/claves/importar', [AccessCodeController::class, 'import'])->name('access_codes.import');
        Route::post('/claves', [AccessCodeController::class, 'store'])->name('access_codes.store');
        Route::put('/claves/{accessCode}', [AccessCodeController::class, 'update'])->name('access_codes.update');
        Route::delete('/claves/{accessCode}', [AccessCodeController::class, 'destroy'])->name('access_codes.destroy');
    });
    Route::get('/caja-efectivo', [App\Http\Controllers\CashDailyController::class, 'index'])->name('cash.daily');
    Route::get('/caja/{date?}', [CashRegisterController::class, 'show'])->name('cash.show');
    Route::get('/caja-detalle/{date?}', [DailySalesDetailController::class, 'show'])->where('date', '\d{4}-\d{2}-\d{2}')->name('cash.detail');
    Route::post('/caja', [CashRegisterController::class, 'store'])->name('cash.store');
    // Venta suelta / mostrador (productos y packs sin reserva). Nombre cash.* = sección Caja.
    // Miniaturas de productos: solo para el equipo con sesión.
    Route::get('/productos-foto/{product}', [App\Http\Controllers\ProductPhotoController::class, 'show'])->name('products.photo');
    Route::get('/venta-suelta', [CounterSaleController::class, 'index'])->name('cash.counter.index');
    Route::post('/venta-suelta', [CounterSaleController::class, 'store'])->middleware('throttle:30,1,cash.counter.store')->name('cash.counter.store');
    Route::post('/venta-suelta/{sale}/anular', [CounterSaleController::class, 'void'])->whereNumber('sale')->name('cash.counter.void');
    Route::get('/caja-turnos', [ShiftHandoverController::class, 'index'])->middleware('role:administrador')->name('cash.shifts');
    Route::post('/caja-turnos/{handover}/revisada', [ShiftHandoverController::class, 'review'])->middleware('role:administrador')->name('cash.shifts.review');
    Route::get('/aseo/semana/{date?}', [AseoSummaryController::class, 'week'])->name('aseo.week');
    Route::get('/aseo/mes/{date?}', [AseoSummaryController::class, 'month'])->name('aseo.month');
    Route::get('/aseo/rendimiento', [App\Http\Controllers\AseoPerformanceController::class, 'index'])->name('aseo.performance');
    // Control de aseo: registro de aseos, historial de cada Playroom y ficha de cada mucama.
    Route::get('/aseo/control/registro', [App\Http\Controllers\AseoControlController::class, 'log'])->name('aseo.control.log');
    Route::get('/aseo/control/playrooms', [App\Http\Controllers\AseoControlController::class, 'rooms'])->name('aseo.control.rooms');
    Route::get('/aseo/control/playrooms/{room}', [App\Http\Controllers\AseoControlController::class, 'room'])->name('aseo.control.room');
    Route::get('/aseo/control/mucamas', [App\Http\Controllers\AseoControlController::class, 'staff'])->name('aseo.control.staff');
    Route::get('/aseo/control/mucamas/{staff}', [App\Http\Controllers\AseoControlController::class, 'staffShow'])->name('aseo.control.staff_show');
    Route::get('/aseo/cierre/{date?}', [RoomClosingController::class, 'show'])->name('aseo.closing');
    Route::get('/aseo/{date?}', [DailyAseoController::class, 'show'])->name('aseo.daily');

    Route::get('/atencion/pendientes', [AttentionRequestController::class, 'pending'])->name('attention.pending');
    Route::post('/atencion/{attention}/atendido', [AttentionRequestController::class, 'attend'])->name('attention.attend');

    Route::get('/habitaciones', [RoomBoardController::class, 'index'])->name('rooms.board');
    Route::get('/habitaciones/pases', [RoomBoardController::class, 'passScans'])->name('rooms.pass_scans');
    Route::get('/habitaciones/por-vencer', [RoomBoardController::class, 'endingSoon'])->name('rooms.ending_soon');
    Route::get('/habitaciones/proximas', [RoomBoardController::class, 'upcoming'])->name('rooms.upcoming');
    Route::get('/habitaciones/{room}/reservas', [RoomBoardController::class, 'bookings'])->name('rooms.bookings');
    Route::get('/packs', [RoomBoardController::class, 'packs'])->name('rooms.packs');
    Route::post('/habitaciones/{room}/estado', [RoomBoardController::class, 'updateStatus'])->name('rooms.status');
    Route::post('/habitaciones/{room}/aseo-listo', [RoomBoardController::class, 'markAseoReady'])->name('rooms.aseo_ready');
    Route::get('/mucamas/actividad', [MucamaActivityController::class, 'index'])->name('mucamas.activity');
    Route::get('/mucamas/actividad/estado', [MucamaActivityController::class, 'status'])->name('mucamas.activity.status');
    Route::get('/mucamas/aseos/foto/{photo}', [MucamaActivityController::class, 'cleaningPhoto'])->name('mucamas.cleanings.photo');
    Route::delete('/mucamas/aseos/{cleaning}', [MucamaActivityController::class, 'destroyCleaning'])->name('mucamas.cleanings.destroy');
    Route::middleware('role:administrador')->group(function () {
        Route::get('/insumos-faltantes', [\App\Http\Controllers\SupplyShortageController::class, 'index'])->name('aseo.supplies.index');
        Route::post('/insumos-faltantes/{shortage}/repuesto', [\App\Http\Controllers\SupplyShortageController::class, 'resolve'])->name('aseo.supplies.resolve');
    });
    Route::get('/ronda-de-turno', [ShiftRoundController::class, 'index'])->name('shift_round.index');
    Route::get('/ronda-de-turno/escanear', [ShiftRoundController::class, 'scan'])->name('shift_round.scan');
    Route::post('/ronda-de-turno/estufas', [ShiftRoundController::class, 'heaters'])->middleware('role:administrador')->name('shift_round.heaters');
    Route::get('/mantencion', [RoomInspectionController::class, 'panel'])->name('rooms.inspections.panel');
    Route::post('/mantencion/{inspection}/corregido', [RoomInspectionController::class, 'resolve'])->whereNumber('inspection')->name('rooms.inspections.resolve');
    Route::post('/mantencion/descartar-sin-detalle', [RoomInspectionController::class, 'dismissEmpty'])->middleware('role:soporte')->name('rooms.inspections.dismiss_empty');
    Route::get('/mantencion/foto/{inspection}/{index}', [RoomInspectionController::class, 'photo'])->whereNumber('index')->name('rooms.inspections.photo');
    Route::get('/habitaciones/{room}/inspeccion', [RoomInspectionController::class, 'create'])->name('rooms.inspections.create');
    Route::post('/habitaciones/{room}/inspeccion', [RoomInspectionController::class, 'store'])->name('rooms.inspections.store');
    Route::post('/qr/habitacion/{room}/ocupada', [RoomQrController::class, 'acknowledgeOccupied'])->name('rooms.qr.acknowledge_occupied');
    Route::post('/qr/habitacion/{room}/confirmar-escaneo', [RoomQrController::class, 'confirmScan'])->name('rooms.qr.confirm_scan');

    Route::get('/reservas/{code}/pago', [PaymentController::class, 'create'])->name('payments.create');
    Route::post('/reservas/{code}/pago', [PaymentController::class, 'store'])->name('payments.store');
    Route::post('/reservas/{code}/consumo', [BookingAddonController::class, 'store'])->name('addons.store');
    Route::post('/reservas/{code}/hora-adicional', [BookingAddonController::class, 'extraHour'])->name('addons.extra-hour');
    Route::delete('/reservas/{code}/consumo/{addon}', [BookingAddonController::class, 'destroy'])->whereNumber('addon')->name('addons.destroy');
    // Destino del QR del pase: lleva a lo que falta (cobrar el saldo y el check-in) según el estado.
    Route::get('/reservas/{code}/validar', [BookingCheckInController::class, 'validatePass'])->name('bookings.validate');
    Route::get('/reservas/{code}/checkin', [BookingCheckInController::class, 'show'])->name('bookings.checkin.show');
    Route::post('/reservas/{code}/checkin', [BookingCheckInController::class, 'store'])->name('bookings.checkin');
    Route::post('/reservas/{code}/acompanantes', [BookingCheckInController::class, 'addGuest'])->name('bookings.guests.add');
    // Foto del documento de un cupón con verificación (ej. credencial de estudiante), con el celular de recepción.
    Route::get('/reservas/{code}/credencial', [CouponProofController::class, 'create'])->name('bookings.coupon_proof.create');
    Route::post('/reservas/{code}/credencial', [CouponProofController::class, 'store'])->name('bookings.coupon_proof.store');
    Route::get('/reservas/{code}/credencial/estado', [CouponProofController::class, 'status'])->name('bookings.coupon_proof.status');
    Route::get('/reservas/{code}/credencial/qr', [CouponProofController::class, 'qr'])->name('bookings.coupon_proof.qr');
    Route::get('/reservas/{code}/credencial/foto', [CouponProofController::class, 'show'])->name('bookings.coupon_proof.show');
    Route::post('/reservas/{code}/cupon', [BookingCouponController::class, 'store'])->name('bookings.coupon.apply');
    Route::post('/reservas/{code}/quitar-cupon', [CouponProofController::class, 'removeCoupon'])->name('bookings.coupon_proof.remove');
    Route::post('/reservas/{code}/cancelar', [BookingCancelController::class, 'store'])->name('bookings.cancel');
    Route::post('/reservas/{code}/mantener', [BookingHoldController::class, 'store'])->name('bookings.hold');
    Route::post('/reservas/{code}/reactivar', [BookingReactivateController::class, 'store'])->name('bookings.reactivate');
    // Saldo a favor: código para una reserva cancelada y pagada; se usa en otra reserva.
    Route::post('/reservas/{code}/saldo-favor', [App\Http\Controllers\StoreCreditController::class, 'store'])->name('store_credits.store');
    Route::post('/reservas/{code}/usar-saldo-favor', [App\Http\Controllers\StoreCreditController::class, 'apply'])->name('store_credits.apply');
    Route::post('/saldo-favor/{credit}/anular', [App\Http\Controllers\StoreCreditController::class, 'void'])->middleware('role:administrador')->name('store_credits.void');
    Route::post('/reservas/{code}/reabrir', [App\Http\Controllers\BookingReopenController::class, 'store'])->middleware('role:administrador')->name('bookings.reopen');
    Route::post('/reservas/{code}/deshacer-checkin', [App\Http\Controllers\BookingUndoCheckInController::class, 'store'])->middleware('role:administrador')->name('bookings.undo_checkin');
    Route::delete('/reservas/{code}', [BookingDeleteController::class, 'destroy'])->middleware('role:soporte')->name('bookings.destroy');
    Route::post('/reservas/{code}/fidelizacion', [CustomerLoyaltyController::class, 'store'])->name('customers.loyalty');
    Route::post('/reservas/{code}/transferencia-enviada', [BookingPaymentInstructionsController::class, 'transferSent'])->name('bookings.transfer_sent');
    Route::post('/reservas/{code}/instrucciones-pago', [BookingPaymentInstructionsController::class, 'store'])->name('bookings.payment_instructions');
    Route::get('/reservas/{code}/finalizar', [BookingFinalizeController::class, 'show'])->name('bookings.finalize.show');
    Route::post('/reservas/{code}/finalizar', [BookingFinalizeController::class, 'store'])->name('bookings.finalize.store');

}); // fin del grupo auth

// Panel del contador / auditor (solo lectura). RestrictContador deja a esa cuenta únicamente aquí.
Route::prefix('contador')->name('contador.')->middleware(['auth', 'role:administrador,contador'])->group(function () {
    Route::get('/', [ContadorController::class, 'index'])->name('index');
    Route::get('/ventas', [ContadorController::class, 'ventas'])->name('ventas');
    Route::get('/cobros', [ContadorController::class, 'pagos'])->name('pagos');
    Route::get('/conciliacion', [ContadorController::class, 'conciliacion'])->name('conciliacion');
    Route::get('/reserva/{code}', [ContadorController::class, 'reserva'])->name('reserva');
});

Route::prefix('admin')->name('admin.')->middleware(['auth', 'section'])->group(function () {
    // Conversaciones: quién entra se configura en Perfiles y accesos.
    Route::prefix('conversaciones')->name('conversations.')->group(function () {
        Route::get('/', [ConversationController::class, 'index'])->name('index');
        Route::get('/lista', [ConversationController::class, 'list'])->name('list');
        Route::get('/{conversation}', [ConversationController::class, 'show'])->where('conversation', '[A-Za-z0-9]+')->name('show');
        Route::post('/{conversation}/responder', [ConversationController::class, 'reply'])->where('conversation', '[A-Za-z0-9]+')->middleware('throttle:30,1,conversations.reply')->name('reply');
        Route::post('/{conversation}/cata', [ConversationController::class, 'cata'])->where('conversation', '[A-Za-z0-9]+')->name('cata');
        Route::post('/{conversation}/equipo', [ConversationController::class, 'team'])->where('conversation', '[A-Za-z0-9]+')->name('team');
        Route::post('/{conversation}/alta', [ConversationController::class, 'close'])->where('conversation', '[A-Za-z0-9]+')->name('close');
        Route::put('/{conversation}/ficha', [ConversationController::class, 'updateContact'])->where('conversation', '[A-Za-z0-9]+')->name('contact');
        Route::post('/reserva/{code}/enviar', [ConversationController::class, 'sendForBooking'])->where('code', '[A-Za-z0-9-]+')->middleware('throttle:30,1,conversations.booking_send')->name('booking_send');
    });

    // Analista IA: solo quienes estén autorizados en Personal. El contexto del
    // negocio y borrar todo el historial quedan para el administrador.
    Route::middleware('ai:analista')->group(function () {
        Route::get('/analista', [SalesAnalystController::class, 'index'])->name('analyst.index');
        Route::post('/analista', [SalesAnalystController::class, 'ask'])->middleware('throttle:20,1,admin.analyst.ask')->name('analyst.ask');
        Route::put('/analista/contexto', [SalesAnalystController::class, 'saveContext'])->middleware('role:administrador')->name('analyst.context');
        Route::post('/analista/notas', [SalesAnalystController::class, 'addNote'])->middleware('role:administrador')->name('analyst.notes.store');
        Route::delete('/analista/notas/{note}', [SalesAnalystController::class, 'destroyNote'])->middleware('role:administrador')->name('analyst.notes.destroy');
        Route::get('/analista/{run}', [SalesAnalystController::class, 'show'])->name('analyst.show');
        Route::delete('/analista/conversaciones', [SalesAnalystController::class, 'destroyAll'])->middleware('role:administrador')->name('analyst.destroy_all');
        Route::delete('/analista/conversaciones/{thread}', [SalesAnalystController::class, 'destroy'])->name('analyst.destroy');
    });

    // Configuración -- solo administrador. Clientes/Productos/Combos/Analytics
    // quedan fuera de este bloque porque son herramientas de uso diario que
    // recepción también necesita (ver riel izquierdo del tablero).
    Route::middleware('role:administrador')->group(function () {
        Route::get('/mobiliario', [FurnitureController::class, 'index'])->name('furniture.index');
        Route::post('/mobiliario/categorias', [FurnitureController::class, 'category'])->name('furniture.categories.store');
        Route::put('/mobiliario/categorias/{category}', [FurnitureController::class, 'category'])->name('furniture.categories.update');
        Route::delete('/mobiliario/categorias/{category}', [FurnitureController::class, 'destroyCategory'])->name('furniture.categories.destroy');
        Route::post('/mobiliario/elementos', [FurnitureController::class, 'item'])->name('furniture.items.store');
        Route::put('/mobiliario/elementos/{item}', [FurnitureController::class, 'item'])->name('furniture.items.update');
        Route::delete('/mobiliario/elementos/{item}', [FurnitureController::class, 'destroyItem'])->name('furniture.items.destroy');
        Route::redirect('/', '/admin/categorias');

        Route::get('/categorias', [RoomCategoryController::class, 'index'])->name('categories.index');
        Route::get('/categorias/crear', [RoomCategoryController::class, 'create'])->name('categories.create');
        Route::post('/categorias', [RoomCategoryController::class, 'store'])->name('categories.store');
        Route::get('/categorias/{category}/editar', [RoomCategoryController::class, 'edit'])->name('categories.edit');
        Route::put('/categorias/{category}', [RoomCategoryController::class, 'update'])->name('categories.update');
        Route::post('/categorias/{category}/toggle', [RoomCategoryController::class, 'toggleCategory'])->name('categories.toggle');
        Route::post('/pisos/{field}/toggle', [RoomCategoryController::class, 'toggleFloor'])
            ->whereIn('field', ['piso_1_enabled', 'piso_2_norte_enabled', 'piso_2_sur_enabled', 'piso_3_norte_enabled', 'piso_3_sur_enabled'])
            ->name('floors.toggle');

        Route::get('/habitaciones', [AdminRoomController::class, 'index'])->name('rooms.index');
        Route::get('/habitaciones/crear', [AdminRoomController::class, 'create'])->name('rooms.create');
        Route::get('/habitaciones/qr', [AdminRoomController::class, 'qrSheet'])->name('rooms.qr_sheet');
        Route::get('/habitaciones/qr/tarjetas.pdf', [AdminRoomController::class, 'qrCardsPdf'])->name('rooms.qr_cards_pdf');
        Route::get('/habitaciones/{room}/tarjeta-qr.pdf', [AdminRoomController::class, 'qrCardPdf'])->name('rooms.qr_card_pdf');
        Route::post('/habitaciones', [AdminRoomController::class, 'store'])->name('rooms.store');
        Route::get('/habitaciones/{room}/editar', [AdminRoomController::class, 'edit'])->name('rooms.edit');
        Route::put('/habitaciones/{room}', [AdminRoomController::class, 'update'])->name('rooms.update');

        Route::get('/tarifas', [RateRuleController::class, 'index'])->name('rates.index');
        Route::get('/tarifas/{rateRule}', [RateRuleController::class, 'edit'])->name('rates.edit');
        Route::put('/tarifas/{rateRule}', [RateRuleController::class, 'update'])->name('rates.update');
        Route::post('/tarifas/{rateRule}/precios', [RateRuleController::class, 'storePrice'])->name('rates.prices.store');
        Route::put('/tarifas/precios/{price}', [RateRuleController::class, 'updatePrice'])->name('rates.prices.update');
        Route::delete('/tarifas/precios/{price}', [RateRuleController::class, 'destroyPrice'])->name('rates.prices.destroy');

        Route::get('/ofertas', [OfferController::class, 'index'])->name('offers.index');
        Route::get('/ofertas/crear', [OfferController::class, 'create'])->name('offers.create');
        Route::post('/ofertas', [OfferController::class, 'store'])->name('offers.store');
        Route::get('/ofertas/{offer}/editar', [OfferController::class, 'edit'])->name('offers.edit');
        Route::put('/ofertas/{offer}', [OfferController::class, 'update'])->name('offers.update');
        Route::post('/ofertas/{offer}/toggle', [OfferController::class, 'toggle'])->name('offers.toggle');

        Route::get('/upsells', [UpsellController::class, 'index'])->name('upsells.index');
        Route::get('/upsells/crear', [UpsellController::class, 'create'])->name('upsells.create');
        Route::post('/upsells', [UpsellController::class, 'store'])->name('upsells.store');
        Route::get('/upsells/{upsell}/editar', [UpsellController::class, 'edit'])->name('upsells.edit');
        Route::put('/upsells/{upsell}', [UpsellController::class, 'update'])->name('upsells.update');
        Route::post('/upsells/{upsell}/toggle', [UpsellController::class, 'toggle'])->name('upsells.toggle');
        Route::delete('/upsells/{upsell}', [UpsellController::class, 'destroy'])->name('upsells.destroy');

        Route::get('/estadia-corta', [ShortStaySettingController::class, 'edit'])->name('short_stay.edit');
        Route::put('/estadia-corta', [ShortStaySettingController::class, 'update'])->name('short_stay.update');
        Route::get('/horario-especial', [ClosingExtensionController::class, 'index'])->name('closing_extensions.index');
        Route::post('/horario-especial', [ClosingExtensionController::class, 'store'])->name('closing_extensions.store');
        Route::delete('/horario-especial/{closingExtension}', [ClosingExtensionController::class, 'destroy'])->name('closing_extensions.destroy');
        Route::get('/atrasos', [LateArrivalSettingController::class, 'edit'])->name('late_arrival.edit');
        Route::put('/atrasos', [LateArrivalSettingController::class, 'update'])->name('late_arrival.update');
        Route::get('/cierres-olvidados', [App\Http\Controllers\Admin\ForgottenCloseSettingController::class, 'edit'])->name('forgotten_close.edit');
        Route::put('/cierres-olvidados', [App\Http\Controllers\Admin\ForgottenCloseSettingController::class, 'update'])->name('forgotten_close.update');
        Route::get('/pantalla-tv', [TvScreenSettingController::class, 'edit'])->name('tv_screen.edit');
        Route::put('/pantalla-tv', [TvScreenSettingController::class, 'update'])->name('tv_screen.update');
        Route::post('/pantalla-tv/fotos', [TvScreenSettingController::class, 'storePhotos'])->name('tv_screen.photos.store');
        Route::delete('/pantalla-tv/fotos/{photo}', [TvScreenSettingController::class, 'destroyPhoto'])->name('tv_screen.photos.destroy');

        Route::get('/cupones', [CouponController::class, 'index'])->name('coupons.index');
        Route::get('/cupones/crear', [CouponController::class, 'create'])->name('coupons.create');
        Route::post('/cupones', [CouponController::class, 'store'])->name('coupons.store');
        Route::get('/cupones/{coupon}/editar', [CouponController::class, 'edit'])->name('coupons.edit');
        Route::put('/cupones/{coupon}', [CouponController::class, 'update'])->name('coupons.update');
        Route::delete('/cupones/{coupon}', [CouponController::class, 'destroy'])->name('coupons.destroy');
    }); // fin role:administrador

    // Ver el stock queda para recepción (lo necesitan para saber qué ofrecer);
    // crear, editar y reponer inventario queda solo para administrador.
    Route::get('/productos', [ProductController::class, 'index'])->name('products.index');
    Route::get('/combos', [ComboController::class, 'index'])->name('combos.index');

    Route::middleware('role:administrador')->group(function () {
        Route::get('/productos/crear', [ProductController::class, 'create'])->name('products.create');
        Route::post('/productos', [ProductController::class, 'store'])->name('products.store');
        Route::get('/productos/{product}/editar', [ProductController::class, 'edit'])->name('products.edit');
        Route::put('/productos/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::post('/productos/{product}/stock', [ProductController::class, 'restock'])->name('products.restock');

        Route::get('/extras-core', [CoreExtraController::class, 'index'])->name('core_extras.index');
        Route::post('/extras-core', [CoreExtraController::class, 'store'])->name('core_extras.store');
        Route::put('/extras-core/{coreExtra}', [CoreExtraController::class, 'update'])->name('core_extras.update');
        Route::delete('/extras-core/{coreExtra}', [CoreExtraController::class, 'destroy'])->name('core_extras.destroy');

        Route::get('/combos/crear', [ComboController::class, 'create'])->name('combos.create');
        Route::post('/combos', [ComboController::class, 'store'])->name('combos.store');
        Route::get('/combos/{combo}/editar', [ComboController::class, 'edit'])->name('combos.edit');
        Route::put('/combos/{combo}', [ComboController::class, 'update'])->name('combos.update');
        Route::delete('/combos/{combo}', [ComboController::class, 'destroy'])->name('combos.destroy');
        Route::post('/combos/{combo}/toggle', [ComboController::class, 'toggle'])->name('combos.toggle');
        Route::post('/combos/{combo}/catalogo', [ComboController::class, 'toggleCatalog'])->name('combos.catalog');
        Route::post('/combos/{combo}/items', [ComboController::class, 'storeItem'])->name('combos.items.store');
        Route::delete('/combos/{combo}/items/{item}', [ComboController::class, 'destroyItem'])->name('combos.items.destroy');
    }); // fin role:administrador

    Route::post('/clientes/reglas', [AdminCustomerController::class, 'updateRules'])->middleware('role:administrador')->name('customers.rules.update');
    Route::post('/clientes/lista-negra/importar', [AdminCustomerController::class, 'importBlacklist'])->middleware('role:administrador')->name('customers.blacklist.import');
    Route::get('/clientes', [AdminCustomerController::class, 'index'])->name('customers.index');
    Route::get('/clientes/{customer}', [AdminCustomerController::class, 'show'])->name('customers.show');
    Route::put('/clientes/{customer}', [AdminCustomerController::class, 'update'])->name('customers.update');
    Route::delete('/clientes/{customer}', [AdminCustomerController::class, 'destroy'])->middleware('role:administrador')->name('customers.destroy');
    Route::put('/clientes/{customer}/lista-negra', [AdminCustomerController::class, 'blacklist'])->middleware('role:administrador')->name('customers.blacklist');

    Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
    Route::get('/analytics/exportar', [AnalyticsController::class, 'export'])->name('analytics.export');
    Route::get('/analytics/canales', [AnalyticsController::class, 'channels'])->middleware('role:soporte')->name('analytics.channels');
    Route::get('/analytics/descuentos', [AnalyticsController::class, 'discounts'])->middleware('role:soporte')->name('analytics.discounts');
    Route::get('/analytics/clientes', [CustomerBehaviorController::class, 'index'])->name('analytics.customers');
    Route::get('/analytics/extras', [ExtrasByMonthController::class, 'index'])->name('analytics.extras');
    Route::get('/analytics/productos', [ProductAnalyticsController::class, 'show'])->name('analytics.products');
    Route::get('/analytics/records', [SalesRecordsController::class, 'index'])->name('analytics.records');
    Route::get('/analytics/clientes-que-vuelven', [HistoricalCustomersController::class, 'index'])->middleware('role:soporte')->name('analytics.returning');

    Route::get('/opiniones', [App\Http\Controllers\Admin\GuestReviewController::class, 'index'])->name('reviews.index');
    Route::delete('/opiniones', [App\Http\Controllers\Admin\GuestReviewController::class, 'destroyAll'])->middleware('role:administrador')->name('reviews.destroy_all');
    Route::get('/opiniones/qr.png', [App\Http\Controllers\Admin\GuestReviewController::class, 'qrImage'])->name('reviews.qr_image');

    // Historial de la cuenta de Mercado Pago cruzado con el sistema (también lo ve el contador).
    Route::get('/mercado-pago', [App\Http\Controllers\Admin\MercadoPagoController::class, 'index'])->middleware('role:administrador,contador')->name('mercadopago.index');

    Route::middleware('role:administrador')->group(function () {
        Route::get('/cotizaciones', [App\Http\Controllers\Admin\QuoteController::class, 'index'])->name('quotes.index');
        Route::post('/cotizaciones', [App\Http\Controllers\Admin\QuoteController::class, 'store'])->name('quotes.store');
        Route::post('/cotizaciones/vista-previa', [App\Http\Controllers\Admin\QuoteController::class, 'preview'])->name('quotes.preview');
        Route::delete('/cotizaciones/{quote}', [App\Http\Controllers\Admin\QuoteController::class, 'destroy'])->name('quotes.destroy');
        Route::delete('/cotizaciones/{quote}/eliminar', [App\Http\Controllers\Admin\QuoteController::class, 'forget'])->name('quotes.forget');
        Route::put('/cotizaciones/{quote}/contacto', [App\Http\Controllers\Admin\QuoteController::class, 'contact'])->name('quotes.contact');
        Route::put('/cotizaciones/{quote}/notas', [App\Http\Controllers\Admin\QuoteController::class, 'notes'])->name('quotes.notes');
        Route::post('/cotizaciones/{quote}/modificar', [App\Http\Controllers\Admin\QuoteController::class, 'reopen'])->name('quotes.reopen');
        Route::delete('/cotizaciones/borradores/{draft}', [App\Http\Controllers\Admin\QuoteController::class, 'destroyDraft'])->name('quotes.drafts.destroy');
        // Ventas que quedaron en la planilla en vez del sistema.
        Route::get('/venta-pasada', [PastSaleController::class, 'create'])->name('past_sales.create');
        Route::post('/venta-pasada', [PastSaleController::class, 'store'])->name('past_sales.store');
        Route::post('/venta-pasada/consumo', [PastSaleController::class, 'storeAddon'])->name('past_sales.addon');
        Route::get('/personal', [StaffController::class, 'index'])->name('staff.index');
        Route::get('/registro-turnos', [App\Http\Controllers\Admin\ShiftLogController::class, 'index'])->name('shift_logs.index');
        Route::get('/cierre-turnos', [App\Http\Controllers\Admin\ShiftCloseController::class, 'edit'])->name('shift_close.edit');
        Route::put('/cierre-turnos', [App\Http\Controllers\Admin\ShiftCloseController::class, 'update'])->name('shift_close.update');
        Route::post('/cierre-turnos/{log}/cerrar', [App\Http\Controllers\Admin\ShiftCloseController::class, 'closeNow'])->name('shift_close.close_now');
        Route::post('/personal', [StaffController::class, 'store'])->name('staff.store');
        Route::put('/personal/{staff}', [StaffController::class, 'update'])->name('staff.update');
        Route::delete('/personal/{staff}', [StaffController::class, 'destroy'])->name('staff.destroy');

        Route::get('/asistente', [HelpController::class, 'index'])->name('help.index');
        Route::put('/asistente/reglas', [HelpController::class, 'saveRules'])->name('help.rules');
        Route::delete('/asistente/preguntas', [HelpController::class, 'destroyAll'])->name('help.destroy_all');

        Route::get('/accesos', [AccessController::class, 'index'])->middleware('role:soporte')->name('access.index');
        Route::put('/accesos', [AccessController::class, 'update'])->middleware('role:soporte')->name('access.update');
        Route::get('/ajustes-mucamas', [App\Http\Controllers\Admin\MucamaSettingsController::class, 'edit'])->middleware('role:soporte')->name('mucama_settings.edit');
        Route::put('/ajustes-mucamas', [App\Http\Controllers\Admin\MucamaSettingsController::class, 'update'])->middleware('role:soporte')->name('mucama_settings.update');
        Route::get('/actividad', [App\Http\Controllers\Admin\ActivityController::class, 'index'])->middleware('role:soporte')->name('activity.index');
        Route::post('/cuentas', [AccountController::class, 'store'])->name('accounts.store');
        Route::put('/cuentas/{user}', [AccountController::class, 'update'])->name('accounts.update');
        Route::delete('/cuentas/{user}', [AccountController::class, 'destroy'])->name('accounts.destroy');

        Route::get('/turnos', [ShiftController::class, 'index'])->name('shifts.index');
        Route::get('/turnos/planilla', [ShiftController::class, 'sheet'])->name('shifts.sheet');
        Route::post('/turnos/planilla', [ShiftController::class, 'saveSheet'])->name('shifts.sheet.save');
        Route::post('/turnos', [ShiftController::class, 'store'])->name('shifts.store');
        Route::put('/turnos/{shift}', [ShiftController::class, 'update'])->name('shifts.update');
        Route::delete('/turnos/{shift}', [ShiftController::class, 'destroy'])->name('shifts.destroy');

        Route::get('/historico', [HistoricalImportController::class, 'index'])->middleware('role:soporte')->name('historical.index');
        Route::get('/historico/ventas', [HistoricalImportController::class, 'sales'])->middleware('role:soporte')->name('historical.sales');
        Route::redirect('/historico/clientes', '/admin/analytics/clientes-que-vuelven');
        Route::post('/historico', [HistoricalImportController::class, 'store'])->middleware('role:soporte')->name('historical.store');
        Route::delete('/historico', [HistoricalImportController::class, 'destroy'])->middleware('role:soporte')->name('historical.destroy');

        Route::get('/limpieza', [CleanupController::class, 'index'])->middleware('role:soporte')->name('cleanup.index');
        Route::delete('/limpieza', [CleanupController::class, 'destroy'])->middleware('role:soporte')->name('cleanup.destroy');

        Route::get('/integraciones/ghl', [GhlTestController::class, 'index'])->middleware('role:soporte')->name('ghl.index');
        Route::post('/integraciones/ghl/probar', [GhlTestController::class, 'test'])->middleware('role:soporte')->name('ghl.test');
        Route::post('/integraciones/ghl/muestra-aviso', [GhlTestController::class, 'sendSample'])->middleware('role:soporte')->name('ghl.sample');
        Route::post('/integraciones/ghl/meta-ventas-pasadas', [GhlTestController::class, 'sendPastSalesToMeta'])->middleware('role:soporte')->name('ghl.meta_past');
    }); // fin role:administrador
});
