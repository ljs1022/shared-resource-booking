<?php

namespace Tests\Feature;

use App\Models\Reservation;
use App\Models\Resource;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ConcurrentReservationTest extends TestCase
{
    use DatabaseMigrations;

    public function test_two_mysql_connections_cannot_create_overlapping_reservations(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $day = CarbonImmutable::tomorrow(Resource::TIMEZONE);
        $resource = Resource::create(['name' => '會議室', 'type' => 'meeting_room']);
        $resource->openingHours()->create([
            'weekday' => $day->dayOfWeekIso, 'opens_at' => '09:00:00', 'closes_at' => '18:00:00',
        ]);
        $first = $this->worker(User::factory()->create(), $resource, $day->setTime(10, 0), $day->setTime(11, 0));
        $second = $this->worker(User::factory()->create(), $resource, $day->setTime(10, 30), $day->setTime(11, 30));

        try {
            DB::beginTransaction();
            try {
                Resource::lockForUpdate()->findOrFail($resource->id);
                $first->start();
                $second->start();
                foreach ([$first, $second] as $worker) {
                    $this->assertTrue($worker->waitUntil(fn ($type, $output) => $type === Process::OUT && str_contains($output, 'ready')
                    ), $worker->getErrorOutput());
                    $this->assertTrue($worker->isRunning(), $worker->getErrorOutput());
                }
            } finally {
                DB::rollBack();
            }

            $first->wait();
            $second->wait();
            $this->assertSame(0, $first->getExitCode(), $first->getErrorOutput());
            $this->assertSame(0, $second->getExitCode(), $second->getErrorOutput());
            $results = array_map(fn (Process $worker): string => trim(str_replace('ready', '', $worker->getOutput())), [$first, $second]);
            $this->assertEqualsCanonicalizing(['created', 'conflict'], $results);
            $this->assertDatabaseCount('reservations', 1);
            $this->assertDatabaseCount('resource_slot_allocations', 2);
            $this->assertSame(
                2,
                $resource->slotAllocations()->where('reservation_id', Reservation::sole()->id)->count(),
            );
        } finally {
            $first->stop();
            $second->stop();
        }
    }

    private function worker(User $user, Resource $resource, CarbonImmutable $start, CarbonImmutable $end): Process
    {
        $script = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $user = App\Models\User::findOrFail($argv[1]);
            $resource = App\Models\Resource::findOrFail($argv[2]);
            echo "ready\n";
            fflush(STDOUT);
            try {
                $app->make(App\Services\CreateReservationService::class)->handle(
                    $user, $resource, Carbon\CarbonImmutable::parse($argv[3]), Carbon\CarbonImmutable::parse($argv[4]),
                );
                echo "created\n";
            } catch (Illuminate\Validation\ValidationException $exception) {
                if (($exception->errors()['selection'][0] ?? null) !== '所選時段已被預約。') {
                    throw $exception;
                }
                echo "conflict\n";
            }
            PHP;

        return new Process([
            PHP_BINARY, '-r', $script, (string) $user->id, (string) $resource->id,
            $start->toIso8601String(), $end->toIso8601String(),
        ], base_path(), timeout: 45);
    }
}
