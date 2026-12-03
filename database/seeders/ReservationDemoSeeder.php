<?php

namespace Database\Seeders;

use App\Models\Resource;
use App\Models\User;
use Illuminate\Database\Seeder;

class ReservationDemoSeeder extends Seeder
{
    public function run(): void
    {
        abort_unless(app()->environment('local'), 403, '範例帳號僅能建立於本機環境。');

        User::firstOrCreate(['email' => 'demo@example.test'], [
            'name' => '範例使用者',
            'password' => 'local-reservation-demo',
        ]);

        $admin = User::firstOrNew(['email' => 'admin@example.test'], [
            'name' => '範例管理員',
            'password' => 'local-admin-demo',
        ]);
        $admin->is_admin = true;
        $admin->save();

        $resource = Resource::firstOrCreate(['name' => '三樓 A 會議室'], [
            'type' => 'meeting_room',
            'max_duration_minutes' => 120,
        ]);

        if ($resource->wasRecentlyCreated) {
            foreach (range(1, 7) as $weekday) {
                $resource->openingHours()->create([
                    'weekday' => $weekday, 'opens_at' => '09:00:00', 'closes_at' => '18:00:00',
                ]);
            }
        }
    }
}
