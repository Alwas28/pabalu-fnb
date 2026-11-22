<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paket langganan per jenis bisnis + langganan aktif tiap bisnis.
 *
 * - plans: dikelola super admin (harga, kuota outlet/pengguna, daftar fitur). max_* NULL = tak terbatas.
 * - subscriptions: satu baris per bisnis. Tanpa baris = paket bawaan (Free).
 * - Bisnis yang sudah ada saat fitur ini rilis mendapat paket sesuai pemakaiannya, gratis 3 bulan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('business_type', 20)->default('fnb');
            $table->string('code', 40);
            $table->string('name', 60);
            $table->string('tagline', 160)->nullable();
            $table->unsignedBigInteger('price_monthly')->default(0);
            $table->unsignedBigInteger('price_yearly')->nullable();
            $table->boolean('custom_pricing')->default(false);
            $table->unsignedInteger('max_outlets')->nullable();
            $table->unsignedInteger('max_users')->nullable();
            $table->json('features')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['business_type', 'code']);
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->string('billing_cycle', 10)->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->json('extra_features')->nullable();
            $table->unsignedInteger('max_outlets_override')->nullable();
            $table->unsignedInteger('max_users_override')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        $this->seedPlans();
        $this->grandfatherExistingBusinesses();
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plans');
    }

    private function seedPlans(): void
    {
        $starter = ['menu_variants', 'inventory', 'purchasing', 'reports', 'offline_pos'];
        $business = [...$starter, 'recipes', 'tables', 'kitchen_display', 'customers', 'expenses', 'finance', 'excel_export', 'role_permissions'];
        $professional = [...$business, 'stock_transfer', 'audit_log', 'payment_gateway'];

        $plans = [
            ['free', 'Free', 'Untuk UMKM pemula.', 0, null, false, 1, 1, [], true, false],
            ['starter', 'Starter', 'Untuk warung, toko kecil, dan usaha rumahan.', 49000, 490000, false, 1, 2, $starter, false, false],
            ['business', 'Business', 'Untuk UMKM yang mulai berkembang.', 99000, 990000, false, 2, 5, $business, false, true],
            ['professional', 'Professional', 'Untuk bisnis dengan beberapa cabang.', 199000, 1990000, false, 5, 15, $professional, false, false],
            ['enterprise', 'Enterprise', 'Untuk perusahaan dan jaringan bisnis.', 0, null, true, null, null, $professional, false, false],
        ];

        $now = now();
        foreach ($plans as $i => [$code, $name, $tagline, $monthly, $yearly, $custom, $outlets, $users, $features, $default, $featured]) {
            DB::table('plans')->insert([
                'business_type' => 'fnb', 'code' => $code, 'name' => $name, 'tagline' => $tagline,
                'price_monthly' => $monthly, 'price_yearly' => $yearly, 'custom_pricing' => $custom,
                'max_outlets' => $outlets, 'max_users' => $users, 'features' => json_encode(array_values($features)),
                'is_default' => $default, 'is_featured' => $featured, 'is_active' => true, 'sort_order' => ($i + 1) * 10,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    /** Bisnis lama: paket terkecil yang memuat outlet & pengguna aktifnya, gratis 3 bulan. */
    private function grandfatherExistingBusinesses(): void
    {
        $plans = DB::table('plans')->whereIn('code', ['business', 'professional', 'enterprise'])->pluck('id', 'code');
        $now = now();

        DB::table('businesses')->orderBy('id')->each(function ($business) use ($plans, $now) {
            $outlets = DB::table('outlets')->where('business_id', $business->id)->where('is_active', true)->count();
            $users = DB::table('business_users')->where('business_id', $business->id)->where('is_active', true)->count();

            $code = match (true) {
                $outlets <= 2 && $users <= 5 => 'business',
                $outlets <= 5 && $users <= 15 => 'professional',
                default => 'enterprise',
            };

            DB::table('subscriptions')->insert([
                'business_id' => $business->id,
                'plan_id' => $plans[$code],
                'starts_at' => $now,
                'ends_at' => $now->copy()->addMonthsNoOverflow(3),
                'notes' => 'Bonus pengguna awal: gratis 3 bulan.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });
    }
};
