<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PushController;
use App\Http\Controllers\PwaController;
use App\Http\Controllers\QueueController;
use App\Http\Controllers\RankingController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\TutorialController;
use Illuminate\Support\Facades\Route;

// Os limites de pedidos (throttle:...) estão definidos no AppServiceProvider.

// Service worker do PWA (tem de estar na raiz para controlar o site todo).
Route::get('/sw.js', [PwaController::class, 'serviceWorker'])->name('pwa.sw');

// Notificações push: ligar/desligar neste aparelho (também para convidados).
Route::post('/push/subscricao', [PushController::class, 'store'])->middleware('throttle:push')->name('push.store');
Route::delete('/push/subscricao', [PushController::class, 'destroy'])->middleware('throttle:push')->name('push.destroy');

Route::get('/', [RoomController::class, 'home'])->name('home');
Route::get('/ranking', [RankingController::class, 'index'])->name('ranking');
Route::get('/jogadores/{user}', [RankingController::class, 'show'])->name('players.show');

Route::middleware('guest')->group(function () {
    Route::get('/criar-conta', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/criar-conta', [AuthController::class, 'register'])->middleware('throttle:contas');
    Route::get('/entrar', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/entrar', [AuthController::class, 'login'])->middleware('throttle:contas');

    // Recuperar a palavra-passe por email.
    Route::get('/recuperar-palavra-passe', [PasswordResetController::class, 'showRequest'])->name('password.request');
    Route::post('/recuperar-palavra-passe', [PasswordResetController::class, 'sendLink'])->middleware('throttle:recuperar')->name('password.email');
    Route::get('/redefinir-palavra-passe/{token}', [PasswordResetController::class, 'showReset'])->name('password.reset');
    Route::post('/redefinir-palavra-passe', [PasswordResetController::class, 'reset'])->middleware('throttle:contas')->name('password.update');
});
Route::post('/sair', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// Fila automática ("Jogar agora").
Route::get('/fila', [QueueController::class, 'show'])->name('queue.show');
Route::post('/fila', [QueueController::class, 'join'])->middleware('throttle:fila')->name('queue.join');
Route::get('/fila/estado', [QueueController::class, 'state'])->middleware('throttle:estado')->name('queue.state');
Route::delete('/fila', [QueueController::class, 'leave'])->middleware('throttle:fila')->name('queue.leave');

// Modo tutorial ("Aprender a jogar"): lições guiadas contra bots com guião.
Route::get('/aprender', [TutorialController::class, 'index'])->name('tutorial.index');
Route::prefix('/aprender/{lesson}')->name('tutorial.')->whereNumber('lesson')->group(function () {
    Route::get('/', [TutorialController::class, 'show'])->name('show');
    Route::post('/avancar', [TutorialController::class, 'advance'])->middleware('throttle:tutorial')->name('advance');
    Route::post('/jogada', [TutorialController::class, 'action'])->middleware('throttle:tutorial')->name('action');
    Route::post('/recomecar', [TutorialController::class, 'restart'])->middleware('throttle:mesa')->name('restart');
});

Route::post('/salas', [RoomController::class, 'store'])->middleware('throttle:salas')->name('rooms.store');

Route::prefix('/s/{code}')->name('rooms.')->where(['code' => '[A-Za-z0-9]{1,12}'])->group(function () {
    Route::get('/', [RoomController::class, 'show'])->name('show');
    Route::get('/estado', [RoomController::class, 'state'])->middleware('throttle:estado')->name('state');
    Route::post('/jogada', [RoomController::class, 'action'])->middleware('throttle:jogadas')->name('action');
    Route::post('/conversa', [RoomController::class, 'chat'])->middleware('throttle:conversa')->name('chat');

    Route::middleware('throttle:mesa')->group(function () {
        Route::post('/entrar', [RoomController::class, 'join'])->name('join');
        Route::post('/lugar', [RoomController::class, 'move'])->name('move');
        Route::post('/sair', [RoomController::class, 'leave'])->name('leave');
        Route::post('/voltar', [RoomController::class, 'rejoin'])->name('rejoin');
        Route::post('/comecar', [RoomController::class, 'start'])->name('start');
        Route::post('/opcoes', [RoomController::class, 'options'])->name('options');
    });
});
