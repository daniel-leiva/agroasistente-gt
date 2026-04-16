<?php

namespace App\Http\Controllers;

use App\Contracts\ServicioIA;
use App\Enums\EstadoConversacion;
use App\Models\Conversacion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ConversacionController extends Controller
{
    public function __construct(private readonly ServicioIA $servicioIA) {}

    public function index(Request $request): Response
    {
        $conversaciones = $request->user()
            ->conversaciones()
            ->latest()
            ->get();

        return Inertia::render('Conversaciones/Index', [
            'conversaciones' => $conversaciones,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $conversacion = $request->user()->conversaciones()->create([
            'titulo' => 'Nueva consulta '.now()->format('d/m H:i'),
            'estado' => EstadoConversacion::Activa,
        ]);

        return redirect()->route('conversaciones.show', $conversacion);
    }

    public function show(Request $request, Conversacion $conversacion): Response
    {
        if ((int) $conversacion->user_id !== (int) $request->user()->id) {
            abort(403);
        }

        return Inertia::render('Conversaciones/Show', [
            'conversacion' => $conversacion->load(['mensajes' => function ($query) {
                $query->oldest();
            }]),
        ]);
    }

    public function storeMensaje(Request $request, Conversacion $conversacion): RedirectResponse
    {
        if ((int) $conversacion->user_id !== (int) $request->user()->id) {
            abort(403);
        }

        $validated = $request->validate([
            'contenido' => 'required|string|max:5000',
        ]);

        $conversacion->mensajes()->create([
            'user_id' => $request->user()->id,
            'rol' => 'usuario',
            'contenido' => $validated['contenido'],
        ]);

        $conversacion->mensajes()->create([
            'user_id' => null,
            'rol' => 'asistente',
            'contenido' => $this->servicioIA->generarRespuesta($validated['contenido'], $conversacion),
        ]);

        return back();
    }
}
