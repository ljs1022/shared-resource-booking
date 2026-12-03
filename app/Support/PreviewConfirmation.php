<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

class PreviewConfirmation
{
    public static function issue(array $data): string
    {
        return Crypt::encryptString(self::digest($data));
    }

    public static function matches(?string $confirmation, array $data): bool
    {
        if ($confirmation === null) {
            return false;
        }

        try {
            return hash_equals(self::digest($data), Crypt::decryptString($confirmation));
        } catch (DecryptException) {
            return false;
        }
    }

    private static function digest(array $data): string
    {
        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }
}
