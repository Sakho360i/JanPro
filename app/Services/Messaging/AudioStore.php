<?php

namespace App\Services\Messaging;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/** Range un message vocal sur le disque privé, sous un nom aléatoire et une extension de la liste autorisée. */
class AudioStore
{
    public static function put(UploadedFile $audio, string $folder): string
    {
        $extension = strtolower($audio->getClientOriginalExtension());
        if (! in_array($extension, config('messages.audio.extensions'), true)) {
            $extension = 'audio';
        }

        return $audio->storeAs($folder, Str::uuid().'.'.$extension, config('messages.audio.disk'));
    }
}
