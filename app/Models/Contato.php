<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Contato extends Model
{
    use HasFactory;

    protected $table = 'contatos';

    protected $fillable = [
        'responsavel_id',
        'tipo',
        'numero',
        'pessoa_contato',
    ];

    public static function normalizarTipo(string $tipo): string
    {
        return match (Str::upper(Str::ascii(trim($tipo)))) {
            'CELULAR' => 'CELULAR',
            'RESIDENCIA', 'RESIDENCIAL' => 'RESIDENCIA',
            'TRABALHO' => 'TRABALHO',
            'OUTRO', 'OUTRO 1', 'OUTRO 2' => 'OUTRO',
            'RECADO' => 'RECADO',
            default => $tipo,
        };
    }

    public function getTipoAttribute($value): string
    {
        return self::normalizarTipo($value);
    }

    public function setTipoAttribute($value): void
    {
        $this->attributes['tipo'] = self::normalizarTipo($value);
    }

    public function responsavel()
    {
        return $this->belongsTo(Responsavel::class, 'responsavel_id');
    }
}
