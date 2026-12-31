<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $exists = DB::table('system_settings')
            ->where('key', 'allow_pagu_without_supervisor_validation')
            ->exists();

        if (!$exists) {
            DB::table('system_settings')->insert([
                'key' => 'allow_pagu_without_supervisor_validation',
                'value' => '0',
                'type' => 'boolean',
                'group' => 'rba',
                'label' => 'Izinkan Penetapan Pagu Tanpa Validasi Supervisor',
                'description' => 'Menentukan apakah Administrator dapat menetapkan Pagu per nomor rekening meskipun masih terdapat rincian usulan Operator yang belum divalidasi Supervisor. Jika nonaktif (default/ketat), seluruh usulan pada rekening tersebut wajib divalidasi Supervisor terlebih dahulu.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('system_settings')
            ->where('key', 'allow_pagu_without_supervisor_validation')
            ->delete();
    }
};
