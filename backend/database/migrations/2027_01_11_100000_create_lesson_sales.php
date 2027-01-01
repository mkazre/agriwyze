<?php

use App\Support\Hq;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Courses are bought apart from the package: one course for good, or all of them for a year. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lesson_sales', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('farm_id')->nullable()->constrained()->nullOnDelete(); // everyone on this farm may learn
            $t->foreignId('charge_id')->nullable()->constrained()->nullOnDelete(); // none for a gift
            $t->string('course', 40)->nullable(); // none: all courses
            $t->timestamp('starts_at')->nullable(); // empty until it is paid
            $t->timestamp('ends_at')->nullable(); // empty: for good
            $t->string('note', 160)->nullable();
            $t->timestamps();
            $t->index(['farm_id', 'starts_at']);
            $t->index(['user_id', 'starts_at']);
        });
        // The general lessons are open to everyone. "courses" puts every course into a package, and starts switched off.
        foreach (DB::table('packages')->get() as $p) {
            DB::table('packages')->where('id', $p->id)->update(['features' => json_encode(array_values(array_diff(json_decode($p->features ?? '[]', true) ?: [], ['lessons'])))]);
        }
        foreach (['course_price' => '5', 'courses_price' => '35'] as $k => $v) {
            DB::table('platform_settings')->where('key', $k)->exists() || DB::table('platform_settings')->insert(['key' => $k, 'value' => $v]);
        }
        $hq = DB::table('farms')->where('kind', 'platform')->value('id');
        if ($hq && DB::table('accounts')->where('farm_id', $hq)->where('code', '4540')->doesntExist()) {
            [$name, $type, $group] = Hq::ACCOUNTS['4540'];
            DB::table('accounts')->insert(['farm_id' => $hq, 'code' => '4540', 'name' => $name, 'type' => $type, 'group' => $group, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_sales');
        DB::table('platform_settings')->whereIn('key', ['course_price', 'courses_price'])->delete();
    }
};
