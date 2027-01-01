<?php

use App\Models\DiningFloor;
use App\Models\DiningSection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * طوابق الصالة وأقسامها (TAS-3616): الطاولة في قسم داخل طابق، والقسم له نوع (عائلات، أفراد، مختلط)
 * والطاولة تورثه أو تغيّره، وسعتها من أقل عدد إلى أكثر عدد. المنطقة النصية القديمة تصير أقسامًا في طابق «الصالة الرئيسية».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dining_floors', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 24)->nullable()->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('name_en', 60)->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['branch_id', 'sort']);
        });

        Schema::create('dining_sections', function (Blueprint $table) {
            $table->id();
            $table->string('public_id', 24)->nullable()->unique();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dining_floor_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('name_en', 60)->nullable();
            $table->string('kind', 12)->default('mixed'); // families | individuals | mixed
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['dining_floor_id', 'sort']);
        });

        Schema::table('dining_tables', function (Blueprint $table) {
            $table->foreignId('dining_floor_id')->nullable()->after('branch_id')->constrained()->nullOnDelete();
            $table->foreignId('dining_section_id')->nullable()->after('dining_floor_id')->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('min_seats')->nullable()->after('seats'); // seats = أكثر عدد
            $table->string('kind', 12)->nullable()->after('min_seats'); // null = نوع القسم
            $table->string('shape', 12)->nullable()->after('kind'); // square | round | rect | booth
        });

        $this->migrateAreas();

        Schema::table('dining_tables', fn (Blueprint $table) => $table->dropColumn('area'));
    }

    /** لكل فرع فيه طاولات: طابق «الصالة الرئيسية»، وقسم لكل منطقة كانت مكتوبة (والفارغة «الصالة») */
    private function migrateAreas(): void
    {
        $now = now();
        $branches = DB::table('dining_tables')->select('branch_id', 'establishment_id')->distinct()->get();
        foreach ($branches as $b) {
            $floor = DB::table('dining_floors')->insertGetId(['public_id' => DiningFloor::newPublicId(), 'establishment_id' => $b->establishment_id, 'branch_id' => $b->branch_id,
                'name' => 'الصالة الرئيسية', 'name_en' => 'Main floor', 'sort' => 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            // المنطقة الفارغة تُجمع مع «الصالة»
            $areas = DB::table('dining_tables')->where('branch_id', $b->branch_id)->orderBy('sort')->orderBy('id')->pluck('area')
                ->map(fn ($a) => trim((string) $a) ?: 'الصالة')->unique()->values();
            foreach ($areas as $i => $area) {
                $section = DB::table('dining_sections')->insertGetId(['public_id' => DiningSection::newPublicId(), 'establishment_id' => $b->establishment_id, 'branch_id' => $b->branch_id, 'dining_floor_id' => $floor,
                    'name' => $area, 'name_en' => $area === 'الصالة' ? 'Main hall' : null, 'kind' => self::kindOf($area),
                    'sort' => $i + 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
                DB::table('dining_tables')->where('branch_id', $b->branch_id)
                    ->where(fn ($q) => $area === 'الصالة' ? $q->where('area', $area)->orWhereNull('area')->orWhere('area', '') : $q->where('area', $area))
                    ->update(['dining_floor_id' => $floor, 'dining_section_id' => $section]);
            }
        }
    }

    /** نوع القسم من اسم المنطقة القديم: «العائلات» عائلات، و«الأفراد» أو «العزاب» أفراد، والباقي مختلط */
    public static function kindOf(string $area): string
    {
        return match (true) {
            (bool) preg_match('/عائل|عوائل|famil/iu', $area) => 'families',
            (bool) preg_match('/أفراد|افراد|عزاب|رجال|single|individual/iu', $area) => 'individuals',
            default => 'mixed',
        };
    }

    public function down(): void
    {
        Schema::table('dining_tables', fn (Blueprint $table) => $table->string('area', 60)->nullable()->after('name'));
        foreach (DB::table('dining_sections')->get(['id', 'name']) as $s) {
            DB::table('dining_tables')->where('dining_section_id', $s->id)->update(['area' => $s->name]);
        }
        Schema::table('dining_tables', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dining_section_id');
            $table->dropConstrainedForeignId('dining_floor_id');
            $table->dropColumn(['min_seats', 'kind', 'shape']);
        });
        Schema::dropIfExists('dining_sections');
        Schema::dropIfExists('dining_floors');
    }
};
