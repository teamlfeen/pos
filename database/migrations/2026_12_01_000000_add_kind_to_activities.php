<?php

use App\Models\Activity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // النشاط الفعلي تحت الفئة (mode): التجزئة ← بقالة، سوبر ماركت…، والمطاعم والمقاهي ← مطعم، مقهى، مخبز…
        Schema::table('activities', function (Blueprint $table) {
            $table->string('kind', 30)->nullable()->after('mode');
        });
        Schema::table('establishments', function (Blueprint $table) {
            $table->string('business_kind', 30)->nullable()->after('business_mode');
        });

        // ترحيل بلا فقد: النوع من الاسم إن طابق أحد الأنواع، وإلا «متجر عام» أو «مطعم». الاسم العام القديم يأخذ تسمية النوع
        foreach (DB::table('activities')->get(['id', 'name', 'mode']) as $a) {
            $kind = Activity::guessKind((string) $a->mode, (string) $a->name);
            $generic = in_array(trim((string) $a->name), ['التجزئة', 'تجزئة', 'المطعم', 'مطعم', 'مطاعم', 'المطاعم'], true);
            DB::table('activities')->where('id', $a->id)->update(['kind' => $kind] + ($generic ? ['name' => Activity::kindLabel($kind)] : []));
        }
        foreach (DB::table('establishments')->get(['id', 'business_mode']) as $e) {
            $kind = DB::table('activities')->where('establishment_id', $e->id)->where('mode', $e->business_mode ?: 'retail')->orderBy('id')->value('kind');
            DB::table('establishments')->where('id', $e->id)->update(['business_kind' => $kind ?? Activity::defaultKind((string) ($e->business_mode ?: 'retail'))]);
        }
    }

    public function down(): void
    {
        Schema::table('establishments', fn (Blueprint $table) => $table->dropColumn('business_kind'));
        Schema::table('activities', fn (Blueprint $table) => $table->dropColumn('kind'));
    }
};
