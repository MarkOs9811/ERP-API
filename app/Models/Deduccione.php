<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Deduccione extends Model
{
    use HasFactory;
    protected $fillable = [
        'idEmpresa',
        'idEmpleado',
        'idDeduccion',
    ];
    public function empleados() {
        return $this->belongsToMany(Empleado::class, 'empleado_bonificaciones', 'idBonificacion', 'idEmpleado');
    }
    
}
