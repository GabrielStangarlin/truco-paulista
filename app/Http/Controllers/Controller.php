<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

abstract class Controller
{
    /** Nome à mesa: o da conta, se houver sessão iniciada; senão o escrito pelo convidado. */
    protected function rememberName(Request $request): string
    {
        if ($request->user() !== null) {
            return $request->user()->name;
        }

        $name = $request->validate(['name' => ['required', 'string', 'max:20']])['name'];
        // Sem caracteres invisíveis nem espaços a mais, para ninguém se fazer passar por outro.
        $name = trim(preg_replace('/\s+/u', ' ', preg_replace('/[\p{Cc}\p{Cf}]/u', '', $name) ?? '') ?? '');
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Escolhe um nome.']);
        }
        $request->session()->put('player_name', $name);

        return $name;
    }
}
