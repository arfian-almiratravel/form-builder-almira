<?php

use App\Models\Role;
use App\Support\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_settings', function (Blueprint $table) {
            $table->id();
            $table->json('accounts')->nullable();
            $table->text('guide')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $now = now();

        $accounts = [
            ['bank' => 'Bank Mandiri', 'branch' => 'CAB. SAHARJO', 'currency' => 'IDR', 'account_number' => '1240006318183', 'account_holder' => 'PT. Almira Berkah Abadi'],
            ['bank' => 'Bank BCA', 'branch' => 'CAB SAHARJO', 'currency' => 'IDR', 'account_number' => '0920083188', 'account_holder' => 'PT. Almira Berkah Abadi'],
            ['bank' => 'Bank BSI', 'branch' => 'CAB KRAMAT JATI', 'currency' => 'IDR', 'account_number' => '7777113358', 'account_holder' => 'PT. Almira Berkah Abadi'],
            ['bank' => 'Bank BRI', 'branch' => 'CAB WARUNG BUNCIT', 'currency' => 'IDR', 'account_number' => '187101000038306', 'account_holder' => 'PT. Almira Berkah Abadi'],
            ['bank' => 'Bank Muamalat', 'branch' => 'CAB PANCORAN', 'currency' => 'IDR', 'account_number' => '3230012529', 'account_holder' => 'PT. Almira Berkah Abadi'],
            ['bank' => 'Bank BNI', 'branch' => 'Cab Sucofindo', 'currency' => 'IDR', 'account_number' => '1784098959', 'account_holder' => 'PT. Almira Berkah Abadi'],
            ['bank' => 'Bank Danamon Syariah', 'branch' => null, 'currency' => 'IDR', 'account_number' => '003675909893', 'account_holder' => 'PT. Almira Berkah Abadi'],
            ['bank' => 'Bank Mega Syariah', 'branch' => null, 'currency' => 'IDR', 'account_number' => '20002011123894', 'account_holder' => 'PT. Almira Berkah Abadi'],
            ['bank' => 'Bank Mandiri', 'branch' => null, 'currency' => 'USD', 'account_number' => '1240006318209', 'account_holder' => 'PT. Almira Berkah Abadi'],
            ['bank' => 'Bank Muamalat', 'branch' => null, 'currency' => 'USD', 'account_number' => '3230012530', 'account_holder' => 'PT. Almira Berkah Abadi'],
            ['bank' => 'Bank Syariah Indonesia', 'branch' => null, 'currency' => 'USD', 'account_number' => '7777113342', 'account_holder' => 'PT. Almira Berkah Abadi'],
            ['bank' => 'Bank Mega Syariah', 'branch' => null, 'currency' => 'USD', 'account_number' => '100001000290301', 'account_holder' => 'PT. Almira Berkah Abadi'],
            ['bank' => 'Bank Danamon Syariah', 'branch' => null, 'currency' => 'USD', 'account_number' => '003675909927', 'account_holder' => 'PT. Almira Berkah Abadi'],
        ];

        DB::table('payment_settings')->insert([
            'accounts' => json_encode($accounts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'guide' => null,
            'updated_by' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $definition = PermissionCatalog::definitions()[PermissionCatalog::PAYMENT_MANAGE];

        $permissionId = DB::table('permissions')
            ->where('key', PermissionCatalog::PAYMENT_MANAGE)
            ->value('id');

        if ($permissionId === null) {
            $permissionId = DB::table('permissions')->insertGetId([
                'key' => PermissionCatalog::PAYMENT_MANAGE,
                'group' => $definition['group'],
                'label' => $definition['label'],
                'description' => $definition['description'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $adminRoleId = DB::table('roles')->where('slug', Role::SLUG_ADMIN)->value('id');

        if ($adminRoleId !== null) {
            DB::table('permission_role')->insertOrIgnore([
                'role_id' => $adminRoleId,
                'permission_id' => $permissionId,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_settings');

        $permissionId = DB::table('permissions')
            ->where('key', PermissionCatalog::PAYMENT_MANAGE)
            ->value('id');

        if ($permissionId !== null) {
            DB::table('permission_role')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }
    }
};
