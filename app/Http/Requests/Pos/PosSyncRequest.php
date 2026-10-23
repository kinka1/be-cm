<?php

namespace App\Http\Requests\Pos;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PosSyncRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'store_id' => ['required', 'integer', 'exists:stores,id'],
            'entries' => ['required', 'array', 'min:1', 'max:20'],
            'entries.*.local_id' => ['required', 'uuid', 'distinct'],
            'entries.*.type' => ['required', Rule::in(['session_open', 'order', 'cash_movement', 'session_close'])],
            'entries.*.payload' => ['required', 'array'],
        ];
    }

    public function messages(): array
    {
        return [
            'store_id.required' => 'store_id wajib diisi.',
            'store_id.integer' => 'Toko tidak valid.',
            'store_id.exists' => 'Toko tidak ditemukan.',
            'entries.required' => 'entries wajib diisi.',
            'entries.array' => 'entries harus berupa daftar.',
            'entries.min' => 'Minimal 1 entri per permintaan.',
            'entries.max' => 'Maksimal 20 entri per permintaan.',
            'entries.*.local_id.required' => 'local_id wajib diisi.',
            'entries.*.local_id.uuid' => 'local_id harus berupa UUID.',
            'entries.*.local_id.distinct' => 'local_id tidak boleh berulang dalam satu permintaan.',
            'entries.*.type.required' => 'Jenis entri wajib diisi.',
            'entries.*.type.in' => 'Jenis entri tidak dikenal.',
            'entries.*.payload.required' => 'payload wajib diisi.',
            'entries.*.payload.array' => 'payload harus berupa objek.',
        ];
    }
}
