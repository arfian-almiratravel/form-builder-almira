<?php

namespace Tests\Feature\T00;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EnvironmentConfigurationTest extends TestCase
{
    public function test_tests_use_dedicated_mysql_test_database()
    {
        $connection = DB::connection();

        $this->assertSame('mysql', $connection->getDriverName());
        $this->assertSame('form_haji_test', $connection->getDatabaseName());
        $this->assertNotSame('form_haji', $connection->getDatabaseName());
    }

    public function test_private_storage_disks_are_configured()
    {
        foreach (['files', 'form_assets'] as $disk) {
            $config = config("filesystems.disks.{$disk}");

            $this->assertIsArray($config, "Disk [{$disk}] is not configured.");
            $this->assertSame('local', $config['driver']);
            $this->assertSame('private', $config['visibility']);
            $this->assertFalse($config['serve']);
            $this->assertStringStartsWith(storage_path('app/private'), $config['root']);
            $this->assertStringNotContainsString('app/public', $config['root']);
        }
    }

    public function test_database_queue_connection_exists()
    {
        $this->assertSame('database', config('queue.connections.database.driver'));
        $this->assertSame('jobs', config('queue.connections.database.table'));
        $this->assertSame('failed_jobs', config('queue.failed.table'));
        $this->assertStringContainsString('QUEUE_CONNECTION=database', (string) file_get_contents(base_path('.env.example')));
    }

    public function test_php_upload_limits_allow_four_megabyte_files()
    {
        $upload = $this->iniBytes('upload_max_filesize');
        $post = $this->iniBytes('post_max_size');

        $this->assertGreaterThan(4 * 1024 * 1024, $upload);
        $this->assertGreaterThan($upload, $post);
    }

    private function iniBytes(string $key): int
    {
        $value = trim((string) ini_get($key));
        $unit = strtolower(substr($value, -1));
        $number = (int) $value;

        return match ($unit) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
