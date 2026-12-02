<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailSetting extends Model
{
    protected $fillable = ['key', 'value'];

    public static function getVal(string $key, ?string $default = null): ?string
    {
        $row = static::where('key', $key)->first();

        return $row !== null ? $row->value : $default;
    }

    public static function setVal(string $key, ?string $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }
}

