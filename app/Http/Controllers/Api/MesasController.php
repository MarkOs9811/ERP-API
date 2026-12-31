<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Mesa;
use App\Traits\EmpresaSedeValidation;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MesasController extends Controller
{

    use EmpresaSedeValidation;
    public function getMesasAll()
    {
        try {
            $mesas = Mesa::get();
            return response()->json(['success' => true, 'data' => $mesas], 200);
        } catch (Exception $e) {
            return response()->json(['success' => false, $e->getMessage()], 500);
        }
    }

    public function deleteMesas($id)
    {
        try {
            $mesas = Mesa::findOrFail($id);
            if (!$mesas) {
                return response()->json(['success' => false, "No se encontró la mesa"], 404);
            }
            $mesas->delete();
            return response()->json(['success' => true, "message" => "Se procedió con la eliminación"], 200);
        } catch (Exception $e) {
            return response()->json(['success' => true, $e->getMessage()], 500);
        }
    }

    public function storeMesa(Request $request)
    {
        try {
            $validatedData = $request->validate([
                // unique:mesas (asume que tu tabla se llama 'mesas')
                'numero' => ([

                    'required',
                    'numeric',
                    'min:1',
                    $this->uniqueEmpresaSede('mesas', 'numero'),
                ]),
                'capacidad' => 'required|numeric|min:1',
                'piso' => 'required|numeric|min:1',
            ]);

            $mesa = new Mesa();
            $mesa->numero = $validatedData['numero'];
            $mesa->capacidad = $validatedData['capacidad'];
            $mesa->piso = $validatedData['piso'];


            $mesa->estado = 1;

            $mesa->save();

            return response()->json([
                'success' => true,
                'message' => 'Mesa registrada'
            ], 201);
        } catch (Exception $e) {
            Log::error('Error al guardar la mesa: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    public function updateMesa(Request $request, $id)
    {
        try {
            $validatedData = $request->validate([
                'numero' => ([
                    'required',
                    'numeric',
                    'min:1',
                    $this->uniqueEmpresaSede('mesas', 'numero', $id),
                ]),
                'capacidad' => 'required|numeric|min:1',
                'piso' => 'required|numeric|min:1',
            ]);

            $mesa = Mesa::findOrFail($id);

            $mesa->numero = $validatedData['numero'];
            $mesa->capacidad = $validatedData['capacidad'];
            $mesa->piso = $validatedData['piso'];

            $mesa->save();

            return response()->json([
                'success' => true,
                'message' => 'Mesa actualizada'
            ], 200);
        } catch (ModelNotFoundException $e) { // <-- Captura específica
            return response()->json([
                'success' => false,
                'message' => 'Mesa no encontrada'
            ], 404);
        } catch (Exception $e) {
            Log::error('Error al actualizar la mesa: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    public function guardarPlano(Request $request)
    {
        $data = $request->validate([
            'mesas' => 'required|array',
            'mesas.*.id' => 'required|exists:mesas,id',
            'mesas.*.pos_x' => 'required|integer|min:0',
            'mesas.*.pos_y' => 'required|integer|min:0',
            'mesas.*.ancho' => 'required|integer|min:110|max:520',
            'mesas.*.alto' => 'required|integer|min:100|max:520',
            'mesas.*.forma' => 'required|in:rectangular,cuadrada,redonda',
        ]);

        DB::transaction(function () use ($data) {
            foreach ($data['mesas'] as $item) {
                Mesa::where('id', $item['id'])->update([
                    'pos_x' => $item['pos_x'],
                    'pos_y' => $item['pos_y'],
                    'ancho' => $item['ancho'],
                    'alto'  => $item['alto'],
                    'forma' => $item['forma'],
                ]);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Plano de mesas guardado correctamente.',
        ]);
    }
}
