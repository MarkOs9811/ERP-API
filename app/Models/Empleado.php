<?php

namespace App\Models;

use App\Models\Scopes\EmpresaScope;
use App\Models\Scopes\SedeScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Empleado extends Model
{
    use HasFactory;
    protected $fillable = [
        'idEmpresa',
        'idSede',
        'idPersona',
        'idArea',
        'idCargo',
        'idHorario',
        'idContrato',
        'fecha_contrato',
        'fecha_fin_contrato',
        'salario',
        'docContrato',
        'estado',
    ];
    protected $appends = ['docContratoUrl'];

    /**
     * Genera el campo virtual 'docContratoUrl'
     */
    public function getDocContratoUrlAttribute()
    {
        if ($this->docContrato) {
            return Storage::disk('s3')->url($this->docContrato);
        }

        return null;
    }

    public function cargo()
    {
        return $this->belongsTo(Cargo::class, 'idCargo', 'id');
    }

    public function contrato()
    {
        return $this->belongsTo(TipoContrato::class, 'idContrato', 'id');
    }
    public function horario()
    {
        return $this->belongsTo(Horario::class, 'idHorario', 'id');
    }

    public function area()
    {
        return $this->belongsTo(Area::class, 'idArea', 'id');
    }

    public function persona()
    {
        return $this->belongsTo(Persona::class, 'idPersona', 'id');
    }

    public function asistencias()
    {
        return $this->hasManyThrough(Asistencia::class, Persona::class, 'id', 'codigoUsuario', 'idPersona', 'documento_identidad');
    }

    public function pagos()
    {
        return $this->hasMany(Pago::class, 'idEmpleado');
    }

    public function deducciones()
    {
        return $this->belongsToMany(Deduccione::class, 'empleado_deducciones', 'idEmpleado', 'idDeduccion');
    }

    public function bonificaciones()
    {
        return $this->belongsToMany(Bonificacione::class, 'empleado_bonificaciones', 'idEmpleado', 'idBonificaciones');
    }

    public function usuario()
    {
        return $this->hasOne(User::class, 'idEmpleado', 'id');
    }

    public function sede()
    {
        return $this->belongsTo(Sede::class, 'idSede', 'id');
    }

    protected static function booted()
    {
        static::addGlobalScope(new EmpresaScope);
        static::addGlobalScope(new SedeScope);

        static::creating(function ($usuarioEmpleado) {
            $user = auth()->user();

            if ($user) {
                if (empty($usuarioEmpleado->idSede)) {
                    $usuarioEmpleado->idSede = $user->idSede;
                }
            }
        });
    }
}
