<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use App\Models\Evento;
use Illuminate\Http\Request;
use App\Services\GoogleCalendarService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class GoogleCalendarController extends Controller
{
    public function crearEvento(Request $request)
    {
        try {
            Log::info('[INICIO] Creación de evento', [
                'usuario_id' => Auth::id(),
                'datos_recibidos' => $request->all(),
            ]);

            $user = Auth::user(); // <-- ¡Esto se queda! Lo necesitas para 'Evento::create'

            $request->validate([
                'summary' => 'required|string',
                'description' => 'nullable|string',
                'start' => 'required|date_format:Y-m-d\TH:i',
                'end' => 'required|date_format:Y-m-d\TH:i|after:start',
                'attendees' => 'nullable|array',
                'attendees.*' => 'email'
            ]);

            Log::info(' Validación correcta, creando servicio de GoogleCalendar');

            // --- ¡ESTE ES EL ÚNICO CAMBIO EN ESTE ARCHIVO! ---
            // Ya no le pasamos el $user, usará el token central
            $calendar = new GoogleCalendarService();
            // ------------------------------------------------

            Log::info(' Enviando datos al API de Google Calendar...');
            $start = Carbon::parse($request->start)->toRfc3339String();
            $end = Carbon::parse($request->end)->toRfc3339String();

            // Esta lógica de $calendar->createEvent() no cambia
            $evento = $calendar->createEvent(
                $request->summary,
                $request->description,
                $start,
                $end,
                $request->attendees ?? []
            );

            // Esta lógica de Evento::create() no cambia
            Evento::create([
                'idEmpresa'       => Auth::user()->idEmpresa,
                'idUsuario' => $user->id, // <-- Por esto mantuvimos $user
                'google_event_id' => $evento->getId(),
                'summary' => $request->summary,
                'description' => $request->description,
                'start' =>  $start,
                'end' =>  $end,
                'attendees' => json_encode($request->attendees),
                'status' => $evento->getStatus(),
                'html_link' => $evento->htmlLink
            ]);


            Log::info(' Evento creado en Google Calendar', [
                'link' => $evento->htmlLink,
                'id_evento' => $evento->getId(),
                'status' => $evento->getStatus()
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Evento creado exitosamente.',
                'htmlLink' => $evento->htmlLink
            ]);
        } catch (\Throwable $e) {
            Log::error(' Error al crear evento en Google Calendar', [
                'success' => false,
                'mensaje' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Ocurrió un error al crear el evento.',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
