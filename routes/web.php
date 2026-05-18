<?php

use App\Http\Controllers\ConversacionController;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

Route::inertia('/', 'Welcome', [
    'canRegister' => Features::enabled(Features::registration()),
])->name('home');

Route::inertia('/terminos', 'legal/Terminos')->name('terminos');
Route::inertia('/privacidad', 'legal/Privacidad')->name('privacidad');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
    Route::get('conversaciones', [ConversacionController::class, 'index'])->name('conversaciones.index');
    Route::post('conversaciones', [ConversacionController::class, 'store'])->name('conversaciones.store');
    Route::get('conversaciones/{conversacion}', [ConversacionController::class, 'show'])->name('conversaciones.show');
    Route::post('conversaciones/{conversacion}/mensajes', [ConversacionController::class, 'storeMensaje'])->name('conversaciones.mensajes.store');
    Route::post('mensajes/{mensaje}/tts', [ConversacionController::class, 'generarAudioAsistente'])->name('mensajes.tts.store');
    Route::get('imagenes/{imagenMensaje}', [ConversacionController::class, 'verImagen'])->name('imagenes.ver');
    Route::get('audios/{audioMensaje}', [ConversacionController::class, 'verAudio'])->name('audios.ver');
});

require __DIR__.'/settings.php';
