<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class UserSessions
{
    public static function revoke(int $userId): void
    {
        DB::table('sessions')->where('user_id', $userId)->delete();
    }
}
