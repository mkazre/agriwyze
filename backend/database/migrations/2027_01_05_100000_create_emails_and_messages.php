<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const KEYS = ['mail.daily', 'mail.timed', 'mail.evening', 'mail.alerts', 'mail.weekly'];

    public function up(): void
    {
        Schema::table('farms', fn (Blueprint $t) => $t->string('timezone', 64)->default('Africa/Harare')->index());
        // Each person chooses for each farm.
        Schema::table('farm_user', function (Blueprint $t) {
            foreach (['daily', 'timed', 'evening', 'alerts', 'weekly'] as $kind) {
                $t->boolean("mail_$kind")->default(true);
            }
            $t->string('mail_at', 5)->default('05:30');
        });
        // What was sent to whom, so that nothing arrives twice.
        Schema::create('farm_mails', function (Blueprint $t) {
            $t->id();
            $t->foreignId('farm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 12);
            $t->string('ref', 40); // the day, or the reminder and the day
            $t->timestamp('created_at')->nullable()->index();
            $t->unique(['farm_id', 'user_id', 'kind', 'ref']);
        });
        Schema::table('leads', function (Blueprint $t) {
            $t->text('message')->nullable();
            $t->timestamp('done_at')->nullable();
        });
        foreach (DB::table('packages')->get(['id', 'features']) as $p) {
            DB::table('packages')->where('id', $p->id)->update(['features' => json_encode(array_values(array_unique([...json_decode($p->features ?? '[]', true) ?: [], ...self::KEYS])))]);
        }
    }

    public function down(): void
    {
        Schema::table('leads', fn (Blueprint $t) => $t->dropColumn(['message', 'done_at']));
        Schema::dropIfExists('farm_mails');
        Schema::table('farm_user', fn (Blueprint $t) => $t->dropColumn(['mail_daily', 'mail_timed', 'mail_evening', 'mail_alerts', 'mail_weekly', 'mail_at']));
        Schema::table('farms', function (Blueprint $t) {
            $t->dropIndex(['timezone']);
            $t->dropColumn('timezone');
        });
    }
};
