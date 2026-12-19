<?php

namespace App\Traits;

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

trait EmpresaSedeValidation
{
    public function uniqueEmpresaSede(string $table, string $column, $ignoreId = null)
    {
        $user = Auth::user();
        return Rule::unique($table, $column)
            ->where(function ($query) use ($user) {
                $query->where('idEmpresa', $user->idEmpresa)
                    ->where('idSede', $user->idSede);
            })
            ->ignore($ignoreId);
    }

    /**
     * Valida que no exista un producto idéntico (nombre + atributos)
     * dentro de la misma empresa y sede.
     */
    public function uniqueProductoEmpresaSede(string $table, array $atributos = [], $ignoreId = null)
    {
        $user = Auth::user();
        return Rule::unique($table, 'nombre')
            ->where(function ($query) use ($user, $atributos) {
                $query->where('idEmpresa', $user->idEmpresa)
                    ->where('idSede', $user->idSede);

                foreach ($atributos as $columna => $valor) {
                    $query->where($columna, $valor);
                }
            })
            ->ignore($ignoreId);
    }
}
