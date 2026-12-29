<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Communities saved an emoji as their icon. They now save the name of a line icon. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('communities')->get(['id', 'topic']) as $c) {
            DB::table('communities')->where('id', $c->id)->update(['icon' => config('enterprises.types.'.$c->topic.'.icon', 'sprout')]);
        }
    }

    public function down(): void {}
};
