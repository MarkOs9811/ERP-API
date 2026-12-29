<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Laravel\Sanctum\HasApiTokens;

class Persona extends Model
{
    use HasFactory, HasApiTokens;
    protected $fillable = [
        'nombre',
        'idDistrito',
        'idEmpresa',
        'apellidos',
        'fecha_nacimiento',
        'telefono',
        'google_id',
        'tipo_documento',
        'documento_identidad',
        'foto',
        'correo',
        'direccion',
        'idDistrito',
        'correo',
        'estado',
    ];

    public function empleado()
    {
        return $this->hasOne(Empleado::class, 'idPersona', 'id');
    }
    public function distrito()
    {
        return $this->belongsTo(Distrito::class, 'idDistrito', 'id');
    }

    public function cliente()
    {
        return $this->belongsTo(Cliente::class, 'idPersona', 'id');
    }
}
