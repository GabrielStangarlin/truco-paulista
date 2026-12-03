<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\RankingController;
use App\Http\Controllers\RoomController;
use Illuminate\Support\Facades\Route;

Route::get('/', [RoomController::class, 'home'])->name('home');
Route::get('/ranking', [RankingController::class, 'index'])->name('ranking');
Route::get('/jogadores/{user}', [RankingController::class, 'show'])->name('players.show');

Route::middleware('guest')->group(function () {
    Route::get('/criar-conta', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/criar-conta', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::get('/entrar', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/entrar', [AuthController::class, 'login'])->middleware('throttle:20,1');
});
Route::post('/sair', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::post('/salas', [RoomController::class, 'store'])->name('rooms.store');

Route::prefix('/s/{code}')->name('rooms.')->group(function () {
    Route::get('/', [RoomController::class, 'show'])->name('show');
    Route::post('/entrar', [RoomController::class, 'join'])->name('join');
    Route::post('/lugar', [RoomController::class, 'move'])->name('move');
    Route::post('/sair', [RoomController::class, 'leave'])->name('leave');
    Route::post('/voltar', [RoomController::class, 'rejoin'])->name('rejoin');
    Route::post('/comecar', [RoomController::class, 'start'])->name('start');
    Route::get('/estado', [RoomController::class, 'state'])->name('state');
    Route::post('/jogada', [RoomController::class, 'action'])->name('action')->middleware('throttle:120,1');
    Route::post('/conversa', [RoomController::class, 'chat'])->name('chat')->middleware('throttle:30,1');
});
